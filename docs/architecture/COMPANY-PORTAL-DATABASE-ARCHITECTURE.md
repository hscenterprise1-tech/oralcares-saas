# Company Portal: database architecture

Phase 1 blueprint, revision 3, 22 December 2026.

## 0. Evidence and limits

- **Inspected:** the live development schema (`oralcares_saas`, MySQL on 127.0.0.1:3307) through `information_schema`, read-only: **350 tables**, with every foreign key and index. 453 migration files exist. **11 migrations are pending** on this database (list in section 8).
- **Row counts are almost empty** on development: one organization (role `provider`, our own company), one lead, one invoice, no customer organization, no clinic, no subscription. This document therefore proves **structure**, not volume or data quality. Nothing about production counts is claimed.
- No table below is assumed. Tables that do not exist are in section 4 and are marked ADD.
- **Table count reconciled (Revision 3).** The live schema has **350 base tables** (`information_schema`, base tables only). The catalogue in section 9 selects **149** of them by the grouping rules shown there; the **remaining 201** are Clinic, clinical, patient, geography, laboratory, inventory, treatment and similar tables (largest groups by name prefix: clinic 47, patient 32, clinical 14, inventory 9, ent 6, geo 6, lab 6, treatment 6, catalog 5, physio 5). 149 + 201 = 350. "Company-domain" here means the catalogue selection: it includes shared platform tables the Company Portal also uses (`users`, `organizations`, `clinics`, `branches`, `sessions`, `jobs`, `notifications`, the spatie role tables) and the clinic-side WhatsApp tables that Company staff manage. It does not mean the tables are owned by Company alone. An earlier draft said 700 and then "about 550"; both were wrong.

## 1. Tenancy model

| Concept | Structure | Evidence |
|---|---|---|
| Our company | One `organizations` row with `role = provider` | `OrganizationRole::Provider`; scope `OrganizationScope` |
| A customer | `organizations` row with `role = customer` (default) | model default `'role' => 'customer'` |
| A customer's clinics and branches | `clinics.organization_id`, `branches.clinic_id` | `clinic_provisioning_runs` carries all three |
| Company staff | `users` with `user_type` `master_admin` or `company_user`, `users.organization_id` pointing at the provider | Gate `company.search`, `manage-own-two-factor` |
| Clinic staff | `users` of clinic types, membership through `clinic_memberships`, roles in `clinic_*` tables | Separate role tables, so Company and Clinic permission data are already separate |
| Company-side tenant key for CRM and marketing | `leads.organization_id`, every `marketing_*` table, `crm_*`, `tasks`, `teams`, `sales_targets` | Fail-closed scoping is principle P1 in `ORALCARES_MASTER_BACKLOG.md` |
| Customer link from a deal | `leads.customer_organization_id` | |

**Findings**
- **T1 Two meanings of "organization_id".** In CRM and marketing tables it is the *provider's own* organization (who owns the row). In `company_subscriptions`, `company_quotations`, `company_support_tickets`, `subscription_orders` and `customer_success_snapshots` it is the *customer's* organization. The column name is the same and the meaning differs. This is the largest source of scoping mistakes. Blueprint rule: new columns are named `owner_organization_id` (who owns the row) or `customer_organization_id` (who the row is about); existing columns keep their name until a table is rebuilt, and each table's meaning is recorded in section 9.
- **T2 Controllers scope by the user's organization, not the resolved one.** Marketing controllers use `$user->organization_id`; a company login with none saves rows with none (open item from 10 December). Fix in Phase 14.
- **T3 Clinic-side tables carry `clinic_id` and often `branch_id`** (`clinic_whatsapp_messages`, `notifications`, `workflow_runs`). Branch isolation is a Clinic Portal concern; Company reads clinic data only through services, never by joining clinical tables.
- **T4 Money tables name the customer by `clinic_id`, not organization.** `commercial_invoices` and `commercial_payments` have `clinic_id` and no `organization_id`. Before a clinic exists (advance payment on a deal) the link is the deal through `commercial_documents.lead_id` or `payments.lead_id`. Reports by customer organization therefore have to join through clinics or leads. Recommendation: add `customer_organization_id` to `commercial_invoices` and `commercial_payments`, filled from the deal, and make it not null when issuing.

## 2. Relationships (core spine)

```
leads 1-n company_quotations n-1 company_plans
leads 1-n commercial_documents 1-1 commercial_invoices 1-n commercial_payments (reverses_id self)
payments n-1 leads / company_quotations / commercial_documents
leads 1-1 clinic_provisioning_runs (unique idempotency_key) -> organizations -> clinics -> branches
organizations 1-n company_subscriptions n-1 company_plans
company_subscriptions 1-n subscription_orders, subscription_events, company_subscription_addons, company_subscription_entitlements
organizations 1-n company_support_tickets 1-n company_support_ticket_events
company_employees n-1 users ; company_payroll_periods 1-n company_payroll_entries 1-n company_payroll_entry_lines
company_expenses n-1 company_vendors ; company_recurring_expenses -> company_expenses
```

