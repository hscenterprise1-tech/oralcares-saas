# Company Portal: role and permission matrix

Phase 1 blueprint, revision 3, 22 December 2026.

**Preserve rule.** Every permission rule already enforced and tested stays. This document records them, names the defects, and sets the target model. It does not change any role.

## 0. Evidence

- 31 roles and 174 permissions, read from `spatie_roles`, `spatie_permissions`, `spatie_role_has_permissions` on the development database. **175 permissions after migration 7**, which creates `manage-support-targets` (section 11). The 31 roles are 18 in the Company role catalogue (`CompanyRoleCatalogue`), 9 retired legacy names, and 4 clinic-side roles (Billing Staff, Clinic Admin, Doctor, Receptionist). Guard `web`. One user exists (the Master Admin), so **no role has a holder on this database**; the role definitions are seeded.
- 21 `Gate::define` aliases in `AppServiceProvider` resolve route gate names to database permissions through `App\Support\CrmPermissions`.
- Route-by-role behaviour was probed on 9 December (14,586 role and route pairs, no access changes) and is recorded in `docs/handover/company-portal-role-permission-matrix.md` and `company-portal-role-matrix.csv`. That probe is not repeated; this document links to it.
- Gate and permission usage in sections 5 and 6 was computed from source on 22 December 2026.

## 1. How access is decided

1. **Company portal boundary.** `CompanyPortalMiddleware` (alias `company_portal`) admits `master_admin` and `company_user` only (403 otherwise). In production with domain routing it also requires the `admin.` host (404 otherwise). It ends the session of an employee whose employment status ends access, and holds a user whose role requires two-factor at the setup page until it is enabled. Clinic users cannot reach Company routes.
2. **Master Admin bypass.** `Gate::before` returns true for a Master Admin on every gate. Two controls are written to hold even for them: payroll separation of duties (D11) and any rule coded as a hard business check in a service.
3. **Route gate.** `can:<ability>` on the route. Many abilities are aliases (section 5).
4. **Authorize before validate** in the action body for conditions the route cannot express.
5. **Scope.** `CrmScope` (levels: assigned, team, all) narrows leads and deals; account and contract-value rules narrow customers (`ContractValueAccess`).
6. **Policies:** `LeadPolicy`, `QuotationPolicy`, `OrganizationPolicy`, `DemoPolicy`, `TrialPolicy`, `TaskPolicy`, `ContactPolicy`, `CompanyEmployeePolicy`, `CompanyDepartmentPolicy`, `CompanyTeamPolicy`, `MarketingWhatsAppConversationPolicy`, `ActivityPolicy`.

## 2. Defects found

| ID | Finding | Evidence | Action |
|---|---|---|---|
| P1 | **Four naming conventions** (`view-leads`, `leads.view`, `view_crm`, `view own leads`) live in one table | `CrmPermissions` header comment | Canonical = kebab-case; keep aliases until Phase 15, then migrate roles |
| P2 | **Four roles hold zero permissions** (Developer, Finance, HR, Marketing) and four aliases (Support, Sales, Operations, CRM) each hold the same six | role table above | Decision D6a; map or delete after checking production holders |
| P3 | **16 permissions are defined but never referenced** by any gate, route or Company page | section 6 | Remove from seeders or wire them; a permission nobody checks gives a false sense of control |
| P4 | **Clinic roles live in the Company role table** (Doctor, Receptionist, Clinic Admin, Billing Staff) | role list | Harmless today because Clinic uses separate tables; decision D15 |
| P5 | **CEO and Super Admin hold the same 83 permissions**, and the dashboard gate is `view executive dashboard` | role list | Intended; keep. The Master Admin remains the only unconditional bypass |
| P6 | **Approval authority is not data.** Discount limits, refund limits and expense limits are not stored per role | no table | Add `approval_limits` (D-F4, D-F6) |
| P7 | Customers list exposed MRR and ARR to any `view-organizations` holder | audit 6 Dec | Closed by D1 (`ContractValueAccess`) |
| P8 | No department or branch restriction exists for Company staff | no column | Company staff are not branch scoped; scope is by CRM level and module. Add department scope only if requested (D-P1) |

## 3. Target role model

Keep the 31 roles for now. Group them into **seven departments** for dashboard and navigation purposes (a grouping label, not a new permission layer):

| Department | Roles | Landing and dashboard (target) |
|---|---|---|
| Executive | Master Admin (user type), Super Admin, CEO | Command Center |
| Sales | Sales Manager, Sales Executive, Sales Representative, Team Leader, Sales, CRM, CRM Manager | Sales dashboard (own, team or all by scope) |
| Customer success and support | Customer Success Manager, Customer Success Executive, Support Manager, Support Executive, Support | Support and customer dashboard |
| Finance | Finance Manager, Finance Executive, Billing Staff, Finance | Finance dashboard |
| HR | HR Manager, HR Executive, HR | HR dashboard |
| Marketing | Marketing Manager, Marketing Executive, Marketing | Marketing overview |
| Operations and administration | Operations Manager, Operations, System Administrator, Developer | Operations dashboard |
| Not Company roles (cross-boundary) | Doctor, Receptionist, Clinic Admin | Clinic Portal only |

