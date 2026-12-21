# Company Portal: Phase 1 Revision 3, final closure submission

22 December 2026. Documentation-only. No application code, database, migration, production system, existing commit or Clinic change was touched.

**Status: Phase 1 is ready for final owner review. It is NOT closed and is awaiting final owner acceptance. Only the owner can approve closure. Phase 2 has not started and must not start before that approval, and not before decision D-G2 is resolved.**

Documents revised to Revision 3 (all in `docs/architecture/`): master blueprint, module matrix, screen inventory, business workflows, database architecture, permission matrix, automation architecture, integration architecture, phase roadmap. Also corrected for fact: `docs/audit/company-portal-git-and-migration-safety-2026-12-22.md` (section 7).

## 1. Correction manifest

| # | Finding | What was changed | Document and section |
|---|---|---|---|
| A1 | Reconcile table counts: 350 total, 149 Company-domain, remaining from the schema; "~550" is wrong | Counts re-read from the live schema: **350 base tables = 149 catalogue + 201 remaining** (largest groups listed). "Company-domain" defined as the catalogue selection, including shared platform tables. The "~550" is gone; the master blueprint evidence table says 350 | Database 0; Master 1 and 11.2 item 13 |
| A2 | Remove stale D-A1 conditional | The accounting row now reads "Decided (C): full design in section 10". No document contains an open D-A1 | Database 4 (ADD table); module matrix module 8 |
| A3 | Financial records append-only; resolve `payments` soft-delete; prove prohibition in model, service, route, tests | Evidence of what exists in each layer (model, services, routes, tests, database, data) and the exact enforcement to build and prove in Phase 9: remove `SoftDeletes`, allow-listed updates, writer rule, route-table test, database privileges, test list. Findings: `payments` soft-deletable for pending or failed rows; void edits `payments.status`; no guard or test on `commercial_payments` or `commercial_invoices`; dev has no soft-deleted payments (production unknown, to be counted first) | Master 7.1.2, risks R12; Database 6, 10.3, 10.7; Module matrix module 7; Roadmap Phase 9; decisions D-F7, D-B3 |
| A4 | Canonical financial transaction source; exact roles of `payments` and `commercial_payments`; 1:1 mapping; atomic transaction; failure recovery; idempotency; ledger posting source | `commercial_payments` (with `commercial_invoices`) is the canonical financial record and the only ledger posting source; `payments` is the intake record and the trigger. Exact 1:1 receipt rule, departures found (subscription `charge` rows have no `payments` row; mixed type vocabulary), the as-built atomic path (observer inside the transaction), the two effects outside it, recovery design, idempotency by layer | Master 7.1.1, risk R13; Database 6 (G8), 10.3; Workflows W1, W4; Module matrix module 7; Roadmap Phase 9; Automation section 6 (nightly check) |
| A5 | Accounting schema: cross-table index, gateway settlement child table and foreign keys, advance clearing, credit-note and customer-credit examples; every example must balance | Journal lines carry `entry_date` and `period_id` so every index is on one table; full index table; settlement parent and child tables with foreign keys, unique and index keys; 15 worked journals (invoice, payment, settlement, advance and its clearing, part advance, credit notes on paid and unpaid invoices, earned and unearned parts, refund, credit applied, void, recognition with rounding remainder). **Every example was computed and balances** (section 3, check 7) | Master 7.7.4 (rows corrected), 7.7.12; Database 10.1, 10.2; Workflows W5 |
| A6 | Reconcile migration 7 `manage-support-targets` with the permission matrix, role grants, routes and tests | Full reconciliation: route `company.support.sla.update` behind `can:manage-support`, action gate `manage-support-targets`, screen flag, catalogue (3 roles named; CEO and Super Admin get everything), migration 7 (same five roles), tests, and the finding that the catalogue and the development database differ **only** by this permission on those five roles. Counts: 174 defined now, 175 after migration 7; catalogue 18 roles and 84 permissions | Permission matrix 0 and 11; Database 8; Safety report 5 (row 7); Module matrix module 10 |
| A7 | One wording for the Won trigger in W1, master and W11 | Single exact rule, verified in `DealAutopilot`, `DealStageService`, `Lead::hasApprovedPaidQuotation`, `CommercialLedgerService::reconcile`: **a quotation in status Approved settled in full (successful payments minus refunds at least the grand total minus ₹0.01), applied automatically when a payment succeeds; a part payment or advance never wins a deal.** Same sentence in master section 3, W1, W11, module matrix and screens | Master 3; Workflows W1, W11; Module matrix module 3; Screens (deal page rows) |
| A8 | Shared WhatsApp inbound routing: quarantine and disambiguation, no cross-clinic exposure | As built (verified): reply context then "only clinic ever" fallback, unresolved kept as a raw event. Gaps: no time window, no queue, no retention, no prompt, opt-out unproven. Rule: context, then 30-day single-clinic window, else quarantine with no clinic, branch or patient id; one generic code-request reply that names no clinic; release only on a valid code for a known contact; human assignment with evidence; global opt-out; 30-day purge; nine tests | Integration 4 and 4.1; Permission matrix 11 (two new permissions); Automation 6; Module matrix module 12; Screens (ADD); Roadmap Phase 14; decisions D-I1, D-I2; risk R14 |
| A9 | Phase 0 completion evidence; document deferred checks | Phase 0 stated honestly as complete for static, schema, permission and automated-test evidence, closed with twelve deferred checks, each assigned to a phase (section 4 below; roadmap 0.1) | Roadmap 0 and 0.1; Master 1; this document section 4 |
| A10 | Retain D-G2 as a Phase 2 code-start prerequisite | Stated as a hard prerequisite in the roadmap (section 1 condition b, Phase 2 depends-on), the decision register, the safety report and risk R11 | Roadmap 1, phase 2 row; Master 10 (R11), 12.2; Safety report 7 |
| F1 | Final closure: one consistent definition of financial immutability across Master Blueprint, Database Architecture, Business Workflows and Phase Roadmap | Single binding definition: `commercial_payments` immutable event history and the only money-event ledger source; `payments` intake and status-projection record, never the ledger source; `commercial_invoices` immutable issued content with `status` and `paid_at` as lifecycle projections; corrections are new events; no deletion or replacement; each permitted update restricted to a named service and covered by a test. New finding recorded: `generateInvoice` uses `updateOrCreate` and can overwrite an issued invoice's content on a repeat call. Phase 9 acceptance criteria written (seven in Phase 9, one in Phase 10 after decision J) | Master 7.1.0 (definition), 7.1.1, 7.1.2, 7.5, 7.7 posting source, principle 4, R12; Database 6, 10.3, 10.7; Workflows W4; Roadmap Phase 9; Module matrix module 7 |
| F2 | Final closure: complete both review reports | Git and migration safety report rewritten with commits and contents, isolation confirmation, current Clinic status, backup evidence with checksum, per-migration rehearsal results, execution restrictions for migrations 7 and 8 and the Clinic migrations; this report given an explicit awaiting-acceptance statement and the final verification section | Safety report 1 to 8; this document header and section 7 |
| B | Cross-document consistency | Section 3 below | All nine |

