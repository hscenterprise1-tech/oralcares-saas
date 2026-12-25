# Phase 2 — Known limitations and open items

Date: 2026-12-16 (updated after the final blocker-resolution pass). Listed so nothing is hidden. "Blocker" means it stops the phase being called closed; "decision" means the owner chooses; "note" is for the next reader.

## Blockers to closing the phase

| # | Item | Why it blocks | What clears it |
|---|---|---|---|
| B1 | The Phase 2 migration has not been run on the development database | The employee ID, designation, employment type and emergency-contact fields cannot be saved there until it is. By instruction it is not run until the owner approves | The owner's approval, then the single command in the migration plan |
| B2 | Final approval of the Phase 2 closure by the owner | Required by the brief | The owner's written approval |

## Resolved in the final pass (no longer blockers)

| # | Item | Resolution |
|---|---|---|
| R1 | Three `FinancialRaceTest` failures (workers got 403) | Real cause found: the test's Clinic Admin workers never confirmed their password, and the sensitive-action gate for Clinic Admins (`OwnerMode::requireForSensitiveAction`, commit `8c3373a`, 2026-12-10) postdates the test (2026-10-30). The uncommitted expense-controller changes from another session were **not** the cause. Fixed in the test only (`withAdminConfirmed`); the security rule is untouched. 7/7 pass on isolated MySQL |
| R2 | Typed reason not captured (was D2) | Required for suspend / deactivate / resign, optional for sign-out / unlock / reactivate; links refused; see login-security document |
| R3 | Physio permissions in Dental role definitions (was D1) | Kept, module-gated, now also refused at the route; see role-permission document |
| R4 | Invitations could go to someone with no role | Found in a browser journey (the person joined and every page was 403); now refused with a clear message |
| R5 | A refused reactivation (no free seat) showed nothing on the page | A page-level notice now says so |

## Decisions for the owner

| # | Item |
|---|---|
| D3 | The lockout is 5 wrong passwords then 60 seconds, as it was. Phase 2 makes it visible and unlockable but did not change the policy. |
| D4 | The test helper `withAdminConfirmed` assumes Clinic Admin password confirmation stays required for expense payment, approval and rejection. If that policy changes, the three tests change with it. |

## Limitations

1. **Active sessions need database sessions.** The "N devices signed in" figure and deleting sessions work only when `SESSION_DRIVER=database` (the development setting). With file or cookie sessions the count is omitted and sessions cannot be deleted; a suspended login is still refused on its next request. Confirm the production `.env`.
2. **Lock state needs a shared, persistent cache.** It lives in the cache. With the `array` store nothing persists between requests, and with several servers it needs a shared store (database, Redis). The QA server had to use `file`.
3. **Mail.** Invitation and password-link emails use the configured mailer. On `log` nothing is delivered (the page says so); production needs SMTP and a queue worker, as already in the go-live list.
4. **Seat counting under MySQL only.** The concurrency proof is MySQL 8 (REPEATABLE READ). It has not been run against MariaDB, PostgreSQL or a clustered setup.
5. **Concurrent seat allocation is not a browser journey.** Two requests landing in the same millisecond cannot be driven from a browser. It is proven by `StaffSeatRaceTest` on MySQL (and fails without the fix). The browser journey covers the nearest real thing: two stale tabs, one free seat; the second is refused with the plan message and takes no seat.
6. **Typed reason is free text.** A link is refused and the form warns against passwords, but a password typed as plain words would be stored. The audit scrub works on key names, not typed text.
7. **Branch-manager role editing** is browser-run for an East-only Clinic Admin (visibility, refusals). Editing roles as that manager is covered by automated tests.
8. **Role editor** is per person. There is no bulk change and the matrix page is read-only.
9. **Security activity** shows the latest 100 events a viewer may see; it is not an export or long-term archive.
10. **Same hostname, different QA servers share cookies** (known trap). Phase 2 QA used `phase2.localhost`.
11. **QA plan limits were raised in the isolated QA copy only** (max users 10, doctors 2, staff 6 for the seat journey, branches 3) to let real flows run. No real plan, price or billing rule was changed.
12. **Migration not verified against production-sized data.**
13. **Responsive check** was measured before the last small page changes (reason fields, notices); those use the existing responsive primitives and were seen at phone width in the browser, but were not re-measured at every width.

## Not done in a browser

Concurrent seat allocation (R) — MySQL test only (see 5). Everything else in journeys A–T was browser-run; the evidence document has the table.
