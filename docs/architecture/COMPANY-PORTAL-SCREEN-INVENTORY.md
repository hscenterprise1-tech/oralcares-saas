# Company Portal: screen inventory and specification

Phase 1 blueprint, revision 3, 22 December 2026. Phase numbers follow the approved roadmap.

## 0. Scope and how this was built

- **103 screens** were found by mapping every Company route to the Inertia page its controller renders (100 pages from route mapping, plus the reports page, profile, notifications and notification preferences, which render through other controllers). Popups, drawers and printable documents belong to their parent screen and are listed under "Actions".
- Section 3 is **generated from the code**: address, read gate, write routes on the same controller, filters the controller reads, and services used. Where it shows `-` for filters, the filter is read inside a service or a form request and must be confirmed in the phase that rebuilds the screen. This document does not guess it.
- Section 2 adds the human specification (purpose, data, forms and validation, related modules, acceptance) per screen. It states what the code evidences and what the business needs.
- Page-level evidence of earlier walks stays in `docs/handover/company-portal-page-inventory.md`. This document does not repeat it.

Classes: KEEP, FIX, REBUILD, REMOVE, ADD.

## 1. Common contract: applies to every screen

Taken from the owner's binding rules (memory notes `feedback_company_ux_rules`, `feedback_compact_company_ui`, `feedback_floating_action_bar`, `feedback_no_drawers`) and the 22 December brief.

| ID | Rule |
|---|---|
| C1 Authorization | The route carries a `can:` gate or the controller authorizes before it validates. Hiding a button is never the control. Every write route has its own gate. |
| C2 Scope | Every query is narrowed by the viewer's scope (own, team, all) and fails closed when the scope cannot be established. |
| C3 Data arrives with the page | No deferred props, no skeletons, no figure that reads 0 while loading on Company pages. Server work above ~300 ms is a defect to fix in the query, not to hide. |
| C4 Empty state | Says what the screen is for, what is missing, and one next action the viewer is allowed to take. No empty state shows an action the viewer cannot perform. |
| C5 Error state | Validation errors appear inline at the field and as a toast; a refusal states the business reason ("Only ₹6,800.00 is still owed"); 403, 404, 419 and 500 use the approved error pages. |
| C6 Loading of actions | A button disables on click, shows progress, and a repeat click cannot send twice. Money and provisioning actions also carry an idempotency key server-side. |
| C7 Navigation | The back control sits above the title. Choosing a tab, filter or date does not reload or rebuild the page. Filters live behind one filter button beside search. |
| C8 Overlays | No side drawers: a centred modal or a full page with its own address. Popups get a flat footer; the floating pill action bar is for pages only. |
| C9 Design system and cards | One navy, teal and slate design system from a single token file (decision A); no module colour themes, no hard-coded colours. Cards in one set are the same size at every width. Headline figures use the shared kit (`CrmStatDeck`, `posterColumns`). |
| C10 Responsive | Checked at 375, 820 and desktop widths. On a phone, headline figures are slim one-line bands; no amount is hidden or cut; no filter is squeezed to a few letters; tables scroll inside their own container. |
| C11 Accessibility | Text contrast passes WCAG AA; every control reachable by keyboard; dialogs trap focus and return it. |
| C12 Audit | Every create, update, delete, approve, send, void and export writes an audit entry with actor, time, subject and request id. |
| C13 Money | Amounts come from `RevenueMetrics`, `CollectionsService`, `PaymentRecorder` and the shared `money()` helper. A screen never recomputes them. |
| C14 Export | Exports apply the same scope and masking as the screen (for example no MRR for a support role). |

Acceptance of any screen = C1 to C14 plus its row-specific criteria in section 2.

## 2. Screen specification by module

Authorized roles are shown as the gate that opens the screen. The roles that currently hold each gate are in `COMPANY-PORTAL-PERMISSION-MATRIX.md`. "All staff" means any signed-in company user and the controller narrows the data to their own.

### Module 1 and 2: dashboards

| Screen | Purpose | Data displayed | Key actions | Forms and validation | Related | Class | Specific acceptance |
|---|---|---|---|---|---|---|---|
| `Dashboard` | One home for each person: what the business is doing and what needs them today | Money cards, needs-you queue, six-month chart, sales block, customers, team and support, departments | Change period; every block opens the page it reads from | Period must be one of today, week, month, quarter, year | All modules | FIX | Each figure equals the figure on its drill-down page (tested). A role without a block's permission never receives that block's data in the payload. Super Admin command section added (blueprint section 5) |
| `Crm/MyWorkspace` | A rep's day: calls, demos, follow-ups | Own tasks, demos, due follow-ups | Complete task, open deal | none | CRM | KEEP | Shows only the rep's own records |
| `People/MySpace` | Employee self-service | Own attendance, leave, claims, payslips, documents | Claim expense, apply leave, upload document | Claim amount > 0, receipt file type and size; leave dates valid and not overlapping | HR, Finance | KEEP | Cannot see another employee's data by changing the address |

### Module 3: CRM and sales

| Screen | Purpose | Data displayed | Key actions | Forms and validation | Related | Class | Specific acceptance |
|---|---|---|---|---|---|---|---|
| `Crm/Dashboard` | Sales overview | Pipeline, conversion, targets, team | Drill to deals | none | Targets | KEEP | Manager-only sections hidden by `crm.overview.team` |
| `Crm/Deals/Index` | Deal board and list | Stage, owner, value, next step, expected close | Create deal, filter, import, export, bulk assign | Indian 10-digit mobile; duplicate check on phone, email, GSTIN; `create leads` permission | Marketing, Quotes | KEEP | Duplicate check never auto-merges (D7) |
| `Crm/Leads/Create` | Add a deal | Company, contact, source, interest, branches | Save | Same as above plus branch counts | | KEEP | |
| `Crm/Leads/Show` | The deal page | Timeline, people, address, quotations, payments, trial, demo, journey | Call, email, schedule demo, start trial, reopen, mark lost, merge, assign, record advance | Lost reason required; reopen reason required; advance amount ≤ owed | Finance, Provisioning | KEEP | Won status cannot be set by hand when money rules forbid it |
| `Crm/Leads/Profile` | Edit the deal profile | Discovery fields, branch counts | Save | Saving never erases other branches' counts (fixed 10 Dec) | | KEEP | Regression test exists |
| `Crm/Demos/Show` | One demo | Time, mode, join link, feedback, rating | Reschedule, cancel, record feedback | Online demo needs a join link | | KEEP | Low rating raises an alert |
| `Crm/TrialsWorkspace`, `Crm/Trials/Show` | Trials board and one trial | Dates, usage snapshot, health, extension requests | Start, extend (approval), convert, end | Extension needs a reason and approver with `approve-trial-extensions`; extension refused for a Won deal | Provisioning | KEEP | Extension cannot shorten a paid term |
| `Crm/Commercial/Index`, `Show` | Quotations and the money on one deal | Versions, tax split, payments, invoice, receipts | Create, revise, send, approve, mark paid, void, download PDFs | Discount over the role's limit needs `approve-discounts`; GST per rule; payment amount ≤ outstanding; unique bank reference | Finance | KEEP | The deal becomes Won only when an Approved quotation is settled in full (net successful payments at least the grand total minus ₹0.01); a part payment or advance never wins it |
| `Crm/Targets/Index` | Sales targets and progress | Target, booked ARR, achieved | Set target | Target ≥ 0, period valid | Incentives | KEEP | Basis is Booked ARR, said on screen |
| `Crm/Teams/Index`, `Show` | Sales teams | Members, routing, performance | Create team, add and remove member | Unique team name | | KEEP | One team model (cleanup C-11) |
| `Crm/Settings/Index` | CRM rules | Stages, SLA, scoring, sources | Save | Positive numbers | | KEEP | |
| `Calendar/Index` | One calendar for the business | Demos, tasks, holidays, renewals, grace ends, leave | Month, week, day; create item | Date and time valid | All | KEEP | Times in IST |

