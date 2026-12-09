# Company Portal — browser walkthrough and workflow results (6 Dec 2026, final sprint)

Verdict wording is in `company-portal-final-handover-report.md`. This file says exactly what was and was not exercised, and how.

## How the evidence was gathered
- **App**: the real application, served from a throwaway QA copy (its own SQLite file at `qa.localhost:8013`, mail array driver, no WhatsApp/Instagram credentials, sync queue, no scheduler). The development MySQL database was only read. The race tests used a separate, since-destroyed MySQL database.
- **QA data** was created **through the UI wherever the UI allows it** (contact, segment, automation, team, support ticket, payroll run, compensation) and by a QA-only seed script where it does not (marketing campaign and contact-import batch need a connected WhatsApp account / a file upload; a fake, token-less account row and an import row were inserted into the QA SQLite only). Execution row for an automation was inserted the same way because nothing may send a real WhatsApp message.
- **Rendering sweep**: each page is loaded in a hidden frame, the frame is resized to 1440, 1024, 768, 390 and 360 px, and the page is checked for rendering, error text and horizontal overflow. This is automated; it is **not** counted as a human-style interaction.
- **Keyboard checks** used real Tab / Shift+Tab / Enter / Escape key presses sent to the browser, reading `document.activeElement` after each press.
- **Role matrix** is HTTP-level and lives in `company-portal-role-permission-matrix.md`. It is not browser verification.
- Pane clicks were used for navigation and form entry. Where an action was fired with a script click (automation *Duplicate*) it is marked.

## Counts
| | Count |
|---|---|
| Company pages (Inertia GET) | **107** = 78 list + 29 detail |
| Rendered in the browser at all 5 widths | **105** (88 earlier + the 17 detail pages that had no data, now created) → **0 overflow, 0 error text** |
| Not rendered at 5 widths | **2**: sign-in (looked at once at one width; signed in by keyboard) and the 2FA challenge (needs a user with 2FA enabled) |
| Write routes | **269** |
| Write routes that at least one automated test mentions | **237** of 269 (230 before this sprint + 7 routes covered by the new tests `WriteRouteGapsTest` and `QuotationDeleteGuardTest`). Mention is a weak measure: it does not prove every branch. |
| Write routes with **no** automated test | **32**, listed below |
| Write routes driven by hand in the browser | about 25 (listed under "Workflows driven by hand") — **a small fraction of 269** |

### The 32 write routes with no automated test
External senders (must not be called for real; need a fake gateway first): `clinic-whatsapp/connections/{connection}` update, activate, check, disable, templates, templates/defaults; `crm/leads/{lead}/communications`, `crm/leads/{lead}/whatsapp`; `marketing/instagram/settings/{id}` delete and test; `marketing/whatsapp/{id}` delete and test.
Not covered although safe to cover: `crm/trials/{trial}` delete, checklist and sync-usage; `customer-success/subscriptions/bill-renewals`; `marketing/audiences/preview-count`; `marketing/automations/{id}` PUT and its activate, pause, resume, duplicate and archive routes (these five **were** driven in the browser; the PUT was driven as a create-then-edit only by opening the edit page); `marketing/campaigns/{campaign}/pause`; `marketing/conversations/{id}/read`; `marketing/lead-sources/{id}` delete; `people/employees/{employee}/checklist`, `/compensation` (driven in the browser), `/documents`; `people/leave-types/{leaveType}` PUT; `people/working-calendar/office-hours` PUT; `performance/goals/{goal}` delete.

