# OralCares Company Portal: audit and production readiness

Date: 5 December 2026. Branch `wip/m0-snapshot-2026-10-22`, commit `aae5397`. Scope: Company (HQ) portal only. The Clinic portal was not audited or changed.

## Verdict

**Not ready for production.** Pages load cleanly, but money figures disagree with each other, a payment typed wrongly cannot be undone, and a role manager can promote themselves. Seven safe corrections are made (section 12), including signing out ex-employees and recording role changes; the money corrections wait for your decision.

## How this was checked

| Label | Meaning |
|---|---|
| **Run** | Reproduced by running it: a probe test (SQLite in memory) or the QA browser |
| **Code** | Read in the source, not executed |
| **Suite** | Covered by the existing automated tests |

- QA copy: the real application against its own SQLite file at `http://qa.localhost:8011`, mail and outside services off. The developer MySQL database was only read.
- No WhatsApp, email or payment message was sent to anyone.
- Another session worked in the same folder during the audit and committed `aae5397`, and later `399b703`. Its edits caused 19 false test failures in the first full run (see section 10).
- Findings describe `aae5397` **before** the fixes in section 12.

### Not checked

Real WhatsApp, email or Instagram delivery; a payment gateway (none exists for company billing); a real phone or tablet; printing; load and performance; backup restore; production server settings; a fresh migration on MySQL; concurrent requests (duplicate risks below are read from the schema); penetration testing. Most create/edit/delete forms were **not** driven by hand; their coverage is the existing test suite.

---

## 1. Module inventory

450 Company routes. In the whole app: 39 jobs, 82 events, 3 listeners, 21 policies, 14 observers, 36 commands, 405 migrations.

| Module | Routes (read / write) | State |
|---|---|---|
| Executive dashboard | 1 / 0 | Implemented; figures wrong (F1, F6, L3) |
| CRM: deals, demos, trials, quotations, targets, teams | 43 / 87 | Implemented; F5, F7, L1, L2 |
| Marketing | 46 / 65 | Implemented; delivery not tested |
| Customers (accounts, setup, renewals, subscriptions) | 11 / 24 | Implemented; L3 |
| Finance (payments, invoices, revenue, GST, expenses, vendors) | 11 / 10 | Implemented; F1 to F4 |
| Support | 3 / 7 | Implemented; no SLA escalation |
| People and HR (including roles) | 23 / 47 | Implemented; S2, S3 |
| My space, work, performance, calendar | 8 / 14 | Implemented |
| Reports | 2 / 0 | Implemented; S5, F1, F5 |
| Admin: packages, settings, security, audit, integrations, clinic WhatsApp, notifications | 9 / 15 (approx.) | Implemented; role changes not audited |
| Workflows | 1 / 0 | Read-only by design |

**Present in code but used by nothing except tests:** `RenewalService`, `CommercialInvoiceService`, `KpiEngineService`, `RevenueAnalyticsService`, `ExecutiveDashboardService`, `WebhookService`, `ApiGatewayService`, `WorkflowEngineService`. `App\Http\Requests\Master\StoreLeadRequest` has no caller. Do not delete without checking tests.

**Duplicates:** four old roles with no permissions (`Developer`, `Finance`, `HR`, `Marketing`) sit beside the 18 catalogue jobs. There is no role called "Company Admin".

## 2. Page-by-page audit (Run)

| Pass | Pages | Widths | Script errors | Error screens | Sideways overflow |
|---|---|---|---|---|---|
| Pages without an ID | 89 | 1440, 768, 375 | 0 | 0 | 0 |
| Detail pages with QA data | 14 | 1440, 375 | 0 | 0 | 0 |

295 page loads, run as master admin. Old addresses redirect correctly (for example `/company/crm/renewals` to `/company/customer-success/renewals`, `/company/crm/leads` to `/company/crm/deals`).

Findings:
- Icon-only controls with no accessible name: WhatsApp and phone buttons on deal cards, some buttons on My Space and the New deal form (P3).
- Dropdowns with no label attached: New deal, audience builder, new employee, marketing settings (P3).
- `/` shows the default Laravel welcome page (P3).

Not opened (no QA record): support ticket, campaign, audience, automation, marketing contact, payroll period, payslip, invoice documents.

## 3. Functional audit

| Area | What was exercised | Result |
|---|---|---|
| New deal | Browser form; services | Works. L1, L2 |
| Quotation, approval, part payments, Won | Services; final payment in browser | Works; invoice raised when paid in full. F1 to F4, L3 |
| Lost deal | Services | Works |
| Demo book and complete; trial create | Services | Works |
| Organisation and subscription on Won | Services and browser | Created once per deal. L2, L3 |
| Role permissions | 104 pages against 20 roles; 87 writes as a user with no role | See section 8 |
| Sign in and sign out | Browser | Works; four features then fail until a reload (W1) |
| Support, renewals, deployment, go-live | **Not walked by hand** | Suite only |
| Everything else | Page load; suite | See sections 2 and 10 |

## 4. Financial reconciliation

### Figures against an independent count of the QA records (Run)

QA data: two customers each paid ₹2,950 in two parts; one open deal valued ₹30,000 at 45%; one lost; five deals in all.

| Figure | Source and formula | Date boundary | Shown | Counted | Verdict |
|---|---|---|---|---|---|
| Collected | `commercial_payments`, net of refunds | `paid_at` in period | ₹5,900 | ₹5,900 | Matches, but see F3 |
| Invoiced | `commercial_invoices.final_amount` | `created_at` | ₹5,900 | ₹5,900 | Matches |
| GST | Invoice tax amounts | Month | ₹900 (CGST 450, SGST 450) | ₹900 | Matches |
| MRR | Stored `mrr` of active, sold (not trial) customer subscriptions | As of now | ₹417 | 2 × 208.33 | Matches |
| ARR | MRR × 12 | As of now | ₹5,000 | 4,999.92 | Matches |
| Open pipeline (Deals) | `expected_arr`, else `expected_mrr` × 12, open stages | As of now | ₹30,000 | ₹30,000 | Matches |
| Weighted pipeline | Value × chance of winning | As of now | ₹13,500 | ₹13,500 | Matches; mislabelled (F6) |
| Won / lost / new | Lead status; new by `created_at` | Won and lost by `updated_at` | 2 / 1 / 5 | 2 / 1 / 5 | Matches today; wrong later (F5) |
| Outstanding | Unpaid **invoices** | As of now | ₹0 | ₹1,475 (before final payment) | **Wrong (F1)** |
| Paying customers | Customer snapshot | As of now | 0 | 2 | **Wrong (L3)** |

