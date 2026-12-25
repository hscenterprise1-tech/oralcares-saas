# Clinic size compatibility audit — 17 December 2026

One-doctor clinic to full team, on the one permission-driven dashboard. Audit only: **no application code was changed**. No migration was run for it. Staging and production were not touched. Nothing was committed or pushed.

## Verdict: NOT READY

> Superseded the same day: the gaps below were fixed. See `single-doctor-fixes-2026-12-17.md`.

The patient journey works from registration to the closed day in all six configurations. It is not ready because of **one access gap** (G1: parts of the owner's management open in Doctor Mode without a password) and **one decision only you can take** (G2: a one-doctor clinic has to switch to Owner Mode to register or check in a patient). G3 should be fixed or accepted.

## 1. Configurations tested

| # | Configuration | Logins used |
|---|---|---|
| C1 | Only the owner, who is the doctor | owner (plan: 1 user, 1 doctor, 0 staff, 1 branch) |
| C2 | Owner-doctor + reception | owner, reception |
| C3 | Owner-doctor + reception with extra billing permissions | owner, reception with explicit grants |
| C4 | Owner (not a doctor) + 2 doctors + reception | owner, 2 doctors, reception |
| C5 | Owner + many doctors + many staff | owner, 3 doctors, reception, billing, clinic admin, accountant and X-ray custom roles |
| C6 | Owner-doctor + custom roles | owner, "assistant" (front desk), "cashier" (view bills, take payment) |

## 2. Compatibility matrix

✅ works as intended · ⚠️ works, with a gap (number) · — not applicable

| Area | C1 | C2 | C3 | C4 | C5 | C6 |
|---|---|---|---|---|---|---|
| Dashboard widgets and quick actions follow permissions | ⚠️ G2 | ✅ | ✅ | ✅ | ✅ | ✅ |
| Register patient, duplicate refused, repeat visit | ⚠️ G2 | ✅ | ✅ | ✅ | ✅ | ✅ |
| Book appointment, check in, queue (no doctor to choose) | ⚠️ G2 | ✅ | ✅ | ✅ | ✅ | ✅ |
| Doctor's access: own patients only | — | — | — | ✅ | ✅ | — |
| Visit, dental chart, treatment, prescription, sign | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Bill and collect | ⚠️ G2 | ✅ | ✅ | ✅ | ✅ | ✅ |
| Refund (never implied by taking money) | ✅ owner | ✅ owner | ✅ owner or granted | ✅ owner | ✅ owner or granted | ✅ owner |
| Close the day | ⚠️ G2 | ✅ | ✅ | ✅ | ⚠️ G3 | ⚠️ G3 |
| Reports and financial permissions | ✅ | ✅ | ⚠️ G4 | ✅ | ✅ | ✅ |
| Settings, branches, team | ⚠️ G1 | ⚠️ G1 | ⚠️ G1 | ✅ | ✅ | ⚠️ G1 |
| Patient messages queued at each step | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Invite, deactivate, reactivate | ✅ refused by plan | ✅ | ✅ | ✅ | ✅ | ✅ |
| Plan seats and branch limit (clinic-wide rule, measured once) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |

### Who can do what (measured)

| | Front desk | Bill list | Take payment | Refund | Close day | Reports | Settings |
|---|---|---|---|---|---|---|---|
| Owner (not a doctor) | yes | yes | yes | yes | yes | yes | yes |
| Owner-doctor, Doctor Mode | no | no | at the visit | no | no | own | no |
| Owner-doctor, Owner Mode | yes | yes | yes | yes | yes | yes | yes |
| Doctor | no | no | at the visit | no | no | own | no |
| Reception | yes | yes | yes | if granted | yes | no | no |
| Billing staff | no | yes | yes | if granted | **no** | yes | no |
| Reception + Billing (both roles) | yes | yes | yes | if granted | yes | yes | no |
| Clinic Admin | yes | if granted | if granted | if granted, after password | if granted | yes | yes |

Reception already takes payments and raises bills as standard. "Reception with billing permission" therefore only adds what you grant beyond that: refund, discount, financial reports.

## 3. Your special cases

| Case | Result |
|---|---|
| One doctor: no empty or broken doctor controls | ✅ Booking preselects the doctor; New Case asks for none; check-in assigns. Calendar and patient list still show an "All / Dr. …" filter with one doctor (cosmetic). |
| No receptionist: owner-doctor completes the journey | ⚠️ Yes, but only after entering Owner Mode (G2). |
| No accountant: finance works for authorised users | ✅ Owner does everything; grants extend it to others. |
| No billing staff: owner bills | ✅ |
| Owner-doctor: the two modes enforce their permissions | ⚠️ Changes to access are refused in Doctor Mode, but several owner pages open (G1). |
| Reception + Billing: only explicit permissions | ✅ |

## 4. Gaps

### G1 — High. Owner-only pages open in Doctor Mode, without a password
These check only "is this the owner", not Owner Mode: Roles & permissions, People & access, Access history, Activity log, Plan page — and **the clinic's yearly leave can be changed** (confirmed saved). Changing role permissions, custom roles, a person's grants, reset, delete and undo are all refused. Settings, billing, expenses, team and branches are correctly closed. Risk: anyone at a doctor-owner's unlocked screen can read who holds what access and the activity log. Fix: the same Owner Mode gate on these pages and on the leave save.

### G2 — Decision. A one-doctor clinic must switch modes for desk work
In Doctor Mode (the default for an owner who treats), the owner cannot register, book, check in, see bills or close the day. The "New" button offers only "Request Leave", and quick actions are "Search Patient" and "Start Consultation". After the password (Owner Mode, 15 minutes idle, 60 in total) everything works. This follows your 23 October rule, so it was not changed. Options:
1. **Recommended:** when a clinic has no other login that can run the front desk, Doctor Mode also gets the desk actions (register, book, check in, take payment, close the day). Management and reports stay behind Owner Mode. Decided from permissions, not role names.
2. Keep the rule, and offer "Enter Owner Mode" on those buttons instead of hiding them.

### G3 — Medium. Billing staff cannot close the day
Day closing sits behind the Front Desk gate. Billing staff, and a custom cashier, take payments but get 403 on the day closing. Reception or the owner must close.

### G4 — Low. "View financial reports" alone does nothing
Granted to reception, the Reports page stays closed: it also needs "View reports".

### G5 — Low. Refusal text for the owner
The 403 page says "Enter Owner Mode from your account menu" and then "Your role does not include this page… ask an admin".

## 5. Evidence

- `tests/Feature/Clinic/Portal/ClinicSizeCompatibilityTest.php` (new): 8 tests, 197 assertions, passed. Five shapes walk registration → appointment → check-in → visit → chart → prescription → bill → payment → refund → day close → repeat visit → messages, through the real routes; plus Doctor/Owner Mode, explicit grants with patient access, and seats through invite, deactivate and reactivate. It does not assert any gap as correct.
- Full regression: run after the fixes (see `single-doctor-fixes-2026-12-17.md`).
- Explicit grants, plan modules (billing and appointments refused when not in the plan) and branch limit: measured with temporary probes, removed afterwards.
- Browser, one-doctor clinics only (C1, C2) at 1440, 768 and 390 pixels: no sideways scroll, no console errors, no refused link in any menu. Screenshots: `docs/audit/clinic-size-compatibility-2026-12-17/`.

## 6. Not verified

- Real WhatsApp delivery: messages were queued, not sent.
- Screens for C4–C6 were not re-photographed; their access was tested on the server, and dashboards per role were checked on 16 December.
- Behaviour on MySQL for this audit: tests and the demo server used SQLite.
- A second branch per configuration: covered only by the existing branch tests.
- Physiotherapy.
