# Company Portal — role matrices (Phase 4)

**Generated from the code by `tests/Feature/Company/RoleMatricesDocumentTest.php`; do not edit by hand.** It reads the role catalogue, the navigation registry, the CRM, customer and contract-value scope classes and the role homes themselves, and the test fails when this file no longer matches them. Regenerate with `GENERATE_ROLE_DOCS=1 php artisan test tests/Feature/Company/RoleMatricesDocumentTest.php`.

What it does not decide: it records what each role is *given today*. It grants nothing, and the Master Admin (a user type, not a role) keeps unconditional Company access.

## 1. The 31 roles in the database, reconciled

| Group | Count | Roles | State |
|---|---|---|---|
| Company role catalogue | 18 | CEO, Super Admin, Operations Manager, Sales Manager, CRM Manager, Team Leader, Sales Executive, Marketing Manager, Marketing Executive, Customer Success Manager, Customer Success Executive, Support Manager, Support Executive, Finance Manager, Finance Executive, HR Manager, HR Executive, System Administrator | Current; each is given a home, a menu and a scope below |
| Retired legacy names | 9 | CRM, Developer, Finance, HR, Marketing, Operations, Sales, Sales Representative, Support | Kept for records that hold them. Four hold **no permission** (Developer, Finance, HR, Marketing); four are aliases that hold the same six `manage_*`/`view_crm` permissions (CRM, Operations, Sales, Support); Sales Representative holds 14. **Nothing was granted to any of them**; they are not offered when creating a user |
| Clinic-side roles | 4 | Billing Staff, Clinic Admin, Doctor, Receptionist | Belong to the Clinic Portal. A Company login holding one opens no Company module (probe, below) |

The permission sets of the retired and clinic-side roles are the development database's (a SELECT of 24 December 2026, `tests/Fixtures/CompanyRoles/dev_roles_snapshot_2026-12-24.json`). The catalogue roles in that database equal the code catalogue exactly, except that the code gives **CRM Manager** `view-organizations` and the database has not been synchronised yet (a pending catalogue sync, not run).

## 2. Role → landing page and dashboard blocks

| Role | Lands on | What the page holds for this role |
|---|---|---|
| **CEO** | Dashboard (`company.dashboard`) | Executive dashboard (the Command Center is its sibling under Admin): money cards, the needs-you queue, six-month chart, sales block, customers, team and support — each block only if the viewer holds its permission. |
| **Super Admin** | Dashboard (`company.dashboard`) | Executive dashboard (the Command Center is its sibling under Admin): money cards, the needs-you queue, six-month chart, sales block, customers, team and support — each block only if the viewer holds its permission. |
| **Operations Manager** | Operations · Today (`company.home.operations`) | Right now: Provisioning failures, Customers in setup, Usage over or near the limit, Trials ending soon, Suspended clinics. Worklists: Setups that failed, Trials about to end. In the period: Setups started, Customer setups completed, Trials started. Your work: Setups you started. Team table: none (this role manages nobody here). Waiting on you: Your tasks. Notifications: own, with unread count. |
| **Sales Manager** | CRM Overview (`company.crm.overview`) | CRM overview: pipeline, conversion, targets, team; the manager-only sections are gated by `crm.overview.team`. |
| **CRM Manager** | CRM Overview (`company.crm.overview`) | CRM overview: pipeline, conversion, targets, team; the manager-only sections are gated by `crm.overview.team`. |
| **Team Leader** | My Work (`company.crm.my-workspace`) | My work: the person's own leads, follow-ups, demos, trials and quotations, narrowed by CRM scope. |
| **Sales Executive** | My Work (`company.crm.my-workspace`) | My work: the person's own leads, follow-ups, demos, trials and quotations, narrowed by CRM scope. |
| **Marketing Manager** | Marketing Overview (`company.marketing.overview`) | Marketing overview: campaigns, contacts, messages, compliance and what needs a reply. |
| **Marketing Executive** | Marketing Overview (`company.marketing.overview`) | Marketing overview: campaigns, contacts, messages, compliance and what needs a reply. |
| **Customer Success Manager** | Customers · Today (`company.customer-success.overview`) | Customers · Today: renewals, onboarding, customer health and what needs a call, narrowed by customer scope. |
| **Customer Success Executive** | Customers · Today (`company.customer-success.overview`) | Customers · Today: renewals, onboarding, customer health and what needs a call, narrowed by customer scope. |
| **Support Manager** | Support · Today (`company.home.support`) | Right now: Open tickets, Past their resolution time, Median first reply, Customers at high risk. Worklists: Waiting for someone, Open tickets by person, Assigned to you. In the period: Tickets opened, Tickets resolved. Your work: Tickets you resolved, Open with you now, Yours past their time. Team table: The whole support desk. Waiting on you: Yours past their time. Notifications: own, with unread count. Said plainly as not available: Customer satisfaction. |
| **Support Executive** | Support · Today (`company.home.support`) | Right now: Open tickets, Past their resolution time, Median first reply, Customers at high risk. Worklists: Waiting for someone, Assigned to you. In the period: Tickets opened, Tickets resolved. Your work: Tickets you resolved, Open with you now, Yours past their time. Team table: none (this role manages nobody here). Waiting on you: Yours past their time. Notifications: own, with unread count. Said plainly as not available: Customer satisfaction. |
| **Finance Manager** | Finance Overview (`company.finance.overview`) | Finance overview: money in and out, MRR, ageing of receivables, commitments, payroll, collections, and this month's GST (invoices permission). |
| **Finance Executive** | Payments (`company.finance.payments.index`) | Payments: what is to collect and what was received, with the record-payment action. |
| **HR Manager** | People · Today (`company.home.hr`) | Right now: Active employees, On leave today, Leave waiting, Present today, Latest payroll run, Open positions. Worklists: Leave waiting on you, Documents expiring. In the period: Leave requested, Leave decided, Leave days approved, Days present, New joiners. Your work: Leave you decided, Days you were present, Joining and exit steps you completed. Team table: Everyone on record. Waiting on you: Joining and exit steps still open. Notifications: own, with unread count. Said plainly as not available: Probation reviews and offboarding. |
| **HR Executive** | People · Today (`company.home.hr`) | Right now: Active employees, On leave today, Leave waiting, Present today, Open positions. Worklists: Leave waiting on you, Documents expiring. In the period: Leave requested, Leave decided, Leave days approved, Days present, New joiners. Your work: Days you were present, Joining and exit steps you completed. Team table: none (this role manages nobody here). Waiting on you: Joining and exit steps still open. Notifications: own, with unread count. Said plainly as not available: Probation reviews and offboarding. |
| **System Administrator** | Administration · Today (`company.home.admin`) | Right now: Platform health, Queue, Failed jobs, Scheduler, Backups, Staff accounts. Worklists: Checks that need a look, Recent activity. In the period: Events recorded, Sign-in problems, Role changes, Jobs that failed, Staff accounts created. Your work: Changes you made, Your sign-ins. Team table: Everyone with company access. Waiting on you: Accounts with no role, Retired or clinic-side roles still held, Roles that differ from the approved catalogue. Notifications: own, with unread count. Said plainly as not available: Active sessions. |