Boundaries use the app timezone, Asia/Kolkata. Compact rounding shows ₹1,475 as "₹1K" on Dashboard and Payments but "₹4.4K" style elsewhere (P3).

Not reconciled for lack of data: renewals, expired and cancelled subscriptions, refunds, expenses, salesperson performance, quarterly and annual reports.

### F1 (P0). Money owed is reported as zero (Run)
Payments showed ₹6,800 owed and late in a probe, while Finance overview, Dashboard and Reports showed ₹0. Those three add up unpaid invoices, but an invoice is only raised once a bill is paid in full, so an unpaid bill is invisible. Finance said "Every invoice raised has been settled" while ₹1,475 was past due.
Code: `CompanyDashboardService.php:328`, `FinanceWorkspaceService.php:309`, `CompanyReportService.php:275`. Correct source: `CollectionsService::owed()` and `totals()`.

### F2 (P0). Earlier part payments are never attached to the invoice (Run)
Only the final payment gets the invoice number. A ₹11,800 bill paid ₹7,000 then ₹4,800 shows ₹4,800 paid on the invoice, and a full refund is refused. Finance shows the first part as "Unattributed".
Code: `CommercialLedgerService.php:223`. Re-running `generateInvoice()` also overwrites `issued_at` and `paid_at` (`:179`).

### F3 (P1). Back-dated payments count in the wrong month (Run)
The ledger takes the time of entry, not the payment date (`CommercialLedgerService.php:228`). A payment dated 10 November was counted on 5 December.

### F4 (P0). No guard against double entry or a mistyped amount, and no undo (Run)
The same bank reference was accepted twice. ₹100,000 was accepted on an ₹11,800 bill; no invoice was raised and Payments totals went to −₹98,200. There is no way to void a payment (a refund needs an invoice). An overpaid renewal never applies, and the error is swallowed.
Code: `FinanceController::receivePayment`, quotation `storePayment`, `SubscriptionOrderService.php:219`.

### F5 (P1). "Won this month" means "edited this month" in several places (Run)
A deal won three months ago and edited today counted in the CRM and Reports figures but not in the Dashboard sales tile.
`updated_at`: `CrmMetricsService.php:101`, `CompanyReportService.php:295`, `LeadAutomationService.php:508`. `stage_entered_at`: `CompanyDashboardService.php:467`, `SalesTargetService.php:52`, `GoalProgressService.php:49`.

### F6 (P3). Dashboard calls the weighted pipeline "open pipeline" (Run)
Dashboard ₹14K "open pipeline"; Deals ₹30K "Open pipeline" and ₹14K "Weighted" (`CompanyDashboardService.php:119`).

### F7 (P1, business decision). Targets and incentives use the estimate (Code)
They sum `expected_arr`, a salesperson's estimate, not money billed or collected. Marking an incentive paid stores a date but not the amount.

## 5. Automation inventory

All scheduled entries run on one server and do not overlap. None of the 21 company jobs defines its own retry or failure handling (Code); a failure lands in `failed_jobs` under the queue worker's defaults, is pruned later, and **alerts nobody**. Triggers are from `routes/console.php`; actions are each job's stated purpose. Job bodies were not all inspected, and none was run end to end for this audit.

| When | Automation | Recipient / result |
|---|---|---|
| Every minute | Due campaigns; automation delays | Marketing contacts |
| 10 minutes | Chase uncontacted leads | Owner, managers; task |
| 15 minutes | Attendance reminders and day close | Staff |
| Hourly | Unassigned lead SLA; overdue follow-ups | Staff |
| Hourly | Customer demo reminders (24 h, 2 h); invitation expiry; open-setup snapshots | Customer; Customer Success |
| 00:30 / 01:00 | Expire quotations; rescore leads | Records |
| 01:30, Sunday 04:00 | Backup and restore check (production and staging only) | Operations |
| 01:45 | Subscription lifecycle: expire, draft renewal, reminders | Account owner, in app |
| 01:50 / 02:00 | Fill customer gaps; refresh snapshots | Records |
| 02:30 / 03:30 | Trial usage; tidy cold leads | Records |
| 06:00 to 06:30 | Recurring expenses; people automation | Finance; HR |
| 08:00 to 09:15 | Demo-day messages, stalled deals, trial reminders, rep agenda, win-backs, manager digest, HR reminders | Customer and staff |
| 10:00 | Nudge unanswered quotations | Customer and owner |
| 1st of month | Record MRR | Records |

Gaps:
- No escalation when a support ticket misses its due time.
- No renewal or overdue-payment message **to the customer**. Renewal reminders go to the account owner in the app only, and nowhere if there is no owner.
- No alert on failed jobs.
- Customer demo reminders can total three and are marked sent even when undelivered.
- Staff notifications are in-app only by default.

## 6. Missing features

| Essential | Why |
|---|---|
| Void or correct a recorded payment | A typing mistake is permanent (F4) |
| Duplicate-reference and overpayment guard | F4 |
| Access removal when someone leaves | S2 |
| Alert on failed background jobs | Reminders can stop silently |
| Matching an existing customer before creating a new one | L2 |

| Worth adding after the essentials | Optional |
|---|---|
| Customer renewal and payment reminders | Online payment collection for company billing |
| Support SLA escalation | E-invoicing (ask the accountant whether it applies) |