## Workflows driven by hand in the browser (PASS unless stated)
| # | Page → action | Expected | Actual | Persistence check | Result |
|---|---|---|---|---|---|
| 1 | Sign-in, keyboard only (type, Tab, type, Enter) | lands on dashboard | dashboard | session cookie, title "Dashboard" | PASS |
| 2 | Deals → New deal: empty, `123`, valid | disabled until complete; invalid refused; valid saved | after the server-side rule was added, `123` is refused (see below) | DB row | PASS (after fix) |
| 3 | Marketing → New contact: empty / `12345` / `+91 90000 11122` | empty blocked, short number "Invalid phone number format.", valid saved | as expected | contact row appears, detail page shows history | PASS |
| 4 | Segments → New segment "QA Untouched Clinics" + rule "Never contacted" | saved, shows 1 matching contact | as expected | detail page 1 matching person | PASS |
| 5 | Campaigns → New campaign | needs a connected WhatsApp number | wizard "Next" stays disabled with a clear message | — | **BLOCKED** (needs a real WhatsApp connection) |
| 6 | Automations → New (draft) → Switch on → Pause → Switch on → Duplicate → Archive (confirm dialog) | each state change visible | as expected, flash confirms each | status badge changes each time | PASS (Duplicate fired by script click) |
| 7 | Sales teams → Create team with a member | team listed with 1 member | as expected | team page shows member and pipeline | PASS |
| 8 | Support → New ticket: empty / valid | empty blocked by required fields; valid opens ticket page | as expected | `SUP-…` ticket page with history | PASS |
| 9 | People → Payroll → New run → Calculate (no compensation) | reported as nothing calculated | "Nothing calculated yet" | — | PASS |
| 10 | Employee → Compensation → Record change (₹50,000) → Recalculate | 1 person, gross ₹50,000 | as expected | payslip shows ₹50,000 | PASS |
| 11 | Payroll run → Send for approval → Approve → Lock → Record payment | each step moves the status | as expected | trail records each step | PASS. **Observation**: the same user created, calculated, sent, approved and paid the run — no maker-checker (decision D11). |
| 12 | My space → payslip before payment | not visible | 404 | — | PASS |
| 13 | My space → payslip after payment | visible | opens | — | PASS |
| 14 | Invoices → Credit note modal by keyboard | focus enters the dialog, stays inside, Escape closes, focus returns to the trigger | **before fix: focus escaped to the page behind after Tab** → fixed (see P2-A) → after fix cycles Close → Amount → Reason → Close; Escape returns focus to "Credit note" | — | PASS (after fix) |
| 15 | Any page: first Tab | skip link | **before fix: none; 13 Tab stops before content** → fixed; first Tab shows "Skip to content", Enter moves focus to the page | — | PASS (after fix) |
| 16 | Invoices: Tab order | header → search → status tabs → row actions | logical; visible focus ring on every stop | — | PASS |

## Findings
**P0: none. P1: one found and fixed.**

**P1 (fixed, regression-tested)**
- **A quotation that had taken money could be deleted.** `DELETE crm/quotations/{id}` had no check for payments; deleting would orphan the payment, ledger rows and invoice. Now refused with an error when any payment (even a voided one) or an invoice exists. `QuotationDeleteGuardTest` (3 tests).

**P2 (fixed, regression-tested)**
- Mobile number not validated server-side (`123` saved). New `IndianMobile` rule on deal create and edit (10 digits starting 6–9, optional `+91`, spaces or dashes; normalised to 10 digits). Contact and import endpoints are deliberately unchanged so international contacts keep working. 27 tests in `DealIntakeRulesTest`.
- Read-only CRM roles could create deals → `create leads` is now required (UI, route, policy).
- Zero-permission users opened Administration settings → refused unless master admin or any permission.
- Lead create/merge validated before authorising → authorise first.
- `finance/invoices` rows looked clickable but were not (styling only) → `cursor-pointer` removed; actions inside are keyboard reachable.
- **P2-A**: modals (`CrmModal`, used by 9 screens) declared `aria-modal` but let Tab move into the page behind → focus is now trapped, wraps both ways; Escape and focus return already worked.

**P3 (fixed)**
- Icon links on `crm/deals` had no accessible name because `CrmButton` dropped `aria-label` on link variants → fixed at the root.
- Segment and automation builders: labelled inputs.
- No skip link → added to the shell.

**Still open (not defects fixed)**
- `me` (a link and a button) and `crm/leads/create` priority chips were flagged unlabeled by the earlier sweep; not re-verified after the fixes.
- `people/employees/create|edit` select boxes were flagged; probably the hidden native `<select>` of the custom select (false positive) — not verified.
- The command palette and `QuickReplies` overlays are hand-rolled (not `CrmModal`); their focus trap was not tested.
- Campaigns need a real WhatsApp connection to create (BLOCKED, untested end to end).
- Typing into prefilled builder fields appends to the default text (e.g. wait "30" + "5" = "305"): this is how the field behaves when clicked mid-text, not a bug.

## Final verification pass (6 Dec 2026, evening)

Evidence words: **Browser tested / HTTP tested / Automated covered / Mocked / Not tested / Blocked**.

### Role walk
- **HTTP tested**: the role probe was regenerated *after* all fixes: 442 routes × 33 subjects (31 roles, Master Admin, a no-role user). The pre-fix matrix is not used as proof. Counts per subject (reads and writes allowed, denied, not reached because the route needs a particular record state):