### Module 4: organizations and customers

| Screen | Purpose | Data displayed | Key actions | Forms and validation | Related | Class | Specific acceptance |
|---|---|---|---|---|---|---|---|
| `CustomerSuccess/Accounts/Index` | Customer list | Name, plan, state, health, value (gated) | Filter, bulk action, export | | Subscriptions | KEEP | Value hidden without `view-finance`, `view-subscriptions` or `manage-organizations` (D1) |
| `CustomerSuccess/Accounts/Show` | One customer | Clinics, branches, subscription, orders, activity, onboarding, follow-ups | Edit, add clinic and branch, add contact, follow-up, resend invite, mark go-live | GSTIN format, IFSC, mobile; go-live requires setup steps done | Support, Finance | KEEP | |
| `CustomerSuccess/Overview/Index` | Customer health | Health, churn risk, expansion | Drill | | | KEEP | |

### Modules 5 and 6: products, plans, subscriptions

| Screen | Purpose | Data displayed | Key actions | Forms and validation | Related | Class | Specific acceptance |
|---|---|---|---|---|---|---|---|
| `Admin/Packages/Index` | Price list: plans and add-ons | Price per month, GST included, limits, features | Create, edit, delete, add-on actions | Price ≥ 0; delete blocked while deals, trials, quotations or subscriptions use it | Quotes | FIX | Add retire instead of delete; price history (ADD, Phase 7) |
| `Lifecycle/SubscriptionsWorkspace` | All subscriptions | Status, term, end date, MRR | Bulk renew, bill renewals | Renew term 1, 3, 6 or 12 months | Billing | KEEP | |
| `Lifecycle/SubscriptionDetail` | One subscription | Orders, add-ons, entitlements, events | Renew, cancel, change plan, add-on, set value | Cancel needs a reason; change plan shows the price effect (ADD proration) | | KEEP | |
| `Lifecycle/UsageWorkspace` | Limits and usage | Users, doctors, branches, storage vs limit | Drill | | | KEEP | |
| `CustomerSuccess/Renewals/Index` | Renewals desk | Due in 30, 60, 90 days | Open, renew | | | KEEP | |

### Modules 7 and 8: billing, payments, finance

| Screen | Purpose | Data displayed | Key actions | Forms and validation | Related | Class | Specific acceptance |
|---|---|---|---|---|---|---|---|
| `Finance/PaymentsWorkspace` | To collect and received | Per bill: owed, paid, due date | Record payment, void | Amount ≤ owed; unique reference; void needs a reason | Quotes | KEEP | Figures equal Dashboard and Reports |
| `Finance/InvoicesWorkspace` | Invoices | Issued, paid, outstanding | Search, tabs, refund, credit note, PDF | Refund ≤ paid; credit note ≤ invoice | GST | KEEP | |
| `Finance/FinanceOverview`, `RevenueWorkspace` | Money picture | MRR, ARR, collected, booked | Period | | Reports | KEEP | Uses `RevenueMetrics` only |
| `Finance/ExpensesWorkspace` | Expenses | Status, amount, vendor, receipt | Submit, approve, reject, pay | Reject needs a reason; payer ≠ approver rule decided in D-F5 | Payroll, vendors | FIX | Rejection migration run |
| `Finance/Vendors` | Vendors and recurring expenses | | Create, edit, toggle recurring | GSTIN, PAN format | | KEEP | |
| `Finance/GstReport` | GST sales register | By month and rate | Export | | | KEEP | Equals invoice tax totals |
| (new) Accounting screens | Chart of accounts, journal, ledger, bank reconciliation, period close, P&L, balance sheet | | | | | ADD (Phase 10) | Decided (C): see "Screens to ADD" below |

### Module 9: employees and HR

| Screen | Purpose | Data displayed | Key actions | Forms and validation | Related | Class | Specific acceptance |
|---|---|---|---|---|---|---|---|
| `People/EmployeesWorkspace`, `EmployeeDetail`, `EmployeeForm`, `CompensationHistory` | Employee record and pay | Profile, department, role, documents, compensation lines | Create, edit, invite, change compensation | Unique employee code; salary components valid | Payroll, Roles | KEEP | |
| `People/StructureWorkspace` | Departments and reporting lines | | Edit | No reporting loop | | KEEP | |
| `People/AttendanceOverview`, `AttendanceDetail`, `WorkingCalendar` | Attendance and office calendar | | Correct, approve | | Payroll | KEEP | |
| `People/LeaveOverview`, `LeaveBalances`, `LeaveTypes` | Leave | | Request, approve, cancel; configure types | Cancel asks for confirmation | Payroll | KEEP | Approved unpaid leave deducts pay |
| `People/PayrollWorkspace`, `PayrollPeriodDetail`, `Payslip` | Payroll | Periods, entries, lines | New run, calculate, approve, pay | Preparer cannot approve (D11) | Finance | KEEP | Statutory deductions and the authorised-deduction catalogue are ADD in Phase 11 |
| `People/IncentivesWorkspace` | Incentives | | Award, mark paid | Paid once | Payroll | KEEP | |
| `People/Hiring`, `Assets`, `Announcements`, `Tasks`, `Performance` | Hiring, assets, notices, work items, goals and reviews | | | | | KEEP | |

### Module 10 and 11: support, onboarding

