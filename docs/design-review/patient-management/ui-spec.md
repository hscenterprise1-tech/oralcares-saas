# Patient Management — UI/UX specification (rebuild, 17 December 2026)

Reference: the Dashboard (`pages/ClinicPortal/Dashboard`). Backend rules stay; screens are rebuilt.

## 1. Design language (taken from the Dashboard)

| Element | Rule |
|---|---|
| Canvas | the portal's pale mint; no extra page backgrounds |
| Page header | mint hero with the teal smile line (`apple-hero`): eyebrow, title, one line of context, actions on the right |
| Card | white `apple-card`, radius 22px, soft teal shadow |
| Card heading | 40px gradient icon tile, 15px bold title, optional count chip, actions right |
| Section label | 13px uppercase, tracked, slate |
| Figures | `AppleStat`: tile, label, large tabular number, one line of detail |
| Text | ink `#1D1D1F`, secondary `#6E6E73`; nothing below 12px |
| Buttons | pill, 40px (44px touch); one teal primary per view; white secondary; red only to destroy |
| Inputs | 44px, rounded 14px, teal focus ring; label above, required mark, error below |
| Status | pill chips with words, never colour alone |
| Lists | table from `lg`; cards below it. No sideways scrolling |
| Dialogs | centred; sm 440 / md 560 / lg 720 / wide 1120; icon tile in the heading; footer: Cancel left of the action |
| States | skeleton while loading; empty says what is empty and the next step; error says nothing changed and offers retry |

## 2. Screens

| Screen | Layout | Actions | Who |
|---|---|---|---|
| Directory `/clinic/patients` | hero → figures → view tabs + search + Filters + sort → table/cards → pager | New patient, open, check in, edit, Deleted patients, Doctor cover | `patient.view`; figures follow reach; money needs `billing.view` |
| Filters | dialog, grouped: care, patient, dates; applied chips under the toolbar | apply at once, clear all | as above |
| Register `/clinic/patients/create` | hero → sticky section index (desktop) + sections: Identity, Contact, Health, Dental, Consent, Documents → sticky save bar | Save, Cancel (confirms if typed), open existing, "different person" + reason | `patient.create`; Health needs right to record |
| Edit `/{id}/edit` | the same field components, pre-filled; Health only for clinical | Save, Cancel | `patient.edit` |
| Repeat patient (desk dialog) | one search box, recent patients, result cards with last visit | pick → check in | desk |
| Patient 360 `/{id}` | header card (identity, safety, facts, actions) → one tab bar → tab | by permission | `patient.view` + reach |
| Deleted patients `/clinic/patients/deleted` | hero → cards: who, when, why | Restore (reason) | owner |
| Patient settings | hero → tabs: fields, templates; each field a row card | save | settings |

## 3. Patient 360 tabs

Built from the sections the server opens to this member. A tab with none of its sections is not shown.

| Tab | Sections |
|---|---|
| Overview | overview |
| Clinical Records | clinical, physio (medical and dental history, alerts) |
| Dental Chart | dental |
| Treatment | treatment, cases |
| Prescriptions | prescriptions |
| Appointments | appointments, visits |
| Billing | billing |
| Documents | documents, investigations, consents |
| Family | overview (family list) |
| Follow-ups | follow-ups |
| Activity | timeline, communication, requests, audit |

## 4. Dialogs

| Dialog | Content | Guard |
|---|---|---|
| Assign doctor | doctor, reason | `patient.edit` |
| Merge | find the other record → side-by-side comparison → choose the one kept → reason, confirm | `patient.merge` asks; owner decides |
| Undo merge | what returns, what cannot, reason | owner; only while nothing new was recorded on the kept record |
| Branch access | branches where the record is open; open at another; withdraw a share | `patient.edit`; a share is withdrawn only if the branch recorded nothing |
| Delete | what stops, what is kept, reason, confirm | asks owner |
| Restore | what returns, reason | owner |
| Upload document | file, type, title | `documents.manage` |

## 5. Backend additions needed (nothing else changes)

1. Directory figures (deferred).
2. Record comparison for merge.
3. Undo merge — **needs one migration** (`patient_merges.reverted_at`, `reverted_by`; drop the one-merge-per-record unique index). Until it is run, undo is not offered.
4. Branch access list and withdrawing a share (no migration).
5. Deleted patients page.