## 2. Final status of the nine documents

| Document | Revision | Main Revision 3 changes |
|---|---|---|
| Master blueprint | 3 | Won rule; 7.1.1; 7.1.2; 7.7.4 rows; 7.7.12; risks R11 to R14; checklist items 13 to 18; decision register (D-F7, D-B3, D-I1, D-I2, D-G2 prerequisite, carried decisions with phases); acceptance text |
| Module matrix | 3 | Rows for canonical payment record, append-only, SLA permission, quarantine, Won wording |
| Screen inventory | 3 | Won acceptance; SLA gate note; three new screens (payment integrity report, posting exceptions, quarantine) |
| Business workflows | 3 | W1 and W11 Won rule; W4 atomicity and recovery; W5 pointer to journal examples |
| Database architecture | 3 | Section 0 counts; stale conditional removed; section 6 append-only and vocabulary gap; 10.1 index design; 10.2 settlement child table; 10.3 hardening row; migration 7 note |
| Permission matrix | 3 | Counts; section 11 reconciliation; quarantine and payment-integrity permissions |
| Automation architecture | 3 | Payment-to-receipt check, settle retry, quarantine ageing and purge |
| Integration architecture | 3 | Section 4.1 quarantine rule; gateway row; item 2 replaced |
| Phase roadmap | 3 | Phase 0 status and deferred list; D-G2 prerequisite; Phase 2, 9, 12, 14 scope |

