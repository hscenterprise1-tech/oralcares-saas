<?php

namespace App\Http\Controllers\Company\Marketing;

use App\Http\Controllers\Controller;
use App\Jobs\PrepareCampaignJob;
use App\Jobs\SendCampaignMessageJob;
use App\Models\MarketingAudience;
use App\Models\MarketingCampaign;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Services\Marketing\Analytics\CampaignAnalyticsService;
use App\Services\Marketing\AudienceQueryService;
use App\Services\Marketing\MarketingCostEstimator;
use App\Services\Marketing\MarketingSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketingCampaignController extends Controller
{
    /** The campaign list's status cards, and the statuses each one stands for. */
    protected const STATUS_GROUPS = [
        'draft' => ['draft'],
        'scheduled' => ['scheduled'],
        'sending' => ['sending', 'preparing'],
        'completed' => ['completed'],
        'stopped' => ['cancelled', 'failed', 'paused'],
    ];

    public function __construct(
        protected AudienceQueryService $audienceQueryService,
        protected CampaignAnalyticsService $campaignAnalyticsService
    ) {}

    /**
     * Move a campaign into `preparing` and queue the recipient-generation
     * job. The status transition is a single guarded UPDATE — it only
     * affects a row still in `draft`/`scheduled`/`paused` — so two requests
     * racing the same campaign (a double-click, a resend of the same form)
     * can never both queue a job: only one UPDATE can match, the other
     * affects zero rows and the job is never dispatched for it.
     */
    /**
     * Why this campaign cannot go out right now, in the words the person should read, or null when it can.
     *
     * Checked before the campaign is moved to preparing: the preparation job refuses an unapproved template or a
     * disconnected number, and a campaign it refuses used to sit on "preparing" for ever.
     */
    protected function launchBlocker(MarketingCampaign $campaign): ?string
    {
        $account = $campaign->whatsappAccount;

        if (! $account || $account->status !== 'connected') {
            return 'The WhatsApp number is not connected. Connect it, then launch.';
        }

        $template = $campaign->template;

        if (! $template || ! $template->isApproved()) {
            return 'WhatsApp has not approved this template yet. A campaign can only go out with an approved template. It stays a draft until then.';
        }

        return null;
    }

    protected function initiateLaunch(MarketingCampaign $campaign): bool
    {
        $updated = MarketingCampaign::where('id', $campaign->id)
            ->whereIn('status', ['draft', 'scheduled', 'paused'])
            ->update(['status' => 'preparing']);

        if ($updated) {
            PrepareCampaignJob::dispatch($campaign->id);
        }

        return (bool) $updated;
    }

    /**
     * Display Campaigns Directory.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $search = $request->input('search');
        $status = $request->input('status');

        // "all" is no filter at all; left as a value it matched no status and emptied the list.
        if ($status === 'all') {
            $status = null;
        }

        $query = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->with(['whatsappAccount', 'audience', 'template'])
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($status, fn ($q) => $q->whereIn('status', self::STATUS_GROUPS[$status] ?? [$status]))
            ->latest();

        $campaigns = $query->paginate(15)->withQueryString();

        /*
         * Every row carries its own numbers. The list used to show a name, a
         * status and a Duplicate button, so the page where campaigns are judged
         * could not say which one worked.
         */
        $rowMetrics = app(CampaignAnalyticsService::class)->listMetrics($campaigns->getCollection()->pluck('id')->all());
        $estimator = app(MarketingCostEstimator::class);
        $rates = $estimator->rates($orgId);
        $campaigns->through(fn (MarketingCampaign $campaign) => [
            ...$campaign->toArray(),
            'stats' => [
                ...$rowMetrics[$campaign->id],
                /* Meta bills per delivered message, at the template category's rate. */
                'cost' => $estimator->costWith($rates, $rowMetrics[$campaign->id]['delivered'], $campaign->template?->category),
            ],
        ]);

        /* Thirty days of sending across every campaign, for the strip above the table. */
        $recent = DB::table('marketing_campaign_recipients as r')
            ->join('marketing_campaigns as c', 'c.id', '=', 'r.campaign_id')
            ->when($orgId, fn ($q) => $q->where('c.organization_id', $orgId))
            ->where('r.sent_at', '>=', now()->subDays(30))
            ->selectRaw(
                'COUNT(*) as sent,
                SUM(CASE WHEN r.delivered_at IS NOT NULL THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN r.read_at IS NOT NULL THEN 1 ELSE 0 END) as read_count,
                SUM(CASE WHEN r.replied_at IS NOT NULL THEN 1 ELSE 0 END) as replied'
            )
            ->first();

        $recentLeads = DB::table('leads')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotNull('marketing_campaign_id')
            ->whereNull('deleted_at')
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        $last30 = [
            'sent' => (int) ($recent->sent ?? 0),
            'delivered' => (int) ($recent->delivered ?? 0),
            'read' => (int) ($recent->read_count ?? 0),
            'replied' => (int) ($recent->replied ?? 0),
            'leads' => $recentLeads,
        ];

        /*
         * One grouped query, folded into the same groups the cards filter by, so
         * every card's number is exactly what clicking it lists — and the five
         * cards add up to the total. "Sending" includes campaigns still being
         * prepared; "Stopped" holds the ones that will not send (cancelled,
         * failed, paused), which no card counted before.
         */
        $byStatus = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $inGroup = fn (string $group) => (int) collect(self::STATUS_GROUPS[$group])->sum(fn ($s) => (int) ($byStatus[$s] ?? 0));

        $metrics = [
            'total' => (int) $byStatus->sum(),
            'drafts' => $inGroup('draft'),
            'scheduled' => $inGroup('scheduled'),
            'sending' => $inGroup('sending'),
            'completed' => $inGroup('completed'),
            'stopped' => $inGroup('stopped'),
        ];

        return Inertia::render('Company/Marketing/Campaigns/Index', [
            'campaigns' => $campaigns,
            'metrics' => $metrics,
            'last30' => $last30,
            'filters' => [
                'search' => $search ?? '',
                'status' => $status ?? '',
            ],
        ]);
    }

    /**
     * Multi-step Campaign Builder Wizard View.
     */
    public function create(Request $request): Response
    {
        $user = $request->user();
        $orgId = $user?->organization_id;
        $timezone = MarketingContact::resolveBusinessTimezone($user?->organization);

        $audiences = MarketingAudience::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderBy('name')
            ->get();

        /*
         * Each Segment carries its live eligible count plus one real sample
         * contact — the same `previewContacts` a Segment's own detail page
         * uses. That sample is what lets the Content step's preview show an
         * actual matching recipient's name instead of a made-up placeholder.
         */
        $audiencesWithCounts = $audiences->map(function ($aud) use ($orgId, $timezone) {
            $rules = $aud->rules ?? [];
            // Reachable people only — opted-out and suppressed contacts are skipped at send time, so they must not inflate the figure or the cost.
            $aud->eligible_contacts_count = $this->audienceQueryService->buildContactQuery($rules, $orgId, $timezone)
                ->where('marketing_status', 'active')
                ->count();
            $aud->preview_contact = $this->audienceQueryService->previewContacts($rules, $orgId, 1, $timezone)[0] ?? null;

            return $aud;
        });

        $settings = $orgId ? app(MarketingSettingsService::class)->getSettings($orgId) : null;
        $today = now()->startOfDay();

        $accounts = MarketingWhatsAppAccount::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', 'connected')
            ->get()
            ->map(function ($account) use ($settings, $today) {
                $sentToday = $account->messages()
                    ->where('direction', 'outbound')
                    ->where('created_at', '>=', $today)
                    ->count();

                return [
                    'id' => $account->id,
                    'display_phone_number' => $account->display_phone_number,
                    'verified_name' => $account->verified_name,
                    'status' => $account->status,
                    'connection_status' => $account->connection_status,
                    'last_webhook_at' => $account->last_webhook_at?->toIso8601String(),
                    'sent_today' => $sentToday,
                    'hourly_dispatch_rate' => $settings->hourly_dispatch_rate ?? null,
                    'max_daily_messages' => $settings->max_daily_messages ?? null,
                ];
            });

        $templates = MarketingWhatsAppTemplate::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->approved()
            ->orderBy('name')
            ->get();

        /*
         * The organisation's configured default sender, offered as the
         * builder's starting selection.
         *
         * Only handed over when that account is still in the connected list
         * above — a default that has since been disconnected or deleted must
         * not be pre-selected, or a campaign would be set up to send through
         * a number that cannot send. In that case the builder simply starts
         * with no account chosen and the user picks one, which is also what
         * happens when no default is configured. Either way the choice stays
         * the user's: this only decides what is selected first.
         */
        $configuredDefaultId = $settings?->default_whatsapp_account_id;
        $defaultAccountId = $configuredDefaultId && $accounts->contains('id', $configuredDefaultId)
            ? $configuredDefaultId
            : null;

        return Inertia::render('Company/Marketing/Campaigns/Builder', [
            'audiences' => $audiencesWithCounts,
            'accounts' => $accounts,
            'templates' => $templates,
            'defaultAccountId' => $defaultAccountId,
            'messageRates' => app(MarketingCostEstimator::class)->rates($orgId),
            'quiet_hours_active' => $orgId ? app(MarketingSettingsService::class)->isInQuietHours($orgId) : false,
        ]);
    }

    /**
     * Store new Campaign (Draft or Launch).
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'whatsapp_account_id' => 'required|exists:marketing_whatsapp_accounts,id',
            'audience_id' => 'required|exists:marketing_audiences,id',
            'template_id' => 'required|exists:marketing_whatsapp_templates,id',
            'variable_mapping' => 'nullable|array',
            'action' => 'required|in:save_draft,launch,schedule',
            'scheduled_at' => 'nullable|required_if:action,schedule|date',
        ]);

        $scheduledAt = null;

        if ($validated['action'] === 'schedule') {
            /*
             * The picker sends a wall-clock time with no zone, and the server runs
             * in UTC. It means the organisation's own clock — the one quiet hours
             * are written in — so it is read there, then stored as an instant.
             */
            $zone = app(MarketingSettingsService::class)->businessTimezone($orgId);
            $scheduledAt = Carbon::parse($validated['scheduled_at'], $zone)->setTimezone(config('app.timezone'));

            if ($scheduledAt->lt(now()->addMinutes(9))) {
                throw ValidationException::withMessages(['scheduled_at' => 'Pick a time at least 10 minutes from now.']);
            }
        }

        // Tenant Security Check
        $account = MarketingWhatsAppAccount::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($validated['whatsapp_account_id']);

        $audience = MarketingAudience::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($validated['audience_id']);

        $template = MarketingWhatsAppTemplate::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($validated['template_id']);

        $campaign = MarketingCampaign::create([
            /* A user with no organisation of their own still files it where its segment lives. */
            'organization_id' => $orgId ?? $audience->organization_id,
            'whatsapp_account_id' => $account->id,
            'audience_id' => $audience->id,
            'template_id' => $template->id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => $scheduledAt ? 'scheduled' : 'draft',
            'scheduled_at' => $scheduledAt,
            'variable_mapping' => $validated['variable_mapping'] ?? [],
            'created_by_user_id' => $user?->id,
        ]);

        if ($validated['action'] === 'launch') {
            $blocker = $this->launchBlocker($campaign);

            if ($blocker !== null) {
                return redirect()->route('company.marketing.campaigns.show', $campaign->id)->with('error', 'Saved as a draft. '.$blocker);
            }

            $this->initiateLaunch($campaign);

            return redirect()->route('company.marketing.campaigns.show', $campaign->id)
                ->with('success', 'Campaign launch queued — recipients are being prepared.');
        }

        if ($scheduledAt) {
            return redirect()->route('company.marketing.campaigns.show', $campaign->id)
                ->with('success', 'Campaign scheduled for '.$scheduledAt->copy()->setTimezone($zone)->format('d M Y, g:i A').'.');
        }

        return redirect()->route('company.marketing.campaigns.index')
            ->with('success', 'Campaign draft saved.');
    }

    /**
     * Campaign Detail — the single operational home for one campaign:
     * Overview, Recipients, and Results all come from this one response.
     *
     * `recipients` and `analytics` are wrapped in closures so a partial
     * reload that only asks for `campaign`/`metrics` (see R4's live polling)
     * never runs the recipient or analytics queries at all — Inertia only
     * evaluates a closure prop when that key is actually requested.
     */
    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $campaign = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->with(['whatsappAccount', 'audience', 'template'])
            ->findOrFail($id);

        $search = $request->input('search');
        $status = $request->input('status');
        $reason = $request->input('reason');

        // "all" is no filter; as a value it matched no recipient and emptied the table.
        if ($status === 'all') {
            $status = null;
        }

        return Inertia::render('Company/Marketing/Campaigns/Show', [
            'campaign' => $campaign,
            'metrics' => fn () => $campaign->calculateMetrics(),
            /*
             * Why messages failed, most common first. "Failed: 14" says a campaign
             * had a problem; "Not on WhatsApp ×9, template paused ×5" says what to
             * fix. Each reason filters the recipient table below it.
             */
            'failureReasons' => fn () => $campaign->recipients()
                ->where('status', 'failed')
                ->selectRaw('failure_reason, COUNT(*) as total')
                ->groupBy('failure_reason')
                ->orderByDesc('total')
                ->limit(8)
                ->get()
                ->map(fn ($row) => ['reason' => $row->failure_reason ?: 'No reason given', 'raw' => $row->failure_reason, 'total' => (int) $row->total])
                ->values(),
            'recipients' => fn () => $campaign->recipients()
                ->with('contact')
                ->when($reason !== null && $reason !== '', fn ($q) => $q->where('status', 'failed')->where(
                    fn ($sub) => $reason === 'No reason given'
                        ? $sub->whereNull('failure_reason')->orWhere('failure_reason', '')
                        : $sub->where('failure_reason', $reason)
                ))
                ->when($search, function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('phone', 'like', "%{$search}%")
                            ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                    });
                })
                ->when($status, fn ($q) => $q->where('status', $status))
                ->orderBy('id')
                ->paginate(20)
                ->withQueryString(),
            'analytics' => fn () => $this->campaignAnalyticsService->getCampaignDetailAnalytics($campaign),
            /* What this campaign has cost so far: delivered messages at the template's category rate. */
            'cost' => fn () => (function () use ($campaign) {
                $estimator = app(MarketingCostEstimator::class);
                $delivered = (int) $campaign->recipients()->whereNotNull('delivered_at')->count();
                $rate = $estimator->rateFor($campaign->template?->category, $campaign->organization_id);

                return [
                    'rate' => $rate,
                    'delivered' => $delivered,
                    'estimated' => round($delivered * $rate, 2),
                    'category' => $campaign->template?->category,
                    'outside_india' => $estimator->countOutsideIndia($campaign->recipients()->whereNotNull('delivered_at')),
                ];
            })(),
            'filters' => [
                'search' => $search ?? '',
                'status' => $status ?? '',
                'reason' => $reason ?? '',
            ],
        ]);
    }

    /**
     * The recipient-by-recipient report as a spreadsheet: who was messaged, and when
     * each stage happened — sent, delivered, read, replied — or why it failed.
     */
    public function export(Request $request, int $id): StreamedResponse
    {
        $orgId = $request->user()?->organization_id;

        $campaign = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        /* A cell a spreadsheet would run as a formula gets a leading quote; a plain +91 number stays as it is. */
        $safe = fn (mixed $value): string => preg_match('/^[=+\-@\t\r]/', (string) $value) && ! preg_match('/^\+[\d\s()\-]+$/', (string) $value)
            ? "'".$value
            : (string) $value;

        $stamp = fn ($at) => $at?->toDateTimeString();

        return response()->streamDownload(function () use ($campaign, $safe, $stamp) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Phone', 'Organisation', 'Status', 'Sent', 'Delivered', 'Read', 'Replied', 'Failure reason']);

            $campaign->recipients()->with('contact:id,name,organization')->chunkById(500, function ($recipients) use ($out, $safe, $stamp) {
                foreach ($recipients as $recipient) {
                    fputcsv($out, array_map($safe, [
                        $recipient->contact?->name,
                        $recipient->phone,
                        $recipient->contact?->organization,
                        $recipient->status,
                        $stamp($recipient->sent_at),
                        $stamp($recipient->delivered_at),
                        $stamp($recipient->read_at),
                        $stamp($recipient->replied_at),
                        $recipient->failure_reason,
                    ]));
                }
            });

            fclose($out);
        }, 'campaign-'.$campaign->id.'-recipients-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Launch an existing draft campaign.
     */
    public function launch(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $campaign = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        if (in_array($campaign->status, ['draft', 'scheduled', 'paused'], true) && ($blocker = $this->launchBlocker($campaign)) !== null) {
            return redirect()->back()->with('error', $blocker);
        }

        if (! $this->initiateLaunch($campaign)) {
            return redirect()->back()->with('error', 'Campaign cannot be launched from its current status.');
        }

        return redirect()->back()->with('success', 'Campaign launch queued — recipients are being prepared.');
    }

    /**
     * Pause active campaign.
     */
    public function pause(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $campaign = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        /*
         * Only a campaign that is on its way out can be paused. Launch accepts a paused campaign, so
         * pausing a cancelled or completed one used to be a way to send it to everyone again.
         */
        $paused = MarketingCampaign::query()->whereKey($campaign->id)
            ->whereIn('status', ['scheduled', 'preparing', 'sending'])
            ->update(['status' => 'paused']);

        if (! $paused) {
            return redirect()->back()->with('error', 'Only a scheduled or sending campaign can be paused.');
        }

        return redirect()->back()->with('success', 'Campaign dispatch paused.');
    }

    /**
     * Cancel campaign.
     */
    public function cancel(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $campaign = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $campaign->update(['status' => 'cancelled']);

        return redirect()->back()->with('success', 'Campaign cancelled.');
    }

    /**
     * Re-attempt every currently-failed recipient, and only those — sent,
     * delivered, read, replied, pending, queued, and skipped recipients are
     * left exactly as they are.
     *
     * The `failed` rows are claimed with `lockForUpdate()` inside a
     * transaction so a duplicate click can't grab the same rows twice: the
     * second request's lock waits for the first to commit, then finds
     * nothing left in `failed` to claim. Each claimed recipient keeps its
     * row — nothing is recreated — and gets a fresh idempotency key, because
     * the original key already has a message attached (even a failed one)
     * and would otherwise short-circuit the retry as an already-sent no-op.
     * That original message is never touched, so the earlier failure stays
     * on the record.
     */
    public function retryFailed(Request $request, int $id)
    {
        $orgId = $request->user()?->organization_id;

        $campaign = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        if ($campaign->status === 'cancelled') {
            return redirect()->back()->with('error', 'A cancelled campaign cannot be retried.');
        }

        $retriedCount = DB::transaction(function () use ($campaign) {
            $failedRecipients = $campaign->recipients()
                ->where('status', 'failed')
                ->lockForUpdate()
                ->get();

            if ($failedRecipients->isEmpty()) {
                return 0;
            }

            // A campaign that had already finished (every recipient reached
            // a terminal state, including these failures) needs to be
            // "sending" again *before* any job dispatches below — a queue
            // connection that runs jobs inline would otherwise have
            // SendCampaignMessageJob's own campaign-status guard see the
            // still-'completed' campaign and refuse to process the very
            // recipients just re-queued.
            if (in_array($campaign->status, ['completed', 'failed'])) {
                $campaign->update(['status' => 'sending', 'completed_at' => null]);
            }

            foreach ($failedRecipients as $recipient) {
                $payload = $recipient->personalized_payload ?? [];
                $payload['idempotency_key'] = "campaign:{$campaign->id}:recipient:{$recipient->id}:retry:".now()->timestamp;

                $recipient->update([
                    'status' => 'queued',
                    'queued_at' => now(),
                    'failure_reason' => null,
                    'failed_at' => null,
                    'provider_message_id' => null,
                    'personalized_payload' => $payload,
                ]);

                SendCampaignMessageJob::dispatch($recipient->id);
            }

            return $failedRecipients->count();
        });

        if ($retriedCount === 0) {
            return redirect()->back()->with('error', 'No failed recipients to retry.');
        }

        return redirect()->back()->with('success', "Retrying {$retriedCount} failed recipient".($retriedCount === 1 ? '' : 's').'.');
    }

    /**
     * Duplicate campaign configuration into a new draft.
     */
    public function duplicate(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $original = MarketingCampaign::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $duplicate = MarketingCampaign::create([
            'organization_id' => $orgId,
            'whatsapp_account_id' => $original->whatsapp_account_id,
            'audience_id' => $original->audience_id,
            'template_id' => $original->template_id,
            'name' => $original->name.' (Copy)',
            'description' => $original->description,
            'status' => 'draft',
            'variable_mapping' => $original->variable_mapping,
            'created_by_user_id' => $user?->id,
        ]);

        return redirect()->route('company.marketing.campaigns.show', $duplicate->id)
            ->with('success', 'Campaign duplicated as new draft.');
    }
}
