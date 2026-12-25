# Company Portal: phase roadmap and dependencies

Phase 1 blueprint, revision 3, 22 December 2026. Numbering is the originally approved roadmap (decision B). No phase after Phase 1 has started.

## 0. The approved phases

| # | Name | Modules covered (blueprint numbering) |
|---|---|---|
| 0 | Complete System Audit | Complete for code, schema, permission and automated-test evidence; closed with twelve named checks deferred (section 0.1) |
| 1 | Master Blueprint and Architecture | This document set |
| 2 | Core Foundation and Design System | Platform base for all |
| 3 | Super Admin Command Center | 1 |
| 4 | Role-Based Dashboards | 2 |
| 5 | CRM and Sales Management | 3 |
| 6 | Organization and Customer Management | 4 |
| 7 | Product, Plans and Entitlements | 5 |
| 8 | Subscription Management | 6 |
| 9 | Billing and Payments | 7 |
| 10 | Finance and Accounting | 8 |
| 11 | Employee and HR Management | 9 |
| 12 | Support and Customer Success | 10 |
| 13 | Deployment and Onboarding | 11 |
| 14 | Marketing and Communication | 12 |
| 15 | Reports, Analytics and Settings | 13 and 14 (settings part) |
| 16 | Cleanup, Optimization and Automation | cross-cutting |
| 17 | Complete QA and Security Audit | cross-cutting; security part of 14 |
| 18 | Production Launch and Handover | all |

### 0.1 Phase 0 closure status (Revision 3, finding 9)

Phase 0 is **complete for static, schema, permission and automated-test evidence**, and **closed with twelve named checks deferred**. It is not claimed as a current browser audit, a production audit or a live-provider audit. The full evidence table and the deferred list are in `docs/audit/company-portal-phase-1-revision-3-submission-2026-12-22.md`, section 4. In summary:

| Evidence that exists | Date |
|---|---|
| 456 Company routes mapped; every routed action exists; 103 screens mapped to pages | 22 Dec |
| 350 base tables, every foreign key and index read from the live development schema | 22 Dec |
| 31 roles and 174 permissions read; Company role catalogue (18 roles) reconciled with the database | 22 Dec |
| Company feature tests: 2,660 passed (full tree, and again in a clean checkout with only the Company set) | 22 Dec |
| TypeScript: 18 errors, all in `resources/js/ovs/`, none in Company pages | 22 Dec |
| 51 scheduled entries, 40 job files, 82 event files, 3 listeners read | 22 Dec |
| 11 pending migrations inspected and rehearsed on a copy; fresh backup verified | 22 Dec |
| Earlier audits: 5 Dec audit, 9 Dec handover (whole suite 5,560 passed, role probe 14,586 pairs, 31 roles browser-walked), 10 Dec hands-on walk (98 screens at desktop and 375 px) | 5 to 10 Dec |

| Deferred check | Assigned to |
|---|---|
| D0-1 Browser walk of all 103 screens on the current code | Phase 2 baseline, Phase 17 |
| D0-2 Whole application test suite (Clinic and others) | Phase 17; Clinic suite stays with the Clinic sessions |
| D0-3 MySQL race tests rerun | Phase 9, Phase 17 |
| D0-4 Production inspection (row counts, soft-deleted payments, duplicate subscriptions) | Before Phase 9 (counts); Phase 18 |
| D0-5 Live WhatsApp, Instagram, gateway, mail, queue supervision | Phase 14, Phase 18 |
| D0-6 Data volume and performance baseline | Phase 17, Phase 18 |
| D0-7 Accessibility and contrast audit of the current UI | Phase 2 baseline, Phase 17 |
| D0-8 Audit-coverage matrix (mutation routes against audit events) | Harness in Phase 2, proof in Phase 17 |
| D0-9 Role-route probe regenerated on today's route table | Phase 17 |
| D0-10 Dead-code analysis outside the Company pages (`ovs/`, shared components) | Phase 16 |
| D0-11 Time-conversion evidence per environment (D2a) | Phase 18 |
| D0-12 Applying the 11 pending migrations to the development database (rehearsed only) | **Decision D-G2, before any Phase 2 code** |

