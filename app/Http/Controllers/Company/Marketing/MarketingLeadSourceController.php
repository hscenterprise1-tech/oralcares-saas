<?php

namespace App\Http\Controllers\Company\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\MarketingLeadSource;
use App\Models\MarketingSettings;
use App\Models\MarketingWhatsAppAccount;
use App\Services\Marketing\LeadSourceTracker;
use App\Services\Marketing\MarketingSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where leads come from: tracked WhatsApp links, and the address a form or ad can post a lead to.
 */
class MarketingLeadSourceController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $request->user()->resolveOrganizationId();

        $accounts = MarketingWhatsAppAccount::query()
            ->where('organization_id', $orgId)
            ->where('status', 'connected')
            ->get(['id', 'verified_name', 'display_phone_number']);

        $sources = MarketingLeadSource::query()
            ->where('organization_id', $orgId)
            ->with('whatsappAccount:id,verified_name,display_phone_number')
            ->latest()
            ->get();

        /* How each source has done, in two grouped queries rather than two per row. */
        $chats = DB::table('marketing_whatsapp_conversations')
            ->whereIn('lead_source_id', $sources->pluck('id'))
            ->selectRaw('lead_source_id, COUNT(*) as total')
            ->groupBy('lead_source_id')
            ->pluck('total', 'lead_source_id');

        $leads = DB::table('leads')
            ->whereIn('marketing_lead_source_id', $sources->pluck('id'))
            ->whereNull('deleted_at')
            ->selectRaw('marketing_lead_source_id, COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as won', ['won'])
            ->groupBy('marketing_lead_source_id')
            ->get()
            ->keyBy('marketing_lead_source_id');

        $defaultPhone = $accounts->first()?->display_phone_number;

        $token = MarketingSettings::query()->where('organization_id', $orgId)->value('lead_capture_token');

        return Inertia::render('Company/Marketing/LeadSources/Index', [
            'sources' => $sources->map(function (MarketingLeadSource $source) use ($chats, $leads, $defaultPhone) {
                $phone = $source->whatsappAccount?->display_phone_number ?? $defaultPhone;

                return [
                    'id' => $source->id,
                    'name' => $source->name,
                    'channel' => $source->channel,
                    'code' => $source->code,
                    'whatsapp_account_id' => $source->whatsapp_account_id,
                    'prefilled_message' => $source->prefilled_message,
                    'is_active' => $source->is_active,
                    'link' => $phone ? LeadSourceTracker::link($source, $phone) : null,
                    'conversations' => (int) ($chats[$source->id] ?? 0),
                    'leads' => (int) ($leads[$source->id]->total ?? 0),
                    'won' => (int) ($leads[$source->id]->won ?? 0),
                ];
            })->values(),
            'accounts' => $accounts,
            'channels' => MarketingLeadSource::CHANNELS,
            'capture' => [
                'url' => $token ? url("/webhooks/lead-capture/{$token}") : null,
                'sources' => array_keys(Lead::sources()),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $orgId = $request->user()->resolveOrganizationId();
        $validated = $this->validated($request, $orgId);

        MarketingLeadSource::create([
            ...$validated,
            'organization_id' => $orgId,
            'code' => $this->freshCode($orgId),
        ]);

        return back()->with('success', 'Source added. Share its link and the leads it brings will be tagged.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $orgId = $request->user()->resolveOrganizationId();

        $source = MarketingLeadSource::query()->where('organization_id', $orgId)->findOrFail($id);
        $source->update($this->validated($request, $orgId));

        return back()->with('success', 'Source updated.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $orgId = $request->user()->resolveOrganizationId();

        MarketingLeadSource::query()->where('organization_id', $orgId)->findOrFail($id)->delete();

        return back()->with('success', 'Source removed. Leads it already brought keep their channel.');
    }

    /**
     * Mint a new capture address. The old one stops working at once, which is the point:
     * it is how a leaked address is shut.
     */
    public function regenerateToken(Request $request): RedirectResponse
    {
        $orgId = $request->user()->resolveOrganizationId();

        $settings = app(MarketingSettingsService::class)->getSettings($orgId);
        $settings->forceFill(['lead_capture_token' => Str::random(40)])->save();

        return back()->with('success', 'New capture address created. Update anything that posted to the old one.');
    }

    /**
     * @return array{name: string, channel: string, whatsapp_account_id: ?int, prefilled_message: ?string, is_active: bool}
     */
    protected function validated(Request $request, int $orgId): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'channel' => ['required', Rule::in(array_keys(MarketingLeadSource::CHANNELS))],
            'whatsapp_account_id' => ['nullable', Rule::exists('marketing_whatsapp_accounts', 'id')->where('organization_id', $orgId)],
            'prefilled_message' => ['nullable', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return [
            'name' => trim($data['name']),
            'channel' => $data['channel'],
            'whatsapp_account_id' => $data['whatsapp_account_id'] ?? null,
            'prefilled_message' => filled($data['prefilled_message'] ?? null) ? trim($data['prefilled_message']) : null,
            'is_active' => $data['is_active'] ?? true,
        ];
    }

    /** A short code people will not misread aloud: no 0/O or 1/I. */
    protected function freshCode(int $orgId): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (MarketingLeadSource::query()->where('organization_id', $orgId)->where('code', $code)->exists());

        return $code;
    }
}