| Screen | Purpose | Data displayed | Key actions | Forms and validation | Related | Class | Specific acceptance |
|---|---|---|---|---|---|---|---|
| `Operations/SupportWorkspace`, `SupportTicketDetail` | Tickets | Status, priority, SLA due, replies | Create, assign, reply, note, resolve, close | Reply not empty; resolve needs a note | Customers | FIX | Add routing, escalation and ratings (ADD, Phase 12). SLA targets are edited with `manage-support-targets`, checked inside the action (permission matrix section 11) |
| `Operations/SupportLibrary` | Knowledge and quick replies | | CRUD | | | KEEP | |
| `CustomerSuccess/Setup/Index` | Customers still being set up | Steps done | Complete step | | Provisioning | KEEP | |
| `Lifecycle/ProvisioningWorkspace` | Clinic creation runs | Stage, attempts, last error | Restart (D17), cancel | Reason and confirm | Deals | KEEP | |

### Modules 12 and 13: marketing, communication, reports

Marketing has 29 screens: contacts and imports, audiences and builder, WhatsApp inbox and conversations, message log, lead sources, templates, Instagram, campaigns and builder, automations and builder and executions, suppression, settings, overview. All are KEEP or FIX as in the module matrix. Shared acceptance: every send passes suppression and opt-in checks; every provider call is idempotent; every record carries its organization; a campaign cannot start without a connected account. `Integrations/*`, `Operations/NotificationsWorkspace` and `Operations/ReportsWorkspace` are KEEP.

### Module 14: settings and security

| Screen | Purpose | Class | Specific acceptance |
|---|---|---|---|
| `Administration/Settings/Index` | Company profile used on every document | KEEP | GSTIN, IFSC, account number validated as typed |
| `People/RolesWorkspace`, `RoleDetail` | Roles and permissions | FIX | Shows plain-language names; flags unreferenced permissions |
| `Security/SecurityWorkspace`, `Security/TwoFactor` | Sign-in security | KEEP | |
| `Operations/AuditWorkspace` | Audit log | KEEP | Filters by actor, subject, date, event |
| `Workflow/WorkflowWorkspace` | Read-only workflow engine view | KEEP | |
| `Account/Profile`, `Notifications`, `NotificationPreferences` | Own account | FIX | Replace the shared controllers with Company-scoped pages (cleanup C-3) |
| `Auth/CompanyLogin`, `TwoFactorChallenge`, `AcceptInvitation` | Sign-in | KEEP | Frozen by the owner |

### Screens to ADD (decision G), with module, workflow and phase

Each new screen follows the common contract (section 1) and the single navy, teal and slate design system (decision A). Authorized roles are gates to be created in the phase shown; the permission matrix lists the proposed names.

| Screen | Purpose | Main data and actions | Module | Workflow | Phase |
|---|---|---|---|---|---|
| Super Admin Command Center | One view of money, sales, customers, exceptions and health | KPIs K1 to K13, K18, K21, K22, K25 to K28, K31; every block opens its detail | 1 | W10, W17 | 3 |
| Approvals inbox | Everything waiting for me, by type | List with age, requester, amount, reason; decide with reason; never own requests | 1 | W10 | 3 |
| System health | Is the platform healthy | Queue backlog, failed jobs, backup age, webhook rejections, provisioning failures, unposted sources, ledger control differences | 1, 14 | W17 | 3 |
| Sales, CRM, Finance, HR, Support, Operations dashboards | Role homes | Blocks per KPI catalogue | 2 | | 4 |
| Deal status panel (on the deal page) | Show the four statuses and the collections flag | Sales outcome, payment, contract, subscription; history. Won is shown only when an Approved quotation is settled in full; the panel explains what is missing otherwise | 3 | W11 | 5 |
| Duplicate review queue | Possible duplicate leads and customers | Compare, merge, dismiss, never auto-merge | 3, 4 | W1 | 5 |
| Customer state and history | One stored state with transitions | State, who, when, why | 4 | W2 | 6 |
| Plan price history | Prices by effective date | Add future price, view past; no edit of past rows | 5 | W12 | 7 |
| Tax master | GST rates and HSN or SAC codes | Rates with effective dates | 5, 14 | W12 | 7 |
| Numbering series | Invoice, quotation, receipt numbering | Prefix, financial-year code, padding, reset rule, next number (read-only after use) | 5, 14 | W12 | 7 |
| Approval limits | Limits per role as data | Discount, refund, credit note, expense limits; second approver | 5, 14 | W10 | 7 |
| Product list and plan-to-product link | What is sold | Dental, Physio, add-ons | 5 | | 7 |
| Subscription change wizard | Upgrade, downgrade, add-on, cancel with the exact calculation | Effective date, daily calculation, amount, GST, resulting term | 6 | W13 | 8 |
| Subscription terms and customer credit | History of terms; credit balance and applications | Terms chain, credits, applications | 6, 7 | W3, W13 | 8 |
| Renewal reminder rules | When and how customers are reminded | Days, channel, quiet hours | 6 | W3 | 8 |
| Payment recovery and reminder rules; collections list | Dunning | Reminder steps, recovery link, collections tasks, escalation | 7 | W4 | 9 |
| Credit notes, refunds with approval | Reversals with limits | Reason code, approver, status pending or completed | 7 | W4 | 9 |
| Accounting: chart of accounts | Accounts tree | Add, rename, deactivate; mapping of expense categories | 8 | W5 | 10 |
| Accounting: journal and ledger | Entries and account ledgers | Manual journal with reason and attachment, approval, reversal; drill from any figure to its source | 8 | W5 | 10 |
| Accounts receivable and payable | Sub-ledgers and ageing | By customer or vendor; ageing buckets; reconcile to control | 8 | W5 | 10 |
| Vendor bills | Bills with GSTIN, tax, due date | Create from expense, approve, pay, TDS | 8 | W5 | 10 |
| Bank and gateway reconciliation | Match statement lines | Import, matches, unmatched queue, reconcile, statement | 8 | W5 | 10 |
| GST registers and return data | Output and input registers, GSTR-1 and GSTR-3B data | Month view, export, ledger parity | 8 | W5 | 10 |
| Financial statements | Trial balance, Profit and Loss, Balance sheet, Cash flow | Period, comparison, product line, export | 8 | W5 | 10 |
| Period and year close | Month and year checklist | Checks, soft and hard close, reopen with reason | 8 | W5 | 10 |
| Deduction catalogue and statutory settings | Authorised payroll deductions | Components, legal reference, approver; statutory rates with effective dates | 9 | W15 | 11 |
| Advances and recoveries | Salary advance and recovery records | Schedule, acknowledgement, approval | 9 | W15 | 11 |
| Employee offboarding | Exit checklist | Last day, handover, assets, access removal, final pay | 9 | W14 | 11 |
| Ticket routing rules | Auto-assignment | Category, product, load | 10 | W6 | 12 |
| Escalation rules and escalated list | Overdue tickets | Two levels, owners | 10 | W6 | 12 |
| Ratings | Customer rating on a ticket and a rating report | Score, comment, low-score alerts | 10 | W6 | 12 |
| Go-live record and onboarding cancellation | Evidence and cancel flow | Checklist evidence, who, when; cancel with credit | 11 | W2 | 13 |
| Scheduled and saved reports | Recurring delivery | Report, filters, schedule, recipients, deliveries | 13 | W16 | 15 |
| Sessions and devices | See and end sessions | List, revoke | 14 | | 15 |
| Data retention and export | Policy and export | Retention settings, export request | 14 | | 15 |
| Payment integrity report | Proof that every successful payment has one receipt row and no money record was edited or deleted | Nightly check results, repairs, exceptions | 7 | W4 | 9 |
| Posting exceptions | Business records that could not post to the ledger | Unposted sources, reason, retry, resolve | 8 | W5 | 10 |
| Quarantined inbound messages (shared WhatsApp number) | Messages that could not be assigned to one clinic | Masked text, age, hold, assign with evidence, purge date; Company operations role only | 12 | W7 | 14 |