## 7. Security and database audit

Good (Code, some Run): no route without a login or permission check except 14 public ones; 104 pages × 20 roles gave no server errors; sign-in and 2FA are rate limited; CSRF on everything but signed webhooks; no interpolated SQL found; PDF text is escaped; webhooks verify signatures; public quotation links are signed and throttled; uploads are validated, private and downloaded through a permission check.

### S2 (P0). Resigned and suspended employees stay signed in (Run)
A resigned employee opened `/company/finance` (200); a suspended one opened Payments. The password sign-in refuses them, but an open session or "Keep me signed in" (ticked by default) never rechecks. `CompanyPortalMiddleware.php:19`.

### S3 (P0). Self-promotion to Super Admin, unrecorded (Run)
A System Administrator gave themselves Super Admin and Finance changed from refused to open. No audit row was written. A company role can also be given to a clinic user. `RoleController.php:150`, `CompanyRoleService.php:104`.

### S5 (P1). Reports shows company money to non-finance managers (Code)
One `view-reports` check covers the whole page and export, so Sales, Marketing, Customer Success, Support and HR managers see revenue, MRR, spend and headcount.

### Database
| Gap (Code) | Risk |
|---|---|
| No unique key on `commercial_invoices.company_quotation_id` | Two invoices for one bill |
| No unique payment reference | Double entry |
| No unique rule on subscriptions or subscription orders | Duplicates |
| `commercial_invoices.company_subscription_id` has no foreign key | Orphans |

Deleting a CRM document leaves its file on disk (P3).

## 8. Role and permission matrix (Run)

Pages that opened, by area (pages tested in brackets). Self-service pages (own profile, leave, attendance, calendar, work) open for any staff member.

| Role | Dash (1) | CRM (23) | Mktg (27) | Cust (12) | Finance (8) | Support (2) | People (14) | Reports (2) | Admin (9) | Self (6) |
|---|---|---|---|---|---|---|---|---|---|---|
| Master admin, CEO, Super Admin | 1 | 13 | 26 | 9 | 8 | 2 | 14 | 2 | 9 | 6 |
| Operations Manager | 1 | 13 | 24 | 9 | 8 | 2 | 9 | 2 | 5 | 6 |
| Sales Manager | – | 13 | – | 6 | – | – | 4 | 2 | 2 | 6 |
| CRM Manager | – | 12 | – | 6 | – | – | 4 | – | 2 | 6 |
| Team Leader | – | 13 | – | 6 | – | – | 4 | – | 2 | 6 |
| Sales Executive | – | 12 | – | 6 | – | – | 4 | – | 2 | 6 |
| Marketing Manager | – | – | 26 | – | – | – | 4 | 2 | 1 | 6 |
| Marketing Executive | – | – | 26 | – | – | – | 4 | – | 1 | 6 |
| CS Manager | – | – | – | 9 | – | 2 | 4 | 2 | 1 | 6 |
| CS Executive | – | – | – | 9 | – | 2 | 4 | – | 1 | 6 |
| Support Manager | – | – | – | 5 | – | 2 | 4 | 2 | 1 | 6 |
| Support Executive | – | – | – | 5 | – | 2 | 4 | – | 1 | 6 |
| Finance Manager | – | – | – | 7 | 8 | – | 6 | 2 | 2 | 6 |
| Finance Executive | – | – | – | 5 | 7 | – | 4 | – | 1 | 6 |
| HR Manager | – | – | – | – | – | – | 13 | 2 | 1 | 6 |
| HR Executive | – | – | – | – | – | – | 11 | – | 1 | 6 |
| System Administrator | – | – | – | – | – | – | 10 | 2 | 9 | 6 |
| No role | – | – | – | – | – | – | 4 | – | 1 | 6 |

A cell counts pages that answered 200. Old addresses that redirect are not counted, which is why even the master admin shows 13 of 23 for CRM. Refusals were 403; no request gave a server error. There is no Developer job. Record-level scoping (own deals, own customers) was checked by the suite, not by hand.

## 9. UI and UX

The approved design was left as it is. Dashboard, Finance and Deals were looked at on a 375 px screen and read well. Open items: F6 label, accessible names and labels (section 2), compact rounding, default welcome page at `/`.

## Other workflow and deployment findings

- **W1 (P1, Run).** After signing in, **lead import, contact import, audience preview and quick replies** are refused with "page expired" (419) until the page is reloaded. They read the security token from a tag written when the page first loaded, and signing in changes the token. Proven on the QA copy with the audience preview request: 419 after sign-in, 200 after a reload. `LeadImportModal.tsx:53`, `ContactImportModal.tsx:70`, `Audiences/Builder.tsx:184`, `QuickReplies.tsx:23`.
- **L1 (P1, Run).** A Sales Executive can create a deal already marked Won, with no quotation or payment, and it counts toward their target. `StoreLeadRequest.php:74`. The edit form already refuses this.
- **L2 (P2, Run / Code).** A second deal with the same phone is accepted. Winning always creates a new customer organisation without matching phone, email or GSTIN.
- **L3 (P2, Run).** A newly won customer shows as "Not provisioned", with no account owner, until a scheduled job fixes it (up to an hour for status, until 01:50 for the owner; never without the scheduler). The lines that should do it sit after a `return` and never run. `CustomerProvisioningEngine.php:133` and `:447`.
- **D1 (P1, Run).** Seeding an empty database fails: `PermissionDoesNotExist` in `CompanyRoleCatalogueSeeder`. A second run succeeds.
- **D2 (P1, Code).** `aae5397` changes the app timezone from UTC to Asia/Kolkata without converting stored times. On a server that already has UTC rows, they will read 5½ hours early and month totals can shift. **Update:** during this audit another session committed a one-time converter, `php artisan data:convert-times-to-ist` (`399b703`; a dry run unless `--apply`). It was not reviewed or run as part of this audit.
- **D3 (Code).** Production needs the scheduler and a queue worker running; three migrations dated 2026-12-05 must be run.