## 4. Module permission summary

Permissions are shown as the canonical name. "Manage" implies the matching "view".

| Module | View | Act | Approve | Notes |
|---|---|---|---|---|
| Dashboard | `view executive dashboard` (command view); every other role is redirected to its own home | | | Blocks inside the page need their own view permission |
| CRM leads and deals | `view-leads`, `view-all-leads`, `view-team-leads`, `view own leads`, `view-unassigned-pool` | `create leads`, `edit own leads`, `assign-leads`, `convert leads`, `manage-lead-imports` (unreferenced) | | Scope level decides the rows |
| Demos, trials | `view-demos`, `view-trials` | `manage-trials` | `approve-trial-extensions` | |
| Quotations | `view-quotations` | `manage-quotations` | `approve-discounts` | |
| Targets and teams | `crm.targets.view`, `crm.teams.view` | `manage-sales-targets`, `manage-sales-teams` | | |
| Customers | `view-organizations`, `view-all-customers` | `manage-organizations` (`cs.accounts.manage`) | | Contract value: `view-finance`, `view-subscriptions` or `manage-organizations` |
| Plans | `view-plans` | `manage-packages` | | `manage-settings` also manages the price list |
| Subscriptions, renewals, usage | `view-subscriptions`, `view-renewals`, `view-usage` | `subscriptions.manage` | | |
| Payments, invoices | `view-payments`, `view-invoices` | `record-payment` | `manage-refunds` | |
| Finance, revenue | `view-finance`, `view-revenue` | | | |
| Expenses | `view-expenses` | `manage-expenses` | `approve-expenses` | |
| Employees, attendance, leave | `view-employees`, `view-attendance`, `view-leave` | `manage-employees`, `manage-attendance`, `manage-leave` | `approve-leave` | |
| Payroll, incentives | `view-payroll`, `view-incentives` | `manage-payroll`, `manage-incentives` | `approve-payroll` | Preparer cannot approve |
| Support | `view-support` | `manage-support` | | `support.assign` and `support.reply` are defined but unreferenced (P3) |
| Provisioning, onboarding | `view-provisioning`, `view-onboarding`, `view-pending-onboarding` | `cs.accounts.manage`, `onboarding.manage` | | |
| Marketing | `view-marketing`, `view-campaigns`, `view-contacts`, `view-templates` | `manage-marketing-contacts`, `manage-marketing-templates`, `send-marketing-campaigns`, `manage-marketing-settings`, `manage-marketing-compliance`, `emergency-marketing-killswitch` | | |
| Reports | `view-reports` plus the module permission for each section | | | CSV applies the same masking |
| Audit | `view-audit-logs` | | | |
| Settings, security | `view-integrations` | `manage-settings`, `roles.manage` | | `manage-own-two-factor` for any company user |

## 5. Gate aliases used on routes (generated)

Each is a `Gate::define` that resolves to database permissions.

| Gate (used on routes) | Resolves to |
|---|---|
| `manage-own-two-factor` | in_array($user->user_type, [UserType::MasterAdmin, UserType::CompanyUser], true) |
| `clinic-whatsapp.view` | CrmPermissions::checkAny($user, 'view-integrations', 'manage-settings') |
| `clinic-whatsapp.manage` | CrmPermissions::check($user, 'manage-settings') |
| `company.settings.manage` | CrmPermissions::check($user, 'manage-settings') |
| `crm.packages.view` | CrmPermissions::check($user, 'view-plans') |
| `crm.operations.view` | CrmScope::isManager($user) |
| `crm.packages.manage` | CrmPermissions::checkAny($user, 'manage-packages', 'manage-settings') |
| `crm.teams.manage` | CrmPermissions::check($user, 'manage-sales-teams') |
| `crm.targets.view` | CrmPermissions::checkAny($user, 'view-crm', 'view-leads') |
| `crm.targets.manage` | CrmPermissions::check($user, 'manage-sales-targets') |
| `crm.onboarding.view` | CrmPermissions::checkAny($user, 'view-onboarding', 'view-pending-onboarding') |
| `crm.subscriptions.view` | CrmPermissions::checkAny($user, 'view-subscriptions', 'view-crm') |
| `crm.renewals.view` | CrmPermissions::checkAny($user, 'view-renewals', 'view-crm') |
| `crm.dashboard.view` | CrmPermissions::checkAny($user, 'view-crm', 'view-leads') |
| `company.search` | in_array($user->user_type, [UserType::CompanyUser, UserType::MasterAdmin], true) |
| `cs.accounts.view` | CrmPermissions::checkAny($user, 'view-organizations', 'view-crm') |
| `cs.accounts.manage` | CrmPermissions::check($user, 'manage-organizations') |
| `cs.renewals.view` | CrmPermissions::checkAny($user, 'view-renewals', 'view-crm') |
| `crm.overview.team` | CrmScope::isManager($user) |
| `crm.quotations.approve` | CrmPermissions::check($user, 'approve-discounts') |
| `crm.trials.approve-extension` | CrmPermissions::check($user, 'approve-trial-extensions') |