**Final closure round additions to the same documents:** master blueprint (7.1.0 binding immutability definition, 7.1.2 rewritten to implement it, principle 4, R11, R12, 7.1.1 table, 7.5, posting-source sentence, status and acceptance text, checklist item 19); database (section 0 unchanged counts, section 6 immutability bullet, section 8 untracked-migration note, 10.3 and 10.7 wording); workflows (W4 paragraph); roadmap (Phase 9 deliverables, tests and acceptance); module matrix (module 7 row). No other document changed.


## 3. Cross-document consistency checklist (checks actually run on 22 December 2026)

| # | Check | Method | Result |
|---|---|---|---|
| 1 | Phase numbers are exactly the approved Phase 0 to 18 | Scanned every "Phase N" in all nine documents | Pass. Numbers used: 0 to 18 only; none above 18 |
| 2 | Table counts agree | Searched for 700 and 550; compared 350, 149, 201 | Pass. 700 and 550 appear only in the sentence that says earlier drafts were wrong; 350, 149 and 201 agree in the database and master documents |
| 3 | No stale decision conditionals | Searched D-A1, D-U1, D-R1, D-B1, D-F1, D-H1 | Pass. The only mentions are in the "closed by the owner's decisions" sentence and one "decision D-F1 is therefore closed" note |
| 4 | Every decision id used has a definition | Extracted every `D-` id and compared with the register | Pass. Every id used is either in master 12.2 (open) or listed as closed or carried |
| 5 | Revision header is 3 on every document | Read line 3 of each | Pass, 9 of 9 |
| 6 | Won trigger wording consistent | Compared master section 3, W1, W11, module matrix, screens | Pass. The same rule in all five; "settled in full" present in each |
| 7 | Every journal example balances | Recomputed each example's debits and credits (15 examples, including the settlement with fees and tax on fees, the part advance, and credit notes on earned and unearned parts) | Pass, 15 of 15 balanced; recognition remainder 833.37 checked |
| 8 | Payment architecture stated once and referenced | Master 7.1.1 and 7.1.2 are the source; database, workflows, module matrix, roadmap and automation point to them | Pass |
| 9 | `manage-support-targets` consistent | Compared role catalogue, migration, route, gate, tests, permission matrix, safety report, module matrix, screens | Pass. Five roles everywhere; counts 174 and 175 |
| 10 | WhatsApp isolation rule consistent | Compared integration 4 and 4.1, permission matrix 11, automation 6, module matrix, screens, roadmap Phase 14, decisions D-I1 and D-I2 | Pass. 30-day window, 30-day retention, two permissions, nine tests |
| 11 | D-G2 is a Phase 2 prerequisite everywhere | Master risk R11 and 12.2, roadmap 1 and Phase 2, safety report | Pass |
| 12 | New features appear in matrix, screens, workflows and roadmap | Traced approvals inbox, system health, ticket routing, escalation, ratings, scheduled reports, payment recovery, renewal reminders, price history, tax master, invoice numbering, offboarding, quarantine, payment integrity report | Pass. Module matrix rows, screen inventory "Screens to ADD", workflows W3 to W17, roadmap section 4 |
| 13 | Module coverage and traceability | Master 11.1 table covers all 14 modules across all documents | Pass |
| 14 | No application code, database, migration or Clinic file changed by this work | `git status`, and the file lists of the **four reviewed commits, comprising one Company code checkpoint (`e73fdb8`, which committed the existing Company changes unmodified) and three documentation-only commits (`708b95c`, `2d4e263`, `cb8e00d`)**: the three documentation-only commits contain only paths under `docs/` | Pass |

