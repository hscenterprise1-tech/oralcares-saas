<?php

namespace App\Http\Controllers\Company\Operations;

use App\Http\Controllers\Controller;
use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Company audit trail.
 *
 * Read-only, and deliberately: there is no write route, no edit and no delete
 * anywhere in this controller. History that can be corrected is not history.
 *
 * It creates no new audit store. Everything comes from the tables that already
 * record it — `activities` for the CRM and account timeline,
 * `company_employee_activities` for HQ staff events — surfaced together rather
 * than copied into a fourth place that would immediately start to disagree with
 * the three that came first.
 */
class AuditController extends Controller
{
    /**
     * Subject types that belong to the Company side of the product.
     *
     * `activities` is one table for the whole platform, so without this the
     * company's audit trail was mostly a clinic's patient records — timeline
     * events, encounters, procedures, prescriptions — about 1,200 of 1,500 rows.
     * That is clinical data the company has no business reading from here, and it
     * buried the few hundred entries about deals and accounts this page is for.
     */
    protected const COMPANY_SUBJECTS = [
        'lead', 'organization', 'contact', 'clinic',
        'App\Models\Lead', 'App\Models\Organization', 'App\Models\Contact',
        'App\Models\CompanyQuotation', 'App\Models\Demo', 'App\Models\Trial', 'App\Models\CompanySubscription',
    ];

    /** What each kind of subject is called on screen. */
    private const SUBJECT_LABELS = [
        'lead' => 'Deal', 'organization' => 'Customer', 'contact' => 'Contact', 'clinic' => 'Clinic',
        'Lead' => 'Deal', 'Organization' => 'Customer', 'Contact' => 'Contact', 'CompanyQuotation' => 'Quotation',
        'Demo' => 'Demo', 'Trial' => 'Trial', 'CompanySubscription' => 'Subscription', 'company_employee' => 'Employee',
    ];