## 3. Generated route evidence

Generated on 22 December 2026 from the route table, controller bodies and the development database. "Writes" lists the first six non-GET routes of the same controller with the gate on the route. Do not edit by hand: regenerate in Phase 17 (and after every phase that adds a screen).


#### Module 1: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Dashboard` | `dashboard` | view executive dashboard | none (read-only) | `period` | - |

#### Module 3: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Calendar/Index` | `calendar` | create, manage-attendance, view-attendance | none (read-only) | `view`, `date` | - |
| `Crm/Dashboard` | `crm` | crm.dashboard.view, crm.dashboard.view, crm.overview.team | none (read-only) | `period` | CrmScope |
| `Crm/Settings/Index` | `crm/settings` | crm.dashboard.view, company.settings.manage | `PUT crm/settings -> company.settings.manage` | - | - |
| `Crm/MyWorkspace` | `crm/my-workspace` | viewAny,App\Models\Lead, viewAny, create | `POST crm/leads/batch-reassign -> create,App\Models\Lead`<br>`POST crm/leads/batch-stage -> create,App\Models\Lead`<br>`POST crm/leads/batch-task -> create,App\Models\Lead`<br>`POST crm/leads/{lead}/assign`<br>`POST crm/leads/{lead}/convert`<br>`POST crm/leads/{lead}/transition` | - | - |
| `Crm/Leads/Profile` | `crm/leads/{lead}/profile` | view | `POST crm/leads/batch-reassign -> create,App\Models\Lead`<br>`POST crm/leads/batch-stage -> create,App\Models\Lead`<br>`POST crm/leads/batch-task -> create,App\Models\Lead`<br>`POST crm/leads/{lead}/assign`<br>`POST crm/leads/{lead}/convert`<br>`POST crm/leads/{lead}/transition` | - | DealPageService |
| `Crm/Leads/Create` | `crm/leads/create` | create | `POST crm/leads/batch-reassign -> create,App\Models\Lead`<br>`POST crm/leads/batch-stage -> create,App\Models\Lead`<br>`POST crm/leads/batch-task -> create,App\Models\Lead`<br>`POST crm/leads/{lead}/assign`<br>`POST crm/leads/{lead}/convert`<br>`POST crm/leads/{lead}/transition` | - | - |
| `Crm/Leads/Show` | `crm/leads/{lead}` | view | `POST crm/leads/batch-reassign -> create,App\Models\Lead`<br>`POST crm/leads/batch-stage -> create,App\Models\Lead`<br>`POST crm/leads/batch-task -> create,App\Models\Lead`<br>`POST crm/leads/{lead}/assign`<br>`POST crm/leads/{lead}/convert`<br>`POST crm/leads/{lead}/transition` | `history_page` | DealPageService, DealJourneyService |
| `Crm/Targets/Index` | `crm/targets` | crm.targets.view, crm.targets.manage | `POST crm/targets`<br>`POST crm/targets/copy`<br>`POST crm/targets/{userId}/paid` | `month` | CrmScope |
| `Crm/Teams/Index` | `crm/teams` | crm.teams.view, crm.teams.view, crm.teams.manage, crm.overview.team | `POST crm/teams -> crm.teams.manage`<br>`PUT crm/teams/{team} -> crm.teams.manage`<br>`POST crm/teams/{team}/members -> crm.teams.manage`<br>`DELETE crm/teams/{team}/members/{user} -> crm.teams.manage`<br>`POST crm/teams/{team}/toggle-active -> crm.teams.manage`<br>`DELETE crm/teams/{team} -> crm.teams.manage` | - | - |
| `Crm/Teams/Show` | `crm/teams/{team}` | crm.teams.view, crm.teams.view, crm.overview.team, crm.teams.manage | `POST crm/teams -> crm.teams.manage`<br>`PUT crm/teams/{team} -> crm.teams.manage`<br>`POST crm/teams/{team}/members -> crm.teams.manage`<br>`DELETE crm/teams/{team}/members/{user} -> crm.teams.manage`<br>`POST crm/teams/{team}/toggle-active -> crm.teams.manage`<br>`DELETE crm/teams/{team} -> crm.teams.manage` | - | - |
| `Crm/Deals/Index` | `crm/deals` | viewAny,App\Models\Lead, viewAny, create | `POST crm/deals/views`<br>`DELETE crm/deals/views/{savedView}` | `view`, `queue` | DealsQueryService, CrmScope |
| `Crm/Demos/Show` | `crm/demos/{demo}` | view | `POST crm/demos/{demo}/confirm`<br>`POST crm/demos/{demo}/reschedule`<br>`POST crm/demos/{demo}/complete`<br>`POST crm/demos/{demo}/no-show`<br>`POST crm/demos/{demo}/cancel`<br>`POST crm/leads/{lead}/schedule-demo` | - | - |
| `Crm/Commercial/Index` | `crm/quotations` | viewAny | `POST crm/quotations/{quotation}/revise`<br>`POST crm/quotations/{quotation}/send`<br>`PUT crm/quotations/{quotation}/discount`<br>`POST crm/quotations/{quotation}/payments`<br>`POST crm/quotations/{quotation}/resend`<br>`POST crm/quotations/{quotation}/payment-link` | - | - |
| `Crm/Commercial/Show` | `crm/quotations/{quotation}` | view | `POST crm/quotations/{quotation}/revise`<br>`POST crm/quotations/{quotation}/send`<br>`PUT crm/quotations/{quotation}/discount`<br>`POST crm/quotations/{quotation}/payments`<br>`POST crm/quotations/{quotation}/resend`<br>`POST crm/quotations/{quotation}/payment-link` | - | - |
| `Crm/TrialsWorkspace` | `crm/trials` | viewAny | `POST crm/trials/{trial}/retry`<br>`POST crm/trials/{trial}/resend-handover`<br>`POST crm/trials/{trial}/setup-link`<br>`POST crm/trials/{trial}/cancel`<br>`POST crm/trials/{trial}/checklist`<br>`POST crm/trials/{trial}/extend` | - | - |
| `Crm/Trials/Show` | `crm/trials/{trial}` | view | `POST crm/trials/{trial}/retry`<br>`POST crm/trials/{trial}/resend-handover`<br>`POST crm/trials/{trial}/setup-link`<br>`POST crm/trials/{trial}/cancel`<br>`POST crm/trials/{trial}/checklist`<br>`POST crm/trials/{trial}/extend` | - | - |

