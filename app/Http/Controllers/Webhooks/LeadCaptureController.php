<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\MarketingContact;
use App\Models\MarketingSettings;
use App\Scopes\OrganizationScope;
use App\Services\CRM\LeadCapturePayload;
use App\Services\LeadWorkspaceService;
use App\Services\Marketing\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A door for leads that start outside the product: a website form, a Facebook or
 * Instagram lead ad (through Zapier or Make), a landing page.
 *
 * Each organisation has its own secret token in the URL, so the endpoint needs no
 * login and no connection to Meta — whatever can send an HTTP request can post a
 * lead. An unknown token is a plain 404, never a hint that tokens exist. The lead
 * goes through the same path as one typed in by hand, so it is checked for
 * duplicates, scored and assigned like any other.
 */
class LeadCaptureController extends Controller
{
    public function __construct(protected LeadWorkspaceService $workspace) {}

    public function store(Request $request, string $token, ?string $channel = null): JsonResponse
    {
        $settings = MarketingSettings::query()->where('lead_capture_token', $token)->first();

        abort_unless($settings, 404);

        if ($channel !== null) {
            return $this->fromProvider($request, $settings, $channel);
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'message' => ['nullable', 'string', 'max:2000'],
            'source' => ['nullable', 'string', 'max:40'],
        ]);

        if (blank($validated['phone'] ?? null) && blank($validated['email'] ?? null)) {
            return response()->json(['message' => 'Send a phone number or an email address so someone can reach this person.'], 422);
        }

        $contactName = $validated['contact_name'] ?? $validated['name'] ?? 'Website enquiry';
        $company = $validated['company_name'] ?? $validated['company'] ?? $contactName;

        /* Only a source the CRM knows; anything else is a website enquiry rather than a rejected lead. */
        $source = array_key_exists($validated['source'] ?? '', Lead::sources()) ? $validated['source'] : 'website';

        $orgId = (int) $settings->organization_id;

        $result = OrganizationScope::asSystem(function () use ($validated, $orgId, $contactName, $company, $source) {
            $contactId = $this->contactFor($validated['phone'] ?? null, $contactName, $company, $validated['city'] ?? null, $orgId);

            return $this->workspace->createLead(array_filter([
                'company_name' => $company,
                'contact_name' => $contactName,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'postal_code' => $validated['postal_code'] ?? null,
                'followup_notes' => $validated['message'] ?? null,
                'organization_id' => $orgId,
                'source' => $source,
                'marketing_contact_id' => $contactId,
            ], fn ($value) => $value !== null && $value !== ''));
        });

        return response()->json([
            'status' => 'received',
            'lead_id' => $result['lead']->id,
            'duplicate' => (bool) $result['duplicate_detected'],
        ], 201);
    }

    /**
     * A lead posted by a marketplace, a lead ad or a forwarded email, in the sender's own field names.
     *
     * The sender cannot be asked to change its format, so nothing here is strict: a field it
     * sends badly is dropped rather than refusing the lead. Providers retry when they do not
     * get a success answer, so the sender's own id for the lead is remembered and a repeat is
     * acknowledged without creating the lead twice.
     */
    protected function fromProvider(Request $request, MarketingSettings $settings, string $channel): JsonResponse
    {
        abort_unless(array_key_exists($channel, LeadCapturePayload::CHANNELS), 404);

        $lead = LeadCapturePayload::normalize($channel, $request->all());
        $orgId = (int) $settings->organization_id;

        if (isset($lead['email']) && ! filter_var($lead['email'], FILTER_VALIDATE_EMAIL)) {
            unset($lead['email']);
        }

        $phone = isset($lead['phone']) ? preg_replace('/[^\d+]/', '', $lead['phone']) : null;
        $phone = $phone !== null && strlen(ltrim($phone, '+')) >= 10 ? $phone : null;

        if (blank($phone) && blank($lead['email'] ?? null)) {
            return response()->json(['message' => 'No phone number or email address in this lead.'], 422);
        }

        if (isset($lead['reference']) && ! Cache::add("lead-capture:{$orgId}:{$channel}:{$lead['reference']}", true, now()->addDays(30))) {
            return response()->json(['status' => 'received', 'duplicate' => true], 200);
        }

        $contactName = $lead['name'] ?? ($lead['company'] ?? Lead::sources()[$lead['source']] ?? 'Enquiry');
        $company = $lead['company'] ?? $contactName;

        $result = OrganizationScope::asSystem(fn () => $this->workspace->createLead(array_filter([
            'company_name' => Str::limit($company, 250, ''),
            'contact_name' => Str::limit($contactName, 250, ''),
            'phone' => $phone,
            'email' => $lead['email'] ?? null,
            'address' => isset($lead['address']) ? Str::limit($lead['address'], 250, '') : null,
            'city' => $lead['city'] ?? null,
            'state' => $lead['state'] ?? null,
            'postal_code' => $lead['postal_code'] ?? null,
            'followup_notes' => isset($lead['message']) ? Str::limit($lead['message'], 2000, '') : null,
            'organization_id' => $orgId,
            'source' => $lead['source'],
            'marketing_contact_id' => $this->contactFor($phone, $contactName, $company, $lead['city'] ?? null, $orgId),
        ], fn ($value) => $value !== null && $value !== '')));

        return response()->json([
            'status' => 'received',
            'lead_id' => $result['lead']->id,
            'duplicate' => (bool) $result['duplicate_detected'],
        ], 201);
    }

    /**
     * The marketing contact for this phone, created if there is none, so the person
     * is in the contact list from the moment they enquire. Consent is recorded as
     * what it is: they wrote to us through a form.
     */
    protected function contactFor(?string $phone, string $name, string $company, ?string $city, int $orgId): ?int
    {
        if (blank($phone)) {
            return null;
        }

        $normalized = PhoneNormalizer::normalize($phone);

        $contact = MarketingContact::query()
            ->where('organization_id', $orgId)
            ->where('normalized_phone', $normalized)
            ->first();

        if (! $contact) {
            $contact = MarketingContact::create([
                'organization_id' => $orgId,
                'name' => $name,
                'phone' => $phone,
                'normalized_phone' => $normalized,
                'organization' => $company !== $name ? $company : null,
                'city' => $city,
                'marketing_status' => 'active',
                'consent_source' => 'Lead capture form',
                'consent_recorded_at' => now(),
            ]);
        }

        return $contact->id;
    }
}
