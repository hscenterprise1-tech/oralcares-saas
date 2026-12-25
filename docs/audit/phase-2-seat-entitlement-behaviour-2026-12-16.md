# Phase 2 — Seat and entitlement behaviour

Date: 2026-12-16. No price, plan limit or billing rule was changed. Dental Standard is ₹2,500 per month, GST-inclusive, with 2 doctor logins, 3 staff logins and 1 branch; those numbers live on the subscription and in `ResourceLimitService`, not in Phase 2 code.

## What holds a seat

A seat belongs to an **active clinic membership whose staff record is not inactive, suspended or resigned** (`ResourceLimitService::seatHolders`). Therefore:

| Situation | Seat? |
|---|---|
| Profile with no login (staff or doctor) | No |
| Invitation sent, not accepted | No (checked again, under lock, when accepted) |
| Active login | Yes: a doctor seat if it holds the Doctor role (or is the owner working as a doctor); otherwise a staff seat |
| Suspended / deactivated / resigned | No: the seat is released |
| Reactivated | Takes a seat again **only if** one of that kind is free (refused otherwise; the person stays off) |
| Owner | One staff seat (a doctor seat too if the owner practises) |

Limits: doctors ≤ allowed doctors; staff ≤ allowed staff; all logins ≤ allowed users. Allowed = plan + active add-ons (`additional_doctors`, `additional_staff`, `additional_users`, `extra_branch` for branches). An add-on that is switched off adds nothing.

## Every way a seat can be taken goes through one check

`ResourceLimitService::assertSeatAvailable`, inside the transaction that grants it:

1. accept an invitation;
2. reactivate a login (status endpoint and the staff form);
3. move a login into the Doctor role from the staff form;
4. move a login into or out of the Doctor role from the new per-branch role editor.

It first locks the clinic's row (so grants for one clinic take turns), then counts with locking reads.

## Defect found and fixed in Phase 2

The docblock promised locking reads, but only the **outer** query locked. The nested subqueries (the staff record's status, and the role holders) are read from the transaction's older snapshot on MySQL's default REPEATABLE READ. When several grants raced, the second grant could still see the first person as "switched off" and over-grant.

Reproduced on real MySQL 8: three doctors reactivated at once on a plan with one free doctor seat gave **four doctors on a two-doctor plan** (three grants). With the fix the same race grants exactly the free seats. The fix adds locking reads to those subqueries, only on the enforcement path (`locking: true`), not for dashboards and counts. SQLite cannot show this bug at all, which is why the proof is a MySQL test (`tests/Concurrency/StaffSeatRaceTest.php`) and why the SQLite suite was not accepted as evidence.

## Tests

| Behaviour | Test |
|---|---|
| Counting by seat; invitation holds none; suspended holds none; other clinics don't count | `SeatEntitlementTest` (existing) |
| Deactivate frees, reactivate retakes, refused when full, staff form same limit | `SeatEntitlementTest` (existing) |
| Role conversion into Doctor needs a free doctor seat | `SeatEntitlementTest`, `AccessSecurityTest` (branch editor, both directions) |
| Profile-only people created/reactivated with every seat taken | `SeatEntitlementTest`, `LoginAccessTest` |
| One doctor profile when enabling a login (no duplicate) | `LoginAccessTest` |
| Add-on doctor/staff/user seats raise limits; inactive add-on adds none; extra branch | `SeatEntitlementTest` (new) |
| Late acceptance after the last seat was taken | `SeatEntitlementTest` (existing) |
| Concurrent grants on MySQL | `StaffSeatRaceTest`: one free doctor seat / three requests → one granted; no free seat / two requests → none; five staff requests with two free → two granted, all-login cap holds |
