# Company Portal — final A–Z completeness audit

13 December 2026. Company side only. The audit itself changed no application code, database, migration or git history. Afterwards, on the owner's yes, findings 2 and part of 3 below were fixed (see "Fixed after the audit").

## Verdicts

**A. Feature completeness: NO (mostly built, not all).** The core Company business (CRM, customer billing, finance, people, payroll) is built and permission-guarded. Some requested functions have no screen or action, and every workflow that leaves the application (WhatsApp, Instagram, mail, online payment) has never run for real.

**B. Handover / production readiness: NO.**
- Code handover of the *current working tree*: **NO**. 134 uncommitted files from ongoing Clinic work (including `routes/web.php`, `config/clinic_dental.php` and 5 new migrations) and 3 commits not pushed.
- Production deployment: **NO**. No server, no backup/restore test, no real external service, no load test.

## What this audit did and did not do

| Done today | Relied on earlier evidence | Not verified |
|---|---|---|
| Tests on the current tree: Company 2,637 passed, CRM + Marketing 568 passed, 0 failed | 10 Dec: 98 screens at desktop and 375 px and 68 popups, layout only | Screen-by-screen search, filters, sorting, pagination, loading and error states |
| 28 Company roles × 164 GET routes on a throwaway copy: 0 server errors | 9 Dec: browser sign-in, 2FA, payroll run, 22 role landings, 5 exports per role | Which dashboard each role lands on (today) |
| 4 weak roles × 274 write routes on the same copy | 9 Dec: MySQL race tests for payment and void | Accessibility, keyboard use |
| Page props scanned for sensitive values; webhooks, limits, schedules read in code | `docs/handover/` reports of 9 Dec | Anything on a real server |

Verdict meaning: **COMPLETE** = screens, backend, permission check and tests exist and the in-app workflow is connected. External delivery is judged separately.

## Master scorecard

Screens/Backend/Tests: ✓ present, ◐ partly, ✗ none found. Permissions "✓" = guarded in today's probe.

