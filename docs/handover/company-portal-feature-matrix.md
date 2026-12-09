# Company Portal — feature matrix

6 Dec 2026. Columns say what **evidence** exists, using these words: **Verified** (browser walk and/or an automated test that exercises the behaviour), **Partial** (some of it), **Not tested**, **Blocked**. "Automated" means a Pest test; "Browser" means driven or rendered in the in-app browser (QA copy). The role matrix is HTTP-level only. Write counts are exact (from the inventory); route totals are the inventory's section sizes.

| Module | Routes / write routes | Main features | Automated | Browser | Notes |
|---|---|---|---|---|---|
| Sign-in, 2FA, account | login 2/1, logout 1/1, 2FA challenge 2/1, account 5/4 | email+password, 2FA, own 2FA setup | Verified (auth suites) | Partial: sign-in by keyboard; 2FA challenge not tested | Guest pages |
| Dashboard, search, calendar, work, notifications | dashboard 1, search 1, calendar 1, work 5/4 | company-at-a-glance, command search, calendar, tasks | Verified | Rendered at 5 widths; calendar/work not driven | |
| CRM: leads, deals, quotations, demos, trials, teams, targets | 130 / 82 | create/edit, stages, notes, tasks, merge, import, WhatsApp, quotations and payment, PDF, delete | Verified (1,500+ tests) | Partial: New deal, deal search, team create | Mobile rule and create-permission added; deleting a quotation with payments now refused |
| Customer success | 35 / 24 | accounts, subscriptions, renewal/upgrade/add-on bills, bill payments, provisioning | Verified | Pages rendered; bill/pay not driven here | Contract values masked per D1 |
| Finance | 22 / 11 | payments, void, refund, credit note, invoices, expenses, vendors, recurring bills | Verified; MySQL races for payment/void | Invoices walked incl. modal keyboard | Reconciliation in its own doc |
| Provisioning lifecycle | lifecycle 2 / 0 (plus service and command) | run, cancel, replace, void settlement | Verified (12 + 8 + 11 tests) | Replace button driven in the browser (authorized role, restricted role) | "Start clinic setup again" on the deal; D17 built |
| Marketing | 111 / 63 | contacts, import, segments, campaigns, templates, conversations, automations, suppression, analytics, Instagram, WhatsApp | Verified (526 tests; 26 lifecycle added) | Partial: contact, segment, automation (all states), detail pages | Campaign creation BLOCKED (no WhatsApp) |
| People | 70 / 47 | employees, attendance, leave, roles, payroll, hiring, assets, announcements, structure, compensation | Verified | Partial: payroll run end to end, compensation, payslips | Separation of duties built (D11): preparer cannot approve; payer may be the preparer |
| Performance | 7 / 6 | goals, reviews | Verified; goal delete not | Rendered | |
| Support | 10 / 7 | tickets, SLA, library, replies | Verified; library edit/delete added | Ticket created and opened | |
| Administration, admin packages | administration 2 / 1, admin 7 / 6 | company profile, settings, add-ons, packages | Verified; permission gate added | Rendered | |
| Reports, audit, integrations, security | reports 2, audit 1, integrations 1, security 2 / 1 | exports, audit log, security | Verified | Rendered | |
| My space | 6 / 3 | profile, leave, claims, documents, payslips | Verified | Payslips (visible only after payment) | Master Admin has no employee profile for 6 routes (expected) |
| Clinic-WhatsApp connections | 9 / 7 | clinic number setup | MOCKED (31 tests, fake Meta adapter) | Not tested | External sender; never called for real |

Totals: 453 Company routes, 176 GET, 107 pages, 277 write routes. Role matrix regenerated after the fixes (442 routes × 33 subjects, HTTP-level); 10 role identities were also walked in the browser. Evidence words in the inventory: Browser tested / Automated covered / Mocked / HTTP tested / Not tested.

## Changes since 6 December
| Area | Now |
|---|---|
| Payroll | Preparer cannot approve; preparer may pay after another user approves. Browser tested end to end (9 Dec); 34 lifecycle tests |
| Roles | All 31 roles browser-walked; HTTP probe re-run, unchanged |
| WhatsApp / Instagram | Fake "sent" answers possible only with `META_SANDBOX=true` on local/testing; external behaviour still **MOCKED** only |
| Marketing lead picker | Returns name and phone only |
| Routes with no evidence | None left in the inventory |
| Marketing → CRM handoff | Create or link a lead only from a visible conversation; limited fields; audited (9 Dec, 6 tests) |
| Webhook security | Production and staging refuse unsigned webhooks and any webhook with no secret configured; real Meta signature not verified |
| Sign-in and two-factor | Browser tested end to end on the QA copy (9 Dec) |
