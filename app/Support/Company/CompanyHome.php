<?php

declare(strict_types=1);

namespace App\Support\Company;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Services\Dashboard\RoleHome\OperationsHome;
use App\Services\Dashboard\RoleHome\SystemAdminHome;
use Illuminate\Support\Facades\Gate;

/**
 * Where a member of staff starts. Never a page they would be refused.
 */
class CompanyHome
{
    public function __construct(protected CompanyRoleService $roles) {}

    public function url(User $user): string
    {
        return route($this->routeName($user));
    }

    public function routeName(User $user): string
    {
        $held = $this->roles->heldBy($user)->pluck('name')->all();

        /* The senior of the roles they hold, as long as that page really opens for them. */
        foreach (CompanyRoleCatalogue::roles() as $name => $role) {
            if (in_array($name, $held, true) && $this->opens($user, $role['home'])) {
                return $role['home'];
            }
        }

        /* Whoever may open the executive dashboard and has no role home of their own (the master admin, a hand-made role) starts there. */
        if (Gate::forUser($user)->allows('view executive dashboard')) {
            return 'company.dashboard';
        }

        /* A role made by hand, or none: the first working area they may open. */
        foreach ($this->areas() as $route => $may) {
            if ($may($user)) {
                return $route;
            }
        }

        /* Everybody who works here has a calendar. */
        return 'company.calendar';
    }

    private function opens(User $user, string $route): bool
    {
        $areas = $this->areas();

        return isset($areas[$route]) ? $areas[$route]($user) : true;
    }

    /**
     * @return array<string, callable(User): bool> each home page and the test that opens it
     */
    private function areas(): array
    {
        $can = fn (string $ability, mixed $on = []) => fn (User $user) => Gate::forUser($user)->allows($ability, $on);

        return [
            'company.dashboard' => $can('view executive dashboard'),
            'company.crm.my-workspace' => $can('viewAny', Lead::class),
            'company.crm.overview' => $can('crm.dashboard.view'),
            'company.customer-success.overview' => $can('viewAny', Organization::class),
            'company.support.index' => $can('view-support'),
            'company.home.support' => $can('view-support'),
            'company.home.hr' => $can('view-employees'),
            'company.home.operations' => fn (User $user) => OperationsHome::opensFor($user),
            'company.home.admin' => fn (User $user) => SystemAdminHome::opensFor($user),
            'company.marketing.overview' => $can('view-marketing'),
            'company.finance.overview' => $can('view-finance'),
            'company.finance.payments.index' => $can('view-payments'),
            'company.people.employees.index' => $can('view-employees'),
        ];
    }
}
