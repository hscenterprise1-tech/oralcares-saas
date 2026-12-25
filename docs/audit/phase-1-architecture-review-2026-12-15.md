# Dental Phase 1: Architecture A and the eight A7 decisions, for review

Date: 2026-12-15. **Revision 5. Status: decisions approved; Packages 1 to 5 built and tested, Package 6 (regression and handover) in the handover report. Nothing committed; no migration run.** This page was written before the build (the decisions below are unchanged); what was built is in the closure plan, section H. No migration has been run on the dev database.

Companion files: `phase-1-closure-plan-2026-12-15.md` (the register and the plan itself, sent with this), `branch-architecture-audit-2026-12-14.md`, `fee-settings-audit-2026-12-14.md`, and the separate Item 23 report `item-23-session-package-price-status-2026-12-15.md`.

## Revision 2: what the owner decided, and what changed in this document

- A1, A3: approved. A2: approved, with the explicit zero-fee rule. A4 (subject to V1) and A5 (subject to V2): approved. **A6 corrected:** a Branch Admin cannot change clinic fees **or** branch fee overrides, not even their own branch's. Only the Owner and an explicitly authorised All-Branch Clinic Admin change fees. The existing own-branch procedure and service price permission is separate and unchanged. This settles Q4 in the old Part 4.
- A7: decisions 1 to 8 approved as below. The old open questions are settled: Q1 Dental first, Physio switch OFF by default; Q2 once per patient per clinic; Q3 doctor fee 0 stays free (explicit zero rows, see decision 3); Q5 emergency replaces the normal fee; Q6 count from the last paid consultation of the same case; Q7 Owner only confirms registration fee; Q8 branch UPI is Owner / authorised All-Branch Admin only, with step-up and masked audit.
- **Item 23:** Option A approved and done (audit only); see the plan, section E.
- **V1 to V5** are closed in the plan, section F, with evidence. Their findings that touch design: the UPI ID is read live by links and reprints (V1); template versions need provider approval before use (V2); `SeedPackageService` is dead code (V3); the double consultation line is real (V4); and the two-branch walkthrough observations (V5).
- **Revision 3 (owner, 12-15, later):** UPI snapshot approved for A4 (every bill and payment link stores its UPI at creation; old links and reprints keep it; owner sees the affected count before a change; migration of old links only by explicit authorised action; all logged). `SeedPackageService` deleted after a clean reference audit. Item 23 stays audit-only with Dental 403 everywhere. Two issues added: branch-specific doctor filtering and the active-filter indicator (register items 33, 34). Explicit zero-fee backfill, fee permissions and the Physio switch default OFF are unchanged. Full evidence and the blocker list: plan sections F and G.
- **Revision 4 (owner, 12-15):** Packages 1 to 6 authorised as one programme; case closure rule added to Decision 1.
- **Revision 5 (build, 12-15):** Packages 1 to 5 are built and tested (status table and migration list in the closure plan, section H). Two wording corrections: the fee table's doctor column is `doctor_id`; a disabled emergency fee falls back to the normal fee. Package 5 leaves departments, special hours, branch code and email unbuilt (not needed by any approved decision above; listed as risks in the handover). Nothing is committed and no migration has been run.
- Corrections to wording below are marked **Final (owner, 12-15)** at the end of each affected decision.
## How to read this

- Part 1 is the shape of the whole design in six pieces (A1 to A6), each with the ten headings you asked for, kept short.
- Part 2 is the eight A7 decisions, each with the ten headings in full.
- Part 3 is the database and migration plan in one place.
- Part 4 lists the things in the plan that disagree with each other or that I could not verify. **Read Part 4 before approving.**
- "Today" means the code as it is now, after the fixes already made on 12-14 and 12-15 (issues 1 to 7 and 22 to 30 of the register).
- Dental and Physio share the same Core code for fees, billing and permissions. Where the proposal would reach a Physio clinic I say so, and I propose a per-clinic switch (Part 4, question Q1) so no Physio price changes without your word.

---

# Part 1. Architecture A

## A1. One rule for single and multi branch

