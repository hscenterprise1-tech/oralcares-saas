# Phase 3 — Super Admin Command Center: implementation report

Date: 2026-12-23 · Branch `wip/m0-snapshot-2026-10-22` · HEAD `c329b7c` · **Nothing committed, nothing staged, nothing stashed.**

**Verdict: PHASE 3 IS CLOSED**, on the condition the owner set in the final consolidated package — *if all acceptance requirements pass, mark Phase 3 CLOSED*. Every requirement A–G is met and evidenced (section 15); the final regression is green (**3,635 passed, 18,292 assertions, 0 failed**). What remains is for a person and does not block closing (section 14): running the prepared alerts migration, declaring the audit boundary, the D2 time cut-over, deployment of a queue worker, and a capacity test on the real stack before any capacity claim. Phase 4 has not been started; its readiness handover is `PHASE-4-READINESS-HANDOVER-COMPANY-PORTAL.md`. No migration or seeder was run on any database that matters; the development database was only read (counts and head hash identical at every check). The report below is the final one: it covers the owner's final consolidated package (A–G) on top of the earlier review (decisions 1–4, navigation placement). Section 15 is the acceptance checklist; section 14 lists what remains for a person.

## 0A. Decisions and where each stands

| # | Decision / item | What was done | State |
|---|---|---|---|
| 1 | **Scale target 100,000 clinics; no capacity claim without a load test; dashboard p95 under 2 s on a documented profile** | Loaded **100,000 customers, 100,000 clinics, 200,000 branches, 20,000 open bills** into a throwaway copy. A page read takes the whole-book figures from the cache; a queued job counts them; **a person opening the page never counts the book**. Measured on a documented profile (section 10): warm reads p95 **386 ms** (one reader) and **640 ms / 1.47 s** (4 / 8 concurrent readers, 4 PHP processes); first read with an empty cache **1.0 s** and says "Figures are being prepared". The count itself is **33–38 s per set in a background worker** and is not a request. Memory of a whole count **222 MB → 60 MB**. **No production-capacity claim is made** (10.6) | Done and measured |
| 2 | **Alerts: two-table lifecycle** | Design approved by the owner. **Exact migration file prepared** (held outside `database/migrations/`), rehearsed on MySQL 8.0.46 (constraints, rollback to identical schema and counts), 7 schema tests; impact and rollback report written. **Not executed** | `PHASE-3-ALERTS-MIGRATION-IMPACT-AND-ROLLBACK-REPORT.md`; execution needs a separate approval |
| 3 | **Audit chain: preserve all 25 records, correct the verifier, never rewrite a hash, verify every backup, report and procedure** | `AuditChainVerifier` separates link from content, reports every failure instead of the first, classifies a clock-zone failure and takes a declared UTC boundary. **Dev chain: 3 `timezone` failures as stored, intact 25/25 with boundary 3; every one of the 9 backups from 6 Dec on is intact with the same boundary; the pre-wipe history (4,634 entries) is intact read as UTC.** Nothing on any database was written | `PHASE-3-AUDIT-CHAIN-INTEGRITY-REPORT-AND-CONTINUITY-PROCEDURE.md` |
| 4 | **Command Center cache UX (A)** | "Figures are being prepared"; Refresh and Retry queue a job and return at once; old figures stay with their time while a count runs; success / failure / waiting-for-worker states; one request per set; keys cannot cross scopes; all three periods kept warm | Done; 34 tests in the rewritten performance file, seen in the browser (section 9A) |
| 5 | **Navigation placement** | Admin menu, Dashboard shortcut, palette; floating rail not added (decided) | Closed earlier |

## 0. What the owner corrected during this phase

The first version of the page was drawn in the plain white Phase 2 component kit because the brief said "white/neutral". The owner rejected that twice: *"mera UI mujhe change nahi karna, wo sahi tha, colourful premium"*. The page was rebuilt in the Dashboard's own look — the `crm-hero` header, `CrmStatCard` / `CrmTitledCard` / `CrmCard`, washed tiles, `CrmButton`, `CrmModal` — with the Dashboard's hues (green `#2FA96B`, amber `#E8912D`, coral `#E8593C`) plus navy `#235496` and teal `#0E8793`. The header, menu, floating rail and mobile menu are untouched apart from the one approved navigation entry described in section 3A. Everything below describes the colourful version, and every browser measurement was taken on it. The new states of this final package (preparing, refreshing, waiting, failed, updated) use the same kit's notice and card components and add no colour.

**Later in the phase the owner approved three entry points** (Admin menu, Dashboard hero shortcut, command palette). They are built and verified; section 3A describes them.

## 1. Gate result (before any Phase 3 work)

Phase 2 closure evidence re-verified: `CrmManagerAccessTest`, `ModuleAccessTest`, the Foundation tests and `MarketingIntegrityTest` — **84 passed (638 assertions)**. CRM Manager holds `view-organizations` and `manage-organizations`, and not `view-renewals`; the renewals queue, the CRM renewals address and the 12 contract routes return 403 for it. The closure, implementation and handover reports exist. **Gate passed.**

## 2. Existing functionality inventory (what was reused, what was not rebuilt)

| Area | Existing, reused as the source |
|---|---|
| Company Dashboard (`/company/dashboard`, component `Company/Dashboard`) | Kept exactly. Six of its builder methods were made `public` so the Command Center reads the same figures (see section 4). |
| Recurring revenue, ARR, ARPU | `Finance\MrrService::currentPosition()`, `CompanyDashboardService::growth()` |
| Money in, refunds, owed | `Finance\RevenueMetrics`, `CompanyDashboardService::finance()`, `Finance\CollectionsService` |
| Customer ladder, renewals, risk | `CustomerSuccess\CustomerStateService` constants, `CompanyDashboardService::customers()`, `customer_success_snapshots` |
| Sales window | `CompanyDashboardService::sales()`, `Lead::stageEnteredBetween()` |
| Approvals | `CompanyExpense::awaitingApproval()`, `PayrollPeriod` (`pending_approval`), `CompanyLeaveRequest::pending()` + `PeopleScope::approvalRouteFor()`, `QuotationApprovalService::pendingForUser()`, `TrialExtensionApprovalService::pendingForUser()`, support tickets (`CompanySupportTicket::open()`); each decision posts to that module's own route |
| Audit | `SecurityAudit::record()` (append-only, hash-chained `security_audit_logs`), `activities` (company subjects only, via `AuditController::COMPANY_SUBJECTS`) |
| Health | `BackupRun`, `IntegrationsService::connections()`, `failed_jobs`, `jobs`, `ent_notification_logs`, `ClinicProvisioningRun` |
| Notifications | `WorkplaceNotifier::send()` (alert assignment) |

**Does not exist in this application, and is therefore shown as "not available", never as zero:** approval workflows for organizations, subscription/plan changes and refunds; failed-payment records (the company ledger writes only payments that succeeded or were voided); churned-MRR amounts (contract-end events carry no value); an escalation level on support tickets; any scheduler heartbeat before this phase.

## 3. Final screen inventory

One new screen: **`/company/command-center`** (`company.command-center.index`), component `Company/CommandCenter/Index`, with seven sections reached from a jump bar:

1. **Executive overview** — customer organizations by contract state; clinics, branches, doctors, staff; clinics by specialty (Dental vs Physio); subscriptions and renewals at 30/60/90 days; MRR/ARR/ARPU and a trend; money in over six months; owed to the company and its ageing; sales (new leads, won, lost, win rate); revenue by plan; and notices for what cannot be shown.
2. **Approvals inbox** — filter by type; each request with requester, amount, impact, facts, required permission, history, and the approve/reject actions the viewer holds.
3. **Alerts** — severity, category, since, owner; acknowledge, assign owner (notifies them), resolve (note required), reopen, history; resolved-and-holding list; recent alert activity.
4. **SaaS operations** — customer health, contract health, entitlements, trials, provisioning, onboarding, suspended.
5. **System health** — nine checks with four honest states (healthy / needs a look / needs attention / **unavailable**), and failures in the last 24 hours.
6. **Quick actions** — links to existing pages, each shown only if the viewer passes the route's own check.
7. **Recent activity** — actor, time, entity, action; Company-side events only.

It is a sibling of the Dashboard, not a replacement: `Company/Dashboard` at `/company/dashboard` keeps every card, figure and link it had and its tests still pass. The only addition to it is the shortcut button in section 3A, drawn for authorised readers only.

## 3A. Navigation entry points (approved by the owner)

