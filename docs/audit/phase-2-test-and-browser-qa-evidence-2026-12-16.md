# Phase 2 — Test and browser QA evidence

Date: 2026-12-16 (final pass). Only what was actually run is listed. Automated runs use in-memory SQLite unless stated. SQLite results are **not** evidence of MySQL locking behaviour, and no automated test is listed as browser verified.

## MySQL 8.0.46 (isolated database `oralcares_concurrency_test`, restricted account `oralcares_ct`, 127.0.0.1:3307)

| Check | Result |
|---|---|
| **Complete concurrency suite** `vendor/bin/pest -c phpunit.mysql.xml` (after all final changes) | **51 passed, 0 failed (1855 assertions), exit 0, 730 s** |
| `FinancialRaceTest` (the three previously failing tests plus four others) | 7 passed (67 assertions) |
| `StaffSeatRaceTest` (3 tests) with the fix | 3 passed (doctor logins reactivated at once, no seat free, staff + total seats) |
| Same seat tests without the fix | Failed: 4 doctors on a 2-doctor plan. Proves the test detects the defect |
| `BranchRaceTest` and the other suites | Pass (inside the 51) |
| Migration chain including the Phase 2 migration | Applied on the isolated DB; columns, collation, composite unique verified; duplicate / case / trailing-space IDs refused; other clinic allowed; NULLs allowed; 31 chars refused; rollback and re-apply clean |

Safety guard: `ConcurrencyDatabase::assertIsolated()` ran before the suite ("guard passed: oralcares_concurrency_test as oralcares_ct@localhost"). The development database was not touched.

### The three `FinancialRaceTest` failures: cause and fix

Each worker answered **403** before the race began. Investigated rather than assumed:

* The workers sign in as a Clinic Admin built by the fixture. Since commit `8c3373a` (2026-12-10) a Clinic Admin must **confirm their password** before paying, approving or rejecting a clinic expense (`OwnerMode::requireForSensitiveAction`). The tests were last written on 2026-10-30, so their admins never confirmed. The gate fires before the race: 403.
* The uncommitted expense-controller changes from another work stream (`holdsAtEveryBranch`, `authorizeClinicWide`) are **not** the cause: the fixtures' expenses carry a branch, and the earlier inference in the first closure report was wrong.
* Fix: the three tests now call the existing `withAdminConfirmed($session)` helper for each worker. The security rule is untouched, no permission was widened, no other session's file was reverted. Edited file: `tests/Concurrency/FinancialRaceTest.php` (committed file, test code only).

## Automated tests (SQLite, in memory)

| Run | Result |
|---|---|
| `tests/Feature/Clinic/Staff` (Staff, Doctors, Team, login access, seats, security, Dental/Physio separation) | 201 passed, 1420 assertions |
| `tests/Feature/Clinic`, `tests/Feature/Auth`, `tests/Unit` (wide) — first run after the final changes | 2583 passed, 9 skipped, **3 failed** (`InvitationTest`, 3 fixtures that invited a person with no role; see below) |
| `tests/Feature/Clinic/Admin/InvitationTest.php` after giving those fixtures a role | 15 passed |
| Wide run repeated after that fix | **2586 passed, 9 skipped, 0 failed** (23,419 assertions) |
| `tests/Feature/Company` | 2660 passed, 0 failed (13,504 assertions) |
| Physio-adjacent (Treatments, Reception, Consultations, Foundation, `Admin/RolePermissionTest`) after the route gate | 575 passed (5238 assertions) |

**The three failures were caused by my own rule**, found by the regression run and not hidden: an invitation now needs the person to have a role (a browser journey showed a role-less invitee could accept and then be refused on every page). The three fixtures created an employee with no role and invited them; they now give the employee a role first. The same had to be done in `LoginAccessTest` and `StaffManagementTest` earlier. No assertion was weakened; one new test proves nobody is invited without a role.

Not run: the complete application suite (`php artisan test`); the project rule is that the owner runs it.