Each block on a role home is built on the server only when the viewer holds that block's permission; a block they may not see is not in the payload. The same holds for the module overviews, whose gating is in the module matrix.

### 2a. The existing dashboards, by designation

| Role | Executive dashboard | Command Center | CRM overview | My Work | Customers · Today | Marketing overview | Finance overview | Payments |
|---|---|---|---|---|---|---|---|---|
| **CEO** | yes | yes, every block it may see | every lead in the company; contract value shown | own queue, approvals only where they hold the right | every customer account | yes | with the GST card | yes |
| **Super Admin** | yes | yes, every block it may see | every lead in the company; contract value shown | own queue, approvals only where they hold the right | every customer account | yes | with the GST card | yes |
| **Operations Manager** | yes | — | every lead in the company; contract value shown | own queue, approvals only where they hold the right | every customer account | yes | with the GST card | yes |
| **Sales Manager** | — | — | every lead in the company; contract value masked | own queue, approvals only where they hold the right | — | — | — | — |
| **CRM Manager** | — | — | every lead in the company; contract value shown | own queue, approvals only where they hold the right | only accounts assigned to them | — | — | — |
| **Team Leader** | — | — | own leads and the leads of their team; contract value masked | own queue, approvals only where they hold the right | — | — | — | — |
| **Sales Executive** | — | — | only leads assigned to them; contract value masked | own queue, approvals only where they hold the right | — | — | — | — |
| **Marketing Manager** | — | — | — | — | — | yes | — | — |
| **Marketing Executive** | — | — | — | — | — | yes | — | — |
| **Customer Success Manager** | — | — | — | — | every customer account | — | — | — |
| **Customer Success Executive** | — | — | — | — | every customer account | — | — | — |
| **Support Manager** | — | — | — | — | every customer account | — | — | — |
| **Support Executive** | — | — | — | — | every customer account | — | — | — |
| **Finance Manager** | — | — | — | — | every customer account | — | with the GST card | yes |
| **Finance Executive** | — | — | — | — | every customer account | — | with the GST card | yes |
| **HR Manager** | — | — | — | — | — | — | — | — |
| **HR Executive** | — | — | — | — | — | — | — | — |
| **System Administrator** | — | — | — | — | — | — | — | — |

Every cell is computed from the gate on the route and the scope classes, for a real user holding only that role. A dash means the page answers 403 (the executive dashboard answers by sending the person to their own home).

## 3. Role → navigation (what the menu offers)

