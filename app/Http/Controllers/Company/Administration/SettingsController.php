<?php

namespace App\Http\Controllers\Company\Administration;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\UserType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    /** The fields of the company profile — the seller block on every quotation and invoice. */
    private const PROFILE_FIELDS = [
        'name', 'legal_name', 'email', 'mobile', 'website', 'gst',
        'address', 'city', 'state', 'country', 'timezone',
        'upi_id', 'bank_account_name', 'bank_account_number', 'bank_ifsc', 'bank_name',
    ];

    /** Timezones the company profile offers. A validated list, not free text. */
    private const TIMEZONES = [
        'Asia/Kolkata' => 'India (IST)',
        'Asia/Dubai' => 'Dubai (GST)',
        'Asia/Singapore' => 'Singapore',
        'Europe/London' => 'London',
        'America/New_York' => 'New York',
    ];

    /**
     * The one canonical Settings destination for Company/HQ.
     *
     * Every section but General is a directory: a card that deep-links to the
     * existing, already-gated page for that concern, whose own route enforces its
     * own permission on arrival. General is the company profile itself, and carries
     * the one thing that *is* privileged here — so the editable values are sent only
     * to a reader who may change them.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        /*
         * Open to any authenticated Company user, deliberately.
         *
         * The directory discloses nothing itself. Gating it on `manage-settings` —
         * held only by Super Admin — would 403 a Marketing or People manager for
         * reaching their own module's settings through their module rail's Settings
         * icon, which is the "menu offers, route refuses" failure the rest of this
         * navigation has been fixed to avoid.
         */
        $user = $request->user();

        /*
         * "Any Company user" means any who holds at least one permission. An account with none
         * (a role that grants nothing, or no role) has no module whose settings it could be
         * reaching, so the directory is closed to it.
         */
        abort_unless($user !== null && ($user->user_type === UserType::MasterAdmin || $user->getAllPermissions()->isNotEmpty()), 403);

        /* CRM and Marketing keep their settings in their own module; old links land there. */
        $moved = ['crm' => 'company.crm.settings.index', 'marketing' => 'company.marketing.settings.index'];

        if (isset($moved[$request->input('tab')])) {
            return redirect()->route($moved[$request->input('tab')]);
        }

        $canEditCompany = Gate::allows('company.settings.manage');

        return Inertia::render('Company/Administration/Settings/Index', [
            'tab' => $request->input('tab'),
            'canEditCompany' => $canEditCompany,
            'company' => $canEditCompany ? $this->profile(Organization::provider()) : null,
            'timezones' => collect(self::TIMEZONES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    /**
     * Save the company profile.
     *
     * This is the seller on every quotation, receipt, tax invoice and credit note.
     * It sat empty — no legal name, GSTIN, address or bank — so every document went
     * out without the company's own details.
     */
    public function updateCompany(Request $request): RedirectResponse
    {
        Gate::authorize('company.settings.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'url', 'max:255'],
            'gst' => ['nullable', 'string', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'timezone' => ['nullable', Rule::in(array_keys(self::TIMEZONES))],
            'upi_id' => ['nullable', 'string', 'max:120', 'regex:/^[\w.\-]{2,}@[a-zA-Z]{2,}$/'],
            'bank_account_name' => ['nullable', 'string', 'max:255'],
            'bank_account_number' => ['nullable', 'string', 'regex:/^\d{9,18}$/'],
            'bank_ifsc' => ['nullable', 'string', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bank_name' => ['nullable', 'string', 'max:255'],
        ], [
            'gst.regex' => 'Enter the 15-character GSTIN, for example 24ABCDE1234F1Z5.',
            'bank_ifsc.regex' => 'Enter the 11-character IFSC, for example HDFC0001234.',
            'bank_account_number.regex' => 'The account number is 9 to 18 digits.',
            'upi_id.regex' => 'Enter a UPI ID such as name@bank.',
        ]);

        $company = Organization::provider();

        abort_if($company === null, 404);

        $company->update($validated);

        return back()->with('success', 'Company profile saved. New quotations and invoices will carry it.');
    }

    /** @return array<string, string|null>|null */
    private function profile(?Organization $company): ?array
    {
        if ($company === null) {
            return null;
        }

        return collect(self::PROFILE_FIELDS)
            ->mapWithKeys(fn (string $field) => [$field => $company->{$field}])
            ->all();
    }
}
