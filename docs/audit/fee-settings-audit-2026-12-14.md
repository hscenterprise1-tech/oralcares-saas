# General Settings and fee architecture: audit and proposal (2026-12-14)

Dental Clinic Portal only. Read-only audit: no code, migration or data was changed for it. It is based on reading the code; the billing flows were not clicked through for this audit. The dev database has no clinic rows, so no stored values could be checked.

## Short answer

- The "Registration fee (₹)" field is **stored but never charged**. No billing code reads it.
- There is **no New Case fee and no Repeat Case fee**. The only fee charged is one consultation fee per **doctor**, the same for new, repeat, follow-up and emergency visits.
- Three permission gaps affect money (section 13). They should be fixed first.

## 1. General Settings inventory

"Admin" means a member with `settings.manage` (Clinic Admin by default, and the owner). None of these saves checks that the member is clinic-wide.

| Field (screen: Settings → General) | Stored in | Saved by | Scope | Used? |
|---|---|---|---|---|
| Reason for the visit | `clinics.patient_flow_config.check_in` | `updateCheckIn` | clinic | yes, desk |
| Consultation fee is collected (at check-in / after) | same | same | clinic | yes, `CheckInCharges` |
| Show the doctor's fee at the desk | same | same | clinic | yes, New Case footer |
| Show queue positions, priority on/off, priorities offered | same | same | clinic, branch may override (`BranchLayout`) | yes |
| Tax mode and rate | `clinics.billing_config` | `updateBilling` | clinic | yes, `BillingService::applyTax` |
| Registration fee | `billing_config.registration_fee` | `updateBilling`, onboarding | clinic | **no** |
| Payment methods | `billing_config.payment_methods` | same | clinic | yes |
| UPI ID | `billing_config.upi_id` | `updateBilling` | clinic | yes, payment link and bill QR |
| Staff discount limit | `billing_config.discount_limit_percent` | `updateBilling` | clinic | yes, `DiscountRequests` (see 13) |
| Purchase approval | `billing_config.purchase_approval` | `updateBilling` | clinic | yes, inventory |
| Receipt footer, prescription footer, print colour | `billing_config` | `updateBilling` | clinic | printing (not re-verified) |
| Case number format | `clinics.case_number_config` | `updateCaseNumber` | clinic | yes |

Other tabs:

| Tab | Holds | Stored in | Who | Scope |
|---|---|---|---|---|
| Clinic profile | names, legal name, logos, contact, address, GSTIN, registration | `clinics` columns + a `clinic_profile` settings row | `settings.manage` **and** clinic-wide | clinic |
| Patient form | required/optional/hidden fields, quick care, catalogues | clinic config | `settings.manage` | clinic |
| Automation & messages | no-show, recall, alerts, digests, language, replies | appointment settings + `clinics.communication_config` | `settings.manage` | clinic |
| Consents | consent templates | consent tables | admin | clinic |
| WhatsApp | account and message choices | WhatsApp settings | `settings.manage` | clinic |
| Data & backup | export, restore request | backup records | `settings.manage`; download needs Owner Mode | clinic |
| Physio tab | physio problems and prices | `billing_config.physio` | not audited (out of scope) | clinic |
| Holidays, hours, rooms | now inside Branches | branch tables | branch managers | branch |

## 2. Fee settings inventory

| Charge | Where it is set | Stored | Branch price | Effective date | Charged? |
|---|---|---|---|---|---|
| Registration | Settings → General, onboarding | `billing_config.registration_fee` | no | no | **no** (`TYPE_REGISTRATION` is defined, never used) |
| Consultation | Staff profile; onboarding (a doctor sets their own) | `doctor_profiles.consultation_fee` | no | no, no price history | yes: check-in or checkout |
| Repeat / follow-up / emergency consultation | nowhere | none | — | — | no separate rule |
| Procedures, X-ray, OPG, CBCT, etc. | Services & Prices | `catalog_price_versions` | yes | yes in API; the screen always starts "now" | yes, at checkout |
| Treatment and stage prices | Services & Prices → Treatments | `catalog_price_versions` | yes | same | yes |
| Packages | Services & Prices → Packages | package tables | not audited | not audited | yes |

The service catalogue also has "Dental consultation" and "Follow-up consultation" (starter prices ₹500 and ₹300). These are **not** linked to the doctor's consultation fee: two places for one charge.

## 3. Why there is no Repeat Case fee