### What the new tests prove
Sessions end on suspend / inactive / resign / reset / sign-out everywhere (and are kept for another clinic's login); reactivation keeps them closed; reset link works once and leaves no secret in the audit; five wrong passwords lock, the lock view holds no password or address, unlock works and is authorised only for managers who can see the person; per-branch roles take effect at the right branch (real route probes); roles only at branches the person works at and the manager reaches; owner and self cannot be edited; doctor-seat conversion; all-or-nothing seat refusal; security-activity labels, scope and filters; invitation list states; a role-by-page matrix over eight Team pages and seven write endpoints for all four roles, plus signed-out redirect; add-on seats; **typed reasons** (required to switch access off, optional otherwise, trimmed, links refused, only the typed reason kept in the trail); **no invitation without a role**; **Dental/Physio separation** (five real desk-physio routes refused with 403 for desk staff and the owner in a Dental clinic; not refused for being Dental in a Physio clinic; only four roles exist; the custom-access screen does not offer the physio permissions).

## Type check and formatting

`tsc --noEmit`: no errors under `resources/js/pages/ClinicPortal/Staff`; pre-existing errors only under `resources/js/ovs/*`. Pint was run on the individual PHP files changed; `--dirty` was **not** used (an earlier slip with it is recorded in the closure report).

## Browser QA (isolated copy: SQLite file, `http://phase2.localhost:8765`, database sessions, file cache, real clicks and real forms)

Mail is the `log` mailer, so each emailed link was read from the log and opened in the browser. The QA copy's plan limits were raised **in the QA copy only** to let the flows run (no real plan changed).

| Journey | Browser-run? | What was seen |
|---|---|---|
| A Add doctor, B add staff, C enable login | Yes (earlier in the phase) | |
| D Invite and accept | **Yes** | "Send invitation" for a dentist → link from the mail log → opened signed out → set password → joined and signed in; Invitations page shows "Accepted… Joined 16 Dec 2026". Receptionist and Billing invitees did the same |
| Invitation without a role | **Yes** (found the gap) | An invitee with no role could accept and then every page was 403 → rule added → "Send a new invitation" for a role-less person now refused with the message |
| E Branch assignment | **Yes** | Dentist given Clinic Admin at East in the per-branch editor (profile shows "East Branch · Clinic Admin"); Karan Shah moved East → Main on the staff form; Access by branch shows him under Main only, East shows only the dentist |
| F Cross-branch denial | **Yes** (signed in as the East-only Clinic Admin) | Sign-in access lists only East people plus the owner and no-branch people; Security activity shows no Main-only people; direct requests: Main-only person's profile 403, status change 403, role change 403, sign out 403, unlock 403, password link 403, resend 403; East person's profile 200 |
| G Suspend, H blocked, I reactivate | Yes | Sessions ended; refusal shown; reactivated login works, old device stays out |
| J Password link, K one-time | Yes | Redeemed once (302), reuse invalid, session ended, no secret in the audit |
| L Sign out everywhere | Yes | Sessions ended |
| M Expiry / resend | **Yes** | "Expired" invite → "Send again" → new "Waiting until 19 Dec"; the earlier links "Cancelled / Link stopped"; opening a replaced link shows "This invitation link doesn't work anymore"; the new link works |
| N Duplicate employee ID | Yes (incl. letter case) | |
| O, P | Yes (earlier) | |
| Q Seat limit | **Yes** | (1) Invite refused: "Your plan allows up to 3 staff members…", nothing sent. (2) One free staff seat, two suspended people, two tabs: tab 1 reactivates one (seat 6 of 6); tab 2 was loaded earlier and still shows 5 of 6, but its reactivation is refused with the plan message on the page, the person stays suspended |
| R Concurrent seat allocation | **No — MySQL test only** | Two requests in the same millisecond cannot be driven from a browser. Proven by `StaffSeatRaceTest` on MySQL; fails without the fix |
| S Locked account | Yes | 5 real wrong sign-ins → Locked → unlock via menu and modal → audit → sign-in works |
| T Per-branch role editor | Yes | |
| Typed reason (new) | **Yes** | Suspend modal: Suspend with an empty reason is blocked ("Give a reason of at least 5 characters", red field). With a reason: "Divya Rao suspended". Sign-out modal labels the field "Reason (optional)". Profile-page Suspend: same block, then success. Security activity: "Status changed · Active to suspended. Reason: Left the clinic without notice" and "Signed out of every device … Reason: …" |
| Receptionist navigation | **Yes** | Menu: Front desk, Calendar, Patients, Billing, Visits, Follow-ups, Lab, Treatment plans, Messages. Probes: appointments, patients, billing, reception 200; expenses, reports, every `/clinic/admin/*` page, physio settings 403; dashboard redirects to Front desk; a physio programme POST refused "This is not part of the care your clinic provides." |
| Billing navigation | **Yes** | Lands on Billing; Patients, Billing, Reports 200; appointments, expenses, reception and every admin page 403 |
| Doctor (+ Receptionist) navigation | **Yes** (QA doctor holds both roles) | Same menu as the Receptionist plus Visits and Treatment plans; reports 200; expenses and every admin page 403; sign-out of another person 403. A doctor-only login was not separately created |
| Clinic Admin (East) navigation | **Yes** | Team pages, expenses, reports 200; the Roles page 403 |
| Owner | **Yes** | Everything above; reasons, security activity, branch matrix |

Responsive: no horizontal overflow measured at 1440, 1280, 1024, 768, 390 and 360 on Overview, Doctors, Staff list, Staff profile, Sign-in access, Invitations, Access by branch and Security activity (measured before the last small additions of reason fields and a notice; seen at phone width afterwards, not re-measured at every width).

Console: no errors recorded on the pages visited.

Screenshots were captured in the browser pane during the run (suspend modal with the required reason, seat-limit banner, sign-in access list at phone width); they are not stored in the repository.