## 6. Permission usage (computed)

A name used on a route that is not in the permission table is either a gate alias from section 5 or a policy ability; those are expected and are not defects.



- Permissions defined: 174
- Referenced by a route `can:` gate or by name in `app/` or Company pages: 158
- Defined but never referenced: 16

**Defined but never referenced (16):** `crm.delete`, `finance.manage`, `leads.delete`, `manage billing`, `manage_activities`, `manage_contacts`, `manage-crm-settings`, `manage-lead-imports`, `support.assign`, `support.reply`, `view-branches`, `view-clinics`, `view-crm-analytics`, `view-doctors`, `view-operations`, `view-sales-targets`


| Permission | Routes gated | Named elsewhere in code |
|---|---|---|
| `analytics.view` | 0 | yes |
| `appointment.create` | 0 | yes |
| `appointment.manage` | 0 | yes |
| `appointment.view` | 0 | yes |
| `approve-discounts` | 0 | yes |
| `approve-expenses` | 0 | yes |
| `approve-leave` | 0 | yes |
| `approve-payroll` | 0 | yes |
| `approve-trial-extensions` | 0 | yes |
| `assign-leads` | 0 | yes |
| `billing.create` | 0 | yes |
| `billing.view` | 0 | yes |
| `billing.view_own_fees` | 0 | yes |
| `branch.manage` | 0 | yes |
| `catalog.manage` | 0 | yes |
| `clinical.cross_branch` | 0 | yes |
| `clinical.edit` | 0 | yes |
| `clinical.view` | 0 | yes |
| `clinics.manage` | 0 | yes |
| `clinics.view` | 0 | yes |
| `collections.view` | 0 | yes |
| `consent.manage` | 0 | yes |
| `convert leads` | 0 | yes |
| `create leads` | 0 | yes |
| `crm.create` | 0 | yes |
| `crm.update` | 0 | yes |
| `crm.view` | 0 | yes |
| `dashboard.view` | 0 | yes |
| `day_closing.approve` | 0 | yes |
| `day_closing.perform` | 0 | yes |
| `day_closing.view` | 0 | yes |
| `dental.desk.run` | 0 | yes |
| `departments.manage` | 0 | yes |
| `discount.apply` | 0 | yes |
| `documents.manage` | 0 | yes |
| `edit own leads` | 0 | yes |
| `emergency-marketing-killswitch` | 1 | yes |
| `employees.manage` | 0 | yes |
| `employees.view` | 0 | yes |
| `expense.approve` | 0 | yes |
| `expense.manage` | 0 | yes |
| `expense.view` | 0 | yes |
| `finance.view` | 0 | yes |
| `front_office.operate` | 0 | yes |
| `imaging.manage` | 0 | yes |
| `inventory.manage` | 0 | yes |
| `inventory.use` | 0 | yes |
| `inventory.view` | 0 | yes |
| `leads.create` | 0 | yes |
| `leads.update` | 0 | yes |
| `leads.view` | 0 | yes |
| `leave.approve` | 0 | yes |
| `leave.request` | 0 | yes |
| `manage_leads` | 0 | yes |
| `manage_organizations` | 0 | yes |
| `manage_tasks` | 0 | yes |
| `manage-attendance` | 6 | yes |
| `manage-employees` | 6 | yes |
| `manage-expenses` | 6 | yes |
| `manage-incentives` | 0 | yes |
| `manage-leave` | 4 | yes |
| `manage-marketing-compliance` | 3 | yes |
| `manage-marketing-contacts` | 14 | yes |
| `manage-marketing-settings` | 14 | yes |
| `manage-marketing-templates` | 4 | yes |
| `manage-notifications` | 0 | yes |
| `manage-organizations` | 0 | yes |
| `manage-packages` | 0 | yes |
| `manage-payroll` | 0 | yes |
| `manage-quotations` | 0 | yes |
| `manage-refunds` | 3 | yes |
| `manage-sales-targets` | 0 | yes |
| `manage-sales-teams` | 0 | yes |
| `manage-settings` | 0 | yes |
| `manage-support` | 7 | yes |
| `manage-trials` | 0 | yes |
| `onboarding.manage` | 0 | yes |
| `package.sell` | 0 | yes |
| `patient.create` | 0 | yes |
| `patient.edit` | 0 | yes |
| `patient.merge` | 0 | yes |
| `patient.search` | 0 | yes |
| `patient.view` | 0 | yes |
| `payment.collect` | 0 | yes |
| `payroll.manage` | 0 | yes |
| `payroll.view` | 0 | yes |
| `physio.session.confirm` | 0 | yes |
| `practitioner.manage` | 0 | yes |
| `prescription.manage` | 0 | yes |
| `price.override` | 0 | yes |
| `profit.view` | 0 | yes |
| `queue.manage` | 0 | yes |
| `record-payment` | 0 | yes |
| `refund.process` | 0 | yes |
| `renewals.manage` | 0 | yes |
| `reports.financial` | 0 | yes |
| `reports.view` | 0 | yes |
| `roles.manage` | 1 | yes |
| `send-marketing-campaigns` | 20 | yes |
| `settings.manage` | 0 | yes |
| `staff.documents.verify` | 0 | yes |
| `staff.manage` | 0 | yes |
| `subscriptions.manage` | 0 | yes |
| `subscriptions.view` | 0 | yes |
| `support.view` | 0 | yes |
| `tasks.manage` | 0 | yes |
| `tasks.view` | 0 | yes |
| `teams.manage` | 0 | yes |
| `treatment.execute` | 0 | yes |
| `treatment.start` | 0 | yes |
| `trials.manage` | 0 | yes |
| `trials.provision` | 0 | yes |
| `view executive dashboard` | 1 | yes |
| `view own leads` | 0 | yes |
| `view_crm` | 0 | yes |
| `view-ai-content` | 0 | yes |
| `view-all-customers` | 0 | yes |
| `view-all-leads` | 0 | yes |
| `view-analytics` | 0 | yes |
| `view-attendance` | 1 | yes |
| `view-audit-logs` | 2 | yes |
| `view-campaigns` | 0 | yes |
| `view-contacts` | 0 | yes |
| `view-crm` | 0 | yes |
| `view-demos` | 0 | yes |
| `view-employees` | 3 | yes |
| `view-expenses` | 3 | yes |
| `view-finance` | 1 | yes |
| `view-incentives` | 0 | yes |
| `view-integrations` | 1 | yes |
| `view-invoices` | 6 | yes |
| `view-leads` | 0 | yes |
| `view-leave` | 1 | yes |
| `view-marketing` | 111 | yes |
| `view-notifications` | 1 | yes |
| `view-onboarding` | 0 | yes |
| `view-organizations` | 0 | yes |
| `view-payments` | 2 | yes |
| `view-payroll` | 0 | yes |
| `view-pending-onboarding` | 0 | yes |
| `view-pipeline` | 0 | yes |
| `view-plans` | 0 | yes |
| `view-platform` | 1 | yes |
| `view-provisioning` | 3 | yes |
| `view-quotations` | 0 | yes |
| `view-renewals` | 0 | yes |
| `view-reports` | 2 | yes |
| `view-revenue` | 1 | yes |
| `view-subscriptions` | 4 | yes |
| `view-support` | 3 | yes |
| `view-tasks` | 0 | yes |
| `view-team-leads` | 0 | yes |
| `view-templates` | 0 | yes |
| `view-trials` | 0 | yes |
| `view-unassigned-pool` | 0 | yes |
| `view-usage` | 2 | yes |
| `visit.create` | 0 | yes |
| `visit.view` | 0 | yes |

