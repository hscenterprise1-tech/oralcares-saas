# Company Portal: module matrix

Phase 1 blueprint, revision 3, 22 December 2026. Phase numbers follow the approved roadmap (Phase 3 Command Center to Phase 18 launch). Companion to `COMPANY-PORTAL-MASTER-BLUEPRINT.md`.

**How to read this.** Each row is a feature of one of the 14 modules. Classes: **KEEP** (works, evidenced, change styling only), **FIX** (keep, repair a named defect), **REBUILD** (redo the screen or structure, keep the business rule), **REMOVE**, **ADD** (does not exist).

**Evidence rule.** "Exists" means a route, controller, table or job was found in this repository on 22 December 2026. "Works" rests on the test and walk evidence recorded in `docs/handover/` (9 and 10 December), not on a fresh browser walk. Nothing below was assumed from a name.

**Gate names.** A gate such as `crm.packages.view` is a `Gate::define` alias that resolves to a database permission. See `COMPANY-PORTAL-PERMISSION-MATRIX.md`.

## 1. Super Admin Command Center

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Landing for Master Admin, CEO, Super Admin | `CompanyDashboardController@index`, route gated `can:view executive dashboard`; others are redirected by `SendToOwnHome` to `CompanyHome` | FIX | One page is composed by permission. There is no distinct command view with cross-module health, exceptions and approvals as one queue |
| Period tabs (today, week, month, quarter, year) | `CompanyDashboardService::window()` | KEEP | |
| Money cards: collected, monthly revenue, still to collect, profit | `finance()`, `collected()`, `RevenueMetrics` | KEEP | Profit is expenses plus paid payroll. Profit definition must be frozen (blueprint section 7.6) |
| "Needs you" queue (expenses, leave, tickets, late payments) | `queue()` | FIX | Missing approvals: discounts, trial extensions, payroll, refunds, deletion requests |
| Approvals inbox (one queue for discounts, extensions, expenses, leave, payroll, refunds, journals, write-offs, recoveries, price and role changes) | Per-module approval buttons only | ADD (Phase 3) | Workflow W10; audited decisions; counts feed K28 |
| Sales block, target bar, funnel | `targetsBlock()`, `funnel()`, `sales()` | KEEP | |
| Customers, team and support block | `customers()`, `operations()` | KEEP | |
| System health (queue backlog, failed jobs, backup age, webhook failures) | Not on the dashboard. `queue:monitor` and `backup_runs` exist | ADD | Owner-facing only |
| Cash runway | Not possible: no bank balance is stored | ADD (Phase 10) | Needs bank accounts and reconciliation in the ledger (blueprint 7.7.7) |

## 2. Role-based dashboards

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Permission-composed blocks (a block is absent without its permission) | `$can('view-finance')`, `view-subscriptions`, `crm.targets.view`, `view-payments`, `view-marketing`, `view-support`, `view-employees` | KEEP | This is the correct rule and stays |
| Per-role landing page | `CompanyHome::url()` (22 role landings walked on 9 Dec) | KEEP | |
| Sales rep workspace | `Crm/MyWorkspace` | KEEP | |
| Finance, HR, Support, Operations home dashboards | Only the shared dashboard blocks | ADD | Each needs its own KPI set (blueprint section 5) |
| Employee self-service home | `People/MySpace` (`company/me`) | KEEP | |

