# Company Portal — final acceptance report (progress, 15 December 2026)

Status words: **COMPLETE AND VERIFIED** · **IMPLEMENTED, NOT FULLY VERIFIED** · **PARTIAL** · **MISSING** · **BLOCKED** · **OWNER APPROVAL REQUIRED**.

This is a progress report, not a sign-off. One working session covered the highest-risk defects. The twelve-phase programme (every page at three widths, every role through the real login form, every setting, a restore test, a load test) is **not finished**; section 19 lists the exact next steps.

## Two verdicts

**A. Company feature completeness: PARTIAL.** The core business (CRM, customer account, billing, finance, people, payroll, support) exists, is permission-guarded and is covered by tests. Items still open are in sections 11, 14 and 15. I cannot call it complete because settings, exports and the screen-by-screen behaviour were not verified.

**B. Production deployment readiness: BLOCKED.** No server exists, no backup has been restored, no external service has run for real, no load test exists, and the working tree still holds uncommitted Clinic work. Nothing here was run against production.

## 1. Module inventory — IMPLEMENTED, NOT FULLY VERIFIED

The full 47-row scorecard is in `company-portal-final-a-to-z-completeness-audit.md`. Two of its "missing" rows were wrong and are corrected today:

| Audit said | Evidence | Now |
|---|---|---|
| No receivables ageing | `FinanceWorkspaceService::ageingPayload()` buckets every open debt (current, 1–30, 31–60, 61–90, over 90, undated); shown on Finance overview; tested | **COMPLETE AND VERIFIED** (a card on Finance overview, not a separate screen) |
| No Company branch screen | Clinics and branches are added and edited inside a customer account (`accounts/{organization}/clinics/{clinic}/branches`); tested in `AccountStructureTest` | **COMPLETE AND VERIFIED**, and now limit-checked (section 12) |

Still without a Company screen or action: reconciliation screen, a separate Users screen, separate Dental/Physio plan screens (plans carry the specialty), exports for employees / payroll register / audit / tickets. Whether these are required is an owner decision (section 15).

## 2. Pages and routes — IMPLEMENTED, NOT FULLY VERIFIED

164 Company GET routes and 274 write routes (13 Dec count). Page folders: Account 3, Admin 3, Administration 2, Calendar 10, Crm 48, CustomerSuccess 17, Finance 9, Integrations 2, Lifecycle 6, Marketing 44, Operations 6, People 27, Security 2, Workflow 1. Per-route listing: `company-portal-page-inventory.md`.

## 3. UI/UX — IMPLEMENTED, NOT FULLY VERIFIED

Not re-walked in a browser in this session. Last walk: 10 Dec, 98 screens at desktop and 375 px, 68 popups (layout only). Not covered anywhere: search, filter, sort, pagination, loading and error states, accessibility, tablet width. Changed screens today were type-checked only: Expenses (Reject popup), My Space, Support, My Work.

## 4. Roles and login — PARTIAL

- 28 Company roles × 164 GET routes were opened as each role on a throwaway database copy (13 Dec): 0 server errors. This used a test session, **not the sign-in form**.
- Sign-in through the real form, landing page, sidebar, logout and 2FA per role: done only on 9 Dec for part of the set. **Not repeated.** To do: a script that signs in each seeded QA role through the form and checks the landing page and menu.
- No QA password or secret appears in any report. No account was invented.

## 5. Permissions — PARTIAL

| Finding | State |
|---|---|
| `view-tasks` could create tasks | **Fixed** (committed `5fa4a2e`) |
| Support Executive could edit SLA targets | **Fixed** (`manage-support-targets`) |
| Login with no employee record saw the list of colleagues on My Work | **Fixed today** |
| Legacy "CRM" role reaches `manage-organizations` actions (renewal billing, bulk renew, lead create/import) | **OWNER APPROVAL REQUIRED** (D6a). Not applied |
| Support Executive may edit support library articles | Left as is; owner decision |
| 2FA is optional for every role, Master Admin included | **OWNER APPROVAL REQUIRED**; not built |
| Quotation resend and onboarding resend-invite permission | Not verified (rate limit answered first) |
| Exports per role | Not re-probed; 9 Dec result only |

## 6. Functional tests

| Suite | Result |
|---|---|
| Company (`tests/Feature/Company`, parallel) | 2,650 passed (13,418 assertions), 0 failed |
| CRM + Marketing | 573 passed (2,701 assertions, includes TaskControllerTest), 0 failed |
| Pest full suite | Not run today. Last verified result quoted by the owner: 5,560 passed, 9 skipped, 0 failed (before today's changes) |
| TypeScript | 18 errors, all in `resources/js/ovs/` (legacy orphan modules, not Company); 0 in Company pages |
| Pint | Run on every PHP file changed today: pass |

## 7. Business workflows — IMPLEMENTED, NOT FULLY VERIFIED

A lead → payment → provisioning; B customer → renewal → invoice → payment → outstanding; C payment → void/refund → ledger → audit; D employee → payroll → approval → lock → payment (in-app verified); E campaign → handoff; F onboarding → plan → branch → entitlement; G support → resolve; H WhatsApp. All exist and are tested with fakes. None ran against a real WhatsApp, mail, payment gateway or queue worker: **BLOCKED** for the external part. No real message, invitation or payment was sent.

## 8. Settings — MISSING evidence

Phase 6 (each setting saves, persists, takes effect, is permission-guarded, rejects bad values, hides secrets) was **not done**. Not known: which settings are UI-only.

## 9. Finance and subscriptions — IMPLEMENTED, NOT FULLY VERIFIED

Financial rules were not changed. Today's addition does not touch money posting: a rejected expense is excluded from every total (`committed()`, approved-unpaid, paid, pending-approval, claimant's unpaid total, leaver checklist). Existing money tests pass. Not re-tested today: part payments, duplicate payment, overpayment and void concurrency on MySQL (9 Dec results stand).

