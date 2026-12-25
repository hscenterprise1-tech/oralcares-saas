<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\LoginHistory;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The clinic's activity log: who did what and when, from the append-only
 * security trail. Only the clinic's own entries, only for its primary owner.
 * An entry shows the action, the person, the branch and the reason given; the
 * rest of its context (and the IP address) stays on the server.
 */
class ActivityLogController extends Controller
{
    /** The first part of an event name says which area it belongs to. */
    private const AREAS = [
        'money' => ['label' => 'Money', 'events' => ['billing', 'finance', 'expense', 'payroll', 'package']],
        'patients' => ['label' => 'Patients & treatment', 'events' => ['patient', 'document', 'deletion', 'dental', 'physio', 'treatment', 'encounter', 'visit', 'queue']],
        'team' => ['label' => 'Team & access', 'events' => ['staff', 'staff_document', 'access', 'invitation', 'membership', 'leave', 'attendance', 'practitioner']],
        'signins' => ['label' => 'Sign-ins', 'events' => ['auth', 'owner_mode', 'two_factor', 'session', 'owner_invitation']],
        'setup' => ['label' => 'Settings & stock', 'events' => ['clinic', 'settings', 'catalog', 'consent_type', 'whatsapp', 'inventory', 'backup', 'subscription', 'onboarding', 'admin']],
    ];

    public function __construct(protected ClinicContext $clinicContext) {}

    public function index(Request $request): Response
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        app(OwnerMode::class)->assertOwnerPrivileges('Only the owner can read the activity log.');

        $area = array_key_exists((string) $request->query('area'), self::AREAS) ? (string) $request->query('area') : null;
        $person = $request->integer('person') ?: null;
        $date = is_string($value = $request->query('date')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;

        $page = SecurityAuditLog::query()->where('clinic_id', $clinic->id)
            ->when($area, fn (Builder $q) => $q->where(function (Builder $any) use ($area) {
                foreach (self::AREAS[$area]['events'] as $prefix) {
                    // A dot ends the prefix, so "staff" does not take "staff_document" with it.
                    $any->orWhere('event', 'like', "{$prefix}.%");
                }
            }))
            ->when($person, fn (Builder $q) => $q->where('actor_user_id', $person))
            ->when($date, function (Builder $q) use ($date) {
                $start = CarbonImmutable::parse($date, ClinicClock::timezone())->startOfDay();
                $q->whereBetween('occurred_at', [$start->setTimezone(config('app.timezone')), $start->endOfDay()->setTimezone(config('app.timezone'))]);
            })
            ->orderByDesc('id')->paginate(40)->withQueryString();

        $names = User::query()->whereIn('id', collect($page->items())->pluck('actor_user_id')->filter()->unique())->pluck('name', 'id');
        $branches = DB::table('branches')->where('clinic_id', $clinic->id)->pluck('name', 'id');

        return Inertia::render('ClinicPortal/ActivityLog/Index', [
            'entries' => $page->through(fn (SecurityAuditLog $entry) => [
                'id' => $entry->id,
                'what' => $this->describe($entry->event),
                'area' => $this->areaOf($entry->event),
                'who' => $entry->actor_user_id ? ($names[$entry->actor_user_id] ?? 'Someone no longer here') : 'Done automatically',
                'branch' => $entry->branch_id ? ($branches[$entry->branch_id] ?? null) : null,
                'record' => $entry->subject_type ? Str::headline($entry->subject_type)." #{$entry->subject_id}" : null,
                'reason' => is_string($reason = $entry->context['reason'] ?? null) ? $reason : null,
                'at' => CarbonImmutable::parse($entry->occurred_at, config('app.timezone'))->toIso8601String(),
            ]),
            'areas' => collect(self::AREAS)->map(fn (array $a, string $key) => ['key' => $key, 'label' => $a['label']])->values(),
            'people' => $this->people($clinic),
            'signins' => $area === 'signins' ? $this->signIns($clinic, $person) : null,
            'filters' => ['area' => $area, 'person' => $person, 'date' => $date],
        ]);
    }

    /**
     * When each person of the clinic last signed in, and from what. The IP
     * address stays on the server, like the rest of the trail's context.
     *
     * @return list<array{id: int, name: string, last_at: string|null, device: string|null, times: int}>
     */
    private function signIns(Clinic $clinic, ?int $person): array
    {
        $people = collect($this->people($clinic))->when($person, fn ($all) => $all->where('id', $person));
        $logins = LoginHistory::query()->whereIn('user_id', $people->pluck('id'))->where('status', 'success');
        $monthAgo = now()->subDays(30);

        $summary = (clone $logins)->selectRaw('user_id, MAX(id) as last_id, SUM(CASE WHEN login_time >= ? THEN 1 ELSE 0 END) as times', [$monthAgo])
            ->groupBy('user_id')->get()->keyBy('user_id');
        $last = LoginHistory::query()->whereIn('id', $summary->pluck('last_id'))->get()->keyBy('user_id');

        return $people->map(fn (array $one) => [
            'id' => $one['id'],
            'name' => $one['name'],
            'last_at' => $last->get($one['id'])?->login_time?->toIso8601String(),
            'device' => $this->deviceName($last->get($one['id'])?->browser),
            'times' => (int) ($summary->get($one['id'])?->times ?? 0),
        ])->sortByDesc('last_at')->values()->all();
    }

    /** "Phone · Chrome" from a browser's own long description of itself. */
    private function deviceName(?string $agent): ?string
    {
        if (! $agent) {
            return null;
        }

        $browser = match (true) {
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'Firefox') => 'Firefox',
            str_contains($agent, 'Chrome') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => null,
        };
        $kind = preg_match('/Mobile|Android|iPhone|iPad/', $agent) ? 'Phone or tablet' : 'Computer';

        return $browser ? "{$kind} · {$browser}" : $kind;
    }

    /** "billing.refund.recorded" reads "Billing: refund recorded". */
    private function describe(string $event): string
    {
        $parts = explode('.', $event);
        $first = Str::ucfirst(str_replace('_', ' ', array_shift($parts)));

        return $parts === [] ? $first : $first.': '.str_replace('_', ' ', implode(' ', $parts));
    }

    private function areaOf(string $event): ?string
    {
        $prefix = Str::before($event, '.');

        return collect(self::AREAS)->search(fn (array $a) => in_array($prefix, $a['events'], true)) ?: null;
    }

    /** @return list<array{id: int, name: string}> */
    private function people(Clinic $clinic): array
    {
        return User::query()->whereIn('id', DB::table('clinic_memberships')->where('clinic_id', $clinic->id)->select('user_id'))
            ->orderBy('name')->limit(200)->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->all();
    }
}