| Role | Menu, by pillar |
|---|---|
| **CEO** | **Dashboard**: Dashboard · **CRM**: CRM Overview, Deals, Trials, Commercials, My Work, Team & Targets, Calendar, Sales Teams · **Marketing**: Marketing Overview, Contacts, Conversations, Message Log, Segments, Campaigns, Instagram, Automations, Execution Logs, Analytics, Marketing Settings · **Customers**: Today, Customers, Renewals, Setup, Support · **Finance**: Revenue Overview, Revenue, Invoices, Payments, Vendors & Bills, GST Report, Expenses · **People**: My Space, Tasks, Performance, Employees, Org Structure, Attendance, Leave, Payroll, Hiring, Assets, Announcements, Incentives · **Admin**: Command Center, Roles & Permissions, Security, Audit, Integrations, Clinic WhatsApp, Plans & Packages, Delivery Log, Reports, Settings |
| **Super Admin** | **Dashboard**: Dashboard · **CRM**: CRM Overview, Deals, Trials, Commercials, My Work, Team & Targets, Calendar, Sales Teams · **Marketing**: Marketing Overview, Contacts, Conversations, Message Log, Segments, Campaigns, Instagram, Automations, Execution Logs, Analytics, Marketing Settings · **Customers**: Today, Customers, Renewals, Setup, Support · **Finance**: Revenue Overview, Revenue, Invoices, Payments, Vendors & Bills, GST Report, Expenses · **People**: My Space, Tasks, Performance, Employees, Org Structure, Attendance, Leave, Payroll, Hiring, Assets, Announcements, Incentives · **Admin**: Command Center, Roles & Permissions, Security, Audit, Integrations, Clinic WhatsApp, Plans & Packages, Delivery Log, Reports, Settings |
| **Operations Manager** | **Dashboard**: Dashboard · **CRM**: CRM Overview, Deals, Trials, Commercials, My Work, Team & Targets, Calendar, Sales Teams · **Marketing**: Marketing Overview, Contacts, Conversations, Message Log, Segments, Campaigns, Instagram, Automations, Execution Logs, Analytics, Marketing Settings · **Customers**: Today, Customers, Renewals, Setup, Support · **Finance**: Revenue Overview, Revenue, Invoices, Payments, Vendors & Bills, GST Report, Expenses · **People**: My Space, Tasks, Performance, Employees, Org Structure, Attendance, Leave, Assets, Announcements · **Admin**: Integrations, Clinic WhatsApp, Plans & Packages, Delivery Log, Reports, Settings |
| **Sales Manager** | **CRM**: CRM Overview, Deals, Trials, Commercials, My Work, Team & Targets, Calendar, Sales Teams · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Plans & Packages, Reports, Settings |
| **CRM Manager** | **CRM**: CRM Overview, Deals, Trials, Commercials, My Work, Team & Targets, Calendar · **Customers**: Today, Customers, Setup · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Plans & Packages, Settings |
| **Team Leader** | **CRM**: CRM Overview, Deals, Trials, Commercials, My Work, Team & Targets, Calendar · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Plans & Packages, Settings |
| **Sales Executive** | **CRM**: CRM Overview, Deals, Trials, Commercials, My Work, Team & Targets, Calendar · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Plans & Packages, Settings |
| **Marketing Manager** | **CRM**: Calendar · **Marketing**: Marketing Overview, Contacts, Conversations, Message Log, Segments, Campaigns, Instagram, Automations, Execution Logs, Analytics, Marketing Settings · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Reports, Settings |
| **Marketing Executive** | **CRM**: Calendar · **Marketing**: Marketing Overview, Contacts, Conversations, Message Log, Segments, Campaigns, Instagram, Automations, Execution Logs, Analytics, Marketing Settings · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Settings |
| **Customer Success Manager** | **CRM**: Calendar · **Customers**: Today, Customers, Renewals, Setup, Support · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Reports, Settings |
| **Customer Success Executive** | **CRM**: Calendar · **Customers**: Today, Customers, Renewals, Setup, Support · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Settings |
| **Support Manager** | **CRM**: Calendar · **Customers**: Today, Customers, Setup, Support · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Reports, Settings |
| **Support Executive** | **CRM**: Calendar · **Customers**: Today, Customers, Setup, Support · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Settings |
| **Finance Manager** | **CRM**: Calendar · **Customers**: Today, Customers, Renewals, Setup · **Finance**: Revenue Overview, Revenue, Invoices, Payments, Vendors & Bills, GST Report, Expenses · **People**: My Space, Tasks, Performance, Attendance, Leave, Payroll, Announcements, Incentives · **Admin**: Plans & Packages, Reports, Settings |
| **Finance Executive** | **CRM**: Calendar · **Customers**: Today, Customers, Setup · **Finance**: Revenue Overview, Invoices, Payments, Vendors & Bills, GST Report, Expenses · **People**: My Space, Tasks, Performance, Attendance, Leave, Announcements · **Admin**: Settings |
| **HR Manager** | **CRM**: Calendar · **People**: My Space, Tasks, Performance, Employees, Org Structure, Attendance, Leave, Payroll, Hiring, Assets, Announcements, Incentives · **Admin**: Reports, Settings |
| **HR Executive** | **CRM**: Calendar · **People**: My Space, Tasks, Performance, Employees, Org Structure, Attendance, Leave, Hiring, Assets, Announcements · **Admin**: Settings |
| **System Administrator** | **CRM**: Calendar · **People**: My Space, Tasks, Performance, Employees, Org Structure, Attendance, Leave, Hiring, Assets, Announcements · **Admin**: Roles & Permissions, Security, Audit, Integrations, Clinic WhatsApp, Plans & Packages, Delivery Log, Reports, Settings |

The menu is filtered by the same permissions the routes enforce, and a probe (`RoleRouteProbeTest`) asks for every page of the portal for every role over HTTP, so an entry that the route refuses cannot hide behind a hidden link.

## 4. Role → data scope

| Role | Leads and deals | Customer accounts | Contract value | Money figures | People data |
|---|---|---|---|---|---|
| **CEO** | every lead in the company | every customer account | shown (MRR, ARR, plan value) | Finance overview, revenue analytics, invoices and GST, payments and receivables, expenses, payroll, incentives | all employees (module read permission) |
| **Super Admin** | every lead in the company | every customer account | shown (MRR, ARR, plan value) | Finance overview, revenue analytics, invoices and GST, payments and receivables, expenses, payroll, incentives | all employees (module read permission) |
| **Operations Manager** | every lead in the company | every customer account | shown (MRR, ARR, plan value) | Finance overview, revenue analytics, invoices and GST, payments and receivables, expenses | all employees (module read permission) |
| **Sales Manager** | every lead in the company | no customer accounts | masked everywhere: list, sort, export and detail | none | themselves and, if they manage anyone, their direct reports |
| **CRM Manager** | every lead in the company | only accounts assigned to them | shown (MRR, ARR, plan value) | none | themselves and, if they manage anyone, their direct reports |
| **Team Leader** | own leads and the leads of their team | no customer accounts | masked everywhere: list, sort, export and detail | none | themselves and, if they manage anyone, their direct reports |
| **Sales Executive** | only leads assigned to them | no customer accounts | masked everywhere: list, sort, export and detail | none | themselves and, if they manage anyone, their direct reports |
| **Marketing Manager** | only leads assigned to them | no customer accounts | masked everywhere: list, sort, export and detail | none | themselves and, if they manage anyone, their direct reports |
| **Marketing Executive** | only leads assigned to them | no customer accounts | masked everywhere: list, sort, export and detail | none | themselves and, if they manage anyone, their direct reports |
| **Customer Success Manager** | only leads assigned to them | every customer account | shown (MRR, ARR, plan value) | none | themselves and, if they manage anyone, their direct reports |
| **Customer Success Executive** | only leads assigned to them | every customer account | shown (MRR, ARR, plan value) | none | themselves and, if they manage anyone, their direct reports |
| **Support Manager** | only leads assigned to them | every customer account | masked everywhere: list, sort, export and detail | none | themselves and, if they manage anyone, their direct reports |
| **Support Executive** | only leads assigned to them | every customer account | masked everywhere: list, sort, export and detail | none | themselves and, if they manage anyone, their direct reports |
| **Finance Manager** | only leads assigned to them | every customer account | shown (MRR, ARR, plan value) | Finance overview, revenue analytics, invoices and GST, payments and receivables, expenses, payroll, incentives | themselves and, if they manage anyone, their direct reports |
| **Finance Executive** | only leads assigned to them | every customer account | shown (MRR, ARR, plan value) | Finance overview, invoices and GST, payments and receivables, expenses | themselves and, if they manage anyone, their direct reports |
| **HR Manager** | only leads assigned to them | no customer accounts | masked everywhere: list, sort, export and detail | payroll, incentives | all employees (module read permission) |
| **HR Executive** | only leads assigned to them | no customer accounts | masked everywhere: list, sort, export and detail | none | all employees (module read permission) |
| **System Administrator** | only leads assigned to them | no customer accounts | masked everywhere: list, sort, export and detail | none | all employees (module read permission) |