## 3. CRM and sales management

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Leads and deals, pipeline, profile, merge, import, export | `LeadController` (20 routes), `DealController`, `LeadMergeController`, `LeadImportController`, tables `leads`, `lead_*` | KEEP | `leads.selected_plan_id` has no foreign key |
| Contacts | `contacts` (23 rows) and `marketing_contacts` (613 rows) | REBUILD | Two contact models; decision D-C1 |
| Lead scoring, next best action, autopilot | `LeadScoringEngine`, `NextBestActionService`, `DealAutopilot`, `RecalculateStaleLeadScoresJob` | KEEP | |
| Follow-ups and tasks | `CrmTaskController`, `TaskController`, `EscalateOverdueFollowupsJob`, `ChaseUncontactedLeadsJob` | KEEP | `work_items` and `tasks` and `company_work_items` overlap; confirm in Phase 5 |
| Demos | `DemoController` (10 routes), `demos`, reminder jobs | KEEP | Online demo needs a join link (rule exists) |
| Trials and extensions | `TrialController` (18), `trials`, `trial_extension_requests`, approval service | KEEP | |
| Quotations, versions, proforma, approval | `QuotationController` (25), `QuotationStateMachine` | KEEP | Discount approval limits per role are not tabled (decision D-F4) |
| Sales targets and teams | `SalesTargetController`, `TeamController` | KEEP | Duplicate `teams` and `company_teams` (cleanup C-11) |
| Calendar | `CalendarController`, `BusinessCalendarEvents` | KEEP | |
| Won-deal handoff to onboarding | `DealProvisioningController`, `ProvisionClinicFromDeal` | KEEP | See module 11 |
| Four separate statuses (sales outcome, payment, contract, subscription) | One `leads.status` mixes outcome and payment stages | REBUILD (Phase 5) | Blueprint section 3; Won means an Approved quotation settled in full (net successful payments at least the grand total minus ₹0.01), applied automatically when a payment succeeds; a void never changes a Won deal (decision E) |
| Win-back, cold-lead tidy | `ProcessDueWinBacksJob`, `TidyColdLeadsJob` | KEEP | |

## 4. Organization and customer management

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Customer list, detail, export | `CustomerSuccess/AccountController` (10 routes) | KEEP | Contract value visibility decided (D1) |
| Clinics and branches under an organization | `AccountStructureController`, `organizations`, `clinics`, `branches` | KEEP | |
| Health score, churn risk, expansion | `CommercialAccountHealthService`, `CustomerSuccessSnapshot`, `organizations.health_score` | KEEP | Overrides exist (`*_overridden_at`) |
| Customer record completion | `CustomerRecordCompleter` | KEEP | |
| Account activity and follow-ups | `AccountActivityController` | KEEP | |
| Duplicate lead/customer matching | Ambiguous matches are not merged | ADD | "Possible duplicate" queue (D7) |
| Organization lifecycle states (prospect, trial, live, suspended, churned) | `AccountLifecycleService` | FIX | States are derived, not stored; define one enum (blueprint section 3) |

## 5. Product and plan management

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Packages (plans) with price per month, GST included | `Admin/PackageController`, `company_plans`, `PlanPricingService` | KEEP | |
| Add-ons | `AddonController`, `company_package_addons` | KEEP | |
| Plan features and limits | `company_plan_features`, `features`, `company_features`, `FeatureCatalogService`, `FeatureGateService` | FIX | Three feature tables (`features`, `company_features`, `company_plan_features`); confirm which is authoritative |
| Product lines: Dental, Physio | `specialty entitlement` (plan sells specialty products; legacy plans unrestricted) | FIX (Phase 7) | No explicit product table; product is implied by plan |
| Price history and effective dates | `catalog_price_versions` is clinic-side. Company plans have none | ADD (Phase 7) | Needed so old quotations and invoices keep their price |
| Plan lifecycle (draft, active, retired) | Delete is blocked when subscribed | FIX (Phase 7) | Add retire status instead of delete |

## 6. Subscription management

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Subscription list, detail, usage | `SubscriptionsWorkspace`, `SubscriptionDetail`, `UsageWorkspace` | KEEP | |
| Renew, bulk renew, bill renewals | `SubscriptionActionController` (8), `bill-renewals` | KEEP | |
| Change plan, add-ons, entitlements, cancel | same controller, `subscription_orders`, `subscription_events` | KEEP | Proration, effective dates and credits are now documented in blueprint 7.8; build in Phase 8 |
| Lifecycle sync (expire, grace, reminders, renewal quotation) | `subscriptions:sync-lifecycle`, `SubscriptionLifecycleService` | KEEP | Reminders reach internal users only (D5) |
| One active subscription per clinic | No database unique key (D8) | FIX | Count duplicates on production first |
| MRR snapshots | `finance:capture-mrr` monthly, `company_mrr_snapshots` | KEEP | |
| Upgrade and downgrade with credit | Not found | ADD (Phase 8) | Rules in blueprint 7.8.3 to 7.8.6; terms table and customer credit |
| Subscription terms (plan, price, start, end, effective date per term) and customer credit balance | Single subscription row with events | ADD (Phase 8) | Blueprint 7.8.1 and 7.8.6; history never overwritten |
| Customer renewal reminders (30, 15, 7, 1 day, expiry) | Internal reminders only | ADD (Phase 8) | Workflow W3 |

