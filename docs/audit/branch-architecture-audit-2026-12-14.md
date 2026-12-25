# Branch-aware configuration: audit and proposed architecture

Date: 2026-12-14. Scope: Dental Clinic Portal. **No code, migration or data was changed for this audit.** Fee details are in `fee-settings-audit-2026-12-14.md`.

**How this was checked:** code reading and searches (models, controllers, services, print views, migrations). "Has branch column" comes from a text scan of migrations. Pages were not each exercised with two branches, so rows marked *verify* need a two-branch test before they are changed.

## 0. Short verdict

The base is already branch-aware: one active branch per session (server-checked switch), branch roles, branch queues, rooms, hours, holidays, inventory, bills, document numbers and price overrides. **No rebuild is needed.** The gaps are in money configuration (fees, UPI), identity on a few documents and messages, and a handful of clinic-only masters.

No new "single clinic" mode is needed: a single clinic is a clinic with one branch.

## 1. Branch-scope matrix

Inherit = branch may leave it empty and use the clinic value. Roles: O owner, CA clinic admin (all branches), BM admin limited to branches, D doctor, R receptionist, B billing.

| Setting / data | Today | Target | Inherit / override | Edit (view) | Used by | Tables / service |
|---|---|---|---|---|---|---|
| Name, code, address, phone, GSTIN, registration no. | Branch | Branch | Phone falls back to clinic | O, CA, BM own | Print, header | `branches` (no `code` or `email` column found) |
| Legal name, logo on documents, print colours | Clinic | Clinic | No | O, CA | Print | `clinics` |
| Opening hours | Branch, clinic fallback | Same | Yes / yes | O, CA, BM | Booking | `clinic_operating_hours` |
| Holidays | Clinic-wide or branch | Same; add special opening hours | Yes / add | O, CA, BM | Booking | `clinic_holidays` |
| Floors, rooms, chairs | Branch | Branch | No | O, CA, BM | Queue, desk | `clinic_rooms`, `BranchLayout` |
| Departments | Clinic (no branch column found) | Clinic list, per-branch on/off | Yes / off | O, CA | Staff, queue (*verify*) | `clinic_departments` |
| Specialties | Clinic and `branches.specialties` | Same | Yes / narrow | O, CA | Nav, intake | `clinic_specialties`, `branches` |
| Staff and doctor assignment | Branch | Branch | No | O, CA, BM | Roster | `clinic_employee_branches` |
| Doctor availability | Branch | Branch | No | O, CA, BM | Booking | `doctor_availabilities` |
| Queue and check-in choices | Clinic, branch override for queue | Same | Yes / yes | O, CA, BM | Front desk | `patient_flow_config`, `BranchLayout::checkInOverride` |
| When the fee is collected, show fee | Clinic | Clinic | No | O, CA | Desk | `patient_flow_config` |
| Registration fee | Clinic, **saved but never charged** | Clinic default, branch override | Yes / yes, 0 allowed | O, CA; BM own | Desk, billing | `billing_config` |
| Consultation: new / repeat / follow-up / emergency | **One fee per doctor** | Clinic default, branch override, optional doctor override | Yes / yes | O, CA; BM own | Desk, checkout | `doctor_profiles.consultation_fee` |
| Procedure and imaging prices | Clinic price + branch price | Same | Yes / yes | O, CA; BM own | Checkout, plans | `catalog_price_versions`, `CatalogPricing` |
| Packages | Clinic | Clinic | No (phase 2) | O, CA | Billing | `clinic_packages` |
| Tax mode, percent, discount limit, receipt footer | Clinic | Clinic | No | O, CA | Bills | `billing_config` |
| UPI ID, accepted payment methods | Clinic | Clinic default, branch override | Yes / yes | O, CA (BM only if owner allows) | QR, checkout | `billing_config`, `upi_qr` partial |
| Invoice / receipt / refund numbers | Branch series | Keep | No | System | Bills | `numbering_sequences`, `config/clinic_numbering.php` |
| Other numbers (Rx, encounter, lab) | Organisation series | Keep | No | System | Clinical | same |
| Patients | Clinic record, branch activity | Same | n/a | By branch reach | All | `patients`, `patient_branch_activity` |
| Appointments, visits, queue | Branch | Branch | n/a | O, CA, BM, D, R | Operations | `appointments`, `patient_visits`, `queue_entries` |
| Bills, payments, refunds, day closing | Branch | Branch (history never changes) | n/a | O, CA, BM, B, R | Billing, reports | `patient_billings` and related |
| Outstanding, billing register, reports | Branch reach applied | Keep | n/a | By permission | Finance | `BillingRegister`, `ClinicReports` |
| Inventory stock, batches, purchases, transfers | Branch | Branch | n/a | O, CA, BM | Inventory | `inventory_*` |
| Item master, suppliers | Clinic | Clinic | No | O, CA | Inventory | `inventory_items`, `inventory_vendors` |
| Expenses | Branch | Branch | n/a | By permission | Finance | `clinic_expenses` |
| Salary, payroll | Clinic | Clinic; add branch column in reports later | No | O, CA | Payroll | `clinic_payroll_*` |
| Lab orders | Branch | Branch | n/a | Clinical | Lab | `lab_orders` |
| Medicines, investigations, consent types | Clinic | Clinic | No | O, CA | Clinical | `clinic_medicines`, `clinic_consent_types` |
| Tasks, documents | Clinic (no branch column) | Optional branch tag later | n/a | Existing | Work | `clinic_tasks`, `clinic_documents` |
| WhatsApp connection and templates | Clinic | Clinic; add branch name, address, phone variables | No | O, CA | Messages | `ClinicWhatsApp` |

