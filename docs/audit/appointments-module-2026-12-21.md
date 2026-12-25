# Appointments module — rebuild, isolation and the three missing features (21 December 2026)

No migration, no staging or production change, nothing committed. **No browser audit** (deferred until all Dental modules are done), so no screen has been seen on a real display. Release: **NOT READY**.

## Screens

Rebuilt to the Dashboard design: calendar header and today's figures; day, week and month; list; by doctor; by chair; new, reschedule, cancel and details; doctor availability and find next; leave page; waiting list; settings; online booking and confirmation. Patient appointment history is Patient 360 → Appointments. Holidays stay in Branches. New Case and check-in keep the approved intake; Repeat Case steps were rebuilt in the Patient Management round.

## Edit appointment

`PATCH /clinic/appointments/{appointment}` (`appointment.manage`), form data from `GET …/edit-options`.

- Changes date, time, length, doctor, branch, chair or room, service, notes; a new case's name and mobile; an optional reason.
- A new time, length, doctor or branch is checked by the same rules as booking (hours, break, holiday, leave, double booking, buffer, chair). A chosen chair must be free.
- The member must hold the target branch and may open the patient; a doctor only their own reach.
- The form shows before and after and saves only on "Confirm and save".
- A move counts as a reschedule: counter, timeline entry, patient message and reminders follow.
- The patient on a booking is not changeable: cancel and book again, or link a new case. One occurrence of a series is edited; moving a series stays with Reschedule.

## Reminders

Page `/clinic/appointments/reminders`, over the existing patient message queue and WhatsApp delivery (no second system).

- Status: Pending, Sent, Failed (with reason), Cancelled.
- **WhatsApp only.** A reminder that cannot go fails with the reason; no SMS or e-mail fallback.
- Actions (`appointment.manage`): don't send, queue again, retry a refused one on the same message.
- Settings (`settings.manage`): first reminder on or off, how long before (2–48 hours), second reminder two hours before. Changes apply to reminders queued afterwards.
- One reminder per appointment and time (unique key). Reschedule and cancel withdraw it; a change that keeps the time queues the same one again.
- Automatic retry: three attempts by the existing send job.

### Reminder sender (owner's decision, 21 December)

On the WhatsApp page (`settings.manage`) the owner picks **Use My Clinic WhatsApp Number** or **Use OralCares WhatsApp Number**. Same queue and delivery for both; no migration.

- Asking for an own number no longer changes the sender in use. After OralCares activates it, the owner selects it.
- An unavailable sender is never replaced by the other: the reminder is skipped with the reason.
- Consent is required for every appointment reminder, even where the clinic does not require it for other messages. A valid mobile is required.
- Log: clinic, status, provider message id and the number used are on `clinic_whatsapp_messages`; the sender mode is on the patient message (`notifications.metadata.sender_mode`). A dedicated column would need a migration.
- **Common-number replies:** a reply goes to the clinic whose message it answers, else to the only clinic that ever wrote to that phone. With several clinics and no quoted message, no clinic sees it, and a typed "CONFIRM" does nothing.
- A clinic already switched to "own" by an earlier request, with no connected number, sends nothing until the owner selects the OralCares number.

## Cancellation and reschedule history

Page `/clinic/appointments/history` (`appointment.view`); CSV export needs `reports.view` as well.

- By appointment, patient, doctor, kind of change and dates (the last 90 days unless one appointment or patient is chosen); at most 500 events per view.
- Before and after, reason, who, when. No mobile numbers in the page or the file.
- Kept as `activities` rows. The security audit log records ids and field names only, never names or reasons.
- **Limit:** changes made before this release were not kept in detail. They are listed from what the booking records, with "Not recorded" for what is unknown.
- A doctor sees their own reach only; the working branch only.

## Fixed along the way

- Doctor isolation: leave bookings, waiting list, cancel message, today's figures, duplicate warning, another doctor's new-case booking, leave page list, contact withholding.
- A reminder was lost, not moved, when a booking changed doctor but kept its time.
- The clinic's reminder lead time was stored at onboarding and in WhatsApp settings but ignored (always 24 hours). It is now used.