## 10. Test execution report

### Before any fix (Run)

Full suite on `aae5397`, 5 December 2026, 18:02 to 18:20, `php -d memory_limit=2G vendor/bin/pest`:

| Passed | Failed | Skipped | Assertions | Time |
|---|---|---|---|---|
| 5,130 | 0 | 9 | 31,738 | 18 min |

- Another session began writing uncommitted time-conversion changes (D2) between 18:16 and 18:19, so the last tests of this run may have loaded some of those edited files. None failed.
- Skipped: 7 old `/master` route tests (the file skips itself because the routes moved to `/company`), 1 patient search test, and 1 virus-scan test that needs a ClamAV server. **Virus scanning against a real scanner is therefore unverified.**
- A first full run reported 19 failures, all in document tests. Two of the files under test were edited by another session while it ran; the five affected files then passed together (53 tests). A second attempt stopped on a 512 MB memory limit and is not counted.

### After the fixes (Run)

Full suite on `399b703` plus the fixes, in 8 parallel processes (about 5 minutes):

| Run | Passed | Failed | Skipped |
|---|---|---|---|
| First | 5,143 | 3 | 9 |
| Final | 5,145 | 1 | 9 |

- First run: all 3 failures came from S2. Two renewal-page tests allow a fixed number of database queries; the new employment check adds exactly one (27 against 26), which does not grow with the data, so the limit was raised to 27. One attendance test expected a resigned employee to open the page (200); S2 now sends them to sign-in, so that case became its own test, still checking that no attendance is recorded. **These are changed expectations; please confirm you accept them.**
- Final run: the one failure is `Clinic/Security/AuditTrailIntegrityTest`. It requires the text `abc` to be absent from a log record that holds a random hex fingerprint, so it can fail by chance. It passed in the first run and in 3 of 3 reruns alone. It is a Clinic test and was not changed.

### Front-end and browser

| Check | Result |
|---|---|
| TypeScript (`tsc --noEmit`) | **Fails**: 18 errors in 3 files (`ovs/calendar/scheduler.tsx`, `ovs/patterns/odontogram.tsx`, `ovs/patterns/prescription-builder.tsx`). No import of them from the rest of the app was found (P3) |
| Automated browser tests | **None exist.** `playwright` is installed but no file imports it |
| Manual browser pass | See section 2 |
| Real WhatsApp, email, Instagram, payment | Not run |

## 11. Correction plan

| # | Priority | Fix | Needs your approval | Status |
|---|---|---|---|---|
| S2 | P0 | Sign out an employee whose access has ended | No | **Done** |
| S3a | P0 | Record every role grant and removal; refuse company roles for clinic users | No | **Done** |
| S3b | P0 | Decide who may grant Super Admin and CEO, and block self-grant | **Yes** | **Done 6 Dec** (section 15) |
| F1 | P0 | Dashboard, Finance and Reports take "owed" from the same place as Payments | **Yes** | **Done 6 Dec** (section 15) |
| F2 | P0 | Attach all part payments to the invoice, and repair existing rows | **Yes** (data change) | **Code done 6 Dec**; old rows await approval (section 15) |
| F4 | P0 | Refuse duplicate reference and overpayment; add "void payment" with reason | **Yes** | **Done 6 Dec** (section 15) |
| D1 | P1 | Make the seeder work on an empty database | No | **Done** |
| L1 | P1 | A new deal cannot start as Won | No | **Done** |
| W1 | P1 | Imports, audience preview and quick replies use the current security token | No | **Done** |
| F3 | P1 | Ledger uses the payment date | **Yes** | **Done 6 Dec** (section 15) |
| F5 | P1 | One definition of "won in a period" (`stage_entered_at` suggested) | **Yes** | **Done 6 Dec** (section 15) |
| F7 | P1 | Targets and incentives basis; store the amount paid | **Yes** | **Basis done** (section 16); amount paid still not stored |
| S5 | P1 | Show report sections only to those allowed that data | **Yes** | **Reports done** (section 16); customer list values open |
| D2 | P1 | Timezone conversion | **Yes** (data change) | Dry run only (section 16); **do not apply** |
| L3 | P2 | Complete the new customer record when the deal is won | No | **Done** |
| DB | P2 | Unique keys and foreign key (needs a duplicate check first) | **Yes** (migration) | Waiting |
| L2 | P2 | Offer the existing customer before creating another | **Yes** | Waiting |
| Auto | P2 | Failed-job alert, SLA escalation, customer reminders | **Yes** (sends messages) | Waiting |
| F6, a11y, rounding, `/` | P3 | Labels and polish | No | F6 done |
| Online payments, e-invoicing | P4 | Later | – | – |

## 12. Implemented fixes

Seven safe corrections. All are **uncommitted**; no migration, no data change, no money rule changed. Each new test was run first and failed for the reported reason (W1 and F6 have no automated test).