## 7. Roles and the permissions each holds (generated, development database)

| Role | Permissions held |
|---|---|
| **Billing Staff** (13) | `billing.create`, `billing.view`, `collections.view`, `discount.apply`, `leave.request`, `package.sell`, `patient.search`, `patient.view`, `payment.collect`, `price.override`, `reports.financial`, `reports.view`, `view-reports` |
| **CEO** (83) | `approve-discounts`, `approve-expenses`, `approve-leave`, `approve-payroll`, `approve-trial-extensions`, `assign-leads`, `convert leads`, `create leads`, `departments.manage`, `edit own leads`, `emergency-marketing-killswitch`, `employees.manage`, `employees.view`, `manage-attendance`, `manage-crm-settings`, `manage-employees`, `manage-expenses`, `manage-incentives`, `manage-lead-imports`, `manage-leave`, `manage-marketing-compliance`, `manage-marketing-contacts`, `manage-marketing-settings`, `manage-marketing-templates`, `manage-notifications`, `manage-organizations`, `manage-packages`, `manage-payroll`, `manage-quotations`, `manage-refunds`, `manage-sales-targets`, `manage-sales-teams`, `manage-settings`, `manage-support`, `manage-trials`, `record-payment`, `roles.manage`, `send-marketing-campaigns`, `teams.manage`, `trials.provision`, `view executive dashboard`, `view-ai-content`, `view-all-customers`, `view-all-leads`, `view-analytics`, `view-attendance`, `view-audit-logs`, `view-campaigns`, `view-contacts`, `view-crm`, `view-crm-analytics`, `view-demos`, `view-employees`, `view-expenses`, `view-finance`, `view-incentives`, `view-integrations`, `view-invoices`, `view-leads`, `view-leave`, `view-marketing`, `view-notifications`, `view-onboarding`, `view-organizations`, `view-payments`, `view-payroll`, `view-pipeline`, `view-plans`, `view-platform`, `view-provisioning`, `view-quotations`, `view-renewals`, `view-reports`, `view-revenue`, `view-sales-targets`, `view-subscriptions`, `view-support`, `view-tasks`, `view-team-leads`, `view-templates`, `view-trials`, `view-unassigned-pool`, `view-usage` |
| **Clinic Admin** (39) | `appointment.create`, `appointment.manage`, `appointment.view`, `branch.manage`, `catalog.manage`, `clinical.cross_branch`, `clinical.edit`, `clinical.view`, `consent.manage`, `dental.desk.run`, `documents.manage`, `front_office.operate`, `imaging.manage`, `inventory.manage`, `inventory.use`, `inventory.view`, `leave.approve`, `leave.request`, `patient.create`, `patient.edit`, `patient.merge`, `patient.search`, `patient.view`, `physio.session.confirm`, `practitioner.manage`, `prescription.manage`, `queue.manage`, `reports.view`, `roles.manage`, `settings.manage`, `staff.documents.verify`, `staff.manage`, `treatment.execute`, `treatment.start`, `view-audit-logs`, `view-integrations`, `view-reports`, `visit.create`, `visit.view` |
| **CRM** (6) | `manage_activities`, `manage_contacts`, `manage_leads`, `manage_organizations`, `manage_tasks`, `view_crm` |
| **CRM Manager** (13) | `manage-crm-settings`, `manage-lead-imports`, `manage-organizations`, `view-all-leads`, `view-contacts`, `view-crm`, `view-demos`, `view-leads`, `view-pipeline`, `view-plans`, `view-quotations`, `view-tasks`, `view-trials` |
| **Customer Success Executive** (9) | `view-all-customers`, `view-onboarding`, `view-organizations`, `view-provisioning`, `view-renewals`, `view-subscriptions`, `view-support`, `view-tasks`, `view-usage` |
| **Customer Success Manager** (12) | `manage-organizations`, `manage-support`, `view-all-customers`, `view-onboarding`, `view-organizations`, `view-provisioning`, `view-renewals`, `view-reports`, `view-subscriptions`, `view-support`, `view-tasks`, `view-usage` |
| **Developer** (0) | none |
| **Doctor** (20) | `appointment.view`, `billing.create`, `billing.view_own_fees`, `clinical.cross_branch`, `clinical.edit`, `clinical.view`, `consent.manage`, `documents.manage`, `inventory.use`, `inventory.view`, `leave.request`, `package.sell`, `patient.search`, `patient.view`, `payment.collect`, `prescription.manage`, `queue.manage`, `treatment.execute`, `treatment.start`, `visit.view` |
| **Finance** (0) | none |
| **Finance Executive** (8) | `manage-expenses`, `record-payment`, `view-all-customers`, `view-expenses`, `view-finance`, `view-invoices`, `view-organizations`, `view-payments` |
| **Finance Manager** (20) | `approve-expenses`, `approve-payroll`, `manage-expenses`, `manage-incentives`, `manage-payroll`, `manage-refunds`, `record-payment`, `view-all-customers`, `view-expenses`, `view-finance`, `view-incentives`, `view-invoices`, `view-organizations`, `view-payments`, `view-payroll`, `view-plans`, `view-renewals`, `view-reports`, `view-revenue`, `view-subscriptions` |
| **HR** (0) | none |
| **HR Executive** (7) | `employees.view`, `manage-attendance`, `manage-employees`, `manage-leave`, `view-attendance`, `view-employees`, `view-leave` |
| **HR Manager** (17) | `approve-leave`, `approve-payroll`, `departments.manage`, `employees.manage`, `employees.view`, `manage-attendance`, `manage-employees`, `manage-incentives`, `manage-leave`, `manage-payroll`, `teams.manage`, `view-attendance`, `view-employees`, `view-incentives`, `view-leave`, `view-payroll`, `view-reports` |
| **Marketing** (0) | none |
| **Marketing Executive** (9) | `manage-marketing-contacts`, `manage-marketing-templates`, `send-marketing-campaigns`, `view-ai-content`, `view-analytics`, `view-campaigns`, `view-contacts`, `view-marketing`, `view-templates` |
| **Marketing Manager** (13) | `emergency-marketing-killswitch`, `manage-marketing-compliance`, `manage-marketing-contacts`, `manage-marketing-settings`, `manage-marketing-templates`, `send-marketing-campaigns`, `view-ai-content`, `view-analytics`, `view-campaigns`, `view-contacts`, `view-marketing`, `view-reports`, `view-templates` |
| **Operations** (6) | `manage_activities`, `manage_contacts`, `manage_leads`, `manage_organizations`, `manage_tasks`, `view_crm` |
| **Operations Manager** (49) | `approve-discounts`, `approve-leave`, `approve-trial-extensions`, `assign-leads`, `convert leads`, `create leads`, `edit own leads`, `employees.view`, `manage-organizations`, `manage-quotations`, `manage-sales-targets`, `manage-sales-teams`, `manage-support`, `manage-trials`, `trials.provision`, `view executive dashboard`, `view-all-customers`, `view-all-leads`, `view-attendance`, `view-contacts`, `view-crm`, `view-crm-analytics`, `view-demos`, `view-employees`, `view-expenses`, `view-finance`, `view-integrations`, `view-invoices`, `view-leads`, `view-leave`, `view-marketing`, `view-notifications`, `view-onboarding`, `view-organizations`, `view-payments`, `view-pipeline`, `view-plans`, `view-provisioning`, `view-quotations`, `view-renewals`, `view-reports`, `view-revenue`, `view-sales-targets`, `view-subscriptions`, `view-support`, `view-tasks`, `view-trials`, `view-unassigned-pool`, `view-usage` |
| **Receptionist** (25) | `appointment.create`, `appointment.manage`, `appointment.view`, `billing.create`, `billing.view`, `collections.view`, `consent.manage`, `day_closing.perform`, `day_closing.view`, `dental.desk.run`, `documents.manage`, `front_office.operate`, `inventory.view`, `leave.request`, `package.sell`, `patient.create`, `patient.edit`, `patient.merge`, `patient.search`, `patient.view`, `payment.collect`, `physio.session.confirm`, `queue.manage`, `visit.create`, `visit.view` |
| **Sales** (6) | `manage_activities`, `manage_contacts`, `manage_leads`, `manage_organizations`, `manage_tasks`, `view_crm` |
| **Sales Executive** (15) | `convert leads`, `create leads`, `edit own leads`, `manage-quotations`, `manage-trials`, `view-contacts`, `view-crm`, `view-demos`, `view-leads`, `view-pipeline`, `view-plans`, `view-quotations`, `view-tasks`, `view-trials`, `view-unassigned-pool` |
| **Sales Manager** (25) | `approve-discounts`, `approve-trial-extensions`, `assign-leads`, `convert leads`, `create leads`, `edit own leads`, `manage-quotations`, `manage-sales-targets`, `manage-sales-teams`, `manage-trials`, `trials.provision`, `view-all-leads`, `view-contacts`, `view-crm`, `view-crm-analytics`, `view-demos`, `view-leads`, `view-pipeline`, `view-plans`, `view-quotations`, `view-reports`, `view-sales-targets`, `view-tasks`, `view-trials`, `view-unassigned-pool` |
| **Sales Representative** (14) | `convert leads`, `create leads`, `edit own leads`, `view own leads`, `view-contacts`, `view-crm`, `view-demos`, `view-leads`, `view-pipeline`, `view-plans`, `view-quotations`, `view-tasks`, `view-trials`, `view-unassigned-pool` |
| **Super Admin** (83) | `approve-discounts`, `approve-expenses`, `approve-leave`, `approve-payroll`, `approve-trial-extensions`, `assign-leads`, `convert leads`, `create leads`, `departments.manage`, `edit own leads`, `emergency-marketing-killswitch`, `employees.manage`, `employees.view`, `manage-attendance`, `manage-crm-settings`, `manage-employees`, `manage-expenses`, `manage-incentives`, `manage-lead-imports`, `manage-leave`, `manage-marketing-compliance`, `manage-marketing-contacts`, `manage-marketing-settings`, `manage-marketing-templates`, `manage-notifications`, `manage-organizations`, `manage-packages`, `manage-payroll`, `manage-quotations`, `manage-refunds`, `manage-sales-targets`, `manage-sales-teams`, `manage-settings`, `manage-support`, `manage-trials`, `record-payment`, `roles.manage`, `send-marketing-campaigns`, `teams.manage`, `trials.provision`, `view executive dashboard`, `view-ai-content`, `view-all-customers`, `view-all-leads`, `view-analytics`, `view-attendance`, `view-audit-logs`, `view-campaigns`, `view-contacts`, `view-crm`, `view-crm-analytics`, `view-demos`, `view-employees`, `view-expenses`, `view-finance`, `view-incentives`, `view-integrations`, `view-invoices`, `view-leads`, `view-leave`, `view-marketing`, `view-notifications`, `view-onboarding`, `view-organizations`, `view-payments`, `view-payroll`, `view-pipeline`, `view-plans`, `view-platform`, `view-provisioning`, `view-quotations`, `view-renewals`, `view-reports`, `view-revenue`, `view-sales-targets`, `view-subscriptions`, `view-support`, `view-tasks`, `view-team-leads`, `view-templates`, `view-trials`, `view-unassigned-pool`, `view-usage` |
| **Support** (6) | `manage_activities`, `manage_contacts`, `manage_leads`, `manage_organizations`, `manage_tasks`, `view_crm` |
| **Support Executive** (5) | `manage-support`, `view-all-customers`, `view-organizations`, `view-support`, `view-tasks` |
| **Support Manager** (6) | `manage-support`, `view-all-customers`, `view-organizations`, `view-reports`, `view-support`, `view-tasks` |
| **System Administrator** (13) | `employees.view`, `manage-employees`, `manage-notifications`, `manage-packages`, `manage-settings`, `roles.manage`, `view-audit-logs`, `view-employees`, `view-integrations`, `view-notifications`, `view-plans`, `view-platform`, `view-reports` |
| **Team Leader** (17) | `convert leads`, `create leads`, `edit own leads`, `manage-quotations`, `manage-trials`, `view-contacts`, `view-crm`, `view-demos`, `view-leads`, `view-pipeline`, `view-plans`, `view-quotations`, `view-sales-targets`, `view-tasks`, `view-team-leads`, `view-trials`, `view-unassigned-pool` |

