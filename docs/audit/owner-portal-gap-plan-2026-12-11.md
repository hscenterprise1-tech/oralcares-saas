# Owner portal: what exists, what is missing, build order (11 Dec 2026)

Compared with the owner's A-to-Z specification. Checked from routes, pages and services; "Done" means the screen and backend exist, not that every line of the specification was re-tested.

## Status

| Area | State | What is missing |
|---|---|---|
| Command Center | Partly | Date range and doctor filters; dental operations numbers |
| Calendar, queue, waiting-room TV | Done | Chair-wise view |
| Patient directory, registration | Done | Billed / collected / due columns, outstanding filter |
| Patient 360, dental chart | Done | |
| Dental consultation | Done | |
| Treatment plans | Partly | No clinic-wide list |
| X-ray and imaging | Partly | Upload and viewer exist per patient; no clinic-wide list; no rotate or compare |
| Lab work | Done | Attachments on a lab case |
| Recall and follow-ups | Partly | One recall interval only; no per-treatment rules |
| Billing, payments, refunds, day closing | Done | |
| Outstanding | Partly | Only a report; no ageing (0-30, 31-60, 61-90, 90+) screen |
| Stock, purchases, suppliers | Done | Procedure-wise auto consumption; supplier amount payable |
| Staff, attendance, leave, payroll | Done | |
| Expenses | Done | |
| Approvals | Partly | Deletions and voids only in one place; leave and expense approve on their own pages |
| Tasks | Missing | |
| WhatsApp, notifications | Partly | No single list of sent and failed messages with retry |
| Reports | Partly | Stock reports; Excel and PDF export |
| Branches, rooms, floors, roles, settings | Done | |
| Document library | Missing | Documents are only per patient and per staff member |
| Consents | Done | |
| Audit log | Partly | Only access changes are visible; the full trail has no screen |
| Subscription and usage | Partly | Numbers on Home only; no page |
| Data export and backup status | Missing | Report exports only |

## Build order

The approved sidebar stays. New pages appear as tabs inside an existing destination.

1. **Built 11 Dec** (no database change): Treatment plans, X-rays, Money due with ageing, Activity log, My plan. Not in them yet: payment history on My plan, side-by-side X-ray compare, before/after values in the log.
2. **Built 11 Dec** (two new tables: `clinic_tasks`, `clinic_documents`): Tasks, Messages (not reached, waiting, sent, send again), Document library with expiry alert, recall time per treatment. Not in them yet: file evidence on a task, patient picker on a task (file number is typed).
3. **Built 11 Dec** (no database change): Home "Clinic numbers" card with date and doctor filters and treatment work, leave and expenses on the Approvals page, three stock reports, Excel (CSV) and PDF download for every report. Not in them yet: chair-wise view, procedure-wise stock use; the owner's own expenses are still decided on the Expenses page.
4. **Built 11 Dec** (no database change): patient list shows billed, paid and due with a "Money due" filter; Settings → Data & backup (owner only) shows the backup status and downloads the clinic's lists as one ZIP. Reports, Activity log and search boxes redone in the Stock page's style. Not in the download: uploaded files (X-rays, photos, documents).
5. **Built 11 Dec** (four new tables: `patient_family_links`, `patient_advances`, `clinic_packages`, `patient_insurance_claims`): family linking, advance deposit, before/after photos, treatment packages, branch prices, insurance claims, bill and prescription colour, Hindi messages, confirm/cancel by WhatsApp reply (the night summary already existed). Not in them yet: Meta-approved Hindi WhatsApp templates and a "reply CONFIRM or CANCEL" line in the approved reminder template; Services page not yet in the Stock style.

Each step ships with permission checks, tests, and a browser check at phone, tablet and laptop width.