| ID | What changed | Files | Evidence |
|---|---|---|---|
| S2 | A company user whose employment is resigned, suspended or inactive is signed out at their next page | `CompanyPortalMiddleware.php`; `EndedStaffAccessTest.php` (new) | 4 tests. Browser: staff suspended while signed in, next click landed on sign-in; signing in again said "Your employee account is not active." DB status checked |
| S3a | Every company role grant and removal is recorded (who, to whom, which role); company roles are refused for clinic users | `CompanyRoleService.php`, `RoleController.php`; `StructureAndRolesTest.php` | 2 new tests; 78 role and onboarding tests. Browser: role assigned on the Roles page. DB: one `company.role_assigned` row with actor, subject and role |
| D1 | Seeding an empty database works the first time | `CompanyRoleCatalogueSeeder.php`; `CompanyRoleCatalogueSeederTest.php` (new) | 1 test. New empty SQLite file: `migrate` and `db:seed` both exit 0; 31 roles, 162 permissions |
| L1 | A new deal cannot be created as Won | `StoreLeadRequest.php`; `LeadControllerTest.php` | 62 deal tests. Running app: request refused (422) with the message |
| L3 | A newly won customer gets its account owner and status in the same step | `CustomerProvisioningEngine.php` (one line); `CustomerProvisioningFoundationTest.php` | 9 provisioning tests. QA: new sale had owner and computed status; Dashboard showed 1 paying |
| W1 | Imports, audience preview and quick replies send the current security token | `resources/js/lib/xsrf.ts` (new), `LeadImportModal.tsx`, `ContactImportModal.tsx`, `Audiences/Builder.tsx`, `QuickReplies.tsx`, `notificationApi.ts` | Build passed; no new type errors. Browser: signed in without reload, audience preview answered 200 (before: 419). Imports and quick replies use the same function but were **not** clicked through |
| F6 | Dashboard says "weighted pipeline" | `CompanyDashboardService.php` | Browser |

Notes:
- S2: the person lands on the sign-in page without a message, because the approved sign-in page was not changed. Master admin accounts are not affected, by design.
- S3a: removal stays allowed for any account, so a wrong grant can be undone. The `crm:assign-role` console command is not recorded. No Company screen lists these entries yet; Reports only counts them.
- L3: customers sold before this fix are completed by the existing nightly jobs.
- S2 also changed `DailyCheckInTest.php` and `RenewalWorkspaceRebuildTest.php` (see section 10).
- `.claude/launch.json` holds a `qa-audit` entry added by another session; it is not part of these fixes.

## 13. Remaining known issues

**Waiting for your decision** (see section 11): F1, F2, F4, S3b (all P0); F3, F5, F7, S5 (P1); database unique keys, L2, automation alerts and customer reminders (P2).

**Open, no decision needed, not done:**
- Accessible names and labels (section 2), compact money rounding, default welcome page at `/` (P3).
- 18 type errors in three unused files; 7 obsolete `/master` tests that skip themselves (P3).
- The notification API checks sign-in only, not employment, so an open tab of a former employee can still read their own notifications until they open a portal page (Code).
- Four old roles with no permissions remain beside the current jobs.

**Not verified:** real WhatsApp, email, Instagram and payment; the virus scanner; a fresh migration and seed on MySQL; backup restore; load; simultaneous requests; a real phone; printing; production server settings. Support, renewals, deployment and go-live were not walked by hand. There are no automated browser tests.

## 14. Production readiness

**Not ready.** The seven fixes remove an access hole, an unrecorded change and several broken behaviours, but the money problems remain: owed amounts can read ₹0 (F1), part payments are lost from invoices (F2), a mistyped payment cannot be undone (F4), and a role manager can still give themselves Super Admin, now recorded but not blocked (S3b). Passing tests do not change this.

Before a first real deployment:
1. Decide and fix F1, F2, F4 and S3b, then repeat the reconciliation in section 4.
2. Back up the database; deploy; `php artisan migrate --force`; run `php artisan data:convert-times-to-ist` (a dry run), then with `--apply` in maintenance mode, if the server already holds records saved before `aae5397`; `php artisan cs:snapshots:refresh`.
3. Have the scheduler and a queue worker running, with someone watching failed jobs.
4. Send one real WhatsApp, email and invoice to your own number and address.

## 15. P0 blocker resolution (6 December 2026)

Sections 3, 4, 13 and 14 above describe 5 December. This section supersedes them for S3b, F1 to F5. Nothing is committed or pushed. No existing financial data was changed.

### Completed, with evidence

| # | What changed | Evidence |
|---|---|---|
| F1 | Dashboard, Finance, Reports and Payments add up one list, `CollectionsService::outstanding()` | `PaymentIntegrityTest` checks all five figures in every scenario. QA browser: ₹2,950 on Payments, Finance and Reports, shown as ₹3K on Dashboard |
| F2 | Every part payment is put on the invoice when it is raised | Two and three part tests; refund of a part-paid bill |
| F3 | The ledger uses the payment date; future dates are refused | Backdated and future-date tests |
| F4 | One writer (`PaymentRecorder`): duplicate reference, overpayment and repeated-form protection; void with reason; settled payments cannot be edited or deleted; payment and void audited with actor | `PaymentIntegrityTest`, `SubscriptionOrderTest`. QA browser: overpayment and duplicate refused, part payment recorded, void applied |
| S3b | Only a master admin gives or removes Super Admin and CEO; nobody else can give themselves a role; refusals are audited; applies to the Roles page and new-employee form | `StructureAndRolesTest` (direct requests answer 403). Not walked in a browser with a non-master account |
| F5 | "Won/lost in a period" uses the stage date (falls back to last edit when there is none) | `CompanyDashboardTest` |

Full suite on 6 December: 5,236 passed, 9 skipped, 0 failed. TypeScript errors: only the 18 in unused `ovs/` files.

### Business rules that changed

- An amount larger than the balance is now refused (before: accepted and flagged). A payment-gateway callback is still booked whatever the amount, because that money has moved.
- A bank reference can be used by one live payment only, across all bills. One transfer covering two bills needs two distinct references.
- A void is for entry errors. It is refused for gateway money and once the invoice has a refund or credit note. It needs the refund permission.
- Voiding reopens the invoice (same number). A renewal or won deal that the payment had already triggered is **not** rolled back; the bill shows as owed again.
- A renewal that was overpaid now applies.
- Finance receivables no longer count draft invoices, matching Dashboard and Reports.
- A voided payment leaves the original ledger row and adds a cancelling row dated the day of the void.
- Two old test expectations changed to match: overpayment accepted, and editing a settled payment's reference.

### Before this runs on any database

`php artisan migrate` is required: `2026_12_06_001543_add_void_and_idempotency_columns_to_payments_table` (adds nullable columns only). Without it, Payments fails and payments cannot be recorded. It has not been run on the developer database, which also has three earlier pending migrations.