## 8. Data visibility, financial permissions, approvals, scope

| Rule | Current | Target |
|---|---|---|
| Lead and deal rows | `CrmScope` levels: assigned (own), team, all. `view-all-leads` and `view-team-leads` widen | Keep |
| Customer rows | `view-organizations`; `view-all-customers` for all | Keep |
| Contract value (MRR, ARR) | Only `view-finance`, `view-subscriptions`, `manage-organizations` (D1); applies to list, sort, export, detail | Keep |
| Report sections | `view-reports` opens the page; each section also needs its module permission; CSV masked the same way | Keep |
| Money recording | `record-payment`; refunds `manage-refunds` | Add amount limits and a second approver (D-F6) |
| Payroll | Preparer cannot approve; payer may be anyone with `manage-payroll` after another user approves (D11, D11a) | Keep |
| Expense | `approve-expenses`; `ExpenseService` compares `submitted_by` with the actor and blocks self-approval (found in code; test coverage to be confirmed in Phase 10) | Keep (D-F5 covers the payer rule) |
| Employee self-service | No `can:` gate by design; every query is narrowed to the signed-in person | Keep, test each query |
| Department restriction | None | Not requested; leave (D-P1) |
| Branch scope | Not applicable to Company staff. Clinic branch scope is Clinic's | Keep the boundary |
| Organization scope | Provider's own organization for CRM and marketing; customer organization for account data | See finding T1 in the database document |
| Master Admin | All gates true | Keep; audit every Master Admin write |
| Two-factor | Enforced by role through `CompanyTwoFactor`; recovery codes; lockout throttles | Keep |

