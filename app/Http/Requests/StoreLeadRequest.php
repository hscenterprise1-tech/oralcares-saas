<?php

namespace App\Http\Requests;

use App\ContactRole;
use App\FacilityType;
use App\HealthcareSpecialty;
use App\LeadPriority;
use App\LeadStatus;
use App\LostReason;
use App\Models\CompanyPlan;
use App\Models\Lead;
use App\Rules\IndianMobile;
use App\Support\Specialty\PlanSpecialty;
use App\UserType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLeadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        /*
         * The permission is checked here, before any field is validated, so a user who may not
         * create deals learns nothing about the fields or about which deals already exist.
         */
        return ($user->user_type === UserType::MasterAdmin || $user->user_type === UserType::CompanyUser)
            && Gate::forUser($user)->allows('create', Lead::class);
    }

    /**
     * An untouched optional choice arrives as an empty value, not as no value.
     *
     * The create form sends `source: ''` when nobody picked where the deal came
     * from, and `sometimes|required` reads a present-but-empty key as a missing
     * answer — so a deal with every required field filled in was refused for a
     * field the page calls optional. A blank here means "not chosen", so the key
     * is dropped and the defaults apply.
     */
    protected function prepareForValidation(): void
    {
        $blank = collect(['source', 'status', 'priority'])
            ->filter(fn (string $key) => $this->has($key) && blank($this->input($key)))
            ->all();

        if ($blank !== []) {
            $this->replace($this->except($blank));
        }

        if (($mobile = IndianMobile::normalize($this->input('phone'))) !== null) {
            $this->merge(['phone' => $mobile]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            /*
             * The five answers a rep has at the end of a first call, and the
             * five the pipeline cannot work without.
             *
             * `phone` and `city` were nullable, which let a deal be created
             * with no way to ring it back and no territory — and since the
             * duplicate check keys on phone, email and company name, a lead
             * with none of them is unmatchable against anything. `email` stays
             * optional because a doctor on a first call frequently will not
             * give one.
             */
            'company_name' => 'required|string|max:255',
            'contact_name' => 'required|string|max:255',
            'phone' => ['required', 'string', new IndianMobile],
            'city' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            /* Won is reached through a paid quotation, never typed in on the day the deal is created. */
            'status' => ['sometimes', 'required', Rule::enum(LeadStatus::class), Rule::notIn([LeadStatus::Won->value])],
            'priority' => ['sometimes', 'required', Rule::enum(LeadPriority::class)],
            'source' => ['sometimes', 'required', 'string', Rule::in(array_keys(Lead::sources()))],
            'organization_type' => 'nullable|string|max:255',
            'branch_count' => 'nullable|integer|min:1',
            'assigned_user_id' => 'nullable|integer|exists:users,id',
            'address' => 'nullable|string|max:255',
            'area' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:20',
            'notes' => 'nullable|string',
            'next_followup_at' => 'nullable|date',
            'marketing_contact_id' => 'nullable|integer',
            'marketing_campaign_id' => 'nullable|integer',
            'competitors' => 'nullable|string',
            'product_interest' => 'nullable|array',
            'product_interest.*' => 'string',

            /*
             * Two questions the schema has always had room for and no form ever
             * asked. `organization_size` feeds the lead score; whether their
             * data has to be migrated is the first thing implementation wants
             * to know and it belongs beside the software being replaced.
             */
            'organization_size' => 'nullable|string|max:40',
            'migration_required' => 'nullable|boolean',
            'lost_reason' => ['nullable', Rule::enum(LostReason::class)],

            /*
             * What the clinic practises.
             *
             * The plural is what the form sends; the legacy singular is kept
             * accepted so the public intake form and anything else already
             * posting it keeps working unchanged.
             */
            /*
             * What kind of place this is.
             *
             * `leads.facility_type` is cast to `FacilityType`, rendered on the
             * Deals list and the Deal 360 masthead, and was accepted by no
             * request in the application — so the archetype badge could only
             * ever show what a seeder had put there. Validated against the enum
             * rather than as a loose string, because the cast throws a
             * `ValueError` on anything outside it and that is a 500 for a
             * dropdown.
             */
            'facility_type' => ['nullable', Rule::enum(FacilityType::class)],
            'healthcare_specialty' => 'nullable|string|max:255',
            'healthcare_specialties' => 'required|array|min:1|max:12',
            'healthcare_specialties.*' => [Rule::enum(HealthcareSpecialty::class)],

            // Qualification — columns that have existed with no form behind them.
            'current_software' => 'nullable|string|max:255',
            'deployment_preference' => 'nullable|string|max:255',
            'expected_go_live_date' => 'nullable|date',
            'required_modules' => 'nullable|array|max:40',
            'required_modules.*' => 'string|max:120',
            'required_integrations' => 'nullable|array|max:40',
            'required_integrations.*' => 'string|max:120',

            // Commercial.
            'assigned_team_id' => 'nullable|integer|exists:teams,id',
            'selected_plan_id' => 'nullable|integer|exists:company_plans,id',
            'probability_to_close' => 'nullable|integer|min:0|max:100',
            'expected_users' => 'nullable|integer|min:0',

            /*
             * The primary contact, written as a real Contact row rather than
             * three loose columns on the lead. The lead keeps its own
             * contact_name/email/phone in step, because the list, the
             * duplicate check and every existing query read those.
             */
            'contact.job_title' => 'nullable|string|max:120',
            'contact.whatsapp' => 'nullable|string|max:32',
            'contact.decision_role' => ['nullable', Rule::enum(ContactRole::class)],

            /*
             * Branches the prospect already runs.
             *
             * `branch_count` stays the headline figure a rep can give before
             * they have details; these are the details when they do.
             */
            'branches' => 'nullable|array|max:50',
            'branches.*.name' => 'required_with:branches|string|max:255',
            'branches.*.is_main' => 'nullable|boolean',
            'branches.*.address' => 'nullable|string|max:255',
            'branches.*.area' => 'nullable|string|max:255',
            'branches.*.city' => 'nullable|string|max:255',
            'branches.*.state' => 'nullable|string|max:255',
            'branches.*.country' => 'nullable|string|max:255',
            'branches.*.postal_code' => 'nullable|string|max:20',
            'branches.*.contact_name' => 'nullable|string|max:255',
            'branches.*.phone' => 'nullable|string|max:32',
            'branches.*.email' => 'nullable|email|max:255',

            /*
             * What the site can actually handle.
             *
             * These four columns have existed on `lead_branches` since the
             * healthcare architecture work, are summed into the facility
             * footprint by `DealDomainPresenter::facility()` and rendered as the
             * branch matrix on Deal 360 — and nothing but the preview seeder
             * has ever written them. Every capacity figure a rep has seen in
             * this product was seed data.
             *
             * Nullable rather than defaulted to zero: a physiotherapy chain has
             * no beds and a solo clinic has no theatres. "Nobody asked" and
             * "the answer was none" are different facts, and the presenter
             * already renders them differently.
             */
            'branches.*.doctor_count' => 'nullable|integer|min:0|max:10000',
            'branches.*.bed_count' => 'nullable|integer|min:0|max:10000',
            'branches.*.treatment_station_count' => 'nullable|integer|min:0|max:10000',
            'branches.*.operation_theatre_count' => 'nullable|integer|min:0|max:10000',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.not_in' => 'A new deal cannot start as Won. It is won once its quotation is approved and paid.',
        ];
    }

    /**
     * Rules that need to see more than one field at a time.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            /*
             * A deal belongs to a person or to a team, never both — the model
             * throws on the combination, and an uncaught throw is a 500 for
             * somebody who simply filled in two dropdowns.
             */
            if (filled($this->input('assigned_user_id')) && filled($this->input('assigned_team_id'))) {
                $validator->errors()->add(
                    'assigned_team_id',
                    'A deal goes to a person or to a team, not both. Clear one of them.'
                );
            }

            $specialties = $this->input('healthcare_specialties', []);

            /*
             * "Multi-specialty" is a claim that there are several, so on its
             * own it says nothing about what the clinic actually does.
             */
            if (is_array($specialties)
                && in_array(HealthcareSpecialty::MultiSpecialty->value, $specialties, true)
                && count($specialties) < 2) {
                $validator->errors()->add(
                    'healthcare_specialties',
                    'Pick the specialties this multi-specialty organisation covers.'
                );
            }

            /* A Dental deal cannot be created already holding the Physio package. */
            if (filled($this->input('selected_plan_id')) && is_array($specialties)) {
                $plan = CompanyPlan::find($this->input('selected_plan_id'));
                $fit = app(PlanSpecialty::class);

                if ($plan && ! $fit->fitsSpecialties($plan, $specialties)) {
                    $validator->errors()->add('selected_plan_id', $fit->refusal($plan, $specialties));
                }
            }

            // At most one branch may be the main site.
            $branches = $this->input('branches', []);

            if (is_array($branches)) {
                $mains = collect($branches)->filter(fn ($b) => filter_var($b['is_main'] ?? false, FILTER_VALIDATE_BOOL))->count();

                if ($mains > 1) {
                    $validator->errors()->add('branches', 'Only one branch can be the main site.');
                }
            }
        });
    }
}
