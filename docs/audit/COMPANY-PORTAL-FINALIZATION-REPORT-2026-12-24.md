# Company Portal — finalization and deployment mission: report

24 December 2026. Branch `wip/m0-snapshot-2026-10-22`, HEAD `c329b7c`; nothing staged, committed, stashed or pushed.

## Verdict

**Not production-ready today, and not deployed.** There is no server, so deployment and its post-deployment smoke test have not
happened. What is ready is everything that can be prepared and rehearsed without one: a deployment package, a rehearsed fresh
install, backup and restore, a smoke test, and fixes for real defects found by measuring. The Phase 5–18 module work in the
mission cannot be finished in a day and was not attempted; the reasons are in section 8.

## 1. State at the start

| Item | Finding |
|---|---|
| Git | 859 uncommitted entries from several sessions (most of them Clinic/Dental); 0 staged, 0 stashes. Branches: `main`, two Dental branches and this one. Untouched. |
| Database | Development database fully migrated (456 migration records, 453 files; 351 tables). No pending migrations. |
| Routes | 1,020 application routes; 462 under `/company` (180 GET). The 13 without sign-in middleware are the login, error and offline pages. |
| Dead UI | Searched every Company page for `href="#"`, empty click handlers, "coming soon", lorem, TODO, dummy and mock data: none. |
| Tests | Phase 4 closure run: 3,853 passed. A full run still died at 512 MB (R13). |

## 2. Defects found by measuring, and fixed

| # | Defect | Evidence | Fix |
|---|---|---|---|
| 1 | **Trials board ran 3 queries per trial** (98 queries for 30 rows, 489 for 150) and returned every trial ever started. | Query log on seeded data. | Agreements, payments and settled quotations are read once for the whole board; 11 queries at any size. The board is sent at most 300 rows (most urgent first; counts and health still cover all) and the page says when it is showing a part. |
| 2 | **Quotations list ran 2 queries per quotation** (66 for 30, 329 for 150) and returned all of them. | Same. | Invoices, settlement and payment links read once (`reconcileMany`, a new `OnlinePaymentService::statesFor`); 8 queries at any size; capped at 300 with the same notice. |
| 3 | **Leave balances page: 2 queries per employee** (624 for 311 people). | Crawl of 148 pages. | `LeaveBalanceService::forEmployees`, two queries in all. |
| 4 | **Security review page: 2 queries per user** (633 for 311 users). | Crawl. | Assignments and last sign-in read once. |
| 5 | **Expenses page: 2 queries per staff member** (630) — it asked "can anyone else approve?" by checking every person. | Crawl. | `WorkplaceNotifier` reads everyone's roles and permissions in three queries and stops at the first holder (`hasHolder`). The notification jobs that use `holders()` get the same saving. |
| 6 | **Behind a TLS-ending load balancer every link, redirect and asset URL would be built as http** (no trusted-proxy setting existed; browsers block the assets). | Code search; test. | `TRUSTED_PROXIES` (empty by default, so nothing changes for nginx ending TLS itself). Three tests. |
| 7 | **R13**: the Company suite died near 1 GB. | Reproduced at a 64 MB cap. | `phpunit.xml` raises the *runner's* limit to 2 GB (works for `pest` and `php artisan test`; verified at a 64 MB command-line cap). A request-level memory budget test keeps application memory problems visible. |
| 8 | **Smoke script accepted a PHP fatal-error page as "200 OK"** (found while rehearsing it against a mis-started server). | It reported 11 false passes. | It now needs an application page or JSON and no PHP error text; a wrong password and an unreachable server both fail it. |
| 9 | The production env template had the backup key in the wrong format. | `security:production-check` failed on it. | Corrected (`base64:` prefix). |

Every fix has a test that fails on the old code (the leave-balances one was proved by putting the old code back: 150 queries
against a 38 budget) and passes on the new. New tests: `ListPageScaleBudgetTest` (12), `TrustedProxiesTest` (3),
`WorkplaceNotifierHoldersTest` (4). The CRM suite (1,594) passed after the batching change; People, Finance and Security
(420) passed after the others.