#### Module 4: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `CustomerSuccess/Accounts/Index` | `customer-success/customers` | viewAny,App\Models\Organization, viewAny, cs.accounts.manage, manage-organizations | `PUT crm/organizations/{organization} -> update,organization`<br>`POST customer-success/accounts/bulk -> cs.accounts.manage`<br>`PUT customer-success/accounts/{organization} -> update,organization`<br>`POST customer-success/accounts/{organization}/onboarding/complete-step -> update,organization`<br>`POST customer-success/accounts/{organization}/onboarding/resend-invite -> update,organization`<br>`POST customer-success/accounts/{organization}/onboarding/mark-go-live -> update,organization` | `per_page`, `search`, `stage`, `owner_id` | CrmScope, CustomerStateService, ContractValueAccess |
| `CustomerSuccess/Accounts/Show` | `customer-success/accounts/{organization}` | view,organization, view, cs.accounts.manage, update | `PUT crm/organizations/{organization} -> update,organization`<br>`POST customer-success/accounts/bulk -> cs.accounts.manage`<br>`PUT customer-success/accounts/{organization} -> update,organization`<br>`POST customer-success/accounts/{organization}/onboarding/complete-step -> update,organization`<br>`POST customer-success/accounts/{organization}/onboarding/resend-invite -> update,organization`<br>`POST customer-success/accounts/{organization}/onboarding/mark-go-live -> update,organization` | `tab` | CrmScope, AccountLifecycleService, ContractValueAccess, CustomerStateService |
| `CustomerSuccess/Overview/Index` | `customer-success` | viewAny,App\Models\Organization, viewAny, cs.accounts.manage | none (read-only) | - | CrmScope |

#### Module 5: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Admin/Packages/Index` | `admin/packages` | crm.packages.view, crm.packages.view | `POST admin/packages -> crm.packages.manage`<br>`PUT admin/packages/{package} -> crm.packages.manage`<br>`DELETE admin/packages/{package} -> crm.packages.manage` | - | - |

#### Module 6: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `CustomerSuccess/Renewals/Index` | `customer-success/renewals` | cs.renewals.view, cs.renewals.view, cs.accounts.manage, view-organizations | none (read-only) | - | CrmScope, SubscriptionOrderService, MrrService, GstCalculationService |
| `Lifecycle/SubscriptionsWorkspace` | `customer-success/subscriptions` | view-subscriptions, view-subscriptions, view-renewals, view-organizations | none (read-only) | `per_page` | CrmScope |
| `Lifecycle/SubscriptionDetail` | `customer-success/subscriptions/{subscription}` | view-subscriptions, view-subscriptions, view-renewals, view-organizations | none (read-only) | - | CrmScope |
| `Lifecycle/UsageWorkspace` | `customer-success/usage` | view-usage, view-usage | none (read-only) | `per_page`, `search`, `type`, `flag`, `threshold`, `expansion`, `churn_risk`, `stage`, `subscription_status`, `owner_id`, `sort_by`, `direction` | CrmScope |

#### Module 7: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Finance/InvoicesWorkspace` | `finance/invoices` | view-invoices, manage-refunds | `POST finance/invoices/{invoice}/refunds -> manage-refunds`<br>`POST finance/invoices/{invoice}/credit-notes -> manage-refunds`<br>`POST finance/payments/{payment}/void -> manage-refunds`<br>`POST finance/payments/{quotation} -> view-payments`<br>`POST finance/expenses -> manage-expenses`<br>`POST finance/expenses/{expense}/transition -> view-expenses` | - | CommercialReversalService |
| `Finance/PaymentsWorkspace` | `finance/payments` | view-payments, manage-refunds | `POST finance/invoices/{invoice}/refunds -> manage-refunds`<br>`POST finance/invoices/{invoice}/credit-notes -> manage-refunds`<br>`POST finance/payments/{payment}/void -> manage-refunds`<br>`POST finance/payments/{quotation} -> view-payments`<br>`POST finance/expenses -> manage-expenses`<br>`POST finance/expenses/{expense}/transition -> view-expenses` | `view` | - |

#### Module 8: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Finance/FinanceOverview` | `finance` | view-finance, view-expenses, view-payroll, view-invoices | `POST finance/invoices/{invoice}/refunds -> manage-refunds`<br>`POST finance/invoices/{invoice}/credit-notes -> manage-refunds`<br>`POST finance/payments/{payment}/void -> manage-refunds`<br>`POST finance/payments/{quotation} -> view-payments`<br>`POST finance/expenses -> manage-expenses`<br>`POST finance/expenses/{expense}/transition -> view-expenses` | - | - |
| `Finance/RevenueWorkspace` | `finance/revenue` | view-revenue | `POST finance/invoices/{invoice}/refunds -> manage-refunds`<br>`POST finance/invoices/{invoice}/credit-notes -> manage-refunds`<br>`POST finance/payments/{payment}/void -> manage-refunds`<br>`POST finance/payments/{quotation} -> view-payments`<br>`POST finance/expenses -> manage-expenses`<br>`POST finance/expenses/{expense}/transition -> view-expenses` | - | - |
| `Finance/ExpensesWorkspace` | `finance/expenses` | view-expenses, manage-expenses, approve-expenses | `POST finance/invoices/{invoice}/refunds -> manage-refunds`<br>`POST finance/invoices/{invoice}/credit-notes -> manage-refunds`<br>`POST finance/payments/{payment}/void -> manage-refunds`<br>`POST finance/payments/{quotation} -> view-payments`<br>`POST finance/expenses -> manage-expenses`<br>`POST finance/expenses/{expense}/transition -> view-expenses` | - | - |
| `Finance/Vendors` | `finance/vendors` | view-expenses, manage-expenses | `POST finance/vendors -> manage-expenses`<br>`PUT finance/vendors/{vendor} -> manage-expenses`<br>`POST finance/recurring -> manage-expenses`<br>`PUT finance/recurring/{recurring} -> manage-expenses`<br>`POST finance/recurring/{recurring}/toggle -> manage-expenses` | - | - |
| `Finance/GstReport` | `finance/gst` | view-invoices | none (read-only) | - | - |

