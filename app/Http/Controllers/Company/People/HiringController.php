<?php

namespace App\Http\Controllers\Company\People;

use App\Http\Controllers\Controller;
use App\Models\CompanyCandidate;
use App\Models\CompanyDepartment;
use App\Models\CompanyEmployee;
use App\Models\CompanyJobOpening;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Open positions and the people applying for them. Candidates' contact details
 * are personal data, so the whole page belongs to those who manage employees.
 */
class HiringController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage-employees');

        $openings = CompanyJobOpening::with(['department:id,name', 'candidates' => fn ($query) => $query->latest('id')])
            ->orderByRaw("CASE status WHEN 'open' THEN 0 ELSE 1 END")->latest('id')->get();

        /*
         * Whoever was hired and already has a record, by the e-mail they applied with, so the page
         * offers "Add as employee" only to the people who still need one.
         */
        $onTheBooks = CompanyEmployee::query()
            ->join('users', 'users.id', '=', 'company_employees.user_id')
            ->whereIn('users.email', $openings->flatMap->candidates->where('stage', 'hired')->pluck('email')->filter()->unique()->values())
            ->pluck('company_employees.id', 'users.email');

        return Inertia::render('Company/People/Hiring', [
            'openings' => $openings
                ->map(fn (CompanyJobOpening $opening) => [
                    'id' => $opening->id,
                    'title' => $opening->title,
                    'department' => $opening->department?->name,
                    'positions' => $opening->positions,
                    'status' => $opening->status,
                    'description' => $opening->description,
                    'candidates' => $opening->candidates->map(fn (CompanyCandidate $candidate) => [
                        'id' => $candidate->id,
                        'name' => $candidate->name,
                        'email' => $candidate->email,
                        'phone' => $candidate->phone,
                        'stage' => $candidate->stage,
                        'employee_id' => $candidate->stage === 'hired' && $candidate->email ? ($onTheBooks[$candidate->email] ?? null) : null,
                        'next_step_on' => $candidate->next_step_on?->toDateString(),
                        'notes' => $candidate->notes,
                    ])->all(),
                ])->all(),
            'departments' => CompanyDepartment::orderBy('name')->get(['id', 'name']),
            'stages' => CompanyCandidate::STAGES,
        ]);
    }

    public function storeOpening(Request $request): RedirectResponse
    {
        Gate::authorize('manage-employees');

        CompanyJobOpening::create($request->validate([
            'title' => ['required', 'string', 'max:150'],
            'department_id' => ['nullable', 'exists:company_departments,id'],
            'positions' => ['required', 'integer', 'min:1', 'max:500'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]) + ['status' => 'open']);

        return back()->with('success', 'Position opened.');
    }

    public function openingStatus(Request $request, CompanyJobOpening $opening): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $opening->update($request->validate(['status' => ['required', Rule::in(['open', 'closed'])]]));

        return back()->with('success', $opening->status === 'open' ? 'Position reopened.' : 'Position closed.');
    }

    public function storeCandidate(Request $request, CompanyJobOpening $opening): RedirectResponse
    {
        Gate::authorize('manage-employees');

        if ($opening->status !== 'open') {
            throw ValidationException::withMessages(['name' => 'This position is closed. Reopen it to add people.']);
        }

        $opening->candidates()->create($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]) + ['stage' => 'applied']);

        return back()->with('success', 'Candidate added.');
    }

    public function updateCandidate(Request $request, CompanyCandidate $candidate): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $candidate->update($request->validate([
            'stage' => ['required', Rule::in(CompanyCandidate::STAGES)],
            'next_step_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]));

        $opening = $candidate->opening;

        /* Every seat filled: the position closes itself. */
        if ($candidate->stage === 'hired' && $opening->status === 'open' && $opening->candidates()->where('stage', 'hired')->count() >= $opening->positions) {
            $opening->update(['status' => 'closed']);

            return back()->with('success', 'Candidate hired. Every seat is filled, so the position is closed.');
        }

        return back()->with('success', 'Candidate updated.');
    }
}