1. The system has no fee keyed on visit type. `CheckInCharges::feeFor()` reads only the doctor's `consultation_fee`; `EncounterCheckout` does the same.
2. The field that looks like a "New Case fee" is the registration fee, which is a different charge and is not billed at all.
3. The desk does not tell the server the visit type. The Repeat Case form sets `visit_type: 'follow_up'` in the browser, but the check-in request does not send it (`ReceptionIntakeDialog.tsx`, the existing-patient payload), so there is nothing to price on.
4. Every dental Repeat Case is treated as a follow-up in the form; "old patient, new problem" is not distinguished for money.

## 4. Current fee flow

**New Case:** search and duplicate check → `POST clinic.patients.store` (`check_in: true`, `expected_charge`) → patient registered, visit and queue item created → `CheckInCharges::chargeVisit` in the same transaction. It charges only if the clinic collects at check-in, the doctor has a fee above 0, the module charges at check-in and the user has `billing.create`. Then a bill with one "Consultation" line, payment and receipt. The registration fee plays no part.

**Repeat Case:** search → doctor taken from the old case → straight to payment → `POST clinic.reception.check-in` → `ReceptionCheckIn` → the same `chargeVisit` with the same full fee.

**After consultation (default):** `EncounterCheckout::lines()` adds the doctor's fee (unless a session package paid for it or it is already billed), then procedures and treatment charges.

Good already: the server checks the amount the desk showed (`expected_charge`), one consultation per visit, idempotency key, payment and check-in succeed or fail together, bills keep their own amounts.

## 5. Hardcoded and default amounts

- No universal ₹20 / ₹30 patient fee exists in the billing code.
- `config/clinic_onboarding.php`: starter service prices (consultation ₹500, follow-up ₹300, and so on). The owner can change them, but they are suggestions written by us. Recommendation: show them as suggestions and require the owner to confirm.
- `SeedPackageService.php` holds US-style codes priced 120 / 80; whether anything still calls it was not checked.
- Registration fee default is empty. Payment timing defaults to "after consultation".

## 6. Duplicate and misplaced settings

| Problem | Detail |
|---|---|
| Consultation price in two places | Staff profile and service catalogue |
| Registration fee in two writers, no reader | General and onboarding |
| Money settings under "General" | fee, tax, UPI, discount limit, payment methods, print footers |
| Purchase approval under billing | belongs with Inventory |
| Printing choices under billing | colour and footers belong in a "Bills and printing" section |
| Fee collection timing and show-fee | sit with front-desk questions; belong with Fees |
| Unused data sent to the page | `branding` / `invoiceBranding` props after names and logos moved to Clinic profile (tests still assert them) |
| Possible double charge | if a doctor records the "Dental consultation" service as a procedure, checkout lists it next to the automatic consultation line (from code; not reproduced) |

## 7. Recommended settings navigation

- **Settings → General:** front-desk questions, priorities, queue, case numbers. Time zone, currency, date and time format only if they are made really configurable; today they are not settings and should not be shown as if they were.
- **Settings → Fees & billing (new tab):** consultation and registration charges, free follow-up window, when the fee is collected, tax, payment methods, UPI ID, discount limit, bill footers and colour.
- **Services & Prices:** unchanged home for procedures, imaging, investigations, packages and other charges, with a link to "Consultation and registration fees".
- **Branches → a branch → Fees:** optional overrides only; each row says "Using clinic fee ₹X" or "This branch ₹Y" with "Go back to clinic fee".
- Clinic profile, Patient form, Consents, WhatsApp, Automation, Data & backup: unchanged.

## 8. Proposed fee data model

One new table, immutable like `catalog_price_versions`:

`clinic_fee_versions`: `id`, `clinic_id`, `branch_id` (null = clinic-wide), `practitioner_id` (null = any doctor), `fee_key` (`registration`, `consultation_new`, `consultation_repeat`, `consultation_follow_up`, `consultation_emergency`), `is_enabled`, `amount`, `effective_from`, `effective_to`, `created_by`, timestamps.

- No row = **not configured**. Enabled with 0 = **free**. Disabled = **not charged**. Turning a branch override off closes its row, so it inherits again.
- Order (to confirm): doctor at branch → doctor → branch → clinic.
- Procedures, imaging, investigations and other charges stay in the catalogue. No duplicate types.
- `patient_billing_items` gets `fee_version_id`, so every bill line shows which price it used.
- A separate setting `follow_up_free_days` (and whether it applies only to the same case).

**Decisions needed from you**

