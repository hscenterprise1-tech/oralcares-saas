<?php

namespace App\Http\Controllers\Company\Finance;

use App\Http\Controllers\Controller;
use App\Models\CompanyRecurringExpense;
use App\Models\CompanyVendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who the company buys from, and the bills that come back on a schedule.
 * Reading takes `view-expenses`; changing anything takes `manage-expenses`.
 */
class VendorController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Company/Finance/Vendors', [
            'vendors' => CompanyVendor::query()
                ->withSum(['expenses as spent_total' => fn ($query) => $query->committed()], 'amount')
                ->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (CompanyVendor $vendor) => $vendor->only(['id', 'name', 'contact_name', 'email', 'phone', 'gstin', 'notes', 'is_active'])
                    + ['spent' => (float) $vendor->spent_total])
                ->all(),
            'recurring' => CompanyRecurringExpense::with('vendor:id,name')->orderByDesc('is_active')->orderBy('next_due_on')->get()
                ->map(fn (CompanyRecurringExpense $bill) => [
                    'id' => $bill->id,
                    'description' => $bill->description,
                    'category' => $bill->category,
                    'amount' => (float) $bill->amount,
                    'tax_amount' => (float) $bill->tax_amount,
                    'vendor_id' => $bill->vendor_id,
                    'frequency' => $bill->frequency,
                    'next_due_on' => $bill->next_due_on->toDateString(),
                    'vendor' => $bill->vendor?->name,
                    'is_active' => $bill->is_active,
                ])->all(),
            'can' => ['manage' => Gate::allows('manage-expenses')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-expenses');

        CompanyVendor::create($this->vendor($request));

        return back()->with('success', 'Vendor added.');
    }

    public function update(Request $request, CompanyVendor $vendor): RedirectResponse
    {
        Gate::authorize('manage-expenses');

        $vendor->update($this->vendor($request));

        return back()->with('success', 'Vendor saved.');
    }

    public function storeRecurring(Request $request): RedirectResponse
    {
        Gate::authorize('manage-expenses');

        $validated = $this->bill($request);

        CompanyRecurringExpense::create(array_merge($validated, [
            'anchor_day' => Carbon::parse($validated['next_due_on'])->day,
            'created_by' => $request->user()->id,
        ]));

        return back()->with('success', 'Recurring bill added. It is raised for approval on its due date.');
    }

    /** Changes apply from the next bill; expenses already raised stay as they were. */
    public function updateRecurring(Request $request, CompanyRecurringExpense $recurring): RedirectResponse
    {
        Gate::authorize('manage-expenses');

        $validated = $this->bill($request);
        $due = Carbon::parse($validated['next_due_on']);

        /* An untouched date keeps its anchor, so a 31st shown as 28 February goes back to the 31st. */
        if (! $due->isSameDay($recurring->next_due_on)) {
            $validated['anchor_day'] = $due->day;
        }

        $recurring->update($validated);

        return back()->with('success', 'Recurring bill saved.');
    }

    public function toggleRecurring(CompanyRecurringExpense $recurring): RedirectResponse
    {
        Gate::authorize('manage-expenses');

        $resume = ! $recurring->is_active;
        $due = $recurring->next_due_on;
        $today = now('Asia/Kolkata')->toDateString();

        /* Resuming must not raise every bill that was skipped while stopped. */
        while ($resume && $due->toDateString() < $today) {
            $due = $recurring->dateAfter($due);
        }

        $recurring->update(['is_active' => $resume, 'next_due_on' => $due]);

        return back()->with('success', $resume ? 'Bill resumed.' : 'Bill stopped.');
    }

    /** @return array<string, mixed> */
    private function bill(Request $request): array
    {
        $validated = $request->validate([
            'vendor_id' => ['nullable', 'exists:company_vendors,id'],
            'description' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(['software', 'infrastructure', 'marketing', 'office', 'travel', 'miscellaneous'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'tax_amount' => ['nullable', 'numeric', 'min:0', 'lte:amount'],
            'frequency' => ['required', Rule::in(array_keys(CompanyRecurringExpense::FREQUENCIES))],
            'next_due_on' => ['required', 'date', 'after_or_equal:'.now('Asia/Kolkata')->toDateString()],
        ]);

        return array_merge($validated, ['tax_amount' => $validated['tax_amount'] ?? 0]);
    }

    /** @return array<string, mixed> */
    private function vendor(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:180'],
            'phone' => ['nullable', 'string', 'max:30'],
            'gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);
    }
}