#### Module 9: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `People/MySpace` | `me` | (role-scoped in controller, or open to any signed-in staff) | `POST me/claims`<br>`POST me/leave`<br>`POST me/documents` | - | PeopleScope, EmployeeDocumentService |
| `People/Payslip` | `me/payslips/{entry}` | (role-scoped in controller, or open to any signed-in staff) | `POST me/claims`<br>`POST me/leave`<br>`POST me/documents` | - | - |
| `People/Tasks` | `work` | manage-employees | `POST work`<br>`PUT work/{item}`<br>`POST work/{item}/toggle`<br>`DELETE work/{item}` | - | PeopleScope |
| `People/Performance` | `performance` | manage-employees | `POST performance/goals`<br>`PUT performance/goals/{goal}`<br>`POST performance/goals/{goal}/progress`<br>`DELETE performance/goals/{goal}`<br>`POST performance/reviews`<br>`POST performance/reviews/{review}/share` | - | PeopleScope, GoalProgressService |
| `People/Announcements` | `people/announcements` | manage-employees | `POST people/announcements`<br>`PUT people/announcements/{announcement}`<br>`DELETE people/announcements/{announcement}` | - | - |
| `People/Assets` | `people/assets` | view-employees, manage-employees | `POST people/assets`<br>`PUT people/assets/{asset}`<br>`POST people/assets/{asset}/assign`<br>`POST people/assets/{asset}/status` | - | - |
| `People/Hiring` | `people/hiring` | manage-employees | `POST people/hiring`<br>`POST people/hiring/{opening}/status`<br>`POST people/hiring/{opening}/candidates`<br>`PUT people/candidates/{candidate}` | - | - |
| `People/EmployeesWorkspace` | `people/employees` | view-employees, manage-employees | `POST people/employees/{employee}/invite -> manage-employees`<br>`POST people/employees -> manage-employees`<br>`PUT people/employees/{employee} -> manage-employees`<br>`POST people/employees/{employee}/transition -> manage-employees` | `create` | - |
| `People/EmployeeForm` | `people/employees/create` | manage-employees | `POST people/employees/{employee}/invite -> manage-employees`<br>`POST people/employees -> manage-employees`<br>`PUT people/employees/{employee} -> manage-employees`<br>`POST people/employees/{employee}/transition -> manage-employees` | `candidate` | - |
| `People/EmployeeDetail` | `people/employees/{employee}` | view-employees, roles.manage, manage-employees | `POST people/employees/{employee}/invite -> manage-employees`<br>`POST people/employees -> manage-employees`<br>`PUT people/employees/{employee} -> manage-employees`<br>`POST people/employees/{employee}/transition -> manage-employees` | - | EmployeeDocumentService |
| `People/PayrollWorkspace` | `people/payroll` | view-payroll, manage-payroll, approve-payroll | `POST people/payroll`<br>`POST people/payroll/{period}/calculate`<br>`POST people/payroll/{period}/transition` | - | - |
| `People/PayrollPeriodDetail` | `people/payroll/{period}` | view-payroll, manage-payroll, approve-payroll | `POST people/payroll`<br>`POST people/payroll/{period}/calculate`<br>`POST people/payroll/{period}/transition` | - | PayrollService |
| `People/CompensationHistory` | `people/employees/{employee}/compensation` | view-payroll, manage-payroll | `POST people/employees/{employee}/compensation` | - | - |
| `People/IncentivesWorkspace` | `people/incentives` | view-incentives, manage-incentives | `POST people/incentives` | - | CrmScope |
| `People/AttendanceOverview` | `people/attendance` | view-attendance, manage-attendance | `POST people/attendance/clock`<br>`POST people/attendance -> manage-attendance`<br>`POST people/attendance/{record}/correct -> manage-attendance` | `date` | PeopleScope |
| `People/AttendanceDetail` | `people/attendance/employees/{employee}` | manage-attendance | `POST people/attendance/clock`<br>`POST people/attendance -> manage-attendance`<br>`POST people/attendance/{record}/correct -> manage-attendance` | `month` | PeopleScope |
| `People/LeaveOverview` | `people/leave` | view-leave, manage-leave, approve-leave | `POST people/leave -> manage-leave`<br>`POST people/leave/{leave}/decide`<br>`POST people/leave/{leave}/cancel` | `year`, `status`, `employee_id` | PeopleScope |
| `People/LeaveBalances` | `people/leave/balances` | manage-leave | `POST people/leave -> manage-leave`<br>`POST people/leave/{leave}/decide`<br>`POST people/leave/{leave}/cancel` | `year` | PeopleScope |
| `People/LeaveTypes` | `people/leave-types` | view-leave, view-leave, manage-leave | `POST people/leave-types -> manage-leave`<br>`POST people/leave-types/usual`<br>`PUT people/leave-types/{leaveType} -> manage-leave`<br>`POST people/leave-balances/entries -> manage-leave` | - | - |
| `People/WorkingCalendar` | `people/working-calendar` | view-attendance, view-attendance, manage-attendance | `PUT people/working-calendar/pattern -> manage-attendance`<br>`PUT people/working-calendar/office-hours -> manage-attendance`<br>`POST people/working-calendar/holidays -> manage-attendance`<br>`DELETE people/working-calendar/holidays/{holiday} -> manage-attendance` | `year` | - |
| `People/StructureWorkspace` | `people/structure` | viewAny, create | `POST people/structure/departments`<br>`PUT people/structure/departments/{department}`<br>`POST people/structure/departments/{department}/teams`<br>`PUT people/structure/departments/{department}/teams/{team}` | - | - |

#### Module 10: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Operations/SupportWorkspace` | `support` | view-support, view-support, manage-support, manage-support-targets | `POST support -> manage-support`<br>`POST support/sla -> manage-support`<br>`POST support/{ticket}/comment -> manage-support`<br>`POST support/{ticket}/update -> manage-support` | - | - |
| `Operations/SupportTicketDetail` | `support/{ticket}` | view-support, view-support, manage-support | `POST support -> manage-support`<br>`POST support/sla -> manage-support`<br>`POST support/{ticket}/comment -> manage-support`<br>`POST support/{ticket}/update -> manage-support` | - | - |
| `Operations/SupportLibrary` | `support/library` | view-support, manage-support | `POST support/library -> manage-support`<br>`PUT support/library/{reply} -> manage-support`<br>`DELETE support/library/{reply} -> manage-support` | - | - |

#### Module 11: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `CustomerSuccess/Setup/Index` | `customer-success/setup` | viewAny,App\Models\Organization, viewAny | none (read-only) | `view` | CrmScope |
| `Lifecycle/ProvisioningWorkspace` | `customer-success/lifecycle` | view-provisioning, view-provisioning | none (read-only) | - | CrmScope |