    public function index(Request $request): Response
    {
        Gate::authorize('view-audit-logs');

        $filters = $request->only(['search', 'type', 'subject_type', 'source', 'user_id']);

        /*
         * Two sources, unioned in PHP rather than in SQL.
         *
         * They have different shapes — one is polymorphic across CRM subjects,
         * the other is per-employee — and forcing them into one query would
         * mean inventing columns for whichever is missing them.
         */
        $activities = DB::table('activities')
            ->whereIn('activities.subject_type', self::COMPANY_SUBJECTS)
            ->leftJoin('users', 'users.id', '=', 'activities.user_id')
            ->select([
                'activities.id',
                'activities.subject_type',
                'activities.subject_id',
                'activities.type',
                'activities.description',
                'activities.created_at',
                'users.name as actor',
            ])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('activities.description', 'like', "%{$search}%")
                        ->orWhere('activities.type', 'like', "%{$search}%");
                });
            })
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('activities.type', $type))
            ->when($filters['subject_type'] ?? null, fn ($query, $subject) => $query->where('activities.subject_type', $subject))
            ->when($filters['user_id'] ?? null, fn ($query, $id) => $query->where('activities.user_id', $id))
            ->orderByDesc('activities.id')
            ->limit(200)
            ->get()
            ->map(fn ($row) => [
                'id' => 'act-'.$row->id,
                'source' => 'activity',
                'subject_type' => $row->subject_type,
                'subject_id' => $row->subject_id,
                'type' => $row->type,
                'description' => $row->description,
                'actor' => $row->actor,
                'at' => $row->created_at,
            ]);

        $employeeEvents = CompanyEmployeeActivity::query()
            ->with('employee.user:id,name')
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('description', 'like', "%{$search}%")
                        ->orWhere('event', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (CompanyEmployeeActivity $row) => [
                'id' => 'emp-'.$row->id,
                'source' => 'employee',
                'subject_type' => 'company_employee',
                'subject_id' => $row->company_employee_id,
                'type' => $row->event,
                'description' => $row->description,
                'actor' => $row->employee?->user?->name,
                /*
                 * A plain string, not a Carbon instance: this model sets
                 * `$timestamps = false` and casts nothing, so `created_at`
                 * arrives raw from the driver.
                 */
                'at' => $row->created_at ? (string) $row->created_at : null,
            ]);

        $entries = $activities
            ->concat($employeeEvents)
            ->when(
                $filters['source'] ?? null,
                fn ($collection, $source) => $collection->where('source', $source),
            )
            ->sortByDesc('at')
            ->take(200)
            ->values();

        $names = $this->subjectNames($entries);

        $entries = $entries->map(fn (array $entry) => $entry + [
            'at_label' => $entry['at'] ? date('d M Y, g:i A', strtotime((string) $entry['at'])) : null,
            'type_label' => $entry['type'] ? $this->typeLabel($entry['type']) : null,
            'subject_label' => $this->subjectLabel($entry['subject_type']),
            'subject_name' => $names[$entry['subject_type']][$entry['subject_id']] ?? null,
        ]);

        return Inertia::render('Company/Operations/AuditWorkspace', [
            'entries' => $entries,
            'filters' => $filters,
            'facets' => [
                'types' => DB::table('activities')->whereIn('subject_type', self::COMPANY_SUBJECTS)->distinct()->orderBy('type')->pluck('type')->filter()->values()
                    ->map(fn (string $type) => ['value' => $type, 'label' => $this->typeLabel($type)]),
                'subjects' => DB::table('activities')->whereIn('subject_type', self::COMPANY_SUBJECTS)->distinct()->orderBy('subject_type')->pluck('subject_type')->filter()->values()
                    ->map(fn (string $type) => ['value' => $type, 'label' => $this->subjectLabel($type)]),
            ],
            'totals' => [
                'activities' => DB::table('activities')->whereIn('subject_type', self::COMPANY_SUBJECTS)->count(),
                'employee_events' => CompanyEmployeeActivity::query()->count(),
                'showing' => $entries->count(),
            ],
        ]);
    }

    /** An activity type as a person would say it: "Whatsapp" is a brand, not a word. */
    private function typeLabel(string $type): string
    {
        return str_replace('Whatsapp', 'WhatsApp', Str::headline($type));
    }

    private function subjectLabel(?string $type): ?string
    {
        return $type === null ? null : self::SUBJECT_LABELS[class_basename($type)] ?? Str::headline(class_basename($type));
    }

    /**
     * The business name behind each entry, one query per kind of subject.
     *
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return array<string, array<int, string>>
     */
    private function subjectNames(Collection $entries): array
    {
        return $entries->groupBy('subject_type')->map(function (Collection $group, string $type) {
            $ids = $group->pluck('subject_id')->filter()->unique()->all();
            $throughLead = fn (string $table) => DB::table($table)
                ->join('leads', 'leads.id', '=', $table.'.lead_id')
                ->whereIn($table.'.id', $ids)
                ->pluck('leads.company_name', $table.'.id');

            $names = match (self::SUBJECT_LABELS[class_basename($type)] ?? null) {
                'Deal' => DB::table('leads')->whereIn('id', $ids)->pluck('company_name', 'id'),
                'Customer' => DB::table('organizations')->whereIn('id', $ids)->pluck('name', 'id'),
                'Clinic' => DB::table('clinics')->whereIn('id', $ids)->pluck('name', 'id'),
                'Contact' => DB::table('contacts')->whereIn('id', $ids)->get()
                    ->mapWithKeys(fn ($row) => [$row->id => trim($row->first_name.' '.$row->last_name)]),
                'Quotation' => $throughLead('company_quotations'),
                'Demo' => $throughLead('demos'),
                'Trial' => $throughLead('trials'),
                'Subscription' => DB::table('company_subscriptions')
                    ->join('organizations', 'organizations.id', '=', 'company_subscriptions.organization_id')
                    ->whereIn('company_subscriptions.id', $ids)
                    ->pluck('organizations.name', 'company_subscriptions.id'),
                'Employee' => CompanyEmployee::with('user:id,name')->whereIn('id', $ids)->get()
                    ->mapWithKeys(fn (CompanyEmployee $row) => [$row->id => $row->user?->name ?? $row->employee_code]),
                default => collect(),
            };

            return $names->all();
        })->all();
    }
}