### Global branch selector, module by module

| Module | Follows selected branch on the server? |
|---|---|
| Dashboard, Appointments, Reception/queue, Visits, Inventory, Day closing, Lab, Search (appointments) | Yes |
| Patients, Treatment board and plans, Imaging, Message centre, Tasks | By member's branch reach (`PatientBranchAccess`), not necessarily the selected one |
| Billing register, Outstanding, Reports, Expenses | By permission reach plus their own branch filter |
| Doctors/staff, Payroll, Services, Settings | Clinic-level pages |

This mix is reasonable (a patient belongs to the clinic), but each list should say which branch it is showing. *Verify* with two branches before changing.

## 2. Clinic default and branch override

Five states, kept distinct everywhere:

| State | Stored as | Shown as |
|---|---|---|
| Inherited | no branch row | "Clinic price ₹500" |
| Custom | branch row with a value | "This branch ₹650" |
| Explicit zero | branch row with 0 | "Free at this branch" |
| Disabled | branch row, `is_available = false` | "Not offered here" |
| Missing | neither level has a value | "Price not set", billing asks, never silently 0 |

Resolution: doctor override (consultation only) → branch row → clinic row → missing. One resolver service; screens never compute it. Removing a branch override ("Use clinic price") must be possible; today it is not.

## 3. Single branch and multi branch

| | One branch | Several |
|---|---|---|
| Selector | Hidden (already so) | Shown |
| Editing | Settings and Services edit the clinic value; address and hours open that one branch | Branches → branch → Manage holds overrides |
| Words | "Clinic address", "Price" | "Branch price", "Clinic price" |
| Adding a second branch | | Existing values stay as clinic defaults, so nothing is re-entered |

Same tables and same screens in both cases.

## 4. Pricing inheritance

- Procedures and imaging: already correct in storage (`catalog_price_versions`, immutable, branch or clinic).
- Registration and the four consultation types: add them as priced items in the same versioned price table, not as new config keys. No amounts are seeded.
- Visit type must reach billing (Repeat Case does not send it today).
- A bill keeps the amount it was made with. Changing any price never recalculates old bills.

## 5. Address on documents and messages