## 3. Rehearsals on a disposable MySQL 8.0.46 database (all dropped afterwards)

| Rehearsal | Result |
|---|---|
| Fresh install, `migrate --force` on an empty database | 453 migrations, 126 s, no failure; schema equals the development database apart from one orphan table. |
| `db:seed --force` | 9 s; 31 roles; `company:sync-role-catalogue`: no drift; audit chain intact. |
| Application backup then restore test | 1 encrypted backup (84 KB); 353 of 353 tables restored and matched. |
| `mysqldump` and restore | 4 s and 13 s; tables, triggers, columns, indexes, foreign keys and data counts equal. |
| Prepared Phase 4 migrations up, down, up | Clean on MySQL. |
| `security:production-check` with the new template | 19 failures on a development machine down to 4 (S3 adapter, ClamAV, first backup, first restore test); **down to 3 after the S3 adapter was installed later on 24 Dec** (ClamAV, first backup, first restore test). |
| Smoke test against a restored copy, 310 trials and 310 quotations loaded | Passed; 0.65–0.7 s and 310–330 KB per board on this laptop (a measurement, not a capacity claim). |
| Crawl as Master Admin, 102 parameter-free pages and 46 detail pages | 0 server errors, no error text. |
| Browser, 390 px | Quotations and Trials render, notice readable, no horizontal overflow. Session cleared afterwards. |

## 4. R10 — applied

The catalogue gives CRM Manager `view-organizations`; a fresh install already had it, and only the older development database lagged, by exactly
that one permission. With the owner's clearance (the Dental session agreed) it was **applied to `oralcares_saas` later the same day**, after the
backup was re-verified: all 351 live table checksums equalled the restored backup immediately before; the dry run showed only
`CRM Manager: missing view-organizations`; `--apply` added one permission and removed none; the second dry run showed zero drift; exactly two
tables changed (`spatie_role_has_permissions` +1, `security_audit_logs` +1); the permission listing differs by the single line
`CRM Manager · view-organizations`. Because the command did not write to the audit trail, it was first made to record each role it changes (4 new
tests); audit row 26 `company.role_catalogue_synced` is chained to the previous head and verifies. Before/after behaviour of the CRM Manager, the
control role, and the full evidence are in `PHASE-4-ROLE-EXPERIENCE-REPORT.md` section 7a. Backups kept in `storage/app/backups/`
(`…before-r10…` and `…after-r10…`).

## 5. Files changed this session

Modified: `app/Services/Payments/OnlinePaymentService.php`, `app/Models/CompanyQuotation.php`,
`app/Services/CRM/CommercialPageService.php`, `app/Services/CRM/TrialPageService.php`,
`app/Services/People/LeaveBalanceService.php`, `app/Http/Controllers/Company/People/LeaveController.php`,
`app/Services/Security/SecurityReviewService.php`, `app/Services/People/WorkplaceNotifier.php`,
`app/Services/Finance/ExpenseService.php`, `config/app.php`, `phpunit.xml`, `app/Providers/AppServiceProvider.php` (one hunk
in a file other sessions also edit: stage with `git add -p`), and four front-end files
(`TrialsWorkspace.tsx`, `Trials/trial.ts`, `Commercial/Index.tsx`, `Commercial/commercial.ts`).
New: three test files; `docs/deployment/` (env template, `release.sh`, `post-deploy-smoke.sh`, nginx and Supervisor examples,
the runbook); this report.

## 6. Features removed

None. Nothing was found that was unused, duplicate or misleading enough to remove safely; no dependency was checked off for
deletion.

## 7. Remaining defects and risks

- **Still heavy, not yet changed:** `/company/dashboard` (106 queries) and `/company/command-center` (95) with 311 staff; `/company/crm` (83);
  `/company/calendar` (79, asks the working-days table once per day shown); an employee's attendance page (38, same cause).
  None grows per row like the five above; each should be looked at when its module phase is built. The five fixed pages were not
  re-crawled afterwards (the database was dropped); their constant query counts are proved by the budget tests.
- **Still unbounded:** the Security review user list and the leave-balance list return every staff member (fine for hundreds,
  not for thousands). Paging them is a screen change.
