<?php

namespace App\Http\Controllers\Company\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\StoreContactRequest;
use App\Http\Requests\Marketing\UpdateContactRequest;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingContact;
use App\Models\MarketingContactImport;
use App\Models\MarketingTag;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppMessage;
use App\Services\Marketing\ContactWorkspaceCounts;
use App\Services\Marketing\MarketingContactMergeService;
use App\Services\Marketing\MarketingSuppressionService;
use App\Services\Marketing\PhoneNormalizer;
use App\Services\Security\SecurityAudit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketingContactController extends Controller
{
    /**
     * Display Marketing Contacts directory workspace.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $search = $request->input('search');
        $selectedTags = $request->input('tags');
        $selectedCity = $request->input('city');
        $selectedState = $request->input('state');
        $selectedArea = $request->input('area');
        $selectedStatus = $request->input('status');
        $selectedInterest = $request->input('interest');
        $selectedImportBatch = $request->input('import_batch');
        $selectedOrganization = $request->input('organization');
        $importedFrom = $request->input('imported_from');
        $importedTo = $request->input('imported_to');

        /*
         * One timezone decides both what "added on the 24th" filters for and
         * what date each row is stamped with. Left to the browser, the two
         * would disagree for anyone whose local day differs from the stored
         * UTC one, and a shared filter URL would mean different things to
         * different people.
         */
        $timezone = $user?->organization?->timezone ?: MarketingContact::BUSINESS_TIMEZONE;

        $sortBy = $request->input('sort_by', 'created_at');
        $sortDir = strtolower($request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        // Validate allowed sort fields
        $allowedSorts = ['name', 'organization', 'city', 'state', 'created_at', 'marketing_status'];
        if (! in_array($sortBy, $allowedSorts)) {
            $sortBy = 'created_at';
        }

        $query = MarketingContact::query()
            ->withLastCampaignStatus()
            ->with(['tags', 'importBatch'])
            ->when($orgId, fn ($q) => $q->where('marketing_contacts.organization_id', $orgId))
            ->search($search)
            ->filterStatus($selectedStatus)
            ->filterInterest($selectedInterest)
            ->filterCity($selectedCity)
            ->filterState($selectedState)
            ->filterArea($selectedArea)
            ->filterTags($selectedTags)
            ->filterImportBatch($selectedImportBatch)
            ->filterOrganization($selectedOrganization)
            ->filterImportedBetween($importedFrom, $importedTo, $timezone)
            ->orderBy($sortBy, $sortDir);

        $contacts = $query->paginate(25)->withQueryString();

        // Unique states for filter dropdown
        $states = MarketingContact::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotNull('state')
            ->where('state', '!=', '')
            ->distinct()
            ->orderBy('state')
            ->pluck('state');

        // Unique cities for filter dropdown (scoped by selected state if any)
        $cities = MarketingContact::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->when($selectedState && $selectedState !== 'all', fn ($q) => $q->where('state', $selectedState))
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        // Unique areas (scoped by selected city if any)
        /*
         * Areas narrow by state as well as by city.
         *
         * Scoping only by city meant picking a state left every area in the
         * country on offer — so choosing "Gujarat" then an area from Rajasthan
         * produced an empty list with no explanation. The hierarchy has to hold
         * at every level, not just the last one.
         */
        $areas = MarketingContact::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotNull('area')
            ->where('area', '!=', '')
            ->when($selectedState && $selectedState !== 'all', fn ($q) => $q->where('state', $selectedState))
            ->when($selectedCity && $selectedCity !== 'all', fn ($q) => $q->where('city', $selectedCity))
            ->distinct()
            ->orderBy('area')
            ->pluck('area');

        // All available tags for tenant
        $tags = MarketingTag::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'color']);

        // Import batches for filter dropdown
        $importBatches = MarketingContactImport::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', 'completed')
            ->latest()
            ->get(['id', 'batch_name', 'original_filename', 'imported_count', 'created_at']);

        /*
         * Where everyone currently stands.
         *
         * Each figure is produced by running the *same* `filterStatus` scope
         * the list itself uses, rather than by a parallel set of hand-written
         * counts. That is the point: a headline saying "412 never contacted"
         * above a list that returns 380 when you click it is the defect this
         * arrangement makes impossible.
         */
        /*
         * The status counts, sent with the list.
         *
         * They are one grouped pass over every contact's latest campaign
         * status (about four hundred milliseconds at ten thousand contacts),
         * so a very large list would be worth caching them.
         */
        $lifecycle = fn () => MarketingContact::lifecycleCounts(
            MarketingContact::query()
                ->when($orgId, fn ($q) => $q->where('marketing_contacts.organization_id', $orgId))
                /*
                 * Every filter *except* status, so the strip always describes
                 * the list underneath it.
                 */
                ->search($search)
                ->filterCity($selectedCity)
                ->filterState($selectedState)
                ->filterArea($selectedArea)
                ->filterTags($selectedTags)
                ->filterImportBatch($selectedImportBatch)
                ->filterOrganization($selectedOrganization)
                ->filterImportedBetween($importedFrom, $importedTo, $timezone)
        );

        // Summary metrics
        $metrics = [
            'total_contacts' => MarketingContact::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->count(),
            'active_contacts' => MarketingContact::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->where('marketing_status', 'active')->count(),
            'opted_out_contacts' => MarketingContact::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->where('marketing_status', 'opted_out')->count(),
            'suppressed_contacts' => MarketingContact::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->where('marketing_status', 'suppressed')->count(),
        ];

        return Inertia::render('Company/Marketing/Contacts/Index', [
            'contacts' => $contacts,
            'filters' => [
                'search' => $search ?? '',
                'tags' => $selectedTags ? (is_array($selectedTags) ? $selectedTags : explode(',', $selectedTags)) : [],
                'city' => $selectedCity ?? 'all',
                'state' => $selectedState ?? 'all',
                'area' => $selectedArea ?? 'all',
                'status' => $selectedStatus ?? 'all',
                'interest' => $selectedInterest ?? 'all',
                'import_batch' => $selectedImportBatch ?? 'all',
                'organization' => $selectedOrganization ?? '',
                'imported_from' => $importedFrom ?? '',
                'imported_to' => $importedTo ?? '',
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'states' => $states,
            'cities' => $cities,
            'areas' => $areas,
            'tags' => $tags,
            'importBatches' => $importBatches,
            'metrics' => $metrics,
            'lifecycle' => $lifecycle,
            'timezone' => $timezone,
            'workspaceCounts' => ContactWorkspaceCounts::for($orgId),
        ]);
    }

    /**
     * Contacts that could be the same person, for the merge picker.
     */
    public function mergeCandidates(Request $request, int $id)
    {
        $orgId = $request->user()?->organization_id;
        $contact = MarketingContact::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->findOrFail($id);

        return response()->json(
            MarketingContact::query()
                ->where('organization_id', $contact->organization_id)
                ->whereKeyNot($contact->id)
                ->search($request->input('q'))
                ->orderBy('name')
                ->limit(8)
                ->get(['id', 'name', 'phone', 'organization', 'city', 'marketing_status'])
        );
    }

    /**
     * Fold a duplicate contact into this one.
     */
    public function merge(Request $request, int $id, MarketingContactMergeService $merger)
    {
        $orgId = $request->user()?->organization_id;
        $validated = $request->validate(['merge_contact_id' => 'required|integer']);

        $keep = MarketingContact::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->findOrFail($id);
        $duplicate = MarketingContact::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->findOrFail($validated['merge_contact_id']);

        try {
            $merger->merge($keep, $duplicate);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$duplicate->name} was merged into {$keep->name}.");
    }

    /**
     * Download the contacts matching the current filters as a CSV.
     *
     * A contact list is the most sensitive thing this module holds, so every
     * download is written to the audit trail, and any cell a spreadsheet
     * could run as a formula is neutralised.
     */
    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        $orgId = $user?->organization_id;
        $timezone = $user?->organization?->timezone ?: MarketingContact::BUSINESS_TIMEZONE;

        $query = MarketingContact::query()
            ->with('tags:id,name')
            ->when($orgId, fn ($q) => $q->where('marketing_contacts.organization_id', $orgId))
            ->search($request->input('search'))
            ->filterStatus($request->input('status'))
            ->filterInterest($request->input('interest'))
            ->filterCity($request->input('city'))
            ->filterState($request->input('state'))
            ->filterArea($request->input('area'))
            ->filterTags($request->input('tags'))
            ->filterImportBatch($request->input('import_batch'))
            ->filterOrganization($request->input('organization'))
            ->filterImportedBetween($request->input('imported_from'), $request->input('imported_to'), $timezone)
            ->orderBy('marketing_contacts.id');

        app(SecurityAudit::class)->record('marketing.contacts_exported', null, [
            'organization_id' => $orgId,
            'filters' => array_filter($request->only(['search', 'status', 'city', 'state', 'area', 'tags', 'import_batch', 'organization', 'imported_from', 'imported_to'])),
            'rows' => (clone $query)->count(),
        ]);

        /*
         * Anything a spreadsheet could run as a formula gets a leading quote.
         * A phone number such as "+91 98111 00001" is the one thing that starts
         * with "+" legitimately, and quoting it would corrupt the main column.
         */
        $safe = fn (mixed $value): string => preg_match('/^[=+\-@\t\r]/', (string) $value) && ! preg_match('/^\+[\d\s()\-]+$/', (string) $value)
            ? "'".$value
            : (string) $value;

        return response()->streamDownload(function () use ($query, $safe) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Phone', 'Organization', 'Email', 'Designation', 'Type', 'Website', 'Address', 'Area', 'City', 'State', 'Pincode', 'Source', 'Interest', 'Status', 'Tags', 'Notes', 'Consent', 'Consent recorded', 'Added']);

            $query->chunkById(500, function ($contacts) use ($out, $safe) {
                foreach ($contacts as $contact) {
                    fputcsv($out, array_map($safe, [
                        $contact->name,
                        $contact->phone,
                        $contact->organization,
                        $contact->email,
                        $contact->designation,
                        $contact->contact_type,
                        $contact->website,
                        $contact->address,
                        $contact->area,
                        $contact->city,
                        $contact->state,
                        $contact->pincode,
                        $contact->source,
                        $contact->interest_status,
                        $contact->marketing_status,
                        $contact->tags->pluck('name')->implode(', '),
                        $contact->notes,
                        $contact->consent_source ?? 'Not recorded',
                        $contact->consent_recorded_at?->toDateTimeString(),
                        $contact->created_at?->toDateTimeString(),
                    ]));
                }
            }, 'marketing_contacts.id', 'id');

            fclose($out);
        }, 'marketing-contacts-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Store new Marketing Contact.
     */
    /** The person's name, or the clinic's when only that is known. */
    protected function displayName(array $validated): string
    {
        $name = trim((string) ($validated['name'] ?? ''));

        return $name !== '' ? $name : trim((string) $validated['organization']);
    }

    /**
     * The descriptive columns, trimmed, with an empty box stored as nothing.
     *
     * @return array<string, ?string>
     */
    protected function profileFields(array $validated): array
    {
        $fields = [];

        foreach (['organization', 'email', 'designation', 'contact_type', 'website', 'address', 'area', 'city', 'state', 'pincode', 'source', 'notes'] as $field) {
            $value = trim((string) ($validated[$field] ?? ''));
            $fields[$field] = $value === '' ? null : $value;
        }

        return $fields;
    }

    public function store(StoreContactRequest $request)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;
        $validated = $request->validated();

        $normalizedPhone = PhoneNormalizer::normalize($validated['phone']);

        $contact = MarketingContact::create([
            'organization_id' => $orgId,
            'name' => $this->displayName($validated),
            'phone' => trim($validated['phone']),
            'normalized_phone' => $normalizedPhone,
            ...$this->profileFields($validated),
            'interest_status' => $validated['interest_status'] ?? 'new',
            'marketing_status' => $validated['marketing_status'] ?? 'active',
            'consent_source' => ! empty($validated['consent_confirmed']) ? 'Added by hand' : null,
            'consent_recorded_at' => ! empty($validated['consent_confirmed']) ? now() : null,
            'consent_recorded_by' => ! empty($validated['consent_confirmed']) ? $user?->id : null,
            'created_by_user_id' => $user?->id,
        ]);

        app(MarketingSuppressionService::class)->recordFormStatusChange($contact, null, $user);

        if (! empty($validated['tags'])) {
            $tagIds = $this->syncTagNames($validated['tags'], $orgId);
            $contact->tags()->sync($tagIds);
        }

        return redirect()->back()->with('success', 'Marketing contact created successfully.');
    }

    /**
     * Display single Marketing Contact details & activity log.
     */
    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $contact = MarketingContact::query()
            ->with(['tags', 'creator'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        [$activities, $stats] = $this->contactHistory($contact);

        $tags = MarketingTag::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'color']);

        return Inertia::render('Company/Marketing/Contacts/Show', [
            'contact' => $contact,
            'activities' => $activities,
            'stats' => $stats,
            'tags' => $tags,
            'conversationId' => MarketingWhatsAppConversation::query()->where('contact_id', $contact->id)->latest('last_message_at')->value('id'),
        ]);
    }

    /**
     * What has happened to this contact, newest first, plus the three headline numbers.
     *
     * The page used to show "Contact created" and a hard-coded "System Admin",
     * which said nothing about the one thing a marketer opens it for: what we
     * sent them, whether they answered, and whether they were ever opted out.
     * Everything below comes from rows that already exist.
     *
     * @return array{0: list<array<string, mixed>>, 1: array{campaigns: int, replies: int, last_contacted_at: ?string}}
     */
    protected function contactHistory(MarketingContact $contact): array
    {
        $events = collect();

        $events->push([
            'id' => 'created',
            'title' => 'Added to Marketing',
            'description' => $contact->import_id
                ? 'Imported'.($contact->importBatch?->original_filename ? " from {$contact->importBatch->original_filename}" : '')
                : 'Added by hand',
            'user' => $contact->creator?->name,
            'at' => $contact->created_at,
            'type' => 'creation',
        ]);

        $recipients = MarketingCampaignRecipient::query()
            ->where('contact_id', $contact->id)
            ->with('campaign:id,name')
            ->latest('created_at')
            ->limit(25)
            ->get();

        /*
         * The words themselves. A history that says "Campaign: Delivered" cannot answer
         * "what did we actually tell them" — the message text is read back from the
         * conversation, matched to the campaign row by its WhatsApp message id.
         */
        $messages = MarketingWhatsAppMessage::query()
            ->where('contact_id', $contact->id)
            ->latest('created_at')
            ->limit(40)
            ->get(['id', 'direction', 'body', 'provider_message_id', 'status', 'created_at', 'sent_at']);
        $bodyByProviderId = $messages->where('direction', 'outbound')->pluck('body', 'provider_message_id');

        foreach ($messages->where('direction', 'inbound') as $message) {
            $events->push([
                'id' => "message-{$message->id}",
                'title' => 'They wrote back',
                'description' => '“'.Str::limit((string) $message->safeBody(), 220).'”',
                'user' => null,
                'at' => $message->sent_at ?? $message->created_at,
                'type' => 'reply',
            ]);
        }

        foreach ($recipients as $recipient) {
            $at = $recipient->replied_at ?? $recipient->read_at ?? $recipient->delivered_at ?? $recipient->sent_at ?? $recipient->failed_at ?? $recipient->created_at;
            $outcome = match (true) {
                $recipient->replied_at !== null => 'Replied',
                $recipient->read_at !== null => 'Read it',
                $recipient->delivered_at !== null => 'Delivered',
                $recipient->sent_at !== null => 'Sent',
                $recipient->failed_at !== null => 'Failed',
                default => ucfirst((string) $recipient->status),
            };

            $events->push([
                'id' => "campaign-{$recipient->id}",
                'title' => $recipient->campaign?->name ?? 'A campaign',
                'description' => $outcome.($recipient->failure_reason ? " — {$recipient->failure_reason}" : '')
                    .(($sent = $bodyByProviderId[$recipient->provider_message_id] ?? null) ? ' · “'.Str::limit($sent, 220).'”' : ''),
                'user' => null,
                'at' => $at,
                'type' => $recipient->replied_at ? 'reply' : 'campaign',
            ]);
        }

        $logs = DB::table('marketing_contact_suppression_logs')
            ->where('contact_id', $contact->id)
            ->leftJoin('users', 'users.id', '=', 'marketing_contact_suppression_logs.changed_by_user_id')
            ->orderByDesc('marketing_contact_suppression_logs.created_at')
            ->limit(15)
            ->get(['marketing_contact_suppression_logs.id', 'new_status', 'reason', 'marketing_contact_suppression_logs.created_at as at', 'users.name as user']);

        foreach ($logs as $log) {
            $events->push([
                'id' => "status-{$log->id}",
                'title' => match ($log->new_status) {
                    'opted_out' => 'Opted out',
                    'suppressed' => 'Suppressed',
                    'active' => 'Let back in',
                    default => ucfirst(str_replace('_', ' ', (string) $log->new_status)),
                },
                'description' => str_replace('_', ' ', (string) $log->reason),
                'user' => $log->user,
                'at' => Carbon::parse($log->at),
                'type' => 'status',
            ]);
        }

        $activities = $events
            ->sortByDesc(fn (array $event) => $event['at'])
            ->take(20)
            ->values()
            ->map(fn (array $event) => [
                ...$event,
                'at' => null,
                'timestamp' => $event['at']->toIso8601String(),
            ])
            ->all();

        $stats = [
            'campaigns' => MarketingCampaignRecipient::query()->where('contact_id', $contact->id)->count(),
            'replies' => MarketingCampaignRecipient::query()->where('contact_id', $contact->id)->whereNotNull('replied_at')->count(),
            'last_contacted_at' => MarketingCampaignRecipient::query()->where('contact_id', $contact->id)->max('sent_at'),
        ];

        return [$activities, $stats];
    }

    /**
     * Update existing Marketing Contact.
     */
    public function update(UpdateContactRequest $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $contact = MarketingContact::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $validated = $request->validated();
        $normalizedPhone = PhoneNormalizer::normalize($validated['phone']);

        $oldStatus = $contact->marketing_status;

        $contact->update([
            'name' => $this->displayName($validated),
            'phone' => trim($validated['phone']),
            'normalized_phone' => $normalizedPhone,
            ...$this->profileFields($validated),
            'marketing_status' => $validated['marketing_status'],
        ]);

        app(MarketingSuppressionService::class)->recordFormStatusChange($contact, $oldStatus, $user);

        if (! empty($validated['interest_status']) && $validated['interest_status'] !== $contact->interest_status) {
            $contact->forceFill(['interest_status' => $validated['interest_status'], 'interest_changed_at' => now()])->save();
        }

        if (array_key_exists('tags', $validated)) {
            $tagIds = $this->syncTagNames($validated['tags'] ?? [], $orgId);
            $contact->tags()->sync($tagIds);
        }

        return redirect()->back()->with('success', 'Marketing contact updated successfully.');
    }

    /**
     * Soft delete Marketing Contact.
     */
    public function destroy(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $contact = MarketingContact::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $contact->delete();

        return redirect()->route('company.marketing.contacts.index')->with('success', 'Contact deleted successfully.');
    }

    /**
     * Helper to resolve/create tags by name or ID.
     */
    protected function syncTagNames(array $tags, ?int $orgId = null): array
    {
        $tagIds = [];

        foreach ($tags as $tagInput) {
            $cleanName = trim((string) $tagInput);
            if (empty($cleanName)) {
                continue;
            }

            if (is_numeric($cleanName)) {
                $tagIds[] = (int) $cleanName;

                continue;
            }

            $slug = Str::slug($cleanName);
            $tag = MarketingTag::firstOrCreate(
                [
                    'organization_id' => $orgId,
                    'slug' => $slug,
                ],
                [
                    'name' => $cleanName,
                    'color' => 'neutral',
                ]
            );

            $tagIds[] = $tag->id;
        }

        return array_unique($tagIds);
    }

    /**
     * Bulk apply or remove tag from selected contacts.
     */
    public function bulkTag(Request $request)
    {
        $user = $request->user();
        $orgId = $user->resolveOrganizationId();

        $validated = $request->validate([
            'contact_ids' => 'required|array|min:1',
            'contact_ids.*' => 'required|integer',
            'tag_name' => 'required|string|max:50',
            'action' => 'required|in:add,remove',
        ]);

        $contacts = MarketingContact::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('id', $validated['contact_ids'])
            ->get();

        if ($contacts->isEmpty()) {
            return back()->with('error', 'No valid contacts selected for tag operation.');
        }

        $tagName = trim($validated['tag_name']);
        $tag = MarketingTag::firstOrCreate(
            ['organization_id' => $orgId, 'name' => $tagName],
            ['slug' => Str::slug($tagName), 'color' => '#00A8B5']
        );

        $count = 0;
        foreach ($contacts as $contact) {
            if ($validated['action'] === 'add') {
                $contact->tags()->syncWithoutDetaching([$tag->id]);
            } else {
                $contact->tags()->detach($tag->id);
            }
            $count++;
        }

        $actionWord = $validated['action'] === 'add' ? 'added to' : 'removed from';

        return back()->with('success', "Tag '{$tagName}' {$actionWord} {$count} contacts.");
    }
}