## 10. Security — PARTIAL

Payment webhook signature verified in code and tests; lead capture uses a secret URL and rate limit; Meta signature refused when unsigned on staging and production; no secret or token found in page data (13 Dec scan). Not established: 100,000-clinic capacity (no load test exists; `docs/architecture/2026-10-02-scale-readiness-report.md` says "Not Started"), 32 `get()`/`all()` calls in Company controllers not individually reviewed, employee list unpaginated.

## 11. Missing features implemented today

| Feature | State |
|---|---|
| Reject an expense, with a reason, who and when; shown to the claimant; cannot be approved or paid afterwards; needs `approve-expenses` | **IMPLEMENTED, NOT FULLY VERIFIED** (server tested, popup type-checked, not opened in a browser) |
| Branch limit enforced when a Company user adds a branch to a customer's clinic (clinics with no active plan are not limited) | **IMPLEMENTED, NOT FULLY VERIFIED** |

## 12. Defects fixed (13–15 December)

1. Task creation required only a read permission. Needs a work permission now; "New" hidden when not allowed.
2. SLA targets needed only `manage-support`. Now `manage-support-targets`.
3. My Work listed every employee's name to a login with no employee record.
4. Company could add branches past the plan limit (the Clinic side already refused).
5. `AccountStructureService::createBranch` returned before it refreshed the customer snapshot (dead code). The snapshot is now refreshed.
6. A rejected expense would otherwise have counted as an unpaid claim: the My Space total and the leaver checklist now exclude it.

Each has a regression test (`CompanyRoleLimitsTest`, `FinanceWorkspaceTest`, `AccountStructureTest`).

## 13. Regression

See section 6. Parallel-only instability: none seen in today's parallel Company run. Frontend build was not run.

## 14. Known limitations

- Trial setup link goes by WhatsApp only. No ageing screen of its own. No reconciliation screen. Expense rejection has no "resubmit": the claimant files a new one.
- `company-portal-known-limitations.md` is stale on L8, L28, L30 (fixed earlier).
- Overlapping screens: `subscriptions`, `usage`, `lifecycle`, `crm/subscriptions`, `crm/renewals` beside Customer success.

## 15. Remaining owner decisions

D2a (time cut-over), D6a (legacy role mapping), D10 (production payment repair and migration): **OWNER APPROVAL REQUIRED**, none applied. Also: require 2FA for Master Admin and finance; who may edit the support library; whether employees, payroll register, audit and tickets need exports; whether a reconciliation screen is required; demo delete rule.

## 16. Production readiness — BLOCKED

Checklist and ownership: `company-portal-production-checklists.md` and `docs/security/production-deployment.md`. Unverified: server, `.env`, backup and an actual restore, queue worker on the named queues, scheduler (25 commands), ClamAV, S3, Redis, mail, WhatsApp credentials, `META_WHATSAPP_APP_SECRET`, `META_SANDBOX` off, HTTPS, rollback. Fresh install on empty MySQL passed on 10 Dec; **not re-run** with newer migrations.

## 17. Changed files (this task)

Application: `app/ExpenseStatus.php`, `app/Models/CompanyExpense.php`, `app/Services/Finance/ExpenseService.php`, `app/Http/Controllers/Company/Finance/FinanceController.php`, `app/Http/Controllers/Company/People/MySpaceController.php`, `app/Http/Controllers/Company/People/WorkItemController.php`, `app/Services/People/ChecklistAutomation.php`, `app/Http/Controllers/Company/CustomerSuccess/AccountStructureController.php`, `app/Services/CustomerSuccess/AccountStructureService.php`.
Screens: `resources/js/pages/Company/Finance/ExpensesWorkspace.tsx`, `resources/js/pages/Company/People/MySpace.tsx`.
Migration (new, not run on any real database): `database/migrations/2026_12_15_125614_add_rejection_to_company_expenses.php`.
Tests: `tests/Feature/Company/Finance/FinanceWorkspaceTest.php`, `tests/Feature/Company/CustomerSuccess/AccountStructureTest.php`, `tests/Feature/Company/People/CompanyRoleLimitsTest.php`.
Docs: this file; the audit report was corrected.
Earlier today, committed in `5fa4a2e`: task and SLA changes, migration `2026_12_13_150853_grant_support_targets_permission_to_support_managers`.

## 18. Shared-file and Clinic risks

No Clinic file, Clinic migration or `routes/web.php` was touched. The tree still holds about 180 uncommitted Clinic entries from other work. Company migrations should be run one at a time with `--path`, otherwise `php artisan migrate` also runs the pending Clinic migrations. The branch-limit check reads `ResourceLimitService` and `ClinicSubscriptionSelector` (shared with Clinic) but only calls them; neither was edited.

## 19. Exact next steps

1. Decide D6a, then 2FA for Master Admin and finance (the largest open security item).
2. Real-login role walk: seed one QA account per role on `qa.localhost`, sign in through the form, check landing page, menu, one forbidden URL, logout. Record pass/fail per role.
3. Settings pass (Phase 6): one test per setting group for save, persist, effect, permission, bad value.
4. Browser pass of the changed screens (Reject popup, My Work "New", Support "Targets") at 1280, 768 and 375 px.
5. Export pass: which exports exist per role, with masking.
6. Decide the missing-screen list (reconciliation, exports) and build only what is wanted.
7. Commit the Company changes on their own (explicit approval needed), then re-run fresh install on that commit.
8. Server, mail, worker, scheduler, Meta secret, backup and restore; then one real message and one test payment.
9. Load-test before any scale claim.
