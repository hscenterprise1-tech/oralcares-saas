# Phase 2 — Branch access matrix

Date: 2026-12-16. Roles are stored **per branch** (`model_has_roles.branch_id`). A person can be Receptionist at Main and Billing Staff at East; each branch enforces its own role at the session's current branch. Phase 2 added the editor, the matrix view and the server-side rules below; the storage model is unchanged.

## Who can see and change what

| Actor | Sees (people, invitations, activity) | May change roles | May unlock / reset / sign out / suspend |
|---|---|---|---|
| Owner | Everyone, every branch | Everyone except themself and (n/a) the owner record; confirmation by Owner Mode | Everyone except themself |
| Clinic Admin, all branches | Everyone, every branch | Anyone except the owner and themself, at any branch they and the person share; needs a recent password confirmation | Anyone except the owner and themself |
| Clinic Admin limited to branches (a branch manager) | Only people placed at one of their branches; only those branches in the matrix | Only at branches they reach, only for people they can see | Only people they can see |
| Doctor, Receptionist, Billing Staff | Nothing (403) | No | No |

"Can see" is `StaffDirectory::canSee`. It is applied again on every write, so a branch manager cannot act on someone at another branch by guessing an id.

## Rules enforced by `BranchRoles::update` (server side)

1. The person must have a login. Profile-only people have no roles to set; their roles are granted when they accept an invitation.
2. Never the clinic owner (holds every role) and never yourself.
3. Every branch named must be one the person is placed at **and** one the manager reaches.
4. Every role named must be one of the four clinic roles.
5. At least one role must remain overall, otherwise "switch access off instead".
6. If the change moves the login into or out of a doctor role, the plan's seats are checked under the clinic's row lock; a refusal changes nothing (all-or-nothing transaction).
7. Each branch whose roles changed is audited as `access.roles_changed` with actor, clinic, branch, and `from`/`to`.

## Worked examples (each is an automated test)

| Situation | Result |
|---|---|
| Owner sets Receptionist at Main and Billing at East for one person | Main: appointments open, reports 403. East: reports open, appointments 403 |
| Set a role at a branch the person does not work at | Refused, nothing changed |
| Set an unknown role (e.g. "Master Admin") | Refused |
| Remove every role | Refused |
| East manager, person works only at Main | 403 |
| East manager, person works at Main and East; tries Main | Refused; East entry can be changed, Main entry stays as it was |
| Manager without a fresh password confirmation | 403 |
| Receptionist | 403 |
| Doctor seats full, change a Receptionist to Doctor | Refused; nothing changed |
| A Doctor becomes Receptionist | Seat freed; the next change into Doctor then succeeds |

## Branch-limited visibility elsewhere

The same visibility applies to the Doctors directory, Sign-in access, Invitations, the Team overview counts and Security activity: a branch manager never sees someone placed only at another branch. Tenant isolation (another clinic's people are never reachable by id) is covered by existing tests (`LoginAccessTest › another clinic's staff record cannot be reached by id`).

## Open point

Branch assignment of *people* (who works where) is edited on the staff form, as before. The matrix page is read-only on purpose; role changes happen from the person's profile ("Change roles" beside Branches).