1. **Today:** a clinic always has at least one branch; one branch is selected per session. Fees and settings are clinic-wide. Procedure prices already have a branch row and a clinic row.
2. **Proposed:** every branch-aware value resolves as *branch value if set, else clinic value, else "not set"*. "Not set" is shown, never silently 0.
3. **Dental:** applies to fees, prices, UPI, address on documents.
4. **Physio:** same rule, but Physio session-package prices are not part of it (Item 23). Physio problems and prices stay in `billing_config.physio`.
5. **Single branch:** the owner edits the clinic value. No branch column, selector or override is ever shown.
6. **Multi branch:** Branches → a branch → Fees / Payments show each row as "Using clinic value" or "This branch", with "Go back to clinic value".
7. **History:** nothing recalculates. A bill keeps the amount it was made with.
8. **Permissions and audit:** see A6. Every change records old value, new value, branch and actor.
9. **Database:** none by itself; the pieces below add the tables.
10. **Open questions:** none beyond Part 4.

## A2. Fees

1. **Today:** one consultation fee per **doctor** (`doctor_profiles.consultation_fee`), charged the same for new, repeat, follow-up and emergency visits (`CheckInCharges::feeFor`, `EncounterCheckout`). The "Registration fee" field (`billing_config.registration_fee`) is saved by Settings and by onboarding but **no code reads it** to bill. The Repeat Case form sets a visit type in the browser but does not send it. The service catalogue also holds "Dental consultation" and "Follow-up consultation" services that are not linked to the doctor fee (possible double line, issue 11, not reproduced).
2. **Proposed:** new immutable table `clinic_fee_versions` with five fee keys: `registration`, `consultation_new`, `consultation_repeat`, `consultation_follow_up`, `consultation_emergency`. Lookup order: doctor at branch, doctor, branch, clinic. No row = not set. Enabled with amount 0 = free. Disabled = not charged. One `ClinicFees` service is the only writer and the only resolver. The server classifies the visit and returns an itemised quote; the desk shows the quote and sends back the total it showed.
3. **Dental:** all five keys apply. New Case and Repeat Case at the desk, and the checkout fallback, use the resolver.
4. **Physio:** the same Core services would run for a Physio clinic. Proposed: ship behind a per-clinic switch, default **off** for Physio clinics, so a Physio visit is priced exactly as today until you say otherwise.
5. **Single branch:** the owner sets clinic fees; doctors may carry their own fee.
6. **Multi branch:** a branch may override; a doctor may carry a fee per branch.
7. **History:** bills, payments and refunds are never rewritten. New column `patient_billing_items.fee_version_id` records which price each new line used; old lines stay empty.
8. **Permissions and audit:** A6 and decision 5. Audit `fee.changed` with fee key, branch, doctor, old amount, new amount, enabled, effective date, actor.
9. **Database:** create `clinic_fee_versions`; add `fee_version_id` (and `fee_key`) to `patient_billing_items`; data backfill in Part 3.
10. **Open questions and alternatives:** (a) alternative: store the fees as priced items in `catalog_price_versions` instead of a new table (less new code, but mixes visit fees with services and cannot hold a doctor dimension without changing that table). (b) Q1, Q2, Q3 in Part 4.

## A3. Procedure and service prices

