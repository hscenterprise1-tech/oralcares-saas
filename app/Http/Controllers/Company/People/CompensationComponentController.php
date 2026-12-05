<?php

namespace App\Http\Controllers\Company\People;

use App\CompensationCalculationType;
use App\CompensationComponentType;
use App\Http\Controllers\Controller;
use App\Models\CompensationComponent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The lines a salary is made of: house rent allowance, provident fund and the
 * like. A component is switched off rather than deleted, because arrangements
 * and past payslips still refer to it.
 */
class CompensationComponentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('company_compensation_components', 'name')],
            'type' => ['required', Rule::enum(CompensationComponentType::class)],
            'calculation_type' => ['required', Rule::enum(CompensationCalculationType::class)],
        ], ['name.unique' => 'There is already a component with that name.']);

        CompensationComponent::create($validated + ['code' => $this->codeFor($validated['name'])]);

        return back()->with('success', "{$validated['name']} added.");
    }

    public function update(Request $request, CompensationComponent $component): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        $validated = $request->validate(['is_active' => ['required', 'boolean']]);

        $component->update($validated);

        return back()->with('success', $component->name.($component->is_active ? ' switched on.' : ' switched off.'));
    }

    /** A short, unique code for the payslip line, taken from the name. */
    private function codeFor(string $name): string
    {
        $base = Str::upper(Str::limit(Str::slug($name, '_'), 30, '')) ?: 'COMPONENT';
        $code = $base;

        for ($suffix = 2; CompensationComponent::where('code', $code)->exists(); $suffix++) {
            $code = "{$base}_{$suffix}";
        }

        return $code;
    }
}
