# Dental Phase 3: go live and run the first clinic

Status: **proposed, not started.** Written 23 Dec 2026. Nothing here is built yet.

**Start gate:** implementation does not begin until Phase 2's real-world blockers are resolved: the real phone test, real WhatsApp delivery through Meta and a real ClamAV scan (`dental-phase-2-closure-handover.md`, section 1). Whatever server and Meta setup those need is reused by W1 and W2.

This is **Dental** Phase 3. The Company Portal's own "Phase 3, Super Admin Command Center" is a separate workstream (`COMPANY-PORTAL-PHASE-ROADMAP.md`) and is not part of this document.

## Goal

One real dental clinic uses OralCares for its daily work, on a real server, with real WhatsApp messages, and its cash matches the Day Closing.

Phase 2 built the product. Phase 3 does not rebuild it. It puts it in production, connects the outside services, and fixes what real use shows.

## Kept as it is

- Laravel 12 + Inertia + React, one application, one database per deployment, clinic isolation by `clinic_id`, branch reach, patient reach, Owner Mode, audit rules.
- Existing modules, dashboards, New Case and Repeat Case flows. No redesign.
- WhatsApp only for patient messages. No SMS.
- Physio is not changed.

## Out of scope

Physio changes, Company Portal features, a 3D tooth chart, offline or hybrid mode, custom roles beyond the present matrix, mobile apps.

## Workstreams

Each one is finished end to end, with tests, a browser check, a security check and a short handover, before the next is called done.

### W1. Production foundation

Server, domain `oralcares.in` with wildcard DNS and TLS, MySQL 8, queue workers, scheduler, ClamAV, encrypted backups with a restore drill, error alerts without patient data.

Needs from the owner: approval to buy a server, access to the domain's DNS.

Accepted when:
- A clean install from an empty database opens every Clinic and Company page without a server error.
- A file containing the EICAR test string is refused by the real ClamAV daemon.
- A backup taken on the server is restored into a second database and the row counts match.
- `php artisan security:production-check` passes.
- Killing a queue worker or the database raises an alert.

### W2. Live WhatsApp

Meta number, access token, app secret, webhook, approved templates in English and Hindi, consent at the desk, STOP.

Needs from the owner: Meta Business account, a phone number for the clinic sender, a public HTTPS address (W1), two consenting test phones.

Accepted when, on real phones:
- Each automated message type arrives once, and its status moves to delivered and read.
- CONFIRM and CANCEL change the right booking. STOP ends further messages.
- A rejected send shows its reason and can be retried once.
- Two test clinics on the common number never see each other's replies.

### W3. New clinic setup, start to first bill

Deal won, trial, provisioning, owner invite, setup wizard, staff invites, first patient, first payment. Run on staging exactly as a clinic would.

Depends on W1 (mail, queues, subdomains).

Accepted when:
- A person who has not seen the product finishes setup without help from a developer.
- Every earlier finding from the demo walkthrough and the trial flow check is either fixed or listed with the owner's decision to leave it.
- No step needs a database edit.

### W4. Pilot clinic

Real patients at one clinic: opening data, training for reception and dentist, a support route, a daily check.

Depends on W1 to W3. Needs from the owner: the clinic, its consent, its opening data.

Accepted when:
- Ten working days of use with no open critical or high defect.
- Day Closing matches counted cash on each of those days.
- A restore drill has been run on that clinic's real backup.

### W5. Gaps carried over from Phase 2

| Item | Needs |
| --- | --- |
| Dental lab attaches a file to its order | Migration approval |
| Version history of a corrected lab or imaging result | Migration approval |
| Record the branch of a file added straight to a patient record (branch limits are approved and built; such a file names no branch) | Migration approval |
| Staff are told in the app only, not outside it | Owner's decision |
| Automated screen tests | Approval for a test dependency |

The pilot (W4) decides which of these come first.

## Order and milestones

1. **M1** W1 on a staging server.
2. **M2** W2 on staging with real Meta delivery. Template approval is outside our control, so submit templates at the start of M1.
3. **M3** W3 on staging.
4. **M4** Production release and pilot start.
5. **M5** Pilot exit and the decision to sell.

No dates are given: server purchase, Meta approval and the pilot clinic are the owner's and Meta's time.

## Working rules

- Separate worktree and branch (`dental-phase-3`), started from the committed Phase 2 closure branch.
- No migration, merge, push or deployment without the owner's approval.
- A real-world check that has not been run is written as pending, never as passed.