## 5. Approval authority

| Role | May approve | Limit |
|---|---|---|
| **CEO** | approve-expenses, approve-payroll, approve-leave, approve-discounts, approve-trial-extensions | No amount limit is stored: the permission is the whole authority (decision D-F4/D-F6) |
| **Super Admin** | approve-expenses, approve-payroll, approve-leave, approve-discounts, approve-trial-extensions | No amount limit is stored: the permission is the whole authority (decision D-F4/D-F6) |
| **Operations Manager** | approve-leave, approve-discounts, approve-trial-extensions | No amount limit is stored: the permission is the whole authority (decision D-F4/D-F6) |
| **Sales Manager** | approve-discounts, approve-trial-extensions | No amount limit is stored: the permission is the whole authority (decision D-F4/D-F6) |
| **CRM Manager** | none | — |
| **Team Leader** | none | — |
| **Sales Executive** | none | — |
| **Marketing Manager** | none | — |
| **Marketing Executive** | none | — |
| **Customer Success Manager** | none | — |
| **Customer Success Executive** | none | — |
| **Support Manager** | none | — |
| **Support Executive** | none | — |
| **Finance Manager** | approve-expenses, approve-payroll | No amount limit is stored: the permission is the whole authority (decision D-F4/D-F6) |
| **Finance Executive** | none | — |
| **HR Manager** | approve-payroll, approve-leave | No amount limit is stored: the permission is the whole authority (decision D-F4/D-F6) |
| **HR Executive** | none | — |
| **System Administrator** | none | — |

Separation of duties that holds for everyone, the Master Admin included: a payroll run is approved by someone other than its preparer; an expense is not approved by the person who raised it. Discount, refund and expense *limits* per role are not data today, so none can be enforced; the table and the screen for them are a Phase 7/9 deliverable that needs a migration and your approval.

## 6. Role → permissions held