### Data repair preview (nothing applied)

Command: `php artisan finance:attribute-payments` (report only; `--apply` moves rows; `--rollback=<file>` reverses).

- **Developer database:** 0 payments, 0 affected records. Production was not accessed.
- **QA copy, as an example:** 2 rows, ₹3,245 proposed (₹1,770 to INV-2627-00001, paid on invoice ₹1,180 to ₹2,950; ₹1,475 to INV-2627-00002, ₹1,475 to ₹2,950). 0 unidentified, 0 ambiguous, 0 duplicate references, 0 overpaid bills.
- **Mapping rule:** the payment names its quotation and that quotation has exactly one invoice. Nothing else is moved. Amounts, dates and references are never changed.
- **Risks:** old rows keep their entry date (F3 is not applied backwards); existing duplicate references and overpayments are only listed and need a person; rows with no quotation stay unattributed.
- **Rollback:** the ids moved are written to `storage/app/private/finance-repairs/`; take a database backup first.

Run the preview on the live database and approve its output before `--apply`.

### Pending

| # | Waiting on |
|---|---|
| F7 | Whether targets and incentives use estimate, invoiced or collected |
| S5 | Which permission opens each report section |
| D2 | Approval to convert stored times |
| DB | Unique invoice per quotation and subscription foreign key, after a duplicate check on live data |
| L2 | How to match an existing customer |
| Auto | Approval to send alerts and reminders |
| P3 | Accessible names, compact money rounding, `/` page, 18 type errors in unused files |

### Failed or unverified

- **Simultaneous payments on MySQL (scenario 12) not run.** `tests/Concurrency/PaymentRaceTest.php` is written, but the isolated test database cannot be migrated: MySQL error 1419 (triggers need `log_bin_trust_function_creators` on the 3307 server). The run failed on a missing table. The row lock and unique keys are therefore unproven under real concurrency. The same setting may affect a production deployment.
- Real payment gateway, WhatsApp, email; fresh MySQL migrate; backup restore; load; production settings.

### Remaining production risks

The Company Portal is **not** declared production-ready: concurrency is unproven, the new migration and the data repair have not run on real data, F7, S5, D2 and the P2 items are open, and no external integration has been exercised.

### Development database migrated (6 December 2026)

Supersedes "Before this runs on any database" for the development database only (`oralcares_saas`, 127.0.0.1:3307, `APP_ENV=local`). Staging and production were not touched.

- **Backup:** `storage/app/private/db-backups/oralcares_saas-before-migrate-20261206-011218.sql` (29,757,043 bytes, SHA-256 `97072c5e7936c7e468f6a8c2032cfc4ff66f3d8b41fe8b627f72645dc6a97bbb`, git-ignored). Restored into a temporary database: 327 tables, 2 triggers and 314,061 rows' per-table counts matched; the temporary copy was then removed.
- **Applied:** `2026_12_05_100000_add_office_hours_and_auto_attendance`, `2026_12_05_113748_backfill_marketing_campaign_organization_id`, `2026_12_05_134146_file_ownerless_marketing_records_under_company`, `2026_12_06_001543_add_void_and_idempotency_columns_to_payments_table`.
- **Result:** one new empty table (`company_office_hours`), the new columns and keys, four rows in `migrations`. No other table's row count changed. The two marketing backfills had no rows to update.
- **For production:** the two marketing migrations change existing rows wherever `organization_id` is empty, and their `down()` restores nothing. `--pretend` does not show the five updates of the second one. Count those rows and back up first. The payments migration adds unique keys on new, empty columns, so existing duplicates cannot block it.
- **MySQL error 1419** affected only the restricted concurrency-test account. A production migration account needs the right to create triggers.

## 16. Continuation, 6 December 2026 (concurrency, F7, S5, D2)

Nothing committed or pushed. No migration was run on the development database, staging or production. No historical financial record was changed. This section supersedes earlier statements about concurrency, F7, S5 and D2.

### MySQL concurrency: demonstrated for the Finance payment route

**Error 1419** came from the restricted test account creating two triggers while binary logging is on (`log_bin=1`, `log_bin_trust_function_creators=0`). No server setting and no grant was changed. The minimum needed is a one-time administrative load of the schema (no data) and the `migrations` rows from the development database into `oralcares_concurrency_test`; tests then run as `oralcares_ct`, which holds rights on that database only. This must be repeated when migrations are added. The development database was only read.

`tests/Concurrency/PaymentRaceTest.php`: real HTTP requests in separate PHP processes, each on its own MySQL connection, held on the bill's row lock until the server showed every one blocked, then released.

| Case | Result |
|---|---|
| One form sent three times | 1 payment, 1 invoice |
| One bank reference entered three times | 1 recorded, 2 refused |
| No reference, three times | 1 recorded, 2 "Nothing is owed" |
| Two different ₹7,000 payments on ₹11,800 | 1 recorded, 1 "Only ₹4,800.00 is still owed" |
| ₹5,000 and ₹6,800 together | both recorded, 1 invoice, ledger ₹11,800 |
| One reference sent to two bills | 1 recorded, 1 refused |

Five consecutive runs: 6 passed, 26 assertions each, no other test process and no database error. Earlier runs failed while the Clinic session was using the same test database at the same time; only one session may use it at once.

Not raced: the subscription-bill payment route, the quotation payment route, void against payment. All use `PaymentRecorder`, but that is not a demonstration. The lock was not removed to watch these tests fail.

### F7: four money figures, one basis for targets

`App\Services\Finance\RevenueMetrics`:

- **Booked ARR:** yearly value of deals moved to Won in the window (`expected_arr`, else 12 × `expected_mrr`).
- **Invoiced:** invoices issued in the window; draft, cancelled and void excluded.
- **Collected:** ledger money in the window, net of refunds and voids.
- **Outstanding:** owed today.