#### Module 12: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Integrations/IntegrationsWorkspace` | `integrations` | view-integrations, view-integrations, manage-marketing-settings | none (read-only) | `days` | - |
| `Integrations/ClinicWhatsApp` | `clinic-whatsapp` | clinic-whatsapp.view, clinic-whatsapp.manage | `POST clinic-whatsapp/connections`<br>`PUT clinic-whatsapp/connections/{connection}`<br>`POST clinic-whatsapp/connections/{connection}/activate`<br>`POST clinic-whatsapp/connections/{connection}/disable`<br>`POST clinic-whatsapp/connections/{connection}/check`<br>`POST clinic-whatsapp/connections/{connection}/templates` | - | - |
| `Operations/NotificationsWorkspace` | `notifications-ops` | view-notifications, view-notifications | none (read-only) | - | - |
| `Marketing/Contacts/ImportBatches/Index` | `marketing/contacts/import` | view-marketing | `POST marketing/contacts/import/preview -> view-marketing/manage-marketing-contacts`<br>`POST marketing/contacts/import/process -> view-marketing/manage-marketing-contacts` | - | - |
| `Marketing/Contacts/ImportBatches/Show` | `marketing/contacts/import/{import}` | view-marketing | `POST marketing/contacts/import/preview -> view-marketing/manage-marketing-contacts`<br>`POST marketing/contacts/import/process -> view-marketing/manage-marketing-contacts` | - | - |
| `Marketing/Contacts/Index` | `marketing/contacts` | view-marketing | `POST marketing/contacts/{id}/merge -> view-marketing/manage-marketing-contacts`<br>`POST marketing/contacts/bulk-tag -> view-marketing/manage-marketing-contacts`<br>`POST marketing/contacts -> view-marketing/manage-marketing-contacts`<br>`PUT|PATCH marketing/contacts/{contact} -> view-marketing/manage-marketing-contacts`<br>`DELETE marketing/contacts/{contact} -> view-marketing/manage-marketing-contacts` | `search`, `tags`, `city`, `state`, `area`, `status`, `interest`, `import_batch`, `organization`, `imported_from`, `imported_to`, `sort_by`, `sort_dir` | - |
| `Marketing/Contacts/Show` | `marketing/contacts/{contact}` | view-marketing | `POST marketing/contacts/{id}/merge -> view-marketing/manage-marketing-contacts`<br>`POST marketing/contacts/bulk-tag -> view-marketing/manage-marketing-contacts`<br>`POST marketing/contacts -> view-marketing/manage-marketing-contacts`<br>`PUT|PATCH marketing/contacts/{contact} -> view-marketing/manage-marketing-contacts`<br>`DELETE marketing/contacts/{contact} -> view-marketing/manage-marketing-contacts` | - | - |
| `Marketing/Audiences/Index` | `marketing/audiences` | view-marketing | `POST marketing/audiences/preview-count -> view-marketing`<br>`POST marketing/audiences/{audience}/duplicate -> view-marketing/manage-marketing-contacts`<br>`POST marketing/audiences -> view-marketing/manage-marketing-contacts`<br>`PUT|PATCH marketing/audiences/{audience} -> view-marketing/manage-marketing-contacts`<br>`DELETE marketing/audiences/{audience} -> view-marketing/manage-marketing-contacts` | `search`, `status` | - |
| `Marketing/Audiences/Builder` | `marketing/audiences/create` | view-marketing, manage-marketing-contacts | `POST marketing/audiences/preview-count -> view-marketing`<br>`POST marketing/audiences/{audience}/duplicate -> view-marketing/manage-marketing-contacts`<br>`POST marketing/audiences -> view-marketing/manage-marketing-contacts`<br>`PUT|PATCH marketing/audiences/{audience} -> view-marketing/manage-marketing-contacts`<br>`DELETE marketing/audiences/{audience} -> view-marketing/manage-marketing-contacts` | - | - |
| `Marketing/Audiences/Show` | `marketing/audiences/{audience}` | view-marketing | `POST marketing/audiences/preview-count -> view-marketing`<br>`POST marketing/audiences/{audience}/duplicate -> view-marketing/manage-marketing-contacts`<br>`POST marketing/audiences -> view-marketing/manage-marketing-contacts`<br>`PUT|PATCH marketing/audiences/{audience} -> view-marketing/manage-marketing-contacts`<br>`DELETE marketing/audiences/{audience} -> view-marketing/manage-marketing-contacts` | - | - |
| `Marketing/WhatsApp/Index` | `marketing/whatsapp` | view-marketing | `POST marketing/whatsapp -> view-marketing/manage-marketing-settings`<br>`DELETE marketing/whatsapp/{id} -> view-marketing/manage-marketing-settings`<br>`POST marketing/whatsapp/{id}/test -> view-marketing/manage-marketing-settings` | - | - |
| `Marketing/Conversations/Index` | `marketing/conversations` | view-marketing, manage-marketing-settings | `POST marketing/conversations/{id}/reply -> view-marketing`<br>`POST marketing/conversations/{id}/read -> view-marketing`<br>`POST marketing/conversations/{id}/create-lead -> view-marketing`<br>`POST marketing/conversations/{id}/link-lead -> view-marketing`<br>`POST marketing/conversations/{id}/status/{status} -> view-marketing`<br>`POST marketing/conversations/{id}/notes -> view-marketing` | `search`, `conversation_id`, `filter`, `purpose`, `account` | - |
| `Marketing/Messages/Index` | `marketing/messages` | view-marketing | none (read-only) | `direction`, `status`, `origin`, `search`, `from`, `to` | - |
| `Marketing/LeadSources/Index` | `marketing/lead-sources` | view-marketing | `POST marketing/lead-sources -> view-marketing/manage-marketing-settings`<br>`PUT marketing/lead-sources/{id} -> view-marketing/manage-marketing-settings`<br>`DELETE marketing/lead-sources/{id} -> view-marketing/manage-marketing-settings`<br>`POST marketing/lead-sources/capture-token -> view-marketing/manage-marketing-settings` | - | - |
| `Marketing/Templates/Index` | `marketing/templates` | view-marketing, manage-marketing-templates | `POST marketing/templates -> view-marketing/manage-marketing-templates`<br>`POST marketing/templates/requirements/{key} -> view-marketing/manage-marketing-templates`<br>`DELETE marketing/templates/{template} -> view-marketing/manage-marketing-templates`<br>`POST marketing/templates/sync -> view-marketing/manage-marketing-templates` | `account_id`, `status`, `q` | - |
| `Marketing/Instagram/Settings` | `marketing/instagram/settings` | view-marketing | `POST marketing/instagram/settings -> view-marketing/manage-marketing-settings`<br>`DELETE marketing/instagram/settings/{id} -> view-marketing/manage-marketing-settings`<br>`POST marketing/instagram/settings/{id}/test -> view-marketing/manage-marketing-settings`<br>`POST marketing/instagram/settings/ai -> view-marketing/manage-marketing-settings`<br>`POST marketing/instagram/settings/automation -> view-marketing/manage-marketing-settings`<br>`POST marketing/instagram/settings/logo -> view-marketing/manage-marketing-settings` | - | - |
| `Marketing/Instagram/Index` | `marketing/instagram` | view-marketing | `POST marketing/instagram/generate -> view-marketing/send-marketing-campaigns`<br>`PUT marketing/instagram/{id} -> view-marketing/send-marketing-campaigns`<br>`POST marketing/instagram/{id}/approve -> view-marketing/send-marketing-campaigns`<br>`POST marketing/instagram/{id}/retry -> view-marketing/send-marketing-campaigns`<br>`POST marketing/instagram/{id}/reject -> view-marketing/send-marketing-campaigns`<br>`DELETE marketing/instagram/{id} -> view-marketing/send-marketing-campaigns` | `tab` | - |
| `Marketing/Campaigns/Index` | `marketing/campaigns` | view-marketing | `POST marketing/campaigns -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/launch -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/pause -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/cancel -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/retry-failed -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/duplicate -> view-marketing/send-marketing-campaigns` | `search`, `status` | CampaignAnalyticsService |
| `Marketing/Campaigns/Builder` | `marketing/campaigns/create` | view-marketing | `POST marketing/campaigns -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/launch -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/pause -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/cancel -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/retry-failed -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/duplicate -> view-marketing/send-marketing-campaigns` | - | MarketingSettingsService |
| `Marketing/Campaigns/Show` | `marketing/campaigns/{campaign}` | view-marketing | `POST marketing/campaigns -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/launch -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/pause -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/cancel -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/retry-failed -> view-marketing/send-marketing-campaigns`<br>`POST marketing/campaigns/{campaign}/duplicate -> view-marketing/send-marketing-campaigns` | `search`, `status`, `reason` | - |
| `Marketing/Automations/Index` | `marketing/automations` | view-marketing | `POST marketing/automations -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/recipes/{key} -> view-marketing/send-marketing-campaigns`<br>`PUT marketing/automations/{id} -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/activate -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/pause -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/resume -> view-marketing/send-marketing-campaigns` | `search`, `status` | - |
| `Marketing/Automations/Builder` | `marketing/automations/create` | view-marketing | `POST marketing/automations -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/recipes/{key} -> view-marketing/send-marketing-campaigns`<br>`PUT marketing/automations/{id} -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/activate -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/pause -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/resume -> view-marketing/send-marketing-campaigns` | - | - |
| `Marketing/Automations/Show` | `marketing/automations/{id}` | view-marketing | `POST marketing/automations -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/recipes/{key} -> view-marketing/send-marketing-campaigns`<br>`PUT marketing/automations/{id} -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/activate -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/pause -> view-marketing/send-marketing-campaigns`<br>`POST marketing/automations/{id}/resume -> view-marketing/send-marketing-campaigns` | - | - |
| `Marketing/Automations/Executions/Index` | `marketing/executions` | view-marketing | none (read-only) | `status` | - |
| `Marketing/Automations/Executions/Show` | `marketing/automations/executions/{executionId}` | view-marketing | none (read-only) | - | - |
| `Marketing/Suppression/Index` | `marketing/suppression` | view-marketing | `POST marketing/suppression/{contact}/suppress -> view-marketing/manage-marketing-compliance`<br>`POST marketing/suppression/{contact}/unsuppress -> view-marketing/manage-marketing-compliance`<br>`POST marketing/suppression/{contact}/opt-out -> view-marketing/manage-marketing-compliance` | `reason`, `source`, `search`, `status` | - |
| `Marketing/Suppression/Show` | `marketing/suppression/{contact}` | view-marketing | `POST marketing/suppression/{contact}/suppress -> view-marketing/manage-marketing-compliance`<br>`POST marketing/suppression/{contact}/unsuppress -> view-marketing/manage-marketing-compliance`<br>`POST marketing/suppression/{contact}/opt-out -> view-marketing/manage-marketing-compliance` | - | - |
| `Marketing/Settings/Index` | `marketing/settings` | view-marketing | `PUT marketing/settings -> view-marketing/manage-marketing-settings`<br>`POST marketing/settings/emergency-freeze -> view-marketing/emergency-marketing-killswitch` | `tab` | - |
| `Marketing/Overview/Index` | `marketing/overview` | view-marketing | none (read-only) | - | CampaignAnalyticsService |

