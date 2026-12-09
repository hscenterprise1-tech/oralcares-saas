<?php

namespace App\Http\Controllers\Company\Crm;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Services\CRM\LeadMergeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LeadMergeController extends Controller
{
    /**
     * Deals in the same organisation that could be the same customer.
     */
    public function candidates(Request $request, Lead $lead): JsonResponse
    {
        Gate::authorize('update', $lead);

        $term = trim((string) $request->input('q'));
        abort_if(mb_strlen($term) < 2, 200, '[]');

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return response()->json(
            Lead::query()
                ->where('organization_id', $lead->organization_id)
                ->whereKeyNot($lead->id)
                ->where(fn ($q) => $q->where('company_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)->orWhere('contact_name', 'like', $like))
                ->orderBy('company_name')
                ->limit(8)
                ->get(['id', 'company_name', 'contact_name', 'phone', 'city', 'status'])
                ->map(fn (Lead $candidate) => [
                    'id' => $candidate->id,
                    'company_name' => $candidate->company_name,
                    'contact_name' => $candidate->contact_name,
                    'phone' => $candidate->phone,
                    'city' => $candidate->city,
                    'status' => $candidate->status?->value ?? (string) $candidate->status,
                ])
        );
    }

    /**
     * Fold the chosen duplicate into this deal.
     */
    public function store(Request $request, Lead $lead, LeadMergeService $merger)
    {
        /* Who may merge is settled before the body is read, so a refusal says nothing about the fields or the target. */
        Gate::authorize('update', $lead);

        $validated = $request->validate(['merge_lead_id' => 'required|integer']);

        $duplicate = Lead::query()->where('organization_id', $lead->organization_id)->findOrFail($validated['merge_lead_id']);

        Gate::authorize('update', $duplicate);

        $merger->merge($lead, $duplicate, $request->user());

        return back()->with('success', "{$duplicate->company_name} was merged into {$lead->company_name}.");
    }
}
