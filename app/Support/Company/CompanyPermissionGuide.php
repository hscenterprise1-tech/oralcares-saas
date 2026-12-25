<?php

namespace App\Support\Company;

/**
 * Every company permission in plain words, grouped the way the menu is, for the screen where the CEO decides what a role may do.
 *
 * Only these permissions can be given or taken away from the Roles screen: they are the ones the company's pages enforce. The
 * names are the stored ones and are never changed here (several naming conventions exist and are load-bearing). A test pins
 * that every permission the CEO holds has an entry, so a new permission cannot ship without a label.
 */
final class CompanyPermissionGuide
{
    /** Held by the CEO and the master admin only; it cannot be given to another role, or a role could widen itself. */
    public const OWNER_ONLY = ['roles.manage'];

    /** Money, people's pay and security: allowed, but the screen asks for a second look. */
    public const SENSITIVE = [
        'view-finance', 'view-revenue', 'view-payments', 'record-payment', 'manage-refunds', 'view-expenses', 'manage-expenses', 'approve-expenses',
        'view-payroll', 'manage-payroll', 'approve-payroll', 'view-incentives', 'manage-incentives', 'manage-employees', 'employees.manage',
        'view-audit-logs', 'manage-settings', 'view-platform', 'emergency-marketing-killswitch', 'approve-discounts',
    ];