### 0.2 Build status (24 Dec 2026)

| Phase | Status | Evidence |
|---|---|---|
| 2 | Closed | `docs/audit/` Phase 2 closure reports |
| 3 | Closed 23 Dec 2026 | `docs/audit/PHASE-3-SUPER-ADMIN-COMMAND-CENTER-IMPLEMENTATION-REPORT.md` |
| 4 | **Closed 24 Dec 2026** against the acceptance list; its one operational carry-over (R10: the role-catalogue sync) was applied to the development database on 24 Dec 2026 | `docs/audit/PHASE-4-ROLE-EXPERIENCE-REPORT.md`, `PHASE-4-ROLE-MATRICES.md`, `PHASE-4-APPROVAL-LIMITS-DESIGN.md`, screenshots under `docs/handover/screenshots/phase-4/` |
| 5 | Not started. Blocked on a migration approval and owner decisions D-C1, the qualification rule and the stage limits | `docs/audit/PHASE-5-READINESS-HANDOVER-COMPANY-PORTAL.md` |

Phase 4 delivered four new role homes (People, Support, Operations, Administration) beside the five that already existed (CRM overview, My Work, Customers, Marketing, Finance), each new one with the period, personal, team, queue and notification sections described in the Phase 4 report. The roadmap row above says "Six dashboards" and "22 roles"; the catalogue holds 18 roles and the portal now has nine role homes.

## 1. Sequence validation

The approved order is sound. Findings and the adjustments that keep it intact:

1. **Conditions before any Phase 2 code (decision H).** (a) Done: the isolated Company set was committed alone as `e73fdb8`; the Clinic work (about 650 entries) stays untouched and uncommitted by this programme. (b) **D-G2 is a hard prerequisite for Phase 2 code start.** The 11 pending migrations were rehearsed on a copy (apply, roll back, re-apply, all clean) but none has been applied to the development database; the owner must decide when and in what order (the two Company migrations, 7 and 8, first, each with a fresh verified backup; Clinic migrations only when the Clinic sessions have committed their code). Phase 2 code does not begin until D-G2 is resolved and its outcome is recorded here. Migration 7 also creates the `manage-support-targets` permission that the support SLA screen needs (permission matrix section 11). (c) The tree is shared with active Clinic sessions, so Company phases touch only Company paths and single-writer shared files (`routes/web.php`, the navigation registry, the design kit).
2. **Phase 2 carries three things later phases need:** the single navy, teal and slate token file (decision A) and removal of the per-module accent pairs; the audit-matrix test harness (every mutation route has an audit event), applied module by module from Phase 5 and proven in Phase 17; the routes split (`routes/company.php`).
3. **Settings that money depends on move forward into Phase 7:** numbering series, tax master, plan price history, product link, approval limits. Billing (9) and Finance (10) cannot be built without them. Phase 15 keeps roles, sessions, retention and company settings.
4. **Dashboards read existing services.** Phase 3 (Command Center) and Phase 4 (role dashboards) use the frozen KPI definitions. A KPI whose module has not been rebuilt shows its present source; the module's own phase updates it. After Phase 10 the finance KPIs move to the ledger and a parity test compares both.
5. **The four-status sale model (decision E)** is introduced in Phase 5 and consumed by Phases 6, 8, 9 and 10. Billing must not be built on the single `leads.status`.
6. **Accounting cannot precede reconciliation of the money stacks.** Phase 9 makes one intake path, one transaction and one receivable record. Only then does Phase 10 post to a ledger (blueprint section 7.1).
7. **Accounting is gated by three decisions** (D-A4 GST treatment, D-A5 ledger go-live and backfill, D-A7 chart of accounts), all to be answered before Phase 10 starts, and ideally before Phase 7 ends so the tax master and numbering are designed once.
8. **Automation.** Each module phase builds the automations it owns (listed in section 3). Phase 16 applies the common automation contract across all jobs, moves queues and cache to Redis, adds `onOneServer`, and wires alerts.
9. **Security audit (Phase 17)** tests what earlier phases built; it is not where hardening begins. Role normalisation and the sessions screen are in Phase 15 so they are testable in 17.

