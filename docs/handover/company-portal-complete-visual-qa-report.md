# OralCares Company Portal — Complete Visual QA, UI/UX & Browser Defect Audit

**Audit Date:** 2026-12-15 / 2026-12-16  
**Environment:** `http://localhost:8000` (Laravel 12 / Inertia React v3 / Tailwind)  
**Authenticated Context:** `admin@oralcares.in` (`Harsh Contractor`, `master_admin`)  
**Build & Runtime Basis:** Inspected initially against live Vite (`http://[::1]:5173`, which timed out with `AbortError` on `@react-refresh`), then safely switched to existing built assets (`public/build/manifest.json`, built `2026-12-15 16:42:38`) after verifying and backing up `public/hot` (`http://[::1]:5173`, 17 bytes). Five Company frontend files modified separately at `2026-12-16 00:18:56` (`ClinicWhatsApp.tsx`, `Marketing/WhatsApp/Index.tsx`, `Marketing/Instagram/Settings.tsx`, `Crm/Commercial/Show.tsx`, `Finance/PaymentsWorkspace.tsx`) were cross-checked directly in source code (`git diff`) alongside the built runtime.  
**Audit Constraints:** Strictly read-only. Zero source code edits, zero database mutations, zero migrations, zero Clinic Portal edits, zero real external messages/payments/invitations sent. Original `public/hot` state (`http://[::1]:5173`) was restored identically at completion.

---

## Executive Summary

Across **175 discovered Company `GET` routes** and **84 checklist items**, the Company Portal's visual foundation, responsive grid discipline, and calculation reconciliation are **generally strong**—desktop (`1920`–`1024`) through mobile (`360px`) rendered with **zero horizontal page overflow (`scrollWidth <= innerWidth`)** on every tested screen, and Finance/GST/Reports figures reconcile cleanly.

However, the audit uncovered **1 P0/P1 route/overlay defect**, **12 P1/P2 frontend, UX, responsive & accessibility defects**, and **systemic shared-component issues** that should be repaired before production sign-off:

1. **Modal Clipping Inside Cards (`P1`, Shared Component `CrmModal`):** `CrmModal` renders inline (`fixed inset-0`) without `ReactDOM.createPortal(..., document.body)`. When placed inside a `<CrmSection>` (`overflow-hidden` + transform animation), such as on `/company/marketing/messages` (`Filter messages`), the modal is trapped and clipped top and bottom inside the card.
2. **Sticky Bottom Bar Overlaps (`P2`, Shared Component `CrmActionBar`):** `CrmActionBar` (`sticky bottom-3 z-20`) floats directly over interactive inputs, checkboxes, and helper links on scrolled forms (`/company/administration/settings`, `/company/crm/leads/1/profile`, `/company/crm/settings`, `/company/crm/leads/create`, `/notifications/preferences`, `/company/marketing/audiences/create`, `/campaigns/create`, `/automations/create`, `/automations/1/edit`).
3. **Broken / Missing Entry Routes (`P1`/`P2`):** `/company/pipeline` returns `404` (unlike `/company/crm/pipeline` which redirects to `/company/crm/deals`), and `/company/people` returns `404` (unlike `/company/crm`, `/company/marketing`, `/company/customer-success`, `/company/finance`).
4. **Navigation & Mobile Tab Clipping (`P2`):**
   - On `/company/marketing/instagram/settings`, `/lead-sources`, and `/templates`, the 9-tab horizontal strip stays scrolled to `left=0`, pushing the active tab off-screen at `360px`/`390px`.
   - Left floating rails omit key destinations (`Sales Teams`, `Message Log`, `Execution Logs`, `Lifecycle`, `Subscriptions`, `Usage`, `Org structure`, `Performance`, `Assets`, `Incentives`, `Workflows`, `Clinic WhatsApp`).
5. **Credential Autofill Heuristics (`P2`):** While secret inputs now include `autoComplete="new-password"` + `name`, adjacent text fields (`Account ID`, `Phone number ID`, `Display number`, `Clinic` search) in `/company/marketing/whatsapp`, `/instagram/settings`, and `/company/clinic-whatsapp` lack `name` and `autoComplete="off"`, triggering Chrome password/username autofill heuristics.
6. **Public 404 Navigation Leak (`P2`):** `resources/views/errors/minimal.blade.php` assumes any non-`/clinic/*` 404 belongs to the Company Portal, exposing `"Go to dashboard"` (`/company/dashboard`) and `"Or jump to: CRM, Marketing, Customers, Finance, People, Admin"` on unauthenticated 404s like `/enquiry`.
7. **State, Filter & Business Clarity Defects (`P2`/`P3`):**
   - `/company/audit`: `Clear` resets the URL but leaves the stale search term (`"zzzzz"`) inside the uncontrolled `<input type="search">` (`defaultValue`).
   - `/company/marketing/instagram` vs `/instagram/settings`: Overview claims `"Auto top-up is off"` while Settings (built bundle) defaulted the checkbox to checked (fixed in source `00:18` edit, pending rebuild).
   - `/company/admin/packages`: `Edit package` modal states `"GST included"` while `INV-2627-00001` billed `+18% GST` on top of `₹10,000`.
   - `/company/crm/leads/1`: Contradictory `"Won — active customer"` banner directly above `"Clinic setup was cancelled — not paid in full"`, skipped stages marked `Done`, and `Money` tab `Payment: not yet` / `Won: done`.
   - `/company/crm/quotations/1`: Hero banner calls a `Part paid` (`42%`, `₹6,800 Outstanding`) quotation `"Settled and invoiced"` with no `Record payment` / `Revise` button on that screen.
   - `CrmCommandPalette` (`Ctrl+K`): Clicking `Deals 0` renders a blank listbox with footer `"3 results"`, and `"Pages"` header repeats above every page match.
   - `/company/people/roles/1` (`Super Admin`): Duplicate readable permission labels (`Manage employees` x2, `View employees` x2, etc.).
8. **Systemic Form Accessibility (`P2`/`P3`):** Dozens of search inputs, `<select>` elements, and modal controls lack `id`/`name`/`<label for>` associations; `<input type="number">` without `max` exposes `valuemax="0"` in Chromium's AXTree; `<tr role="button">` / `<div role="button">` and `<a>` wrap nested `<button>`/`<a>` elements on `/company/crm/deals`, `/company/crm/my-workspace`, and `/company/marketing/automations`.

---

## 1. Complete Screen Inventory (84 Checklist Items + Discovered Routes)

> **Classification Key:**
> - `VISUALLY VERIFIED` — Inspected visually + DOM/style telemetry on desktop (`1440px`).
> - `FUNCTIONALLY VERIFIED` — Interactive flows, tabs, filters, redirects, modals, or GET endpoints exercised without errors.
> - `RESPONSIVE VERIFIED` — Tested across multi-viewport matrix (`1920`–`360` or `1440/768/390/360`) with `0` horizontal overflow and intact layout.
> - `ISSUES FOUND` — One or more confirmed defects (`P0`–`P3`) recorded.
> - `PARTIALLY VERIFIED` — Index/empty state/modal UI verified, but detail views or populated rows could not be exercised (`0` QA records or read-only limit).
> - `NOT VERIFIED` — Route requires non-existent QA records/tokens or returned 404.