    /** @var array<string, array{0: string, 1: string}> name => [module, label] */
    private const ENTRIES = [
        'view executive dashboard' => ['Dashboard', 'See the CEO dashboard'],
        'view-reports' => ['Reports', 'Open reports'],
        'view-notifications' => ['Reports', 'See notification history'],
        'manage-notifications' => ['Reports', 'Manage notification settings'],

        'view-crm' => ['Sales (CRM)', 'Open the sales area'],
        'view-leads' => ['Sales (CRM)', 'See leads'],
        'view-all-leads' => ['Sales (CRM)', 'See every lead, not only their own'],
        'view-team-leads' => ['Sales (CRM)', "See their team's leads"],
        'view-unassigned-pool' => ['Sales (CRM)', 'See leads nobody owns yet'],
        'create leads' => ['Sales (CRM)', 'Add a lead'],
        'edit own leads' => ['Sales (CRM)', 'Edit their own leads'],
        'convert leads' => ['Sales (CRM)', 'Turn a lead into a customer'],
        'assign-leads' => ['Sales (CRM)', 'Give leads to people'],
        'manage-lead-imports' => ['Sales (CRM)', 'Import leads from a file'],
        'view-pipeline' => ['Sales (CRM)', 'See the sales pipeline'],
        'view-demos' => ['Sales (CRM)', 'See demos'],
        'view-trials' => ['Sales (CRM)', 'See trials'],
        'manage-trials' => ['Sales (CRM)', 'Start, extend and close trials'],
        'approve-trial-extensions' => ['Sales (CRM)', 'Approve longer trials'],
        'trials.provision' => ['Sales (CRM)', 'Set up a clinic for a trial'],
        'view-quotations' => ['Sales (CRM)', 'See quotations'],
        'manage-quotations' => ['Sales (CRM)', 'Write and send quotations'],
        'approve-discounts' => ['Sales (CRM)', 'Approve discounts'],
        'view-plans' => ['Sales (CRM)', 'See packages and prices'],
        'manage-packages' => ['Sales (CRM)', 'Change packages and add-ons'],
        'view-sales-targets' => ['Sales (CRM)', 'See sales targets'],
        'view-crm-analytics' => ['Sales (CRM)', 'See sales analytics'],
        'manage-sales-targets' => ['Sales (CRM)', 'Set sales targets'],
        'manage-sales-teams' => ['Sales (CRM)', 'Manage sales teams'],
        'teams.manage' => ['Sales (CRM)', 'Manage teams'],
        'manage-crm-settings' => ['Sales (CRM)', 'Change sales settings'],

        'view-marketing' => ['Marketing', 'Open the marketing area'],
        'view-contacts' => ['Marketing', 'See contacts'],
        'manage-marketing-contacts' => ['Marketing', 'Add, import and edit contacts'],
        'view-campaigns' => ['Marketing', 'See campaigns'],
        'send-marketing-campaigns' => ['Marketing', 'Send campaigns and reply on WhatsApp'],
        'view-templates' => ['Marketing', 'See message templates'],
        'manage-marketing-templates' => ['Marketing', 'Write and submit templates'],
        'view-ai-content' => ['Marketing', 'Use AI-written content'],
        'view-analytics' => ['Marketing', 'See marketing analytics'],
        'manage-marketing-compliance' => ['Marketing', 'Handle opt-outs and consent'],
        'manage-marketing-settings' => ['Marketing', 'Change marketing settings'],
        'emergency-marketing-killswitch' => ['Marketing', 'Stop all sending at once'],

        'view-organizations' => ['Customers', 'See customer accounts'],
        'view-all-customers' => ['Customers', 'See every customer, not only their own'],
        'manage-organizations' => ['Customers', 'Edit customer accounts and their contracts'],
        'view-subscriptions' => ['Customers', 'See subscriptions'],
        'view-renewals' => ['Customers', 'See renewals'],
        'view-usage' => ['Customers', 'See how customers use the product'],
        'view-provisioning' => ['Customers', 'See clinic set-up runs'],
        'view-onboarding' => ['Customers', 'See onboarding'],
        'view-integrations' => ['Customers', 'See connected services'],

        'view-support' => ['Support', 'See support tickets'],
        'manage-support' => ['Support', 'Open, answer, assign and close tickets'],
        'manage-support-targets' => ['Support', 'Set response and resolution targets'],
        'view-tasks' => ['Support', 'See tasks'],

        'view-finance' => ['Finance', 'Open the finance area'],
        'view-revenue' => ['Finance', 'See revenue and subscriptions income'],
        'view-invoices' => ['Finance', 'See invoices'],
        'view-payments' => ['Finance', 'See payments'],
        'record-payment' => ['Finance', 'Record a payment'],
        'manage-refunds' => ['Finance', 'Refund and void payments'],
        'view-expenses' => ['Finance', 'See expenses'],
        'manage-expenses' => ['Finance', 'Add expenses and vendors'],
        'approve-expenses' => ['Finance', 'Approve or reject expenses'],

        'view-employees' => ['People', 'See the employee list'],
        'employees.view' => ['People', 'See employee details'],
        'manage-employees' => ['People', 'Add and edit employees'],
        'employees.manage' => ['People', 'Manage employee records'],
        'departments.manage' => ['People', 'Manage departments'],
        'view-attendance' => ['People', "See everyone's attendance"],
        'manage-attendance' => ['People', 'Correct attendance'],
        'view-leave' => ['People', "See everyone's leave"],
        'manage-leave' => ['People', 'Manage leave types and balances'],
        'approve-leave' => ['People', 'Approve or decline leave'],
        'view-payroll' => ['People', 'See payroll'],
        'manage-payroll' => ['People', 'Prepare and pay payroll'],
        'approve-payroll' => ['People', 'Approve payroll'],
        'view-incentives' => ['People', 'See incentives'],
        'manage-incentives' => ['People', 'Award incentives'],

        'manage-settings' => ['Administration', 'Change company settings'],
        'view-audit-logs' => ['Administration', 'See the audit trail and security review'],
        'view-platform' => ['Administration', 'See platform health'],
        'roles.manage' => ['Administration', 'Decide what roles may do (CEO only)'],
    ];

    /** @return list<string> every permission this screen can show, give or take away */
    public static function names(): array
    {
        return array_keys(self::ENTRIES);
    }

    /** Whether the permission may be given to a role other than the CEO's. */
    public static function delegable(string $name): bool
    {
        return array_key_exists($name, self::ENTRIES) && ! in_array($name, self::OWNER_ONLY, true);
    }

    /**
     * The permissions as the screen shows them, in menu order.
     *
     * @return list<array{module: string, permissions: list<array{name: string, label: string, sensitive: bool, ownerOnly: bool}>}>
     */
    public static function groups(): array
    {
        $groups = [];

        foreach (self::ENTRIES as $name => [$module, $label]) {
            $groups[$module][] = [
                'name' => $name,
                'label' => $label,
                'sensitive' => in_array($name, self::SENSITIVE, true),
                'ownerOnly' => in_array($name, self::OWNER_ONLY, true),
            ];
        }

        return array_map(fn (string $module, array $permissions) => ['module' => $module, 'permissions' => $permissions], array_keys($groups), array_values($groups));
    }
}
