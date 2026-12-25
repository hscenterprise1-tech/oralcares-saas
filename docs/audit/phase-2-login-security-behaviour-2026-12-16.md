# Phase 2 — Login lifecycle and security behaviour

Date: 2026-12-16. What the system does, and what has been tested (automated = SQLite in-memory Pest; browser = isolated QA copy at `phase2.localhost:8765`, SQLite file, database sessions).

## Lifecycle

| Step | Behaviour | Evidence |
|---|---|---|
| Invite | One-time link, 64-char random token, only its SHA-256 is stored, expires in days; one open invitation per person (a new one retires the old) | automated |
| Resend | New link to the same address; earlier link stops working; refused when the person already has a login, has no email, or the plan has no seat | automated |
| Cancel | Link stops working | automated, browser (Invitations page) |
| Expiry | Expired invitations are listed as Expired and can be resent | automated, browser |
| Accept | Takes a seat inside the clinic lock; refused (nothing created) if the plan filled meanwhile | automated (existing) |
| Password link (admin-sent) | Emailed to the person's own address only; never shown to the manager; 60 minutes; works once; limited per person | automated, browser |
| Password choose (reset or setup) | One time. For a **reset**, every open session of that login is deleted at once and the count is audited | automated, browser (K) |
| Suspend / deactivate / resign | The login is refused on its next request **and** its sessions are deleted and remember-me rotated; audited `access.sessions_revoked` with the reason. Someone who also works at another clinic keeps sessions that belong there (the per-request refusal still holds them out), audited `kept_for_other_clinic` | automated, browser (G, H) |
| Reactivate | Takes a seat only if one is free; does not touch sessions; the person signs in again | automated, browser (I) |
| Sign out everywhere | Deletes all sessions, rotates remember-me, ends sessions at every clinic the person works at (stated in the confirmation); refused for yourself and the owner | automated, browser (L) |
| Last login, status, active sessions | Shown per person. "N devices signed in" is shown only when sessions are stored in the database (the production setting); otherwise it is simply omitted | browser |

## Locked accounts

- Sign-in allows 5 wrong passwords per email and address, then locks for 60 seconds (existing `ClinicLoginRequest`).
- Phase 2 records each failing source in a small cache registry (`SignInLocks`): email hash → list of throttle keys, at most 20, 24 hours. It holds **no password and no IP address**; it holds only the throttle keys the limiter already used.
- The lockout is audited once (`auth.locked_out`).
- Sign-in access shows a **Locked** pill, a filter, the number of wrong passwords and how long it has left. A manager who may see the person can **Unlock** after a confirmation: the throttle keys are cleared, the person can try straight away, the password is untouched, and `access.unlocked` is audited with the number of failed attempts. Refused for yourself, for a doctor/receptionist/billing user (403) and for someone at a branch the manager does not reach.
- Browser journey S: five wrong passwords → Locked shown → Unlock through the real menu and modal → the same person signs in (HTTP 302).

## Other security properties

| Property | Behaviour |
|---|---|
| One-time links | Single use; a second use shows the "invalid" page |
| Token storage | SHA-256 only; plaintext only in the email |
| Rate limiting | Sign-in per email+address and per address; password links per person; unlock/branch-role endpoints throttled |
| Secrets in logs | The audit writer scrubs keys that look like password, token, secret, otp, pin, hash, key, credential, authorization or cookie. Tests assert the audit context after a reset contains neither the link nor the password, and the lock view carries neither the password nor any address |
| Authorisation | Owner / Clinic Admin only; branch managers limited to their branches (see branch-access matrix) |
| Sensitive actions | Role changes need Owner Mode (owner) or a recent password confirmation (Clinic Admin) |

## Audit events (actor, target, clinic, branch, action, before/after, time; never secrets)

`access.roles_changed` (per branch, from/to) · `access.sessions_revoked` (reason, count, kept_for_other_clinic) · `access.unlocked` (failed attempts, released) · `access.password_link_sent` · `auth.password_link_issued` · `auth.password_set` (via, sessions_ended) · `auth.locked_out` · `auth.failed` (existing) · `staff.status_changed` (from, to) · `staff.employee.updated` (changed fields, from/to) · invitation events. The **Security activity** screen lists them in plain words and is itself scoped by branch.

### Typed reason (added 2026-12-16)

One field, `reason`, 5 to 300 characters after trimming, on every access-changing action:

| Action | Reason |
|---|---|
| Suspend / deactivate / resign (Sign-in access menu, staff profile buttons, or the staff form when its status changes to one of these) | **Required.** The action someone may later have to explain. |
| Sign out of all devices, unlock, reactivate | Optional. Routine and reversible, so no daily friction. |

It is kept as typed in the audit trail (`staff.status_changed` and `staff.updated` as `reason`; `access.sessions_revoked` and `access.unlocked` as `note`) and shown in Security activity as "Reason: …". A pasted link (`http(s)://`, `www.`, `/invitation/…`, `/password…`, `/reset…`) is refused by the server, and the form tells people never to type a password. No password, token or link was found in any audit context (key scrub plus tests). Residual risk: it is free text, so a person who types a password in words rather than a link would store it; the scrub works on key names, not typed text.

### Invitation needs a role (added 2026-12-16)

A browser journey showed a person invited with no role could accept and then be refused everywhere. "Send invitation" and "Send again" now refuse until the person has a role (message tells the manager to edit the staff record first).
