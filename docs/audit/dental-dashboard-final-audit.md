# Dental dashboards: final audit (22 Dec 2026)

Phase 2 is not declared complete by this work. Verdict for the dashboards alone is in section 10.

## 1. Original findings (what was meant, built, changed)

- **Intended (Phase 1, 16 Dec):** one Dashboard route, one engine (`DashboardEngine` + `WidgetRegistry` + nine sources), widgets chosen by permission, plan and branch, never by role name; `DashboardFocus` only sets the starting arrangement. Reports: `unified-dashboard-2026-12-16.md`, `dashboard-final-permission-audit-2026-12-16.md`.
- **Built beyond that:** a separate "My Day" page for practitioners (`Today/Index`, `Today/DoctorDay`), the Front Desk page for the desk, and the old Command Center parts (`CommandCenter/*`), which are now only building blocks used by the Dashboard and My Day. There is no standalone Owner Command Center page any more: the owner's Command Center is the Dashboard (`clinic.dashboard`).
- **Git:** `Today/DoctorDay.tsx` was never committed (it came from the uncommitted 13-14 Dec rebuild); the pre-rebuild copy in `oralcares-backups/doctor-ui-before-rebuild-2026-12-21` has the same structure I restored: header, reminders, "Today in numbers", patients and appointments.

## 2. Problems found

1. **Owner:** a wall of eight quick-action buttons above the figures; sections in the order buttons, figures, analytics, operations, clinical, staff, finance, inventory, alerts; branch performance, outstanding patients, payment methods, expense split and the team hidden by default.
2. **Doctor:** two main dashboards in the sidebar (Dashboard and My Day), the landing page was the engine Dashboard, and the dentist's My Day showed only the day's patients and appointments: results to review, follow-ups, lab work, treatments under way, recent activity and the doctor's own numbers were missing (they existed only for non-dental practitioners).
3. **Department staff (diagnostic lab, dental lab):** no dashboard content at all; X-ray staff only had imaging cards, and only when the plan carries X-ray.
4. **Mine, this session:** I first stripped My Day's numbers, header and reminders and turned the Front Desk into a "Queue" page; both were wrong and were put back or renamed (below).
5. **Dental lab statuses** stopped at "in progress / ready", with no design or dispatch step.

## 3. What was rebuilt

| Area | Change |
|---|---|
| Owner and administrator Dashboard | Quick actions no longer start on screen (still in Customize). Order is now key figures, financial analytics, clinic operations, staff and doctor performance, clinical overview, financial operations, alerts, inventory. Branch summary, "Numbers for any dates", outstanding patients, payment methods, expense categories, team today and attendance start visible. Navigation stays in the sidebar |
| Cards and alignment | Figures, buttons and empty widgets use one rule (`clinic/ui/balanced.ts`): every card in a row has one width and one height, a short last row shares the width, an odd last card on a phone takes the row. Applied to the Dashboard figures, My Day, Patients, Billing and the shared `Figures`. Segmented controls stay on one line; on a phone the Patients/Appointments toggle spans the width |
| Doctor (My Day) | One dashboard for the role: login lands on My Day and the sidebar's second "Dashboard" is gone (the engine page still answers its address, for a doctor-owner who runs the desk and for old links). My Day keeps header, reminders, numbers, patients and appointments and now adds, from existing blocks, pending clinical work (including results), follow-ups due, pending lab cases, patients covered for another doctor, treatments under way, recent patient activity and the doctor's own numbers |
| Department dashboards | New block set for the lab and dental lab the clinic runs itself: waiting, in progress, sent today, urgent or due, and the work list; X-ray keeps its imaging blocks. "Department work" sits in their main menu. Plan rule: no X-ray department without the X-ray feature |
| Reception | Dashboard unchanged. The Front Desk page is now named Reception (page, sidebar and owner menu), without a greeting or figures, so it is not a second dashboard |
| Dental lab | Status steps added: order received, design, ready, dispatched |

### Design pass after review

