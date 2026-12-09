# Company Portal — open decisions

Updated 9 Dec 2026. Items the owner has already ruled on are recorded as **Decided**; nothing in the open list has been decided by the assistant.

## Decided by the owner (implemented)
| # | Decision | Implemented as |
|---|---|---|
| D1 | Contract value visible only to `view-finance`, `view-subscriptions`, `manage-organizations` | `ContractValueAccess`; list, sort, export, detail and account summaries; tested |
| D4 | Void rule: block when this deal's run built the clinic; allow renewals; cancel queued/failed-without-clinic runs; running blocked; cancelled never revived | see `company-portal-void-rule-plan.md`; 12 tests |
| D12 | Deal mobile rule: 10-digit Indian mobile with optional +91; imports/contacts untouched | `IndianMobile`; 27 tests |
| D13 | Deal creation needs an explicit `create leads` permission | `LeadPolicy::create`; tested |
| D14 | Administration settings need at least one effective permission | `SettingsController::index`; tested |
| D2 | Time converter is **never applied** until deployment evidence and a separate approval | not applied; evidence report written |
| D11 | Payroll separation of duties (final, incl. D11a) | The preparer (creator, calculator or submitter) cannot approve their own run, Master Admin included; a different user with `approve-payroll` must approve. Anyone with `manage-payroll` may pay after approval, **including the preparer**; payment without approval is refused by the Approved → Locked → Paid order. Approval and payment are separate authorisations. Preparer, approver and payer ids and timestamps are stored independently; 34 payroll lifecycle tests |
| D17 | Replace provisioning after a cancelled run | "Start clinic setup again" on the deal; `cs.accounts.manage` only; reason + confirm; new run, old run and audit kept; refuses if paid-in-full is false, clinic exists or another run is active; 11 tests + browser-verified with an authorized and a restricted role |
| D18 | Marketing handoff to CRM | Marketing may create or link leads only through the conversation handoff; limited fields; audited; no CRM, pipeline or account access | `MarketingWhatsAppConversationController`; 6 tests (9 Dec) |

## Open
| # | Decision | Current behaviour | Options | Recommendation |
|---|----------|-------------------|---------|----------------|
| D2a | The cut-over instant for the UTC→IST conversion, **per environment** | Dev data brackets it between 2026-12-04 01:25 UTC and 2026-12-05 19:51 UTC. Staging and production unknown | Owner supplies the deployment timestamp of the first release containing commit `aae5397` for Development, Staging and Production (see the cut-over report) | Take it from deploy logs; dry-run on a restored copy first |
| D3 | Incentive "amount paid" is not stored | Incentive on Booked ARR; payment is a flag/date | Add a paid-amount column, or keep | Keep until payroll needs partial payouts |
| D5 | Customer payment / renewal reminders (WhatsApp/email) | Not sent; in-app only | Decide recipient, channel, frequency, quiet hours, opt-out | Needs owner's rules |
| D6 | Legacy roles. Four with zero permissions (Developer, Finance, HR, Marketing) and four aliases (Support, Sales, Operations, CRM) that each hold `manage_organizations` | All have 0 users; unchanged | Map or delete; mapping table is in the role matrix doc | Stop granting the aliases to new staff; migrate only when a holder appears |
| D7 | Lead/customer matching on phone/email/GSTIN | Ambiguous matches not merged | Merge rules and who resolves | "Possible duplicate" queue; never auto-merge |
| D8 | Unique/foreign keys on invoices and subscriptions | Not added | Add after a duplicate/orphan count on production | Count first |
| D9 | 18 TypeScript errors in `resources/js/ovs/**` | Unused by Company; build passes | Delete or fix | Owner deferred; keep |
| D10 | Production migration and payment-attribution repair | Not run | Approve with backup + dry run | Separate approval after D2a and D8 |
| D15 | Namespace strategy for Company vs Clinic roles | Boundary is `user_type`; names shared | Add a scope marker to roles (see role matrix doc) or leave | Leave unless a role-assignment mistake is feared |
| D16 | Campaign creation needs a connected WhatsApp number | Wizard blocked without one | — | Test on a staging WhatsApp sandbox account |
| D6a | Legacy role mapping (Support, Sales, Operations, CRM) | Not applied; 0 holders confirmed in the QA database only, production not inferred | Report in the role matrix doc | Check production holders before mapping |

---

## Appendix D2a — evidence to collect, per environment (converter stays unapplied)
Run on each server (development, staging, production) and send back the output. All commands only read.

| # | Evidence | Command (Linux server) |
|---|---|---|
| 1 | When the release containing `aae5397` arrived | `git reflog --date=iso` in the release folder; or `ls -l --time-style=full-iso` on the releases directory; or the CI/deploy run time |
| 2 | Was the timezone overridden | `grep APP_TIMEZONE .env` and the same in any older `.env` copy |
| 3 | When web and queue processes restarted onto that code | `systemctl show php-fpm -p ActiveEnterTimestamp`; the same for the queue worker / Supervisor log |
| 4 | First request after the deploy | web server access log around the time in (1) |
| 5 | Data bracket, on a **restored copy** only | last UTC-looking and first IST-looking `created_at` in `security_audit_logs`, `login_histories`, `activities` |
| 6 | Server and database clocks | `date`, and `select now(), utc_timestamp();` |

