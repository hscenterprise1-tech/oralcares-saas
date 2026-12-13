<?php

declare(strict_types=1);

namespace App\Support\Company;

use Database\Seeders\CrmRolePermissionSeeder;

/**
 * The company's own jobs: what each one may do and where it starts.
 *
 * Listed in order of authority, so a person holding two lands on the home of
 * the senior one. Every role here has a home page it can open and a menu of
 * pages it can open — `RoleHomeTest` walks all of them.
 */
final class CompanyRoleCatalogue
{
    /**
     * Roles kept for the records that already hold them and no longer offered:
     * duplicates of a role below, or ones that open nothing at all.
     *
     * @var list<string>
     */
    public const RETIRED = [
        'CRM', 'Sales', 'Sales Representative', 'Marketing', 'Finance', 'HR', 'Support', 'Operations', 'Developer',
    ];

    private const MARKETING_WORK = [
        'view-marketing', 'view-campaigns', 'view-templates', 'view-contacts', 'view-ai-content', 'view-analytics',
        'manage-marketing-contacts', 'send-marketing-campaigns', 'manage-marketing-templates',
    ];

    /** Reading the customer book, every account in it. */
    private const CUSTOMERS_READ = [
        'view-organizations', 'view-all-customers', 'view-support', 'view-tasks',
    ];

    private const PEOPLE_READ = [
        'view-employees', 'employees.view', 'view-attendance', 'view-leave',
    ];

    private const FINANCE_DAILY = [
        'view-finance', 'view-invoices', 'view-payments', 'record-payment', 'view-expenses', 'manage-expenses',
    ];

    /** The menu areas a permission opens, in menu order. */
    private const AREAS = [
        'Dashboard' => ['view executive dashboard'],
        'CRM' => ['view-crm', 'view-leads'],
        'Marketing' => ['view-marketing'],
        'Customers' => ['view-organizations'],
        'Support' => ['view-support'],
        'Finance' => ['view-finance'],
        'People' => ['view-employees'],
        'Admin' => ['roles.manage', 'view-audit-logs'],
    ];

    /** The home pages, as a person would name them. */
    private const HOMES = [
        'company.dashboard' => 'Dashboard',
        'company.crm.overview' => 'CRM Overview',
        'company.crm.my-workspace' => 'My Work',
        'company.marketing.overview' => 'Marketing Overview',
        'company.customer-success.overview' => 'Customers · Today',
        'company.support.index' => 'Support',
        'company.finance.overview' => 'Finance Overview',
        'company.finance.payments.index' => 'Payments',
        'company.people.employees.index' => 'Employees',
        'company.administration.settings.index' => 'Settings',
    ];