- My Day now uses the Dashboard's own greeting header and its uppercase section labels (Key figures, Patients and appointments, Pending work and treatments), so it reads as part of the same product.
- My Day's Appointments panel lost the extra All / To come / Arrived / Missed filters (each row already shows its state); the Patients filter stays, and the figure cards are information only.
- A bug since the 21 Dec rebuild: My Day's Appointments panel was hidden on every desktop width, leaving one side empty. Fixed.
- My Day's patient search shows only for a long list (more than six patients); with a few patients it was only another row.
- Key-figure cards were taking half a desktop screen (an icon row, then a large figure, then a note, three or four to a row). From a tablet up they are now short and wide: icon on the left, label, figure and note on the right (about 90 px high instead of about 190 px). One row holds up to five cards on a desktop (My Day shows all five in one row; the owner's eight show as 4 + 4), three on a tablet, two on a phone, where they stay stacked as before. Labels, figures and notes start at the same height across a row. Built once in `AppleStat` and `balanced.ts` (a 60-column grid, so rows of 1 to 6 cards divide evenly), so every page that uses them (Dashboard, My Day, Patients, Billing, Appointments, Command Center) changed together.
- My Day's Patients and Appointments cards no longer have one fixed 440 px height: 1 row = 272 px, 2 = 344, 3 = 420, more = 440 with scrolling. A day with one patient no longer shows a screen of empty card.
- Icon cards were kept (a flatter strip and grouped-panel experiment was tried and withdrawn on review).
- The header buttons on My Day (Repeat Case, New Case, Book) were dropped; the top bar's New menu offers them.

## 4. What was preserved

The engine and every widget, the Phase 1 Dashboard design language, New Case and Repeat Case, permissions and branch scope rules, Billing's own widgets, the Queue Display, Physio, and the non-dentist doctor's My Day (HospitalHero layout). Nothing was deleted.

## 5. Final screen inventory

| Role | Landing | Main content |
|---|---|---|
| Owner, administrator | Dashboard | Hero, key figures, financial analytics and numbers, operations, staff and doctors, clinical, financial operations, alerts and approvals |
| Doctor | My Day | Header and reminders, numbers, patients and appointments, pending clinical work, follow-ups, lab cases, covering, treatments, recent activity, own numbers |
| Reception | Dashboard | New Case, Repeat Case, search, booking; collection, patients, new and repeat, waiting, with doctor, completed, outstanding; doctor availability, queue, appointments; pending invoices; needs attention |
| Billing | Dashboard | Receive payment, invoice, outstanding, reports; collection and outstanding; pending invoices, recent transactions, refunds |
| X-ray operator | Dashboard + Department work | Imaging figures and queue; work list |
| Diagnostic lab, dental lab | Dashboard + Department work | Four figures and a work list |
| Everyone with a queue job | Reception (work page) | Patient flow and desk panels |
| Waiting room TV | Signed link | Now and Next tokens, separate screen |

## 6. Role-wise results

Run in the browser on a seeded QA copy; 7 roles, 15 pages, 6 widths (90 page loads): no horizontal overflow, no error page, no empty page, correct landing.

| Role | Landing | Result |
|---|---|---|
| Owner | `/clinic/dashboard` | No buttons above the figures; hierarchy as section 3 |
| Dentist | `/clinic/consultations` | Full My Day |
| Reception | `/clinic/dashboard` | Complete |
| Billing | `/clinic/dashboard` | Complete for its permissions: own alerts and own billing day (see 6a) |
| X-ray operator | `/clinic/dashboard` | Imaging blocks (with the plan feature) |
| Diagnostic lab | `/clinic/dashboard` | Four figures, work list, sidebar entry |
| Dental lab | `/clinic/dashboard` | Same |

Not tested as separate logins: owner-doctor in Owner Mode and in Doctor Mode (covered by the automated `OwnerDoctorModeTest` and `SingleDoctorModeTest`, which pass).

### 6a. Billing Dashboard: final decision (22 Dec)

**Audit of the existing Day Closing first** (`DayClosingController`, `Billing\DayClosing`, `ClinicPermission`, routes, `DayClosingPermissionsTest`):

- Three separate permissions: `day_closing.view` (see it), `.perform` (count the cash and close the day), `.approve` (approve, correct or reopen). `perform` and `approve` each imply `view`.
- Defaults: Owner all; Reception view + perform; Billing Staff none; the Accountant template view only; Clinic Admin none (money permissions are the owner's alone).
- A closing is written with status **closed** (waiting). Approving, correcting and reopening need `.approve` and, as for a refund, the owner acting in Owner Mode (or a clinic admin confirming their password). Whoever closed a day cannot approve it, unless they are the owner. Every step is in the security audit with the figures it replaced. Closing moves no money and changes no bill or payment.
- So the workflow already supports "billing prepares, owner reviews": the owner gives Billing Staff `day_closing.perform` in Settings → Roles. Nothing else is needed.

**Decision: no permission, role template or financial logic was changed.** Billing Staff still hold no day-closing permission by default; that is the owner's choice per clinic. Verified (new test): with `perform` granted, Billing Staff get the Day Closing button and the closing status on their dashboard, can submit a closing (it arrives as *closed*), cannot approve or reopen it (403), and the owner sees it as "waiting for approval" and approves it. Revoking takes it away again.

**What Billing Staff now see instead of the missing blocks** (built only from the billing ledger they already read, `billing.view` reach, nothing new granted):

| Block | Content |
|---|---|
| Billing alerts | Bills unpaid for over a week; part-paid bills; payments recorded but not completed (7 days); refunds today; discounts waiting for the owner. Counts, amounts and a link each; "Nothing needs the desk right now." when clear |
| Your billing today | The signed-in person's own bills raised, payments taken and what is still due on their bills. Their own, not the clinic's day |
| Already there | Today's collection, outstanding, pending invoices, recent transactions, refunds and discount requests |

These two blocks are for the billing desk only (billing workspace, and not the front desk or the clinic's management, who have their own dashboards). If a person with no staff record signs in, "Your billing today" draws nothing rather than a wrong figure.

**What stays away from Billing Staff** (checked in the layout, the data sent and the pages): net income, profit, salaries, expenses, expense categories, financial tasks, the financial summary, the day-closing status (until the owner grants it), team and setup blocks. Expenses, net after expenses and profit are computed only for someone holding `expense.view` / `profit.view` / `payroll.view`; Billing Staff hold none, so those figures are never calculated for them. The expenses, payroll, financial-summary and day-closing pages answer 403. One change: the monthly **target** in "This month's money" is the owner's goal, so it is now shown only to someone who may read profit (the owner, and an accountant with `profit.view`). Receptionist, Manager and Billing Staff still see the month's collections against last month, without the target. Nothing else of that block changed.

**API:** the Dashboard calls a widget's source only if that member is allowed the widget; the new blocks use the same rule. A disallowed widget is neither in the layout nor in the data, even if the member arranges every card on.

**Small display change for the owner:** the Day closing status block now says "waiting for approval" for a day closed at the desk and not yet approved. It is wording only; no logic.

**Verification:** new `BillingDashboardTest` (5 tests, 242 assertions); with the Portal, Billing and Departments folders 572 passed, 0 failed. Browser (QA copy, throwaway database): the Billing login at 360, 390, 430, 768, 1024 and 1440: both blocks present, no overflow, no clipped card, no money word of the owner's in the page text; the figures on screen matched the seeded bills (collected 500, outstanding 1,900, unpaid over a week 900, part-paid 700, own bills 1,200). Not done: the full suite after this change.

**Billing verdict:** complete for its permissions. The day-closing step is available the moment the owner grants `day_closing.perform`; I did not grant it.

## 7. Mobile, tablet and desktop

Widths 360, 390, 430, 768, 1024, 1440. Measured: document overflow, error page, empty page. By eye (screenshots) at 390: My Day (header, numbers, tabs, pending work, follow-ups, treatments), department dashboard and the Reception page at 1440/390. Screenshots are shown in the session, not stored as files. A real-tab width check caught one regression of mine (a scroll row widening the page); it was fixed.

## 8. Permissions and data scope

- Owner-only money stays with `ledger()` permissions: billing's own figures show for billing, none for reception without billing rights (existing tests). Profit, expenses and salaries need their own permissions, which Billing Staff do not hold; the owner's monthly target needs `profit.view` (see 6a).
- The department blocks read only orders of this clinic, at the member's branches, for a doctor within patient reach; patient name, UHID and the order only. Another clinic's or branch's order answers 404; a clinic that runs the work another way draws nothing.
- The owner, doctor and desk do not receive the department blocks by default.
- The doctor's covered patients come from running covers only.
- Tests: `DepartmentWorkTest` (11), `RoleDashboardsTest`, `RoleAwareDashboardTest`, `DashboardPermissionCombinationTest`, `OwnerCommandCenterDashboardTest`, `SingleDoctorModeTest` and the rest of `tests/Feature/Clinic/Portal` (310 passed).

## 9. Test results

Full suite, run once on the final PHP code (after the dashboard changes; only screens changed since): **6,475 passed, 9 skipped, 0 failed** (45,664 assertions, 1,644 s). Earlier in the day the same suite had 6,464 passed and 3 failures of mine (navigation and permission lists that did not know the new entries), fixed. `npm run build` passes; TypeScript shows 18 errors, all older ones in `resources/js/ovs`. Screens (TSX) have no automated tests: they were checked in the browser.

## 10. Outstanding and verdict

- **Billing:** decided (see 6a). Billing Staff keep their permissions; they get billing alerts and their own billing day, and day closing once the owner grants `day_closing.perform`. "Pending financial tasks" stays with whoever holds `expense.*`.
- **Doctor:** the engine Dashboard still answers its address for doctors (kept for the doctor-owner and old links); there is no per-doctor Customize on My Day.
- **Doctor (non-dental practitioners and nurses):** their My Day keeps the older layout, not reviewed or rebuilt (Physio was out of bounds).
- Tablet screenshots, owner-doctor logins and a real device were not hand-tested; no stored screenshot files.
- X-ray staff see an empty page where the plan lacks the X-ray feature (intended, but a message would help).
- Nothing committed; no migration run; the new permission migration still needs approval.

**Dashboard verdict: NOT READY FOR PHASE 2 CLOSURE.** The architecture is now one dashboard per role and each role's content is in place and tested; the open items above and the earlier Phase 2 blockers remain.