Targets, incentives and the sales goal use **Booked ARR**, and the screens say so. This keeps the existing basis. Behaviour changes: a deal priced only by the month now counts (it counted as zero before); invoiced totals no longer include draft, cancelled or void invoices, and Reports dates them by issue date.

Fixed while doing it, and introduced by the earlier void work: a voided payment still counted as money received on the invoice list; the account page summed voids and refunds as collections and only over its latest 25 rows; the calendar labelled a void "Payment received".

**Open (your decision):** whether incentives should instead be earned on collected money, and storing the amount paid (needs a new column).

### S5: report sections follow module permissions

`view-reports` opens the page; each section also needs its module's permission, on screen and in the CSV. Sections a reader may not see are not computed.

| Section | Permission |
|---|---|
| Revenue (incl. MRR, ARR) | `view-finance` |
| Spend | `view-expenses` |
| People | `view-employees` |
| Pipeline, conversion, lead sources, sales team | `view-crm` |
| Customers | `view-organizations` or `view-subscriptions` |
| Renewals | `view-renewals` or `view-subscriptions` |
| Add-ons, utilization | `view-subscriptions` |
| Support / messaging / audit | `view-support` / `view-marketing` / `view-audit-logs` |

Money inside renewals and add-ons also needs `view-finance`. Tested by role: finance, GST, vendor, payroll and incentive addresses refuse the non-finance roles listed in `ReportSectionAccessTest`.

**Still open (your decision):** the Customers list and its CSV export show each account's monthly and yearly value to anyone with `view-organizations`, which includes support, sales and CS roles (`CustomerSuccess/AccountController.php`).

### D2: dry run only, do not apply

`php artisan data:convert-times-to-ist` (no `--apply`) on the development database:

- 626,219 values in 49 columns would move by +5:30; none "stay"; no unrecognised column with data. About 624,000 are geography reference timestamps.
- The command then **refused**: `login_histories` holds rows already in India time.
- Examples: login 1, `2026-12-02 14:13:13` → `19:43:13`; login 4, `2026-12-06 01:21:54` → `06:51:54`. Login 4 was written in India time, so that move would be wrong.
- No unique index includes a date-time column.

**Duplicate risk (serious):** a second run is blocked by an audit entry, but the guard against rows already in India time only detects `created_at` values later than the current UTC time, that is, written in the last 5½ hours. Older India-time rows pass and are moved a second time. On this database the refusal will disappear by itself a few hours after the last such write. Before any use the command needs an explicit cut-over time and must move only rows written before it.

**Rollback:** the command has no reverse. Subtracting 5:30 is not safe for the mixed columns or for rows written afterwards. The rollback is a database backup taken in maintenance mode, with queue workers and the scheduler stopped, restored in full.

Production was not inspected, so affected counts there are unknown.

### Browser verification (development app)

With the existing signed-in session (master admin): Payments, Dashboard, Finance and Reports render with zero data; a fresh load of Payments returned 200 for its requests; the new "Booked ARR" report line shows. Screenshots are in the session transcript only.

**Not done:** partial payment, duplicate reference, overpayment, void and balance agreement on the development app. It has no packages, leads or bills, so this creates permanent records (a payment cannot be deleted) and waits for approval. These were walked earlier in the disposable QA copy and are covered by `PaymentIntegrityTest`. A restricted role's report view was not checked in the browser.

### Tests

- Full suite: 5,307 passed, 3 failed, 9 skipped. The 3 failures are Clinic tests (`StaffQueryScaleTest`, `FrontDeskTest`, `DoctorTodayTest`) over reception and clinical files the concurrent Clinic session was changing.
- Company tests alone: 2,427 passed.
- MySQL payment races: 6 passed, five times.
- `npm run build` succeeded. `tsc`: 18 errors, all in three unused files under `resources/js/ovs/`.

Tests changed because the requirement changed: two report tests now grant the module permissions as well as `view-reports`.

### Files changed in this continuation (Company)

- `app/Services/Finance/RevenueMetrics.php` (new)
- `app/Services/Reporting/CompanyReportService.php`, `app/Http/Controllers/Company/Operations/ReportController.php`
- `app/Models/Lead.php`, `app/Models/CommercialInvoice.php`
- `app/Services/CRM/SalesTargetService.php`, `app/Services/CRM/LeadAutomationService.php`, `app/Services/People/GoalProgressService.php`
- `app/Services/Dashboard/CompanyDashboardService.php`, `app/Services/FinanceWorkspaceService.php`, `app/Services/Lifecycle/AccountLifecycleService.php`, `app/Services/Calendar/BusinessCalendarEvents.php`
- `resources/js/pages/Company/Operations/ReportsWorkspace.tsx`, `Company/Crm/Targets/Index.tsx`, `Company/Dashboard.tsx`
- `tests/Concurrency/PaymentRaceTest.php`, `tests/Concurrency/Support/Race.php`
- `tests/Feature/Company/Finance/RevenueMetricsTest.php`, `Operations/ReportSectionAccessTest.php` (new); `Operations/CustomerOperationsTest.php`, `Operations/ExpandedReportsTest.php`

Earlier uncommitted Company work is listed in sections 12 and 15. `routes/web.php` holds both Company and Clinic edits and must be split by hunk when committing.

**Not Company, leave to the Clinic session:** everything under `Clinic`/`ClinicPortal` paths, the reception, appointment, queue, onboarding and clinical services, `ClinicQueueItem`, `ClinicRoom`, the middleware and security config changes for clinics, `tests/Concurrency/BranchRaceTest.php`, `database/migrations/2026_12_06_014547_add_optional_floors_to_rooms_and_doctors.php` (not run by this audit) and `docs/audit/clinic-dental-audit-2026-12-05.md`.

### Readiness

**Not production-ready.** Open: payment walk-through on a real application database, new migration and payment attribution repair on real data, D2 (command needs a cut-over rule), customer value visibility, incentive amount paid, database keys for invoices and subscriptions, L2, alerts and reminders, and every external integration.