| Module | Screens | Backend | Permissions | Workflow | Tests | Verdict | Missing items |
|---|---|---|---|---|---|---|---|
| Dashboard / command centre, KPIs | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | — |
| CRM overview, My workspace, My space | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | — |
| Leads | ✓ | ✓ | ◐ | ✓ | ✓ | COMPLETE | Legacy-role export carries deal values (D6a) |
| Activities, follow-ups, tasks | ✓ | ✓ | ◐ | ✓ | ✓ | COMPLETE | View-only task creation fixed after the audit |
| Lead assignment | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | — |
| Pipeline and deals | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | — |
| Demos | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | Delete rule looser than trials (owner ruling) |
| Trials | ✓ | ✓ | ✓ | ◐ | ✓ | PARTIAL | Setup link goes by WhatsApp only |
| Quotations | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | Real send not verified |
| Sales operations page | ✓ | ✓ | ✓ | NOT VERIFIED | ◐ | NOT VERIFIED | Loads; actions not checked |
| Sales teams, targets | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | — |
| Calendar | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | One company calendar; no separate sales calendar |
| Customers / organizations | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | — |
| Clinic onboarding | ✓ | ✓ | ✓ | ◐ | ✓ | PARTIAL | Invite delivery never run |
| Provisioning lifecycle | ✓ | ✓ | ✓ | ◐ | ✓ | PARTIAL | Needs a worker; partial-failure window (L9) |
| Subscriptions | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | Old duplicate screens still exist |
| Renewals | ✓ | ✓ | ◐ | ◐ | ✓ | PARTIAL | Legacy CRM role can raise renewal bills |
| Branch management | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | Corrected 15 Dec: branches are added and edited inside a customer account; plan limit now enforced there |
| Product / module entitlements | ✓ | ✓ | ✓ | NOT VERIFIED | ◐ | PARTIAL | Enforcement is Clinic-side, not audited |
| Dental and Physio plan management | ◐ | ◐ | ✓ | NOT VERIFIED | ◐ | NOT VERIFIED | No separate screens; part of Packages |
| Add-ons and usage limits | ✓ | ✓ | ✓ | ◐ | ◐ | PARTIAL | Limits enforced in Clinic branch/staff controllers; `CheckLicenseLimit` middleware is unused |
| Finance dashboard | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | — |
| Invoices | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | — |
| Payments and collections | ✓ | ✓ | ✓ | ◐ | ✓ | PARTIAL | Online gateway never run live |
| Receivables / outstanding | ◐ | ✓ | ✓ | ◐ | ✓ | PARTIAL | Ageing buckets exist as a Finance overview card (corrected 15 Dec); "Pending collection" can differ from ledger (L31) |
| Refunds, voids, reconciliation | ◐ | ✓ | ✓ | ◐ | ✓ | PARTIAL | No reconciliation screen; refund/credit-note races not tested |
| Finance reports and exports | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | No direct payments-list export |
| Expenses, vendors, recurring bills | ✓ | ✓ | ✓ | ◐ | ✓ | PARTIAL | **No reject action** for an expense |
| Employees | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | List is not paginated (L27) |
| Attendance and leave | ✓ | ✓ | ◐ | ✓ | ✓ | PARTIAL | Any company login sees company-wide attendance counts; leave screens seen with no data only |
| Payroll (with salary parts, incentives) | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | Trail names only creator and approver |
| Performance, hiring, assets, documents, announcements | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | Goal delete not tested |
| Support | ✓ | ✓ | ◐ | ◐ | ✓ | PARTIAL | SLA escalation never exercised; executive can edit the library (SLA targets fixed after the audit) |
| Notifications | ✓ | ✓ | ✓ | ◐ | ◐ | PARTIAL | Only in-app verified |
| Company WhatsApp, clinic number connections | ✓ | ✓ | ✓ | ✗ live | mocked | BLOCKED | No connected account; real signature never tried |
| Marketing: contacts, segments, campaigns, inbox, automations, Instagram | ✓ | ✓ | ✓ | ◐ | ✓ | PARTIAL | Sending is mocked; ready-made automations are off |
| User management | ◐ | ✓ | ✓ | ◐ | ✓ | PARTIAL | No Users screen; done through Employees; invite mail never live |
| Roles and permissions | ✓ | ✓ | ◐ | ✓ | ✓ | OWNER DECISION | D6a legacy roles |
| Audit log | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | 200 entries per source; no export |
| Company settings | ✓ | ✓ | ◐ | ✓ | ✓ | COMPLETE | Bank details visible to System Administrator |
| Security settings, sign-in, 2FA | ✓ | ✓ | ◐ | ✓ | ✓ | PARTIAL | 2FA is optional for every role, including Master Admin and finance |
| Import / export | ◐ | ◐ | ✓ | ◐ | ✓ | PARTIAL | Imports: leads, marketing contacts. No export for employees, payroll register, audit, tickets |
| Background jobs / schedules | ◐ | ✓ | — | NOT VERIFIED | ◐ | NOT VERIFIED | Never run under a supervisor |
| Reports, search, work, integrations page | ✓ | ✓ | ✓ | ✓ | ✓ | COMPLETE | Integrations page is read-only |

## Role audit

Pages opened out of 164 (200 responses). Everything else answered 403, a redirect, or 404 for a missing record.

| Role | Pages | Main areas |
|---|---|---|
| CEO, Super Admin | 129 | everything |
| Operations Manager | 112 | CRM, marketing, finance, customers, support, part of people |
| Marketing Manager / Executive | 56 / 54 | marketing |
| Sales Manager / CRM Manager | 45 / 37 | CRM, customers |
| Finance Manager / Executive | 36 / 25 | finance, customers |
| Team Leader, Sales Executive, Sales Representative, legacy Operations, Sales, CRM, Support | 31–33 | CRM, customers |
| System Administrator | 31 | people, settings, security, audit |
| HR Manager / Executive | 28 / 22 | people |
| Customer Success Manager / Executive | 27 / 25 | customers, support |
| Support Manager / Executive | 22 / 20 | support, customers |
| No role, Developer, legacy Finance, HR, Marketing | 10 | self-service only |

