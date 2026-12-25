<?php

namespace App\Http\Controllers\Company\Crm;

use App\Http\Controllers\Controller;
use App\Services\CRM\CrmSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CrmSettingsController extends Controller
{
    public function __construct(protected CrmSettingsService $settings) {}

    /**
     * The CRM's own settings. Anyone in the CRM may open the page for its links;
     * the figures themselves are sent only to somebody allowed to change them.
     */
    public function index(): Response
    {
        return Inertia::render('Company/Crm/Settings/Index', [
            'settings' => Gate::allows('company.crm.settings.manage') ? $this->settings->forPage() : null,
        ]);
    }

    /**
     * Save how the sales side behaves. A blank figure goes back to the built-in
     * default, so nothing here can leave a rule half-configured.
     */
    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('company.crm.settings.manage');

        $validated = $request->validate([
            'stale_lead_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'discount_approval_enabled' => ['required', 'boolean'],
            'discount_approval_percent' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'trial_default_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'trial_max_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'remind_clients_of_demos' => ['required', 'boolean'],
            'send_rep_daily_agenda' => ['required', 'boolean'],
            'ask_demo_feedback' => ['required', 'boolean'],
            'welcome_new_leads' => ['sometimes', 'boolean'],
            'chase_uncontacted_leads' => ['sometimes', 'boolean'],
            'nudge_quotations' => ['sometimes', 'boolean'],
            'send_manager_digest' => ['sometimes', 'boolean'],
            'archive_cold_leads' => ['sometimes', 'boolean'],
            'read_whatsapp_addresses' => ['sometimes', 'boolean'],
        ]);

        $default = $validated['trial_default_days'] ?? (int) config('crm.trial_default_days', 14);
        $longest = $validated['trial_max_days'] ?? (int) config('crm.trial_max_days', 90);

        if ($longest < $default) {
            throw ValidationException::withMessages([
                'trial_max_days' => 'The longest trial cannot be shorter than the standard trial.',
            ]);
        }

        $this->settings->update(null, $validated);

        return back()->with('success', 'CRM settings saved.');
    }
}