    /**
     * What somebody given a role with these permissions will find.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function areasFor(array $permissions): array
    {
        return array_keys(array_filter(self::AREAS, fn (array $needed) => array_intersect($needed, $permissions) !== []));
    }

    public static function homeLabel(string $route): string
    {
        return self::HOMES[$route] ?? 'Calendar';
    }

    /**
     * @return array<string, array{description: string, home: string, permissions: list<string>}>
     */
    public static function roles(): array
    {
        $sales = [...CrmRolePermissionSeeder::SALES_REP_PERMISSIONS, 'manage-quotations', 'manage-trials'];
        $salesManager = [...CrmRolePermissionSeeder::SALES_MANAGER_PERMISSIONS, 'manage-quotations', 'manage-trials', 'trials.provision', 'view-reports'];
        $customers = [...self::CUSTOMERS_READ, 'view-subscriptions', 'view-renewals', 'view-usage', 'view-provisioning', 'view-onboarding'];

        $roles = [
            'CEO' => [
                'description' => 'Sees and approves everything in the company.',
                'home' => 'company.dashboard',
                'permissions' => [],
            ],
            'Super Admin' => [
                'description' => 'Full access, for whoever runs the system.',
                'home' => 'company.dashboard',
                'permissions' => [],
            ],
            'Operations Manager' => [
                'description' => 'Runs the day: sales, customers, support and approvals. Reads money and people.',
                'home' => 'company.dashboard',
                'permissions' => [
                    'view executive dashboard', ...$salesManager, 'manage-organizations', ...$customers, 'manage-support', 'manage-support-targets',
                    'view-marketing', 'view-finance', 'view-revenue', 'view-invoices', 'view-payments', 'view-expenses',
                    ...self::PEOPLE_READ, 'approve-leave', 'view-notifications', 'view-integrations',
                ],
            ],
            'Sales Manager' => [
                'description' => 'Leads the sales team: every deal, targets, teams and discount approval.',
                'home' => 'company.crm.overview',
                'permissions' => $salesManager,
            ],
            'CRM Manager' => [
                'description' => 'Keeps the CRM set up and clean: lead sources, imports and settings.',
                'home' => 'company.crm.overview',
                'permissions' => CrmRolePermissionSeeder::CRM_MANAGER_PERMISSIONS,
            ],
            'Team Leader' => [
                'description' => 'Sells, and sees their own team’s deals and targets.',
                'home' => 'company.crm.my-workspace',
                'permissions' => [...CrmRolePermissionSeeder::TEAM_LEADER_PERMISSIONS, 'manage-quotations', 'manage-trials'],
            ],
            'Sales Executive' => [
                'description' => 'Works their own leads: calls, demos, quotations and trials.',
                'home' => 'company.crm.my-workspace',
                'permissions' => $sales,
            ],
            'Marketing Manager' => [
                'description' => 'Runs marketing: contacts, campaigns, templates, rules and settings.',
                'home' => 'company.marketing.overview',
                'permissions' => [...self::MARKETING_WORK, 'manage-marketing-compliance', 'manage-marketing-settings', 'emergency-marketing-killswitch', 'view-reports'],
            ],
            'Marketing Executive' => [
                'description' => 'Prepares and sends campaigns and replies on WhatsApp.',
                'home' => 'company.marketing.overview',
                'permissions' => self::MARKETING_WORK,
            ],
            'Customer Success Manager' => [
                'description' => 'Looks after every customer: renewals, upgrades, setup and support.',
                'home' => 'company.customer-success.overview',
                'permissions' => [...$customers, 'manage-organizations', 'manage-support', 'manage-support-targets', 'view-reports'],
            ],
            'Customer Success Executive' => [
                'description' => 'Follows up with customers and watches renewals and setup.',
                'home' => 'company.customer-success.overview',
                'permissions' => $customers,
            ],
            'Support Manager' => [
                'description' => 'Runs the support desk and its team.',
                'home' => 'company.support.index',
                'permissions' => [...self::CUSTOMERS_READ, 'manage-support', 'manage-support-targets', 'view-reports'],
            ],
            'Support Executive' => [
                'description' => 'Answers customer tickets.',
                'home' => 'company.support.index',
                'permissions' => [...self::CUSTOMERS_READ, 'manage-support'],
            ],
            'Finance Manager' => [
                'description' => 'Collects, approves expenses and payroll, and reads every figure.',
                'home' => 'company.finance.overview',
                'permissions' => [
                    ...self::FINANCE_DAILY, 'view-revenue', 'approve-expenses', 'manage-refunds', 'view-payroll', 'manage-payroll', 'approve-payroll',
                    'view-incentives', 'manage-incentives', 'view-subscriptions', 'view-renewals', 'view-organizations', 'view-all-customers', 'view-plans', 'view-reports',
                ],
            ],
            'Finance Executive' => [
                'description' => 'Records payments and expenses.',
                'home' => 'company.finance.payments.index',
                'permissions' => [...self::FINANCE_DAILY, 'view-organizations', 'view-all-customers'],
            ],
            'HR Manager' => [
                'description' => 'Employees, teams, attendance, leave and payroll.',
                'home' => 'company.people.employees.index',
                'permissions' => [
                    ...self::PEOPLE_READ, 'manage-employees', 'employees.manage', 'departments.manage', 'teams.manage', 'manage-attendance', 'manage-leave', 'approve-leave',
                    'view-payroll', 'manage-payroll', 'approve-payroll', 'view-incentives', 'manage-incentives', 'view-reports',
                ],
            ],
            'HR Executive' => [
                'description' => 'Keeps employee records, attendance and leave up to date.',
                'home' => 'company.people.employees.index',
                'permissions' => [...self::PEOPLE_READ, 'manage-employees', 'manage-attendance', 'manage-leave'],
            ],
            'System Administrator' => [
                'description' => 'Logins, roles, security, integrations and company settings.',
                'home' => 'company.administration.settings.index',
                'permissions' => [
                    'roles.manage', 'manage-settings', 'view-audit-logs', 'view-integrations', 'view-platform', 'view-employees', 'employees.view', 'manage-employees',
                    'view-notifications', 'manage-notifications', 'view-reports', 'view-plans', 'manage-packages',
                ],
            ],
        ];

        /* The two with full authority hold everything any other role holds, and the settings nobody else does. */
        $everything = array_values(array_unique(array_merge(
            ['view executive dashboard', 'view-audit-logs', 'view-integrations', 'view-platform', 'roles.manage', 'manage-settings', 'manage-notifications', 'manage-packages'],
            ...array_values(array_map(fn (array $role) => $role['permissions'], $roles)),
        )));

        $roles['CEO']['permissions'] = $everything;
        $roles['Super Admin']['permissions'] = $everything;

        return array_map(
            fn (array $role) => [...$role, 'permissions' => array_values(array_unique($role['permissions']))],
            $roles,
        );
    }
}
