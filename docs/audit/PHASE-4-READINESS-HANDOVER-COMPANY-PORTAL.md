# Company Portal — Phase 4 readiness handover (written at the close of Phase 3)

Date: 2026-12-23 · Branch `wip/m0-snapshot-2026-10-22` · HEAD `c329b7c` · nothing committed, staged or stashed.

**Phase 4 has not been started, and this session was not given its scope.** This is what a Phase 4 session can rely on, what it inherits, what is still waiting on a person, and what it should check first. It does not propose Phase 4's content.

## 1. What Phase 3 delivered, as contracts a later phase can build on

| Contract | Where | What a Phase 4 session may assume |
|---|---|---|
| The Command Center page | `/company/command-center`, `Company/CommandCenter/Index`, routes `company.command-center.*` | Opens only for a master admin or a company user holding **all four** of `view executive dashboard`, `roles.manage`, `manage-settings`, `view-audit-logs` (today: CEO and Super Admin); every block is further gated by its own permission (`CommandCenterAccess::BLOCKS`); money by `ContractValueAccess` |
| The gate's navigation token | `HandleInertiaRequests::resolvedPermissions()` appends `company.command-center` only when `CommandCenterAccess::allows()` | The one front-end guard (`useNavAuthorization`, `useCanReach`) works with one permission string per navigation entry; a derived multi-permission gate is exposed as a derived token, tested role by role |
| Navigation | one registry entry in `COMPANY_MODULES` (`sidebar-configs.ts`), a Dashboard hero shortcut, a palette entry (`paletteLabel`) | **Not on the Administration floating rail** (owner's decision); the shell, header pill menu, rails and mobile menu are locked |
| The heavy-page pattern | `CommandCenterService` + `RefreshCommandCenterFigures` + `command-center:warm` + `FiguresState.tsx` | A page whose figures scan a whole book should not count in a request: key the kept set by period × effective data scope × visible blocks × value access; queue one count per set; show what exists with its time; say "being prepared", "refreshing", "waiting for a worker" or "failed — Try again" in words; poll quietly. Reusable as it stands for any other whole-book page |
| Money owed, one definition | `CollectionsService::summary()` (SQL), `outstanding()` (the defining list) | The Dashboard, Finance → Overview, Reports and the Command Center read the same sum; add a new bucket in `countSummary()` and hold it to the list in `CollectionsSummaryTest`, as every existing bucket is |
| Recurring-revenue position | `MrrService::currentPosition()` (SQL) | five fields, pinned by a test |
| Alert state | `command_center.alert.*` events in `security_audit_logs` (today) | Replaced by two tables when the prepared migration is approved and run (below); the page's alert actions and their authorization do not change |
| Audit-chain verification | `AuditChainVerifier`, `security:verify-audit-chain [--json] [--utc-until-id=N]` | Reads only; separates link from content; lists every failure; takes a declared UTC boundary; the continuity procedure is in `PHASE-3-AUDIT-CHAIN-INTEGRITY-REPORT-AND-CONTINUITY-PROCEDURE.md` |
| A company job must run in the company's permission team | `CommandCenterService::inCompanyTeam()` | A queue worker and the scheduler start with **no** permission team; company roles live in team 0. Any queued job that checks company permissions must set it (finding 14 of the Phase 3 report) |

## 2. Rules a Phase 4 session inherits (from the owner's Phase 2 and 3 briefs and corrections)

- Do not restart or redesign earlier phases. Preserve the **locked** sidebar, header pill menu, floating rails and mobile menu; navigation goes through the single `COMPANY_MODULES` registry, with the server-side gate as the real protection.
- The Company look is the Dashboard's: colourful, premium, gradient tiles, equal fixed cards, the `crm-hero` header; the owner rejected a plain white version twice. No unasked visible design change; no drawers (centred modal or a full page with a URL); "OralCares" as a wordmark only. No OVS/OEDL, no `crmTheme.ts`, no voice/tone selection features. The colour ratchet test (cool hex in `Company/**`) must keep passing.
- No decorative or dummy figures; server-side authorization on every route; say "not available" with the reason where the application has nothing behind a figure.
- No Clinic or Dental file is to be touched from Company work. `routes/web.php`, `routes/console.php`, `AppServiceProvider.php` and `HandleInertiaRequests.php` carry other sessions' hunks: edit with hunks, never copy whole files, and tell the other sessions not to copy them either.
- **No migration, seeder, staging or commit without a separate approval**; never a bare `php artisan migrate` on the development database (other sessions have migrations pending there); never run seeders on it; never `pint --dirty` (name the files); never `git add -A`.
- No capacity or scalability claim without a load test on a stated profile.
- Tests: targeted tests per change, the full Company run before closing a phase; a new test must fail without the code it protects (the permission-team test was mutation-checked).

## 3. Still waiting on a person (none blocks Phase 4 unless Phase 4 depends on it)

1. **Run the alerts migration** — `docs/audit/phase-3-pending-migrations/…create_company_operational_alert_tables.php`, rehearsed, with an impact and rollback report. Needs a separate approval naming the database; the code that reads and writes the tables (`alerts_store` switch) is a further approval. If Phase 4 touches alerts, it builds on the audit-trail store until then.
2. **Declare the audit boundary** (`SECURITY_AUDIT_UTC_UNTIL_ID=3`) wherever this trail lives. Until declared, `security:verify-audit-chain` on the development database exits 1 with three `timezone` failures — nothing is wrong with the data.
3. **D2: the stored-time cut-over** (`data:convert-times-to-ist`) — undecided; mutually exclusive with item 2.
4. **Deployment requirements** of the Command Center: a queue worker on the `reports` queue, the scheduler, a shared cache, `command-center:warm --now` after a deploy (Phase 3 report, 10.7).
5. A capacity test on the real stack is not done and is needed before any production-capacity statement.

## 4. Known limits a planner should know

- The count of the whole book is **33–38 s of database work per set per period** at 100,000 customers on the test laptop, in a worker. About 3–8 s is data read twice and could be merged without schema (the `MrrService` position is read twice; the renewal windows by two statements). Not done, because nobody waits for it now.
- p95 of a warm page read is under 2 s up to eight simultaneous readers on the test machine and over it at sixteen; nothing was measured on a production stack.
- `FinanceWorkspaceService` and the Dashboard no longer build a model per open bill. `CollectionsService::outstanding()` remains as the defining list; nothing in production calls it — do not start.
- Leave approvals make one query per listed request (up to 50): the only per-item queries on the page.
- The alert state's limits (a resolution holds only while its cause is the same cause; a standing condition returns after 7 days) last until the alerts tables are in use.

## 5. What to check first (a five-minute gate)

1. `git status --short | wc -l` and that nothing is staged (`git diff --cached --stat` empty); the four shared files still carry other sessions' hunks.
2. Development database unchanged: 1 user, 456 migrations, 25 audit rows, head hash `a36954dc…1b04` (`php artisan security:verify-audit-chain --utc-until-id=3` reports intact 25/25).
3. `php artisan test --compact tests/Feature/Company/CommandCenter tests/Feature/Company/Finance tests/Feature/Platform/AuditChainVerifierTest.php tests/Feature/SidebarNavigationTest.php`.
4. For anything visible: build to a scratch folder (`vite build --outDir <scratch>`), a throwaway database restored from a read-only `mysqldump --single-transaction`, host `qa.localhost` (cookies on `127.0.0.1` ports are shared), throwaway users with generated passwords that are never repeated in chat, a real `queue:work` if the page uses a queue; clear browser storage and drop the database afterwards. The scripts used for Phase 3 are in `docs/audit/phase-3-evidence/`.
5. Ask the owner which of section 3 to settle before the work that depends on it.

## 6. If you are asked to commit

Stage by name and with hunks: the new files (`app/Services/CommandCenter/`, the controller, job, commands, verifier, `config/command_center.php`, `resources/js/pages/Company/CommandCenter/`, the tests, the docs) by path; the four shared files with `git add -p`, taking only the Command Center hunk of each; the other modified files whole except `Dashboard.tsx`, which also holds Phase 2's uncommitted colour migration. The full inventory is section 12 of the Phase 3 report. Keep the pending migration in `docs/` until its run is approved.