- **CEO** (84): `approve-discounts`, `approve-expenses`, `approve-leave`, `approve-payroll`, `approve-trial-extensions`, `assign-leads`, `convert leads`, `create leads`, `departments.manage`, `edit own leads`, `emergency-marketing-killswitch`, `employees.manage`, `employees.view`, `manage-attendance`, `manage-crm-settings`, `manage-employees`, `manage-expenses`, `manage-incentives`, `manage-lead-imports`, `manage-leave`, `manage-marketing-compliance`, `manage-marketing-contacts`, `manage-marketing-settings`, `manage-marketing-templates`, `manage-notifications`, `manage-organizations`, `manage-packages`, `manage-payroll`, `manage-quotations`, `manage-refunds`, `manage-sales-targets`, `manage-sales-teams`, `manage-settings`, `manage-support`, `manage-support-targets`, `manage-trials`, `record-payment`, `roles.manage`, `send-marketing-campaigns`, `teams.manage`, `trials.provision`, `view executive dashboard`, `view-ai-content`, `view-all-customers`, `view-all-leads`, `view-analytics`, `view-attendance`, `view-audit-logs`, `view-campaigns`, `view-contacts`, `view-crm`, `view-crm-analytics`, `view-demos`, `view-employees`, `view-expenses`, `view-finance`, `view-incentives`, `view-integrations`, `view-invoices`, `view-leads`, `view-leave`, `view-marketing`, `view-notifications`, `view-onboarding`, `view-organizations`, `view-payments`, `view-payroll`, `view-pipeline`, `view-plans`, `view-platform`, `view-provisioning`, `view-quotations`, `view-renewals`, `view-reports`, `view-revenue`, `view-sales-targets`, `view-subscriptions`, `view-support`, `view-tasks`, `view-team-leads`, `view-templates`, `view-trials`, `view-unassigned-pool`, `view-usage`
- **Super Admin** (84): `approve-discounts`, `approve-expenses`, `approve-leave`, `approve-payroll`, `approve-trial-extensions`, `assign-leads`, `convert leads`, `create leads`, `departments.manage`, `edit own leads`, `emergency-marketing-killswitch`, `employees.manage`, `employees.view`, `manage-attendance`, `manage-crm-settings`, `manage-employees`, `manage-expenses`, `manage-incentives`, `manage-lead-imports`, `manage-leave`, `manage-marketing-compliance`, `manage-marketing-contacts`, `manage-marketing-settings`, `manage-marketing-templates`, `manage-notifications`, `manage-organizations`, `manage-packages`, `manage-payroll`, `manage-quotations`, `manage-refunds`, `manage-sales-targets`, `manage-sales-teams`, `manage-settings`, `manage-support`, `manage-support-targets`, `manage-trials`, `record-payment`, `roles.manage`, `send-marketing-campaigns`, `teams.manage`, `trials.provision`, `view executive dashboard`, `view-ai-content`, `view-all-customers`, `view-all-leads`, `view-analytics`, `view-attendance`, `view-audit-logs`, `view-campaigns`, `view-contacts`, `view-crm`, `view-crm-analytics`, `view-demos`, `view-employees`, `view-expenses`, `view-finance`, `view-incentives`, `view-integrations`, `view-invoices`, `view-leads`, `view-leave`, `view-marketing`, `view-notifications`, `view-onboarding`, `view-organizations`, `view-payments`, `view-payroll`, `view-pipeline`, `view-plans`, `view-platform`, `view-provisioning`, `view-quotations`, `view-renewals`, `view-reports`, `view-revenue`, `view-sales-targets`, `view-subscriptions`, `view-support`, `view-tasks`, `view-team-leads`, `view-templates`, `view-trials`, `view-unassigned-pool`, `view-usage`
- **Operations Manager** (50): `approve-discounts`, `approve-leave`, `approve-trial-extensions`, `assign-leads`, `convert leads`, `create leads`, `edit own leads`, `employees.view`, `manage-organizations`, `manage-quotations`, `manage-sales-targets`, `manage-sales-teams`, `manage-support`, `manage-support-targets`, `manage-trials`, `trials.provision`, `view executive dashboard`, `view-all-customers`, `view-all-leads`, `view-attendance`, `view-contacts`, `view-crm`, `view-crm-analytics`, `view-demos`, `view-employees`, `view-expenses`, `view-finance`, `view-integrations`, `view-invoices`, `view-leads`, `view-leave`, `view-marketing`, `view-notifications`, `view-onboarding`, `view-organizations`, `view-payments`, `view-pipeline`, `view-plans`, `view-provisioning`, `view-quotations`, `view-renewals`, `view-reports`, `view-revenue`, `view-sales-targets`, `view-subscriptions`, `view-support`, `view-tasks`, `view-trials`, `view-unassigned-pool`, `view-usage`
- **Sales Manager** (25): `approve-discounts`, `approve-trial-extensions`, `assign-leads`, `convert leads`, `create leads`, `edit own leads`, `manage-quotations`, `manage-sales-targets`, `manage-sales-teams`, `manage-trials`, `trials.provision`, `view-all-leads`, `view-contacts`, `view-crm`, `view-crm-analytics`, `view-demos`, `view-leads`, `view-pipeline`, `view-plans`, `view-quotations`, `view-reports`, `view-sales-targets`, `view-tasks`, `view-trials`, `view-unassigned-pool`
- **CRM Manager** (14): `manage-crm-settings`, `manage-lead-imports`, `manage-organizations`, `view-all-leads`, `view-contacts`, `view-crm`, `view-demos`, `view-leads`, `view-organizations`, `view-pipeline`, `view-plans`, `view-quotations`, `view-tasks`, `view-trials`
- **Team Leader** (17): `convert leads`, `create leads`, `edit own leads`, `manage-quotations`, `manage-trials`, `view-contacts`, `view-crm`, `view-demos`, `view-leads`, `view-pipeline`, `view-plans`, `view-quotations`, `view-sales-targets`, `view-tasks`, `view-team-leads`, `view-trials`, `view-unassigned-pool`
- **Sales Executive** (15): `convert leads`, `create leads`, `edit own leads`, `manage-quotations`, `manage-trials`, `view-contacts`, `view-crm`, `view-demos`, `view-leads`, `view-pipeline`, `view-plans`, `view-quotations`, `view-tasks`, `view-trials`, `view-unassigned-pool`
- **Marketing Manager** (13): `emergency-marketing-killswitch`, `manage-marketing-compliance`, `manage-marketing-contacts`, `manage-marketing-settings`, `manage-marketing-templates`, `send-marketing-campaigns`, `view-ai-content`, `view-analytics`, `view-campaigns`, `view-contacts`, `view-marketing`, `view-reports`, `view-templates`
- **Marketing Executive** (9): `manage-marketing-contacts`, `manage-marketing-templates`, `send-marketing-campaigns`, `view-ai-content`, `view-analytics`, `view-campaigns`, `view-contacts`, `view-marketing`, `view-templates`
- **Customer Success Manager** (13): `manage-organizations`, `manage-support`, `manage-support-targets`, `view-all-customers`, `view-onboarding`, `view-organizations`, `view-provisioning`, `view-renewals`, `view-reports`, `view-subscriptions`, `view-support`, `view-tasks`, `view-usage`
- **Customer Success Executive** (9): `view-all-customers`, `view-onboarding`, `view-organizations`, `view-provisioning`, `view-renewals`, `view-subscriptions`, `view-support`, `view-tasks`, `view-usage`
- **Support Manager** (7): `manage-support`, `manage-support-targets`, `view-all-customers`, `view-organizations`, `view-reports`, `view-support`, `view-tasks`
- **Support Executive** (5): `manage-support`, `view-all-customers`, `view-organizations`, `view-support`, `view-tasks`
- **Finance Manager** (20): `approve-expenses`, `approve-payroll`, `manage-expenses`, `manage-incentives`, `manage-payroll`, `manage-refunds`, `record-payment`, `view-all-customers`, `view-expenses`, `view-finance`, `view-incentives`, `view-invoices`, `view-organizations`, `view-payments`, `view-payroll`, `view-plans`, `view-renewals`, `view-reports`, `view-revenue`, `view-subscriptions`
- **Finance Executive** (8): `manage-expenses`, `record-payment`, `view-all-customers`, `view-expenses`, `view-finance`, `view-invoices`, `view-organizations`, `view-payments`
- **HR Manager** (17): `approve-leave`, `approve-payroll`, `departments.manage`, `employees.manage`, `employees.view`, `manage-attendance`, `manage-employees`, `manage-incentives`, `manage-leave`, `manage-payroll`, `teams.manage`, `view-attendance`, `view-employees`, `view-incentives`, `view-leave`, `view-payroll`, `view-reports`
- **HR Executive** (7): `employees.view`, `manage-attendance`, `manage-employees`, `manage-leave`, `view-attendance`, `view-employees`, `view-leave`
- **System Administrator** (13): `employees.view`, `manage-employees`, `manage-notifications`, `manage-packages`, `manage-settings`, `roles.manage`, `view-audit-logs`, `view-employees`, `view-integrations`, `view-notifications`, `view-plans`, `view-platform`, `view-reports`