## 7. Billing and payments

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Record payment (UPI, bank, cash), receipt, idempotency | `PaymentRecorder`, `payments`, `commercial_payments` | KEEP | |
| Void, refund, credit note | `CommercialReversalService`, routes under finance/invoices | KEEP | A void never changes the sales outcome (decision E); payment status falls back and a collections flag shows (Phases 5 and 9) |
| Canonical payment record: `commercial_payments` is the financial transaction record, `payments` is the intake record; exact 1:1 receipt rule, atomic projection, recovery, idempotency, posting source | Observer-driven projection inside the transaction; subscription charges bypass `payments`; mixed type vocabulary | REBUILD (Phase 9) | Master blueprint 7.1.1 |
| Financial immutability as defined once in master 7.1.0: `commercial_payments` immutable event history and only money-event ledger source; `payments` intake and status projection; issued invoice content immutable with `status` and `paid_at` as projections; corrections are new events; named writers and tests | `Payment` soft-deletable for pending or failed rows and its status and void columns are written without a guard; no guard on `commercial_payments` or `commercial_invoices`; `generateInvoice` uses `updateOrCreate`; one test for `Payment` only | ADD (Phase 9; ledger tables in Phase 10) | Master blueprint 7.1.0 and 7.1.2; decision D-F7 |
| Invoices with GST split, PDFs | `commercial_invoices`, `CommercialInvoiceService`, `CompanyDocumentService` | KEEP | |
| Online payment gateway | `OnlinePaymentService`, `RazorpayGateway`, webhook controller | FIX | Used from quotation payment; not proven live. Webhook signature and idempotency to be tested |
| Payment reminders and failed-payment recovery | Not found; D5 says in-app only | ADD (Phase 9) | Reminder rules, recovery link, collections task (workflow W4) |
| Refund approvals with limits and second approver; customer credit applied to later invoices | Refund and credit note routes exist; no limits as data | ADD (Phase 9) | Blueprint 7.8.10; `approval_limits` |
| Collections (who owes what) | `CollectionsService::outstanding()` | KEEP | |
| Three invoice/payment stacks | `invoices` (0 rows), `commercial_*`, `payments`+`company_quotations` | REBUILD | One ledger; no data deletion (cleanup C-13) |
| Subscription-linked invoice | `commercial_invoices.company_subscription_id` has no foreign key | FIX | |

## 8. Finance and accounting

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Overview, revenue, expenses, vendors, recurring expenses | `FinanceController` (14), `VendorController` (6) | KEEP | |
| Expense workflow: submit, approve, pay, reject | `ExpenseService`; rejection committed but its migration is pending on dev | FIX | Run migration with approval |
| GST report and export | `GstReportController` | KEEP | |
| Revenue definitions | `RevenueMetrics` (booked ARR, invoiced, collected, outstanding) | KEEP | Single definition set, to be enforced |
| Chart of accounts, journal, general ledger | No tables | ADD (Phase 10) | Decided (C): blueprint 7.7; tables in database document section 10 |
| Bank reconciliation, settlement matching | No tables | ADD (Phase 10) | Decided (C): blueprint 7.7; tables in database document section 10 |
| Authoritative money architecture (one intake, one transaction, one receivable record) | Three entry paths and a projection between two stacks (blueprint 7.1) | REBUILD (Phase 9) | Must precede the ledger |
| Posting service and manual journals with approval | None | ADD (Phase 10) | Idempotent posting keyed on source |
| Accounts receivable ledger and ageing | Outstanding per bill only | ADD (Phase 10) | Control account equals open invoices |
| Accounts payable, vendor bills, TDS | Vendors and expenses exist; no bill fields, ageing or TDS | ADD (Phase 10) | Decision D-A2 for TDS depth |
| GST registers and return data | GST report from invoices | FIX (Phase 10) | Output and input registers; credit notes in return data |
| Trial balance, Profit and Loss, Balance sheet, Cash flow | A derived net figure only | ADD (Phase 10) | Parity with dashboard figures |
| Recognised and deferred revenue | None | ADD (Phase 10) | Revenue schedules |
| Financial-year and period close, ledger go-live | None | ADD (Phase 10) | Decisions D-A5, D-A7 |
| Fixed assets and depreciation | None | OUT OF PILOT SCOPE unless D-A3 says otherwise | Account range reserved |