## 2. Standard exit conditions (every phase)

1. Every scope item is classed KEEP, FIX, REBUILD, REMOVE or ADD and closed, or recorded as an owner decision.
2. Every new or changed write route has a `can:` gate and a test that a role without it gets 403.
3. Targeted tests pass; the Company suite (2,660 tests on 22 December) still passes; money phases also run the MySQL race tests.
4. Screens checked at 375, 820 and desktop widths in a browser, with screenshots stored under `docs/handover/screenshots/`.
5. Every mutation writes an audit event; the matrix is updated.
6. Module matrix, screen inventory, workflows and this roadmap updated; change manifest lists files.
7. No production data change and no destructive migration without written approval, a verified backup and a rehearsal on a copy.
8. The phase report separates browser-verified, test-verified, mocked and unverified.
9. No financial record is edited or deleted; corrections are new rows.

## 3. Phase table

| # | Scope | Depends on | Deliverables | Required tests | Acceptance | Exit |
|---|---|---|---|---|---|---|
| 1 | Nine blueprint documents; decisions list | Phase 0 | Revision 2 of the nine documents; git and migration safety report | Cross-check checklist (blueprint section 11) | Owner records acceptance | Phase 1 formally closed |
| 2 | Navy, teal, slate tokens; type scale; kit rules; module accents removed; shell and navigation; error pages; routes split; audit-matrix harness; settings shell | Phase 1 formally closed; **D-G2 resolved** | One token file; kit documented; every Company page on it | Kit boundary tests; `NavigationPermissionAlignmentTest`; grep shows no hard-coded colours or module accents; contrast AA; look at all 103 screens at three widths | Whole portal reads as one system | Standard exit |
| 3 | Super Admin Command Center: money, sales, customers, approvals inbox, system health, exceptions | 2 | Command Center; approvals inbox (all approval types); system-health block with alerts | Per-KPI parity with drill-down; a role never receives a block it cannot see; health thresholds with a faked backlog | Every KPI K1 to K13, K18, K21, K22, K25 to K28, K31 has source, formula, rule, drill-down | Standard exit |
| 4 | Role-based dashboards: Sales, CRM, Finance, HR, Support, Operations | 3 | Six dashboards from the catalogue; `CompanyHome` landing per role | Parity tests; landing per role (22 roles) | Each role lands on its own home with only its blocks | Standard exit |
| 5 | CRM: four-status sale model; duplicate review queue; qualification gate; stage cadence; contact model (D-C1); `leads` index review; task models (B8) | 2 | Statuses separated; voided payment never changes outcome | Status transition tests; void leaves a Won deal Won with a collections flag; scope and duplicate tests | Lead to Won end to end with no manual database step | Standard exit |
| 6 | Organizations and customers: stored lifecycle state with history; `customer_organization_id` on money tables (dry run); duplicate customers; account screens restyled | 5 | State machine and history; migration rehearsed on a copy | State transition and tenant-isolation tests | One customer state from one source | Standard exit |
| 7 | Products, plans, entitlements: product table; plan price history; tax master; invoice and document numbering settings; approval limits; plan retire instead of delete; feature tables reconciled (`features`, `company_features`, `company_plan_features`) | 6, D-F4 | New tables and screens | Price-at-time tests; GST rounding tests; numbering gap-free under concurrency; entitlement tests | An old quotation shows its original price after a price change | Standard exit |
| 8 | Subscriptions: subscription terms; proration, upgrade, downgrade, add-ons, cancellation, grace (blueprint 7.8); unique active subscription (D8 counted first); renewal reminders to customers; subscription code merge (B5) | 7, D-S1 to D-S7 | Rules implemented; terms table; entitlements change at `effective_at` | Worked examples in 7.8.3 and 7.8.4 as tests; race tests; renewal billed once however often the job runs; history never overwritten | Every change leaves new rows and no edited invoice | Standard exit |
| 9 | Billing and payments: one intake path; one transaction; one receivable record; credit notes and customer credit; refunds with approvals; dunning; failed-payment recovery; gateway hardening; decimal widths; consolidated entry points | 8 | Single money path; reminders; credits; financial immutability as defined in master 7.1.0 made true by the build in 7.1.2 (`payments` soft-delete removed; model, service, route and column-level database guards; create-once invoice raise; receipt number inside the insert); canonical payment record rules and nightly receipt check (7.1.1) | The test table in master 7.1.0 (every financial column rejects an update, every deletion throws for every status, a repeated invoice raise changes nothing but projections, original receipt and invoice rows are byte-identical after a void, refund or credit note, nightly zero drift of `status` and `paid_at`); route-table and writer architecture tests; database privilege test (D-F7); 1:1 receipt rule; existing race tests plus subscription, quotation and gateway routes; webhook signature test; void/refund/credit-note scenarios; GST report equals invoices | Immutability criteria 1 to 7 of master 7.1.0 pass, including the mandatory create-once `generateInvoice` that never overwrites an existing invoice (decision J); dashboard, Finance, Reports and Payments agree to the paisa after every scenario | Standard exit |
| 10 | Finance and accounting: chart of accounts; journals; posting service; AR, AP; vendor bills; bank and gateway reconciliation; GST registers; trial balance; P&L; balance sheet; cash flow; periods and financial-year close; ledger go-live; manual journals with approval | 9, D-A3 to D-A7 | `acc_*` and `fin_*` tables, screens, reports, nightly control job | Immutability criterion 8 of master 7.1.0: invoice issue posts once from the issued invoice under a unique source identity, and a repeat request verifies and returns the existing entry; entries always balance; posting idempotent; sub-ledgers equal control accounts; closed period refuses posting; ledger reports equal dashboard figures; year-end roll-forward | Trial balance balances; Profit and Loss equals the dashboard figure for the same basis | Standard exit |
| 11 | Employees and HR: authorised deduction catalogue; statutory components; advances and recoveries; payslip versioning; offboarding; document and probation reminders; payroll posting | 2, 10, D-H1a to D-H3 | Catalogue; offboarding flow; payroll to ledger | Payroll arithmetic; no deduction outside the catalogue; separation of duties; payslips immutable after lock | A payslip reproduces by hand; payroll journals balance | Standard exit |
| 12 | Support and customer success: ticket routing; escalation levels; customer ratings; merge; email-in; escalation owners (D-C3) | 2 | Routing rules, escalation job, rating flow; SLA permission test for the five roles (permission matrix section 11) | SLA and escalation with a frozen clock; rating stored once; reopen rules | An overdue ticket escalates once per level | Standard exit |
| 13 | Deployment and onboarding: go-live evidence (D-O1); onboarding cancellation with credit; data-migration step; provisioning alerts; setup page | 6, 9 | Go-live record; cancel flow | Provisioning idempotency and failure tests; cancel posts correct credit | A won deal reaches live with every step recorded | Standard exit |
| 14 | Marketing and communication: organization scoping fix; WhatsApp isolation controls and the shared-number quarantine and disambiguation rule (integration 4.1; D-I1, D-I2); email; live-provider smoke tests; suppression | 2 | Isolation tests; quarantine queue, purge job and the nine cross-clinic tests; provider checks | Clinic numbers provably isolated; webhook signatures; opt-out | No cross-tenant message path | Standard exit |
| 15 | Reports, analytics and settings: scheduled and saved reports; cohort and churn; roles screen with normalised names (P1, D6a); sessions screen; retention and export; company settings | 3, 10 | Scheduled delivery; settings screens | Report parity and masking; scheduled report equals the screen for the recipient's role | Reports reproducible by role | Standard exit |
| 16 | Cleanup, optimization and automation: remove proven-unused code and legacy tables with approval; `ovs/` retirement plan; automation contract across all jobs; Redis queues and cache; `onOneServer`; alerts; index work | 15 | Removal report; job inventory against the contract | Reference search before each removal; full suite; job tests for first run, repeat, failure, retry, opt-out | Nothing removed that tests or code reference | Standard exit |
| 17 | Complete QA and security audit: full regression; MySQL race tests; role-route probe regenerated; audit matrix proof; permission-reference test; accessibility; performance baseline | 16 | Evidence pack | Whole suite; race tests; browser walk of all roles and screens | Zero failing tests; no unreferenced permission; every mutation audited | Standard exit |
| 18 | Production launch and handover: server, queue supervision, backups and a timed restore, monitoring, DNS and mail, load test with synthetic tenants, D2a and D10 decisions applied with approval | 17 | Runbook; restore report; launch checklist | Restore drill; live smoke tests per provider; load test | Launch checklist signed | Handover accepted |