| Subject | Reads allowed | Writes allowed | Denied | Not reached (state-gated) |
|---|---|---|---|---|
| (master admin) | 137 | 244 | 9 | 29 |
| (no role) | 18 | 1 | 416 | 5 |
| Super Admin | 133 | 223 | 36 | 27 |
| Sales Representative | 45 | 40 | 328 | 18 |
| Customer Success Executive | 33 | 4 | 385 | 6 |
| Customer Success Manager | 35 | 28 | 354 | 11 |
| CEO | 133 | 223 | 36 | 27 |
| Operations | 39 | 19 | 349 | 24 |
| Sales | 39 | 19 | 349 | 24 |
| CRM | 39 | 19 | 349 | 24 |
| Support | 39 | 19 | 349 | 24 |
| Finance | 18 | 1 | 416 | 5 |
| HR | 18 | 1 | 416 | 5 |
| Marketing | 18 | 1 | 416 | 5 |
| Developer | 18 | 1 | 416 | 5 |
| Clinic Admin | 27 | 3 | 405 | 5 |
| Doctor | 19 | 1 | 415 | 5 |
| Receptionist | 19 | 1 | 415 | 5 |
| Billing Staff | 21 | 1 | 413 | 5 |
| Operations Manager | 115 | 94 | 188 | 25 |
| Sales Manager | 48 | 56 | 308 | 18 |
| Sales Executive | 45 | 40 | 332 | 14 |
| Support Manager | 30 | 11 | 390 | 6 |
| Support Executive | 28 | 11 | 392 | 6 |
| Finance Manager | 45 | 19 | 362 | 8 |
| HR Manager | 37 | 53 | 343 | 7 |
| System Administrator | 38 | 48 | 348 | 6 |
| CRM Manager | 40 | 24 | 342 | 24 |
| Team Leader | 46 | 40 | 331 | 14 |
| Marketing Manager | 64 | 62 | 302 | 7 |
| Marketing Executive | 62 | 42 | 324 | 7 |
| Finance Executive | 32 | 10 | 388 | 8 |
| HR Executive | 29 | 43 | 362 | 6 |

- **Browser tested (6 Dec)**: 9 roles plus Master Admin and a no-role user. (An earlier version said "10 role identities"; it was 9 roles, 11 identities.) The other 22 roles were walked on 9 Dec, below.
- The four legacy roles (Support, Sales, Operations, CRM) share one profile (39 reads, 19 writes). Legacy-role report: role matrix doc, final section. Nothing applied (D6a).

### The 72 previously unprobed routes
Probed with disposable fixtures in an in-memory database: **114 of 143 requests reached the handler** for Master Admin; 29 are state-gated and not reached; 3 server errors were caused by fixtures, not by the application. Write routes got authorised and refused cases in the new tests below. Two real defects were found and fixed: a finished or draft campaign could be paused (and then launched again), and Resume on a draft or archived automation skipped the validity check Activate makes.

### New tests this pass
| File | Tests | Covers |
|---|---|---|
| `Company/Integrations/ExternalRoutesMockedTest` | 31 | **MOCKED** Meta: authorisation, validation, dispatch intent, failure handling, idempotency, other-organisation 404. Never live. |
| `Marketing/MarketingLifecycleRoutesTest` | 26 | automation activate/pause/resume/archive/duplicate/update, campaign pause, segments, conversation read, lead source delete |
| `Company/Crm/TrialDemoWriteRoutesTest` | 4 | trial delete, checklist, usage sync, demo writes |
| `Company/People/PeopleWriteRoutesTest` | 6 | checklist, compensation, documents, office hours |
| `Company/CustomerSuccess/SubscriptionOrderTest` | +2 | bill renewals |
| `Company/Finance/ReplaceProvisioningTest` | 11 | replace provisioning |
| `PayrollLifecycleTest` | 31 total | separation of duties |

### Payroll separation of duties
Preparer cannot approve; a different authorised user can; unauthorised users cannot; payment needs a valid approval; the preparer may pay after someone else approves (final ruling D11a), and a second payment is refused. Existing permissions unchanged, nothing auto-granted. Direct-HTTP and service-level tests; UI shows "prepared by you" and hides only the Approve action.

### Replace provisioning (browser, QA database, no worker, nothing sent)
1. CRM Manager (holds `manage-organizations`): card "Clinic setup was cancelled" with "Start clinic setup again".
2. Empty submit: both validation messages shown (reason required; confirm required). Nothing created.
3. Reason typed and confirm ticked; Start setup clicked twice at once: **exactly one** new run (`lead:9:replacement:2`, queued). Original run stayed cancelled. Audit row `provisioning.replacement_started` holds actor, reason and time. The card then read that a setup is already queued, with the button disabled.
4. Sales Representative (no `cs.accounts.manage`): no card; a direct POST returned **403**; run count unchanged.