## 4. Phase 0 closure evidence and deferred checks

**Status:** Phase 0 is complete for static, schema, permission and automated-test evidence. It is closed with the twelve checks below deferred. It does **not** claim a current browser audit, a production audit or live providers.

**Evidence that exists**

| Area | Evidence | Date |
|---|---|---|
| Routes | 456 Company routes; every routed Company action has a method; 103 screens mapped to pages | 22 Dec |
| Database | 350 base tables, all foreign keys and indexes read from `information_schema` (read-only); 149 catalogue and 201 other tables | 22 Dec |
| Roles and permissions | 31 roles, 174 permissions read; catalogue (18 roles, 84 permissions) compared with the database; the only difference is `manage-support-targets` | 22 Dec |
| Frontend | Company page inventory; TypeScript 18 errors, all in `resources/js/ovs/`; two unused files removed (commit `e73fdb8`) | 22 Dec |
| Automated tests | Company feature tests 2,660 passed (13,504 assertions) on the full tree and again in a clean checkout with only the Company set | 22 Dec |
| Backend structure | 134 root services, 40 job files, 82 event files, 3 listeners, 51 scheduled entries, 20 policies, 29 form requests | 22 Dec |
| Migrations | 11 pending inspected; fresh verified backup; applied, rolled back and re-applied on a disposable copy | 22 Dec |
| Classification | KEEP, FIX, REBUILD, REMOVE, ADD for every module and feature | 22 Dec |
| Earlier audits | 5 Dec audit; 9 Dec handover (whole suite 5,560 passed, role probe 14,586 pairs, 31 roles browser-walked, webhook refusal tests); 10 Dec walk (98 screens at desktop and 375 px, 90 delete, approve and send actions exercised) | 5 to 10 Dec |

**Deferred checks (explicit)**

| # | Deferred check | Why it is not done | Assigned to |
|---|---|---|---|
| D0-1 | Browser walk of all 103 screens on the current code | Last full walk was 10 December; Company files changed since; not part of a documentation phase | Phase 2 baseline; Phase 17 |
| D0-2 | Whole application test suite | Includes Clinic tests owned by Clinic sessions in a shared tree; last whole-suite run 9 December | Phase 17 |
| D0-3 | MySQL race tests | Need the separate concurrency database and a quiet tree; last run 6 and 9 December | Phase 9; Phase 17 |
| D0-4 | Production inspection: row counts, soft-deleted payments, duplicate subscriptions, time-conversion evidence | No production access; no production change allowed | Counts before Phase 9; Phase 18 |
| D0-5 | Live WhatsApp, Instagram, gateway, mail, queue supervision | Never exercised live; only fakes | Phase 14; Phase 18 |
| D0-6 | Data volume and performance baseline | Development holds almost no data | Phase 17; Phase 18 |
| D0-7 | Accessibility and contrast audit of today's UI | Not run | Phase 2 baseline; Phase 17 |
| D0-8 | Audit-coverage matrix (every mutation route against an audit event) | Not produced | Harness Phase 2; proof Phase 17 |
| D0-9 | Role-route probe on today's route table | Last probe 9 December | Phase 17 |
| D0-10 | Dead-code analysis outside the Company pages (`ovs/`, shared components) | Owner deferred `ovs/` | Phase 16 |
| D0-11 | Time-conversion evidence per environment (D2a) | Needs deployment timestamps | Phase 18 |
| D0-12 | Apply the 11 pending migrations to the development database | Rehearsed only; the owner has not decided | **D-G2, before Phase 2 code** |