1. **Today:** `catalog_price_versions`, immutable, clinic row plus optional branch row. Branch-limited admins may now price only their own branch (fixed 12-14). A branch price cannot be removed to go back to the clinic price (issue 12). A branch member sees the clinic price on the service card (issue 13).
2. **Proposed:** no storage change. Add "Use clinic price" (closes the branch row's effective period). A branch member sees their branch's price on the card.
3. **Dental:** applies.
4. **Physio:** applies to Physio's catalogue services; Physio package sale price is separate (Item 23).
5. **Single branch:** no change.
6. **Multi branch:** each service row shows Inherited, Custom, Zero, Not offered here, or Missing.
7. **History:** closing a branch row never touches issued bills.
8. **Permissions and audit:** branch admin own branch only (already enforced); owner and all-branch admin everywhere. Audit of the close action with the price it ended.
9. **Database:** none expected (end the version); to be confirmed when written.
10. **Open questions:** none.

## A4. Payments (UPI ID and accepted methods)

1. **Today:** one UPI ID and one list of methods per clinic (`billing_config`). Only clinic-wide members can change them (fixed 12-14). The bill QR and the payment link use the clinic UPI.
2. **Proposed:** clinic default plus optional branch override. The bill QR and payment link use the **bill's** branch, falling back to the clinic value.
3. **Dental:** applies.
4. **Physio:** applies to the bill QR and link if the clinic has Physio branches, because bills are shared Core. No pricing effect.
5. **Single branch:** the clinic UPI, no override shown.
6. **Multi branch:** a branch may collect into its own account.
7. **History:** printed QR codes and sent links are not rewritten. **Not yet verified:** whether a payment link stores the UPI ID it was made with or reads it again when opened (Part 4, V1). If it reads it again, changing a UPI ID would redirect old unpaid links.
8. **Permissions and audit:** owner and all-branch admin only (decision 6). Audit with old and new UPI, masked in the log.
9. **Database:** likely none: stored with the branch settings the way `BranchLayout` already stores branch choices.
10. **Open questions:** decision 6 alternatives below.

## A5. Identity on documents and messages

1. **Today:** invoice, receipt, prescription, estimate, visit summary and consent form take the branch address from the record's branch. The appointment slip shows only the branch name. WhatsApp and reminders carry no branch address variable.
2. **Proposed:** always the branch of the **record**, never the selected branch and never the main branch as a substitute. Legal name clinic-wide, GSTIN per branch. Slip gets address and phone; message templates get branch name, address and phone variables. A branch with no address prints none and shows a warning in branch setup.
3. **Dental:** applies.
4. **Physio:** same documents, same change.
5. **Single branch:** no visible change.
6. **Multi branch:** each document names the right branch.
7. **History:** old PDFs and sent messages are not regenerated. A document reprinted later uses the record's branch as it is then.
8. **Permissions and audit:** no new permission. Template changes follow existing WhatsApp settings audit.
9. **Database:** `branches.code`, `branches.email` (Part 3); message variables need no schema.
10. **Open questions:** WhatsApp templates need re-approval by the provider when a variable is added (Part 4, V2).

## A6. Who may change what

1. **Today:** clinic money settings need `settings.manage` and clinic-wide access. Branch price override, doctor fee change, discount limit, price override on a bill, shared stock lists, services and expense categories are all checked (items 1 to 7 and 28 to 30).
2. **Proposed:** the table in the plan, unchanged: clinic fees, tax, discount limit, default UPI: owner and all-branch Clinic Admin. Branch fee and procedure price override: owner, all-branch admin, branch admin for their own branch. Branch UPI and methods: **not** branch admin. Doctor's own fee: owner and all-branch admin. Service name, status, stages: owner and all-branch admin. Branch details, hours, holidays, rooms: branch admin for their own branch. Doctor, Receptionist and Billing change none of these.
3. **Dental and 4. Physio:** the rules are shared and already decided to stay shared (item 27).
5. **Single branch:** the owner is the only person who can change any of it unless a Clinic Admin exists.
6. **Multi branch:** as the table.
7. **History:** none.
8. **Audit:** every change records old and new value, actor, branch, time.
9. **Database:** none, no new permission (existing `settings.manage`, `catalog.manage`, `price.override`).
10. **Open question:** the table (branch admin may override a branch fee) and decision 5 (only owner and all-branch admin change fees) can be read two ways. See Part 4, Q4.

---

# Part 2. The eight A7 decisions

## Decision 1. What "New", "Repeat" and "Follow-up" mean

**Proposed wording:** *New* = first visit at this clinic. *Repeat* = old patient, new problem. *Follow-up* = same open case.

1. **Current behavior:** the system has no visit classification for money. Every visit charges the doctor's fee. The Repeat Case form sets `visit_type: 'follow_up'` in the browser, but the check-in request does not send it, so the server cannot tell. "Old patient, new problem" is not distinguished from a follow-up.
2. **Proposed behavior:** the **server** classifies; the browser only displays and sends back the total. Rules, in order: emergency flag set at check-in → emergency (its own fee only if set, decision 4). Patient has no earlier visit in any branch of this clinic → new. Patient's chosen case is open (open treatment plan or open case) and the desk picks "same problem" → follow-up. Otherwise → repeat. "Any branch of this clinic": a patient seen at branch A and now at branch B is **not** new.
3. **Dental impact:** New Case → new; Repeat Case gains a required "same problem / new problem" choice; checkout uses the same classification.
4. **Physio impact:** Physio sessions inside a package are not consultations and stay as today. Physio first visit and review visits would classify the same way only if the Physio switch (Q1) is on.
5. **Single branch:** the same; no branch wording.
6. **Multi branch:** patient history is clinic-wide, so classification ignores branches. A merged patient keeps the survivor's history.
7. **Historical data integrity:** old visits are not reclassified. Only new visits get a fee key on their line. Old bills show no key.
8. **Permissions and audit:** no new permission; the desk cannot choose the fee, only the question answers. The classification and its reason are recorded on the visit/bill line (`fee_key`) and in the audit entry for the charge. A desk user cannot override the server's classification; an owner/admin correction goes through the existing price override with its permission.
9. **Database and migration:** `patient_billing_items.fee_key` (and `fee_version_id`), nullable. A visit-type field on the check-in request (no schema). No backfill.
10. **Final (owner, 12-15):** approved as proposed: server-side, clinic-wide across branches. **Settled (owner, 12-15) - case closure rule:**
**Case closure rule (owner, 12-15, final).** A *case* is one treatment plan.
  - Plans that are Proposed, Presented, Accepted, Scheduled, In Progress (`active`) or On Hold (`paused`) keep the case **open**. In the code a plan is open when its status is not one of `TreatmentPlan::CLOSED`; so Draft also counts as open, because it is unfinished and not closed.
  - Completed, Declined, Cancelled and Referred plans **close** the case.
  - A later visit for the same closed case or problem is **Repeat**, not Follow-up.
  - A different branch's open case still qualifies for Follow-up (history is clinic-wide).
  - Different treatment plans are separate cases. A visit is a Follow-up only for the plan the desk names as "same problem". Naming a closed plan, or no plan, gives Repeat.
  - Edge cases verified by test before classification is used: several open plans (the named one decides); one open and one closed plan (named closed gives Repeat, named open gives Follow-up); a named plan belonging to another patient or clinic is ignored (Repeat); an open plan at another branch gives Follow-up; a plan closed after the last paid visit gives Repeat.
  Earlier open points, now answered: (b) a different branch's open case counts: yes; (c) deceased or merged patients follow the existing care guard. Earlier alternative, not chosen: time window ("follow-up if the last consultation was within N days") instead of an open case; simpler but wrong for long treatments. (b) Does a different branch's open case count? Proposed yes. (c) Deceased or merged patients follow the existing care guard.

## Decision 2. Registration fee: once per patient per clinic

1. **Current behavior:** the amount is stored in `billing_config.registration_fee` and is never charged. `TYPE_REGISTRATION` exists and is unused. `patient_visits.registration_fee_collected` exists but is only set from the form.
2. **Proposed behavior:** one registration line at the patient's first registration at this clinic, never again: not for a repeat visit, not at a second branch, not on a retried or double-submitted request. Enforced in the service under a lock plus a check on existing billing lines of key `registration`. Free (0) is a valid, recorded outcome. Patients registered before the rule is switched on are never charged retroactively.
3. **Dental impact:** New Case adds the line to the itemised quote at the desk.
4. **Physio impact:** none while the Physio switch is off. If on: same rule.
5. **Single branch:** as above.
6. **Multi branch:** charged once for the clinic, at whichever branch registers the patient. The amount follows the resolver (branch may carry a different registration fee; the registering branch's value is used).
7. **Historical integrity:** no existing patient or bill changes. A patient merge keeps the survivor's registration line; the merged patient's line is not duplicated.
8. **Permissions and audit:** the line is created by the check-in flow (needs `billing.create`, as today). Changing the fee is the owner / all-branch admin. Audit `fee.registration_charged` per patient and the usual fee-change audit.
9. **Database and migration:** no new column beyond `fee_key`/`fee_version_id` on billing items. Existing saved registration fees are copied as **disabled** (decision 8).
10. **Final (owner, 12-15):** once per patient per clinic; never retroactive. **Alternatives not chosen:** per branch (a patient charged again at each new branch) or yearly renewal instead. Both are rejected in the proposal because they surprise patients; say if you want either.

## Decision 3. A doctor's own fee beats the branch fee

1. **Current behavior:** only a per-doctor fee exists. No branch or clinic consultation fee exists.
2. **Proposed behavior:** order is doctor at this branch, then doctor, then branch, then clinic, then not set. A doctor with no fee row falls through to the branch/clinic fee. **A doctor fee of 0 today means "not charged"** (the code only charges above 0). The proposal must choose what a stored 0 becomes; see question below.
3. **Dental impact:** consultation is priced by the resolver for each fee key.
4. **Physio impact:** none while off. If on: Physio therapists carry the same doctor-level fee.
5. **Single branch:** doctor fee, else clinic fee.
6. **Multi branch:** a doctor may have a different fee per branch, which is why "doctor at branch" is first.
7. **Historical integrity:** existing doctor fees are copied to `consultation_new`, `consultation_repeat` and `consultation_follow_up` at the **same amount**, so no bill changes on release day. Emergency gets no row.
8. **Permissions and audit:** owner and all-branch admin (a branch-limited admin may not change a doctor fee, fixed 12-15). Audit records old and new amount (also fixed 12-15).
9. **Database and migration:** backfill from `doctor_profiles.consultation_fee` (Part 3). **Final (owner, 12-15): explicit zero rule.** The column is nullable with no default, so empty (never set) and 0.00 (set to zero) are different today. Backfill: fee above 0 becomes a row at that amount; fee exactly 0 becomes an **explicit enabled zero-amount (free) row**; empty gets no row. A free doctor never becomes an inheriting doctor. Empty doctors inherit only once the owner later sets a clinic or branch fee, and the Fees page will say how many doctors that will affect. The old column is kept for one release and is read as the doctor value until fees are saved.
10. **Open questions and alternatives:** **a stored doctor fee of 0 or empty: free, or inherit? Settled by the owner (see Final above): 0 stays free as an explicit row, empty inherits.** Earlier proposal, now superseded: empty = inherit, a stored 0 = free, and the backfill writes a row only where the profile fee is above 0 (so doctors with 0 today inherit the clinic fee only if the owner later sets one; flagged because it can start charging a doctor who is free today). Alternative: backfill the zeros as explicit "free" rows. Reverse order (branch beats doctor) was considered and rejected: it would silently override what a senior doctor charges.

## Decision 4. Emergency fee only when set

1. **Current behavior:** none. No emergency flag drives money.
2. **Proposed behavior:** an optional `consultation_emergency` fee. If it is set and the visit is marked emergency, it **replaces** the normal consultation fee. If not set, the normal fee applies and the line is labelled as an emergency visit.
3. **Dental impact:** the desk's urgent/emergency choice drives it.
4. **Physio impact:** none.
5. **Single branch:** clinic emergency fee, or none.
6. **Multi branch:** a branch may set its own.
7. **Historical integrity:** none; no existing data.
8. **Permissions and audit:** the desk may mark a visit emergency (existing queue priority permission); fee change is owner / all-branch admin. Audit shows an emergency line was used.
9. **Database:** one more fee key value; no schema.
10. **Final (owner, 12-15):** the emergency fee replaces the normal consultation fee when configured; otherwise the normal fee applies. **Alternatives not chosen:** emergency as a **surcharge** on top of the normal fee rather than a replacement; or its own always-required fee. Who may mark emergency (misuse to waive or raise a fee)?

## Decision 5. Who may change fees

**Proposed:** only the owner and an all-branches Clinic Admin.

1. **Current behavior:** the clinic money settings need `settings.manage` plus clinic-wide access (fixed 12-14). A doctor's consultation fee needs clinic-wide access (fixed 12-15). Branch price override is own-branch only (fixed 12-14).
2. **Proposed behavior:** clinic fees and a doctor's own fee: owner and all-branch Clinic Admin. Branch fee override: see Q4 (the plan's table says a branch admin may do it for their own branch; this decision, read literally, says no).
3. **Dental impact:** applies to the new Fees page.
4. **Physio impact:** none beyond the shared rules.
5. **Single branch:** owner (and a Clinic Admin if present).
6. **Multi branch:** as above.
7. **Historical integrity:** none.
8. **Permissions and audit:** reuse `settings.manage` plus the existing clinic-wide check. No new permission, so no permission migration. Doctor, Receptionist, Billing: no access. Every change is audited with old and new values and effective date. Receptionist and doctor requests are refused server-side, not only hidden.
9. **Database:** none.
10. **Final (owner, 12-15):** only the Owner and an explicitly authorised All-Branch Clinic Admin change clinic **and branch** fees; a Branch Admin cannot change even their own branch's fee. Existing own-branch service price permission unchanged. **Open questions and alternatives:** a dedicated `fees.manage` permission (cleaner, but needs a role-permission migration and per-role decisions). Letting doctors edit their own fee (rejected in the proposal).

## Decision 6. A branch admin cannot set the branch UPI ID

1. **Current behavior:** one UPI ID per clinic; branch-limited admins cannot change it (fixed 12-14).
2. **Proposed behavior:** a branch UPI ID and accepted-methods override exists, but only the owner or an all-branch Clinic Admin can set it. A branch admin sees it read-only.
3. **Dental impact:** bill QR and payment link use the bill's branch UPI.
4. **Physio impact:** the same bills; no price effect.
5. **Single branch:** clinic UPI only.
6. **Multi branch:** each branch may collect separately, set centrally.
7. **Historical integrity:** see A4 and V1: verify before any UPI change whether old unpaid links re-read the ID.
8. **Permissions and audit:** the UPI ID is where patients' money lands, which is why a branch-limited admin is excluded. Audit logs the change with the old and new ID masked, actor and branch. A change needs a fresh password confirmation (owner step-up), same as other money-destination changes.
9. **Database:** probably none (stored with branch settings).
10. **Final (owner, 12-15):** Owner and authorised All-Branch Admin only, with step-up confirmation and a masked audit entry. V1 found that links and reprints read the live UPI, so Package 3 must also decide the snapshot question (plan, section F). **Earlier alternatives, not chosen:** let the branch admin *propose* a UPI that the owner confirms; or allow the branch admin with a step-up and owner notification. Both are possible; the proposal picks the stricter option.

## Decision 7. Free follow-up window in days, empty by default

1. **Current behavior:** none. Every follow-up charges the doctor fee.
2. **Proposed behavior:** a clinic setting `follow_up_free_days`. Empty means no free window (a follow-up charges the follow-up fee if set). A number N means a follow-up inside N days of the case's last paid consultation is a ₹0 line labelled "free follow-up". It applies only to the **same case** (decision 1).
3. **Dental impact:** applies to Repeat Case with "same problem".
4. **Physio impact:** none; Physio follow-ups are sessions in a package.
5. **Single branch:** the clinic value.
6. **Multi branch:** clinic-wide, no branch override (kept simple; a patient should not be charged for crossing branches).
7. **Historical integrity:** past follow-ups are not made free retroactively.
8. **Permissions and audit:** owner and all-branch admin. The free line is a real ₹0 bill line, so it is visible and auditable, never a skipped charge.
9. **Database:** stored in `billing_config` (JSON), no migration.
10. **Final (owner, 12-15):** empty by default; when set, counted from the last paid consultation of the same case; clinic-wide. **Alternatives not chosen:** from any consultation; A maximum number of free follow-ups instead of days.

## Decision 8. A saved registration fee is charged only after the owner confirms it once

1. **Current behavior:** clinics may have typed a registration fee long ago; it was never charged.
2. **Proposed behavior:** the migration copies every saved registration fee as a **disabled** fee. The owner sees one banner on the Fees page ("Registration fee ₹X was saved and has never been charged. Start charging it?") and turns it on once, choosing the start date. Until then nothing changes on any bill.
3. **Dental impact:** this is the safeguard that makes decision 2 safe to ship.
4. **Physio impact:** none.
5. **Single branch:** one banner.
6. **Multi branch:** one banner for the clinic value; branch overrides start disabled too.
7. **Historical integrity:** no patient registered before the start date is charged.
8. **Permissions and audit:** confirmation by the **owner** (proposed: not an admin, because it raises every new patient's bill). Audit `fee.registration_confirmed` with actor and start date.
9. **Database:** the disabled copy is part of the backfill (Part 3).
10. **Final (owner, 12-15):** only the Owner confirms activation and chooses the effective start date. **Earlier alternatives, not chosen:** let an all-branch admin confirm; or switch on automatically at release (rejected: silent price rise).

---

# Part 3. Database and migration impact (nothing is run)

## 3.1 New migrations, all additive

| # | Change | Detail |
|---|---|---|
| 1 | `clinic_fee_versions` | `id`; `clinic_id` FK; `branch_id` nullable FK; `practitioner_id` nullable FK; `fee_key` string(40); `is_enabled` boolean; `amount` decimal(12,2) not null, check amount >= 0; `effective_from` datetime; `effective_to` nullable; `created_by` FK users; timestamps. Index on `clinic_id, fee_key, branch_id, practitioner_id, effective_from`. Rows are closed by setting `effective_to`, never edited or deleted (same pattern as `catalog_price_versions`). |
| 2 | `patient_billing_items` | add nullable `fee_version_id` FK and nullable `fee_key` string(40). Old rows stay null. |
| 3 | `branches` | add nullable `code` string(20), unique within clinic, and nullable `email`. |
| 4 | Special hours | new `clinic_special_hours` (clinic, branch nullable, date, opens, closes, closed flag, reason). |
| 5 | Branch departments | new `branch_clinic_department` (branch, department, is_active). |
| 6 | Data backfill | doctor fees to `consultation_new/repeat/follow_up` at the same amount (decision 3); saved registration fee as a **disabled** row (decision 8). Idempotent and re-runnable. |

Not needing a migration: branch UPI and methods (branch settings), `follow_up_free_days` and the registration confirmation (`billing_config` JSON), message variables, Use clinic price (closes a version), no new permission.

## 3.2 Pending migrations on the dev database today (read with `migrate:status`)

Eight are pending, none run by me, each needs its own approval:

| Migration | What it does |
|---|---|
| 2026_12_12_090000 | workspace draft on clinical encounters |
| 2026_12_12_091534 | clinic shifts table |
| 2026_12_12_202528 | examination findings on encounters |
| 2026_12_12_223731 | approval and details on treatment plans |
| 2026_12_13_090000 | sitting record and treatment sign-off |
| 2026_12_13_120000 | quantity on prescription items, record on images |
| 2026_12_13_150853 | grants a Company support permission (**Company Portal: stays out**) |
| 2026_12_14_162653 | chair inside a room (`parent_id`) |

The `price.override` role migration (2026_12_14_232421) was run on local dev earlier and is not pending there. It is **not yet run anywhere else**: a live clinic needs it before the new permission works.

## 3.3 Rollout and safety

1. Rehearse every migration on a copy of the database first.
2. Release order: migrations 1, 2, 6 with the switch **off**; verify bills before and after are identical; then turn the new fee rules on per clinic.
3. Old columns (`doctor_profiles.consultation_fee`, `billing_config.registration_fee`) stay for one release; nothing is dropped.
4. Rollback: the new tables and columns are unused while the switch is off, so rollback is turning the switch off.
5. Company Portal: no migration or file in this plan touches it.

---

# Part 4. Contradictions, unverified points and questions

## Contradictions inside the plan

- **Q4. Who may override a branch fee.** A6 says a branch admin may override the fee for their own branch. A7 decision 5 says only the owner and an all-branch admin change fees. Pick one: (a) branch admin overrides own branch (A6), or (b) fees are owner / all-branch admin only (A7.5, stricter, and consistent with decision 6 on UPI).
- **A7 decision 3 vs doctor fee of 0** (see decision 3, point 10).
- **Register item 24 is now settled:** a branch admin can no longer create a service (item 29, approved). The plan row still said "decision: keep or block" and is corrected in the register.

## Not verified (to check before building, not assumptions)

- **V1.** Whether payment links and printed QR snapshot the UPI ID or re-read it.
- **V2.** WhatsApp template re-approval when a variable is added.
- **V3.** Whether anything still calls `SeedPackageService` (US-style codes priced 120 / 80).
- **V4.** The "possible double consultation line" (issue 11) is from code reading, not reproduced.
- **V5.** The billing flows were read, not clicked, in the original fee audit; the two-branch list behaviour (issue 16) needs a two-branch browser test.

## Questions for you

- **Q1.** Fee rules on for Dental only at first, with a per-clinic switch that defaults **off** for Physio clinics? (Recommended.)
- **Q2.** Registration fee: once per patient per clinic, as proposed?
- **Q3.** A stored doctor fee of 0: free, or inherit? (Decision 3.)
- **Q4.** Branch fee override by branch admin: yes (A6) or no (A7.5)?
- **Q5.** Emergency: replacement (proposed) or surcharge?
- **Q6.** Free follow-up window counted from the last paid consultation (proposed) or any consultation?
- **Q7.** Registration fee confirmation: owner only (proposed) or also all-branch admin?
- **Q8.** Branch UPI: owner / all-branch admin only (proposed), or branch admin with step-up and owner notice?

## What approval would unlock, in order

1. Package 1: fees (tables, resolver, classification, desk quote, Fees page).
2. Package 2: Branch Prices tab and "Use clinic price".
3. Package 3: branch UPI and payment methods.
4. Package 4: address on documents and messages.
5. Package 5: branch filtering with two branches, departments, special hours, branch code and email.
6. Package 6: cleanup, browser QA for every role at desktop, tablet and phone, full regression, historical-record check, handover report.

Each package ends with its own tests and browser check, and no migration runs without separate approval.