## Not done in this pass (stated plainly)
- Every tab / filter / sort / pagination / export / empty-state / error-state on every list page. Only the pages and workflows above were driven.
- (Closed 9 Dec) The remaining 22 roles are now walked, see below.
- 29 state-gated routes the probe could not reach without a particular record state.
- Dedicated browser tests of exports (CSV, PDF) beyond opening the invoice and payslip pages.
- Real-delivery checks (WhatsApp, Instagram, email, payment gateway): not allowed; external routes are MOCKED only.

## Handover completion pass (9 Dec 2026)

QA SQLite copy on `qa.localhost`; no queue worker; no outside service.

### Payroll screen, new rules (browser tested)
| Step | Who | Result |
|---|---|---|
| Calculate, send for approval | Super Admin (preparer, id 13) | no Approve button; "You prepared this run, so someone else approves it." |
| Direct POST approve, then paid | preparer | both refused; run stayed pending approval |
| Open the run, POST paid | Sales Representative | 403 and 403 |
| Approve, lock | CEO (id 17) | approved_by 17 |
| Record payment through the dialog | preparer | Paid, reference QA-NEFT-001, paid_by 13 |
| Second payment by direct POST | preparer | refused; reference, payer and time unchanged |

Stored: calculated_by 13 (09:04:25), submitted_by 13 (09:04:26), approved_by 17 (09:04:45), locked_by 17, paid_by 13 (09:05:09).
Screenshots: `screenshots/payroll-1-preparer-no-approve.jpg`, `payroll-2-approved-locked.jpg`, `payroll-3-paid-by-preparer.jpg`.

### The remaining 22 roles (browser tested)
Each signed in through the real form, requested 22 pages (rendered in a frame) and tried 10 writes with an empty body, where 422 means permitted and 403 refused. Lead, user, contact, payroll-run, role and provisioning-run counts were unchanged afterwards. 660 results compared with the HTTP matrix: **0 differences**. No server error on any page. Per-role results: role permission matrix, "Browser walk". One landing screenshot per role: `screenshots/role-<name>.jpg`.

### The 14 routes that were Not tested
`tests/Feature/Company/RemainingRouteGapsTest` (14 cases, passing): nine public status pages (open to guests by design); old organisation address (403 without permission, redirect with); log communication (refused for view-only, persisted, validated); deal WhatsApp (**MOCKED**: refused for view-only, no number, Meta rejects and nothing is recorded, Meta accepts and one message is recorded); clinic name list (settings managers only, id and name only); conversation lead picker.

**Defect fixed:** the lead picker returned whole lead records, deal fields included, to anyone with `view-marketing`. It now returns id, company, contact and phone.

### Meta sandbox gate
`tests/Feature/Marketing/MetaSandboxGateTest` (7 cases, passing): with APP_ENV production or staging, or the switch off, a `test_token` is sent to Meta (faked as 401) and every call reports failure; a number with no token never reports success and sends nothing; only local/testing with the switch on answers by itself.

### Final suite results (9 Dec 2026)
| Run | Result |
|---|---|
| Whole application suite (Unit and Feature, in-memory SQLite), final run | 5,560 passed, 9 skipped, 0 failed (includes the 6 handoff and 3 webhook tests added afterwards and the corrected `ExampleTest`) |
| Company / Marketing / Platform | 2,581 / 533 / 33 passed |
| Security / Auth / Navigation | 18 / 24 (+7 skipped) / 8 passed |
| CRM / Notification / Customer provisioning | 25 / 7 / 3 passed |
| Payroll lifecycle / Company Finance | 34 / 110 passed |
| Company Finance MySQL races (isolated database) | 13 passed |
| `tsc --noEmit` | 18 errors, all in `resources/js/ovs/**` |
| `npm run build` | succeeded |

Not run: `tests/Concurrency` (the Clinic MySQL database is shared). Other sessions were changing Clinic files during this period, so the whole-suite figure is a snapshot.

## Second pass, 9 Dec 2026 (go-live preparation)
- **Marketing handoff**: see the role matrix doc; 6 tests; audit events recorded.
- **Webhook signature**: production and staging refuse unsigned or wrongly signed webhooks and any webhook while no secret is configured (3 new tests in `IntegrationsTest`). An earlier note here, that an unset secret made the webhook accept unsigned payloads, applied only to local and testing.
- **Sign-in and two-factor**: browser tested; see the test and build report.
- **List controls and exports**: browser tested on six lists; five exports per role.
- **Final suite**: 5,560 passed, 9 skipped, 0 failed (the per-folder figures in the table above were taken earlier in the pass; the whole-suite row is the final one). Detail in `company-portal-test-build-report.md`.
