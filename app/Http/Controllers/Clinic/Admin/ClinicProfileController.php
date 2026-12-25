<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicMembership;
use App\Models\OrganizationSetting;
use App\Services\Clinic\BranchAccess;
use App\Services\ClinicContext;
use App\Services\Patient\ClinicSpecialties;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use App\Support\Specialty\SpecialtyRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who the clinic is: name, logo, contact, address and registration. Only the
 * name is required. Type, status and owner are shown, not edited here.
 *
 * Name, legal name, email, phone and logo live on `clinics`; the rest in
 * `organization_settings`, one row per clinic (group `clinic_profile`).
 */
class ClinicProfileController extends Controller
{
    use LinksSettingsPages;

    private const EXTRA = ['website', 'address_line1', 'address_line2', 'city', 'state', 'pincode', 'country', 'registration_number', 'gstin'];

    public function __construct(protected ClinicContext $context, protected BranchAccess $access) {}

    public function show(ClinicSpecialties $specialties, SpecialtyRegistry $registry): Response
    {
        $clinic = $this->context->clinic();
        $owner = ClinicMembership::query()->where('clinic_id', $clinic->id)->where('is_primary_owner', true)->with('user:id,name,email')->first()?->user;

        return Inertia::render('ClinicPortal/Settings/Profile', [
            'settings_links' => $this->settingsLinks($clinic),
            'profile' => [
                'name' => $clinic->name,
                'legal_name' => $clinic->legal_name,
                'contact_email' => $clinic->contact_email,
                'contact_phone' => $clinic->contact_phone,
                'logo_url' => $clinic->logo_url,
                'display_name' => $clinic->display_name,
                ...$this->extra($clinic),
            ],
            'invoice' => [
                'use_clinic_logo' => (bool) $clinic->use_clinic_logo_for_invoice,
                'logo_url' => $clinic->invoice_logo_url,
                'has_own_logo' => (bool) $clinic->invoice_logo_path,
            ],
            'facts' => [
                'status' => $clinic->status->value,
                'types' => collect($specialties->activeKeys($clinic))->map(fn (string $key) => $registry->get($key)['label'] ?? $key)->values(),
                'owner' => $owner ? ['name' => $owner->name, 'email' => $owner->email] : null,
                'timezone' => ClinicClock::timezone(),
            ],
            'canEdit' => $this->access->clinicWide(),
            'links' => ['update' => route('admin.profile.update')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->access->authorizeClinicWide();
        $clinic = $this->context->clinic();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            // SVG is left out: it can carry script and this file is public.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'use_clinic_logo_for_invoice' => ['sometimes', 'boolean'],
            'invoice_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'digits:6'],
            'country' => ['nullable', 'string', 'max:100'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/'],
        ], [
            'contact_phone.regex' => 'Enter a phone number using digits, spaces, + or -.',
            'pincode.digits' => 'A PIN code has 6 digits.',
            'gstin.regex' => 'A GSTIN has 15 characters and starts with the two-digit state code.',
        ]);

        $replaced = [];
        // Only what was sent changes, so a partial save keeps the rest.
        $columns = collect($data)->only(['name', 'legal_name', 'display_name', 'use_clinic_logo_for_invoice', 'contact_email', 'contact_phone'])->all();
        foreach (['logo' => ['logo_path', 'clinics/'.$clinic->id], 'invoice_logo' => ['invoice_logo_path', 'clinics/'.$clinic->id.'/invoice']] as $field => [$column, $folder]) {
            if ($request->hasFile($field)) {
                $replaced[] = $clinic->{$column};
                $columns[$column] = $request->file($field)->store($folder, 'public');
            }
        }

        DB::transaction(function () use ($clinic, $columns, $data) {
            $clinic->update($columns);
            OrganizationSetting::withoutGlobalScopes()->updateOrCreate(
                $this->row($clinic),
                ['value' => [...$this->extra($clinic), ...collect($data)->only(self::EXTRA)->all()]],
            );
        });

        Storage::disk('public')->delete(array_filter($replaced));

        app(SecurityAudit::class)->record('clinic.profile_updated', $clinic, ['fields' => array_keys($clinic->getChanges())]);

        return back()->with('success', 'Clinic profile saved.');
    }

    /**
     * @return array{organization_id: int, group: string, key: string}
     */
    private function row(Clinic $clinic): array
    {
        return ['organization_id' => $clinic->organization_id, 'group' => 'clinic_profile', 'key' => 'clinic_'.$clinic->id];
    }

    /**
     * @return array<string, string|null>
     */
    private function extra(Clinic $clinic): array
    {
        $stored = (array) (OrganizationSetting::withoutGlobalScopes()->where($this->row($clinic))->first()?->value ?? []);

        return array_combine(self::EXTRA, array_map(fn (string $key) => $stored[$key] ?? null, self::EXTRA));
    }
}