**How the navigation is built (inspected first).** Every Company destination is declared once in `COMPANY_MODULES` (`resources/js/ovs/layouts/sidebar-configs.ts`). The header pillar menu, the mobile sheet and the command palette are projections of that list; the floating rails list ids from it; every surface filters entries through one hook, `useNavAuthorization`, and the Dashboard's in-page links go through `useCanReach`, which reads the same registry and the same hook. So there is nothing to keep in step: one declaration, one guard.

**The one problem and how it was solved.** A navigation entry carries a single permission string, but the Command Center's gate needs four permissions at once. Rather than copy the four-permission rule into the front end (a second copy that would drift), the server adds the gate's own name, `company.command-center`, to the signed-in user's permission list **only when `CommandCenterAccess::allows()` says yes** (the same function the route's gate calls). This follows the existing precedent in `HandleInertiaRequests::resolvedPermissions`, which already adds derived names (the canonical CRM aliases) so the navigation and the gate cannot disagree. Nothing is granted by it: it is read by menus only, and the route keeps its own `can:company.command-center`.

| Entry point | Where | How it is gated |
|---|---|---|
| **Admin menu** — "Command Center", first item of the Admin pillar | Header Admin dropdown and the mobile sheet's Admin section (same list) | Registry item with `permission: 'company.command-center'`, filtered by `useNavAuthorization` |
| **Dashboard hero** — "Open Command Center" button | Right side of the welcome banner on desktop, full width under the greeting on a phone | `useCanReach(route('company.command-center.index'))`, i.e. the registry entry through the same hook. For anyone else the banner is exactly as it was (the row layout is applied only when the button is drawn) |
| **Command palette** — "Go to Command Center" | Appears under "Pages" and matches "command", "center", "approvals", "alerts", "system health"… | The palette's existing `mayOpen(item.permission)` filter; a new optional `paletteLabel` field on registry items supplies the action wording |

**Preserved:** the sidebar/header pill design, the floating rails (the entry is on no rail; every rail is unchanged), the mobile sheet's design, the bell, the messages popup and the shell components — none of those files was edited, and a test fails if any of them starts naming the page. The Dashboard was not redesigned and nothing was duplicated: the entry points go to the one page.

**Authorization is identical everywhere:** admitted = master admin, or all four of the executive dashboard, role management, company settings and the audit trail. Role by role (18 catalogue roles): CEO and Super Admin get the entry and the page; the other 16 get neither, and a direct request for the page or any of its four action URLs is refused with 403 whether it arrives as a browser visit, a JSON call or an Inertia visit.

## 4. Backend and API changes

New (all under `app/Services/CommandCenter/` unless noted): `CommandCenterAccess` (the gate and per-block permission map), `ExecutiveOverviewService`, `ApprovalsInboxService`, `SaasOperationsService`, `SystemHealthService`, `AlertsService`, `ActivityFeedService`, `QuickActionsService`, `SchedulerHeartbeat`, `CommandCenterService` (assembler and cache); `app/Http/Controllers/Company/CommandCenterController.php`.

**Final package additions:**

