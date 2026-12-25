<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\ClinicPermission;
use App\Exceptions\OwnerModeRequired;
use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\PaymentMethod;
use App\Services\Billing\BranchPayments;
use App\Services\Billing\ClinicFees;
use App\Services\ClinicContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where each branch's patients pay: the UPI ID and the accepted payment
 * methods, with the clinic's as the fallback. Before a UPI ID changes, the page
 * says how many unpaid bills still pay into the old one; those bills keep it
 * unless the owner asks to move them. Changes are the owner's (or an
 * all-branch administrator's), after a password confirmation (`BranchPayments`).
 */
class BranchPaymentController extends Controller
{
    use LinksSettingsPages;

    public function __construct(protected ClinicContext $context, protected BranchPayments $payments, protected ClinicFees $fees) {}

    public function index(Request $request): Response
    {
        $clinic = $this->context->clinic();
        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->orderBy('name')->get();

        // How much is still unpaid is billing information; how many bills a change would touch is not.
        $seesMoney = $request->user()->hasClinicPermission(ClinicPermission::BillingView);
        $impact = fn (?Branch $branch): array => ($seesMoney ? [] : ['amount' => null]) + $this->payments->impact($clinic, $branch);

        return Inertia::render('ClinicPortal/Settings/BranchPayments', [
            'settings_links' => $this->settingsLinks($clinic),
            'can_change' => $this->fees->mayChange($request->user(), $clinic),
            'clinic_scope' => ['upi_id' => ($clinic->billing_config ?? [])['upi_id'] ?? null, 'impact' => $impact(null), 'methods' => $this->payments->methodKeys($clinic, null)],
            'branches' => $branches->map(fn (Branch $branch) => [
                'id' => $branch->id, 'name' => $branch->name, 'upi_id' => $branch->getAttribute('upi_id'),
                'methods' => (array) ($branch->getAttribute('payment_methods') ?? []),
                'impact' => $impact($branch),
            ])->all(),
            'method_options' => array_map(fn (PaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()], array_values(array_filter(PaymentMethod::cases(), fn (PaymentMethod $m) => $m !== PaymentMethod::Advance))),
            'links' => ['update' => route('admin.settings.branch-payments.update')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $clinic = $this->context->clinic();
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'upi_id' => ['nullable', 'string', 'max:120', 'regex:/^[\w.\-]{2,}@[a-zA-Z][a-zA-Z0-9]+$/'],
            'migrate_open_links' => ['sometimes', 'boolean'],
            'methods' => ['nullable', 'array'],
            'methods.*' => ['string', Rule::in(array_map(fn (PaymentMethod $m) => $m->value, PaymentMethod::cases()))],
        ], ['upi_id.regex' => 'Enter a UPI ID such as clinicname@bank.']);
        $branch = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->findOrFail($data['branch_id']);

        try {
            if (array_key_exists('upi_id', $data) && ($data['upi_id'] ?: null) !== ($branch->getAttribute('upi_id') ?: null)) {
                $this->payments->changeUpi($clinic, $branch, $request->user(), $data['upi_id'], (bool) ($data['migrate_open_links'] ?? false));
            }
            if (array_key_exists('methods', $data)) {
                $this->payments->changeMethods($clinic, $branch, $request->user(), $data['methods']);
            }
        } catch (OwnerModeRequired $e) {
            throw $e; // the password prompt, not a refusal
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        return back()->with('success', 'Saved.');
    }
}
