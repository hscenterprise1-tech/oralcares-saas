# Company Portal — CEO-first A–Z audit

24 December 2026. Everything below was run on a disposable MySQL copy (`oralcares_ceo_qa`, restored from the verified backup of the
development database, then filled with the realistic CRM and people seeders and with workflows run through the real controllers).
The development database was not touched. Nothing is staged or committed.

## Verdict

The CEO experience is **verified and corrected** as far as the QA data reaches. The rest of the portal has a structural check
(every role, every page the role may open) but **not** a person-driven walk of every popup and workflow. The portal is **not** called
production-ready: external delivery, a real server, and the remaining module phases are unverified (section 9).

## 1. CEO — counts

| Measure | Result |
|---|---|
| CEO-reachable GET routes | 172: 124 answered 200, 15 are redirects, 5 are 404 (a record that is not that user's or not that kind), 1 needs query parameters, **27 had no record to open** (WhatsApp-dependent marketing detail pages, documents, import status, sales teams, onboarding). Those 27 are not audited. |
| CEO pages opened in a real browser | 101 distinct pages at 1440 px, 98 at 390 px. 0 script errors, 0 `NaN`/`undefined`/`Invalid Date`, 0 horizontal overflow, 0 stuck loading states. (Two error-state pages show error text on purpose.) Four widths more (1920, 1024, 768, 360) were checked on the changed dashboard. |
| CEO popups | 84 pages, 303 triggers clicked with every write request intercepted (so nothing was saved), **139 overlays opened** (128 on pages, 11 in the shell) and tested for Escape, scrim click, focus into and back out, accessible name, unnamed fields and stuck state; 27 pages re-run after the fixes; Account 360 re-checked (4 dialogs). |
| CEO workflows | 10 of 10 covered, **not all by a person**: see section 4. |
| KPI reconciliation | Every figure on the CEO dashboard was reconciled with independent SQL before and after the workflows (section 3). |

## 2. Defects found and fixed (each with a test or a browser re-check)

| # | Defect | Fix | Evidence |
|---|---|---|---|
| 1 | **Four dashboard tiles opened the wrong list.** "New leads", "Deals won" and "Open pipeline" all opened the Deals page's default queue (new and contacted only, 3 deals) and "Collected this month" opened every payment ever received. | Each tile opens its own filtered list: deals take `created_from/to`, a new `stage_entered_from/to` (with `stage=won`) and the open stages; payments take a new `from/to`. | `DashboardDrillDownTest` (tile figure equals list total), `PaymentsDateRangeTest`; live in the browser: 15 = 15, 2 = 2, 12 = 12, and payments list net ₹5K = tile ₹5K. |
| 2 | **Form fields in ~25 dialogs had no accessible name** (41 instances): `CrmField` only tied its label when the control was its single child, and many forms use a bare `<label>`. | `CrmField` now ties label, description and id to the first real control inside it; the shared `CrmModal` links remaining stray labels to the field that follows. | Popup audit before: 41 unnamed; after: 0 on all 27 re-run pages, and 0 on the 5 CRM dialogs re-checked separately. |
| 3 | Date-picker popovers had no accessible name. | `aria-label="Choose a date"`. | Re-audit. |
| 4 | **Approving an expense was one click with no confirmation** (a financial authority). | A confirmation names the amount, the description and the claimant. | Browser: dialog shown, Escape leaves the expense submitted, confirm gives "Expense … is now Approved". |
| 5 | **"Resend setup link" sent a message to the clinic owner and killed the earlier link on one click.** | Confirmation before sending. | Re-audit shows the immediate write is gone. |
| 6 | Audience builder threw `Cannot read properties of undefined (reading 'map')` when the preview answered without lists. | Defaults for missing lists. | Popup audit no longer reports it. |
| 7 | **The attendance page's summary counted the whole company for every login** (headcount, present, unrecorded) while the list below showed only the reader's own row. A Finance Executive could read the company's headcount and who was in. | The summary is counted over the people the reader may see (themselves and their reports, or everyone with `view-attendance`). | `AttendanceSummaryScopeTest` (3). |
| 8 | **CEO dashboard had no custom period** (the mission lists "date filters and custom periods"). | A Custom range tab with two date pickers; the server validates, compares with the same number of days before, and says why when a range is refused (6 reasons). The fixed periods are unchanged. | `DashboardCustomRangeTest` (12); browser at 360, 390, 768, 1024, 1440 and 1920. |
| 9 | My own change squeezed the Overview intro text into a 50 px column at tablet width (found by looking at the screenshot). | Header stacks until the large breakpoint. | Screenshots at 768 and 360. |

Earlier this day (previous report): trials and quotations N+1 and row caps, leave balances, security review and expenses N+1,
trusted proxies, the 512 MB test limit, and the deployment package.

## 3. CEO dashboard — reconciliation against the source

| Figure | Dashboard | Independent source | Match |
|---|---|---|---|
| Collected this month | ₹5K | commercial payments: 5,000 + 6,800 − 6,800 void | yes |
| Still to collect | ₹6.8K, 1 bill | invoice 1 balance | yes |
| New leads / won / open pipeline | 15 / 2 / 12 deals | leads by status | yes |
| Trials running / expiring in 48 h | 3 / 1 | trials by status and end date | yes |
| Expenses to approve | 1 · ₹28.4K | expenses `pending` | yes; 0 after the CEO rejected it |
| People working | 24 | employees `active` (25 with one invited) | yes |
| Customers paying / monthly revenue | 0 / ₹0 | the 4 customers hold 3-week trial windows, no MRR | yes |
| Profit after payroll and expenses are paid | −₹3.9L, after ₹3.9L paid out | ₹5,000 − (₹380,000 payroll + ₹12,500 expense) | yes |
| Open tickets / solved | 2 / 1 (3 new) | tickets by status | yes |

## 4. The ten workflows

| # | Workflow | How it was exercised | Result |
|---|---|---|---|
| 1 | Lead → … → customer | 7 test files | 100 passed |
| 2 | Customer → branch → contact → subscription → entitlement | 5 test files | 74 passed |
| 3 | Invoice → payment → receipt → outstanding | 6 test files | 80 passed |
| 4 | Expense → approval → report | 3 test files; **and through the real controllers on QA data, plus the approve dialog in the browser** | 63 passed; submitter cannot self-approve (stays submitted), CEO approves, a reject without a reason is refused (422), finance pays; dashboard moved from "1 to approve" to none and profit changed as computed above |
| 5 | Employee → attendance → leave → payroll | `tests/Feature/Company/People`; **and through the real controllers** | 220 passed; December run calculated, submitted, approved by a different person, locked and paid (8 entries, ₹3.8L); the preparer's own approval is refused; a window that ends before it starts is refused; skipping a stage is refused |
| 6 | Support ticket → assignment → escalation → resolution | 2 test files; **and through the real controllers** | 29 passed; opened, assigned, noted, priority raised to urgent, resolved (resolved-by and time recorded). **There is no automatic escalation**: see section 7. |
| 7 | Renewal → quotation → invoice → payment | 3 test files | 34 passed |
| 8 | Operational failure → alert → assignment → resolution | `tests/Feature/Company/CommandCenter` | 188 passed |
| 9 | Approval → approve/reject → audit | Security, Workflow and Administration tests | 103 passed |
| 10 | KPI → source record → drill-down → back | Two new test files; **browser, four tiles reconciled live** | 18 passed |

Workflows 1, 2, 3, 7, 8 and 9 were **not** driven by a person in the browser today; their evidence is the test suites above.

## 5. Other roles

| Check | Result |
|---|---|
| Every Company page crawled as each of the 18 catalogue roles on the same data | 172 routes × 18 roles; **0 server errors, 0 error text**. Page counts, opened and refused, per role are in the table below. |
| Landing page after sign-in, 16 roles in the browser | Each lands on its catalogue home (Finance Executive on Payments, HR on People, Operations on Operations, Support on Support, Sales Executive and Team Leader on My workspace, and so on). |
| Browser page health, 16 roles | **434 page loads at 1440 px** (each role's reachable pages): 0 script errors, 0 bad values, 0 overflow, 0 stuck loading, 0 refused pages among those the crawl said were open. |
| Own, team and company-wide data scope | Leave balances: Finance Executive and Sales Executive 1 row (their own), HR Manager and CEO 25. Attendance records: same split. Attendance summary: fixed (defect 7). Work page: lists staff names only (id and name) for people who can hand out tasks, by design. |
| Clinic-side and retired roles | Unchanged and still covered by `RoleRouteProbeTest` (54 passed in the regression). |
| Super Admin | Has the same permission set as CEO in the catalogue, crawled with 0 errors, not separately swept in the browser. |

Pages opened / refused per role (172 routes; the other roles were crawled before the payroll and ticket data existed, so their opened counts are
up to 3 lower than the CEO's current 124; the CEO's earlier crawl on the same data was 121/0): CEO 121/0 · Super Admin 121/0 · Operations Manager 107/14 · Marketing Manager 54/84 ·
Sales Manager 54/74 · Marketing Executive 53/85 · Team Leader 51/78 · Sales Executive 50/79 · System Administrator 49/90 · CRM Manager 48/80 ·
Finance Manager 48/83 · Customer Success Manager 43/86 · HR Manager 43/96 · Customer Success Executive 42/87 · Finance Executive 39/95 ·
HR Executive 39/100 · Support Manager 37/98 · Support Executive 36/99.

## 6. Modules audited

Command Center; dashboard and the four role homes; CRM (deals, leads, quotations, trials, demos, targets, teams, settings, my workspace);
Customer Success (customers, accounts, account 360, renewals, subscriptions, usage, lifecycle, setup); Marketing (overview, contacts,
audiences, campaigns, automations, templates, inbox, analytics, suppression, settings, Instagram, lead sources); Finance (overview, invoices,
payments, expenses, vendors, revenue, GST); People (employees, attendance, leave, payroll, structure, roles, announcements, assets, hiring,
performance, incentives, working calendar); Support and library; Reports; Audit; Security; Integrations; Notifications ops; Administration
settings; Packages. **Every module has had its pages opened and its popups clicked; module workflows beyond the ten above were not walked.**

## 7. Missing or changed features that need a decision (not invented)

| Topic | Observation | Proposed decision |
|---|---|---|
| Profit: cash or committed | The dashboard's profit counts money **paid out** (payroll and paid expenses). The Expenses page headlines **committed** spend (approved plus paid, ₹3.45L in QA); ₹3.3L approved and unpaid is invisible on the CEO dashboard. | Choose which the CEO sees as "profit", and show the other beside it. |
| Support escalation | There is no automatic escalation. A ticket past its target is shown late and its priority can be raised by hand. | Decide who is told, after how long, and whether anyone is reassigned. |
| "Left" customers tile | The tile opens the renewals page; there is no list of customers who left. | Decide whether a churned list is wanted, and its definition. |
| Immediate actions kept | "Check out", "Taking" a lead, demo Confirm and No-show, ticket Open/Closed, "Add the usual three" leave types write at once. | Say if any of them (No-show, Closed) should confirm. |
| Dashboard weight | The CEO dashboard runs 141 queries and the calendar 107 (not growing per row). | Approve a caching pass on the dashboard figures. |
| Date popover | The calendar popover has no close button (it closes on Escape or on choosing a day). | Accepted as a non-modal popover unless you want a button. |

## 8. Security, performance, database

- **Security:** one data-scope leak found and fixed (defect 7). Own/team/company scope checked on leave, attendance and tasks. No ID in a request changes
  what a page returns (earlier Phase 4 tests, in the regression). Payroll and expense separation of duties executed on real controllers.
- **Performance:** the heaviest pages on QA data are the dashboard (141 queries, 141 KB), calendar (107), CRM home (104), CRM overview (103), Command Center (94);
  none grows per row. Page load times in the iframe harness were 0.8–6 s on a laptop.
- **Database:** during this audit nothing was applied to any shared database; the QA database was dropped. R10 was applied afterwards with the owner's clearance (see `PHASE-4-ROLE-EXPERIENCE-REPORT.md` section 7a).

## 9. Not done, and why

- 27 CEO pages with no data to open; marketing campaign, conversation, automation and contact detail pages need a connected WhatsApp account that does not exist.
- Real external delivery (WhatsApp, email, payment gateway) and a real server.
- A person-driven walk of the other 17 roles' popups and workflows. They got the crawl, the browser page-health sweep and the data-scope checks, not a popup sweep.
- Modules other than the ones listed in section 6 (Phases 5–18 as module builds) — owner decisions are listed in `PHASE-5-READINESS-HANDOVER-COMPANY-PORTAL.md`.
- Visual walk of every screen at all six widths; the six widths were covered on the changed dashboard, and 1440 plus 390 on the others.
- One intermittent test failure (section 10) is unexplained.

## 10. Regression

Same command and file set as the Phase 4 and finalization runs (`vendor/bin/pest --compact tests/Feature/Company tests/Feature/Platform …`, no memory flag), on a frozen tree:

| Run | Result |
|---|---|
| Run 1 | 3,890 passed, **1 failed**: `CompanyDocumentIdentityTest` "draws the rupee sign and the page count in the PDF" (expected `DejaVuSans` inside the quotation PDF). |
| Investigation | The file passes alone (15/15, three times) and the whole CRM group passes (1,594). Nothing this session touches PDF generation. Not reproduced, so the cause is **unknown**; a dompdf font-cache race with another process is suspected but unproven. |
| Run 2 | **3,891 passed (19,348 assertions), 0 failed, 1,150 s.** That is the 3,872 of the finalization run plus 19 new tests (drill-down 2, custom range 12, payments range 2, attendance scope 3). |

The failed run is reported rather than discarded: a test that fails once in 3,891 and cannot be made to fail again is an open item (section 9), not a pass.

TypeScript: 0 errors outside the known 18 in the unused `resources/js/ovs/` baseline. Production front-end build succeeded each time into a scratch folder; the project's `public/build` is unchanged (manifest checksum `0811671db31b`).