## 3. Constraints that protect money (verified in the schema)

| Control | Where |
|---|---|
| Unique invoice number | `commercial_invoices.invoice_number` |
| One invoice per commercial document | unique `commercial_document_id` |
| Unique receipt and document number per payment | `commercial_payments.receipt_number`, `document_number` |
| A payment row maps to one `payments` row | unique `commercial_payments.payment_id` |
| A reversal reverses one payment once | unique `commercial_payments.reverses_id` |
| Bank reference cannot repeat | unique `payments.reference_key` |
| Request cannot be applied twice | unique `payments.idempotency_key` |
| Quotation version | unique `(quotation_number, version)`, unique `proforma_number` |
| Provisioning cannot run twice for one key | unique `clinic_provisioning_runs.idempotency_key` |
| One MRR snapshot per period | unique `company_mrr_snapshots.period` |
| Expense number | unique `company_expenses.expense_number` |
| Support ticket reference | unique `company_support_tickets.reference` |

## 4. Gaps (computed, not guessed)

**Columns named `*_id` with no foreign key** in the 20 core money, CRM and tenancy tables:

| Table | Column | Meaning |
|---|---|---|
| `commercial_invoices` | `company_subscription_id` | Real relation: should be a foreign key (G1) |
| `leads` | `selected_plan_id` | Real relation to `company_plans` (G2) |
| `demos` | `meeting_id` | External meeting id, not a relation: keep |
| `payments` | `transaction_id` | Gateway id: keep |

**Missing constraints**
- G3 `company_subscriptions` has no uniqueness that prevents two active subscriptions for the same clinic (D8). Count duplicates on production before adding.
- G4 `commercial_invoices` has no unique key on `(company_subscription_id, period)`; a renewal could be billed twice by a repeated job unless the code prevents it. Verify in Phase 8, then add.
- G5 `commercial_documents.document_number` has a plain index, not a unique index (quotation numbers are unique elsewhere).
- G6 `company_expenses` has no `rejected_*` columns on this database (migration `2026_12_15_125614` pending).
- G7 Money columns are decimals (checked), but the widths differ: `commercial_invoices.final_amount`, `tax_amount`, `discount_amount`, `commercial_payments.amount` and `company_expenses.amount` are `decimal(10,2)` (largest value 99,999,999.99), while `payments.amount`, `taxable_amount` and the CGST/SGST/IGST columns are `decimal(15,2)`. An amount that fits the wider column can overflow the narrower one. Standardise on `decimal(15,2)` in Phase 9 and confirm no float arithmetic in the money services.

**Tables that do not exist (ADD)**

| Needed for | Proposed table | Notes |
|---|---|---|
| Accounting | `acc_accounts`, `acc_journal_entries`, `acc_journal_lines`, `acc_periods` | Decided (C): full design in section 10 |
| Bank reconciliation | `fin_bank_accounts`, `fin_bank_statement_lines`, `fin_reconciliations` | |
| Gateway settlements | `fin_gateway_settlements` | Match Razorpay payouts to payments |
| Plan price history | `company_plan_prices` with `effective_from` | Quotations store the price they used |
| Tax master | `tax_rates`, `tax_codes` (HSN/SAC) | Currently a rate stored on each quotation row |
| Numbering series | `number_series` (only if `NumberingEngine` keeps its counters elsewhere) | `CompanyInvoiceNumbers` and `NumberingEngine` exist; confirm where counters are stored in Phase 7 |
| Dunning | `billing_reminder_rules`, `billing_reminder_log` | D5 |
| Support escalation and feedback | `support_escalation_rules`, columns `escalated_at`, `escalation_level`, `csat_score`, `csat_at` | |
| Approvals | `approval_requests` | One queue for every approval type |
| Scheduled reports | `report_schedules`, `report_deliveries` | |
| Offboarding | `company_employee_exits` | |
| Statutory payroll | `company_statutory_settings`, lines on `company_payroll_entry_lines` | Statutory payroll is in scope (settings: D-H1a) |
| Sessions | uses `sessions` table; add `session_events` only if device history is required | |

## 5. Indexes