## 9. Employee and HR management

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Employees, departments, structure, documents | `EmployeeController` (8), `StructureController`, `EmployeeDocumentController` | KEEP | |
| Attendance, corrections, auto-close | `AttendanceController`, `attendance:*` commands | KEEP | |
| Leave types, balances, requests, approval | `LeaveController`, `LeaveTypeController`, `LeaveBalanceService` | KEEP | |
| Payroll with separation of duties | `PayrollController`, `PayrollService`, D11 | KEEP | Statutory deductions (PF, ESI, professional tax, TDS) are not modelled; authorised-deduction catalogue and recoveries are ADD in Phase 11 (blueprint 7.9) |
| Incentives paid through payroll | `IncentiveController`, `PeopleAutomation` | KEEP | D3 amount paid |
| Hiring, candidates | `HiringController`, `company_job_openings` | KEEP | |
| Assets, announcements, checklists, goals, reviews | present | KEEP | |
| Employee self-service (claims, leave, payslips) | `MySpaceController` (7) | KEEP | |
| Offboarding | Checklist exists; no exit flow | ADD (Phase 11) | Exit checklist, access removal, final settlement (workflow W14) |
| Authorised deduction catalogue, statutory settings, advances and recoveries, payslip versions | Components exist (earning or deduction); no legal reference, approver, evidence or versioning | ADD (Phase 11) | Blueprint 7.9; no deduction outside the catalogue |

## 10. Support and customer success

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Tickets, replies, internal notes, SLA targets | `SupportController` (6), `SupportTicketService`, `company_support_*` | KEEP | |
| SLA targets permission `manage-support-targets` | Route gated `manage-support`, action gated `manage-support-targets`; defined in the role catalogue and migration 7, not yet on the development database | FIX (Phase 12 test; migration under D-G2) | Permission matrix section 11 |
| Assignment | Manual only. Service comment states there is no auto-assignment and no escalation | ADD (Phase 12) | Routing rules by category, product and load |
| Escalation | Not built | ADD (Phase 12) | Two levels, each fires once |
| Customer feedback (CSAT) | No column or table | ADD (Phase 12) | Rating after resolve, low score alerts the manager |
| Knowledge library, canned replies | `SupportLibraryController` | KEEP | |
| Clinic-raised tickets | `ClinicSupportTickets` | KEEP | |
| Renewals desk, usage, customer overview | `RenewalController`, `OverviewController` | KEEP | |

## 11. Deployment and onboarding

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Won deal to clinic provisioning, idempotent, staged, cancellable | `ProvisionClinicFromDeal`, `CustomerProvisioningEngine`, `clinic_provisioning_runs` | KEEP | |
| Owner invite and password setup | `ClinicOwnerInvitation`, `ExpireOwnerInvitationsJob` | KEEP | Setup link is WhatsApp-only (4 gaps in `trial_flow_check`) |
| Setup checklist and go-live marking | `SetupController`, `AccountController@onboarding*` | KEEP | |
| Provisioning monitor and restart | `ProvisioningWorkspace`, D17 | KEEP | |
| Branch setup by company staff | `AccountStructureController` | KEEP | |
| Data migration from a previous system | `leads.migration_required` captured; no tool | ADD | |
| Training and go-live evidence | None | ADD | |
| Production deployment (server, queue supervisor, restore) | Checklist only | ADD | Phase 18 |