## 9. Tests required in Phase 17

1. A role-by-route probe regenerated from the live route table (the 9 December probe is a snapshot).
2. A test that fails if a Company route has no `can:` gate and no `authorize` in its body and is not in a short allow-list (`SecurityReviewService` exists; extend it).
3. A test that fails if a permission is defined but unreferenced, or referenced but undefined.
4. Export parity: for each exportable screen, the CSV for a restricted role equals the screen for that role.

## 10. Permissions and authority required by the target architecture (all ADD; revision 2)

None of these exists today. Each is created in the phase shown with a route gate, a policy or gate alias, a role grant in the seeders, and a 403 test. Names follow the canonical kebab-case convention.

| Permission | Purpose | Suggested holders | Phase |
|---|---|---|---|
| `view-approvals-inbox` | See the inbox (it lists only what the viewer may decide) | Every approver role | 3 |
| `view-system-health` | See the system-health block and detail | CEO, Super Admin, System Administrator | 3 |
| `manage-approval-limits` | Edit limits per role | CEO, Super Admin | 7 |
| `manage-tax-master`, `manage-numbering` | Tax rates and numbering series | Finance Manager | 7 |
| `manage-plan-prices` | Add a future plan price | Finance Manager, CEO | 7 |
| `apply-customer-credit` | Apply credit to an invoice | Finance Executive and above | 8 |
| `approve-refunds` | Decide refunds and credit notes above the executive limit; second approver above the manager limit | Finance Manager, CEO | 9 |
| `manage-payment-recovery` | Reminder rules, recovery tasks | Finance Manager | 9 |
| `view-ledger`, `view-financial-statements` | Read the ledger and statements | Finance Manager, CEO, accountant | 10 |
| `post-journals` | Create manual journals | Accountant (Finance Manager) | 10 |
| `approve-journals` | Approve manual journals above the limit (never the poster) | CEO or Finance Manager other than the poster | 10 |
| `manage-chart-of-accounts` | Add and deactivate accounts, expense category map | Accountant | 10 |
| `manage-bank-reconciliation` | Import statements, match, reconcile | Finance Executive, Finance Manager | 10 |
| `close-period` | Soft and hard close a month, year close | Finance Manager | 10 |
| `reopen-period` | Reopen a closed period | CEO only | 10 |
| `write-off-bad-debt` | Propose and approve a write-off (two people) | Finance Manager, CEO | 10 |
| `manage-deduction-catalogue`, `manage-statutory-settings` | Payroll components and statutory rates | HR Manager with Finance Manager | 11 |
| `approve-payroll-recoveries` | Approve advance, asset or excess-pay recoveries | HR Manager | 11 |
| `manage-offboarding` | Run an exit | HR Manager, HR Executive | 11 |
| `manage-support-routing` | Routing and escalation rules | Support Manager | 12 |
| `view-support-ratings` | See customer ratings | Support Manager, CEO | 12 |
| `manage-report-schedules` | Create scheduled reports | Anyone with the report's own permission, for their role's view | 15 |
| `manage-sessions` | See and end sessions | System Administrator, CEO | 15 |