Master Admin was not part of this probe (covered by the 9–10 Dec walks).

**Direct URL protection:** held for pages. **Write actions:** for a user with no role, 237 of 274 answered 403 and 29 answered 404 (inconclusive: no record). The rest were own-account 2FA actions, rate-limited (429) actions, and payroll transition, which validates input before checking permission (the permission check still runs before any change). Permission on quotation *resend* and onboarding *resend invite* was not verified (rate limit answered first).

**Findings**
1. Legacy **CRM** role maps to `manage-organizations`, so it passes the check for bulk account actions, bulk renew and renewal billing, and may create and import leads. Holders: 0 in the QA copy; production unknown (D6a).
2. `view-tasks` was enough to create a CRM task (`TaskPolicy::create`). **Fixed.**
3. Support Executive holds `manage-support`, so it could change SLA targets (**fixed**) and can still change library articles.
4. A company login with no role can open attendance (company-wide counts) and the work page (a list of 7 employee entries; fields not inspected).
5. Sensitive values reaching the browser: company bank account and IFSC (CEO, Super Admin, System Administrator); base salary (CEO, Super Admin, Finance Manager, HR Manager); MRR/ARR (11 roles, led by finance and sales leadership; the other 4 were not listed by the probe); expected MRR/ARR on deals (CEO, Super Admin, Operations, Sales and CRM Managers). No token, password or secret was found in page data.
6. Exports were not re-probed today.

### Fixed after the audit (13 December, uncommitted)

- Adding a task now needs a permission to do work (leads, customers, support or tasks), not only to see tasks. Of the built-in jobs only Customer Success Executive loses it; follow-ups from a customer's page are unchanged.
- SLA targets now need `manage-support-targets`: CEO, Super Admin, Operations Manager, Customer Success Manager and Support Manager.
- A database that already has these roles needs migration `2026_12_13_150853_grant_support_targets_permission_to_support_managers`. It has not been run on any real database. A fresh install gets the permission from the role seeder.
- Screens were type-checked and their permission flags tested, not opened in a browser.
- Tests after the fixes: Company 2,645 passed, CRM + Marketing 568 passed, 0 failed.

## End-to-end workflows

| Flow | Classification | Note |
|---|---|---|
| A. Lead → follow-up → demo → trial → quotation → deal → payment → provisioning | Implemented, partly verified | Tested and walked earlier; WhatsApp, mail, gateway and worker mocked |
| B. Customer → subscription → renewal → invoice → payment → outstanding | Implemented, partly verified | L31; ageing is a Finance overview card |
| C. Payment → refund/void → ledger → invoice balance → audit | Implemented, partly verified | Refund/credit-note concurrency and gateway refunds not tested |
| D. Employee → attendance → payroll → approval → lock → payment | Implemented and verified (in-app) | Draft → Calculated → Pending approval → Approved → Locked → Paid; preparer cannot approve |
| E. Campaign → conversation → lead handoff → CRM owner | Implemented, partly verified; blocked by integration | Handoff tested; no live message |
| F. Onboarding → plan → branch → entitlement | Partly verified | Branch and limit enforcement are Clinic-side |
| G. Support request → assign → resolve → audit | Implemented, partly verified | Escalation not exercised |
| H. WhatsApp setup → campaign/message | Blocked by external integration | No account connected |

## SaaS architecture and security