## 4. Where each identified missing feature is built (decision G)

| Feature | Module | Screen | Workflow | Phase |
|---|---|---|---|---|
| Approvals inbox | 1 | Approvals inbox | W10 | 3 |
| System health | 1, 14 | System health | W17 | 3 (block), 18 (production alerts) |
| Ticket routing | 10 | Support routing rules | W6 | 12 |
| Escalation | 10 | Escalation rules | W6 | 12 |
| Customer ratings | 10 | Rating on ticket, rating report | W6 | 12 |
| Scheduled reports | 13 | Report schedules | W16 | 15 |
| Payment recovery | 7 | Recovery rules and collections list | W4 | 9 |
| Renewal reminders | 6 | Reminder rules | W3 | 8 |
| Price history | 5 | Plan price history | W12 | 7 |
| Tax master | 5, 14 | Tax rates and codes | W12 | 7 |
| Invoice numbering | 5, 14 | Numbering series | W12 | 7 |
| Employee offboarding | 9 | Exit checklist | W14 | 11 |
| Double-entry accounting | 8 | Accounts, journals, ledger, reconciliation, close, statements | W5 | 10 |
| Four-status deal model | 3 | Deal page status panel | W11 | 5 |
| Authorised payroll deductions | 9 | Deduction catalogue, advances | W15 | 11 |
| Subscription terms and credit | 6, 7 | Subscription detail, credit balance | W3, W13 | 8, 9 |

## 5. Critical path and parallel work

Critical path: 2, 5, 7, 8, 9, 10, 15, 17, 18. After Phase 2, phases 3 and 4 can run beside 5 and 6; phases 11, 12, 13 and 14 can run beside 8 to 10, provided no two phases touch the same files. Shared files are single-writer.

## 6. Risks to the schedule

| Risk | Effect | Response |
|---|---|---|
| Accounting decisions late (D-A3 to D-A7) | Phase 10 cannot start; Phase 7 tax and numbering may be redesigned | Answer before Phase 7 ends |
| GST treatment unconfirmed | Wrong postings | Accountant sign-off on 7.7.3 and 7.7.6 |
| Live providers untested | Phases 9, 12 and 14 cannot claim completion | Smoke tests in Phase 14 and 18 |
| Shared tree with Clinic sessions | Accidental overwrite or mixed commit | Company-only paths; isolated commits; manifest |
| 100,000-clinic target | Cannot be proven on a development database | Load test in Phase 18 with synthetic tenants in a separate database |