**Approval authority table (target).** Limits are data (`approval_limits`), set by the owner; the lines below state the structure only.

| Action | First approver | Second approver | Separation |
|---|---|---|---|
| Discount | Sales Manager up to limit | CEO above | Requester is not approver |
| Refund or credit note | Finance Manager up to limit | CEO above | Requester is not approver |
| Expense | `approve-expenses` holder | Payer is not the approver above a limit (D-F5) | Submitter is not approver |
| Payroll run | `approve-payroll` | none | Preparer is not approver, Master Admin included |
| Payroll recovery | HR Manager | Finance Manager for excess-pay recovery | Employee acknowledgement required |
| Manual journal | Poster | `approve-journals` holder above limit | Poster is not approver |
| Bad-debt write-off | Finance Manager | CEO | Two people |
| Period reopen | CEO | none | Reason mandatory |
| Plan price change | Finance Manager | CEO | Effective date in the future only |
| Role or permission change | `roles.manage` holder | none | Audit entry mandatory; Master Admin changes are audited too |

**Department and branch restriction (decision recorded).** Company staff are not branch scoped. The scope tools are the CRM level (own, team, all), module permissions, the contract-value rule (D1) and report-section rules. A department scope is not introduced unless the owner asks (D-P1).

## 11. Reconciliation of `manage-support-targets` and migration 7 (Revision 3, finding 6)