- **100,000 clinics: not established.** `docs/architecture/2026-10-02-scale-readiness-report.md` records only laptop runs; a production-class load test is "Not Started". Nothing today changes that.
- Company controllers contain 32 `get()`/`all()` calls (not each reviewed). The employees list is unpaginated.
- Webhooks: payment gateway checks the signature and refuses an unset secret; Meta refuses unsigned requests on staging and production (tests); lead capture is protected by a secret URL token and rate limit. No real provider signature has been received.
- Sign-in and 2FA have rate limiters. No rule requires 2FA.
- Tenant isolation and entitlement enforcement in the Clinic portal were outside this audit.
- Deployment also needs: queue worker on the named queues, scheduler (25 scheduled commands), ClamAV, S3 storage, Redis (`php artisan security:production-check`).

## UI/UX

No layout fault was recorded on 10 December. The Clinic redesign committed since then changes shared theme colours, but no Company page or shared component uses the changed classes (search). Not re-walked today.

High-impact gaps:
- Overlapping screens: `subscriptions`, `usage`, `lifecycle`, `crm/subscriptions`, `crm/renewals` alongside Customer success.
- Expense reject added 15 Dec.
- Unpaginated employee list.
- Label and wording: "Pending collection" (L31), "No value" for hidden values (L1), recovery-code error text (L32).

## Open items and handover safety

| Item | State today |
|---|---|
| D2a time cut-over | Open. Not run |
| D6a legacy role mapping | Open. Not applied |
| D10 production payment repair and migration | Open. Not run |
| Pending Clinic migrations | Grown: 5 new uncommitted migration files on top of the 9 Dec set |
| Shared files | `routes/web.php`, `config/clinic_dental.php` uncommitted |
| Mixed working tree | 134 entries; HEAD `542eced`, 3 commits ahead of GitHub |
| Fresh install on empty MySQL | Fixed 10 Dec (`73c2f07`); **not re-verified** with the newer migrations |
| Real Meta signature, deployment config, backup/restore, worker/scheduler, external services | All unverified |
| Parallel test instability | Not seen in today's parallel Company run |

`company-portal-known-limitations.md` is out of date on L8 (fixed `73c2f07`), L28 and L30 (fixed `2d9d706`).

## Summary lists

1. **Finished:** every row marked COMPLETE above.
2. **Unfinished:** every row marked PARTIAL, MISSING, BLOCKED, NOT VERIFIED or OWNER DECISION.
3. **Missing screens and actions:** reconciliation screen; Users screen; separate Dental/Physio plan screens; exports for employees, payroll register, audit and tickets. Confirm which of these were ever intended.
4. **Missing backend:** a 2FA requirement rule.
5. **Permission and security gaps:** role findings 1–4; optional 2FA.
6. **Workflow gaps:** nothing external has run; trial setup link has one channel; partial provisioning window.
7. **UI/UX gaps:** listed above.
8. **External integration gaps:** WhatsApp, Instagram, payment gateway, mail, queue worker: fakes only.
9. **Production blockers:** no server; no restore test; no live mail/queue/scheduler; webhook not proven; D2a/D10 if production holds old data; no load test.
10. **Code handover blockers:** mixed and uncommitted tree; unpushed commits; fresh install not re-verified.
11. **Owner decisions:** D2a, D6a, D10; require 2FA or not; who may edit the support library; which "missing screens" are wanted; demo delete rule.
12. **Next actions, in order**
    1. Finish or set aside the Clinic work, commit, push, and name one handover commit.
    2. Re-run the fresh-install check on that commit.
    3. Decide D6a; until then assign no legacy role and confirm production has no holder.
    4. Require 2FA for Master Admin and finance roles.
    5. (Done 15 Dec: expense rejection.)
    6. Set up the server, mail, worker, scheduler and the Meta app secret.
    7. Take a backup and restore it once.
    8. Real Meta signature test, then one real message and one test payment.
    9. Apply D2a and D10 only if production holds old data.
    10. Load-test before making any scale claim.
