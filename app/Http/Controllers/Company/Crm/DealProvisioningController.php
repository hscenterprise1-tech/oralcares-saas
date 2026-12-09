<?php

namespace App\Http\Controllers\Company\Crm;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Services\Provisioning\ClinicProvisioning;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The one button that starts clinic setup again for a deal whose earlier setup was cancelled.
 *
 * It is not a retry: a retry resumes a failed run, this creates a new run, and only when the deal is
 * Won, every earlier run was cancelled, no clinic exists and the approved bill is paid in full again.
 * The service decides that under a lock, so a double click starts one run and refuses the second.
 */
class DealProvisioningController extends Controller
{
    public function replace(Request $request, Lead $lead, ClinicProvisioning $provisioning): RedirectResponse
    {
        Gate::authorize('cs.accounts.manage');
        Gate::authorize('view', $lead);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Confirm that you want to start the clinic setup again.']);

        try {
            $provisioning->startReplacement($lead, $request->user(), $validated['reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['provisioning' => $e->getMessage()]);
        }

        return back()->with('success', 'Clinic setup has been started again as a new run.');
    }
}
