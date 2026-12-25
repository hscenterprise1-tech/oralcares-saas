<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\RegisterPatientRequest;
use App\Http\Requests\Patient\UpdatePatientRequest;
use App\Models\Appointment;
use App\Models\AttachedDocument;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ConsentRecord;
use App\Models\DeletionRequest;
use App\Models\Patient;
use App\Models\PatientDoctorAssignment;
use App\Models\PatientMerge;
use App\Models\PatientProfile;
use App\Models\PatientTimelineEvent;
use App\Models\User;
use App\PatientStatus;
use App\Services\Billing\CheckInCharges;
use App\Services\Clinical\ClinicalCatalogue;
use App\Services\Clinical\ClinicalContextResolver;
use App\Services\Clinical\ClinicalPrivacy;
use App\Services\ClinicContext;
use App\Services\Governance\DeletionGovernance;
use App\Services\MedicalHistoryService;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Patient\ClinicSpecialties;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientBranchActivityRecorder;
use App\Services\Patient\PatientClinicalEntries;
use App\Services\Patient\PatientDirectory;
use App\Services\Patient\PatientDirectoryAudience;
use App\Services\Patient\PatientDirectoryFigures;
use App\Services\Patient\PatientMergeReversal;
use App\Services\Patient\PatientRegistrar;
use App\Services\Patient\PatientSearch;
use App\Services\PatientDuplicateDetectionService;
use App\Services\PatientFieldConfigService;
use App\Services\Reception\IntakeOutcome;
use App\Services\Reception\IntakeSubmissions;
use App\Services\Reception\PatientFlowConfigService;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Reception\VisitContext;
use App\Services\Security\Malware\ScannedUploadIntake;
use App\Services\Security\Malware\UploadRejectedException;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\Clinical\DefaultClinicalCatalogue;
use App\Support\ClinicClock;
use App\Support\ClinicFrontend;
use App\Support\Specialty\SpecialtyRegistry;
use App\VisitPriority;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PatientController extends Controller
{
    public function __construct(
        protected ClinicContext $clinicContext,
        protected PatientDuplicateDetectionService $duplicateDetector,
        protected PatientRegistrar $registrar,
        protected PatientClinicalEntries $clinicalEntries,
        protected ClinicalCatalogue $catalogue,
        protected ClinicalPrivacy $privacy,
        protected MedicalHistoryService $medicalHistoryService,
        protected PatientFieldConfigService $fieldConfigService,
        protected PatientBranchAccess $branchAccess,
        protected PatientDirectory $directory,
        protected ClinicSpecialties $clinicSpecialties,
        protected SpecialtyRegistry $specialtyRegistry,
        protected ClinicalContextResolver $contextResolver,
    ) {}

    /**
     * Display the searchable, paginated Patient Directory.
     */
    /**
     * The patient directory: the clinic-wide record, searched and filtered on
     * the server (`PatientDirectory`: clinic-leading indexed queries, prefix
     * search, branch restriction, keyset pages, batched columns). No COUNT,
     * no offset paging, nothing filtered in the browser.
     */
    public function index(Request $request, PatientDirectoryAudience $audience): Response
    {
        $this->authorize('viewAny', Patient::class);

        $clinic = $this->clinicContext->clinic();
        if (! $clinic) {
            abort(403, 'No active clinic selected.');
        }

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'specialty' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['nullable', 'integer'],
            'practitioner_id' => ['nullable', 'regex:/^(none|\d{1,18})$/'],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other'])],
            'status' => ['nullable', 'string'],
            'treatment_status' => ['nullable', 'string', Rule::in(['ongoing', 'completed', 'not_started'])],
            'active_care' => ['nullable', 'boolean'],
            'patient_type' => ['nullable', 'string', Rule::in(['new', 'repeat'])],
            'age_min' => ['nullable', 'integer', 'min:0', 'max:130'],
            'age_max' => array_values(array_filter(['nullable', 'integer', 'min:0', 'max:130', $request->filled('age_min') ? 'gte:age_min' : null])),
            'registered_from' => ['nullable', 'date'],
            'registered_to' => array_values(array_filter(['nullable', 'date', $request->filled('registered_from') ? 'after_or_equal:registered_from' : null])),
            'last_visit_from' => ['nullable', 'date'],
            'last_visit_to' => array_values(array_filter(['nullable', 'date', $request->filled('last_visit_from') ? 'after_or_equal:last_visit_from' : null])),
            'has_due' => ['nullable', 'boolean'],
            'follow_up_due' => ['nullable', 'boolean'],
            'view' => ['nullable', Rule::in(PatientDirectoryAudience::VIEWS)],
            // The earlier "My patients / All patients" switch, kept for old links.
            'tab' => ['nullable', Rule::in(['mine', 'all'])],
            'sort' => ['nullable', Rule::in(PatientDirectory::SORTS)],
            'cursor' => ['nullable', 'string', 'max:500'],
        ]);

        $who = $audience->audience();
        $view = $audience->resolveView($validated['view'] ?? $validated['tab'] ?? null);
        $scope = $audience->filtersFor($view);
        // In a doctor's own list the doctor is the filter; nobody else's patients can be asked for.
        $practitioner = isset($scope['own_doctor_id']) ? null : ($validated['practitioner_id'] ?? null);

        $filters = array_filter([
            'q' => trim((string) ($validated['q'] ?? '')),
            'specialty' => $validated['specialty'] ?? null,
            'branch_id' => isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'practitioner_id' => $practitioner,
            'gender' => $validated['gender'] ?? null,
            'status' => in_array($validated['status'] ?? null, PatientStatus::working(), true) ? $validated['status'] : null,
            'treatment_status' => $validated['treatment_status'] ?? null,
            'active_care' => ($validated['active_care'] ?? false) ? true : null,
            'patient_type' => $validated['patient_type'] ?? null,
            'age_min' => isset($validated['age_min']) ? (int) $validated['age_min'] : null,
            'age_max' => isset($validated['age_max']) ? (int) $validated['age_max'] : null,
            'registered_from' => $validated['registered_from'] ?? null,
            'registered_to' => $validated['registered_to'] ?? null,
            'last_visit_from' => $validated['last_visit_from'] ?? null,
            'last_visit_to' => $validated['last_visit_to'] ?? null,
            // Who owes money is billing information: ignored for anyone who may not see bills.
            'has_due' => ($validated['has_due'] ?? false) && $request->user()->hasClinicPermission(ClinicPermission::BillingView) ? true : null,
            'follow_up_due' => ($validated['follow_up_due'] ?? false) ? true : null,
            'sort' => ($validated['sort'] ?? 'newest') === 'newest' ? null : $validated['sort'],
        ], fn ($value) => $value !== null && $value !== '');

        $canSeeContact = $audience->canSeeContact($request->user());
        $canSeeBilling = $request->user()->hasClinicPermission(ClinicPermission::BillingView);

        return Inertia::render('ClinicPortal/Patients/Index', [
            'patients' => $this->directory->page($clinic->id, [...$filters, ...$scope], $validated['cursor'] ?? null, PatientDirectory::PER_PAGE, $canSeeContact, $canSeeBilling, $this->privacy->canViewSafety($request->user()), $this->privacy->canViewTreatments($request->user())),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'status' => $filters['status'] ?? '',
                'specialty' => $filters['specialty'] ?? '',
                'branch_id' => isset($filters['branch_id']) ? (string) $filters['branch_id'] : '',
                'practitioner_id' => isset($filters['practitioner_id']) ? (string) $filters['practitioner_id'] : '',
                'gender' => $filters['gender'] ?? '',
                'treatment_status' => $filters['treatment_status'] ?? '',
                'active_care' => isset($filters['active_care']) ? '1' : '',
                'patient_type' => $filters['patient_type'] ?? '',
                'age_min' => isset($filters['age_min']) ? (string) $filters['age_min'] : '',
                'age_max' => isset($filters['age_max']) ? (string) $filters['age_max'] : '',
                'registered_from' => $filters['registered_from'] ?? '',
                'registered_to' => $filters['registered_to'] ?? '',
                'last_visit_from' => $filters['last_visit_from'] ?? '',
                'last_visit_to' => $filters['last_visit_to'] ?? '',
                'has_due' => isset($filters['has_due']) ? '1' : '',
                'follow_up_due' => isset($filters['follow_up_due']) ? '1' : '',
                'view' => $view,
                'sort' => $filters['sort'] ?? '',
            ],
            'options' => [
                'specialties' => $this->specialtyOptions($clinic),
                'statuses' => [
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'inactive', 'label' => 'Inactive'],
                ],
                'views' => $audience->views(),
                'doctors' => collect(ClinicEmployee::activePractitioners($clinic->id))->map(fn (array $doctor) => ['id' => $doctor['id'], 'name' => $doctor['name']])->all(),
            ],
            'audience' => $who,
            'today' => ClinicClock::now()->toDateString(),
            'figures' => Inertia::defer(fn () => app(PatientDirectoryFigures::class)->for($clinic->id, $canSeeBilling)),
            'isPractitioner' => $who === PatientDirectoryAudience::DOCTOR,
            'can' => [
                'create' => $request->user()->can('create', Patient::class),
                'billing' => $canSeeBilling,
            ],
            // Only pages that are built (`ClinicFrontend`); a page still to come is not linked.
            'links' => [
                'index' => route('clinic.patients.index'),
                'profile' => ClinicFrontend::available('clinic.patients.show') ? route('clinic.patients.show', ['patient' => '__ID__']) : null,
                'create' => ClinicFrontend::available('clinic.patients.create') && $request->user()->can('create', Patient::class) ? route('clinic.patients.create') : null,
                'deleted' => app(OwnerMode::class)->isOwner() ? route('clinic.patients.deleted', [], false) : null,
                // Doctor cover, for whoever may give it.
                'coverage' => in_array('command_center', app(ClinicAccess::class)->workspaces(), true) ? route('clinic.coverage.index') : null,
            ],
        ]);
    }

    /**
     * The registration page: identity, contact, the clinic context (the
     * clinic's active specialties, the branch registering), medical flags.
     */
    public function create(): Response
    {
        $this->authorize('create', Patient::class);

        $clinic = $this->clinicContext->clinic();

        return Inertia::render('ClinicPortal/Patients/Create', [
            ...$this->formOptions($clinic),
            'branch' => ($branch = $this->clinicContext->branch()) ? ['id' => $branch->id, 'name' => $branch->display_name ?: $branch->name] : null,
            'form' => $clinic ? $this->registrationForm($clinic, request()->user()) : null,
            'can' => ['documents' => request()->user()->hasClinicPermission(ClinicPermission::DocumentsManage)],
            'links' => ['index' => route('clinic.patients.index')],
        ]);
    }

    /**
     * What the shared registration fields need, in the same shape as New
     * Case's configuration (`ReceptionController::intake`) but for the full
     * page: its field settings, the clinic's catalogue, the allergy-status
     * rule and whether this member may record clinical facts.
     *
     * @return array<string, mixed>
     */
    private function registrationForm(Clinic $clinic, User $user): array
    {
        $item = fn (array $entry) => collect($entry)->only(['key', 'name', 'category', 'severity', 'specialty_keys', 'practice_area_keys', 'required'])->all();
        $fieldSpecialties = collect($this->fieldConfigService->definitions($clinic))->map(fn (array $definition) => $definition['specialties']);
        $quickCare = app(PatientFlowConfigService::class)->quickCare($clinic);
        $canRecord = $this->privacy->canRecordAtRegistration($user);

        return [
            'fields' => collect($this->fieldConfigService->effective($clinic, $user, null, PatientFieldConfigService::SURFACE_FULL_PAGE))
                ->map(fn (array $field, string $name) => [...$field, 'specialties' => $fieldSpecialties[$name] ?? null])->all(),
            'catalogue' => [
                'conditions' => array_map($item, $this->catalogue->effective($clinic->id, DefaultClinicalCatalogue::KIND_CONDITION)),
                'allergies' => array_map($item, $this->catalogue->effective($clinic->id, DefaultClinicalCatalogue::KIND_ALLERGY)),
                'medications' => array_map($item, $this->catalogue->effective($clinic->id, DefaultClinicalCatalogue::KIND_MEDICATION)),
                'surgical_history' => array_map($item, $this->catalogue->effective($clinic->id, DefaultClinicalCatalogue::KIND_SURGERY)),
                'family_history' => array_map($item, $this->catalogue->effective($clinic->id, DefaultClinicalCatalogue::KIND_FAMILY_HISTORY)),
                'alerts' => $quickCare['alerts'] && $canRecord && $this->fieldConfigService->roleAllowed($user, $quickCare['alert_roles'])
                    ? array_map($item, $this->catalogue->effective($clinic->id, DefaultClinicalCatalogue::KIND_ALERT)) : [],
            ],
            'quick_care' => ['allergy_status' => $quickCare['allergy_status']],
            'can' => ['record_clinical' => $canRecord],
        ];
    }

    /**
     * The edit page: the same form as registration, pre-filled. Specialty
     * membership and status are shown, not edited here (membership comes from
     * explicit acts; status from governed actions). A merged record opens its
     * survivor.
     */
    public function edit(Patient $patient): Response|RedirectResponse
    {
        $clinic = $this->clinicContext->clinic();
        if (! $clinic || $patient->clinic_id !== $clinic->id) {
            abort(404);
        }
        if ($patient->status === PatientStatus::Merged) {
            $survivorId = PatientMerge::query()->where('clinic_id', $clinic->id)->where('source_patient_id', $patient->id)->latest('id')->value('survivor_patient_id');

            return redirect()->route('clinic.patients.show', $survivorId ?? $patient->id)->with('warning', 'That record was merged into this patient; edit this one instead.');
        }
        $this->authorize('update', $patient);

        $patient->load(['profile', 'medicalHistory', 'alerts', 'currentPractitioner']);
        $canViewClinical = $this->privacy->canViewDetail(request()->user());
        $enrolled = DB::table('patient_specialties as ps')->join('clinic_specialties as cs', 'cs.id', '=', 'ps.clinic_specialty_id')
            ->where('ps.clinic_id', $clinic->id)->where('ps.patient_id', $patient->id)->where('ps.status', 'active')
            ->pluck('cs.specialty_key')->values()->all();

        $documents = AttachedDocument::query()
            ->where('patient_id', $patient->id)
            ->where('clinic_id', $clinic->id)
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->get(['id', 'file_name', 'document_type', 'file_size_bytes', 'created_at'])
            ->map(fn ($doc) => [
                'id' => $doc->id,
                'file_name' => $doc->file_name,
                'document_type' => $doc->document_type,
                'size_bytes' => $doc->file_size_bytes,
                'created_at' => $doc->created_at?->toDateString(),
                'download_url' => route('clinic.patients.documents.download', [$patient->id, $doc->id]),
            ])->values()->all();

        return Inertia::render('ClinicPortal/Patients/Edit', [
            'patient' => [
                'id' => $patient->id,
                'uhid' => $patient->uhid,
                'status' => $patient->status?->value ?? 'active',
                'first_name' => $patient->first_name ?? '',
                'middle_name' => $patient->middle_name ?? '',
                'last_name' => $patient->last_name ?? '',
                'gender' => $patient->gender ?? '',
                'date_of_birth' => $patient->date_of_birth?->format('Y-m-d') ?? '',
                // Age is derived from the date of birth when there is one; a stored age only stands in without it.
                'age' => $patient->age,
                'age_is_estimated' => $patient->date_of_birth === null && $patient->age !== null,
                'blood_group' => $patient->blood_group ?? '',
                'phone' => $patient->phone ?? '',
                'alternate_phone' => $patient->alternate_phone ?? '',
                'email' => $patient->email ?? '',
                'address' => $patient->profile?->address ?? '',
                'locality' => $patient->profile?->locality ?? '',
                'city' => $patient->profile?->city ?? '',
                'state' => $patient->profile?->state ?? '',
                'pincode' => $patient->profile?->pincode ?? '',
                'country' => $patient->profile?->country ?? '',
                'preferred_channel' => $patient->profile?->preferred_channel ?? '',
                'emergency_contact_name' => $patient->profile?->emergency_contact_name ?? '',
                'emergency_contact_phone' => $patient->profile?->emergency_contact_phone ?? '',
                'referral_source' => $patient->profile?->referral_source ?? '',
                // The clinical record goes only to roles that may see it; every
                // role that can open the patient gets the safety flags.
                'allergies' => $canViewClinical ? $this->clinicalEntries->allergyLabels($patient) : [],
                'conditions' => $canViewClinical ? $this->clinicalEntries->labelsFor($patient, DefaultClinicalCatalogue::KIND_CONDITION) : [],
                'medications' => $canViewClinical ? $this->clinicalEntries->labelsFor($patient, DefaultClinicalCatalogue::KIND_MEDICATION) : [],
                'notes' => $canViewClinical ? ($patient->medicalHistory?->notes ?? '') : '',
                'medical_alerts' => $canViewClinical ? $patient->alerts->where('type', 'manual')->pluck('description')->values()->all() : [],
                'safety_flags' => $this->clinicalEntries->safetyFlags($clinic->id, [$patient->id])[$patient->id] ?? [],
                'specialties' => $enrolled,
                'current_practitioner_name' => $patient->currentPractitioner?->name,
                'registered_on' => $patient->created_at?->toDateString(),
                'documents' => $documents,
            ],
            'clinical' => ['can_view' => $canViewClinical, 'can_edit' => $this->privacy->canEdit(request()->user())],
            'form' => $clinic ? $this->registrationForm($clinic, request()->user()) : null,
            'links' => [
                'index' => route('clinic.patients.index'),
                'show' => route('clinic.patients.show', $patient->id),
            ],
            ...$this->formOptions($clinic),
        ]);
    }

    /**
     * What both forms choose from. Bounded lists only: the clinic's active
     * specialties, its active practitioners, the clinic's enabled conditions
     * and allergies (cached catalogue), the field settings for this member.
     *
     * @return array<string, mixed>
     */
    private function formOptions(?Clinic $clinic): array
    {
        $catalogueItem = fn (array $item) => [
            'key' => $item['key'],
            'name' => $item['name'],
            'category' => $item['category'],
            'category_label' => $item['category'] ? str($item['category'])->headline()->toString() : 'Other',
            'severity' => $item['severity'],
            'specialty_keys' => $item['specialty_keys'],
        ];

        return [
            'practitioners' => $clinic ? ClinicEmployee::activePractitioners($clinic->id) : [],
            'allergyCatalogue' => $clinic ? array_map($catalogueItem, $this->catalogue->effective($clinic->id, DefaultClinicalCatalogue::KIND_ALLERGY)) : [],
            'conditionCatalogue' => $clinic ? array_map($catalogueItem, $this->catalogue->effective($clinic->id, DefaultClinicalCatalogue::KIND_CONDITION)) : [],
            'fieldConfig' => array_map(fn (array $field) => $field['state'], $this->fieldConfigService->effective($clinic, request()->user())),
            'specialties' => $clinic ? $this->specialtyOptions($clinic) : [],
            // SMS is not part of the pilot (no provider is connected), so it is not offered; an old patient already on it still reads fine.
            'channels' => array_values(array_diff(PatientProfile::CHANNELS, ['sms'])),
            'consentMethods' => ConsentRecord::METHODS,
        ];
    }

    /**
     * The clinic's active specialties (`clinic_specialties`, never the legacy JSON) with their labels.
     *
     * @return list<array{key: string, label: string}>
     */
    private function specialtyOptions(Clinic $clinic): array
    {
        return collect($this->clinicSpecialties->activeKeys($clinic))
            ->map(fn (string $key) => ['key' => $key, 'label' => $this->specialtyRegistry->get($key)['label'] ?? $key])
            ->values()->all();
    }

    /**
     * Real-time duplicate scan endpoint (checks phone, email, name+DOB).
     */
    public function checkDuplicate(Request $request): JsonResponse
    {
        $clinic = $this->clinicContext->clinic();
        if (! $clinic) {
            return response()->json(['has_duplicates' => false, 'matches' => []]);
        }

        $criteria = [
            'phone' => $request->input('phone'),
            'alternate_phone' => $request->input('alternate_phone'),
            'email' => $request->input('email'),
            'first_name' => $request->input('first_name'),
            'last_name' => $request->input('last_name'),
            'date_of_birth' => $request->input('date_of_birth'),
        ];

        $matches = $this->duplicateDetector->detectDuplicates($clinic, $criteria);

        return response()->json([
            'has_duplicates' => $matches->isNotEmpty(),
            'count' => $matches->count(),
            // The same privacy-safe shape as the registration gate: enough to
            // recognise the patient, never their full phone or email.
            'matches' => $this->duplicateDetector->present($matches),
        ]);
    }

    /**
     * Store a newly registered patient.
     */
    public function store(RegisterPatientRequest $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Patient::class);

        $clinic = $this->clinicContext->clinic();
        if (! $clinic) {
            abort(403, 'No active clinic selected.');
        }

        // Both forms send a request key made when they opened: a repeated
        // submit returns the first registration instead of making a second.
        $key = $request->validated('idempotency_key');
        if ($key && $request->expectsJson()) {
            // Atomic, as a check-in here can take money: a saved payment's key is never freed.
            return app(IntakeSubmissions::class)->once($clinic, $request->user(), $key, 'register', fn () => $this->register($request, $clinic), atomic: true);
        }
        if ($key) {
            $registered = null;

            return app(IntakeSubmissions::class)->onceRedirect(
                $clinic, $request->user(), $key, 'register',
                function () use ($request, $clinic, &$registered) {
                    return $this->register($request, $clinic, $registered);
                },
                function () use (&$registered): bool {
                    return $registered !== null;
                },
            );
        }

        return $this->register($request, $clinic);
    }

    /**
     * Register under the clinic's registration lock: the duplicate check and
     * the insert run inside one transaction that first locks this clinic's
     * row (`SELECT … FOR UPDATE`), so two registrations at the same clinic —
     * from any application server — take turns, and the second sees the
     * first's patient in its duplicate check. Other clinics are not held up.
     */
    private function register(RegisterPatientRequest $request, Clinic $clinic, ?Patient &$registered = null): RedirectResponse|JsonResponse
    {
        return DB::transaction(function () use ($request, $clinic, &$registered) {
            Clinic::query()->withoutGlobalScopes()->whereKey($clinic->id)->lockForUpdate()->first(['id']);

            return $this->registerLocked($request, $clinic, $registered);
        });
    }

    private function registerLocked(RegisterPatientRequest $request, Clinic $clinic, ?Patient &$registered): RedirectResponse|JsonResponse
    {
        // Possible existing patients block registration on the server, not
        // just as a banner on the form. Registering anyway is allowed only by
        // acknowledging every match the user was shown, with a reason; it is audited.
        $gate = $this->registrar->gate($clinic, $request->duplicateCriteria(), $request->validated('duplicate_acknowledged_ids') ?? [], $request->validated('duplicate_reason'));
        if ($gate && $gate['reason'] === 'duplicates') {
            return $this->possibleDuplicates($request, $gate['matches']);
        }
        if ($gate && $gate['reason'] === 'reason_required') {
            $message = 'Say why this is a different person (for example, "twin sharing the family phone").';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'errors' => ['duplicate_reason' => [$message]], 'possible_duplicates' => $this->duplicateDetector->present($gate['matches'])], 422);
            }

            return back()->withInput()->withErrors(['duplicate_reason' => $message])->with('possible_duplicates', $this->duplicateDetector->present($gate['matches']));
        }

        // The same right as uploading from Patient 360: registering a patient does not add it.
        abort_if($request->hasFile('documents') && ! $request->user()->hasClinicPermission(ClinicPermission::DocumentsManage), 403, 'You cannot upload documents.');

        $specialtyKeys = array_values($request->validated('specialties') ?? []);
        $branch = $this->clinicContext->branch();

        $checkIn = null;
        if ($request->boolean('check_in')) {
            abort_unless($request->user()->hasClinicPermission(ClinicPermission::QueueManage), 403, 'Checking patients in needs the queue permission.');
            // The same guard as Reception check-in: only a branch this member may open.
            $branch = $this->clinicContext->requireBranch();
            // A booking made for someone not yet registered: today's, here, unclaimed.
            $appointment = $request->validated('appointment_id') ? $this->prospectBooking($clinic, $branch, (int) $request->validated('appointment_id')) : null;
            // The chosen doctor decides the clinical context; the specialty the
            // form sent only picks among that doctor's own, and is refused if
            // the doctor does not practise it.
            $context = $this->contextResolver->resolve($clinic, $branch, [
                'practitioner' => $request->validated('doctor_id'),
                'appointment' => $appointment,
                'user' => $request->user(),
                'specialty' => $specialtyKeys[0] ?? null,
                'area' => $request->validated('visit_area'),
                'require' => true,
                'field' => 'doctor_id',
            ]);
            // The form was filled in under one module's field settings (its first specialty);
            // the visit must be for that module, or the settings applied were the wrong ones.
            $formModule = $request->primarySpecialty();
            if ($formModule !== null && $context->specialtyKey !== null && $formModule !== $context->specialtyKey) {
                throw ValidationException::withMessages(['specialties' => 'This visit is for '.($this->specialtyRegistry->get($context->specialtyKey)['label'] ?? $context->specialtyKey).', but the form was filled in for '.($this->specialtyRegistry->get($formModule)['label'] ?? $formModule).'. Check what the visit is for and submit again.']);
            }
            if ($context->clinicSpecialtyId !== null && ! in_array($context->specialtyKey, $specialtyKeys, true)) {
                array_unshift($specialtyKeys, $context->specialtyKey);
            }
            $visit = VisitContext::fromResolved($clinic, $context, [
                'visit_type' => $request->validated('visit_type'),
                'visit_reason' => $request->validated('visit_reason'),
                'visit_reason_key' => $request->validated('visit_reason_key'),
            ]);
            $checkIn = [
                'doctor' => $context->practitioner,
                'priority' => $this->priority($clinic, $request->validated('priority')),
                'performer' => $this->clinicContext->currentEmployee(),
                'context' => $visit,
                'appointment' => $appointment,
                'case_id' => $request->validated('case_id') ? (int) $request->validated('case_id') : null,
                'new_case' => (bool) ($request->validated('new_case') ?? true),
            ];
        }
        // Medical history, allergies, medications, past surgery and family history: only from a member who may record them.
        abort_if(array_filter($request->clinicalInput()) !== [] && ! $this->privacy->canRecordAtRegistration($request->user()), 403, 'You cannot record clinical details at registration.');
        $clinical = $this->registrar->prepareClinical($clinic, $request->clinicalInput(), $specialtyKeys);
        [$alertFlags, $allergyStatus] = $this->quickCareFlags($clinic, $request, $clinical);

        // One transaction: the patient, the visit and (when the clinic charges at
        // check-in) the consultation charge and payment stand or fall together.
        [$result, $charge] = DB::transaction(function () use ($request, $clinic, $branch, $specialtyKeys, $clinical, $gate, $checkIn, $alertFlags, $allergyStatus) {
            $result = $this->registrar->register(
                clinic: $clinic,
                branch: $branch,
                by: $request->user(),
                patientData: $request->patientData(),
                profileData: $request->profileData(),
                visitData: $request->visitData(),
                specialtyKeys: $specialtyKeys,
                clinical: $clinical,
                manualAlerts: array_values($request->validated('medical_alerts') ?? []),
                communicationConsent: (bool) $request->validated('communication_consent'),
                consentMethod: $request->validated('consent_capture_method'),
                overriddenMatchIds: $gate ? $gate['matches']->pluck('id')->all() : [],
                overrideReason: $request->validated('duplicate_reason'),
                checkIn: $checkIn,
                alertFlags: $alertFlags,
                allergyStatus: $allergyStatus,
            );
            $charge = $result['queue_item'] ? app(CheckInCharges::class)->chargeVisit(
                $clinic, $branch, $result['patient'], $result['queue_item']->patientVisit, $result['queue_item']->doctor, $request->user(), $this->clinicContext->currentEmployee(), $request->validated('payment'),
                // The amount the desk showed, checked against the server's own (sent by New Case; absent from older callers).
                verify: $request->has('expected_charge'),
                expected: $request->validated('expected_charge') !== null ? (float) $request->validated('expected_charge') : null,
                payLater: $request->validated('pay_later') !== null ? (bool) $request->validated('pay_later') : null,
            ) : null;

            return [$result, $charge];
        });
        $patient = $result['patient'];
        $queueItem = $result['queue_item'];
        $registered = $patient;

        // The patient is registered by now; a document that cannot be saved is reported, never dropped silently.
        $documentProblems = $this->attachRegistrationDocuments($request, $clinic, $patient);

        if ($request->filled('notes')) {
            $notes = trim((string) $request->input('notes'));
            $patient->medicalHistory()->updateOrCreate(
                ['clinic_id' => $clinic->id, 'organization_id' => $clinic->organization_id],
                ['notes' => $notes, 'notes_updated_by' => $request->user()->id, 'notes_updated_at' => now()]
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                ...app(IntakeOutcome::class)->present(
                    $clinic, $request->user(), $patient, $queueItem, $context ?? null, $visit ?? null,
                    $queueItem ? "{$patient->short_name} registered and checked in." : "{$patient->short_name} registered.",
                    app(CheckInCharges::class)->present($charge, $request->user()),
                ),
                'documents_not_saved' => $documentProblems,
            ], 201);
        }

        $redirect = redirect()
            ->to($this->afterRegistration($patient))
            ->with('success', "Patient {$patient->full_name} registered successfully. UHID: {$patient->uhid}");

        return $documentProblems === [] ? $redirect : $redirect->with('warning', implode(' ', $documentProblems));
    }

    /**
     * The documents chosen on the registration form, each through the one
     * secure intake (quarantine → malware scan → private disk), filed,
     * audited and on the timeline as a Patient 360 upload is. A file that is
     * refused or cannot be stored is named in the answer with a safe reason;
     * the cause is logged without the file's path or contents.
     *
     * @return list<string> one sentence per document that was not saved
     */
    private function attachRegistrationDocuments(Request $request, Clinic $clinic, Patient $patient): array
    {
        $problems = [];
        foreach ((array) $request->file('documents', []) as $index => $file) {
            $fileName = $file instanceof UploadedFile ? mb_substr($file->getClientOriginalName(), 0, 255) : 'A document';
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                $problems[] = "{$fileName} was not saved: the upload did not complete. Upload it again from the patient's record.";

                continue;
            }
            $documentType = in_array($request->input("document_types.{$index}"), ['medical_report', 'id_proof', 'xray', 'intraoral_photo', 'lab_report', 'other'], true)
                ? $request->input("document_types.{$index}") : 'medical_report';

            try {
                $admitted = app(ScannedUploadIntake::class)->admit($file, "clinic_{$clinic->id}/patients/{$patient->id}/documents");
            } catch (UploadRejectedException $e) {
                $problems[] = "{$fileName} was not saved: {$e->getMessage()}";

                continue;
            } catch (Throwable $e) {
                Log::warning('Registration document could not be stored.', ['clinic_id' => $clinic->id, 'patient_id' => $patient->id, 'exception' => $e::class]);
                $problems[] = "{$fileName} was not saved: it could not be stored right now. Upload it again from the patient's record.";

                continue;
            }

            $document = AttachedDocument::create([
                'clinic_id' => $clinic->id,
                'patient_id' => $patient->id,
                'uploaded_by' => auth()->id(),
                'file_name' => $fileName,
                'file_path' => $admitted['path'],
                'file_size_bytes' => $file->getSize(),
                'document_type' => $documentType,
                'scan_status' => AttachedDocument::SCAN_CLEAN,
                'scanned_at' => now(),
                'scanner' => $admitted['scanner'],
                'file_sha256' => $admitted['sha256'],
            ]);
            PatientTimelineEvent::create([
                'organization_id' => $clinic->organization_id,
                'clinic_id' => $clinic->id,
                'patient_id' => $patient->id,
                'actor_id' => auth()->id(),
                'event_type' => 'document_uploaded',
                'context' => ['file_name' => $fileName, 'document_type' => $documentType, 'uploaded_by' => auth()->user()?->name ?? 'Staff'],
            ]);
            app(SecurityAudit::class)->record('document.uploaded', $document, ['patient_id' => $patient->id, 'document_type' => $documentType, 'size_bytes' => $document->file_size_bytes]);
        }

        return $problems;
    }

    /** Where the full page goes after registering: the profile once that page is built, the directory until then. */
    private function afterRegistration(Patient $patient): string
    {
        return ClinicFrontend::available('clinic.patients.show')
            ? route('clinic.patients.show', $patient->id)
            : route('clinic.patients.index');
    }

    private function prospectBooking(Clinic $clinic, Branch $branch, int $appointmentId): Appointment
    {
        return app(ReceptionCheckIn::class)->prospectBooking($clinic, $branch, $appointmentId);
    }

    private function priority(Clinic $clinic, ?string $value): VisitPriority
    {
        return app(PatientFlowConfigService::class)->resolvePriority($clinic, $value, app(ClinicContext::class)->branch());
    }

    /**
     * Quick Care's flags: the operational alerts chosen (from the clinic's
     * catalogue, only when it offers alerts and the member may record
     * clinical facts) and the allergy status ("no known allergies" cannot sit
     * beside recorded allergies; a required status needs one or the other).
     *
     * @param  array<string, list<array<string, mixed>>>  $clinical
     * @return array{0: list<array{label: string, severity: string}>, 1: ?string}
     */
    private function quickCareFlags(Clinic $clinic, RegisterPatientRequest $request, array $clinical): array
    {
        $settings = app(PatientFlowConfigService::class)->quickCare($clinic);
        $canRecord = $this->privacy->canRecordAtRegistration($request->user());
        $alertKeys = array_values($request->validated('alert_keys') ?? []);
        $status = $request->validated('allergy_status');

        if (($alertKeys !== [] || $status !== null) && ! $canRecord) {
            abort(403, 'You cannot record clinical details at registration.');
        }
        if ($alertKeys !== [] && (! $settings['alerts'] || ! $this->fieldConfigService->roleAllowed($request->user(), $settings['alert_roles']))) {
            throw ValidationException::withMessages(['alert_keys' => 'Alerts are not recorded at registration here.']);
        }
        $alerts = collect($this->catalogue->resolveKeys($clinic->id, DefaultClinicalCatalogue::KIND_ALERT, $alertKeys, 'alert_keys'))
            ->map(fn (array $item) => ['label' => $item['name'], 'severity' => $item['severity'] ?? 'moderate'])->values()->all();

        $hasAllergies = isset($clinical[DefaultClinicalCatalogue::KIND_ALLERGY]);
        if ($status !== null && $settings['allergy_status'] === PatientFieldConfigService::HIDDEN) {
            $status = null;
        }
        if ($status === 'none_known' && $hasAllergies) {
            throw ValidationException::withMessages(['allergy_status' => 'Remove the allergies, or untick "No known allergies".']);
        }
        if ($canRecord && $settings['allergy_status'] === PatientFieldConfigService::REQUIRED && ! $hasAllergies && $status === null) {
            throw ValidationException::withMessages(['allergy_status' => 'Record the allergies, or confirm there are no known allergies.']);
        }

        return [$alerts, $status];
    }

    /**
     * The "possible existing patient" answer: 409 with the matches for a JSON
     * caller; back to the form with an error and the matches otherwise.
     *
     * @param  Collection<int, Patient>  $matches
     */
    private function possibleDuplicates(RegisterPatientRequest $request, Collection $matches): RedirectResponse|JsonResponse
    {
        $presented = $this->duplicateDetector->present($matches);
        $message = 'Possible existing patient found. Open the existing record, or confirm this is a different person to continue.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'possible_duplicates' => $presented], 409);
        }

        return back()->withInput()->withErrors(['duplicate' => $message])->with('possible_duplicates', $presented);
    }

    /**
     * Update basic patient demographic info — same field-config enforcement
     * as registration, via `UpdatePatientRequest`.
     */
    public function update(UpdatePatientRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('update', $patient);

        // Demographics are the desk's; the clinical record after registration
        // is clinical staff's. Sending clinical fields without the right is refused.
        $validated = $request->validated();
        // Only clinical lists that survived validation count: a hidden or role-restricted list is dropped, never cleared.
        $sendsClinical = array_key_exists('allergies', $validated) || array_key_exists('medical_alerts', $validated);
        abort_if(($sendsClinical || array_key_exists('medical_notes', $validated)) && ! $this->privacy->canEdit($request->user()), 403, 'Changing allergies, alerts or medical notes needs clinical permission.');

        $clinic = $this->clinicContext->clinic();

        // Only what was sent and allowed (`UpdatePatientRequest`): a field the
        // form left out, hid or may not edit keeps its stored value.
        // `name` (the maintained full name) is rebuilt by the model.
        $patient->update(collect($validated)->only([
            'first_name', 'middle_name', 'last_name', 'phone', 'alternate_phone', 'email', 'gender', 'date_of_birth', 'age', 'blood_group',
        ])->all());

        // What actually changed, not just "something did" — the fields are
        // what makes this a usable medico-legal record rather than a bare
        // timestamp. `updated_at` always appears in getChanges() even when
        // nothing else did, so it's excluded from the audit trail below.
        $changedFields = array_keys(collect($patient->getChanges())->except('updated_at')->all());

        // The same for the profile: sent fields only; an explicit empty value clears, an omitted one is untouched.
        $profileData = collect($validated)->only([
            'address', 'locality', 'city', 'state', 'pincode', 'country', 'emergency_contact_name', 'emergency_contact_phone', 'preferred_channel', 'referral_source',
        ])->all();

        if (! empty($profileData)) {
            $profile = $patient->profile()->updateOrCreate(['patient_id' => $patient->id], $profileData + ['organization_id' => $clinic->organization_id]);
            if ($profile->wasRecentlyCreated || $profile->wasChanged()) {
                $changedFields[] = 'profile';
            }
        }

        // Allergies and manual alerts are full-state inputs on the edit form
        // (an emptied list means "clear these"). Allergies are clinical
        // entries: removed ones are resolved, never deleted.
        if ($sendsClinical) {
            $this->clinicalEntries->adoptLegacy($patient, DefaultClinicalCatalogue::KIND_ALLERGY);
            $allergies = $this->clinicalEntries->prepare(
                $clinic->id,
                DefaultClinicalCatalogue::KIND_ALLERGY,
                collect($validated['allergies'] ?? [])->map(fn (string $name) => ['label' => $name])->all(),
                'allergies',
            );
            if ($this->clinicalEntries->replace($patient, DefaultClinicalCatalogue::KIND_ALLERGY, $allergies, 'clinical', $request->user())) {
                $changedFields[] = 'allergies';
            }

            if ($this->medicalHistoryService->syncManualAlerts($patient, array_values(array_filter($validated['medical_alerts'] ?? [])))) {
                $changedFields[] = 'medical_alerts';
            }
        }

        if (array_key_exists('medical_notes', $validated)) {
            $notes = trim((string) $validated['medical_notes']);
            $patient->medicalHistory()->updateOrCreate(
                ['clinic_id' => $clinic->id, 'organization_id' => $clinic->organization_id],
                ['notes' => $notes === '' ? null : $notes, 'notes_updated_by' => $request->user()->id, 'notes_updated_at' => now()]
            );
            $changedFields[] = 'medical_notes';
        }

        if (! empty($changedFields)) {
            PatientTimelineEvent::create([
                'organization_id' => $clinic->organization_id,
                'clinic_id' => $patient->clinic_id,
                'patient_id' => $patient->id,
                'actor_id' => auth()->id(),
                'event_type' => 'demographics_updated',
                'context' => [
                    'updated_fields' => $changedFields,
                    'updated_by' => auth()->user()?->name ?? 'Staff',
                ],
            ]);
        }

        return redirect()->route('clinic.patients.show', $patient->id)->with('success', 'Patient demographic details updated successfully.');
    }

    /**
     * Reassign a patient to a different practitioner — Reception/Admin
     * only (the existing `PatientEdit` permission already maps to exactly
     * that set, not Practitioner), writing both the live pointer and an
     * audit row so "who was this patient assigned to, and when" stays
     * answerable.
     */
    public function transfer(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorize('update', $patient);

        $clinic = $this->clinicContext->clinic();
        if (! $clinic || $patient->clinic_id !== $clinic->id) {
            abort(403, 'Patient does not belong to the active clinic context.');
        }

        // A patient's doctor is someone practising here now: not other staff, and not a doctor who has left.
        $validated = $request->validate([
            'to_practitioner_id' => ['required', 'integer', Rule::in(array_column(ClinicEmployee::activePractitioners($clinic->id), 'id'))],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['to_practitioner_id.in' => 'Choose one of the clinic’s doctors.']);

        if ((int) $validated['to_practitioner_id'] === $patient->current_practitioner_id) {
            return back()->with('success', 'Patient is already assigned to that doctor.');
        }

        $fromPractitionerId = $patient->current_practitioner_id;

        DB::transaction(function () use ($patient, $validated, $clinic, $fromPractitionerId) {
            $patient->update(['current_practitioner_id' => $validated['to_practitioner_id']]);

            PatientDoctorAssignment::create([
                'patient_id' => $patient->id,
                'clinic_id' => $clinic->id,
                'from_practitioner_id' => $fromPractitionerId,
                'to_practitioner_id' => $validated['to_practitioner_id'],
                'assigned_by' => auth()->id(),
                'reason' => $validated['reason'] ?? null,
            ]);

            PatientTimelineEvent::create([
                'organization_id' => $clinic->organization_id,
                'clinic_id' => $patient->clinic_id,
                'patient_id' => $patient->id,
                'actor_id' => auth()->id(),
                'event_type' => 'doctor_transferred',
                'context' => [
                    'from_practitioner' => $fromPractitionerId ? ClinicEmployee::withoutGlobalScopes()->find($fromPractitionerId)?->name : null,
                    'to_practitioner' => ClinicEmployee::withoutGlobalScopes()->find($validated['to_practitioner_id'])?->name,
                    'reason' => $validated['reason'] ?? null,
                    'transferred_by' => auth()->user()?->name ?? 'Staff',
                ],
            ]);
        });

        return back()->with('success', 'Patient reassigned successfully.');
    }

    /**
     * Records that look like this one (same mobile, email, or name and date
     * of birth): the candidates for a merge. Another branch's match is masked.
     */
    public function duplicates(Request $request, Patient $patient, DeletionGovernance $governance): JsonResponse
    {
        $clinic = $this->clinicContext->clinic();
        abort_unless($clinic && $patient->clinic_id === $clinic->id, 404);
        $this->authorize('view', $patient);
        abort_if($governance->modeFor($request->user(), 'patient.merge') === null, 403);

        $matches = $this->duplicateDetector->detectDuplicates($clinic, [
            'phone' => $patient->phone,
            'alternate_phone' => $patient->alternate_phone,
            'email' => $patient->email,
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'date_of_birth' => $patient->date_of_birth?->format('Y-m-d'),
        ])->reject(fn (Patient $match) => $match->id === $patient->id)->values();

        return response()->json(['matches' => $this->duplicateDetector->present($matches)]);
    }

    /**
     * Open this patient's record to another branch (a referral, or a patient
     * who will now attend there). The record itself does not move: it is the
     * clinic's. Recorded on the timeline and in the security audit; a doctor's
     * own-patient limit still applies at the other branch.
     */
    public function shareWithBranch(Request $request, Patient $patient): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic();
        abort_unless($clinic && $patient->clinic_id === $clinic->id, 404);
        $this->authorize('update', $patient);

        $branches = $this->branchAccess->branchesToShareWith($patient)->keyBy('id');
        $validated = $request->validate(
            ['branch_id' => ['required', 'integer', Rule::in($branches->keys()->all())]],
            ['branch_id.in' => 'Choose a branch where this patient is not already open.'],
        );
        $branchId = (int) $validated['branch_id'];
        $name = $branches[$branchId]['name'];

        DB::transaction(function () use ($clinic, $patient, $branchId, $name, $request) {
            app(PatientBranchActivityRecorder::class)->record($clinic->id, $patient->id, $branchId, now(), 'shared');
            PatientTimelineEvent::create([
                'organization_id' => $clinic->organization_id,
                'clinic_id' => $clinic->id,
                'patient_id' => $patient->id,
                'actor_id' => $request->user()->id,
                'event_type' => 'shared_with_branch',
                'context' => ['branch_id' => $branchId, 'branch' => $name, 'by' => $request->user()->name],
            ]);
            app(SecurityAudit::class)->record('patient.branch_shared', $patient, ['branch_id' => $branchId]);
        });

        return back()->with('success', "{$patient->short_name} can now be opened at {$name}.");
    }

    /**
     * Two records side by side, before a merge: who each is, and how much is
     * recorded on it. Each field follows the member's own contact, billing and
     * safety rules; both records must be ones they may open.
     */
    public function compare(Request $request, Patient $patient, Patient $other, DeletionGovernance $governance): JsonResponse
    {
        $clinic = $this->clinicContext->clinic();
        abort_unless($clinic && $patient->clinic_id === $clinic->id && $other->clinic_id === $clinic->id, 404);
        $this->authorize('view', $patient);
        $this->authorize('view', $other);
        abort_if($governance->modeFor($request->user(), 'patient.merge') === null, 403);

        $user = $request->user();
        $contact = app(PatientDirectoryAudience::class)->canSeeContact($user);
        $billing = $user->hasClinicPermission(ClinicPermission::BillingView);
        $safety = $this->privacy->canViewSafety($user);
        $count = fn (string $table, Patient $of) => DB::table($table)->where('clinic_id', $clinic->id)->where('patient_id', $of->id)->count();
        $present = fn (Patient $of) => [
            'id' => $of->id,
            'name' => $of->full_name,
            'uhid' => $of->uhid,
            'gender' => $of->gender,
            'date_of_birth' => $of->date_of_birth?->toDateString(),
            'age' => $of->age,
            'phone' => $contact ? $of->phone : (strlen((string) $of->phone) >= 4 ? '•••• '.substr((string) $of->phone, -4) : null),
            'email' => $contact ? $of->email : null,
            'registered_on' => $of->created_at?->toDateString(),
            'allergies' => $safety ? $this->clinicalEntries->allergyLabels($of) : null,
            'counts' => array_filter([
                'Visits' => $count('patient_visits', $of),
                'Appointments' => $count('appointments', $of),
                'Treatments' => $count('patient_treatments', $of),
                'Documents' => $count('attached_documents', $of),
                'Bills' => $billing ? $count('patient_billings', $of) : null,
            ], fn ($value) => $value !== null),
        ];

        return response()->json(['records' => [$present($patient), $present($other)]]);
    }

    /**
     * The records merged into this one that are still in force, each with why
     * it cannot be undone, if it cannot.
     */
    public function merges(Request $request, Patient $patient, DeletionGovernance $governance, PatientMergeReversal $reversal): JsonResponse
    {
        $clinic = $this->clinicContext->clinic();
        abort_unless($clinic && $patient->clinic_id === $clinic->id, 404);
        $this->authorize('view', $patient);
        abort_if($governance->modeFor($request->user(), 'patient.unmerge') === null, 403);

        $merges = PatientMerge::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('survivor_patient_id', $patient->id)
            ->when(PatientMergeReversal::ready(), fn ($query) => $query->whereNull('reverted_at'))
            ->with(['source' => fn ($query) => $query->withoutGlobalScopes()])->latest('id')->limit(20)->get();

        return response()->json(['merges' => $merges->map(fn (PatientMerge $merge) => [
            'id' => $merge->id,
            'source_id' => $merge->source_patient_id,
            'name' => $merge->source?->full_name,
            'uhid' => $merge->source?->uhid,
            'merged_on' => $merge->merged_at?->toDateString(),
            'blockers' => $reversal->blockers($merge),
        ])->values()]);
    }

    /** Where the record is open, and where it could be opened. */
    public function branches(Patient $patient): JsonResponse
    {
        $clinic = $this->clinicContext->clinic();
        abort_unless($clinic && $patient->clinic_id === $clinic->id, 404);
        $this->authorize('update', $patient);

        return response()->json([
            'open' => $this->branchAccess->openBranches($patient),
            'available' => $this->branchAccess->branchesToShareWith($patient),
        ]);
    }

    /** Take back a share. A branch that has recorded anything for the patient keeps the record. */
    public function withdrawBranch(Request $request, Patient $patient, int $branch): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic();
        abort_unless($clinic && $patient->clinic_id === $clinic->id, 404);
        $this->authorize('update', $patient);

        $open = $this->branchAccess->openBranches($patient)->firstWhere('id', $branch);
        if (! $open || ! $open['withdrawable']) {
            throw ValidationException::withMessages(['branch_id' => 'This branch cannot be removed: the patient was not only shared with it, or something is recorded there.']);
        }

        DB::transaction(function () use ($clinic, $patient, $branch, $open, $request) {
            $patient->branchActivity()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('branch_id', $branch)->where('first_source', 'shared')->delete();
            PatientTimelineEvent::create([
                'organization_id' => $clinic->organization_id,
                'clinic_id' => $clinic->id,
                'patient_id' => $patient->id,
                'actor_id' => $request->user()->id,
                'event_type' => 'branch_share_withdrawn',
                'context' => ['branch_id' => $branch, 'branch' => $open['name'], 'by' => $request->user()->name],
            ]);
            app(SecurityAudit::class)->record('patient.branch_share_withdrawn', $patient, ['branch_id' => $branch]);
        });

        return back()->with('success', "{$open['name']} no longer has this record.");
    }

    /** The owner's deleted patients, each with who deleted it, when and why. */
    public function deleted(): Response
    {
        abort_unless(app(OwnerMode::class)->isOwner(), 403);
        $clinic = $this->clinicContext->clinic();

        $patients = $this->branchAccess->restrict(Patient::query()->withoutGlobalScopes()->where('patients.clinic_id', $clinic->id))
            ->where('status', PatientStatus::Deleted)->orderByDesc('updated_at')->orderByDesc('id')->paginate(20);
        $deletions = DeletionRequest::query()->where('clinic_id', $clinic->id)->where('action_type', 'patient.delete')
            ->where('status', DeletionRequest::EXECUTED)->whereIn('target_id', collect($patients->items())->pluck('id'))
            ->with(['approver:id,name', 'requester:id,name'])->orderBy('id')->get()->keyBy('target_id');

        return Inertia::render('ClinicPortal/Patients/Deleted', [
            'patients' => $patients->through(fn (Patient $patient) => [
                'id' => $patient->id,
                'name' => $patient->full_name,
                'uhid' => $patient->uhid,
                'deleted_at' => $deletions->get($patient->id)?->executed_at?->toIso8601String(),
                'deleted_by' => $deletions->get($patient->id)?->approver?->name,
                'asked_by' => $deletions->get($patient->id)?->requester?->name,
                'reason' => $deletions->get($patient->id)?->reason,
            ]),
            'links' => ['index' => route('clinic.patients.index'), 'restore' => route('clinic.approvals.direct', [], false), 'self' => route('clinic.patients.deleted', [], false)],
        ]);
    }

    /**
     * Instant search API for fast autocomplete in modals.
     */
    public function search(Request $request): JsonResponse
    {
        $clinic = $this->clinicContext->clinic();
        if (! $clinic) {
            return response()->json([]);
        }

        // A merged record may be opened too (it leads to its survivor). Full mobile numbers follow the contact rule.
        $contact = app(PatientDirectoryAudience::class)->canSeeContact($request->user());
        $patients = app(PatientSearch::class)
            ->find($clinic, (string) $request->input('q', ''), 10, workingOnly: false, columns: ['id', 'uhid', 'name', 'first_name', 'middle_name', 'last_name', 'phone', 'gender', 'age', 'date_of_birth'])
            ->map(fn ($p) => [
                'id' => $p->id,
                'uhid' => $p->uhid,
                'name' => $p->full_name,
                'phone' => $contact ? $p->phone : null,
                // Sent only in place of the number, to recognise the right patient by.
                ...($contact ? [] : ['phone_last_digits' => substr(preg_replace('/\D/', '', (string) $p->phone) ?? '', -4) ?: null]),
                'gender' => $p->gender,
                'age' => $p->age,
                'url' => route('clinic.patients.show', $p->id, false),
            ]);

        return response()->json($patients);
    }
}