## 17. Payment walk-through on the development application (6 December 2026)

Approved by the owner. Development only: `APP_ENV=local`, database `oralcares_saas` on 127.0.0.1:3307, signed in as the master admin in the in-app browser. Backup taken first: `C:\Projects\oralcares-backups\oralcares_saas-2026-12-06-before-payment-walk.sql` (29.8 MB, 328 tables, "Dump completed" footer). The Clinic session had no test run on the shared database during the walk.

### Records created (permanent)

| Record | ID | Identifier |
|---|---|---|
| Package (`company_plans`) | 1 | QA TEST PACKAGE, ₹10,000 a year |
| Deal (`leads`) | 1 | QA PAYMENT TEST - DO NOT CONTACT, company QA PAYMENT WALKTHROUGH, phone 0000000000, no email |
| Quotation | 1 | QT-2026-0001, ₹10,000 + ₹1,800 tax = ₹11,800, approved internally |
| Payment 1 | 1 | ₹5,000 UPI, ref QA-TEST-UTR-0001, receipt RCPT-2026-0001 |
| Payment 2 | 2 | ₹6,800 UPI, ref QA-TEST-UTR-0002, receipt RCPT-2026-0002, then voided |
| Void entry (`commercial_payments`) | 3 | reverses 2, reason "QA test: payment entered to check that voiding returns the amount to outstanding" |
| Invoice | 1 | INV-2627-00001, ₹11,800, status Issued |
| Clinic provisioning run | 1 | `lead:1`, status queued, never run |
| Queued job | 2 | ProvisionClinicFromDeal, never run |

### Results

| Step | Outcome |
|---|---|
| Partial payment ₹5,000 | Recorded. To collect ₹6,800, received ₹5,000. |
| Same reference again (lower case) | Rejected: "That payment reference has already been recorded." Nothing saved. |
| Overpayment ₹7,000 on ₹6,800 owed | Rejected: "Only ₹6,800.00 is still owed on this bill." Nothing saved. |
| Amount above 99,999,999 (typing slip) | Rejected by validation. Nothing saved. |
| Remaining ₹6,800 | Recorded. Bill settled, invoice INV-2627-00001 raised, deal moved to Won. |
| Void with no reason | Button disabled until a reason is typed. |
| Void with reason | Payment 2 voided; a void row reverses it; payment row kept. |

### Figures

| Page | Fully paid | After the void |
|---|---|---|
| Payments | to collect ₹0, received ₹11,800 | to collect ₹6,800, received ₹5,000 |
| Dashboard | collected ₹12K, to collect ₹0 | collected ₹5K, to collect ₹7K |
| Finance overview | money in ₹11,800, nothing outstanding | money in ₹5,000, receivables ₹6,800 |
| Reports | collected ₹11,800, outstanding ₹0 | collected ₹5,000, outstanding ₹6,800 |
| Commercials / quotation page | settled ₹11,800 | Part paid 42%, settled ₹5,000, outstanding ₹6,800 |
| Invoices header | ₹11,800 / ₹11,800 / ₹0 | ₹11,800 / **₹0 / ₹0 before the fix**, ₹11,800 / ₹5,000 / ₹6,800 after |

Invoiced ₹11,800 and Booked ARR ₹10,000 stayed constant and separate. There is no customer account page, because provisioning never ran.

### Defect found and fixed

The Invoices page header counted "Collected revenue" as the full amount of fully paid invoices and "Pending collection" as overdue invoices only. After a void, ₹5,000 was collected and ₹6,800 owed, and the page showed ₹0 and ₹0. It now uses `RevenueMetrics::collectedToDate()` and `outstanding()`. Files: `app/Services/Finance/RevenueMetrics.php`, `app/Services/FinanceWorkspaceService.php`, `resources/js/pages/Company/Finance/InvoicesWorkspace.tsx`, test added to `tests/Feature/Company/Finance/RevenueMetricsTest.php` (7 passed). Frontend rebuilt; no type errors outside the unused `resources/js/ovs/` folder.

### Behaviour to decide on

1. The deal stays Won, with provisioning queued, after a payment is voided and money is owed again.
2. Paying a quotation in full wins the deal and queues clinic provisioning without a staff step. It stops at "no owner email", so nothing is invited, but the queued job should not be run on this database.
3. A deal cannot be created without a phone number (existing rule), so the test deal carries 0000000000, which cannot be dialled. No WhatsApp account exists on this database.
4. A draft quotation can be approved through the approve endpoint without being sent; the screen offers no Approve button for a draft. That avoided the send step, which delivers externally.

### External activity

None observed: 0 WhatsApp messages, no connected WhatsApp account, mail driver is `log`, no gateway keys in `.env`, no queue worker running. One in-app notification ("Lead needs an owner") went to the admin. The welcome-message job queued by the deal (it needs a phone) was cleared before any worker could run it.

### Retention

Keep all of the above for evidence. Payments, receipts and invoice cannot be deleted. The package can be removed in the app (no subscribers). Deal 1 and quotation 1 can be archived through the supported screens. The queued provisioning run and job were cancelled afterwards (see below).

### Provisioning run 1 cancelled (6 December 2026)

There was no way to cancel a run, so one was added: `ProvisioningRunStatus::Cancelled`, `ClinicProvisioning::cancel()` (queued runs only, one atomic statement, repeat is harmless), `clinic:provisioning-runs --cancel=ID`, and `ProvisionClinicFromDeal::handle()` now returns at once for a cancelled run. Winning the deal again does not revive it. Run 1 is `cancelled`, job 2 was removed with `queue:clear --queue=provisioning` (it was the only job), no clinic or organization was created, no failed jobs, no messages. Payments, void entry, invoice and quotation are unchanged. Tests: `tests/Feature/Company/Lifecycle/ProvisioningCancelTest.php` (9 cases); Company folder 2,436 passed.