Two statements in the 22 December rebuild inventory ("staged, not committed", "34 Company files uncommitted") are superseded by commit `e73fdb8`; that file was not edited.

## 5. Remaining owner decisions and the exact phase each is needed

"Needed by" is the latest point: the decision must be recorded before that phase starts, unless it says "within".

| ID | Decision | Proposed default | Needed by |
|---|---|---|---|
| **D-G2** | When and in what order to apply the 11 pending migrations to the development database | Company 7 and 8 first, each with a fresh backup; Clinic ones only after their code is committed | **Before any Phase 2 code (prerequisite)** |
| D-F4 | Discount limits per role | Table set by the owner | Phase 7 start |
| D-A3 | Fixed assets and depreciation in scope | Out of pilot scope | Phase 10 start |
| D-A4 | GST on advances, reverse charge, input credit (accountant confirms 7.7.6) | As written | Phase 10 start (ideally before Phase 7 ends) |
| D-A7 | Approve the chart of accounts | Starting set 7.7.3 | Phase 10 start |
| D-A5 | Ledger go-live date and history backfill | Start of a month; opening balances only | Within Phase 10 |
| D-A6 | Bank statement formats and banks | CSV per bank | Within Phase 10 |
| D-A2 | Vendor payables ageing and TDS depth | Payables yes; TDS configurable | Within Phase 10 |
| D-F5 | Expense payer differs from approver above a limit | Yes | Phase 10 |
| D-F7 | Database enforcement of append-only: revoke privileges, or triggers | Privileges | Phase 9 start |
| D-B3 | Archive policy for failed and pending payment attempts | Keep; archive after 24 months | Within Phase 9 |
| D-B2 | Credit note: refund, customer credit or both | Both, per case | Phase 9 |
| D-S6 and D-F6 | Refund and credit-note limits and the second approver | Finance Manager up to a limit, CEO above | Phase 9 |
| D-S1 | Term start date | On activation | Phase 8 start |
| D-S2 | Immediate downgrade with credit, or next term | Next term | Phase 8 start |
| D-S3 | Refund of the paid term after go-live | No refund; approved exceptions | Phase 8 start |
| D-S4 | Price lock at renewal | Price in force at renewal | Phase 8 start |
| D-S5 | Grace days | 7, a plan setting | Phase 8 start |
| D-S7 | Legal review of cancellation and refund rules | Adviser reviews 7.8.8 | Phase 8 start |
| D-C1 | Merge `contacts` into `marketing_contacts` | Merge | Phase 5 start |
| D-H1a | PF, ESI, professional tax, TDS settings | Owner and adviser supply | Phase 11 start |
| D-H2 | Payroll record retention | Owner's policy | Phase 11 |
| D-H3 | Cap on non-statutory recoveries | Configurable, legal limit confirmed | Phase 11 |
| D-C3 | Support hours and escalation owners | Owner states | Phase 12 start |
| D-O1 | Who marks go-live and the evidence required | Implementation owner with checklist | Phase 13 start |
| D-I1 | Confirm the shared-number inbound rule (integration 4.1) | As written | Phase 14 start |
| D-I2 | Quarantine retention and who may see it | 30 days; named Company operations role | Phase 14 |
| D-P1 | Department scoping of Company data | Not needed unless asked | Phase 15 |
| D-M1 | Remove `ExecutiveDashboardService` after re-pointing two tests | Yes | Phase 16 |
| D2a, D10 | Time cut-over and production payment repair | Per the 9 December plan | Phase 18 |
| D3 | Incentive amount paid | Keep as is until payroll needs partial payouts | Phase 11 |
| D5 | Customer reminder rules | Decide channel, frequency, quiet hours | Phase 8 start |
| D6a, D15 | Legacy role mapping; role namespace | Check production holders first | Phase 15 |
| D7 | Lead and customer matching rules | "Possible duplicate" queue, never auto-merge | Phase 5 start |
| D8 | Unique keys on invoices and subscriptions | Count first | Phase 8 |
| D9 | TypeScript errors in `ovs/` | Keep until retirement plan | Phase 16 |
| D16 | Campaign creation needs a connected number | Test on a sandbox account | Phase 14 |