| # | Checklist Item | Discovered Route(s) | QA Data State | Viewports Tested | Classification | Notes |
|---|---|---|---|---|---|---|
| 1 | Login & Authentication | `/company/login`, `/forgot-password` | Active | 9 (`1920..360`) | `RESPONSIVE VERIFIED` / `ISSUES FOUND` (P3) | Checkbox lacks `id`/`name`; `app.css` loaded twice |
| 2 | Master Admin Dashboard | `/company/dashboard` | Populated (1 Won, ₹5K) | 9 (`1920..360`) | `ISSUES FOUND` (P3) | Same route as Company Dashboard (`master_admin` view); `360px` label truncation |
| 3 | Company Dashboard | `/company/dashboard` | Populated | 9 (`1920..360`) | `ISSUES FOUND` (P3) | `Sales` vs `Sales people` mismatch, `"this month"` hardcoded |
| 4 | Global Search / Command Palette | `Ctrl+K` + `GET /company/search` | Populated (Deals/Pages) | `1440` | `ISSUES FOUND` (P2) | Blank `Deals 0` tab state + stale `"3 results"` footer; repeated `"Pages"` heading |
| 5 | Calendar | `/company/calendar` | 4 Dec 6 events | 9 (`1920..360`) | `ISSUES FOUND` (P3) | 4th event hidden without `+1 more`; modal selects/inputs lack `id`/`name` |
| 6 | Profile | `/profile` | `Harsh Contractor` | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | Missing `name` on inputs, password accessibility warning |
| 7 | Notifications | `/notifications`, `/notifications/preferences` | 1 Unread | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P2/P3) | Clinic categories leaked (`Patient`, `Doctor`, `Lab`); `Load more` on 1 item; `CrmActionBar` overlap at `360px` |
| 8 | CRM Overview | `/company/crm`, `/company/crm/overview` | 1 Won, ₹12K | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | Contradictory `"Nothing in the pipeline yet"` empty card |
| 9 | My Workspace | `/company/crm/my-workspace` | 1 Quotation | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P2) | Nested `<button>` inside `<a>`; modal missing `name` |
| 10 | Leads (Index / Create) | `/company/crm/leads` (redirect), `/company/crm/leads/create` | Form verified | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | Hidden select label warning; `360px` `CrmActionBar` overlap at `scroll=0` |
| 11 | Lead Details | `/company/crm/leads/1` | 1 Deal (`Won`) | 9 (`1920..360`) | `ISSUES FOUND` (P2) | Contradictory Won/Cancelled setup cards & stepper state; narrow tab clipping (`502px`) |
| 12 | Lead Profile | `/company/crm/leads/1/profile` | 1 Deal | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P2) | 4 spinbuttons `valuemax="0"`; 7 missing `id`/`name`, 2 bad `<label for>`; `CrmActionBar` overlap |
| 13 | Pipeline | `/company/crm/pipeline` (redirect), `/company/pipeline` (`404`) | Redirects to `/deals` | `1440` | `ISSUES FOUND` (P1) | `/company/pipeline` returns `404`; no visual board (intentional table design) |
| 14 | Deals | `/company/crm/deals` | 1 Deal (`Archive 1`) | 9 (`1920..360`) | `ISSUES FOUND` (P2) | Nested interactive `<tr role="button">`; Won deal under Lost-Triage columns; truncation |
| 15 | Deal Details | `/company/crm/leads/1` | Same entity as Lead 1 | 9 (`1920..360`) | `ISSUES FOUND` (P2) | Same screen as #11 (`Lead` = `Deal` in schema/routes) |
| 16 | Demos | `/company/crm/demos` (redirects to `/my-workspace`), `/demos/{id}` | 0 Demos | `1440` | `PARTIALLY VERIFIED` | Redirect verified; `/demos/{id}` has 0 QA records |
| 17 | Trials | `/company/crm/trials`, `/trials/{id}` | 0 Trials | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `RESPONSIVE VERIFIED` | List & empty state clean (`name` missing on search); `/trials/{id}` unverified (0 records) |
| 18 | Quotations | `/company/crm/quotations` | 1 Quotation | 4 (`1440,768,390,360`) | `RESPONSIVE VERIFIED` / `ISSUES FOUND` (P3) | Search input lacks `name` |
| 19 | Quotation Details | `/company/crm/quotations/1` + PDF/Receipt | `QT-2026-0001` | 9 (`1920..360`) | `ISSUES FOUND` (P3) | Voided fix verified in built/live UI; banner mislabels `Part paid` as `"Settled"`; no `Record payment` / `Revise` |
| 20 | Sales Targets | `/company/crm/targets` | 0 targets set | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P2) | 3 modal spinbuttons `valuemax="0"`; `0 deals` ignores unowned Won deal |
| 21 | Sales Teams | `/company/crm/teams`, `/teams/{id}` | 0 Teams | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Omitted from CRM left rail; search missing `id`/`name`; `/teams/{id}` 0 records |
| 22 | CRM Settings | `/company/crm/settings` | Populated | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P2/P3) | `CrmActionBar` overlap; float `valuemin`; inputs lack `name` |
| 23 | Marketing Overview | `/company/marketing` (redirect), `/company/marketing/overview` | 0 Contacts/Campaigns | 9 (`1920..360`) | `RESPONSIVE VERIFIED` | Clean layout; left rail omits 6 secondary Marketing pages |
| 24 | Marketing Contacts | `/company/marketing/contacts`, `/contacts/{id}` | 0 Contacts | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Search missing `id`/`name`; `Export` active at 0 rows; `/contacts/{id}` 0 records |
| 25 | Contact Import | `/company/marketing/contacts/import` | 0 Batches | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Search missing `id`/`name`; batch detail unverified |
| 26 | Suppression Lists | `/company/marketing/suppression` | 0 Blocked | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | Stale `<title>` `"Contacts"`; `"0% reachable"` contradiction; search missing `id`/`name` |
| 27 | Conversations / WhatsApp Inbox | `/company/marketing/conversations`, `/canned-replies` | 0 Threads | 9 (`1920..360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Search missing `id`/`name`; right-pane empty copy; lead handoff untested (0 threads) |
| 28 | Messages | `/company/marketing/messages` | 0 Messages | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P1) | `Filter messages` modal clipped inside `CrmSection`; grammar `"with who it was"` |
| 29 | Audiences (Segments) | `/company/marketing/audiences`, `/audiences/create` | 0 Segments | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P2/P3) | `CrmActionBar` overlap at `768px`; 7 form fields missing `id`/`name`/labels; `/audiences/{id}` 0 records |
| 30 | Campaigns | `/company/marketing/campaigns`, `/campaigns/create` | 0 Campaigns | 9 (`create`) / 4 (`index`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | `CrmActionBar` overlap at `430px` (`scroll=0`); search/name missing `id`/`name`; `/campaigns/{id}` 0 records |
| 31 | Instagram | `/company/marketing/instagram`, `/instagram/settings` | 0 Accounts/Posts | 9 (`index`) / 4 (`settings`) | `ISSUES FOUND` (P2) | Contradictory Auto top-up state; mobile tab off-screen (`360/390px`); clinic-facing Quick Ideas copy; un-attributed text inputs |
| 32 | Automations | `/company/marketing/automations`, `/1`, `/1/edit`, `/create` | 2 Seeded Rules | 9 (`/1/edit`) / 4 (others) | `ISSUES FOUND` (P2) | Nested interactive `<tr role="button">`; `CrmActionBar` overlap; `Select` truncation; label/`id`/`name` issues |
| 33 | Execution Logs | `/company/marketing/executions` | 0 Runs | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `RESPONSIVE VERIFIED` | Omitted from left rail; `/executions/{id}` 0 records |
| 34 | Analytics | `/company/marketing/analytics` | 0 Campaigns | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | `"0% reachable"` contradiction; `"Audience"` label drift vs `"Segments"`; `Export` enabled at 0 |
| 35 | Lead Sources | `/company/marketing/lead-sources` | 0 Sources | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P2) | Active `Lead sources` tab clipped off-screen at `360/390px` |
| 36 | Marketing Settings | `/company/marketing/settings`, `/whatsapp`, `/templates` | 0 Numbers/Templates | 9 (`settings`) / 4 (others) | `ISSUES FOUND` (P2) | `Templates` tab off-screen at `360px`; WhatsApp text inputs lack `name` & `autocomplete="off"`; empty `<form>` in `Safety` |
| 37 | Customers Overview | `/company/customer-success` | 0 Customers | 9 (`1920..360`) | `ISSUES FOUND` (P3) | Red gradient on empty `Renew 0` tab; watermark behind arrow buttons; rail tooltip overlap |
| 38 | Organizations / Accounts | `/company/customer-success/customers`, `/accounts`, `/accounts/1` (`404`) | 0 Accounts | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | `Give an owner` & `Export` active at 0 rows; search missing `id`/`name`; `/accounts/{id}` 0 records |
| 39 | Branches | Inside `/customer-success/accounts/{id}` | 0 Accounts | — | `NOT VERIFIED` | No standalone route; requires existing customer organization |
| 40 | Subscriptions | `/company/subscriptions` (redirect), `/company/customer-success/subscriptions` | 0 Subscriptions | 9 (`1920..360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Omitted from nav/rail; `"Not recorded"` MRR copy; `search` missing `id`/`name`; `/subscriptions/{id}` 0 records |
| 41 | Renewals | `/company/customer-success/renewals` | 0 Paid Contracts | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Search input missing `id`/`name` |
| 42 | Lifecycle | `/company/lifecycle` (redirect), `/company/customer-success/lifecycle` | 0 Provisioned | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Omitted from nav/rail; search missing `id`/`name`; `/lifecycle/{id}` 0 records |
| 43 | Provisioning / Setup | `/company/customer-success/setup` | 0 In Setup | 4 (`1440,768,390,360`) | `RESPONSIVE VERIFIED` | All 3 tabs clean (`?view=stuck` verified 200 in Batch 4) |
| 44 | Usage | `/company/usage` (redirect), `/company/customer-success/usage` | 0 Accounts | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P2/P3) | Omitted from nav/rail; `"Over Capacity"` uses green badge; casing inconsistency |
| 45 | Support | `/company/support`, `/support/{id}` | 0 Tickets | 9 (`1920..360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | SLA modal inputs `valuemax="0"`, duplicate SLA triggers; `/support/{id}` 0 records |
| 46 | Support Library | `/company/support/library` | 0 Replies | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | Modal `Title*`/`Text*` lack `id`/`name`/labels; eyebrow says `"SUPPORT"` |
| 47 | Finance Overview | `/company/finance` | ₹5K in, ₹6.8K due | 9 (`1920..360`) | `RESPONSIVE VERIFIED` / `VISUALLY VERIFIED` | Clean layout, SVGs & numbers reconcile |
| 48 | Revenue | `/company/finance/revenue` | ₹0 MRR | 4 (`1440,768,390,360`) | `RESPONSIVE VERIFIED` / `VISUALLY VERIFIED` | Clean layout, 0 console/a11y issues |
| 49 | Invoices | `/company/finance/invoices` + PDF/modals | 1 Invoice (`INV-2627-00001`) | 9 (`1920..360`) | `ISSUES FOUND` (P1/P3) | `Issued` tab (`?status=sent`) misses `status='issued'` invoice; modal `valuemax="0"` & missing `id`/`name` |
| 50 | Payments | `/company/finance/payments` + modals | 1 Due, 1 Active + Void | 9 (`1920..360`) | `ISSUES FOUND` (P3) | `"1 payments"` pluralization typo; built asset had `/leads/` fix, live source already updated (`00:18`); modal `valuemax="0"` |
| 51 | Vendors | `/company/finance/vendors` + modals | 0 Vendors/Bills | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Modal controls lack `id`/`name`/labels; `Next date` starts `invalid="true"` |
| 52 | GST Reports | `/company/finance/gst` + CSV export | 1 Invoice (₹1,800 GST) | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | CSV export 200 OK; `<input type="month">` lacks `id`/`name` |
| 53 | Expenses | `/company/finance/expenses` + modal | 0 Expenses | 9 (`1920..360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | CTA `"Submit expense"` vs modal `"Log Company Expense"`; modal missing `id`/`name`/labels |
| 54 | Reimbursements & Claims | No `/finance/reimbursements` route; lives in `/company/me` | 0 Claims | — | `FUNCTIONALLY VERIFIED` | `/finance/reimbursements` & `/claims` return `404`; handled inside My Space |
| 55 | People Overview | `/company/people` (`404`) | — | `1440` | `ISSUES FOUND` (P2) | No `/company/people` overview or redirect (returns `404`) |
| 56 | My Space | `/company/me` | 1 Employee (`Harsh`) | 9 (`1920..360`) | `ISSUES FOUND` (P3) | `Documents` disclosure repeats `<h2>Documents</h2>`; modal missing `id`/`name`/`max` |
| 57 | Tasks | `/company/work` | 0 Tasks | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | `Add a task` modal `Task*`/`For*` lack `id`/`name`/labels |
| 58 | Performance | `/company/performance` | 0 Goals/Reviews | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Omitted from People left rail; modal fields lack `id`/`name`/labels |
| 59 | Employees | `/company/people/employees`, `/create` | 1 Employee | 9 (`index`) / 4 (`create`) | `ISSUES FOUND` (P3) | Search & `/create` inputs/selects lack `id`/`name`/labels |
| 60 | Employee Details | `/company/people/employees/1`, `/edit`, `/compensation` | 1 Employee | 4 (`1440,768,390,360`) | `RESPONSIVE VERIFIED` (`/1`) / `ISSUES FOUND` (`/edit`, `/comp`) | `/edit` & `/compensation` modal missing `name`/`id`/`max` |
| 61 | Organization Structure | `/company/people/structure` | 7 Depts, 7 Teams | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | Omitted from People left rail; modal missing `name` & `max` |
| 62 | Attendance | `/company/people/attendance`, `/attendance/employees/1` | 1 Record (`Harsh`) | 9 (`index`) / 4 (`detail`) | `ISSUES FOUND` (P3) | Date input & `Correct` modal `<select>` lack `id`/`name` |
| 63 | Working Calendar | `/company/people/working-calendar` | Default Mon–Fri | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | `Add a holiday` modal missing `name`, `Date*` starts `invalid="true"` |
| 64 | Leave | `/company/people/leave` | 0 Requests | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `RESPONSIVE VERIFIED` | Clean layout; row actions untested (0 leave types/requests) |
| 65 | Leave Types | `/company/people/leave-types` | 0 Types | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | `Add a leave type` modal controls lack `name`/`max` |
| 66 | Leave Balances | `/company/people/leave/balances` | 1 Employee row | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | `Year` spinbutton lacks `id`/`name` |
| 67 | Payroll | `/company/people/payroll`, `/payroll/1` (`404`) | 0 Runs | 9 (`1920..360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Modal controls lack `name`; `/payroll/{period}` 0 records |
| 68 | Payslips | `/company/me/payslips/{id}`, `/people/payroll/{p}/payslip/{e}` | 0 Payslips | — | `NOT VERIFIED` | Returns `404` because 0 payroll runs exist |
| 69 | Hiring | `/company/people/hiring` | 0 Openings | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | `Open a position` modal missing `id`/`name`/labels/`max` |
| 70 | Assets | `/company/people/assets` | 0 Assets | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Omitted from People left rail; modal `Cost` has no accessible name |
| 71 | Announcements | `/company/people/announcements` | 0 Notices | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | `New announcement` modal inputs lack `id`/`name`/labels |
| 72 | Incentives | `/company/people/incentives` | 0 Awards | 4 (`1440,768,390,360`) | `PARTIALLY VERIFIED` / `ISSUES FOUND` (P3) | Omitted from People left rail; modal missing `name`/`max` |
| 73 | User Management | No `/users` route; handled in `/people/employees` & `/security` | 1 User | `1440` | `FUNCTIONALLY VERIFIED` | `/company/users`, `/people/users`, `/admin/users` all `404` by design |
| 74 | Roles & Permissions | `/company/people/roles`, `/roles/1`, `/roles/23` | 18 Roles | 9 (`index`) / 4 (`detail`) | `ISSUES FOUND` (P2) | `/roles/1` (`Super Admin`) lists duplicate permission labels; no search/filter on `/roles` |
| 75 | Security | `/company/security`, `/company/account/two-factor` | 1 User, 1 Session | 9 (`security`) / 4 (`2FA`) | `RESPONSIVE VERIFIED` / `VISUALLY VERIFIED` | Clean across all 3 tabs and 9 viewports |
| 76 | Audit Logs | `/company/audit` | 9 Account Events | 9 (`1920..360`) | `ISSUES FOUND` (P2) | `Clear` resets URL/list but leaves `"zzzzz"` in `<input type="search">` |
| 77 | Integrations | `/company/integrations` | 0 Connections | 4 (`1440,768,390,360`) | `RESPONSIVE VERIFIED` / `VISUALLY VERIFIED` | Clean tabs, period toggles & secret warning banner |
| 78 | Company / Clinic WhatsApp | `/company/clinic-whatsapp` | 0 Connections | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P2) | Omitted from Admin left rail; non-secret modal inputs & Clinic search lack `name`/`autocomplete` |
| 79 | Packages | `/company/admin/packages` | 1 Package, 4 Add-ons | 9 (`1920..360`) | `ISSUES FOUND` (P2) | `"GST included"` copy contradicts `+18%` tax-exclusive billing; 22 modal inputs lack `id`/`name` |
| 80 | Reports | `/company/reports` + CSV export | Dec 2026 data | 9 (`1920..360`) | `RESPONSIVE VERIFIED` / `FUNCTIONALLY VERIFIED` | CSV export 200 OK; `From`/`To` modal inputs lack `name` |
| 81 | Administration Settings | `/company/administration/settings` | 7 Tabs | 9 (`1920..360`) | `ISSUES FOUND` (P2) | Sticky `CrmActionBar` overlaps form inputs across 7 viewports; 16 fields lack `name` |
| 82 | Workflows | `/company/workflows` | 0 Definitions/Runs | 4 (`1440,768,390,360`) | `ISSUES FOUND` (P3) | Omitted from Admin dropdown and Admin left rail; search input lacks `name` |
| 83 | Error & Utility Pages | `/company/error/{403,404,500}`, `/unauthorized`, `/session-*`, `/maintenance`, `/offline`, `/browser-unsupported`, `/enquiry` | Static/Utility | `1440` (+ 4 widths on `/enquiry`) | `ISSUES FOUND` (P2) | Global 404 (`/enquiry`) leaks Company nav links (`Go to dashboard`, `CRM`, `Finance`, etc.) |
| 84 | Additional Discovered Pages | `/company/notifications-ops` (`Delivery Log`), `/company/admin` (`404`), `/company/administration` (`404`) | 1 Notification | 4 (`1440,768,390,360`) | `VISUALLY VERIFIED` (`/notifications-ops`) | Clean Delivery Log; `/company/admin` & `/company/administration` return `404` |

---

## 2. Screenshots & Visual Evidence

All defect screenshots captured during the live audit are preserved in `docs/handover/screenshots/visual-qa/`:

1. `docs/handover/screenshots/visual-qa/marketing-messages-filter-modal-clipped.png` — `/company/marketing/messages` (`1440x900`): `Filter messages` `CrmModal` clipped inside `CrmSection` card.
2. `docs/handover/screenshots/visual-qa/marketing-settings-mobile-tab-offscreen.png` — `/company/marketing/templates` (`360x780`): 9-tab horizontal strip leaves active `Message Templates` tab off-screen right.
3. `docs/handover/screenshots/visual-qa/admin-settings-sticky-bar-overlap.png` — `/company/administration/settings` (`1440x900`): sticky `CrmActionBar` floating directly over `Registered address` / `City` / `State` form fields.
4. `docs/handover/screenshots/visual-qa/notifications-preferences-360-sticky-bar.png` — `/notifications/preferences` (`360x780`): sticky `CrmActionBar` overlapping `Quiet hours` inputs.
5. `docs/handover/screenshots/visual-qa/dashboard-360-truncation.png` — `/company/dashboard` (`360x780`): `"Collected this month"` label truncation.
6. `docs/handover/screenshots/visual-qa/roles-super-admin-duplicate-permissions.png` — `/company/people/roles/1` (`1440x900`): duplicate `"Manage employees"` / `"View employees"` rows under `EMPLOYEES`.
7. `docs/handover/screenshots/visual-qa/admin-packages-edit-gst-copy.png` — `/company/admin/packages` (`1440x900`): `Edit package` modal claiming `"GST included"` despite `+18%` exclusive billing.
8. `docs/handover/screenshots/visual-qa/clinic-whatsapp-modal-autofill-attrs.png` — `/company/clinic-whatsapp` (`1440x900`): `Add common number` modal text fields lacking `name`/`autocomplete`.
9. `docs/handover/screenshots/visual-qa/public-enquiry-404-company-nav-leak.png` — `/enquiry` (`1440x900`): global 404 page displaying internal Company navigation links.
10. `docs/handover/screenshots/visual-qa/quotations-1-voided-fixed-verify.png` — `/company/crm/quotations/1` (`1440x900`): live confirmation that voided `₹6,800` row now renders red without a `Receipt` link.

---

## 3. Pixel-Level Alignment & Layout Issues

* **Sticky Action Bar Floating Over Content (`P2`, Shared `CrmActionBar`):** `CrmActionBar` (`sticky bottom-3 z-20`) visually covers form fields/checkboxes directly beneath it when a form scrolls or sits at `scroll=0` across `1440px`–`360px` (`admin-settings-sticky-bar-overlap.png`, `notifications-preferences-360-sticky-bar.png`).
* **Card-Trapped Modal Clipping (`P1`, Shared `CrmModal`):** On `/company/marketing/messages`, `CrmModal` renders inside `<CrmSection>` (`overflow-hidden` + transform), clipping its top border, header, and footer (`marketing-messages-filter-modal-clipped.png`).
* **Calendar Month Cell Event Hiding (`P3`):** On `/company/calendar`, `Sunday, 6 December` displays badge `4` (`"4 entries"`) while `MonthView.tsx:99` slices to `3` pills with no `+1 more` overflow indicator.
* **Dashboard & Empty Card Height Imbalances (`P3`):** On `/company/dashboard`, equal-height grid rows stretch `Sales people` and `Team and support` cards to match tall adjacent panels, leaving ~180px–80% blank space; on `/company/people/employees` and `/company/people/structure`, minor layout density gaps occur when unconfigured.
* **Left Rail Tooltip Overlap (`P3`):** Hover/focus tooltips on the floating left rail (`Module tools`) overlap the left edge of headings/cards on CRM, Marketing, and Customer Success pages.
* **Header Utility Controls (`P3`):** Search and `+ New` controls on `/company/dashboard` can shift between icon circles and pill buttons across render states; WhatsApp quick icon is hidden at narrow widths (`502px`–`360px`); `+ New` button is absent in Customers/Support header utility bar.

---

## 4. Typography & Color Issues

* **Misleading Green Semantic Color (`P2`):** On `/company/customer-success/usage`, the `"Over Capacity"` KPI card uses a **green** warning-triangle badge (healthy color for an over-limit alert) while `"Near Capacity"` is purple.
* **False Urgent Red Empty Alert (`P3`):** On `/company/customer-success`, the `"Renew 0"` tab uses a strong dark-red alert gradient even when `0` contracts need renewal.
* **Typography & Casing Inconsistencies (`P3`):**
  - `/profile`: `Email status: Verified` renders `"Verified"` in ~28px display font beside normal ~15px text for `Signed in as`.
  - `/company/customer-success/usage`: KPI cards use Title Case (`Over Capacity`) while filter tabs directly below use Sentence case (`Over capacity`).
  - `/company/crm/overview`: Adjacent lines mix UK `"speciality"` and US `"specialty"`.
  - `/company/marketing/settings`: Sub-tabs mix Title Case (`WhatsApp Accounts`, `Message Templates`, `Sending & Delivery`) and Sentence case (`Lead sources`, `Leads & replies`).
* **Truncated Labels (`P3`):**
  - `/company/dashboard` at `360px`: `"Collected this month"` truncates (`sw: 125 > cw: 118`).
  - `/company/crm/deals`: `"QA PAYMENT TEST - DO NOT CONTACT"` truncates aggressively (`sw: 263 > cw: 124`) despite wide column space.
  - `/company/marketing/automations/1/edit`: `"Reply: Button tapped (label)"` `<select>` trigger truncates (`sw: 171 > cw: 160`).
  - `/company/marketing/analytics` at narrow widths: `"WhatsApp ac..."` filter label truncates.
* **Copy / Grammar Bugs (`P3`):**
  - `/company/finance/payments`: `"1 payments"` pluralization defect.
  - `/company/marketing/messages`: `"with who it was and whether it was read"`.
  - `/company/marketing/suppression`: `<title>` says `"Contacts — OralCares"` instead of `"Compliance — OralCares"`.
  - `/company/support/library`: Eyebrow says `"SUPPORT"` instead of `"CUSTOMERS"`.
  - `/company/me`: `Documents` disclosure repeats `<h2>Documents</h2>` inside expanded panel.

---

## 5. Component Inconsistency

* **Modals (`CrmModal`):** Placed inside `<CrmSection>` in `Messages/Index.tsx` vs top-level in other pages; because `CrmModal` lacks `createPortal`, placement dictates whether it clips.
* **Sticky Action Bars (`CrmActionBar`):** Used inconsistently across forms (some pages like `/company/crm/leads/create` and `/company/administration/settings` use floating `sticky bottom-3`, overlapping inputs, while modal forms use flat `CRM_POPUP_FOOTER`).
* **Tab Strips (`CrmTabs`):** Multi-tab settings (`SettingsTabs.tsx` 9 tabs, `/subscriptions` 7 tabs, `/leads/1` 6 tabs) do not auto-scroll the active tab into view on `<768px` widths and lack scroll-cue gradients/buttons.
* **Button vs Modal Title Mismatch (`P3`):** `/company/finance/expenses` button reads `"Submit expense"` while modal title reads `"Log Company Expense"`.
* **Form Primitives (`CrmFormField` / `CrmInput` / `CrmSelect`):** `CrmFormField` attaches `id` only when its direct child is a single valid element without an existing `id`, and never sets `name`; pages using raw `<label>` or wrapper `<div>`s break label association completely.

---

## 6. Broken Buttons & Interactions

* **`Clear` Button Leaves Stale Input Text (`/company/audit`, `P2`):** Clicking `Clear` navigates back to `/company/audit` and resets the list (`Showing: 9`), but the search box retains `"zzzzz"` because `AuditWorkspace.tsx:99` uses uncontrolled `defaultValue={filters.search ?? ''}`.
* **Command Palette `Deals 0` Tab State (`Ctrl+K`, `P2`):** Searching `"clinic"` (`3` page hits, `0` deals) and clicking the `Deals 0` tab shows a completely blank listbox with **no empty-state text**, while the footer still displays `"3 results"` (`CrmCommandPalette.tsx:470` prints `counts.All` instead of `results.length`).
* **Unreachable Missing Root Routes (`P1`/`P2`):**
  - `GET /company/pipeline` -> `404` (should redirect like `/company/crm/pipeline`).
  - `GET /company/people` -> `404` (unlike `/company/crm`, `/company/marketing`, `/company/finance`, `/company/customer-success`).
* **Zero-Record Enabled Buttons (`P3`):**
  - `/company/customer-success/customers`: `Give an owner` opens bulk selection bar even with `0` rows; `Export` remains active at `0` rows.
  - `/company/marketing/contacts` & `/company/marketing/analytics`: `Export` stays enabled with `0` rows.
* **Non-Actionable Notification Row (`P3`):** `/notifications` row `"Lead needs an owner — QA PAYMENT WALKTHROUGH..."` offers `Mark read` and `Archive` but cannot be clicked to open the unassigned deal.
* **Duplicate `Save` / Empty `<form>` Artifacts (`P3`):** `/company/marketing/settings` (`Safety` tab) renders an empty `<form>` above `Emergency freeze`; `/company/support` exposes two triggers (`Set response targets` and `Targets`) for the same modal.
* *(Note: Top nav hover+click conflict observed in pre-rebuild pass was **resolved** in built assets: clicking a hovered pillar pins the dropdown open cleanly and closes on second click or Escape.)*

---

## 7. Form & Modal Issues

* **Credential Autofill Heuristic Exposure (`P2`):**
  - Secret token fields in `/company/marketing/whatsapp`, `/company/marketing/instagram/settings`, and `/company/clinic-whatsapp` were patched at `00:18` in source code with `autoComplete="new-password"` + `name`.
  - **Remaining Defect:** Non-secret text inputs immediately preceding them (`WhatsApp Business Account ID`, `Phone number ID`, `Display number`, `Clinic` search, `Instagram Business account ID`) still lack `name` and `autoComplete="off"`, triggering Chrome's `[DOM] Input elements should have autocomplete attributes (suggested: "username")` warning and autofill risk.
* **Required Date Inputs Start `aria-invalid` (`P3`):** Required empty `<input type="date">` controls inside `Add repeating bill`, `Record compensation change`, and `Add a holiday` modals immediately report `invalid="true"` in AXTree upon opening before user interaction.
* **Number Spinbutton `aria-valuemax="0"` & Float Precision (`P2`/`P3`):** Unbounded `<input type="number" min="0|1|0.01">` controls across CRM (`leads/1/profile`, `targets`), Finance (`invoices` Refund/Credit note, `payments`, `vendors`, `expenses`), Support (`Response targets`), People (`me`, `performance`, `structure`, `leave-types`, `hiring`, `assets`, `incentives`), and Admin (`packages`) expose `valuemax="0"` in Chromium AXTree (and `step="0.01"` exposes `valuemin="0.009999999776482582"`).
* **Password UX (`/profile`, `P3`):** Update Password fields lack show/hide password eye toggles (present on `/company/login`) and trigger Chrome's missing hidden-username DOM warning.
* **Missing Helper Features in Modals (`P3`):** `/company/crm/deals` `Import deals` lacks a downloadable sample CSV link; `/company/marketing/contacts` `New contact` lacks inline tag creation; `/company/marketing/whatsapp` Callback URL lacks a Copy button.

---

## 8. Table & Data Presentation Issues

* **Won Deal Rendered Under Lost-Triage Columns (`/company/crm/deals`, `P2`):** `Archive 1` tab uses `lostColumns` (`WHY`, `CLOSED`, `WIN-BACK`) for Won deals (`QA PAYMENT WALKTHROUGH`), offering `Schedule a win-back` and bulk `Mark lost`.
* **Invoices `Issued` Tab Filter Mismatch (`/company/finance/invoices`, `P1`):** `INV-2627-00001` displays badge `Issued` on `All`, but clicking `Issued` queries `?status=sent` (`InvoicesWorkspace.tsx:85`) while DB stores `status = 'issued'`, returning `0 invoices`.
* **Contradictory KPI & Empty States (`P2`/`P3`):**
  - `/company/dashboard`: `Sales` shows `Deals won: 1`, `Sales people` says `"No deal has been won this month yet."` (even on `This quarter`/`This year`).
  - `/company/crm/overview`: `Won this period: 1` & `Settled: ₹12K` alongside bottom `"Nothing in the pipeline yet"` empty card.
  - `/company/crm/leads/1`: `"Won — active customer"` hero above `"Clinic setup was cancelled — not paid in full"`; `Money` tab shows `Payment: not yet` and `Won: done`; Journey stepper marks skipped `Contacted`/`Demo`/`Trial` as `Done`.
  - `/company/crm/quotations/1`: Hero banner calls a `Part paid` (`42%`, `₹6,800 Outstanding`) quotation `"Settled and invoiced"` with no `Record payment` or `Revise` action on that screen.
  - `/company/crm/targets`: Shows `Closed · 0 deals (₹0)` for Dec 2026 because the Won deal is unowned.
  - `/company/marketing/suppression` & `/analytics`: Display `"0% reachable"` when `0` contacts exist.
  - `/company/marketing/automations/1`: Displays `"0% without failing"` when `0` runs exist.
  - `/company/customer-success/subscriptions`: Empty MRR shows `"Not recorded"` while Today shows `"Monthly revenue: ₹0"`.
* **Duplicate Permission Rows (`/company/people/roles/1`, `P2`):** `Super Admin` renders `Manage employees` x2, `View employees` x2 (and 10+ additional pairs when `Show what is not allowed` is toggled on) because alias permissions format to identical readable labels.
* **Clinic Categories Leaked (`P2`):** `/notifications` and `/notifications/preferences` list `Patient`, `Doctor`, `Reception`, `Lab`, `Prescription`, `Inventory`, `Appointments`.

---

## 9. Responsive Issues by Viewport (`1920` down to `360`)

* **`1920px`, `1440px`, `1280px`:**
  - `0` horizontal page overflow across all tested screens.
  - `CrmModal` clipping on `/company/marketing/messages` (`1440px`).
  - `CrmActionBar` overlaps scrolled form fields on `/company/administration/settings` (`1440`, `1280`), `/company/crm/leads/1/profile`, `/company/crm/settings`, `/company/marketing/automations/create`.
  - Left rail hover tooltips clip/overlap left edge of page headings/cards.
* **`1024px`, `768px`:**
  - `0` horizontal page overflow.
  - Marketing 9-tab settings strip begins overflowing horizontally (`tlSW: 1048 > railCW: 976` at `1024px`).
  - `Filter messages` modal clipped on `/company/marketing/messages` (`768px`).
  - `CrmActionBar` overlaps controls on `/company/marketing/audiences/create` (`768px`), `/automations/1/edit` (`768px`), and `/company/administration/settings` (`1024px`, `768px`).
* **`518px`, `430px`, `390px`, `360px`:**
  - `0` horizontal page overflow (`document.documentElement.scrollWidth <= window.innerWidth` verified on all tested mobile screens).
  - **Active Tab Off-Screen (`P2`):** On `/company/marketing/instagram/settings`, `/lead-sources`, and `/templates`, `rail-scroll` starts at `scrollLeft=0`, pushing the active right-side tab past the viewport edge (`360px`, `390px`).
  - **Tab Clipping (`P2`/`P3`):** `/company/crm/leads/1` tab bar clips `Files` at `502px`; `/company/customer-success/subscriptions` clips `Expiring 90d` at `518px`–`360px`.
  - **Sticky Bar Overlap (`P2`):** `CrmActionBar` overlaps `Quiet hours` (`/notifications/preferences` at `390/360px`), `Manual Entry` (`/company/crm/leads/create` at `360px`), WhatsApp link (`/campaigns/create` at `430px`), and `Billing e-mail` (`/company/administration/settings` at `430/390px`).
  - **Text Truncation (`P3`):** `/company/dashboard` `"Collected this month"` (`360px`), `/company/marketing/automations` rule names (`390/360px`), `/company/marketing/analytics` `"WhatsApp ac..."`.
  - **Hidden Mobile Header Control (`P3`):** WhatsApp Messages quick icon is omitted from the narrow/mobile header on Marketing pages (`502px`–`360px`).

---

## 10. Accessibility Findings

1. **Nested Interactive Elements (`P2`):**
   - `/company/crm/my-workspace` (`Quotations 1` tab): `<button>` nested inside `<a href="/company/crm/leads/1">`.
   - `/company/crm/deals`: `<tr role="button">` (desktop) and `<div role="button">` (mobile) wrap `<input type="checkbox">`, `<a>` links, and `<button>More actions</button>`.
   - `/company/marketing/automations`: `<tr role="button">` and `<div role="button">` wrap `<button>Duplicate</button>` and `<button>Pause</button>`.
2. **Missing `id`, `name` & `<label for>` Associations (`P2`/`P3`):**
   - Observed in DevTools Issues and DOM checks across CRM, Marketing, Customers, Support, Finance, People, and Admin search bars (`Search deals`, `Search contacts`, `Search messages`, etc.) and modal inputs/selects (especially `Add vendor`, `Add repeating bill`, `Log Company Expense`, `Add a task`, `Set a goal`, `Write a review`, `Add employee`, `Open a position`, `Add an asset`, `New announcement`, `Edit package`, `Create add-on`, `Company profile`).
3. **ARIA & Spinbutton Issues (`P2`/`P3`):**
   - Numeric inputs missing `max` expose `valuemax="0"` in Chromium AXTree; decimal `min="0.01"` serializes as `0.009999999776482582`.
   - `/company/administration/settings`: tab strip uses `role="tab"` without corresponding `role="tabpanel"` / `aria-controls`.
   - Redundant screen-reader labels on KPI arrow links (`"Open Open pipeline"`, `"Open Total contacts"`).
   - `/profile`: Chrome DOM warning for password form lacking a hidden username field.

---

## 11. Console & Network Findings

* **JavaScript Console Errors:** `0` uncaught JS exceptions on built assets across all 84 audited items.
* **HTTP 4xx/5xx Responses Observed:**
  - `GET /company/pipeline` -> `404 Not Found`.
  - `GET /company/people` -> `404 Not Found`.
  - `GET /company/admin`, `GET /company/administration`, `GET /company/users`, `GET /company/people/users`, `GET /company/admin/users`, `GET /company/finance/reimbursements`, `GET /company/finance/claims` -> `404 Not Found` (not implemented as standalone routes).
  - `GET /enquiry` -> `404 Not Found` (intentional config toggle, renders Company nav links).
  - `GET /company/customer-success/accounts/1`, `/company/people/payroll/1`, `/company/me/payslips/1`, `/company/people/payroll/1/payslip/1` -> `404 Not Found` (0 QA rows).
  - `GET /company/customer-success/setup?view=stuck` -> One transient `500` during Batch 3A (`local.ERROR: Vite manifest not found` at `01:02:57` from concurrent build), subsequently verified `200 OK` in Batch 4.
* **Duplicate Network Requests (`P3`):**
  - `/company/login` requested `app-E-HONf98.css` twice.
  - `/notifications/preferences` fired duplicate `GET /company/marketing/conversations-recent` and `GET /api/notifications/unread-count` requests on Inertia navigation.
* **PDF / CSV Downloads Verified (`200 OK`):**
  - `/company/crm/quotations/1/tax-invoice/pdf`, `/company/crm/quotations/1/pdf`, `/company/crm/quotations/1/payments/1/receipt`
  - `/company/finance/invoices/1/pdf`, `/company/finance/gst/export?month=2026-12`, `/company/reports/export`

---

## 12. Performance Observations

* **Vite Dev Server Instability (`P1` Dev Environment):** `http://[::1]:5173` hung (`AbortError`) when loading pages importing `Company/design/index.ts` (30+ individual ES modules) combined with Inertia route prefetching.
* **Excessive Background Prefetching (`P2`, `mayPrefetch.ts`):** Even with prebuilt assets, `mayPrefetch` (`export const mayPrefetch = (href) => !/\/(conversations|logout)\b/.test(href)`) combined with header/navigation links triggers **200+ background chunk fetches** during page loads/period switches (causing 10s+ navigation waits on heavy transitions).
* **Unpaginated Lists (Code-Verified Limitation):** Employee directory and Audit log (200-entry cap per source) load unpaginated sets.

---

## 13. Shared Component Defects (Root-Cause Grouping)

1. **`CrmModal` ([CrmOverlay.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/design/CrmOverlay.tsx#L162-L190)):** Renders inline without `createPortal(..., document.body)`. **Affected:** Any page placing `<CrmModal>` inside `<CrmSection>`/`<CrmCard>` (confirmed clipping on `/company/marketing/messages`).
2. **`CrmActionBar` ([CrmActionBar.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/design/CrmActionBar.tsx#L5-L48)):** Floating `sticky bottom-3 z-20` overlaps inputs directly beneath it. **Affected:** `/company/administration/settings`, `/company/crm/leads/1/profile`, `/company/crm/settings`, `/company/crm/leads/create`, `/notifications/preferences`, `/company/marketing/audiences/create`, `/company/marketing/campaigns/create`, `/company/marketing/automations/create`, `/company/marketing/automations/1/edit`, `/company/marketing/settings`.
3. **`CrmFormField` & `CrmInput` ([CrmControls.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/design/CrmControls.tsx#L148-L220), [CrmFormPrimitives.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/design/CrmFormPrimitives.tsx)):** Does not propagate `name`, skips `id` assignment when wrapped or when raw `<label>` is used, and omits `max` on numeric inputs (producing `valuemax="0"` in Chromium AXTree). **Affected:** Nearly all CRM, Marketing, Finance, Support, People, and Admin modals and search bars.
4. **`CrmTabs` / Horizontal Tab Strips ([SettingsTabs.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Marketing/Settings/SettingsTabs.tsx), `Leads/Show.tsx`, `SubscriptionsWorkspace.tsx`):** Does not scroll the active tab into view on mount on narrow screens and provides no scroll-overflow indicator.
5. **`mayPrefetch` ([mayPrefetch.ts](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/design/mayPrefetch.ts#L5)):** Over-broad regex prefetches unrelated modules across the entire 7-pillar app.
6. **`CrmCommandPalette` ([CrmCommandPalette.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/design/CrmCommandPalette.tsx#L60-L470)):** Tracks `renderedGroup` by `pillar.label` while rendering `'Pages'`, omits empty-state rendering when switching to an empty category tab (`Deals 0`), and displays `counts.All` instead of `results.length`.
7. **Global 404 Template ([minimal.blade.php](file:///c:/Projects/oralcares-saas/resources/views/errors/minimal.blade.php#L22-L34)):** Treats every non-`/clinic/*` 404 as Company Portal, exposing internal `/company/*` links on public 404s.

---

## 14. Module-Specific Defects (Quick Reference with File Paths)

* **Dashboard:** [Dashboard.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Dashboard.tsx#L818), [Dashboard.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Dashboard.tsx#L984), [CompanyDashboardService.php](file:///c:/Projects/oralcares-saas/app/Services/Dashboard/CompanyDashboardService.php#L353) (`Sales` vs `Sales people` mismatch, hardcoded `"this month"`, `"Usual spend a month"` inside `"Money in"` card).
* **Calendar:** [MonthView.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Calendar/components/MonthView.tsx#L99) (silently drops 4th+ event without `+N more`).
* **Notifications:** [Notifications.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Account/Notifications.tsx#L77-L78), [Notifications.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Account/Notifications.tsx#L330), [NotificationPreferences.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Account/NotificationPreferences.tsx#L46) (Clinic categories leaked, `"Load more"` shown on 1 item).
* **CRM:**
  - [web.php](file:///c:/Projects/oralcares-saas/routes/web.php#L283) (`/company/pipeline` missing redirect; `/company/crm/pipeline` exists).
  - [Dashboard.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Crm/Dashboard.tsx#L968) (`"Nothing in the pipeline yet"` shown when `Won > 0`).
  - [Deals/Index.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Crm/Deals/Index.tsx#L1108) (`Archive` treats `Won` deals with `lostColumns` & win-back actions; nested `<tr role="button">`).
  - [DealCommercialService.php](file:///c:/Projects/oralcares-saas/app/Services/CRM/DealCommercialService.php#L82-L115), [Leads/Show.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Crm/Leads/Show.tsx#L620-L648) (`Money` stepper / Won vs Cancelled / skipped steps `Done`).
  - [Commercial/Show.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Crm/Commercial/Show.tsx#L199-L218) (Part-paid quotation called `"Settled"`, missing `Record payment` / `Revise`).
* **Marketing:**
  - [Messages/Index.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Marketing/Messages/Index.tsx#L159) (clipped `Filter messages` modal inside `CrmSection`; grammar `"with who it was"`).
  - [Instagram/Index.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Marketing/Instagram/Index.tsx#L162), [Instagram/Index.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Marketing/Instagram/Index.tsx#L461) (clinic-side Quick Ideas; Auto top-up mismatch against prebuilt `Settings.tsx`).
  - [WhatsApp/Index.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Marketing/WhatsApp/Index.tsx), [Instagram/Settings.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Marketing/Instagram/Settings.tsx), [ClinicWhatsApp.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Integrations/ClinicWhatsApp.tsx) (preceding text fields lack `name` & `autoComplete="off"`).
* **Customers:** `CustomerSuccess` `Usage` (`"Over Capacity"` green badge), `Today` (red `Renew 0` card), `Customers` (`Give an owner` & `Export` active at 0 rows), left rail/nav omissions (`lifecycle`, `subscriptions`, `usage`).
* **Finance:** [InvoicesWorkspace.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Finance/InvoicesWorkspace.tsx#L85) (`Issued` tab queries `status=sent` vs DB `issued`), [PaymentsWorkspace.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Finance/PaymentsWorkspace.tsx) (`"1 payments"` typo; pre-00:18 `/crm/deals/1` 404 link fixed in `00:18` edit).
* **People:** Missing `/company/people` redirect (`404`), `/company/me` duplicate `<h2>Documents</h2>`, missing rail links (`structure`, `performance`, `assets`, `incentives`).
* **Admin & Operations:**
  - [AuditWorkspace.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Operations/AuditWorkspace.tsx#L99) (`defaultValue` leaves stale search text after `Clear`).
  - [RoleController.php](file:///c:/Projects/oralcares-saas/app/Http/Controllers/Company/People/RoleController.php#L44-L59) & [RoleDetail.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/People/RoleDetail.tsx#L54-L64) (duplicate permission labels on `Super Admin`).
  - [PackageFormModal.tsx](file:///c:/Projects/oralcares-saas/resources/js/pages/Company/Admin/Packages/components/PackageFormModal.tsx#L210) (`"GST included"` copy contradicts `+18%` billing).

---

## 15. Confirmed Defects vs Unverified Observations

* **Confirmed Defects (Browser + Source Code Verified):** Modal clipping (`CrmModal` in `Messages/Index.tsx`), `CrmActionBar` sticky overlaps, `Invoices` `Issued` filter mismatch, `Audit` `Clear` stale input, `CommandPalette` repeating `"Pages"` & `Deals 0` blank tab, `Deals` `Archive` treating Won as Lost, `Leads/1` Money stepper & Won/Cancelled contradiction, `Quotations/1` missing `Record payment`/`Revise` & `"Settled"` label on `Part paid`, `Instagram` clinic copy & Auto top-up mismatch (in built bundle), `Packages` GST copy mismatch, `Roles/1` duplicate permission labels, `/enquiry` 404 nav leak, `/company/pipeline` & `/company/people` `404`, `Notifications` Clinic categories, nested interactive HTML, missing form `id`/`name`/`autocomplete="off"`, and mobile active-tab off-screen clipping.
* **False Positives / Already-Fixed / Environment Artifacts:**
  1. `/enquiry` `404`: **Intentional** (`LeadIntakeController` `config('crm.public_intake_enabled', false)`).
  2. Transient `500` on `/company/customer-success/setup?view=stuck` during Batch 3A: **Build-race artifact** (`laravel.log` recorded `Vite manifest not found` during concurrent `npm run build` at `01:02:57`); confirmed `200 OK` in Batch 4.
  3. Top nav hover+click conflict & `quotations/1` voided green/receipt & `Payments` `/crm/deals/1` 404: **Already fixed** in current built assets / `00:18` source edits.
  4. Audit search empty-state wording (`L28` in legacy handover docs): **Already fixed** (`"No entry matches"` verified live).

---

## 16. Pages Not Tested / Requiring Populated QA Data

* **0 QA Records:** `/company/crm/demos/{demo}`, `/company/crm/trials/{trial}`, `/company/crm/teams/{team}`, `/company/marketing/contacts/{contact}`, `/company/marketing/contacts/import/{import}`, `/company/marketing/suppression/{contact}`, `/company/marketing/audiences/{audience}`, `/company/marketing/campaigns/{campaign}`, `/company/marketing/executions/{executionId}`, `/company/marketing/analytics/audiences/{id}`, `/company/marketing/analytics/journey/{contact}`, `/company/customer-success/accounts/{organization}` (incl. Branches/Contract/Setup tabs), `/company/customer-success/subscriptions/{subscription}`, `/company/support/{ticket}`, `/company/people/payroll/{period}`, `/company/people/payroll/{period}/payslip/{entry}`, `/company/me/payslips/{entry}`.
* **Token / Auth-State Gated:** `/company/two-factor-challenge` (2FA disabled on test user), `/q/{quotation}` (requires signed link), `/employee/accept-invitation/{token}` (requires invitation token), and destructive/external write submissions (Lead Handoff submit, WhatsApp Template create modal when a number is connected).

---

## 17. Recommended Repair Order

1. **P0 / P1 — Core Functional & Modal Blockers:**
   - Fix `InvoicesWorkspace.tsx` (`Issued` tab status filter `'issued'` / `'sent'`).
   - Portal `CrmModal` (`CrmOverlay.tsx`) to `document.body` so modals inside `CrmSection` never clip.
   - Add redirects for `/company/pipeline` -> `/company/crm/deals` and `/company/people` -> `/company/people/employees` (or `/company/me`).
   - Rebuild production assets (`npm run build`) once Claude's `00:18` edits are finalized.
2. **P2 — High-Impact UX, Data Consistency, Security Hygiene & A11y:**
   - Rework `CrmActionBar` (`sticky` vs safe bottom spacer / static footer) so form controls are never obscured.
   - Add `name` + `autoComplete="off"` to non-secret text inputs in `Marketing/WhatsApp`, `Instagram/Settings`, and `ClinicWhatsApp`.
   - Fix `AuditWorkspace.tsx` `Clear` controlled input state; fix `CrmCommandPalette.tsx` `Deals 0` empty state, count (`results.length`), and `"Pages"` grouping.
   - Fix `Deals/Index.tsx` `Archive` tab (separate `Won` vs `Lost`), `DealCommercialService.php` Money stepper, `Leads/Show.tsx` Won/Cancelled setup banner, and `Commercial/Show.tsx` `Part paid` wording + collection/revision affordances.
   - Fix `minimal.blade.php` 404 template so unauthenticated/public routes do not display internal `/company/*` navigation links.
   - Auto-scroll active tabs into view on `<768px` (`CrmTabs` / `SettingsTabs.tsx`); fix `Usage` `"Over Capacity"` color (`bad`/`warn` instead of green); deduplicate or clarify `Super Admin` alias permission labels (`RoleController.php` / `RoleDetail.tsx`).
   - Eliminate nested interactive HTML (`Deals`, `MyWorkspace`, `Automations`) and add `id`/`name`/`<label for>` + sensible `max` attributes in `CrmFormField` / modals; tighten `mayPrefetch.ts`.
3. **P3 — Polish, Copy & Missing Rail Links:**
   - Clean up Clinic categories in `Notifications.tsx` & `NotificationPreferences.tsx`; replace Clinic Quick Ideas in `Instagram/Index.tsx`; align `PackageFormModal.tsx` GST copy; fix `"1 payments"`, `"with who it was"`, `"Usual spend a month"` placement, `"0% reachable"`/`"0% without failing"` empty-state metrics, Dashboard `"this month"` period label & `Sales people` mismatch, Calendar `+N more` indicator, and missing left-rail links.