## Known limits

- A reminder that was never attempted (WhatsApp off, no consent, no number) shows as Failed with the reason and cannot be retried, only one it refused; after fixing the cause, a reschedule queues a fresh one.
- Moving an appointment to another branch is done in Edit; free times are shown only for the branch on screen, another branch's time is checked on save.
- The frontend has no automated tests.

## Tests

Targeted only; the full suite was not run.

| Run | Result |
|---|---|
| Appointments, Communication, WhatsApp, Reception, Security, Staff, Shell, Foundation, Governance, Patients, Portal, Onboarding, Communication Hub | 1,691 passed, 2 skipped, 1 failed (a clinic without WhatsApp got `failed` instead of `skipped`); fixed, then the 212 tests of Appointments, Communication, WhatsApp and every file using the sender passed |
| After the sender change: Appointments, Communication, WhatsApp and every file using the sender | 276 passed, 2 failed (tests of the older rules); updated, then WhatsApp and reminder tests 40 passed |
| Production build | succeeds |
| TypeScript | only the 18 older errors in `resources/js/ovs/` |

## Completion report (21 December, final verification)

**Status: development complete. Release NOT READY.**

### Implemented
Calendar (day, week, month), list, doctor and chair views; booking, edit, reschedule, cancel; availability, leave, waiting list, online booking; reminders page and settings; cancellation and change history with CSV; owner's choice of WhatsApp sender.

### WhatsApp verification

| Item | Evidence (automated) |
|---|---|
| Clinic number and common number | Reminder sent through each with a faked Meta reply; provider id, connection and sender mode recorded |
| Sender unavailable | Skipped with the sender's reason for reminder, confirmation, reschedule and cancellation; the other number is not used |
| Consent | Reminders always need it; other messages follow the clinic's opt-in setting; a valid mobile is required |
| Duplicates | One reminder per appointment and time; one delivery per message |
| Sender mode logging | `notifications.metadata.sender_mode` |
| Common-number replies | Quoted message, else the only clinic that wrote; otherwise nobody |
| Isolation and logs | Another clinic's reminder is not found; the owner's log holds only their clinic |

Found in this verification and fixed: with an unconnected sender, confirmation, reschedule and cancellation messages reported "no provider for channel" (e-mail or SMS) instead of the sender.

### Tests
Appointments, Communication, WhatsApp and nine other files that use the messaging code, after the last code change: 306 passed, 1 failed. The failure expected no log row for an unconnected own number; the rule now is a skipped row with its reason. After that update the WhatsApp folder passed (33). Reason for the scope: the sender code is shared. Full suite not run. No frontend automated tests. Last production build: passed, after the last frontend change.

### Remaining blockers
1. No browser audit.
2. No message has ever been sent to the real Meta API.
3. A template is recorded as "approved" when OralCares staff save it; nothing checks Meta's approval. An unapproved name fails at send time.
4. One Meta app secret verifies all webhooks: numbers under another Meta app cannot report back.
5. The `patient_merges` migration (Patient Management) is still not run.

### Real Meta testing needs
- Verified Meta Business account and app; a common number, and one clinic number for the "own" path, with phone number id, business account id and a permanent token.
- Templates approved in Meta with the same names, variable order and language as registered here.
- Public HTTPS URL for `/webhooks/clinic-whatsapp`, `clinic` verify token and app secret in the environment.
- Scheduler and a queue worker on the `notifications` queue.
- A test patient with consent and a test phone. Check: send, delivered, read, failure, quoted reply, typed reply, CONFIRM and CANCEL.

### Browser audit pending
Every calendar view; booking, edit (review step), reschedule and cancel dialogs; details; reminders page and settings; history, filters and CSV; WhatsApp sender choice and warnings; doctor, receptionist and owner logins; phone, tablet and desktop widths.