Decided and closed (not asked again): A design system, B phase numbering, C accounting, D subscription and refund rules, E deal statuses, F payroll deductions, G missing features, H git and migration safety (done), I document update, and **J invoice ledger posting (decided by the owner on 22 December 2026)**.

**Decision J, recorded.** Issuing an invoice creates an immutable `commercial_invoices` record, and the ledger posting is made from that issued invoice. A unique source identity (`commercial_invoice`, invoice id, `issue`) on the journal prevents a duplicate entry; a repeat request verifies and returns the existing entry and never creates or overwrites one. No `invoice_issued` event table is created. `generateInvoice()` replaces `updateOrCreate` with **create-once** logic in Phase 9 (mandatory): an existing invoice is never overwritten on a repeat call. Recorded in master blueprint 7.1.0 (decision paragraph and criteria 7 and 8), 7.1.1, 7.1.2, 7.7.4 and 12.1; Phase 9 acceptance (criteria 1 to 7) and Phase 10 acceptance (criterion 8); database 10.1; workflows W5.

## 6. Safety statement

Everything in Revision 3 and in the final closure round is documentation. No application code, database content, migration, production system, existing commit or Clinic change was modified; no reset, clean, rebase, cherry-pick or amend was used. Documentation is committed in separate documents-only commits (`708b95c`, `2d4e263` and `cb8e00d`, listed in the safety report, section 1).

## 7. Final verification (final closure round, 22 December 2026)

| # | Verification | Method | Result |
|---|---|---|---|
| V1 | Commit verification (the four reviewed commits, table V1a below) and agreement of the nine architecture documents with the two reports on commit ids, counts and restrictions | Each reviewed commit was read with `git show --name-status` and `--shortstat`, its path list was checked for anything outside its stated scope, and its parent was checked in `git log`. Also compared: 350 = 149 + 201 tables; 11 migrations of which 2 Company (7, 8) and 9 Clinic with 3 untracked (9, 10, 11); 14 untracked Clinic migration files, 11 applied; 2,660 tests; permissions 174 now, 175 after migration 7 with role counts 84, 84, 50, 13, 7; backup file and checksum; D-G2 prerequisite | Pass. The same figures appear in the documents and in both reports |
| V2 | Phase numbering is exactly Phase 0 to 18 | Extracted every "Phase N" from the nine documents and both reports; compared the roadmap phase names with the approved list one by one | Pass. Only 0 to 18 occur; 19 of 19 names match the approved list |
| V3 | No contradictory financial-immutability wording remains | Searched all nine documents for append-only, allow-list, edit, overwrite, never-updated and similar wording; compared each hit with master 7.1.0 | Pass after alignment. Master 7.1.0 is the only definition; the other documents point to it. Hits about other domains (plan price rows, payslips, journals) are consistent with it |
| V4 | Table integrity of every document | Checked that every markdown table row has the same number of columns as its header | Pass, 9 of 9 documents and both reports |
| V5 | Documentation commits and repository contents | `git log` and `git show --name-only` of each documentation-only commit; `git status` | Pass. Each documentation-only commit contains only paths under `docs/`; the Clinic working-tree changes are unstaged and unmodified by these commits; all eleven review files are tracked and equal to `HEAD` |
| V6 | Decision register complete | Every decision id used in the nine documents is defined, closed or carried with a phase | Pass (section 5) |
| V7 | D-G2 is a hard prerequisite | Roadmap section 1 and Phase 2 row, master R11 and 12.2, safety report 6 | Pass |
| V8 | Decision J (invoice ledger posting) recorded everywhere it applies | Searched the nine documents for the posting source wording | Pass. Master 7.1.0 (decision paragraph, criteria 7 and 8), 7.1.1 idempotency table, 7.1.2 item 4, 7.7.4, 12.1 row J; database 10.1; workflows W5; roadmap Phases 9 and 10; this report section 5. No document still asks the owner to choose, and none proposes an `invoice_issued` table |
| V9 | Standing restrictions stated | Read both reports | Pass. Safety report section 6 and this report section 8 carry the owner-confirmed restrictions on migrations 7 and 8, the Clinic migrations, the 14 untracked Clinic migration files, the uncommitted Clinic changes, bare `migrate` and Phase 2 |