1. Definitions: *New* = first visit at this clinic; *Repeat* = old patient, new problem; *Follow-up* = same open case. Correct?
2. Registration fee: once per patient per clinic (recommended), not per branch or per year?
3. Should a doctor's own fee beat a branch fee (recommended), or the reverse?
4. Emergency: its own fee, or an optional replacement only when set (recommended)?
5. Who may change fees: owner only (recommended), or also Clinic Admin and, for their own fee, doctors?

## 9. Workflows

```
NEW CASE
search/duplicate check -> register -> server: NEW
   -> resolve registration fee (once)  + consultation_new (emergency if flagged)
   -> desk sees each line and total -> pay / part / later
   -> bill + receipt -> visit + queue

REPEAT CASE
search patient -> choose "same problem" or "new problem"
   -> server: FOLLOW-UP (same open case) or REPEAT
   -> follow-up inside free days? -> ₹0 line, "free follow-up"
   -> else resolve fee -> pay / part / later -> bill + receipt -> visit + queue
```

The server classifies and prices; the browser only shows the result and sends back the total it showed.

## 10. Backend changes

1. Fix the three permission gaps (section 13).
2. A `ClinicFees` service: the only writer and the only resolver.
3. A server-side visit classifier.
4. `CheckInCharges` and `EncounterCheckout` use the resolver, add the registration line, and record `fee_version_id`.
5. A "quote" endpoint so the desk shows exactly what will be charged.
6. Send and validate the visit type / "same problem or new" from Repeat Case.
7. Fees page and branch override endpoints, with audit of old and new values.
8. Mark consultation services in the catalogue so they cannot be billed on top of the automatic consultation line.

## 11. Database changes (prepare only, do not run)

- Create `clinic_fee_versions`.
- Add `fee_version_id` to `patient_billing_items`.
- Backfill: doctor fees become `consultation_new`, and repeat and follow-up start as the **same amount**, so bills do not change on release day.
- Stored registration fees are copied as **disabled**. They have never been charged; switching them on silently would raise patients' bills. The owner confirms.
- Keep the old columns for one release. No deletes.

## 12. UI proposal

One "Fees & billing" page in the approved colourful style: a card per charge (Registration, New consultation, Repeat, Follow-up, Emergency) showing the amount large, On/Off, "once per patient" or "every visit", free-follow-up days, and "2 branches differ". Unconfigured cards are amber "Not set", free ones say "Free". Editing opens a popup with amount and "from which date". At the desk: a short itemised list and a total instead of one unexplained figure. A mock-up comes first, for your approval.

## 13. Security and tenant isolation risks

| # | Risk | Evidence | Severity |
|---|---|---|---|
| 1 | Anyone with `billing.create` (Doctor and Receptionist by default) can change any line price at checkout, down to 0, without `discount.apply`; the staff discount limit does not apply | `CheckoutController` validates `prices.*` only as 0 or more; `EncounterCheckout::bill()` uses the sent price | High |
| 2 | An admin limited to one branch can change clinic-wide billing settings, including the **UPI ID where patients pay** | `updateBilling` / `updateCheckIn` have no `authorizeClinicWide()` | High |
| 3 | A member with `catalog.manage` limited to one branch can price another branch or the whole clinic | `PricingController` and `CatalogPricing::change()` check the clinic, not the member's branches | Medium |
| 4 | A doctor's fee change is audited without old and new amount | `practitioner.profile_updated` records practice areas only | Medium |
| 5 | A branch price cannot be removed to inherit again | `CatalogPricing` has no close operation | Low |

Between clinics: the price endpoints and settings saves are tied to the active clinic; no cross-clinic path was found in what was read. This was not penetration-tested.

## 14. Tests needed

1. Two clinics, different fees, each billed its own.
2. Two branches: inherited, overridden, override removed.
3. New, repeat, follow-up, emergency each use the right fee.
4. Registration and consultation as separate lines; only one of them; both; neither.
5. Free (0), disabled and not configured behave differently.
6. Free follow-up window: inside, last day, outside, different case.
7. Future-dated price; past date refused.
8. Old bills, payments and refunds unchanged after a price change.
9. Registration never charged twice (repeat visit, second branch, retry, double submit).
10. Same visit: consultation not billed twice (check-in then checkout; catalogue consultation).
11. Desk total differs from server total → refused.
12. Fee change refused for receptionist, doctor and branch-limited admin; audited when allowed.
13. Clinic A cannot read or change clinic B's fees.
14. Checkout price edit without permission refused.
15. Backfill: bills before and after are identical.

## Suggested order

1. Permission gaps 1 to 3 (no data model change).
2. Data model and resolver, with tests.
3. Desk flows.
4. Fees page and branch overrides.