## 12. Marketing and communication

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Contacts, tags, import, merge, suppression | `Marketing*Contact*` controllers, 25 marketing tables | FIX | Controllers scope by `$user->organization_id` (a login with none saves unowned rows) |
| Audiences, campaigns, automations, executions | present | KEEP | Never sent live; sandbox only |
| WhatsApp inbox, templates, accounts, webhooks | `MarketingWhatsApp*` | FIX | Real Meta signature never tested |
| Shared clinic WhatsApp number: inbound routing, quarantine and code-based disambiguation | Reply context then "only clinic ever" fallback; unresolved replies kept as a raw event with no queue, retention or screen | FIX (Phase 14) | Integration document 4.1; permissions `view-whatsapp-quarantine`, `resolve-whatsapp-quarantine`; 30-day retention (D-I2) |
| Instagram | `MarketingInstagram*` | KEEP | |
| Lead sources and handoff to CRM (D18) | present | KEEP | |
| Email sending | `LeadEmailController`, `CrmEmailService`; mail driver is `log` | FIX | No live mail |
| Notifications (in-app), delivery log, announcements | `NotificationService`, `NotificationOpsController` | KEEP | |
| Clinic WhatsApp management (company view of clinic numbers) | `ClinicWhatsAppController` (9) | KEEP | Isolation described in the integration document |
| SMS | None | OUT OF SCOPE | Excluded from the pilot |

## 13. Reports and analytics

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| Reports workspace with section permissions and CSV | `ReportController`, `CompanyReportService` | KEEP | |
| Marketing analytics | `MarketingAnalyticsController` | KEEP | |
| Scheduled report delivery | Clinic monthly report exists; none for Company | ADD (Phase 15) | Schedules by role, masked, one delivery per period |
| Saved reports and report definitions | `crm_saved_views` only | ADD | |
| Cohort and churn analysis | Snapshot tables only | ADD | After MRR definitions are frozen |
| Reporting database | `ReportingDatabase` service exists | FIX | Confirm it is used by Company reports |

## 14. Settings and security

| Feature | Exists today | Class | Gap or action |
|---|---|---|---|
| One navy, teal and slate design system, no module colour themes | Six per-module accent pairs (`crmAccent.ts`) over a shared kit | REBUILD (Phase 2) | Decision A; tokens in one file; contrast AA |
| Company profile (legal name, GSTIN, bank, UPI) | `Administration/SettingsController` (2 routes) | KEEP | Only this one settings area exists |
| CRM settings, marketing settings | present | KEEP | |
| Roles and permissions UI | `RoleController`, `Roles*` pages | FIX | Four naming conventions; unreferenced permissions |
| Sign-in, two-factor, recovery codes, lockout | `CompanyLoginController`, `TwoFactorController`, throttles `company-login`, `company-2fa` | KEEP | |
| Audit log with hash chain | `security_audit_logs`, `VerifyAuditChain` | KEEP | Coverage of every money and role change to be proven in Phase 17 |
| Integrations page | `IntegrationsWorkspace` | KEEP | |
| Workflow viewer | `WorkflowController` (read-only, clinic workflow engine) | KEEP | |
| Numbering (invoice, quote, receipt series) settings | `CompanyInvoiceNumbers` on `NumberingEngine`, no settings screen | ADD (Phase 7) | Series, prefix, financial-year code, reset rule; gap-free under concurrency |
| Tax settings (GST rates, HSN/SAC) | Rate on quotation rows; no master | ADD (Phase 7) | Tax master with effective dates; invoices store the rate used |
| Session and device management | `login_histories`, `sessions` | ADD | Screen to see and end sessions |
| Data retention and export | Clinic-side `ClinicDataExport`; none for Company | ADD | |
