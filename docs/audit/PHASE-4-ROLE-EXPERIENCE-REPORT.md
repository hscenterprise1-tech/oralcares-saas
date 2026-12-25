# Phase 4 — Role-wise experience: implementation, evidence and defect report

Date: 24 Dec 2026 · Branch `wip/m0-snapshot-2026-10-22` · HEAD `c329b7c` · **Nothing committed, staged or stashed.** No migration or seeder was run on any database that matters. The development database was only read (SELECTs, a read-only dump to a throwaway copy that was dropped afterwards, and one read-only dry run of the role sync). Every browser check ran on that throwaway copy.

This report covers the whole of Phase 4: the first package (role homes, role matrices, probes) and the final increment (period filters, personal, team, queues, notifications, defects R4, R6, R7, R10, approval-limit design, designation audit, six-width browser evidence).

## 1. Verdict

**Phase 4 is CLOSED against the acceptance list you set.** The one operational carry-over, R10, was applied to the development database on 24 December and is documented in section 7a.

| Acceptance requirement | Result | Where |
|---|---|---|
| Every Company role has a documented and tested landing experience | **Met.** 18 catalogue roles each land on a home they can open (test per role); the 13 other roles (9 retired, 4 clinic-side) are reconciled, granted nothing, and pinned by the probe | `PHASE-4-ROLE-MATRICES.md`, `RoleHomeDashboardsTest`, `RoleRouteProbeTest` |
| Every relevant dashboard block has an authorization test | **Met.** Each figure, worklist, queue and team table of the four homes is built only for its permission, and a test builds it with and without that permission (17 blocks in a matrix, plus the earlier per-block tests) | `RoleHomeSectionsTest`, `RoleHomeDashboardsTest` |
| All 31 role probes and the object-level ID-tampering tests pass | **Met** (section 5) | `RoleRouteProbeTest`, `RoleObjectAccessTest`, `RoleHomeSectionsTest` |
| All four homes have browser evidence at all required widths | **Met:** 1920, 1440, 1024, 768, 390 and 360 for People, Support, Operations and Administration; no horizontal overflow at 390 or 360; period change, custom range, section error with retry and mark-all-read exercised | section 6, `docs/handover/screenshots/phase-4/increment/` (33 images) |
| All existing dashboards audited for designation-specific relevance | **Met as an audit:** a generated role × dashboard matrix, ten findings, each with a disposition (section 8). The relevance gaps it found belong to the modules' own phases and are recorded there, not patched here | `PHASE-4-ROLE-MATRICES.md` 2a, section 8 |
| Full regression rerun after integration | **Met:** **3,853 passed, 19,218 assertions, 0 failed** (17 min 43 s) — the whole Company suite, Platform, Sidebar, both Master Admin tests, Marketing, Navigation, the shared notification test and the tenant, cross-tenant, global-search, audit-trail and staff-isolation suites (3,758 before the increment). A first run of this regression had 13 failures, all in the role probe: it seated the nine retired and four clinic-side roles through the service that now refuses them (R7). The probe now seats them the way existing accounts hold them, and the whole regression was run again from the start. | section 5 |
| No Clinic or Dental change, no production change, no unapproved migration, no staging or commit | **Met.** Three migrations (the approval-limit schema among them) are *prepared*, outside `database/migrations`, and rehearsed only on a throwaway in-memory database | section 9 |

## 2. What the final increment added

All four homes (`/company/home/people`, `support`, `operations`, `administration`) now have, under the existing "right now" row and worklists:

