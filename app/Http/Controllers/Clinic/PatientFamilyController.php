<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientFamilyLink;
use App\Services\ClinicContext;
use App\Services\Patient\PatientFamily;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Adding and removing family members from a patient's page. Both records must
 * belong to the active clinic, and the member must be allowed to edit this one
 * and see the other.
 */
class PatientFamilyController extends Controller
{
    public function __construct(protected ClinicContext $clinicContext, protected PatientFamily $family) {}

    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $this->assertMayEdit($patient);
        $data = $request->validate([
            'relative_id' => ['required', 'integer'],
            'relation' => ['required', Rule::in(array_keys(PatientFamilyLink::RELATIONS))],
        ]);
        $relative = Patient::query()->where('clinic_id', $patient->clinic_id)->findOrFail($data['relative_id']);
        $this->authorize('view', $relative);

        try {
            $this->family->link($patient, $relative, $data['relation'], $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['relative_id' => $e->getMessage()]);
        }

        return back()->with('success', "{$relative->full_name} added to the family.");
    }

    public function destroy(Patient $patient, int $link): RedirectResponse
    {
        $this->assertMayEdit($patient);
        $found = PatientFamilyLink::query()->where('clinic_id', $patient->clinic_id)
            ->where(fn ($q) => $q->where('patient_id', $patient->id)->orWhere('relative_patient_id', $patient->id))
            ->findOrFail($link);
        $this->family->unlink($patient, $found);

        return back()->with('success', 'Removed from the family.');
    }

    private function assertMayEdit(Patient $patient): void
    {
        abort_unless($patient->clinic_id === $this->clinicContext->clinic()?->id, 404);
        $this->authorize('update', $patient);
    }
}