## 7. Role-by-role responsibilities

### CEO

*Sees and approves everything in the company.*

- **Landing:** Dashboard (`company.dashboard`).
- **Records visible:** leads and deals — every lead in the company; customers — every customer account; contract value — shown (MRR, ARR, plan value); people — all employees (module read permission).
- **Sales:** can see leads; see every lead in the company; see their team's leads; create leads; edit leads they own; convert a lead to a deal; assign leads to other people; see and claim leads nobody owns; see the pipeline; see demos; see trials; create and change trials; provision a trial; approve trial extensions; see quotations; create and change quotations; approve discounts; see sales targets; set sales targets; manage sales teams; see contacts; see tasks; see CRM analytics; change CRM settings; import leads; open the CRM; see plans and prices.
- **Customers:** can see customer accounts; see every customer account; create and change customer accounts; see contracts; see and work renewals; see usage against limits; see provisioning; see onboarding.
- **Support:** can see the support desk; reply to, assign and resolve tickets; set support response and resolution targets.
- **Finance:** can open Finance; see revenue analytics; see invoices and the GST report; see payments and what is owed; record a payment; give refunds and credit notes; see expenses; raise and change expenses; approve expenses; change packages and prices.
- **People:** can see employees; see employee profiles; create and change employees, hiring and documents; manage employee records; manage departments; manage teams; see everyone's attendance; mark and correct attendance; see everyone's leave; enter and change leave; decide leave; see payroll; prepare and pay payroll; approve payroll; see incentives; manage incentives.
- **Marketing:** can open Marketing; see campaigns; see templates; use AI content; see marketing analytics; manage marketing contacts; send campaigns; manage message templates; manage consent and opt-outs; change marketing settings; freeze all outbound marketing.
- **Administration:** can open the executive dashboard; manage roles and who holds them; change company settings; read the audit trail; see integrations; see platform health; manage notifications; see notification operations; open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** approve-expenses, approve-payroll, approve-leave, approve-discounts, approve-trial-extensions.
- **Financial visibility:** Finance overview, revenue analytics, invoices and GST, payments and receivables, expenses, payroll, incentives.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way), GST report and CSV export, finance exports, marketing analytics.
- **Settings:** company settings, roles and access, CRM settings, marketing settings, notifications, packages and prices, support targets.
- **Prohibited (lacks the permission):** none.

### Super Admin

*Full access, for whoever runs the system.*

- **Landing:** Dashboard (`company.dashboard`).
- **Records visible:** leads and deals — every lead in the company; customers — every customer account; contract value — shown (MRR, ARR, plan value); people — all employees (module read permission).
- **Sales:** can see leads; see every lead in the company; see their team's leads; create leads; edit leads they own; convert a lead to a deal; assign leads to other people; see and claim leads nobody owns; see the pipeline; see demos; see trials; create and change trials; provision a trial; approve trial extensions; see quotations; create and change quotations; approve discounts; see sales targets; set sales targets; manage sales teams; see contacts; see tasks; see CRM analytics; change CRM settings; import leads; open the CRM; see plans and prices.
- **Customers:** can see customer accounts; see every customer account; create and change customer accounts; see contracts; see and work renewals; see usage against limits; see provisioning; see onboarding.
- **Support:** can see the support desk; reply to, assign and resolve tickets; set support response and resolution targets.
- **Finance:** can open Finance; see revenue analytics; see invoices and the GST report; see payments and what is owed; record a payment; give refunds and credit notes; see expenses; raise and change expenses; approve expenses; change packages and prices.
- **People:** can see employees; see employee profiles; create and change employees, hiring and documents; manage employee records; manage departments; manage teams; see everyone's attendance; mark and correct attendance; see everyone's leave; enter and change leave; decide leave; see payroll; prepare and pay payroll; approve payroll; see incentives; manage incentives.
- **Marketing:** can open Marketing; see campaigns; see templates; use AI content; see marketing analytics; manage marketing contacts; send campaigns; manage message templates; manage consent and opt-outs; change marketing settings; freeze all outbound marketing.
- **Administration:** can open the executive dashboard; manage roles and who holds them; change company settings; read the audit trail; see integrations; see platform health; manage notifications; see notification operations; open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** approve-expenses, approve-payroll, approve-leave, approve-discounts, approve-trial-extensions.
- **Financial visibility:** Finance overview, revenue analytics, invoices and GST, payments and receivables, expenses, payroll, incentives.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way), GST report and CSV export, finance exports, marketing analytics.
- **Settings:** company settings, roles and access, CRM settings, marketing settings, notifications, packages and prices, support targets.
- **Prohibited (lacks the permission):** none.

### Operations Manager

*Runs the day: sales, customers, support and approvals. Reads money and people.*