1. **A period filter** — Today, Yesterday, This week (from Monday), This month, This quarter, Custom range — one definition (`HomePeriod`) for all four. The choice lives in the address (`period`, `from`, `to`); a bad value (unknown word, a date that does not exist, backwards, ending after today, longer than a year, a list instead of a word) shows **today and says why**. Choosing one reloads only the sections that depend on it; "right now" never moves.
2. **In the period** — flow figures for the chosen dates across what the viewer may see (leave requested, decided and approved days, attendance, joiners · tickets opened and resolved, median first reply, resolved within target · setups started and finished, setups completed, trials started · events recorded, sign-in problems, role changes, failed jobs, accounts created).
3. **Your work** — personal performance from records that carry the viewer's own user or employee id and nobody else's (leave decided and time to decide, own attendance, joining and exit steps completed · tickets resolved by you, your first reply, open and past-target with you · setups you started · changes you made, your sign-ins). **Nothing is read from the request** except the period, so there is no parameter that could name another person; the test sends `user_id`, `employee_id`, `as`, `team`, `scope` and `person` and gets a byte-identical result.
4. **Waiting on you** — your own open tasks (for anyone who can open My Work), leave waiting on you, joining and exit steps still open, your tickets past their target, what waits on your decision (leave and payroll excluded from Operations), accounts with no role, retired or clinic-side roles still held, roles that differ from the approved catalogue.
5. **A team table** — only for someone who manages those people: their direct reports, or the whole group for whoever holds the permission that makes the group theirs (HR: `approve-leave`; Support: `manage-support-targets`; Operations: the Command Center right; Administration: `roles.manage` with `view-audit-logs`). Anyone else gets no table and no empty box.
6. **Notifications** — the signed-in person's own (`notifiable` is always them), unread count, priority (urgent first), read state, relative time, and a destination that is only a page they may open: the link is matched to its route and that route's `can:` gates are asked of them, so a notice for a role they no longer hold is not shown as a link into a page that refuses them. Off-site links, clinic notices, archived ones and anyone else's are never listed. Opening one marks it read through the shared API; "Mark all as read" does the same for all.
7. **Loading, empty, error and retry states.** The second request arrives as a deferred group with a skeleton shaped like what follows; each section comes in its own envelope, so one that cannot be read shows its own error with **Try again** and the rest of the page stays; a whole second request that fails offers one retry for the lot; every empty list says what it is empty of.

Reused, not rebuilt: `CommandCenterAccess`, `ApprovalsInboxService`, `SaasOperationsService`, `SystemHealthService`, `ActivityFeedService`, `AttendanceService`, `PeopleScope`, `CrmScope`, the shared notification model and API, `MyWorkspaceService`'s task rule, and the Company UI kit (`CrmStatCard`, `Panel`, `Worklist`, `PillTabs`, `CrmDatePicker`, `CrmDataState`).

## 3. Security rules, and how each is proved

| Rule | Proof |
|---|---|
| Every data scope is enforced on the server | Sections are PHP; the React page draws what it is sent. A block absent for a permission is absent from the payload (`builds each block only for someone who holds its permission`, 17 cases, each with and without) |
| Another person's personal performance or notifications are never exposed | `counts a support person's own work only, and ignores every id and scope put in the address` (identical payloads); `does not let one person mark another's notification as read` (403, unread preserved); the notification list is built from `notifiable_type`/`notifiable_id` of the viewer only |
| HR confidential information never reaches Support or Operations | `keeps people matters out of the Support and Operations pages`: with an approved leave, an absence and an employee in the viewer's own reporting line, none of payroll, salary, leave, absence, attendance, documents, headcount or joining appears in any of their payloads; the Operations approvals figure and queue exclude leave and payroll, so the number equals the list |
| No secret or sensitive configuration on System Administration | `counts only the administrator's own events as theirs and leaves out the address and device`: after audit rows holding a token, the payload contains no token, `APP_KEY`, address, device, password or key; the home sends counts and names only |
| ID tampering: employees, tickets, operations, expenses | Employees and leave: `RoleObjectAccessTest` (8). Tickets: show, update, comment refused by id to HR, Finance, Marketing and Sales roles and the ticket unchanged; an assignment to a non-existent employee is refused. Expenses: a decision by id refused to non-holders and to the claimant, state unchanged. Operations: trial retry and provisioning replace by id refused to roles outside operations. Notifications: above |
| Frontend role checks are not trusted | Every refusal above is asserted over HTTP against the server, never against a hidden control |
| Clinic users never gain Company access | Probe: four clinic roles open nothing but the ten public pages (unchanged and passing) |

## 4. The 31 roles, the matrices and the designation audit