**V1a. The four reviewed commits** (parent chain checked with `git log`: `3584198`, then `e73fdb8`, `708b95c`, `2d4e263`, `cb8e00d`).

| Commit | Purpose | Files and size | Verification result |
|---|---|---|---|
| `e73fdb8` | Company code checkpoint | 36 files, +503 −124 | Parent `3584198`. All 36 paths are Company or Marketing files, the two shared Company services (`CrmMetricsService`, `FinanceWorkspaceService`) or Company tests; none is `routes/`, `config/`, `app/Models/User.php` or a Clinic file. The whole Company suite passed (2,660 tests) in an isolated checkout holding only this set. It committed the existing Company changes unmodified |
| `708b95c` | Initial architecture documents | 15 files, +3,153 | Parent `e73fdb8`. 0 paths outside `docs/`. The nine architecture documents (revision 2), the 22 December rebuild inventory, the safety report and four earlier Company handover reports |
| `2d4e263` | Revision 3 documents | 11 files, +447 −67 | Parent `708b95c`. 0 paths outside `docs/`. The nine architecture documents revised for the ten review findings, the safety report and this report |
| `cb8e00d` | Final immutability alignment and report updates | **7 files**, +184 −107 | Parent `2d4e263`. 0 paths outside `docs/`. Verified with `git show --name-status`: modified are `COMPANY-PORTAL-BUSINESS-WORKFLOWS.md`, `COMPANY-PORTAL-DATABASE-ARCHITECTURE.md`, `COMPANY-PORTAL-MASTER-BLUEPRINT.md`, `COMPANY-PORTAL-MODULE-MATRIX.md`, `COMPANY-PORTAL-PHASE-ROADMAP.md` and the two review reports. The other four architecture documents (screen inventory, permission matrix, automation, integration) are not in it. Contents: the binding immutability definition (master 7.1.0), the rewrite of 7.1.2, and the alignment of the other documents; both reports completed |

After the four reviewed commits there are documentation-only wording corrections, each visible with `git log -- docs/audit/`: `a77a2f4` (2 files, +4 −4, corrected the final-commit description in the two reports) and the commit that records decision J and the corrections requested after review. Neither changes any code, database or Clinic file.

## 8. Blockers and what remains

1. **Owner acceptance of Phase 1** (this submission). Only the owner can approve closure. Phase 1 is ready for final owner review and is not closed.
2. **D-G2**: when and in what order to apply the 11 pending migrations to the development database. It is a prerequisite for any Phase 2 code, and **Phase 2 code has not started and will not start** before the owner approves closure and resolves D-G2.
3. The other owner decisions in section 5, each due at the phase named. (The ledger posting question is closed by decision J.)

**Standing restrictions, confirmed by the owner on 22 December 2026 (unchanged by this round).**
- Company migrations 7 and 8 do not run without the owner's approval, a fresh verified backup and a separate `--path` execution for each file.
- The Clinic migrations (1 to 6, 9, 10, 11) stay in the Clinic team's ownership.
- The 14 untracked Clinic migration files and the roughly 640 uncommitted Clinic changes are not touched.
- No bare `php artisan migrate`.
- Phase 2 code does not start.