- **Landing:** Operations · Today (`company.home.operations`).
- **Records visible:** leads and deals — every lead in the company; customers — every customer account; contract value — shown (MRR, ARR, plan value); people — all employees (module read permission).
- **Sales:** can see leads; see every lead in the company; create leads; edit leads they own; convert a lead to a deal; assign leads to other people; see and claim leads nobody owns; see the pipeline; see demos; see trials; create and change trials; provision a trial; approve trial extensions; see quotations; create and change quotations; approve discounts; see sales targets; set sales targets; manage sales teams; see contacts; see tasks; see CRM analytics; open the CRM; see plans and prices.
- **Customers:** can see customer accounts; see every customer account; create and change customer accounts; see contracts; see and work renewals; see usage against limits; see provisioning; see onboarding.
- **Support:** can see the support desk; reply to, assign and resolve tickets; set support response and resolution targets.
- **Finance:** can open Finance; see revenue analytics; see invoices and the GST report; see payments and what is owed; see expenses.
- **People:** can see employees; see employee profiles; see everyone's attendance; see everyone's leave; decide leave.
- **Marketing:** can open Marketing.
- **Administration:** can open the executive dashboard; see integrations; see notification operations; open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** approve-leave, approve-discounts, approve-trial-extensions.
- **Financial visibility:** Finance overview, revenue analytics, invoices and GST, payments and receivables, expenses.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way), GST report and CSV export, finance exports, marketing analytics.
- **Settings:** support targets.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, record payments, give refunds or credit notes, see payroll, send campaigns, change roles, change company settings, read the audit trail, see platform health.

### Sales Manager

*Leads the sales team: every deal, targets, teams and discount approval.*

- **Landing:** CRM Overview (`company.crm.overview`).
- **Records visible:** leads and deals — every lead in the company; customers — no customer accounts; contract value — masked everywhere: list, sort, export and detail; people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see leads; see every lead in the company; create leads; edit leads they own; convert a lead to a deal; assign leads to other people; see and claim leads nobody owns; see the pipeline; see demos; see trials; create and change trials; provision a trial; approve trial extensions; see quotations; create and change quotations; approve discounts; see sales targets; set sales targets; manage sales teams; see contacts; see tasks; see CRM analytics; open the CRM; see plans and prices.
- **Administration:** can open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** approve-discounts, approve-trial-extensions.
- **Financial visibility:** none.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way).
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see customers outside their own accounts, change customer accounts, see platform health.

### CRM Manager

*Keeps the CRM set up and clean: lead sources, imports and settings.*

- **Landing:** CRM Overview (`company.crm.overview`).
- **Records visible:** leads and deals — every lead in the company; customers — only accounts assigned to them; contract value — shown (MRR, ARR, plan value); people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see leads; see every lead in the company; see the pipeline; see demos; see trials; see quotations; see contacts; see tasks; change CRM settings; import leads; open the CRM; see plans and prices.
- **Customers:** can see customer accounts; create and change customer accounts.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** none.
- **Settings:** CRM settings.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see customers outside their own accounts, set sales targets, see platform health.

### Team Leader

*Sells, and sees their own team’s deals and targets.*

- **Landing:** My Work (`company.crm.my-workspace`).
- **Records visible:** leads and deals — own leads and the leads of their team; customers — no customer accounts; contract value — masked everywhere: list, sort, export and detail; people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see leads; see their team's leads; create leads; edit leads they own; convert a lead to a deal; see and claim leads nobody owns; see the pipeline; see demos; see trials; create and change trials; see quotations; create and change quotations; see sales targets; see contacts; see tasks; open the CRM; see plans and prices.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** none.
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see customers outside their own accounts, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### Sales Executive

*Works their own leads: calls, demos, quotations and trials.*

- **Landing:** My Work (`company.crm.my-workspace`).
- **Records visible:** leads and deals — only leads assigned to them; customers — no customer accounts; contract value — masked everywhere: list, sort, export and detail; people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see leads; create leads; edit leads they own; convert a lead to a deal; see and claim leads nobody owns; see the pipeline; see demos; see trials; create and change trials; see quotations; create and change quotations; see contacts; see tasks; open the CRM; see plans and prices.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** none.
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see customers outside their own accounts, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### Marketing Manager

*Runs marketing: contacts, campaigns, templates, rules and settings.*

- **Landing:** Marketing Overview (`company.marketing.overview`).
- **Records visible:** leads and deals — only leads assigned to them; customers — no customer accounts; contract value — masked everywhere: list, sort, export and detail; people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see contacts.
- **Marketing:** can open Marketing; see campaigns; see templates; use AI content; see marketing analytics; manage marketing contacts; send campaigns; manage message templates; manage consent and opt-outs; change marketing settings; freeze all outbound marketing.
- **Administration:** can open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way), marketing analytics.
- **Settings:** marketing settings.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, reply to or resolve support tickets, change roles, change company settings, read the audit trail, see customers outside their own accounts, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### Marketing Executive

*Prepares and sends campaigns and replies on WhatsApp.*

- **Landing:** Marketing Overview (`company.marketing.overview`).
- **Records visible:** leads and deals — only leads assigned to them; customers — no customer accounts; contract value — masked everywhere: list, sort, export and detail; people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see contacts.
- **Marketing:** can open Marketing; see campaigns; see templates; use AI content; see marketing analytics; manage marketing contacts; send campaigns; manage message templates.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** marketing analytics.
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, reply to or resolve support tickets, change roles, change company settings, read the audit trail, see customers outside their own accounts, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### Customer Success Manager

*Looks after every customer: renewals, upgrades, setup and support.*

- **Landing:** Customers · Today (`company.customer-success.overview`).
- **Records visible:** leads and deals — only leads assigned to them; customers — every customer account; contract value — shown (MRR, ARR, plan value); people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see tasks.
- **Customers:** can see customer accounts; see every customer account; create and change customer accounts; see contracts; see and work renewals; see usage against limits; see provisioning; see onboarding.
- **Support:** can see the support desk; reply to, assign and resolve tickets; set support response and resolution targets.
- **Administration:** can open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way).
- **Settings:** support targets.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, send campaigns, change roles, change company settings, read the audit trail, see leads outside their own scope, set sales targets, see platform health.

