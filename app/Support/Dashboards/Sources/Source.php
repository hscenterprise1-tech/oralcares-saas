<?php

namespace App\Support\Dashboards\Sources;

use App\ClinicPermission;
use App\Models\Clinic;
use App\PaymentMethod;
use App\Services\Billing\BillingRegister;
use App\Services\ClinicContext;
use App\Support\ClinicAccess\BranchReach;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
use App\Support\ClinicFrontend;
use App\Support\Dashboard\OwnerCommandCenter;
use App\Support\Dashboards\DashboardRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What every widget's data source shares: who is asking, which branches their
 * figures cover (`BranchReach`, the same rule the lists they open use), and
 * links that exist only where the page does and the member may open it.
 */
abstract class Source
{
    /** @var array<string, string> */
    protected array $routeParameters = [];

    protected DashboardRange $range;

    /** @var array<string, BranchReach> */
    private array $reaches = [];

    public function __construct(
        protected ClinicAccess $access,
        protected ClinicContext $context,
        protected BillingRegister $register,
    ) {}

    /**
     * @param  array<string, string>  $routeParameters
     */
    public function using(DashboardRange $range, array $routeParameters): static
    {
        $this->range = $range;
        $this->routeParameters = $routeParameters;

        return $this;
    }

    /** @var array<string, array<string, mixed>|null> */
    private array $sections = [];

    /**
     * One section of the management figures (`OwnerCommandCenter`, which keeps
     * its own gates), read once. Null when this member may not see it.
     *
     * @return array<string, mixed>|null
     */
    protected function section(string $name): ?array
    {
        if (! array_key_exists($name, $this->sections)) {
            $section = app(OwnerCommandCenter::class)->sections($this->routeParameters, [$name])[$name] ?? null;
            $this->sections[$name] = $section;
        }
        $section = $this->sections[$name];
        if (($section['state'] ?? null) === 'error') {
            throw new \RuntimeException("The {$name} figures could not be read.");
        }

        return $section;
    }

    /**
     * @param  list<ClinicPermission>  $permissions  any one is enough
     * @param  array<string, mixed>  $more  further `ClinicAccess` requirements
     */
    protected function may(array $permissions, array $more = []): bool
    {
        return $this->access->allows(['permissions' => array_map(fn (ClinicPermission $p) => $p->value, $permissions)] + $more);
    }

    protected function clinic(): Clinic
    {
        return $this->context->clinic() ?? abort(403);
    }

    protected function branchId(): ?int
    {
        return $this->context->branch()?->id;
    }

    protected function reach(ClinicPermission $permission): BranchReach
    {
        return $this->reaches[$permission->value] ??= BranchReach::for(
            $this->context->membership() ?? abort(403),
            auth()->user() ?? abort(403),
            $permission,
        );
    }

    /**
     * A query narrowed to the branches this member may read for a permission, and to the branch being worked.
     *
     * @template TQuery of Builder|EloquentBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    protected function scoped(Builder|EloquentBuilder $query, string $column, ClinicPermission $permission): Builder|EloquentBuilder
    {
        $this->reach($permission)->apply($query, $column, $this->branchId());

        return $query;
    }

    /** A clinic-owned table, narrowed to this clinic and the member's branches. */
    protected function table(string $table, ClinicPermission $permission, string $branchColumn = 'branch_id'): Builder
    {
        return $this->scoped(DB::table($table)->where("{$table}.clinic_id", $this->clinic()->id), "{$table}.{$branchColumn}", $permission);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    protected function link(string $route, array $query = []): ?string
    {
        return ClinicFrontend::available($route) && $this->access->allows(['route' => $route])
            ? route($route, $this->routeParameters + $query, false)
            : null;
    }

    protected function patientLink(int|string|null $patientId): ?string
    {
        // Only for someone who may open records: an X-ray operator sees the name on the request, not the file.
        return $patientId && $this->may([ClinicPermission::PatientView]) ? $this->link('clinic.patients.show', ['patient' => $patientId]) : null;
    }

    protected function today(): CarbonImmutable
    {
        return ClinicClock::today();
    }

    /** The stored (UTC) moment a clinic day begins, for stamps written by the server. */
    protected function dayStart(CarbonImmutable $day): string
    {
        return CarbonImmutable::parse($day->toDateString(), ClinicClock::timezone())->startOfDay()->setTimezone(config('app.timezone'))->toDateTimeString();
    }

    /**
     * @param  iterable<int>  $ids
     * @return array<int, string> patient id => name
     */
    protected function patientNames(iterable $ids): array
    {
        $ids = array_values(array_unique(array_filter(is_array($ids) ? $ids : iterator_to_array($ids, false))));

        return $ids === [] ? [] : DB::table('patients')->where('clinic_id', $this->clinic()->id)->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    protected function methodLabel(string $method): string
    {
        return PaymentMethod::tryFrom($method)?->label() ?? Str::headline($method);
    }
}
