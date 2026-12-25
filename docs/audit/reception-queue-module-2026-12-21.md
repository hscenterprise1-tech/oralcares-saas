# Reception and Queue / Check-in (Dental Phase 2, 21 December 2026)

No migration, no staging or production change, nothing committed. **No browser audit** (deferred until all Dental modules are done), so no screen has been seen on a real display. Release: **NOT READY**.

Screens before the rebuild: `C:\Projects\oralcares-backups\reception-ui-before-rebuild-2026-12-21`.

## Screen inventory

| Screen | Route / file | This round |
|---|---|---|
| Front desk home | `clinic.reception`, `FrontDesk/Index` | Rebuilt: header with New Case and Repeat Case, figures, patient flow, side cards |
| Patient flow board and rows | `components/QueueBoard`, `QueueRow` | Rebuilt; one row component for the desk and the Queue page |
| Queue | `clinic.queue`, `FrontDesk/List` | Rebuilt; now has row actions and doctor, floor and room filters |
| Waiting / with doctor / done / not present lists | `clinic.reception.list`, same page | Rebuilt |
| Change priority, move to another queue, cancel visit | `components/QueueDialogs`, `QueueRow` | Rebuilt |
| Needs attention, appointments, doctors, lab cases, follow-ups, payments due | `components/SidePanels` | Rebuilt as cards |
| Waiting-room TV | `public.queue-screen`, `Public/QueueScreen` | Improved: rings and redraws on each call and second call (after "Turn sound on"), shows the floor |
| New Case, Repeat Case, patient search | `Clinic/Reception/intake/*` | **Unchanged** (approved design and workflow) |
| Collect payment, day closing | `CollectDialog`, `DayClosingDialog` | Unchanged: shared with Billing, Dashboard and consultations |
| Desk-run dental and physio visit pages | `clinic.desk-dental.*`, `clinic.desk-physio.*` | Unchanged: clinical screens, for the doctor-side module |
| Visits list | `Visits/Index` | Unchanged, old design: not in this module's list |

## Workflows

Check-in (new, repeat, booking, walk-in), call, call again, not present, back to queue, priority, move to another doctor before the consultation, cancel, waiting-room display. Floors come from the queue entry; rooms from where the doctor sits today. A patient is moved between doctor queues of one branch, not between branches.

## Gaps found and fixed

| Gap | Fix |
|---|---|
| A booking made at another branch could be checked in at this one | Refused |
| Queue actions were not in the security audit; with no staff record the history named nobody | Every move is audited with the signed-in user; ids only |
| The Queue page had no actions and no doctor, floor or room view | Added |
| The Queue page did not put emergencies first, unlike the desk | Same order |
| The second page of "Not present" was empty | Ordered by a column that has a value |
| The TV did not notice a second call | It does |

Checked and found correct: desk patient search is limited to the member's branches; a doctor without the desk permission cannot open the desk or its queue; the TV carries token numbers and doctors only; money is sent only to members with billing permissions.

## Permissions

`queue.manage` plus the front desk workspace opens the desk. Call, call again, not present and back to queue also need the Queue module. Billing data needs `billing.view` or `payment.collect`. Settings and the owner's role overrides are unchanged. A doctor's own "call next" is unchanged.

## Known limits

1. No browser audit; the frontend has no automated tests.
2. The waiting-room link is signed but never expires and cannot be revoked. Revocation needs somewhere to keep a key, which is likely a migration.
3. The desk and Queue lists order by priority then check-in time; the TV and "call next" also honour a booked slot time, so their order can differ for an on-time booked patient.
4. TV sound needs one tap on that screen after each reload (browser rule). It refreshes every ten seconds.
5. The rebuild also changes how a physiotherapy desk looks; its behaviour is the same.
6. MySQL concurrency tests were not run.

## Tests

| Run | Result |
|---|---|
| Reception folder after the backend fixes | 200 passed |
| New `ReceptionPhaseTwoTest` | 9 passed |
| Targeted regression (Reception, Appointments, Consultations, Dental, Patients, Portal, Security, Communication, WhatsApp, Foundation, Shell, Staff, Governance, Visits, Treatments, Tenancy, Cases, Billing) | 2,256 passed, 2 skipped (environment-dependent), 0 failed |
| Production build | succeeds |
| TypeScript | only the 18 older errors in `resources/js/ovs/` |

One existing test changed: `QueueScreenTest`, because the screen's payload has two new fields. The scope is wide because the queue state machine, which now writes the audit, is also used by consultations and the dashboard. The full suite was not run.