### Customer Success Executive

*Follows up with customers and watches renewals and setup.*

- **Landing:** Customers · Today (`company.customer-success.overview`).
- **Records visible:** leads and deals — only leads assigned to them; customers — every customer account; contract value — shown (MRR, ARR, plan value); people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see tasks.
- **Customers:** can see customer accounts; see every customer account; see contracts; see and work renewals; see usage against limits; see provisioning; see onboarding.
- **Support:** can see the support desk.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** none.
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### Support Manager

*Runs the support desk and its team.*

- **Landing:** Support · Today (`company.home.support`).
- **Records visible:** leads and deals — only leads assigned to them; customers — every customer account; contract value — masked everywhere: list, sort, export and detail; people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see tasks.
- **Customers:** can see customer accounts; see every customer account.
- **Support:** can see the support desk; reply to, assign and resolve tickets; set support response and resolution targets.
- **Administration:** can open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way).
- **Settings:** support targets.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, send campaigns, change roles, change company settings, read the audit trail, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### Support Executive

*Answers customer tickets.*

- **Landing:** Support · Today (`company.home.support`).
- **Records visible:** leads and deals — only leads assigned to them; customers — every customer account; contract value — masked everywhere: list, sort, export and detail; people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see tasks.
- **Customers:** can see customer accounts; see every customer account.
- **Support:** can see the support desk; reply to, assign and resolve tickets.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** none.
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, see employee records, send campaigns, change roles, change company settings, read the audit trail, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### Finance Manager

*Collects, approves expenses and payroll, and reads every figure.*

- **Landing:** Finance Overview (`company.finance.overview`).
- **Records visible:** leads and deals — only leads assigned to them; customers — every customer account; contract value — shown (MRR, ARR, plan value); people — themselves and, if they manage anyone, their direct reports.
- **Sales:** can see plans and prices.
- **Customers:** can see customer accounts; see every customer account; see contracts; see and work renewals.
- **Finance:** can open Finance; see revenue analytics; see invoices and the GST report; see payments and what is owed; record a payment; give refunds and credit notes; see expenses; raise and change expenses; approve expenses.
- **People:** can see payroll; prepare and pay payroll; approve payroll; see incentives; manage incentives.
- **Administration:** can open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** approve-expenses, approve-payroll.
- **Financial visibility:** Finance overview, revenue analytics, invoices and GST, payments and receivables, expenses, payroll, incentives.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way), GST report and CSV export, finance exports.
- **Settings:** none.
- **Prohibited (lacks the permission):** decide leave, approve discounts, approve trial extensions, see employee records, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### Finance Executive

*Records payments and expenses.*

- **Landing:** Payments (`company.finance.payments.index`).
- **Records visible:** leads and deals — only leads assigned to them; customers — every customer account; contract value — shown (MRR, ARR, plan value); people — themselves and, if they manage anyone, their direct reports.
- **Customers:** can see customer accounts; see every customer account.
- **Finance:** can open Finance; see invoices and the GST report; see payments and what is owed; record a payment; see expenses; raise and change expenses.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** Finance overview, invoices and GST, payments and receivables, expenses.
- **Reports and exports:** GST report and CSV export, finance exports.
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, give refunds or credit notes, see payroll, see employee records, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### HR Manager

*Employees, teams, attendance, leave and payroll.*

- **Landing:** People · Today (`company.home.hr`).
- **Records visible:** leads and deals — only leads assigned to them; customers — no customer accounts; contract value — masked everywhere: list, sort, export and detail; people — all employees (module read permission).
- **People:** can see employees; see employee profiles; create and change employees, hiring and documents; manage employee records; manage departments; manage teams; see everyone's attendance; mark and correct attendance; see everyone's leave; enter and change leave; decide leave; see payroll; prepare and pay payroll; approve payroll; see incentives; manage incentives.
- **Administration:** can open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** approve-payroll, approve-leave.
- **Financial visibility:** payroll, incentives.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way).
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see customers outside their own accounts, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### HR Executive

*Keeps employee records, attendance and leave up to date.*

- **Landing:** People · Today (`company.home.hr`).
- **Records visible:** leads and deals — only leads assigned to them; customers — no customer accounts; contract value — masked everywhere: list, sort, export and detail; people — all employees (module read permission).
- **People:** can see employees; see employee profiles; create and change employees, hiring and documents; see everyone's attendance; mark and correct attendance; see everyone's leave; enter and change leave.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** none.
- **Settings:** none.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, reply to or resolve support tickets, send campaigns, change roles, change company settings, read the audit trail, see customers outside their own accounts, see leads outside their own scope, change customer accounts, set sales targets, see platform health.

### System Administrator

*Logins, roles, security, integrations and company settings.*

- **Landing:** Administration · Today (`company.home.admin`).
- **Records visible:** leads and deals — only leads assigned to them; customers — no customer accounts; contract value — masked everywhere: list, sort, export and detail; people — all employees (module read permission).
- **Sales:** can see plans and prices.
- **Finance:** can change packages and prices.
- **People:** can see employees; see employee profiles; create and change employees, hiring and documents.
- **Administration:** can manage roles and who holds them; change company settings; read the audit trail; see integrations; see platform health; manage notifications; see notification operations; open Reports.
- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.
- **Approvals:** none.
- **Financial visibility:** none.
- **Reports and exports:** Reports (each section also needs its module permission; exports are masked the same way).
- **Settings:** company settings, roles and access, notifications, packages and prices.
- **Prohibited (lacks the permission):** approve expenses, approve payroll, decide leave, approve discounts, approve trial extensions, record payments, give refunds or credit notes, open Finance, see payroll, reply to or resolve support tickets, send campaigns, see customers outside their own accounts, see leads outside their own scope, change customer accounts, set sales targets.