- Present and appropriate: `leads` has 29 indexes including `(organization_id, status, updated_at)`; `company_subscriptions` has `(organization_id, status, ends_at)` and `(status, ends_at)`; `subscription_orders` has `(company_subscription_id, status)`.
- Concern: **`leads` has 29 indexes.** Each write maintains all of them. Review in Phase 5 with the real query list and drop those no query uses.
- Missing for planned work: `commercial_payments(paid_at)` and `commercial_invoices(issued_at, status)` for period reports; `company_support_tickets(resolution_due_at, status)` for escalation; `security_audit_logs` has `(actor_user_id, occurred_at)` and `(subject_type, subject_id)`, adequate.
- Two indexes in `leads` are expression-style (`leads_company_name_lower_index`, `leads_email_lower_index`) and show empty column lists in `information_schema`; they are functional indexes and work on MySQL 8 only. Note for the deployment target.

## 6. Financial transaction integrity

- All staff and gateway money writes run through `PaymentRecorder`, `CommercialLedgerService` and `CommercialReversalService` inside a transaction with a row lock on the bill. Race tests proved one payment from three concurrent sends (6 December). Not raced: subscription-bill payment, quotation payment, void against payment. The exact roles of `payments` and `commercial_payments`, the 1:1 rule, the atomic transaction, recovery, idempotency and the ledger posting source are in master blueprint 7.1.1.
- **Financial immutability is not yet enforced everywhere.** The binding definition is master blueprint 7.1.0: `commercial_payments` is the immutable event history and the only money-event ledger source; `payments` is the intake and status-projection record; `commercial_invoices` has immutable financial content with `status` and `paid_at` as lifecycle projections; corrections are new events. As built: `payments` uses `SoftDeletes` (pending or failed rows can be soft-deleted; settled rows cannot), `payments.status` and the void columns are written without a guard, `commercial_payments` and `commercial_invoices` have no model guard, no test and no database restriction, and `generateInvoice` uses `updateOrCreate`, so a repeat call can overwrite an issued invoice's amounts, GST fields, GSTINs, states and due date. Nothing in the application deletes these rows today. Development has 2 payments and none soft-deleted; production is unknown and must be counted before the change. The enforcement build is master blueprint 7.1.2 (Phase 9).
- **Vocabulary gap (G8).** `commercial_payments.payment_type` holds `deal`, `charge`, `refund`, `credit_note` and `void`; subscription charges (`charge`) have no `payments` row, so the 1:1 receipt rule does not hold for them yet (Phase 9).
- Amounts after GST: stored as `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `final_amount` on `commercial_invoices`; quotations hold the same split. Prices include GST; revenue figures are ex-GST (decision 10 December).
- No ledger yet: the balance of a bill is derived from payment rows. The double-entry design in section 10 replaces this from Phase 10 (decision C).

## 7. Audit history

| Store | Content | Integrity |
|---|---|---|
| `security_audit_logs` | event, actor, clinic, branch, subject, ip, user agent, request id, context, `prev_hash`, `entry_hash` | Hash chain; `VerifyAuditChain` command; no foreign keys by design |
| `activities` | CRM activity feed on a subject | Business timeline, not tamper-evident |
| `company_support_ticket_events`, `subscription_events`, `company_quotation_activities`, `company_employee_activities`, `company_asset_events` | Per-domain event rows | Business history |
| `provisioning_audits`, `clinic_provisioning_runs` | Provisioning stages | |
| `login_histories`, `api_audit_logs` | Sign-ins, API calls | |
| `clinic_setting_audits`, `patient_clinical_access_audits` | Clinic side | Out of scope |

Finding A1: `PaymentRecorder`, `CommercialReversalService` and a few controllers write `SecurityAudit` entries; most Company controllers do not. **Coverage of every create, update, delete, approve, void and export is not proven.** Phase 17 must produce a matrix of mutation routes versus audit events and close the gaps.

## 8. Migration dependencies

- 453 files. All 11 pending migrations were rehearsed on 22 December on a disposable copy of the development database (apply, roll back, re-apply: all clean); the copy was then dropped, and the real database was not touched. Fresh installs were repaired on 10 December (an old Clinic migration had blocked `migrate` on empty MySQL).
- **Pending on the development database (11):**
  `2026_12_12_090000`, `2026_12_12_091534`, `2026_12_12_202528`, `2026_12_12_223731`, `2026_12_13_090000`, `2026_12_13_120000` (clinical, Clinic), **`2026_12_13_150853_grant_support_targets_permission_to_support_managers` (Company)**, **`2026_12_15_125614_add_rejection_to_company_expenses` (Company)**, `2026_12_15_231117`, `2026_12_17_140000` (Clinic), `2026_12_22_090000` (Clinic).
- None were run in this phase. Fourteen further Clinic migration files are untracked in git; eleven of them are already applied on the development database and three are the pending ones above (9, 10, 11), so the development schema holds changes whose files are not in git (safety report section 5.2; a Clinic-session task). Migration 7 (`manage-support-targets`) is reconciled with the permission matrix, role catalogue, route, gate and tests in `COMPANY-PORTAL-PERMISSION-MATRIX.md` section 11: until it runs, that permission does not exist on the development database.
- Order rule for new work: Company migrations must not depend on Clinic table changes that are unmerged. Every new Company migration gets a dry-run note and a rollback in its pull request.
- Data migrations that are **not** to be run without approval: `data:convert-times-to-ist` (D2a), `finance:attribute-payments --apply` (D10), legacy role mapping (D6a).

## 9. Company-domain table catalog (generated)

Generated from `information_schema` on 22 December 2026. "Unique keys" counts unique indexes other than the primary key. "Tenant key" is the column that narrows rows; its meaning follows finding T1.

#### Tenancy and identity

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `api_tokens` | 8 | 1 | 1 | none | no |
| `branch_clinic_membership` | 6 | 6 | 1 | clinic_id, branch_id | no |
| `branch_settings` | 7 | 1 | 1 | branch_id | no |
| `branches` | 25 | 2 | 2 | organization_id, clinic_id | no |
| `clinics` | 23 | 1 | 1 | organization_id | no |
| `company_features` | 7 | 0 | 1 | none | no |
| `enabled_modules` | 6 | 1 | 1 | none | no |
| `features` | 6 | 0 | 1 | none | no |
| `login_histories` | 10 | 1 | none | none | no |
| `organization_settings` | 7 | 1 | 1 | organization_id | no |
| `organizations` | 34 | 2 | none | none | yes |
| `sessions` | 6 | 0 | none | none | no |
| `users` | 11 | 1 | 1 | organization_id | no |

#### CRM and sales

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `activities` | 9 | 1 | none | none | no |
| `company_teams` | 9 | 2 | 1 | none | no |
| `contacts` | 15 | 2 | 1 | organization_id | yes |
| `crm_documents` | 11 | 1 | none | none | yes |
| `crm_saved_views` | 7 | 2 | 1 | organization_id | no |
| `crm_settings` | 18 | 1 | 1 | organization_id | no |
| `demos` | 29 | 4 | none | none | no |
| `lead_branches` | 21 | 1 | 1 | none | no |
| `lead_call_logs` | 9 | 2 | none | none | no |
| `lead_email_threads` | 19 | 2 | none | none | no |
| `lead_import_rows` | 12 | 2 | none | none | no |
| `lead_imports` | 13 | 2 | none | organization_id | no |
| `lead_priority_merge_log` | 5 | 0 | none | none | no |
| `lead_tenant_backfill_log` | 4 | 0 | none | organization_id | no |
| `leads` | 59 | 7 | 1 | organization_id | yes |
| `sales_targets` | 13 | 3 | 1 | organization_id | no |
| `tasks` | 17 | 4 | none | organization_id | yes |
| `team_users` | 4 | 2 | none | none | no |
| `teams` | 14 | 3 | 2 | organization_id | yes |
| `trial_extension_requests` | 10 | 3 | none | none | no |
| `trial_usage_snapshots` | 26 | 3 | none | organization_id, clinic_id | no |
| `trials` | 43 | 5 | none | clinic_id | no |

#### Quotes, billing, payments

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `commercial_document_items` | 9 | 1 | none | none | no |
| `commercial_documents` | 20 | 3 | none | none | yes |
| `commercial_invoices` | 26 | 3 | 2 | clinic_id | no |
| `commercial_payments` | 16 | 5 | 4 | clinic_id | no |
| `company_quotation_activities` | 6 | 2 | none | none | no |
| `company_quotation_items` | 12 | 2 | none | none | no |
| `company_quotations` | 45 | 8 | 2 | organization_id, clinic_id | no |
| `invoices` | 19 | 4 | 1 | organization_id, clinic_id | no |
| `payments` | 21 | 5 | 2 | none | yes |
| `subscription_orders` | 16 | 6 | none | organization_id | no |

#### Plans and subscriptions

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `company_mrr_snapshots` | 10 | 0 | 1 | none | no |
| `company_package_addons` | 10 | 0 | none | none | no |
| `company_plan_features` | 2 | 2 | none | none | no |
| `company_plans` | 18 | 0 | 1 | none | no |
| `company_subscription_addons` | 9 | 0 | none | none | no |
| `company_subscription_entitlements` | 8 | 0 | 1 | none | no |
| `company_subscriptions` | 19 | 3 | none | organization_id, clinic_id | no |
| `customer_success_snapshots` | 27 | 3 | 1 | organization_id | no |
| `subscription_events` | 13 | 7 | none | organization_id | no |

#### Finance (expenses, vendors)

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `company_expenses` | 20 | 4 | 1 | none | no |
| `company_recurring_expenses` | 13 | 2 | none | none | no |
| `company_vendors` | 10 | 0 | none | none | no |

#### People and HR

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `company_announcements` | 8 | 1 | none | none | no |
| `company_asset_events` | 6 | 3 | none | none | no |
| `company_assets` | 13 | 1 | 1 | none | no |
| `company_attendance_corrections` | 9 | 2 | none | none | no |
| `company_attendance_records` | 15 | 2 | 1 | none | no |
| `company_candidates` | 10 | 1 | none | none | no |
| `company_checklist_items` | 9 | 2 | none | none | no |
| `company_compensation_components` | 10 | 0 | 1 | none | no |
| `company_compensation_lines` | 6 | 2 | 1 | none | no |
| `company_departments` | 8 | 0 | 1 | none | no |
| `company_employee_activities` | 7 | 1 | none | none | no |
| `company_employee_compensations` | 9 | 2 | none | none | no |
| `company_employee_documents` | 11 | 2 | none | none | no |
| `company_employee_invitations` | 10 | 2 | 1 | none | no |
| `company_employees` | 15 | 4 | 2 | none | no |
| `company_goals` | 11 | 2 | none | none | no |
| `company_holidays` | 8 | 1 | 1 | none | no |
| `company_incentives` | 10 | 3 | none | none | no |
| `company_job_openings` | 8 | 1 | none | none | no |
| `company_leave_balance_entries` | 10 | 3 | none | none | no |
| `company_leave_balances` | 11 | 2 | 1 | none | no |
| `company_leave_request_days` | 9 | 1 | 1 | none | no |
| `company_leave_requests` | 18 | 4 | none | none | no |
| `company_leave_types` | 14 | 1 | 1 | none | no |
| `company_office_hours` | 7 | 0 | none | none | no |
| `company_payroll_entries` | 12 | 3 | 1 | none | no |
| `company_payroll_entry_lines` | 9 | 2 | none | none | no |
| `company_payroll_periods` | 25 | 6 | 2 | none | no |
| `company_payrolls` | 11 | 1 | 1 | none | no |
| `company_reviews` | 10 | 2 | none | none | no |
| `company_work_items` | 10 | 2 | none | none | no |
| `company_working_days` | 6 | 1 | 1 | none | no |

#### Support

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `company_support_replies` | 8 | 1 | none | none | no |
| `company_support_sla_targets` | 7 | 1 | 1 | none | no |
| `company_support_ticket_events` | 10 | 2 | none | none | no |
| `company_support_tickets` | 25 | 6 | 1 | organization_id, clinic_id | no |

#### Marketing

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `marketing_ai_settings` | 8 | 1 | 1 | organization_id | no |
| `marketing_audiences` | 11 | 3 | none | organization_id | yes |
| `marketing_automation_events` | 13 | 5 | 1 | organization_id | no |
| `marketing_automation_execution_steps` | 14 | 1 | none | none | no |
| `marketing_automation_executions` | 18 | 7 | none | organization_id | no |
| `marketing_automations` | 15 | 3 | none | organization_id | yes |
| `marketing_campaign_recipients` | 18 | 2 | 1 | none | no |
| `marketing_campaigns` | 17 | 6 | none | organization_id | yes |
| `marketing_canned_replies` | 8 | 2 | none | organization_id | no |
| `marketing_contact_import_rows` | 11 | 2 | 1 | none | no |
| `marketing_contact_imports` | 14 | 2 | none | organization_id | no |
| `marketing_contact_suppression_logs` | 11 | 3 | none | organization_id | no |
| `marketing_contact_tag` | 2 | 2 | none | none | no |
| `marketing_contacts` | 31 | 3 | none | organization_id | yes |
| `marketing_instagram_accounts` | 16 | 3 | none | organization_id | yes |
| `marketing_instagram_posts` | 19 | 4 | none | organization_id | no |
| `marketing_lead_sources` | 10 | 2 | 1 | organization_id | no |
| `marketing_settings` | 27 | 4 | 2 | organization_id | no |
| `marketing_tags` | 7 | 1 | none | organization_id | no |
| `marketing_whatsapp_accounts` | 21 | 3 | none | organization_id | yes |
| `marketing_whatsapp_conversation_notes` | 6 | 2 | none | none | no |
| `marketing_whatsapp_conversations` | 18 | 6 | 1 | organization_id | no |
| `marketing_whatsapp_messages` | 19 | 4 | 1 | organization_id | no |
| `marketing_whatsapp_templates` | 20 | 4 | 1 | organization_id | yes |
| `marketing_whatsapp_webhook_events` | 13 | 2 | 1 | organization_id | no |

#### Provisioning and onboarding

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `clinic_provisioning_runs` | 19 | 6 | 1 | organization_id, clinic_id, branch_id | no |
| `onboarding_progress` | 8 | 2 | none | organization_id | no |
| `onboarding_session_steps` | 16 | 2 | 1 | clinic_id | no |
| `onboarding_sessions` | 19 | 3 | 1 | clinic_id | no |
| `onboarding_step_submissions` | 7 | 3 | 1 | clinic_id | no |
| `onboarding_template_steps` | 9 | 1 | 1 | none | no |
| `onboarding_templates` | 6 | 0 | 1 | none | no |
| `provisioning_audits` | 12 | 3 | none | clinic_id | no |

#### Clinic WhatsApp (clinic side)

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `clinic_whatsapp_messages` | 26 | 6 | 2 | clinic_id, branch_id | no |
| `clinic_whatsapp_settings` | 12 | 2 | 1 | clinic_id | no |
| `clinic_whatsapp_webhook_events` | 10 | 1 | 1 | none | no |
| `whatsapp_connections` | 16 | 2 | 1 | clinic_id | no |
| `whatsapp_templates` | 12 | 2 | none | clinic_id | no |

#### Security, audit, operations

| Table | Cols | FKs | Unique keys (excl. primary) | Tenant / branch key | Soft delete |
|---|---|---|---|---|---|
| `api_audit_logs` | 8 | 1 | none | none | no |
| `backup_runs` | 15 | 0 | none | none | no |
| `company_two_factor_credentials` | 8 | 1 | 1 | none | no |
| `failed_jobs` | 7 | 0 | 1 | none | no |
| `job_batches` | 10 | 0 | none | none | no |
| `jobs` | 7 | 0 | none | none | no |
| `notifications` | 17 | 3 | 1 | clinic_id, branch_id | no |
| `security_audit_logs` | 14 | 0 | none | clinic_id, branch_id | no |
| `spatie_model_has_permissions` | 4 | 1 | none | branch_id | no |
| `spatie_model_has_roles` | 4 | 1 | none | branch_id | no |
| `spatie_permissions` | 5 | 0 | 1 | none | no |
| `spatie_role_has_permissions` | 2 | 2 | none | none | no |
| `spatie_roles` | 6 | 0 | 1 | branch_id | no |
| `workflow_definitions` | 9 | 2 | none | clinic_id, branch_id | no |
| `workflow_histories` | 8 | 2 | none | none | no |
| `workflow_runs` | 9 | 4 | 1 | clinic_id, branch_id | no |
| `workflow_stages` | 9 | 1 | none | none | no |
| `workflow_transitions` | 8 | 1 | none | none | no |

## 10. Target tables for the accounting and money architecture (all ADD; none exists today)

Designed in Phase 1, built in the phases shown. Names are proposals; column lists show what each table must hold. Money columns are `decimal(15,2)`. Every table carries `created_at`, and journal tables also `created_by` and `request_id`. No table below is created by this phase.

### 10.1 Ledger (Phase 10)

| Table | Key columns | Constraints and notes |
|---|---|---|
| `acc_accounts` | `code`, `name`, `type` (asset, liability, equity, income, expense), `normal_balance`, `parent_id`, `is_control`, `control_for` (receivable, payable, bank, none), `allow_manual`, `is_active` | Unique `code`; foreign key `parent_id` to itself; an account with postings cannot be deleted or change type |
| `acc_financial_years` | `label`, `starts_on`, `ends_on`, `status` | Unique `label`; non-overlapping (checked in the service) |
| `acc_periods` | `financial_year_id`, `month_start`, `month_end`, `status` (open, soft closed, hard closed), `closed_by`, `closed_at` | Foreign key `financial_year_id`; unique `(financial_year_id, month_start)` |
| `acc_journal_entries` | `entry_number`, `entry_date`, `period_id`, `source_type`, `source_id`, `event`, `reverses_entry_id`, `memo`, `created_by`, `approved_by`, `request_id`, `prev_hash`, `entry_hash` | Unique `entry_number`. **Unique `(source_type, source_id, event)`** makes posting idempotent, for example `(commercial_invoice, invoice id, issue)` for an invoice (decision J: posted from the issued, immutable invoice, no separate `invoice_issued` table; a repeat request verifies and returns the existing entry); the `event` text carries any period or line key, for example `revenue:2027-01` or `receipt`, so one source can post many distinct events. A manual journal has null `source_type` and `source_id`, which the unique key permits. Unique `reverses_entry_id`. Foreign keys `period_id`, `reverses_entry_id`, `created_by`, `approved_by`. Rows are never updated or deleted |
| `acc_journal_lines` | `entry_id`, **`entry_date`**, **`period_id`**, `account_id`, `debit`, `credit`, `customer_organization_id`, `vendor_id`, `employee_id`, `product_line`, `department_id`, `description` | Foreign keys on `entry_id`, `period_id`, `account_id`, `customer_organization_id`, `vendor_id`, `employee_id`, `department_id`. `entry_date` and `period_id` are copied from the entry when the line is written (safe because posted rows never change), so that the indexes below can sit on one table. Check: debit and credit not negative, exactly one non-zero. Balance of an entry (sum of debit equals sum of credit) is enforced in the posting transaction and re-proved nightly |
| `acc_posting_rules` | `event`, `line_role`, `account_id`, `condition` | Unique `(event, line_role)`; foreign key `account_id` |
| `acc_expense_category_map` | `expense_category`, `account_id` | Unique `expense_category`; foreign key `account_id`. Every existing `company_expenses.category` must map before Phase 10 go-live |
| `acc_revenue_schedules` | `invoice_id`, `period_id`, `amount`, `entry_id` | Unique `(invoice_id, period_id)`; foreign keys to `commercial_invoices`, `acc_periods`, `acc_journal_entries`; produced when an invoice is issued, posted monthly; last period carries the rounding remainder (master 7.7.12) |
| `acc_period_close_log` | `period_id`, `action` (soft close, hard close, reopen, year close), `actor`, `reason`, `checks` | Foreign keys `period_id`, `actor`; append only |
| `acc_unposted_sources` | `source_type`, `source_id`, `reason`, `resolved_at` | Unique `(source_type, source_id)` while unresolved; feeds the system-health alert and blocks close |

**Index design for the ledger (Revision 3, finding 5).** A database index cannot span two tables, so every index below is on one table, and the line table carries the columns its queries need.

| Table | Index | Serves |
|---|---|---|
| `acc_journal_lines` | `(account_id, entry_date)` | Account ledger, running balances, trial balance by date |
| `acc_journal_lines` | `(period_id, account_id)` | Period trial balance, period close checks |
| `acc_journal_lines` | `(customer_organization_id, account_id, entry_date)` | Receivable sub-ledger and ageing by customer |
| `acc_journal_lines` | `(vendor_id, account_id, entry_date)` | Payable sub-ledger and ageing by vendor |
| `acc_journal_lines` | `(employee_id, account_id, entry_date)` | Advances and claims by employee |
| `acc_journal_lines` | `(entry_id)` | Open an entry with its lines (also the foreign-key index) |
| `acc_journal_entries` | `(period_id, entry_date)` | Journal listing by period |
| `acc_journal_entries` | `(source_type, source_id)` | From a source record to its entries |
| `acc_revenue_schedules` | `(period_id)` | Month-end recognition run |

The nulls in the dimension columns are allowed (most lines have only one or two dimensions), and each dimension index is used only by its own report.

### 10.2 Banking and settlements (Phase 10)

| Table | Key columns | Constraints and notes |
|---|---|---|
| `fin_bank_accounts` | `name`, `account_id`, `bank_name`, `masked_number`, `opening_balance`, `opening_date`, `is_active` | Foreign key `account_id` to `acc_accounts`; account number stored masked; full number never stored |
| `fin_bank_statement_lines` | `bank_account_id`, `line_date`, `description`, `reference`, `debit`, `credit`, `balance`, `line_hash`, `matched_to_type`, `matched_to_id`, `reconciliation_id` | Foreign keys `bank_account_id`, `reconciliation_id`; unique `(bank_account_id, line_hash)` stops a statement imported twice; index `(bank_account_id, line_date)` |
| `fin_reconciliations` | `bank_account_id`, `statement_date`, `statement_balance`, `ledger_balance`, `difference`, `status`, `completed_by`, `completed_at` | Foreign keys `bank_account_id`, `completed_by`; completing locks its lines |
| `fin_gateway_settlements` (parent) | `gateway`, `settlement_id`, `settled_on`, `gross`, `fees`, `tax_on_fees`, `net`, `bank_statement_line_id`, `entry_id`, `status`, `imported_by` | Unique `(gateway, settlement_id)`; foreign keys `bank_statement_line_id` (null until matched), `entry_id` to `acc_journal_entries` (the settlement entry, example 3), `imported_by` |
| `fin_gateway_settlement_lines` (child) | `settlement_id`, `line_type` (payment, refund, chargeback, fee, adjustment), `gateway_payment_id`, `commercial_payment_id`, `payment_id`, `gross`, `fee`, `tax_on_fee`, `net`, `matched_at` | **Foreign keys:** `settlement_id` to `fin_gateway_settlements` (on delete restrict), `commercial_payment_id` to `commercial_payments`, `payment_id` to `payments`. **Unique** `(settlement_id, line_type, gateway_payment_id)` so a line cannot repeat inside one settlement. **Index** `(commercial_payment_id)` and `(gateway_payment_id)` to find the settlement of a payment. Sum of line `net` must equal the parent `net` (checked on import; a mismatch leaves the settlement `unmatched`). One settlement matches many payments, and a payment appears in at most one settlement line per type |

### 10.3 Receivables and subscriptions (Phases 7, 8, 9)

| Table or change | Purpose | Phase |
|---|---|---|
| `company_plan_prices` (`plan_id`, `effective_from`, `effective_to`, `monthly_price_incl_gst`) | Price history; documents store the price they used | 7 |
| `tax_rates`, `tax_codes` | Tax master with effective dates; HSN or SAC | 7 |
| `number_series` (`document_type`, `prefix`, `financial_year_code`, `padding`, `next_number`, `reset_rule`) | Numbering settings; row locked when issuing | 7 |
| `approval_limits` (`action`, `role`, `max_amount`, `needs_second_approver`) | Discount, refund, credit note, expense limits as data | 7 |
| `approval_requests` | One queue for every approval type; feeds the inbox | 3 |
| `company_subscription_terms` (`subscription_id`, `plan_id`, `term_months`, `starts_on`, `ends_on`, `monthly_price`, `invoice_id`, `status`, `effective_at`, `superseded_by`) | Chain of terms; MRR and entitlements read the term in force | 8 |
| `customer_credits`, `customer_credit_applications` | Credit from credit notes, overpayments, downgrades; applied to later invoices | 8 |
| `commercial_invoices.customer_organization_id`, `commercial_payments.customer_organization_id` | Customer link independent of clinic existence; real foreign keys | 6 and 9 |
| Money-record hardening: `payments` loses `SoftDeletes`; `deleted_at` kept unused until retired; updates limited to the columns in master 7.1.0 (column-level privileges); `generateInvoice` create-once; `commercial_payments.payment_type` unified to `receipt`, `refund`, `credit_note`, `void`, `chargeback` through a mapping migration (history kept); nightly check that each successful `payments` row has exactly one receipt row; database privileges (no `DELETE`; column-level `UPDATE` only on the projection and set-once link columns of 7.1.0; no `UPDATE` on journal tables) | Master blueprint 7.1.1 and 7.1.2 | 9 |
| `commercial_invoices.company_subscription_id` foreign key and `subscription_term_id` | Fix finding G1 | 8 |
| `billing_reminder_rules`, `billing_reminder_log` | Payment reminders and failed-payment recovery with unique `(invoice_id, step)` | 9 |
| `bad_debt_write_offs` | Approved write-offs with their journal | 10 |

### 10.4 Sales status model (Phase 5)

| Change | Purpose |
|---|---|
| `leads.sales_outcome` (`open`, `won`, `lost`) alongside the existing detailed `status` | Sales outcome independent of payment |
| Payment status exposed from the money record (view or cached column on the deal) | Derived; never written by sales code |
| `company_quotations.contract_status`, term dates | Contract status |
| `lead_status_history` | Every transition with actor and time |
| `organization_state` and `organization_state_history` (Phase 6) | One stored customer state |

### 10.5 People and payroll (Phase 11)

| Table or change | Purpose |
|---|---|
| `company_compensation_components`: add `class` (statutory, attendance, recovery), `legal_reference`, `approver_role`, `requires_acknowledgement` | Authorised deduction catalogue |
| `company_statutory_settings` (`code`, `effective_from`, rates, ceilings, slabs) | PF, ESI, professional tax, TDS settings with effective dates |
| `company_employee_advances` (`employee_id`, `amount`, `schedule`, `approved_by`, `acknowledged_at`) and `company_payroll_recoveries` (`entry_id`, `type`, `source_id`, `amount`, `approved_by`) | Recoveries with proof |
| `company_payroll_entry_lines`: add `reference_type`, `reference_id`, `approved_by` | Every deduction line points to its evidence |
| `company_payroll_entries`: add `version`, `supersedes_id` | Payslip versions; originals never edited |
| `company_employee_exits` and checklist rows | Offboarding |
| Retire `company_payrolls` (legacy) | Phase 16, with approval |

### 10.6 Support, reporting and system (Phases 3, 12, 15)

`support_routing_rules`, `support_escalation_rules`, columns `escalated_at`, `escalation_level`, `csat_score`, `csat_at`, `csat_comment` on `company_support_tickets`; `report_schedules`, `report_deliveries` (unique `(schedule_id, period_key)`); `system_health_checks` (name, status, observed_at, detail); `session_events` only if device history is required.

### 10.7 Integrity requirements for all of the above

1. Foreign keys on every relation; no `*_id` without a key unless it is an external identifier.
2. Unique keys that make every automated action idempotent.
3. Immutable money rows as defined once in master blueprint 7.1.0: no update or delete route, a model guard that throws for every forbidden column and every deletion, column-level database privileges, and tests that prove each layer (7.1.2); corrections are new rows.
4. Money in `decimal(15,2)`; no float arithmetic in money services (architecture test).
5. Every migration is rehearsed on a restored copy, has a working `down()`, and is listed with its backup in the change report.
6. Existing data is migrated, never dropped: mapping tables for status values; legacy tables kept until Phase 16 approval.