Checked on 22 December 2026 against the code, the role catalogue, the development database and the tests.

| Layer | Finding |
|---|---|
| Purpose | Lets a person set the first-response and resolution time targets per ticket priority (the support SLA targets) |
| Gate and route | Route `POST company/support/sla` (`company.support.sla.update`) sits in the Company support group behind `can:manage-support`. The action `SupportController::updateSla` then calls `Gate::authorize('manage-support-targets')` before it validates, so the stricter permission is enforced in the action body, visible to the route audit. The support page tells the screen `can.manageTargets = Gate::allows('manage-support-targets')`, so the button is shown only to those it would not refuse |
| Role catalogue (`CompanyRoleCatalogue`, 18 roles) | Named for Operations Manager, Customer Success Manager and Support Manager; CEO and Super Admin receive every permission the catalogue names, which includes this one. Not granted to Support Executive |
| Migration 7 (`2026_12_13_150853`) | Creates the permission if absent and grants it to exactly five roles: CEO, Super Admin, Operations Manager, Customer Success Manager, Support Manager. `down()` deletes the permission, which removes it from every role |
| Development database | The permission is **not defined** there (not among the 174), because migration 7 has not run. The only difference between the catalogue and the seeded roles is this permission on exactly those five roles: CEO 84 vs 83, Super Admin 84 vs 83, Operations Manager 50 vs 49, Customer Success Manager 13 vs 12, Support Manager 7 vs 6; the other 13 catalogue roles match exactly. After migration 7 the database equals the catalogue |
| Effect until migration 7 runs | On the development database only the Master Admin can set SLA targets (the Master Admin bypass); the Support Manager and the four other roles are refused. On a fresh install the permission comes from the seeder and the migration together |
| Tests | `CompanyRoleLimitsTest` proves Support Manager, Customer Success Manager and Operations Manager may set targets and Support Executive may not (response 403, no row written, and the screen flag matches); it also runs migration 7 against a database that already has the roles and shows the grant, and shows Support Executive is not granted. `CustomerOperationsTest` uses an agent that holds the permission |
| Earlier statement corrected | The usage computation in section 6 compared route and code references with the permissions defined on the development database, so it could not list this permission; it is referenced in code and defined in the catalogue and migration |

**Reconciled counts.** Permissions named by the catalogue: 84. Defined on the development database: 174 now, 175 after migration 7. Roles: 31 on the database, of which 18 are in the catalogue.

**Required actions (documentation only now; code and database untouched).** (1) Apply migration 7 to the development database under decision D-G2 (it is a Company migration with a working `down()`). (2) Add a test, in Phase 12, that the SLA route is reachable by each of the five roles and refused for the others, using the catalogue as the source of truth. (3) Add a permission-reference test in Phase 17 that fails when the catalogue names a permission the database lacks after migrations.

**Proposed permissions added by Revision 3 (all ADD, Phase 14 unless stated).** `view-whatsapp-quarantine` (see quarantined inbound messages of the shared number, Company operations role only, content masked by default) and `resolve-whatsapp-quarantine` (assign a quarantined message to a clinic after verification, always audited). Phase 9 adds `view-payment-integrity` (see the nightly payment-to-receipt check) for Finance Manager and System Administrator.