`PHASE-4-ROLE-MATRICES.md` is generated from the code by `RoleMatricesDocumentTest` and the test fails when it drifts. It now holds, for each of the 18 catalogue roles: landing, the four new sections of its home (figures in the period, your work, team scope, waiting on you), the navigation by pillar, data scope, approval authority, permissions, responsibilities, **and (section 2a) which of the eight existing dashboards the role opens and how that dashboard is narrowed for it**. The 9 retired and 4 clinic-side roles are listed with the permissions they hold today and nothing was granted to them.

## 5. Tests

**Full regression on the finished code:** **3,853 passed, 19,218 assertions, 0 failed** (17 min 43 s) — the whole Company suite, Platform, Sidebar, both Master Admin tests, Marketing, Navigation, the shared notification test and the tenant, cross-tenant, global-search, audit-trail and staff-isolation suites (3,758 before the increment). A first run of this regression had 13 failures, all in the role probe: it seated the nine retired and four clinic-side roles through the service that now refuses them (R7). The probe now seats them the way existing accounts hold them, and the whole regression was run again from the start. `tsc --noEmit`: 18 errors, all the Phase 2 baseline in `resources/js/ovs/`, none elsewhere. The suite needs `php -d memory_limit=1536M vendor/bin/pest …` (finding R13).

| File | What it holds |
|---|---|
| `RoleHomeSectionsTest` (new) | The period (15 inputs); flow figures moving with six periods on a frozen clock and the right-now figures not moving; every section in its own envelope for ten role/home pairs; one section failing alone; personal figures only the viewer's own, with tampering; team tables by role and limited to direct reports; notifications (own, destinations by gate, off-site, archived, clinic, ordering, unread); marking another's as read; own tasks; people matters off Operations and Support; ticket, expense, trial and provisioning ids; CRM Manager settings and imports; retired, clinic and non-staff roles refused; holders listed; drift and the sync command; the 17-block authorization matrix; the administration team rule |
| `RoleHomeDashboardsTest` (96), `RoleHomeTest` | Unchanged except that one attendance-parity test no longer depends on the hour of the day (visiting a page during office hours checks the visitor in, which changed the count; found when the run crossed 08:30) |
| `RoleRouteProbeTest` (54) | 31 roles × every parameter-free Company page; unchanged |
| `RoleObjectAccessTest` (8), `PermissionHygieneTest` (8, four new) | Id tampering; every route gate defined; every unenforced permission now decided (superseded, unused or legacy-only) and a proof that retiring a superseded one changes nobody's access |
| `PendingMigrationsRehearsalTest` (3, new) | The approval-limit tables apply, hold their rules (one limit per version, one decision per checker) and reverse; the role mapping adds a replacement and removes nothing; the permission retirement deletes only what nobody holds and restores on the way down — all on the throwaway in-memory database |
| `RoleMatricesDocumentTest` (1) | The document equals the code |

## 6. Browser evidence (throwaway QA copy, nine throwaway staff logins, real sign-in)

All in `docs/handover/screenshots/phase-4/increment/`: `hr-`, `support-`, `operations-`, `administration-` × `1920`, `1440`, `1024`, `768`, `390`, `360`, plus period, personal, queue, team and notification views, the custom-range form open, and the notifications section in its error state with **Try again**.

| Home | Seen and checked |
|---|---|
| People (HR Manager) | Period pills and label; "Right now"; leave and document worklists; in the period (leave requested 4, decided 1, days present 7); your work (1 decision, median 3 h, own attendance); notifications with Urgent and High pills and a link-less one; joining steps queue; team table of eight with "Everyone on record" |
| Support (Support Manager) | This week: tickets opened 11, resolved 5, median first reply 25 min, resolved within target 75%; your work; "Yours past their time"; desk by person (two agents) |
| Operations | This month: setups started 5 (2 finished, 2 failed), your setups 3; failed-setup and trials worklists; "Waiting on your decision" (the figure now equals this list, see R14) |
| Administration | Right now health checks; events 45 this quarter, sign-in problems, role changes; no-role accounts, a retired-role holder, the catalogue drift panel; team table of staff by changes; **no token, address or device anywhere on the page** (checked in the page text) |