- `app/Jobs/RefreshCommandCenterFigures.php` — counts one set's whole-book figures in a worker (queue `reports`, 2 tries, 300 s timeout below the queue's `retry_after`, carries identifiers only; `failed()` reports and tells the page).
- `CommandCenterService` — the page never counts the book: states `ready / refreshing / preparing / waiting / failed`; `requestRefresh()` (one request per set: the set's own key is the gate; a queue that cannot be reached becomes a failure the page shows); `refresh()` (called by the job: closes without counting if a newer count exists or the person lost the page, counts under the set's lock, **runs in the company's permission team** — see finding 14); `warm()` (the scheduled run now *queues* a count per set that needs one, `--now` counts in the process); a count whose worker died reads as failed and Retry frees its gate.
- `app/Console/Commands/WarmCommandCenterFigures.php` — `--viewer`, `--period`, `--force`, **`--now`**.
- `config/command_center.php` — `retain_seconds`, `dedupe_seconds`, `worker_grace_seconds`, `poll_seconds`, `queue`, `queue_connection` added; `wait_seconds` removed.
- `app/Services/Finance/CollectionsService::summary()` — what is owed, added up by the database (section 10.3).
- `app/Services/Security/AuditChainVerifier.php` and a rewritten `security:verify-audit-chain` (its own report: `PHASE-3-AUDIT-CHAIN-INTEGRITY-REPORT-AND-CONTINUITY-PROCEDURE.md`).
- React: `FiguresState.tsx` (the notice and the placeholder), `Index.tsx` (polling, Refresh/Try again, states), `types.ts`.

Routes (one group in `routes/web.php`, `can:company.command-center`): `GET company/command-center`; **`POST company/command-center/refresh`** (throttled 12/min); `POST company/command-center/alerts/{acknowledge|assign|resolve|reopen}` (throttled 30/min). The old `?fresh=1` query is now an ordinary read: it can no longer make a request count the book. Approvals add **no** routes: they use the existing module routes.

Edits to existing files — each is small and listed so it can be reviewed on its own:

| File | Change |
|---|---|
| `app/Services/Dashboard/CompanyDashboardService.php` | `window`, `finance`, `growth`, `operations`, `customers`, `sales`: `protected` → `public`. `finance()` reads what is owed and its ageing from `CollectionsService::summary()` instead of building the list (27 lines changed). Same figures; parity tests |
| `app/Services/Finance/CollectionsService.php` | `totals()` public. **New `summary()` and `sharingSummary()`**: one SQL query over the same two debt definitions gives the count, the sum, what is past its date, the age since raised (30 / 60 days) and the due-date buckets (current, 1–30, 31–60, 61–90, over 90, undated). `outstanding()` remains, unchanged in meaning, as the list that defines a debt and the reference the tests hold `summary()` to (152 lines changed) |
| `app/Services/Finance/RevenueMetrics.php` | `outstanding()` reads `summary()['amount']` (1 line) |
| `app/Services/FinanceWorkspaceService.php` | `ageingPayload()` reads the due-date buckets from `summary()` (Finance → Overview no longer builds a model per open bill) |
| `app/Services/Finance/MrrService.php` | `currentPosition()` counted and summed in SQL instead of loading every active contract as a model. Same five returned fields; pinned by a test |
| `app/Http/Controllers/Company/Operations/AuditController.php` | `COMPANY_SUBJECTS`: `protected const` → `public const` (1 line) |
| `app/Providers/AppServiceProvider.php` | One `Gate::define('company.command-center', …)` |
| `routes/web.php` | The route group above |
| `routes/console.php` | Two adjacent lines: the one-minute scheduler heartbeat and the `command-center:warm` schedule (every `warm_every_minutes`, default 5, `withoutOverlapping`) |
| `app/Console/Commands/VerifyAuditChain.php` | Rewritten around the verifier service; `--json`, `--utc-until-id` |
| `config/security.php` | `security.audit.utc_until_id` with its explanation (13 lines added) |
| `resources/js/ovs/layouts/sidebar-configs.ts` | Navigation (owner-approved): one registry item first in the Admin pillar, one optional `paletteLabel`, one icon import. No rail changed |
| `app/Http/Middleware/HandleInertiaRequests.php` | `resolvedPermissions()` appends `company.command-center` when the gate admits the person (one hunk; the file also carries the Dental session's three) |
| `resources/js/pages/Company/design/CrmCommandPalette.tsx` | One line — `label: item.paletteLabel ?? item.label` |
| `resources/js/pages/Company/Dashboard.tsx` | The hero shortcut (an import, one constant, a conditional class and one `<Link>`) |
| `tests/Feature/SidebarNavigationTest.php` | One accepted name added: the derived `company.command-center` |

## 5. Database changes and approvals

**None executed.** No migration, no seeder, no new permission, no change to the development database (25 audit rows, 456 migrations, head hash `a36954dc…1b04` before and after every step). The one schema change this phase proposes — the two operational-alert tables — is a **prepared, rehearsed and approved-in-design but not executed** migration held in `docs/audit/phase-3-pending-migrations/`; `PHASE-3-ALERTS-MIGRATION-IMPACT-AND-ROLLBACK-REPORT.md` gives its impact, the MySQL rehearsal and the rollback, and what an approval to run it would consist of. Until then alert state is stored as `command_center.alert.*` events in the existing append-only `security_audit_logs` (its limits: `PHASE-3-ALERTS-LIFECYCLE-MIGRATION-PROPOSAL.md`, section 3). The other schema idea examined, precomputed aggregates, is not recommended on the evidence (10.5).

## 6. Permission matrix

**Who may open the page.** The master admin, or a company user holding **all four** of `view executive dashboard`, `roles.manage`, `manage-settings`, `view-audit-logs`. Walking every role in `CompanyRoleCatalogue` (a test dataset, 18 roles): **CEO and Super Admin open it; the other 16 roles get 403** on the page and on all four write actions. A clinic user, a guest and a user holding three of the four are refused.

**Role matrix** — every role in `CompanyRoleCatalogue`, as asserted by `CommandCenterAuthorizationTest` and `CommandCenterNavigationTest` (page, the four write actions, and the navigation entry are all decided by the same function, `CommandCenterAccess::allows()`):

| Role | Opens `/company/command-center` | Four alert actions | Admin-menu entry, Dashboard shortcut, palette action | Direct URL / JSON / Inertia visit |
|---|---|---|---|---|
| CEO | yes | yes | shown | 200 |
| Super Admin | yes | yes | shown | 200 |
| Operations Manager · Sales Manager · CRM Manager · Team Leader · Sales Executive · Marketing Manager · Marketing Executive · Customer Success Manager · Customer Success Executive · Support Manager · Support Executive · Finance Manager · Finance Executive · HR Manager · HR Executive · System Administrator (16 roles) | no | no | **not shown** | **403** in every shape |
| Master admin | yes | yes | shown | 200 |
| Company user holding all four authorities | yes | yes | shown | 200 |
| Company user holding any three of the four (each combination) | no | no | not shown | 403 |
| Clinic user | no | no | not shown (never receives the name) | refused |
| Guest | no | no | — | sent to sign in |

The four authorities are `view executive dashboard`, `roles.manage`, `manage-settings`, `view-audit-logs`; the other 16 roles each lack at least one (Operations Manager holds 1 of 4, System Administrator 3 of 4 on the development database).

**What each block needs** (a block the viewer cannot open is not sent; the page says what it left out):

| Block | Any one of |
|---|---|
| Customers, clinics, specialties | `view-organizations` |
| Doctors, staff | `view-usage` |
| Sales | `view-leads`, `view-crm` |
| Contracts, renewals, churn | `view-subscriptions` |
| Revenue, MRR value | `view-finance` (MRR/plan value also needs `ContractValueAccess`: `view-finance`, `view-subscriptions` or `manage-organizations`) |
| Money owed | `view-payments`, `view-finance` |
| Provisioning / onboarding / trials | `view-provisioning` / `view-onboarding` / `view-trials` |
| System health | `view-platform`; integrations (WhatsApp, email) `view-integrations` |
| Activity | `view-audit-logs` |
| Approvals | per type: expenses `view-expenses`/`approve-expenses`; payroll `view-payroll`/`approve-payroll`; leave `view-leave`/`approve-leave`/`manage-leave`; discounts `approve-discounts`; trial extensions `approve-trial-extensions`; escalations `view-support` |

An approval's buttons appear only when the module itself would let that person decide. A request the viewer raised, a payroll run the viewer prepared, and a leave request that is the viewer's own are shown **without buttons and with the reason**; the module's service enforces the same rule again on the server.

## 7. KPI source definitions and calculations

Every figure has one source. Where the Dashboard already had the figure, the Command Center calls the same method, and a test pins the two to equal values.

| KPI | Source and rule |
|---|---|
| Customer organizations | `Organization::customerAccounts()` (role = customer; the vendor organization is excluded) |
| Active / trial / suspended / inactive / pending / no contract | State of each organization's **latest** contract (`MAX(id)` per organization in `company_subscriptions`): active = `active` without a trial date; trial = `active` with `trial_ends_at`; inactive = `expired` + `cancelled`; no contract = the rest. One grouped query. |
| Registered this period | `organizations.created_at` inside the period window |
| Clinics, active branches | Counts of `clinics.status` / `branches.status` for clinics whose organization is a customer |
| Dental vs Physio | `clinic_specialties` where `status = active`, `COUNT(DISTINCT clinic_id)` per `specialty_key`; labels from `SpecialtyRegistry` |
| Active doctors / staff | `doctor_profiles.is_active` / `clinic_employees.status = active` in customer clinics (counts only; needs `view-usage`) |
| New leads, won, marketing leads | `CompanyDashboardService::sales()` |
| Lost, win rate | `Lead` lost in the window; win rate = won ÷ (won + lost), **withheld** when nothing was decided |
| Active subscriptions, MRR, ARPU, unrecorded | `MrrService::currentPosition()` (active, sold, held by customers) |
| ARR, MRR change, joined, left, renewed, trend | `CompanyDashboardService::growth()` |
| Renewals due 30 / 60 / 90 days | `customer_success_snapshots.days_to_expiry` over `CustomerStateService::CUSTOMER_SQL`; nested windows; the 30-day figure equals the Dashboard's `renewals_due_30` |
| Expired, cancelled, past end date, at high risk | Contract counts (`heldByCustomers()->sold()`); `CompanyDashboardService::customers()` |
| Renewal rate | renewed ÷ (renewed + left) in the period, withheld when none |
| Collected, refunds, voids, six-month trend | `RevenueMetrics::collected()` (inflows − refunds − voids); `CommercialPayment` types; `CompanyDashboardService::finance()` |
| Outstanding, late, ageing | `CollectionsService::totals()` / `outstanding()`; ageing by the date raised, as the Dashboard |
| Revenue by plan | Active sold contracts joined to `company_plans`, summed MRR; sums to `currentPosition()['mrr']` (tested) |
| Customer health | `customer_success_snapshots` (churn risk, score); the snapshot's age is shown and a snapshot over a day old is flagged |
| Entitlements | Seat / branch utilisation over 100% and 90–100% from the snapshot |
| Trials | `Trial` running, ending within 7 days, in grace |
| Provisioning | `ClinicProvisioningRun` by status (30 days) and failures still `failed` |
| Onboarding | Completed ÷ subscribed, from the snapshot's `onboarding_status` |
| Suspended | Customer clinics with status suspended; contracts suspended |

**System-health thresholds** are named constants on `SystemHealthService` and each is crossed by a test with real rows: queue backlog 100 / 1,000 jobs or oldest wait 5 / 30 min; failed jobs 1 / 10 per day; disk 85% / 95%; database query 250 ms / 1,000 ms; backup age 36 h / 72 h (a copy never verified is a warning); email failure share 20%. The scheduler is `unavailable` until a heartbeat exists, `critical` when the last beat is older than 5 minutes.

**What the health block will not claim.** It reads facts the application can observe: a query that ran, a row that exists, a disk's free space, a timestamp someone wrote. It does not ping WhatsApp or the mail provider; it judges them from recorded connection status and delivery outcomes and says so on the card. Error-log counts are not aggregated and the page says that too.

## 8. Test results

| Run | Result |
|---|---|
| **Final regression on the finished code** — whole `tests/Feature/Company` suite, `tests/Feature/Platform`, `SidebarNavigationTest`, `MasterAdminTest` (both), `tests/Feature/Marketing`, `tests/Feature/Navigation`, and the isolation suites (`Security/TenantIsolationTest`, `Clinic/Tenancy`, `CrossTenantAccessTest`, `GlobalSearchIsolationTest`, `AuditTrailIntegrityTest`, `StaffAccessIsolationTest`) | **3,635 passed, 18,292 assertions, 0 failed (14 min 2 s)** |
| **Command Center suite** (`tests/Feature/Company/CommandCenter`, 8 files) | **188 passed, 899 assertions** |
| Finance suites (`tests/Feature/Company/Finance`, 123 tests; Dashboard and the overview parity tests are in the Company run) | **123 passed, 923 assertions** after the last Finance change; the whole Finance + Dashboard + overview parity run before it was 139 passed, 1,155 assertions |
| Role and permission suites (18 catalogue roles × page and four actions in `CommandCenterAuthorizationTest`; 47 navigation tests `CommandCenterNavigationTest`; `SuperAdminBypassTest`, `LegacyPermissionBridgeTest`, `RoleHome`, the Foundation tests — all inside the Company run) | included in the final regression above |
| Navigation and sidebar regression (`SidebarNavigationTest`, `tests/Feature/Navigation`, `NavigationPermissionAlignmentTest`) | included in the final regression above |
| Clinic isolation (tenant, branch, cross-clinic and global-search isolation, staff access isolation, audit-trail integrity; no Clinic file was changed) | included in the final regression above |
| `tsc --noEmit` | 18 errors, all the Phase 2 baseline in `resources/js/ovs/`; **0 elsewhere** (re-run after the last TypeScript change) |
| `vite build` (to a scratch folder; `public/build` untouched, same manifest hash before and after) | 0 errors |
| Colour ratchet | Holds (inside the Company run): the new files use no hex outside the Dashboard's own hues and navy/teal tokens |
| Pint | Run on the new and edited PHP files **by name** (never `--dirty`) |

**New tests in this package, by what they prove**

| File (tests) | Proves |
|---|---|
| `CommandCenterPerformanceTest` (34, rewritten) | A first read says "being prepared", queues one job and counts nothing (zero queries on the contract table); one request per set however many readers; the count lands and the next read is ready and counts nothing; an old set is shown with its time while a worker counts again, and swaps when it lands; an old set is current only while the scheduler beats; a set is kept far beyond the stale window; **Refresh answers at once, queues one job, counts nothing**; the old `?fresh=1` is a plain read; Refresh sits behind the gate and a 12-a-minute limit; caching off counts every read and says there is nothing to refresh; **a failed count reads as failed in plain words (no SQL, no exception text), is not retried on every read and is retried when asked**; a queue that cannot be reached is a failure the page shows; an unpicked request reads "waiting for a worker"; a retried request gets through after the gate has timed out; **a count whose worker died reads as failed and Retry starts a new one**; the job closes without counting when a newer count exists or the person is gone, **and says a request that can never be met has failed instead of looping**; the job counts under the set lock; **a viewer whose access comes from a role is counted correctly although a worker starts with no permission team** (mutation-checked: the test fails without the fix); the job is on the `reports` queue and carries identifiers only; **cache-key matrix** (same blocks + value access + scope share a set; any one difference, or a narrow scope, does not; a narrow scope is never shared even with the same permissions); **no viewer is ever shown a set counted for someone whose scope, blocks or value access differ**; a permission gained gets its own set; an invented period mints nothing; the scheduled run queues all three periods once and never counts in the scheduler; `--now` counts in the process; a fresh set is left alone; a busy lock is skipped; a deleted viewer is dropped; bad options refused; a fresh install is seeded one reader per distinct set; scheduled under its own name; `MrrService::currentPosition()` parity |
| `Finance/CollectionsSummaryTest` (9) | `summary()` equals the list-based figures — count, sum, late, late sum, age buckets, due-date buckets — over bills part-paid, overpaid, undated, rejected, almost paid, invoices on their own, invoices behind a bill, voided payments reopening a bill, renewal orders awaiting payment, and **every due-date boundary** (today, ±1, 30/31, 60/61, 90/91 days); one query whatever the number of bills; inside a sharing block one query serves every call |
| `Company/CommandCenter/OperationalAlertsMigrationTest` (7) | The pending migration's schema: one live alert per reference enforced by the database, resolved rows kept, history cannot be orphaned, vocabulary enforced, owner removal keeps the alert, `down()` drops exactly the two tables |
| `Platform/AuditChainVerifierTest` (12) | The audit report (`PHASE-3-AUDIT-CHAIN-INTEGRITY-REPORT-AND-CONTINUITY-PROCEDURE.md`): zone-change failures classified and fixed by a declared boundary; wrong boundaries fail; edits, removals and forged inserts still found and named; every failure listed; read-only; JSON report |

**Defects the tests and the browser caught during this package, all fixed:** (1) *a worker or the scheduler has no permission team set*, so a viewer whose access comes from a role (CEO, Super Admin) read as holding nothing, their set was keyed as someone with less, and the queued job closed itself without counting and was queued again on every poll — found in the browser against the real queue, fixed by running the job and the warm-up in the company's team, locked by a mutation-checked test; this also affected the earlier scheduled warm-up for role-holders; (2) a SQL comparison that SQLite (the test database) does by type, not value, made the first version of `summary()` read zero in tests only — now a literal; (3) a request the job could never meet was closed quietly and asked again forever — now an explicit failure; (4) a count whose worker had died would have read "refreshing" for ever — now failed after twice the lock time; (5) the four stat cards truncated "Needs a look" at 1024 px and their labels at 360 px, and the period tabs were cut off at 768 px — fixed (section 9A).

## 9. Browser evidence (QA copy of the database, throwaway users, host `qa.localhost`)

Screenshots are in `docs/audit/phase-3-screenshots/` (39 files — the 23 of the earlier review described here, and the 16 added by the final package, section 9A): desktop 1440 (top, overview, approvals, alerts, operations, system health, quick actions + activity), phone 360 (top, approvals, system health), the Operations Manager's 403 page, the four workflow steps, six navigation shots (`nav-1` … `nav-6`) and **two taken against the 100,000-customer copy** (`scale-100k-1-top-and-headline-figures.jpg`, `scale-100k-2-overview-panels.jpg`). The last two show the real page with *1,00,000* customer organizations, 79,490 active subscriptions, 97,500 active clinics and 1,80,000 active branches (Dental 66,666 clinics, Physiotherapy 33,334 — the exact split the data was seeded with), read through the cache the scheduled job had filled.

**Walkthrough as CEO** (page, then actions): acknowledged an alert ("Acknowledged by Charu Executive"); assigned another to Omar Operations with a note (an unchosen person is refused; the assignee is notified); tried to resolve with no note (refused with a message), then resolved with one ("Resolved and holding (1)"); approved a ₹82K expense from the inbox through a confirmation — the finance module answered "Expense EXP-QA3 is now Approved" (the module's own message) and the request left the list. Database check afterwards: audit rows `command_center.alert.acknowledged / assigned / resolved` with actor, alert reference and note; `company_expenses` shows EXP-QA3 approved by the CEO and the other two still submitted.

**Isolation:** the Operations Manager opened `/company/command-center` and got the standard "You do not have access" page (HTTP 403).

**Navigation entry points** (section 3A; a second throwaway copy of the development database, throwaway CEO and Operations Manager users, host `qa.localhost`, build in a scratch folder). Screenshots `nav-1` … `nav-6` in the same folder.

| As | Checked | Result |
|---|---|---|
| CEO, 1440 wide | Header Admin menu | "Command Center" is the first of ten entries, drawn like its neighbours (`nav-1`) |
| CEO, 1440 wide | Dashboard hero | "Open Command Center" button on the right of the banner; the click opens the page; the page lights the Admin pill (`nav-1`) |
| CEO | Palette: search "command" | One result under Pages, "Go to Command Center", with its hint; Enter opens the page (`nav-2`) |
| CEO, 390 wide | Mobile sheet | Admin shows 10 entries, Command Center first (`nav-3`) |
| CEO, 390 wide | Dashboard hero | The button sits full width under the greeting and is readable (`nav-4`); the click opens the page |
| Operations Manager, 1440 wide | Dashboard hero | No button; the banner is exactly the original (`nav-5`) |
| Operations Manager | Admin menu | Six entries; no Command Center; zero links to `command-center` anywhere on the page |
| Operations Manager | Palette: search "command" | 0 pages |
| Operations Manager | Direct address | HTTP 403 "You do not have access" (`nav-6`) |

Role-wise checks that need no browser are in `CommandCenterNavigationTest` (section 8).

**Six widths, final build, against 20,006 customers** (in-page audit of every text node, control and heading):

| Width | Horizontal overflow | Text under 12px | Contrast failures | Controls with no name | Targets under 24px | Heading skips |
|---|---|---|---|---|---|---|
| 1920 | none | 0 | 0 | 0 | 0 | 0 |
| 1440 | none | 0 | 0 (610 text nodes checked) | 0 | 0 | 0 |
| 1024 | none | 0 | 0 | 0 | 0 | 0 |
| 768 | none | 0 | 0 | 0 | 0 | 0 |
| 390 | none | 0 | 0 | 0 | 0 | 0 |
| 360 | none | 0 | 0 | 0 | 0 | 0 |

Method note: text on a coloured wash is measured against the underlying solid colour; the hero's own text is skipped because it is the Dashboard's hero component on the Dashboard's gradient. An earlier pass found one 20px-high control (the disclosure summaries); they now have a 32px minimum and the rerun shows none.

**Empty, error and loading states seen:** an empty approvals list, empty worklists ("No customer is rated high risk"), withheld-block notice, health "unavailable" cards each with its reason, a failed validation inside each dialog, period change dims the content and sets `aria-busy`.

**Clinic Portal unchanged.** No Clinic/Dental file is in this phase's change list (section 12). A build with and without the new page, from the same snapshot, compared by chunk content after normalising the build hashes: **212 of 214 Clinic page chunks identical**. The other two (`FrontDesk/List`, `Onboarding/Wizard`) have the same length and structure and differ only in minifier aliases for exports of a shared `ui` chunk — a bundler effect of adding any new page that shares those modules, not a source change. Byte-identity of every chunk cannot be claimed for a build that adds a page, and I am not claiming it.

## 9A. Final package: the cache states, the workflows and the six widths (QA copy with 100,000 customers, real queue, throwaway users)

Setup: a throwaway database restored from the development dump, then loaded with the 100,000-customer profile; the real PHP built-in servers, a real `queue:work --queue=reports`, the `database` cache and queue stores, host `qa.localhost`, build in a scratch folder (`public/build` untouched). Only the scheduler's heartbeat and warm-up were emulated (the full scheduler was **not** run: on a copy of development data other scheduled tasks could message real people). Screenshots in `docs/audit/phase-3-screenshots/`.

**The five cache states** (CEO, 1440 wide)

| State | What the page showed | Screenshot |
|---|---|---|
| First read, nothing counted | Header "figures are being prepared"; a live-region notice "Figures are being prepared — … this page fills in by itself; there is no need to reload it"; the Refresh button shows it is busy; the three small blocks (approvals, alerts, health) are real; the overview and operations sections are placeholder cards, **not zeros** | `async-1-figures-being-prepared.jpg` |
| The worker finishes (33 s on 100,000 customers) | With nobody touching the page it polled, replaced the placeholders with the counted figures (1,00,001 customers, 79,490 active subscriptions …) and announced "Figures updated — the page now shows the latest count, taken 23 Dec, 10:48 pm" for six seconds | `async-2-figures-updated.jpg` |
| Refresh pressed | The press returned at once; the page kept every figure and said "Updating the figures — you are looking at the count from 23 Dec, 10:48 pm (just now). A new count is running and will replace these figures when it is ready"; the header read "figures counted … · refreshing" | `async-3-refreshing-old-figures-kept.jpg` |
| Refresh pressed with the worker stopped | After the grace period (20 s here, 120 s by default): "Waiting for a background worker — a count was requested just now but no worker has started it … If this stays, the queue worker is not running", with **Try again**; the old figures stayed | `async-4-waiting-for-worker.jpg` |
| The queue cannot be reached (a second server pointed at a connection that does not exist) | "The figures could not be refreshed — The background queue could not be reached, so the figures were not requested. There are no figures to show yet. It failed just now", a red notice with **Try again**; the section placeholders stay quiet (no pulse) | `async-5-figures-failed-with-retry.jpg` |

Concurrency, dedupe and failure behaviour under load are in section 10.

**Workflows, as the CEO** — acknowledge (one press: "Acknowledged by Charu Executive", counts 10 open · 1 acknowledged); assign (dialog, person list, note, "Owner: Omar Operations"); resolve with an empty note (refused, "Say what was done, so the next person can see it"), then resolve with a note (the alert leaves the active list, critical 2 → 1); **reopen** (critical back to 2, "Reopened" shown); approve a ₹82K expense through its confirmation dialog (inbox 8 → 7, the request gone); period switch to *This quarter* (the figures for the quarter, "42,001 registered this quarter", URL updated, no recount); the Admin-menu, hero and palette entries were walked in the earlier review (section 3A) and their tests ran again in this package. Screenshots: `workflow-2-assign-dialog.jpg`, `workflow-3-alert-assigned.jpg`, `workflow-4-resolve-needs-note.jpg`, `workflow-5-approve-confirmation.jpg` (and the earlier `workflow-1…4`). One honest note: the pane's mouse could not press the *Reopen* button because it sits in the horizontally scrolled strip below the fold; it was pressed with the page's own `click()` and its result checked in the page.

**Six widths on the final build** (`responsive-1920/1440/1024/768/390/360.jpg`; in-page measurement of document width against viewport width and of any element past the right edge outside the intended scrollers):

| Width | Horizontal overflow | Stat cards per row | Notes |
|---|---|---|---|
| 1920 | none | 4 | |
| 1440 | none | 4 | |
| 1024 | none | **2** (was 4: "Needs a look" was truncated to "Needs a l…") | period tabs beside the heading |
| 768 | none | 2 | period tabs **below** the heading and fully visible (they were cut off beside it) |
| 390 | none | 2 | |
| 360 | none | **1** (was 2: "Waiting for a decision" was truncated) | |

The fixes are two class changes in `Index.tsx` (the grid breakpoints and the period row's breakpoint); no colour or component changed. The earlier phone/tablet audit of text size, contrast, control names, target size and heading order (section 9, "Six widths") was run on the previous build; the states in this package add only the standard notice and card components, and no new text under 12 px or low-contrast colour (the colour ratchet test also holds).

## 10. Performance evidence

Everything here was measured on a **throwaway copy of the development database** that was created for the test and dropped afterwards. Nothing was written to `oralcares_saas`. Raw results and the scripts that produced them are in `docs/audit/phase-3-evidence/` (`results/` for this package's runs).

### 10.1 The documented test profile

| Item | Value |
|---|---|
| Target (owner, decision 1) | 100,000 clinics; **dashboard p95 initial response under 2 seconds**; no capacity claim without a load test |
| **Hardware** | One Windows 11 laptop: Intel Core i5-13420H (8 cores / 12 threads, 2.1 GHz base), **15.7 GB RAM**, SSD. **Everything ran on it at once**: MySQL, the PHP processes, the queue worker, the load generator (Node), the browser and other sessions' own PHP processes. Not a production-class machine |
| **Software** | PHP 8.2.12 (ZTS, CLI built-in servers), MySQL 8.0.46 with the default **128 MB** InnoDB buffer pool, `database` cache, queue and session stores, Laravel 12 |
| **Database size** | **100,000 customer organizations, 100,000 contracts (about 4 % suspended, 6 % expired, 3 % cancelled, 9 % on trial, the rest active), 100,000 customer-success snapshots, 100,000 clinics, 200,000 branches, 100,000 clinic specialties (two thirds Dental, one third Physio), 20,000 open bills.** Seeded in 56 s by `seed_100k_customers.php`. The seven main tables hold **about 187 MB** of data and indexes (snapshots 50.7, branches 38.2, contracts 26.6, organizations 25.1, clinics 18.5, specialties 17.6, quotations 9.9 MB) — more than the buffer pool |
| **Process model for concurrency** | PHP's built-in server serves one request at a time. To have more than one, **four separate `php -S` processes sat behind a round-robin proxy** (`rr_proxy.cjs`): the shape of a static FPM pool of four, on one machine. A single process (port 8123) is the comparison. Queue: one or two `queue:work` processes |
| What "initial response" means | The server's time to answer `GET /company/command-center?period=month` with the full page (about 180 KB), measured by `concurrency.cjs` / `loadtest.cjs` over loopback, login first. Browser rendering is **not** included |
| Viewer | A master admin (every block and contract values visible); one distinct set |
| Scheduler | Its two entries for this feature (heartbeat each minute, `command-center:warm` each five) were emulated by a loop. The full scheduler was not run: other scheduled tasks on a copy of development data could send real messages |

### 10.2 What was measured

**The page never counts the book, so the figures below are what a person waits for. The count itself is a background job.**

| Measure | Result |
|---|---|
| **First read with nothing counted** (page says "Figures are being prepared"; one job queued) | 1,019 ms for the first request after login (session, permissions, dispatch), **324 ms** for the next |
| **Cold stampede**: 16 readers hit an empty cache at the same instant, through the 4 processes | all 16 answered 200 with "preparing"; p50 1,272 ms · p95 2,326 ms · max 2,326 ms (sixteen first requests arriving together on four processes); **exactly one job counted**; figures ready **35.9 s** after the first request |
| **Warm, one reader** (150 reads, scheduler beating) | **p50 293 ms · p95 386 ms · p99 391 ms · max 399 ms**, 0 failures, every read `ready` |
| **Warm, 4 readers at once** (300 reads, 4 PHP processes) | p50 554 ms · **p95 640 ms** · p99 679 ms · 7.0 reads/s |
| **Warm, 8 readers at once** (300 reads, 4 processes; the five-minute warm-up ran during this block, 145 reads were served "refreshing" with the old figures) | p50 1,287 ms · **p95 1,474 ms** · p99 1,512 ms · 6.2 reads/s |
| 16 and 32 readers at once (4 processes, a recount running on the worker the whole time because no scheduler was beating in that run) | p95 **2,874 ms** (16) and **5,355 ms** (32). **The 2 s target is not met at 16 or more simultaneous readers on this machine**; throughput saturates at about 6–7 reads/s because MySQL, the workers, the load generator and the browser share 12 threads |
| One PHP process (the old single-process server), for comparison | 1 reader p95 390 ms; 8 readers p50 2,472 ms · p95 2,616 ms at 3.2 reads/s — **the four-process pool doubled throughput, it did not quadruple it**, for the reason above |
| **Refresh storm**: 10 simultaneous presses of Refresh | all 10 answered at once (a redirect), p50 761 ms; **exactly one job in the queue**. A second storm of 10 while it waited: 4 answered, 6 refused by the 12-a-minute limit, **still one job** |
| **The job, one set, one period** (a worker) | **31–38 s in every run observed** (more than ten), service-level peak memory about **60 MB** (222 MB before the Finance change, 300 MB before this phase; measured in the profile run, the worker process itself was not measured separately) |
| **Two workers, three sets queued together** | all three counted in **71 s** against about 105 s on one worker; three jobs for three sets, **no set counted twice** |
| A recount while readers read (earlier soak on the single process, 165 reads over 5 minutes) | p95 374 ms; the 39 reads made during a recount p95 379 ms against 371 ms outside one |

**Against the target.** On the documented profile — 100,000 customers, one to eight readers, figures counted, four PHP processes — **p95 is 386 ms (one reader), 640 ms (four) and 1.47 s (eight): under 2 s.** An empty cache no longer costs a reader 36 s: the first read answers in about a second and says so. The target is **not** met at sixteen or more simultaneous readers on this machine (2.9 s at 16), and the page was never measured on a production stack; for a page used by a handful of administrators the first is the relevant profile, but **no statement is made about how many administrators a production deployment can serve**.

### 10.3 What was changed in this package to get there (code only, no schema)

1. **The page never counts the book.** A read takes the kept figures; a missing or old set is requested from a queue worker (`RefreshCommandCenterFigures`, queue `reports`), the page shows what it has with its time, and polls every 4 s until the new set lands. Refresh and Retry only request. One request per set at a time (the set's own cache key is the gate; the count runs under the set's lock; a job that finds a newer count closes without counting).
2. **The scheduled warm-up queues instead of counting**, so a three-period, two-minute count never holds the scheduler up; `command-center:warm --now` counts in the process for a deploy step.
3. **`CollectionsService::summary()`** replaced the list of every open bill — one model per bill, about 160 MB at 20,000 bills — by **one SQL query** over the same two definitions of a debt (bills not paid in full; unpaid invoices with no such bill behind them). The Dashboard, the Command Center, Finance → Overview, Reports' outstanding figure and the ageing all read it, so they cannot differ. `outstanding()` remains as the list that *defines* a debt and as the reference the tests hold the summary to.
   - **Parity**: `CollectionsSummaryTest` (9) compares every figure with the list-based one over part-paid, overpaid, almost-paid, undated, rejected, renewal-order, voided-payment and invoice-behind-a-bill cases, and at every due-date and age boundary; the 123-test Finance suite and the Dashboard and overview parity tests pass unchanged.
   - **Effect at 100,000 customers** (service level, same machine): the revenue block 2.25 s → 1.02 s, the money-owed block 3.12 s → 1.08 s, **peak memory 226 MB → 60 MB**, and one query per count instead of three list builds.
4. `MrrService::currentPosition()` in SQL (earlier in the phase): 75,000 contract models twice per read → one aggregate.

### 10.4 The remaining 33–38 s, investigated

A profile of every statement of one count (`phase-3-evidence/profile_queries.php`, results summarised here) on the 100,000-customer copy: about 70 statements, none per customer, **no single bad query**: the largest are 1.2–4.3 s each (clinics by specialty 4.3 s, branches by status 3.6 s, contract states 2.3 s, renewal windows 2.5 s and 1.7 s over the same rows, the customer-snapshot aggregates 1.7–2.0 s each, MRR position 1.2 s twice, plan revenue 1.4 s).

- **It is CPU and join work inside MySQL, not disk.** The same branch query read from disk 472 pages the first time (3.8 s) and **0 pages on the second and third runs (3.07 s and 3.10 s)**. Cold or warm, it costs the same; a bigger buffer pool would not change it.
- **The plan is already index-driven**: a three-table nested loop (`organizations_role_index` → `clinics_organization_id_foreign` → the `branches` unique index) with `Using temporary` for the semi-join: about 400,000 index probes for one statement. Five candidate indexes, measured earlier on the copy, moved the whole count by 5.7 %. **No index is recommended.**
- **Time that could still be removed without schema**: about 3–8 s of the 33 s is the same data read twice (`MrrService::currentPosition()` is called twice per count; the renewal windows are scanned by two statements over the same rows, once for `customers()` and once for `subscriptions()`). I did not merge them: it means changing signatures of Dashboard methods other pages use, for a saving nobody waits for now that the count is off the request path.
- **What decides cost from here** is how often the job runs and for how many distinct sets, not the page: `warm_every_minutes` (5), the periods warmed (3) and the number of distinct visible-block/scope signatures among administrators.

### 10.5 Precomputed aggregates (a table)

Not proposed. The page is cheap and the cost left is a background job; a rollup table would add schema and a writer that must stay correct for a cost no person waits for. If you want trends over time or figures that survive a cache flush, a snapshot table is a design of its own; say so and I will write that proposal.

### 10.6 What is not achieved and what is not claimed

1. **Production capacity of 100,000 clinics is not claimed.** The test is one laptop, one synthetic and uniform data shape, PHP's built-in server in four processes behind a Node proxy (not PHP-FPM behind a real web server), one viewer scope, a shared machine, no network, no TLS. It shows the design holds its shape (the page does not scale with the book; the count does, and runs elsewhere), not what a production stack will do.
2. **The count still takes 33–38 s of database work per set per period** (about 105 s for three periods on one worker, 71 s on two). That is a background cost: on this laptop about a third of one connection every five minutes for one scope, and the same again for each additional distinct set of visible blocks. Judge it on production-class hardware; `warm_every_minutes` and the periods warmed are the levers.
3. **Staleness.** With the scheduler running, a set counts as current for up to 15 minutes and is shown with the time it was counted; without it, for 60 seconds and then labelled "refreshing" while a worker counts. Approvals, alerts and system health are never reused.
4. **p95 above 2 s at 16 or more simultaneous readers** on this machine (10.2).
5. **`outstanding()` still exists** as the list that defines a debt (nothing in production code calls it any more); a page that wants a list of debts must page it in SQL, not load it.

### 10.7 Deployment requirements this introduces

- **A queue worker must be running** for the `reports` queue (`php artisan queue:work --queue=critical,default,notifications,provisioning,search,imports,reports,maintenance`; `composer run dev` already starts one with that list). Without one the page says "Waiting for a background worker" after two minutes and offers Try again; it never shows wrong figures. Use a real queue connection (`database` or Redis), not `sync`, wherever the book is large (`sync` would count inside the request).
- The scheduler must be running (`schedule:run` every minute — System Health already reports it), the cache store must be shared by every server (`database` or Redis, not `array`/`file`), the worker's PHP `memory_limit` should allow the roughly 60 MB a count needs plus headroom (256 MB is plenty).
- Run `php artisan command-center:warm --now` once after a deploy or a cache flush so the first reader finds figures; `COMMAND_CENTER_CACHE_SECONDS=0` switches the whole mechanism off (every read counts, in the request: only for a very small installation).

### 10.8 Other bounded lists

Approvals are capped at 50 per request type with the true count shown; operations worklists at 6; activity at 15; the alert strip at 15. The one unbounded read is the 90-day alert-event scan, which the alerts migration (prepared, not run) removes.

## 11. Security findings

| # | Finding | Status |
|---|---|---|
| 1 | Every route sits behind `company.command-center`, **including the new Refresh route** (403 for a person without the gate, tested; throttled 12 a minute); the four write routes also validate that the alert reference is one the viewer can currently see, so a made-up reference, a gone alert and an alert from a withheld block are the same answer. 18 roles × the page and the four alert actions tested; the Refresh route is tested for a person without the gate. | Verified |
| 2 | Approvals never bypass their module: buttons post to the module's own route, which re-checks the permission, separation of duties and audit. The inbox hides buttons the module would refuse and says why. | Verified |
| 3 | The audit logger silently drops any context key containing `key`, `pin`, `otp`, `hash` or `token`. A first draft stored the alert reference as `alert_key` and every event lost it. The key is now `alert_ref`, and a test asserts it survives. | Fixed; **worth knowing for the next author** |
| 4 | The activity feed reads a table shared with the Clinic Portal. It admits only Company event families, and only when the actor is Company staff, the system, or the event is a provisioning/subscription one. Tested with clinic events and a clinic user's refused login. | Verified |
| 5 | Money is gated twice: revenue by `view-finance`, owed by `view-payments`, plan/contract value additionally by `ContractValueAccess`. A viewer without them receives `null`, not a hidden number. | Verified |
| 6 | **The kept figures cannot leak between scopes.** The key is the period, the customer scope (`book`, or the person's own for someone who sees a narrower book) and a signature of the visible blocks and of contract-value access. A matrix test pins that two viewers share a set only when all three match, that any one difference (a block, contract-value access, a narrower scope, the period) separates them, that a narrow scope is never shared even by people with identical permissions, and that nobody is shown a set that was counted for someone who sees more. The job re-derives the key from the person when it runs and closes without counting if it has moved. The queued job carries ids and a period, never figures. | Verified by test |
| 7 | **Audit chain on the development database — resolved without touching it.** The break at id 1 was rows 1–3 written on UTC and read on India time. The verifier now separates link from content, lists every failure and classifies a clock-zone failure; with the boundary declared the 25 entries verify (25/25); every backup from 6 December verifies with the same boundary; the pre-wipe history (4,634) verifies read as UTC. A wrong boundary fails, tampering is still found. Nothing was rewritten. Declaring the boundary on a database is a person's act. | **Done**; report `PHASE-3-AUDIT-CHAIN-INTEGRITY-REPORT-AND-CONTINUITY-PROCEDURE.md` |
| 8 | Leave approvals call `PeopleScope::approvalRouteFor` once per listed request (one query each, up to 50). Bounded, but it is the one place the page makes per-item queries. | Documented |
| 9 | A resolution holds only while its cause is the same cause; a standing condition with no start time returns after 7 days. This is a consequence of storing alert state in the audit trail rather than a table; the prepared alerts migration removes it. | Documented; fix prepared, not executed |
| 10 | The log-channel copy of the audit trail is what made finding 7 provable: every entry is shipped, with its hash and its time zone, outside the database. Worth keeping on and off the same server in production. | Observed |
| 11 | **Counting the book no longer happens in a request**, and a count needs about 60 MB, not 222 MB. The worker's `memory_limit` need only allow that. | Closed |
| 12 | **Refresh no longer counts the book**: it queues one job per set and returns at once, behind the gate and a 12-a-minute limit; ten simultaneous presses made one job. | Closed |
| 13 | The warm registry (which sets to keep counted) is a cache entry holding user ids and periods only, pruned after a day; it carries no figures. A viewer who loses the page or is deleted is dropped by the job. | Verified by test |
| 14 | **A worker or the scheduler runs with no permission team**, and company roles live in team 0. A viewer whose access comes from a role (CEO, Super Admin) read there as holding nothing, so the set was keyed as someone with less and the job closed without counting — and the page, finding no figures, asked again on every poll. Found in the browser on the real queue; fixed by running the job and the warm-up in the company's team (and restoring the previous one); locked by a test that fails without the fix. It also meant the *earlier* scheduled warm-up did nothing for role-holders. Worth knowing for any future queued job that checks permissions. | Fixed |
| 15 | A request that can never be met (the person is gone, lost the page, or their set moved) is now reported as a failure the page shows; a count whose worker died is reported as failed after twice the lock time. Neither can leave the page polling for ever. | Fixed; tested |
| 16 | The failure message shown to a person is fixed text ("Counting the figures failed. The details are in the application log."); the exception goes to the log only. A test asserts no SQL or exception text reaches the page. | Verified by test |

## 12. Changed files — exact inventory

Taken from `git status` at the time of writing. **Nothing is staged and nothing is stashed.** Counts are files.

### New — 107 (none tracked yet)

| Area | Files |
|---|---|
| `app/Services/CommandCenter/` (10) | `ActivityFeedService`, `AlertsService`, `ApprovalsInboxService`, `CommandCenterAccess`, `CommandCenterService`, `ExecutiveOverviewService`, `QuickActionsService`, `SaasOperationsService`, `SchedulerHeartbeat`, `SystemHealthService` (`.php`) |
| Controller, job, commands, verifier, config (5) | `app/Http/Controllers/Company/CommandCenterController.php`, `app/Jobs/RefreshCommandCenterFigures.php`, `app/Console/Commands/WarmCommandCenterFigures.php`, `app/Services/Security/AuditChainVerifier.php`, `config/command_center.php` |
| `resources/js/pages/Company/CommandCenter/` (11) | `ActivitySections.tsx`, `AlertsSection.tsx`, `ApprovalsSection.tsx`, **`FiguresState.tsx`**, `HealthSection.tsx`, `Index.tsx`, `OperationsSection.tsx`, `OverviewSection.tsx`, `format.ts`, `parts.tsx`, `types.ts` |
| Tests (10) | `tests/Feature/Company/CommandCenter/` — `CommandCenterAlertsTest`, `CommandCenterApprovalsTest`, `CommandCenterAuthorizationTest`, `CommandCenterHealthTest`, `CommandCenterNavigationTest`, `CommandCenterOverviewTest`, `CommandCenterPerformanceTest`, `OperationalAlertsMigrationTest`; `tests/Feature/Company/Finance/CollectionsSummaryTest.php`; `tests/Feature/Platform/AuditChainVerifierTest.php` |
| `docs/audit/` (6) | `PHASE-3-SUPER-ADMIN-COMMAND-CENTER-IMPLEMENTATION-REPORT.md` (this), `PHASE-3-ALERTS-LIFECYCLE-MIGRATION-PROPOSAL.md`, `PHASE-3-ALERTS-MIGRATION-IMPACT-AND-ROLLBACK-REPORT.md`, `PHASE-3-AUDIT-CHAIN-CONTINUITY-PROPOSAL.md`, `PHASE-3-AUDIT-CHAIN-INTEGRITY-REPORT-AND-CONTINUITY-PROCEDURE.md`, `PHASE-4-READINESS-HANDOVER-COMPANY-PORTAL.md` |
| `docs/audit/phase-3-pending-migrations/` (1) | `2026_12_24_100000_create_company_operational_alert_tables.php` — **not in `database/migrations/` on purpose** |
| `docs/audit/phase-3-evidence/` (25) | The 100,000-customer seeder, the profiling and load scripts (`profile_queries.php`, `loadtest.cjs`, `concurrency.cjs`, `rr_proxy.cjs`, the `measure_*.php` files), the audit-chain scripts and both shell rehearsals (`alerts_migration_rehearsal.sh`, `audit_chain_backup_verification.sh`), the earlier JSON timings, and `results/` (9 files: the alerts rehearsal output, the all-backup verification, the dev integrity report as text and JSON, the cold-stampede, warm, steady-state, dedupe and two-worker results) |
| `docs/audit/phase-3-screenshots/` (39) | Desktop, phone, isolation, workflow, navigation, 100,000-customer images listed in section 9; **this package adds** `async-1…5` (the five cache states), `responsive-1920/1440/1024/768/390/360` and `workflow-2…5` |

The measuring scripts refuse to run unless the connected database is named `oralcares_p3_qa` (the load profile) or `oralcares_p3_mig_rehearsal` / `oralcares_p3_audit_backup_check` (the two rehearsals, which create and drop them); the audit-chain scripts only read.

### Modified existing files — 16 (each is this phase's work only unless stated)

| File | This phase's part | Shared with another session? |
|---|---|---|
| `app/Services/Dashboard/CompanyDashboardService.php` | 6 methods public; `finance()` reads `summary()` (27 lines) | no |
| `app/Services/Finance/CollectionsService.php` | `totals()` public; `summary()`, `sharingSummary()`, the debt query (152 lines) | no |
| `app/Services/Finance/RevenueMetrics.php` | `outstanding()` reads `summary()` (1 line) | no |
| `app/Services/FinanceWorkspaceService.php` | `ageingPayload()` reads `summary()['due']` (40 lines) | no |
| `app/Services/Finance/MrrService.php` | `currentPosition()` counted in SQL (24 lines) | no |
| `app/Http/Controllers/Company/Operations/AuditController.php` | one constant made public (1 line) | no |
| `app/Console/Commands/VerifyAuditChain.php` | rewritten around the verifier (87 lines) | no |
| `config/security.php` | `audit.utc_until_id` and its explanation (13 lines added) | no |
| `app/Providers/AppServiceProvider.php` | one `Gate::define` | **yes** — the file has one other hunk |
| `routes/web.php` | one route group (now with the Refresh route) | **yes** — 47 other hunks |
| `routes/console.php` | the heartbeat and `command-center:warm` lines, adjacent, **one hunk** | **yes** — one other hunk (Dental's `patient-coverage:expire`) |
| `app/Http/Middleware/HandleInertiaRequests.php` | the `$derived` block in `resolvedPermissions()`, **one hunk** | **yes** — three Dental hunks |
| `resources/js/ovs/layouts/sidebar-configs.ts` | registry entry, `paletteLabel`, icon import (16 added, 1 changed). **No rail line changed** | no |
| `resources/js/pages/Company/design/CrmCommandPalette.tsx` | one line | no |
| `resources/js/pages/Company/Dashboard.tsx` | the hero shortcut | the file also holds Phase 2's uncommitted colour migration |
| `tests/Feature/SidebarNavigationTest.php` | one accepted name and its import (8 lines) | no |

### Not touched

Locked shell components (`CrmShell`, `CrmModuleNav`, `CrmNotificationBell`, `CrmMessagesPopup`, `CrmFlash`, `CrmCanvas`, `crmAccent`), the floating rails, `useModuleRail.ts` and `useCanReach.ts` (Phase 2), **any Clinic or Dental file** (the Clinic isolation suites were *run*, not edited; the Clinic portal's own `CommandCenter` files that show as modified in `git status` belong to the other session), any file in `database/migrations/` or `database/seeders/`, `public/build` (same manifest hash before and after), `.env` and `.env.example`, `crmTheme.ts`, any OVS/OEDL module, `resources/css/app.css`, `SecurityAudit::hashFor()` and every stored audit hash.

## 13. Git isolation evidence

- Branch `wip/m0-snapshot-2026-10-22`, HEAD `c329b7c`. **Staged: 0. Stashes: 0.** Nothing was committed.
- Four shared files carry other sessions' changes. This phase's part of each is **one hunk**: `routes/web.php` (the `command-center` group after the dashboard route), `AppServiceProvider.php` (the `company.command-center` gate after `cs.overview.view`), `routes/console.php` (the two adjacent lines before the `onOneServer()` loop), `HandleInertiaRequests.php` (the `$derived` block in `resolvedPermissions()`). **If you commit, stage those four with `git add -p`, and the new files by name; never `git add -A`.** No whole file was copied anywhere.
- `Dashboard.tsx` also holds Phase 2's uncommitted colour migration; the other eleven modified files had no other uncommitted changes and can be staged whole.
- The Clinic Portal has its own `CommandCenter` pages (`resources/js/pages/ClinicPortal/CommandCenter/`, `OwnerCommandCenter`) changed by the other session. They share a name, not a component, route or namespace with this work; mine is `Company/CommandCenter/Index` at `/company/command-center`, route names `company.command-center.*`.
- **Development database before and after this package's steps** (checked at the start, after the audit verification, and at the end): 1 user, **456 migrations**, **25 audit rows with head hash `a36954dc…1b04`**, 0 `command_center` audit events — identical. All load, migration-rehearsal, backup-verification and browser work ran on throwaway databases (`oralcares_p3_qa`, `oralcares_p3_mig_rehearsal`, `oralcares_p3_audit_backup_check`), all dropped at the end; `oralcares_saas`, `oralcares_restore_check_20261222` and `oralcares_concurrency_test` were not written to. Every QA server, proxy and worker process was stopped by its task id; the throwaway users' passwords, the scratch builds and the browser's cookies and storage are gone; `public/build` is untouched.
- The audit-chain work read the development database with `SELECT`s only and wrote nothing; backups were read from disk and loaded only into the throwaway scratch database.
- No catalogue seeder, no migration, no `migrate` on any database that matters.

## 14. Outstanding items — for a person, none blocks closing Phase 3

| # | Item | What it needs |
|---|---|---|
| 1 | **Run the alerts migration** (prepared, rehearsed, approved in design) | A separate approval naming the database; then the steps in section 8 of its report (verified backup, rehearsal on that backup, run only that file). The application code behind `alerts_store` is a further approval |
| 2 | **Declare the audit boundary** on the development database (and on any database holding this trail): `SECURITY_AUDIT_UTC_UNTIL_ID=3` | An owner/operator edit to `.env`; evidence in the integrity report. Boundary **or** the D2 time conversion, never both |
| 3 | **D2: the stored-time cut-over** (`data:convert-times-to-ist`) | Still the owner's decision; the shipped log bounds the cut-over at no later than 2026-12-05 11:37:23 UTC for this machine |
| 4 | **Deploy**: a queue worker on `reports`, the scheduler, a shared cache, `command-center:warm --now` once | Section 10.7 |
| 5 | **A capacity test on the real stack** (PHP-FPM, a web server, production-class database) before any capacity statement | Not part of closing Phase 3; no capacity claim is made |
| 6 | Commit/stage | Not requested; guidance in section 13 |

No dummy figures, buttons or placeholder actions were added. The items that cannot be built because the application has nothing behind them (failed payments, churned MRR, refund/organization/plan approvals, an escalation level on tickets) appear on the page as plain "not available" notes with the reason.

## 15. Phase 3 acceptance checklist (the owner's final consolidated package)

| Item | Requirement | Evidence | Result |
|---|---|---|---|
| **A** | First-time cache miss shows "Figures are being prepared" | `async-1…`; test "says the figures are being prepared on a first read…" | **Met** |
| A | Refresh dispatches a background job, does not calculate synchronously | zero contract-table queries in the request (test); 10 simultaneous presses answered at once, one job (10.2) | **Met** |
| A | Stale figures stay visible with their last-updated timestamp while refreshing | `async-3…`; tests for an old set (minutes and 26 hours old) | **Met** |
| A | Success / failure / retry states | "Figures updated", waiting-for-worker, failed with Try again (`async-2,4,5`); tests for failure text, no auto-retry, Retry, died worker | **Met** |
| A | Duplicate jobs prevented by single-flight locking; deduplicated by period and effective data scope | request gate keyed by period + scope + blocks + value access; set lock in the job; storm test, per-period test, two-worker run | **Met** |
| A | Cache keys cannot expose data between differently scoped users | key matrix test; "never shows a viewer the set counted for someone whose scope, blocks or value access differ"; permission-gain test; section 11 finding 6 | **Met** |
| A | Keep the three reporting periods warm | `command-center:warm` queues all three per set read in the last day; test; the three sets were ready in the browser | **Met** |
| **B** | Investigate the 36 s cold paths | Section 10.4: statement-level profile, zero disk reads on repeat, plans, index experiment; the request-path 36 s is gone | **Met** (the 33–38 s remains, as background work, explained) |
| B | Reduce the 222 MB footprint in shared Finance calculations; preserve parity; SQL aggregation instead of loading bills | `summary()`: 226 → 60 MB; 9 parity tests + 123 Finance tests; every list consumer converted | **Met** |
| B | Regression tests | `CollectionsSummaryTest`, the performance tests | **Met** |
| B | Concurrency in a multi-process environment | 4 PHP processes behind a proxy, 1–32 readers, cold stampede, storm, two workers (10.2) | **Met** |
| B | Document hardware, database size, concurrency, p50 and p95; no 100,000-clinic capacity claim | 10.1, 10.2, 10.6 | **Met** — no claim made |
| **C** | Two-table alerts architecture at design level; exact migration files; impact and rollback report; do not execute | pending migration file (rehearsed on MySQL, 7 schema tests), `PHASE-3-ALERTS-MIGRATION-IMPACT-AND-ROLLBACK-REPORT.md`; nothing executed | **Met** |
| **D** | Preserve all 25 records; correct verifier timezone/canonicalization if tests confirm; never rewrite a hash | 12 tests; verifier reads only; 25 rows and head hash unchanged | **Met** |
| D | Verify against all backup copies; read-only integrity report; future continuity procedure; no dev-DB mutation | all 10 backups verified (9 intact with the boundary, pre-wipe history intact as UTC); report and procedure written | **Met** |
| **E** | Complete Company suite; Command Center and Finance suites; role and permission tests; navigation and sidebar; Clinic isolation | section 8 — 3,635 passed, 18,292 assertions, 0 failed (14 min 2 s) | ****Met**** |
| E | Browser walkthrough of all Command Center workflows | section 9A, plus the earlier walkthrough in section 9 | **Met** |
| E | Performance and concurrency tests | section 10 | **Met** |
| E | Responsive at 1920, 1440, 1024, 768, 390, 360 | section 9A: no overflow at any width; three layout fixes | **Met** |
| **F** | Restrictions: no Phase 4; no dev-DB migrations or seeders; no historical audit modification; no Clinic/Dental changes; locked shell untouched; no staging or committing; other sessions' changes preserved; no whole shared files copied | sections 12–13 | **Held** |
| **G** | Report updated with findings, test results, screenshots, performance, alert schema, audit-chain continuity, file inventory; mark CLOSED if everything passes; prepare the Phase 4 readiness handover; do not start Phase 4 | this report; `PHASE-4-READINESS-HANDOVER-COMPANY-PORTAL.md` | **Met** |

**Phase 3 is CLOSED.** Every requirement above is met and evidenced; the limits that remain are stated where they arise (10.6, 14) and none is hidden by the closure. Phase 4 has **not** been started; `PHASE-4-READINESS-HANDOVER-COMPANY-PORTAL.md` lists what it can rely on, what it inherits and what to check first. The whole-suite run before this package was 3,475 passed; the difference is this package's tests and the Platform and isolation suites added to the run.