#### Module 13: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Marketing/Analytics/Index` | `marketing/analytics` | view-marketing | none (read-only) | - | - |
| `Marketing/Analytics/Audience` | `marketing/analytics/audiences/{id}` | view-marketing | none (read-only) | - | - |
| `Marketing/Analytics/Journey` | `marketing/analytics/journey/{contact}` | view-marketing | none (read-only) | - | - |
| `Operations/ReportsWorkspace` | `reports` | view-reports, view-reports | none (read-only) | - | - |

#### Module 14: screen table

| Screen (page) | Address | Read gate | Writes on this screen (verb address -> gate) | Filters read | Services used |
|---|---|---|---|---|---|
| `Auth/AcceptInvitation` | `employee/accept-invitation/{token}` | (role-scoped in controller, or open to any signed-in staff) | `POST employee/accept-invitation/{token}` | - | - |
| `Auth/CompanyLogin` | `login` | (role-scoped in controller, or open to any signed-in staff) | `POST login`<br>`POST logout` | - | - |
| `Auth/TwoFactorChallenge` | `two-factor-challenge` | (role-scoped in controller, or open to any signed-in staff) | `POST two-factor-challenge` | - | - |
| `People/RolesWorkspace` | `people/roles` | roles.manage | `POST people/roles/{role}/assign`<br>`POST people/roles/{role}/revoke` | - | - |
| `People/RoleDetail` | `people/roles/{role}` | roles.manage | `POST people/roles/{role}/assign`<br>`POST people/roles/{role}/revoke` | - | - |
| `Security/SecurityWorkspace` | `security` | view-audit-logs, view-audit-logs, roles.manage | `POST security/sessions/{session}/revoke -> roles.manage` | `search` | - |
| `Security/TwoFactor` | `account/two-factor` | manage-own-two-factor | `POST account/two-factor/start`<br>`POST account/two-factor/confirm`<br>`POST account/two-factor/recovery-codes`<br>`POST account/two-factor/disable` | - | - |
| `Workflow/WorkflowWorkspace` | `workflows` | view-platform, view-platform | none (read-only) | `search` | - |
| `Administration/Settings/Index` | `administration/settings` | company.settings.manage | `PUT administration/settings/company -> company.settings.manage` | `tab` | - |
| `Operations/AuditWorkspace` | `audit` | view-audit-logs, view-audit-logs | none (read-only) | - | - |
| `Account/Notifications` | `(shared) /notifications` | (role-scoped in controller, or open to any signed-in staff) | none (read-only) | - | - |
| `Account/Profile` | `(shared) /profile` | (role-scoped in controller, or open to any signed-in staff) | none (read-only) | - | - |