At 390 and 360 px there is no horizontal overflow on any home. The period pills sit in their own horizontally scrolling group (the shared `PillTabs` behaviour), which is the only element wider than the viewport.
Interactions exercised: choosing a preset reloaded only the period sections and the label changed ("This quarter · 1 Oct – 24 Dec"); the custom range form opened and closed; with the notifications table taken away on the QA copy the section showed "Notifications could not be read" with **Try again** while every other section stayed, and after the table came back **Try again** restored it; "Mark all as read" cleared the unread count and the bell badge; with the browser's own requests for a new period made to fail, the page showed "The rest of this page could not be loaded" with **Try again**, and after the requests worked again **Try again** brought every section back.

## 7. Defect and remediation register

| # | Finding | Disposition |
|---|---|---|
| R1–R3, R9, R11 | HR, Support, Operations and Administration had no home; Finance had no GST figure; a figure that goes nowhere was a button; the Settings directory is open to all staff by design; master admin and hard financial controls | **Fixed or verified** in the first package (unchanged) |
| **R4** | 21 permissions defined and enforced nowhere | **Resolved, all 21 decided.** *Wired* (a role's approved duty was blocked): `manage-crm-settings` (CRM settings, new gate `company.crm.settings.manage`, also open to `manage-settings` as before) and `manage-lead-imports` (lead import, new gate `crm.leads.import`, also open to whoever may create a lead) — the CRM Manager can now do what its catalogue description says, and nobody else gained anything (tested for Marketing, Finance and Support Executives). *Superseded* (7: `view-campaigns`, `view-templates`, `view-ai-content`, `view-analytics` → `view-marketing`; `view-crm-analytics`, `view-sales-targets` → `view-crm`; `manage-notifications` → `view-notifications`): every catalogue role that holds the old name also holds its successor, a test proves it, so retiring them later changes nobody's access. *Unused* (10, held by nobody) and *legacy-only* (2, held by retired roles): classified; the deletion migration is prepared and rehearsed, not run. Recorded in `CompanyRoleCatalogue::SUPERSEDED`, `UNUSED`, `LEGACY_ONLY` |
| **R6** | Four zero-permission roles and four alias roles that open 39 pages; nine retired roles | **Resolved at code level, existing access preserved.** None can be newly given (R7); every holder is listed on the Administration home ("Retired or clinic-side roles still held", with the role); the prepared migration gives each holder the least-privilege catalogue role (Executive level, never Manager) and **adds only**, so nobody loses access in that step; the owner confirms the mapping table first. Not run |
| **R7** | A Company login given a clinic-side role would open Company pages | **Resolved.** `CompanyRoleService::assign` refuses a clinic role, a branch-tied role, a retired role (unless already held) and any role for a login that is not company staff or the master admin — HTTP 422 with the reason and an audit event `company.role_assign_refused`; removing a role is never refused, so a past mistake can always be undone. The Roles page returns 422 for a retired role (404 for a clinic role as before). Tested at service and page level |
| **R8** | Approval limits are not data | **Design and schema prepared, not run** (section 9) |
| **R10** | Development database lacks `view-organizations` on CRM Manager | **Resolved and applied (24 Dec, section 7a).** `catalogueDrift()` compares the database to the catalogue; the Administration home shows it to a `roles.manage` holder; `php artisan company:sync-role-catalogue` lists it and, only with `--apply`, adds what is missing (never removes, never touches a role the catalogue does not list). A read-only dry run on the development database prints exactly one line: `CRM Manager: missing view-organizations`. Demonstrated on the QA copy, then **applied to the development database** with a verified backup: one permission added, zero drift afterwards, one audit row |
| R5 | Four naming conventions | Pinned by test (cannot grow); the backward-compatible mapping is unchanged from the first package |
| R12 | Decorative or misleading navigation | No instance among the catalogue roles; the probe is the proof |
| R13 | The Company suite is at the edge of PHP's memory limit | **Resolved 24 Dec:** `phpunit.xml` raises the runner's limit to 2 GB (works for `pest` and `php artisan test`); a request-level memory budget test keeps application memory problems visible. See `COMPANY-PORTAL-FINALIZATION-REPORT-2026-12-24.md` |
| R14 (new, fixed) | The Operations "waiting for a decision" figure counted leave and payroll while its list excluded them, so the number and the list disagreed, and a People count showed on an Operations page | **Fixed** and tested: both exclude people matters |
| R15 (new, fixed) | `shows attendance exactly as the Attendance page counts it` depended on the hour of the day | **Fixed** (reads the page first) |
| R16 (new, recorded) | A notification's destination is checked against the route's `can:` gates only; a page that authorises inside its controller can still refuse after the click | **Accepted, documented in the class:** the refusal is the page's own 403, never a leak; extending it needs each controller's rule |
| R17 (new, recorded) | The period pills scroll sideways inside their own container below 420 px | **Accepted:** the shared `PillTabs` behaviour used on the Command Center |

### 7a. R10 — applied to the development database, 24 December 2026

Cleared by the owner after the Dental session agreed. Nothing else in `oralcares_saas` was touched.

| Step | Result |
|---|---|
| Backup integrity | `storage/app/backups/oralcares_saas-before-r10-2026-12-24.sql`: 31,018,337 bytes, sha256 `b80996d9…835c31`, ends with the "Dump completed" marker, restores into a scratch database with all 351 tables. All **351 table checksums** of the live database taken immediately before the apply were identical to the restored backup, so the backup was a complete snapshot of the live state (nothing had changed since it was taken, not even cache or session rows). |
| Dry run before | Exactly one line: `CRM Manager: missing view-organizations`. Any other line would have stopped the apply (the sequence was scripted to stop). |
| Apply | `php artisan company:sync-role-catalogue --apply` → "Added 1 permission(s). Nothing was removed." |
| Dry run after | "Every catalogue role matches this database." — zero drift. |
| Exact state | Across all 31 roles the permission listing grew by one line: `26 · CRM Manager · web · view-organizations`. Roles 31, permissions 177, users 1, model-role and model-permission assignments 0 and 0: unchanged. CRM Manager 13 → 14 permissions; role-permission rows 546 → 547. Checksums of all 351 tables before and after: **exactly two tables changed**, `spatie_role_has_permissions` (+1 row) and `security_audit_logs` (+1 row). |
| Audit | The command did not write to the audit trail, so a permission change would have been unrecorded. It was changed first (tests: `SyncCompanyRoleCatalogueAuditTest`, 4) to record each role it changes in the same transaction. Row 26, `company.role_catalogue_synced`, subject Role 26, actor none (console), context `{role: CRM Manager, added: [view-organizations], permissions_before: 13, permissions_after: 14, source: company:sync-role-catalogue}`; its previous-hash is the old chain head (`a36954dc…`). `security:verify-audit-chain`: 3 of 26 fail, the same three clock-zone entries from the first rows that failed before (nothing rewritten); the new row verifies. |
| Post-apply backup | `storage/app/backups/oralcares_saas-after-r10-2026-12-24.sql` (31,018,757 bytes). |

**What the CRM Manager sees, before and after.** The live database has one user and no customer accounts, so the probe ran on scratch restores of the
pre-apply backup and of a dump taken right after the apply (creating a user in the live database would have been a record change). One account was
placed in the CRM Manager's scope and two were not.

| Probe, as the CRM Manager | Before | After |
|---|---|---|
| Gate `view-organizations` | denied | allowed |
| Customer Success overview `/company/customer-success` (gate `cs.overview.view`) | **403** | **200** |
| Company search for the account's name | no results | a "Customers" group with the account |
| Accounts listing, account detail, `/company/crm/organizations` and `/{id}` (redirects), customers page | 200 / 200 / 302 / 302 / 200 | unchanged: these already worked through `view-crm` |
| `/api/search` | 200 | unchanged |
| Renewals page | 403 | 403 (the approved catalogue gives CRM Manager accounts, not renewals) |
| Accounts visible | 1 of 3 | 1 of 3; an unassigned account cannot be opened, before or after |
| Marketing Executive on accounts, detail, overview | 403 / 403 / 403 | 403 / 403 / 403 |

So the permission closes the gap between what the role could edit and what its menu and search listed; it opens no new account and no other role changed.

## 8. Existing dashboards, audited by designation

From section 2a of the generated matrices, for a real user holding only each role:

| # | Finding | Disposition |
|---|---|---|
| A1 | Sales Manager, Team Leader and Sales Executive differ correctly: Manager lands on the CRM overview, the other two on My Work, scoped to their team or their own leads; contract value is masked for all three | Correct; no change |
| A2 | CRM Manager sees every lead and contract value (its catalogue gives `manage-organizations`) but only the customer accounts assigned to it | Matches the Phase 2 closure; no change |
| A3 | Marketing Manager and Marketing Executive open an identical overview although only the Manager holds compliance, settings and the kill switch | **Gap:** no manager-only block on the overview. Belongs to the marketing module (Phase 14); recorded there |
| A4 | Customer Success Manager and Executive open an identical Customers · Today although only the Manager holds `manage-support-targets` and `manage-organizations`; the page has no team or desk block | **Gap:** Phase 12/13. The Support Manager's desk table on the new Support home is the model |
| A5 | Finance Manager and Executive: different landings (overview, Payments); both may open the overview with the GST card. Neither overview carries an approvals block (expenses and payroll are decided on their own pages; the Command Center inbox is executive-only) | **Gap:** an approvals block for `approve-expenses`/`approve-payroll` holders; Phases 9–10 |
| A6 | Support Manager and Executive open Customers · Today with every customer account (their approved permissions include `view-all-customers`) | By the approved catalogue; whether support staff need the whole book is the owner's decision, not changed |
| A7 | Operations Manager opens the executive dashboard but not the Command Center | Documented exception; correct |
| A8 | HR and System Administrator roles open no module dashboard besides their own home | Correct |
| A9 | Finance Executive can open Customers · Today (it holds `view-organizations`, `view-all-customers`) | By the approved catalogue; recorded with A6 |
| A10 | My Work lists approvals only where the person holds the right | Correct; covered by existing tests |

No existing dashboard showed a block to a role without its permission.

## 9. Prepared, not run (`docs/audit/phase-4-pending-migrations/` and `PHASE-4-APPROVAL-LIMITS-DESIGN.md`)

- `2026_12_25_100000_create_approval_limit_and_maker_checker_tables` — `approval_limits` (versioned, never edited), `approval_requests`, `approval_decisions` (one per checker). The design document gives the maker-checker rules (maker is never the checker, the master admin included; a checker decides only within a limit; two different approvers above a threshold; no bypass of a hard control; a limit write needs its own permission and cannot raise one's own), where each is enforced, a rollout with no cliff (empty tables change nothing), and the tests to write with it.
- `2026_12_25_100100_map_legacy_company_roles_to_catalogue_roles` — adds, never removes.
- `2026_12_25_100200_retire_unused_company_permissions` — deletes only the ten nobody holds.

## 10. Files

New: `HomePeriod`, `HomeNotifications`, the section methods on `RoleHomeDashboard` and the four homes, `SyncCompanyRoleCatalogue` command, `Home/PeriodBar.tsx`, `Home/Sections.tsx`, `Home/icons.ts`, tests `RoleHomeSectionsTest` and `PendingMigrationsRehearsalTest`, three prepared migrations, the design document, 33 screenshots, `PHASE-5-READINESS-HANDOVER-COMPANY-PORTAL.md`.
Changed: `RoleHomeController` (deferred, enveloped sections), `Home/Index.tsx` and `types.ts`, `CompanyRoleService` (guard, drift), `CompanyRoleCatalogue` (R4 classification), `OperationsHome`, `SystemAdminHome`, `SupportHome`, `HrHome`, `CrmSettingsController`, `LeadImportController`, `AppServiceProvider` (two gates, one line each, beside the existing settings gate), `routes/web.php` (one `can:` name on the CRM settings write), the role matrices generator and document, `PermissionHygieneTest`, `RoleHomeDashboardsTest` (one test made time-independent), `unreferenced_permissions.json`.
Not touched: any Clinic or Dental file, the locked shell and navigation registry, `database/migrations`, `database/seeders`, `.env`, `public/build`.
