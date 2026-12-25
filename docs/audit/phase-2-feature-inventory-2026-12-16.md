# Phase 2 — Feature inventory (Staff, Doctors, Login access, Roles)

Date: 2026-12-16. Status: **B** = built in Phase 2, **E** = existing and kept, **X** = existing and extended. "Tested" names the strongest evidence; see the evidence document for what was and was not run in a browser.

## Ten screens

| # | Screen | Route | Status | Contents | Tested |
|---|---|---|---|---|---|
| 1 | Team overview | `/clinic/admin/team` | B | People, logins, invitations, expiring registrations, seats vs plan, recent changes | automated, browser, widths |
| 2 | Doctors directory | `/clinic/admin/doctors` | B | Registration state (valid / expiring / expired / none), schedule and fee gaps, branch and sign-in filters, search; fee hidden from branch managers | automated, browser, widths |
| 3 | Staff directory | `/clinic/admin/employees` | X | Added Employee ID, designation, employment type; tabs to the rest | automated, browser |
| 4 | Staff profile | `/clinic/admin/employees/{id}` | X | Employment details, emergency contact, branch roles with **Change roles** | automated, browser |
| 5 | Doctor profile | same, Professional / Services / Hours tabs | E | Registration, qualifications, specialty, schedule, fee | existing |
| 6 | Sign-in access | `/clinic/admin/logins` | B | State per person, active devices, last sign-in, Locked pill/filter; invite/resend/cancel, password link, sign out everywhere, suspend/reactivate, unlock | automated, browser (G–L, S) |
| 7 | Invitation management | `/clinic/admin/invitations` | B | Waiting / expired / accepted / cancelled, sender, dates, resend, cancel; link never shown | automated, browser |
| 8 | Role and permission management | per person: Change roles; role screen under Settings | X | Per-branch role editor; the role/permission screen is existing | automated, browser |
| 9 | Branch access | `/clinic/admin/branch-access` | B | Per branch who works there with which roles; owner shown once; unplaced people | automated, browser, widths |
| 10 | Security activity | `/clinic/admin/security-activity` | B | Plain-language trail, filter by type, search by name, branch-scoped | automated, browser, widths |

All ten use the approved Owner-dashboard visual language (page header with icon, rounded surface lists, pills, filter button beside search). Each has a title, summary line, filters or search where a list can grow, an empty state with a clear action, confirmations before destructive actions, and no horizontal overflow at 1440, 1280, 1024, 768, 390 and 360 px (measured in the browser; Team overview, Doctors, Sign-in access, Staff, profile, Invitations, Access by branch and Security activity).

Loading and error states: pages are server-rendered Inertia pages (no deferred data), so there is no spinner state; a failed action returns to the page with the server's message. Where a refused change leaves the page unchanged (role editor, seat limit), the message is shown as a notice.

## Team-management lifecycle

| Capability | Status |
|---|---|
| Add / edit staff and doctors; profile-only people (no login) | E |
| Employee ID (unique per clinic, trimmed, upper-cased, optional), designation, employment type, joining date, emergency contact | **B** (needs the migration) |
| Department, staff type, qualifications, registration, specialty, schedule, availability, consultation fee | E |
| Activate, deactivate, suspend, resign/archive, **rejoin** (reactivate) | E, audited; **X**: sessions ended on switch-off |
| Branch assignment (staff form) | E (Branches module) |
| Doctor profile reused when a login is enabled (no duplicate) | E, now tested |

## Login lifecycle and security

Invite, resend, cancel, expiry, password link, sign out everywhere, suspend/reactivate, last login, status, **active sessions**, **locked accounts with inspect and unlock**, session invalidation after suspension and after password reset, one-time links, token expiry, rate limiting, no secrets in logs, audit trail. Details: `phase-2-login-security-behaviour-2026-12-16.md`.

## Roles and branches

Four clinic roles (Clinic Admin, Doctor, Receptionist, Billing Staff), per-branch assignment, per-branch role editor, branch-limited managers, backend enforcement on every Team route. Details: role-permission and branch-access matrices.

## Plan and seats

Seat accounting, add-on seats, deactivation releasing seats, profile-only people holding none, concurrent allocation hardened (a real race defect was found and fixed). Details: `phase-2-seat-entitlement-behaviour-2026-12-16.md`.

## Typed reasons, role-before-invite, physio route gate

Required typed reason for suspend / deactivate / resign, optional for sign-out / unlock / reactivate; no invitation without a role; Dental clinics refused (403) on physio-only permissions at the route. Details: login-security and role-permission documents.

## Security fix found in an existing endpoint

`EmployeeInvitationController` store/revoke let any manager act on any invitation in the clinic; they now require the manager to be able to see that person (`StaffDirectory::canSee`), so a branch manager cannot invite or revoke for another branch.

## Not part of Phase 2 (left alone)

Physio roles and screens, Company portal, clinic/branch setup (Phase 1), billing and pricing rules, approved sign-in pages.