Needed back, one line per environment: the UTC instant, who verified it, and from which of 1–4. Then dry-run on a restored copy before any approval.

## Appendix D6a — legacy role mapping (proposal only, NOT applied)
**Current, identical for Support, Sales, Operations and CRM (6):** `manage_activities`, `manage_contacts`, `manage_leads`, `manage_organizations`, `manage_tasks`, `view_crm`. Through `CrmPermissions::ALIASES`, `manage_organizations` edits customer accounts and reveals contract values. Holders: 0 in the QA/development copy; **production not checked**.

| Legacy | Proposed | Proposed permissions | Gains | Loses |
|---|---|---|---|---|
| Sales | Sales Representative (14) | convert leads, create leads, edit own leads, view own leads, view-contacts, view-crm, view-demos, view-leads, view-pipeline, view-plans, view-quotations, view-tasks, view-trials, view-unassigned-pool | explicit lead rights, unassigned pool | customer-account edit, contract values |
| CRM | CRM Manager (13) | manage-crm-settings, manage-lead-imports, manage-organizations, view-all-leads, view-contacts, view-crm, view-demos, view-leads, view-pipeline, view-plans, view-quotations, view-tasks, view-trials | all leads, imports, CRM settings | creating and editing leads (no create/edit lead permission; `manage_leads` goes) |
| Support | Support Manager (6) | manage-support, view-all-customers, view-organizations, view-reports, view-support, view-tasks | support desk, all customers, reports | all CRM lead work, account edit, contract values |
| Operations | Operations Manager (49) | approve-discounts, approve-leave, approve-trial-extensions, assign-leads, convert leads, create leads, edit own leads, employees.view, manage-organizations, manage-quotations, manage-sales-targets, manage-sales-teams, manage-support, manage-trials, trials.provision, view executive dashboard, view-all-customers, view-all-leads, view-attendance, view-contacts, view-crm, view-crm-analytics, view-demos, view-employees, view-expenses, view-finance, view-integrations, view-invoices, view-leads, view-leave, view-marketing, view-notifications, view-onboarding, view-organizations, view-payments, view-pipeline, view-plans, view-provisioning, view-quotations, view-renewals, view-reports, view-revenue, view-sales-targets, view-subscriptions, view-support, view-tasks, view-trials, view-unassigned-pool, view-usage | **large grant**: finance, revenue, HR views, approvals | nothing material |

Before approval: count holders on production; for each holder, confirm the target against what they actually do. Operations → Operations Manager is a widening and should be decided person by person.

## Appendix D10 — production payment repair and migration (nothing run on production or staging)
**Problem.** (a) Before the 6 Dec fix, part payments were written to `commercial_payments` without `commercial_invoice_id`, so an invoice raised later can show less paid than was received. (b) Payment void, duplicate-reference and idempotency protection need migration `2026_12_06_001543_add_void_and_idempotency_columns_to_payments_table`.

**Affected.** `commercial_payments` (`commercial_invoice_id`, `clinic_id`; new `reverses_id`); `payments` (new `reference_key`, `idempotency_key`, `voided_at`, `voided_by`, `void_reason`). **Production record count is unknown.**

**Impact if left.** Invoice outstanding overstated; a customer could be asked to pay twice. Without the migration, the new payment code cannot run, so the migration must ship with the code.

**Repair.** `php artisan migrate` (additive; existing rows keep NULL), then `php artisan finance:attribute-payments` (preview), review, then `--apply` after approval. A row moves only when its payment names a quotation with exactly one invoice; amounts, dates and references never change; ambiguous rows, repeated references and over-payments are listed for a person.

**Backup and rollback.** Verified full dump before the migration, restore tested on a scratch copy. `--apply` writes `finance-repairs/attribution-*.json`; `finance:attribute-payments --rollback=<file>` unlinks those rows. Migration rollback drops the new columns and **loses void records made after it**, so after go-live roll forward rather than back.

**Dry-run evidence (9 Dec 2026, development database, preview only).** Proposed to link 0; waiting for an invoice 0; unidentified 0; ambiguous 0; repeated references 0; over-paid bills 0. This shows the command runs; it says nothing about production.

**Also pending in the development database:** three Clinic migrations from other work (`add_optional_floors…`, `create_clinic_holidays_table`, `prepare_inventory_for_clinic_use`). A production `migrate` would run them too; the Clinic owner must clear them before the release.

## 9 Dec 2026 verification note
D2a, D6a and D10 remain three separate open decisions; nothing was applied. The Clinic owner's three pending migrations are a fourth, separate item (manifest section C). Added: acceptance of the Clinic WhatsApp behaviour change, and a decision on whether the 2 parallel-run test failures are fixed before code handover.