- **Cap is a notice, not a pager:** the trials and quotations boards drop the oldest closed rows past 300 and search only covers what
  is loaded. A server-side search for older records is the follow-up if the owner needs one.
- **Scale:** no claim of 100,000 clinics. Nothing here was measured on a deployment-class stack.
- **Orphan table:** `clinic_settings` exists in the development database but not in a fresh install; no code uses it (Clinic side).
- **Not verified at all:** any real external delivery (mail, WhatsApp, Instagram, gateway), a real server, a restore of production
  data, the live steps of `release.sh`, `nginx -t`.
- **Visual coverage:** this session re-checked the changed boards at 390 px only. The six-width evidence for the four role homes
  is Phase 4's; no complete six-width walk of every Company screen was done today.
- **Exception reporting** (Sentry or similar) is not in place: errors reach the log only.

## 8. Mission scope that was not done, and why

Phases 5–18 as module builds, the per-journey end-to-end walks across CRM, billing, finance, HR, support and marketing, and a
six-width visual audit of every screen are weeks of work, not a day. Several are blocked on decisions only the owner can make
(listed in `PHASE-5-READINESS-HANDOVER-COMPANY-PORTAL.md`: contact merge D-C1, qualification and stage-day limits, the CRM task
model, the four-status model, Phase 5 migrations). The 13 December completeness audit and today's crawl show the existing
modules are built and permission-guarded (3,853 + today's tests); what is open there is external delivery and owner rules, not
missing screens.

## 9. Regression and checks

Final run on the finished code, started with **no memory flag** (so `phpunit.xml` alone carried it; R13 resolved):
`vendor/bin/pest --compact tests/Feature/Company tests/Feature/Platform tests/Feature/SidebarNavigationTest.php tests/Feature/MasterAdminTest.php tests/Feature/Auth/MasterAdminTest.php tests/Feature/Marketing tests/Feature/Navigation tests/Feature/Security/TenantIsolationTest.php tests/Feature/Clinic/Tenancy tests/Feature/Clinic/Security/CrossTenantAccessTest.php tests/Feature/Clinic/Security/GlobalSearchIsolationTest.php tests/Feature/Clinic/Security/AuditTrailIntegrityTest.php tests/Feature/Clinic/Staff/StaffAccessIsolationTest.php tests/Feature/GlobalSearchAndNotificationTest.php`
→ **3,872 passed (19,283 assertions), 0 failed, 1,153 s.** That is the Phase 4 total (3,853) plus the 19 new tests. It covers the
31-role probe, role matrices, object-level ID tampering, finance consistency, tenant isolation and audit-chain tests. An earlier
run started mid-way was stopped, because source edits during a run mix old and new classes; this one ran on a frozen tree.
Not run today: the MySQL concurrency suite (`tests/Concurrency`, not mine to run against the shared test database) and the
complete Clinic/Dental suites, which belong to the other session.

TypeScript: 18 errors, all in the known unused `resources/js/ovs/` baseline; none new. Production front-end build: succeeded in
18 s into a scratch folder (the project's `public/build` unchanged, manifest checksum `0811671db31b`).

## 10. Database changes and migration status

None applied to any shared database. Development database unchanged (1 user, 456 migrations, 25 audit rows). Three disposable
MySQL databases were created and dropped. Prepared and rehearsed, not run: the three Phase 4 migrations
(`docs/audit/phase-4-pending-migrations/`).

## 11. Decisions needed from the owner

1. ~~Apply the role-catalogue sync (R10)~~ — done, see section 4.
2. ~~Approve adding `league/flysystem-aws-s3-v3`~~ — approved and installed on 24 Dec: exact record in `docs/deployment/COMPANY-PORTAL-PRODUCTION-DEPLOYMENT.md`, section 7 ("S3 document storage").
3. Provide the server, domain, certificates and service credentials, or name who will; then follow `docs/deployment/`.
4. Choose an exception-reporting service.
5. Approve the three Phase 4 migrations, and the Phase 5 decisions in the handover, so module work can continue.
6. Decide how the mixed working tree becomes a release: it needs a named handover commit, which this mission was told not to make.