| Document | Today |
|---|---|
| Invoice, thermal receipt, prescription, estimate, visit summary, consent form | Branch address from the record's branch |
| Appointment slip | Branch name only, no address |
| Payslip, report PDF | Clinic-level (acceptable) |
| Patient summary | Branch names against dates |
| WhatsApp / reminders | No branch address variable found |

Rule: the branch of the **record** (bill, appointment), never the branch currently selected, and never the main branch as a substitute. Legal name stays clinic-wide. If a branch has no address, print none and warn in branch setup. GSTIN is already per branch.

## 6. Roles and permissions

| Action | O | CA | BM | D | R | B |
|---|---|---|---|---|---|---|
| Add or close a branch | Yes | Yes | No | No | No | No |
| Branch details, hours, rooms | Yes | Yes | Own | No | No | No |
| Clinic-wide money settings | Yes | Yes | No | No | No | No |
| Branch price override | Yes | Yes | Own | No | No | No |
| Change a price on a bill (`price.override`) | Yes | Yes | Own | No | No | Own |
| Discount | Yes | Yes | Own | No | No | Own |
| Work in a branch | All | All | Assigned | Assigned | Assigned | Assigned |

The money rows are what the 2026-12-14 permission fixes enforce. "BM" is a Clinic Admin without all-branches access; no new role is needed.

## 7. Database changes needed (none executed)

1. Visit fee kinds in the versioned price table (or a sibling table with the same shape).
2. A way to end a branch override (close the version; possibly no schema change).
3. Branch `code` and `email`.
4. Branch payment settings (UPI ID, methods), stored with the branch like `BranchLayout` does (*possibly no migration*).
5. Optional branch availability for departments.
6. Special opening hours on a date.

Also pending from earlier work, not run: chair-in-room, and the `price.override` role migration.

## 8. Existing bugs and gaps

1. Registration fee is saved but never charged.
2. New, repeat, follow-up and emergency visits charge the same doctor fee; Repeat Case does not send the visit type.
3. A branch price cannot be removed to go back to the clinic price.
4. A branch-limited admin can still change a doctor's consultation fee, which applies in every branch.
5. A branch-limited catalogue user can still rename or switch off a service for every branch.
6. UPI ID is one per clinic, so branches cannot collect separately.
7. Appointment slip has no address; messages carry no branch address.
8. Treatment checkout discount does not apply the owner's discount limit.
9. Session package sale price can be edited by Doctor and Reception. This sits in Physio services, so it was not touched.

Items 4, 5 and 8 are permission gaps outside the three approved fixes.

## 9. Screens

- **Branches → branch → Manage:** Overview · Timings and holidays · Floors and rooms · Team · Queue · Prices and fees · Payments. The first five exist; the last two are new, and show each row as Inherited or Custom with "Use clinic value".
- **Services and prices:** clinic price plus branch columns (exists).
- **Settings:** clinic-wide only, each money block labelled "applies to every branch".
- One branch: no override columns anywhere.

## 10. Migration and backward compatibility

1. Additive migrations only; no column removed.
2. Existing clinic values become the clinic defaults; no branch rows are created, so behaviour is unchanged on day one.
3. Doctor consultation fee stays as the doctor override and keeps winning until visit fees are set.
4. Registration fee is **not** switched on automatically for clinics that typed one long ago; the owner confirms once.
5. Old bills, payments and refunds are never rewritten.
6. Rehearse on a copy of the database before any real run.

## Suggested build order

1. Permission gaps 4, 5, 8.
2. Visit fees with inheritance, and registration fee charging.
3. "Use clinic price" and the branch Prices tab.
4. Branch UPI and payment settings.
5. Address on slip and messages.
6. Departments, special hours, branch code and email.

## Decisions needed

1. May a branch admin set their branch's UPI ID, or only the owner?
2. Should a doctor's own fee beat the branch fee? (Proposed: yes.)
3. Charge the saved registration fee only after the owner confirms? (Proposed: yes.)
4. The five fee decisions in section 8 of the fee audit.
