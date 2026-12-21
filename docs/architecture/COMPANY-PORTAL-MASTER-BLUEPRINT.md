# OralCares Company Portal: master blueprint

Phase 1 of the 18-phase roadmap (Phase 0 was the system audit). **Revision 3**, 22 December 2026, correcting the ten findings of the owner's final architecture review on top of decisions A to I (section 12; correction manifest in `docs/audit/company-portal-phase-1-revision-3-submission-2026-12-22.md`). Status: **ready for final owner review; awaiting final owner acceptance; Phase 1 is not closed (only the owner can approve closure)**. Phase 2 has not started.

Companion documents (same folder):
`COMPANY-PORTAL-MODULE-MATRIX.md`, `COMPANY-PORTAL-SCREEN-INVENTORY.md`, `COMPANY-PORTAL-BUSINESS-WORKFLOWS.md`, `COMPANY-PORTAL-DATABASE-ARCHITECTURE.md`, `COMPANY-PORTAL-PERMISSION-MATRIX.md`, `COMPANY-PORTAL-AUTOMATION-ARCHITECTURE.md`, `COMPANY-PORTAL-INTEGRATION-ARCHITECTURE.md`, `COMPANY-PORTAL-PHASE-ROADMAP.md`.
Earlier evidence reused, not repeated: `docs/audit/company-portal-rebuild-inventory-2026-12-22.md`, `docs/audit/company-portal-audit-2026-12-05.md`, `docs/handover/*`.

## 1. Evidence base and honesty rules

| Source | What it proves | What it does not prove |
|---|---|---|
| Route table (456 Company routes), controller bodies, 103 mapped screens | Structure and gates as coded | Behaviour in a browser today |
| Live development schema (350 tables, all foreign keys and indexes) | Structure and constraints | Row volume (development has 1 organization, 1 lead, 1 invoice) or production data quality |
| Roles and permissions from the development database | The seeded 31 roles and 174 permissions | Who holds them in production |
| `schedule:list` (51 entries) | What is scheduled | That any job has run live |
| Company feature tests: 2,660 passed (22 Dec) | Code paths under test | Live providers, real browsers |
| 9 and 10 Dec handover and walks | Earlier browser evidence | State after later edits |
| Phase 0 closure evidence (roadmap section 0.1) | Which audit checks are complete and which are deferred, each named | Anything listed as deferred |

Rules used throughout: an item exists only if a route, table, class or job was found; nothing is called working because it exists; every feature carries KEEP, FIX, REBUILD, REMOVE or ADD; every open business question is a numbered decision (section 12).

## 2. Principles

1. **Company and Clinic are separate products in one codebase.** Company never reads patient or clinical rows; Clinic never reads Company CRM, finance, payroll or marketing.
2. **Fail closed.** A query that cannot establish its scope returns nothing.
3. **One fact, one source.** Each business figure is computed in one service and shown by every screen from it.
4. **Money events are immutable and append-only.** A void, refund, credit note or correction is a new event; no financial event is edited, replaced or deleted. The only permitted updates are the lifecycle projections and set-once links defined once in 7.1.0.
5. **Server decides.** Every permission, scope and amount is enforced in PHP; the screen only reflects it.
6. **Instant pages.** Company screens receive their data with the page; no skeleton or deferred figure.
7. **Every action leaves a trace.** Create, update, approve, void, send and export are audited.
8. **No dummy data, no decorative controls.** A control exists only if a route does the work.
9. **Evidence labels.** Reports separate browser-verified, test-verified, mocked and unverified.

## 3. Product and organization model

**Modules (14):** Command Center; Role dashboards; CRM and sales; Organizations and customers; Products and plans; Subscriptions; Billing and payments; Finance and accounting; Employees and HR; Support and customer success; Deployment and onboarding; Marketing and communication; Reports and analytics; Settings and security. Detail: module matrix.

**Navigation.** Seven top-level destinations from one registry (`COMPANY_MODULES`): Dashboard, CRM, Marketing, Customers, Finance, People, Admin. Mapping of the 14 modules to them: Dashboards = Dashboard; CRM = CRM; Marketing and communication = Marketing; Organizations, Subscriptions, Support, Onboarding = Customers; Billing and Finance = Finance; HR = People; Products, Reports, Settings = Admin. Routes never change when navigation moves.

**Organization lifecycle (target, one stored state).** `prospect` (a deal) then `trial` then `onboarding` then `live` then `grace` then `suspended` then `churned`, with `cancelled-before-live` as a side exit. Today these are derived in `AccountLifecycleService`; Phase 6 stores one state with a history table so every screen reads the same value.

**Design system (decision A).** One centralized navy, teal and slate design system for the whole Company Portal, defined once as tokens in Phase 2. There are no independent module colour themes: the six per-module accent pairs in `crmAccent.ts` and the `crm-accent` washes are retired in Phase 2, and every Company page takes its colours from the token file only. Status, severity and chart colours are semantic tokens in the same file. Exact hex values are set in Phase 2 and checked for WCAG AA contrast; this blueprint fixes the rule, not the values.

**Four separate statuses on every sale (decision E).** A deal has four independent states that never overwrite one another. A voided payment changes the payment status only; it never turns a Won deal into Lost.

| Status | Owned by | Values | Changed by |
|---|---|---|---|
| Sales outcome | `leads.status` | `open` (all pre-decision stages: new to quotation approved), `won`, `lost` | Sales actions only. **`won` has one exact trigger: the deal has a quotation in status Approved that is settled in full**, that is, successful payments minus refunds are at least the quotation grand total minus ₹0.01 (`CommercialLedgerService::reconcile` state `paid`). It is applied automatically when a payment becomes successful (`PaymentObserver` calls `DealAutopilot::advance` for a deal in Negotiation, Quotation sent, Quotation approved or Payment received). A part payment or advance never wins a deal; it allows the stage Payment received. `lost` only by a person with a reason |
| Payment status | derived from `commercial_invoices` and `commercial_payments` | `unbilled`, `invoiced`, `part-paid`, `paid`, `overdue`, `refunded`, `credited` | Payments, voids, refunds, credit notes. Never edits the sales outcome |
| Contract status | the accepted quotation version (stored on `company_quotations.status`, plus term dates) | `draft`, `sent`, `accepted`, `active`, `expired`, `terminated` | Acceptance, term start and end, termination with reason |
| Subscription status | `company_subscriptions.status` | `pending`, `active`, `grace`, `suspended`, `expired`, `cancelled` (existing enum also holds `draft`, `renewed`, `converted`, kept for history) | Lifecycle service, payments, cancellation |

Today `leads.status` mixes the first and part of the second (it has `payment_received` and `won`), and the quotation enum mixes contract and sales states. Phase 5 separates them: the existing values stay readable, new columns or views expose the four statuses, and a migration maps old values without deleting history. A "flag for collections" appears on a Won deal whose payment status falls back to part-paid or overdue after a void.

## 4. Backend architecture (as found)

| Layer | Found | Assessment |
|---|---|---|
| Routes | `routes/web.php` holds Company and Clinic route groups (456 Company routes); `company_portal` middleware group; 11 redirect routes and 17 closures (error pages, legacy addresses) | One large shared file is a merge hazard; split into `routes/company.php` and `routes/clinic.php` in Phase 2 (single-writer) |
| Controllers | 86 files under `Http/Controllers/Company` | Thin by convention; `QuotationController` (25 routes) and `LeadController` (20) are the largest |
| Services | Domain folders `CRM`, `Finance`, `Lifecycle`, `People`, `Marketing`, `Support`, `Dashboard`, `Reporting`, `CustomerSuccess`, plus 134 root-level service files mixing Company, Clinic and clinical | Root-level Company services (for example `CommercialSubscriptionService`, `CommercialInvoiceService`) should move into domain folders |
| Models | 317, `Company*` prefix for HQ tables | |
| Policies | 20, of which 12 are Company-side | Many screens authorize through gate aliases instead; acceptable, documented in the permission matrix |
| Middleware | `company_portal`, `SendToOwnHome`, `RecordDailyCheckIn`, `EnsureUserIsMasterAdmin`, `CheckLicenseLimit`, `EnforceSubscriptionWindow`, `EnsureModuleEnabled`, `SecurityHeaders`, `AssignRequestId`, `RecordRequestMetrics` | |
| Form requests | **29 in total.** Most Company validation is inline in controller actions | Move write validation to form requests as each module is rebuilt (testable rule sets, one place) |
| Events and listeners | 82 event files (mostly Clinic); **3 listeners** (`RecordLoginHistory`, `RecordSecurityAuthEvents`, `TrackOwnerOnboarding`) | Most events appear never dispatched or never listened to (cleanup candidate C-9). Company side uses direct service calls |
| Jobs and queues | 40 job files, queues `critical`, `default`, `notifications`, `search`, `imports`, `reports`, `provisioning` | Automation document |
| API | `api_tokens`, `api_audit_logs`, `ApiGatewayService`, `ApiResponseService`; Company screens use Inertia, with a few JSON endpoints (search, notifications, status polls) | No public Company API is planned; if one is, version it under `/api/v1` with Eloquent resources |

**Duplicate or overlapping business logic (to centralize)**

| ID | Finding | Action |
|---|---|---|
| B1 | Recurring revenue is read or summed in 25 files; `MrrService` and `RevenueMetrics` are the defined sources | Phases 3, 4 and 9: every figure calls those two; add an architecture test that fails when another class sums `mrr`, `expected_mrr` or payments |
| B2 | `ExecutiveDashboardService` is referenced only by two tests; `CompanyDashboardService` is the live service | REMOVE after re-pointing `ExecutiveDashboardServiceTest` and `MasterAdminTest` (needs approval) |
| B3 | Currency formatting exists in PHP (`$money` inside `CompanyDashboardService`, several `money()` helpers) and in `Dashboard.tsx`; they once disagreed (₹15.6K vs ₹16K) | One formatter pair with a shared test table |
| B4 | Three invoice and payment stacks: `invoices` (0 rows, no live writer found), `commercial_*`, and `payments` with `company_quotations` | Reconciled in section 7.1: one authoritative transaction architecture; Phase 9 consolidates the entry points, Phase 10 posts from it. Migrate, never delete |
| B5 | Subscription logic spread over `SubscriptionService`, `CommercialSubscriptionService`, `CommercialRenewalService`, `Lifecycle/SubscriptionLifecycleService`, `CustomerSuccess/SubscriptionActionService`, `SubscriptionOrderService` | Phase 8 maps each method to one owner and merges |
| B6 | GST maths in `GstCalculationService` (11 users) and stored again on quotations and invoices | One calculator; quotation and invoice only store its result |
| B7 | Plan price logic in `PlanService`, `PlanPricingService` and `MrrService::monthlyValueOf` | Phase 7: one price resolver with effective dates |
| B8 | Task models: `tasks`, `company_work_items`, CRM tasks | Phase 5 confirms whether they differ in purpose |
| B9 | `contacts` and `marketing_contacts`; `teams` and `company_teams` | Decisions D-C1 and cleanup C-11 |
| B10 | Permission names in four conventions with alias maps | Phase 15 normalisation (settings), proven in Phase 17 |

## 5. Dashboard architecture (modules 1 and 2: Phase 3 Command Center, Phase 4 role dashboards)

### 5.1 Design

- One route `company/dashboard`. A person with `view executive dashboard` sees the **Command Center**; everyone else is redirected by `SendToOwnHome` to the dashboard of their department (section 3 of the permission matrix).
- A dashboard is a list of **blocks**. A block has a permission, a service method, a drill-down address, and a parity test. The server omits a block entirely when the viewer lacks its permission; the browser never receives data it may not show.
- Period selector applies to flows (collected, booked, new customers); positions (outstanding, active customers) are always "today".
- No block is computed in a component.

### 5.2 KPI catalogue

Formulas use the definitions of `RevenueMetrics` and `MrrService`. "Ex-GST" means taxable value. Drill-down = the address the card opens.

| # | KPI | Source | Formula | Access | Drill-down |
|---|---|---|---|---|---|
| K1 | Collected | `RevenueMetrics::collected` | Sum of payments received in window − refunds − voids | `view-finance` | `finance/payments` (received tab) |
| K2 | Outstanding receivables | `RevenueMetrics::outstanding` | Sum over issued bills of (amount − net paid), as of today | `view-payments` | `finance/payments` (to collect) |
| K3 | Invoiced | `RevenueMetrics::invoiced` | Tax invoices issued in window, excluding draft, cancelled, void | `view-invoices` | `finance/invoices` |
| K4 | Booked ARR | `RevenueMetrics::bookedArr` | Yearly value on deals moved to Won in window (`expected_arr`, else 12 × `expected_mrr`) | `view-finance` or CRM manager | `crm/deals` (Won) |
| K5 | MRR | `MrrService` | Sum of `company_subscriptions.mrr` where status active, ex-GST | `view-finance` or `view-subscriptions` | `customer-success/subscriptions` |
| K6 | ARR | derived | MRR × 12 | same as K5 | same |
| K7 | Net new MRR | snapshots | MRR(period end) − MRR(period start) from `company_mrr_snapshots`; shows "insufficient history" if a snapshot is missing | `view-finance` | `finance/revenue` |
| K8 | Churned MRR | `subscription_events` | MRR of subscriptions ending without renewal in window | `view-subscriptions` | subscriptions (expired) |
| K9 | Active customers | `organizations` + `company_subscriptions` | Customer organizations with at least one active subscription | `view-subscriptions` | `customer-success/customers` |
| K10 | ARPU | derived | MRR ÷ active clinics | `view-finance` | finance revenue |
| K11 | Expenses paid | `ExpenseService` | Sum of paid expenses in window | `view-expenses` | `finance/expenses` |
| K12 | Payroll paid | `PayrollService` | Sum of payslips paid in window | `view-payroll` | `people/payroll` |
| K13 | Profit | derived (definition frozen in section 7.6) | Until Phase 10: K1 ex-GST − K11 − K12. After Phase 10: the Profit and Loss report of the ledger | `view-finance` | `finance` |
| K14 | Pipeline value | `DealsQueryService` | Sum of expected ARR on open deals weighted by probability | `view-pipeline` | `crm/deals` |
| K15 | New leads | `leads` | Count created in window, scope-narrowed | `view-leads` | `crm/leads` |
| K16 | Demos held, trials started | `demos`, `trials` | Counts in window | `view-demos`, `view-trials` | demos, trials |
| K17 | Win rate | `leads` | Won ÷ (Won + Lost) closed in window | `view-crm` | deals |
| K18 | Target attainment | `SalesTargetService` | Booked ARR ÷ target | `crm.targets.view` | `crm/targets` |
| K19 | Sales cycle | `leads.stage_durations` | Median days from created to Won | `view-crm-analytics` (unreferenced: wire) | deals |
| K20 | Overdue follow-ups | `leads.next_followup_at` | Count past due, own or team | `view-leads` | `crm/my-workspace` |
| K21 | Renewals due 30, 60, 90 | `company_subscriptions.ends_at` | Count and MRR of active subscriptions ending in range | `view-renewals` | `customer-success/renewals` |
| K22 | Open tickets, overdue SLA | `company_support_tickets` | Status open, and `resolution_due_at` past | `view-support` | `support` |
| K23 | First-response time | tickets | Median of `first_responded_at − created_at` | `view-support` | support |
| K24 | CSAT | **ADD** | Average rating after resolve | `view-support` | support |
| K25 | Customers in setup, stuck | `clinic_provisioning_runs`, setup | Count in onboarding > N days | `view-onboarding` | `customer-success/setup` |
| K26 | Provisioning failures | runs | Count status failed | `view-provisioning` | `customer-success/lifecycle` |
| K27 | Headcount, on leave today | `company_employees`, leave | Counts | `view-employees` | `people/employees` |
| K28 | Pending approvals | **ADD** approvals inbox | Count by type for the viewer | by type | approvals inbox |
| K29 | Attendance rate | attendance | Present ÷ expected working days | `view-attendance` | `people/attendance` |
| K30 | Campaign delivery, reply rate | marketing | Delivered ÷ sent; replies ÷ delivered | `view-marketing` | marketing analytics |
| K31 | System health | queues, failed jobs, `backup_runs`, webhook events | Backlog vs threshold; failed count; hours since last good backup | Command Center only | system health |

### 5.3 Dashboards by role

| Dashboard | Blocks | Class |
|---|---|---|
| Command Center (Super Admin, CEO, Master Admin) | K1 to K13, K18, K21, K22, K25 to K28, K31, approvals inbox, exceptions list | REBUILD from the current dashboard |
| Sales (manager, rep) | K4, K14 to K20, my workspace | FIX |
| CRM | K14 to K20 with stage funnel and source mix | KEEP |
| Finance | K1 to K3, K5, K11 to K13, ageing of receivables, collections list, GST due | ADD |
| HR | K27, K29, leave, payroll status, hiring, document expiry | ADD |
| Support and customer success | K22 to K25, renewals, health | ADD |
| Operations | K25, K26, K31, usage near limits, provisioning | ADD |

Each KPI gets a parity test: the number on the dashboard equals the number on the drill-down page for the same period and role.

## 6. Money figures: one definition each

Every figure on any dashboard, report or export is one of the terms frozen in section 7.6. A screen that needs a new money figure adds it to `RevenueMetrics` or `MrrService`, defines it there, and adds it to that table first. After Phase 10 the same terms are produced by the ledger reports, and a parity test compares the two (section 7.7.9). The rest of the financial design is in section 7.

## 7. Financial architecture (modules 7 and 8: Phase 9 Billing and payments, Phase 10 Finance and accounting)

### 7.1 Reconciliation of the existing money stacks (decision C: first reconcile, then define one architecture)

**What exists, from the code and schema (22 December 2026)**

| Stack | Tables | Who writes | Who reads | Finding |
|---|---|---|---|---|
| A. Deal money (CRM) | `company_quotations`, `commercial_documents` (type quotation or invoice, by `lead_id`), `payments` (by lead, quotation or document) | `LeadWorkspaceService` (quotations), `PaymentRecorder` (every staff-entered payment), `OnlinePaymentService` (gateway), `PaymentService` | Deal page, quotation page, collections | The real intake. `payments` has unique `reference_key` and `idempotency_key` |
| B. Finance record | `commercial_invoices` (tax invoice, GST split), `commercial_payments` (rows of type payment, refund, credit note, void; unique receipt and document numbers; `reverses_id`) | `CommercialLedgerService` (projects stack A into B, keyed on the source record so it is idempotent), `CommercialInvoiceService` (subscription invoices and its own `recordPayment`, `recordRefund`, `recordCreditNote`), `CommercialReversalService` | Finance, GST report, Dashboard, Reports (`RevenueMetrics`, `CollectionsService`) | The receivable record. Its class comment calls it "the single financial ledger" and says Finance owns invoices, payments and the money record while CRM owns the deal, quotation and agreement |
| C. Legacy `invoices`, `invoice_items` | tables with 0 rows | No writer found in `app/`; the `Invoice` model is referenced only by `InvoiceItem` and an audit observer | none found | Dead. Archive, then drop with approval (Phase 16) |
| D. Subscription orders | `subscription_orders` | `SubscriptionOrderService` (upgrades, add-ons); payments reconciled through the ledger service | Subscription pages | Third entry path to money; must go through `PaymentRecorder` |
| E. Expenses | `company_expenses`, `company_vendors`, `company_recurring_expenses` | `ExpenseService`, `RaiseRecurringExpensesJob` | Finance, Reports | Complete for approval and payment; no vendor bill, no accounting |
| F. Payroll | `company_payroll_periods`, `company_payroll_entries`, `company_payroll_entry_lines`, `company_compensation_components`, `company_employee_compensations`; legacy `company_payrolls` | `PayrollService`, `PeopleAutomation` | People, Reports | Current tables are sound; `company_payrolls` is a legacy duplicate to retire |
| G. Clinic patient billing | `patient_billing*`, clinic payments | Clinic Portal | Clinic | Not Company revenue. Out of scope; never posted to the Company ledger |

**Problems to close**

1. Three ways a payment can enter: `PaymentRecorder` (quotation), `CommercialInvoiceService::recordPayment` (subscription invoice), `OnlinePaymentService` (gateway), plus subscription-order payments. Each must end in one routine.
2. Stack A and stack B are linked by a projection, not by one transaction, so a failure between them leaves a payment without a finance row until `finance:attribute-payments` repairs it (decision D10, not applied on production).
3. Two amount widths (`decimal(10,2)` and `decimal(15,2)`).
4. `commercial_invoices` has no customer organization column and no foreign key to the subscription.
5. Nothing posts to a ledger.

**The authoritative transaction architecture (binding for Phases 9 and 10)**

```
 CRM / Subscriptions                 Money record (authoritative)                Ledger (derived)
 -------------------                 ----------------------------                ----------------
 accepted quotation  ---contract--->  commercial_invoices (receivable)  --post-->  journal entries
 subscription term   ---billing---->  commercial_payments (payment,      --post-->  (Dr AR / Cr Deferred rev / Cr GST ...)
 gateway / staff entry --intake---->    refund, credit note, void)        --post-->
   payments (raw intake)               company_expenses (payable)        --post-->
                                       company_payroll_* (payroll)       --post-->
```

1. **One intake.** Every payment, whatever its channel, is written by `PaymentRecorder` (and every reversal by `CommercialReversalService`). `CommercialInvoiceService::recordPayment` and the subscription-order and gateway paths call it; they do not write money rows themselves. Phase 9.
2. **One transaction.** The intake row (`payments`), the finance row (`commercial_payments`) and the receivable status change commit together, so the projection step and its repair command are no longer needed for new data. Phase 9.
3. **One receivable record.** `commercial_invoices` is the tax invoice. It gets `customer_organization_id` (not null on issue) and a real foreign key to the subscription term. An issued invoice's financial content is never overwritten; `status` and `paid_at` are lifecycle projections (7.1.0).
4. **Ledger is derived, not entered.** The ledger is written only by a posting service from the records above and by manual journals made by an accountant. A business user never types a ledger entry to record sales, collections, expenses or payroll. This is what stops a disconnected duplicate system.
5. **Sub-ledger control.** Each night a job proves that the ledger control accounts equal their sources: accounts receivable equals the sum of outstanding issued invoices; accounts payable equals approved and unpaid expenses; deferred revenue equals the unrecognised remainder of issued invoices; payroll payable equals approved and unpaid payroll. A difference raises a system-health alert and blocks period close.
6. **Retire, do not delete.** `commercial_documents` stays as a read-only mirror of CRM documents; `invoices` and `company_payrolls` are archived and dropped only with written approval after the reference search in Phase 16.
7. **Clinic money is separate.** Patient billing never posts to this ledger.

### 7.1.0 Financial immutability: the single binding definition (Phase 1 final closure)

This section is the only place the rule is written. The database document, workflows, roadmap and module matrix point here and do not restate it in other words.

1. **`commercial_payments` is the immutable financial event history.** One row per money event on an invoice: receipt, refund, credit note, void, chargeback. It is the **only source for ledger posting of money events**. After insert, no financial column of a row is ever updated (amount, type, method, reference, dates, receipt or document number, reversal link, reason, recorder), and no row is ever deleted or replaced. The only permitted writes are three **link columns set once from null**: `commercial_invoice_id`, `clinic_id` and (Phase 6) `customer_organization_id`, which attach an event recorded before the invoice or customer existed. A link is never changed once set.
2. **`payments` is the payment-intake and status-projection record. It is not the ledger source and never posts.** It records the attempt, who entered it, the reference and the idempotency token, and its status. Status moves forward only: `pending` to `successful` or `failed` (intake outcomes, set by the intake service or the gateway webhook handler), and `successful` to `voided`. The `voided` status, `voided_at`, `voided_by`, `void_reason` and the release of `reference_key` are a **projection of the void event** in `commercial_payments`, written only by the reversal service inside the same transaction as the void event. `amount`, `currency`, `lead_id`, `company_quotation_id` and `transaction_id` never change once the payment is settled. A `payments` row is never deleted, whatever its status, so failed and pending attempts remain evidence.
3. **`commercial_invoices` is the receivable document.** Once issued, its financial content is never overwritten: `invoice_number`, `amount`, `tax_amount`, `taxable_amount`, `discount_amount`, `final_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `gst_rate`, `tax_type`, seller and buyer GSTIN and state, `due_date`, `issued_at`, and its links to the quotation, document and subscription. **`status` and `paid_at` are controlled lifecycle projections only**: they are derived from the money events and may be written only by the services named below. The set-once links `clinic_id` and `customer_organization_id` follow the same rule as in point 1.
4. **Corrections are new events.** A void, refund, credit note, chargeback or any other correction creates a new `commercial_payments` row (a void or chargeback also carries `reverses_id` to the receipt it cancels) and, where a document is needed, a new numbered document (credit note, replacement invoice). The original event and the original invoice stay exactly as written.
5. **No operation may delete or replace the original financial event.** "Replace" includes `updateOrCreate`, delete-then-insert, truncate and bulk update of financial columns.
6. **Every permitted update is restricted to its authorised service and covered by a test.**

| Record | Permitted update | Authorised writer only | Test that must exist (Phase 9; Phase 10 for journals) |
|---|---|---|---|
| `commercial_payments` | Set-once links (point 1) | `CommercialLedgerService` | Every financial column rejects an update; a link rejects a second change; deleting throws; no other class writes the model (architecture test) |
| `payments` | Status forward moves; void projection (point 2) | Intake: `PaymentRecorder` and the gateway webhook handler. Void projection: `CommercialReversalService` | Settled financial columns reject an update; a backward status move is refused; delete throws for every status including pending and failed; only the named classes write the model |
| `commercial_invoices` | `status`, `paid_at`; `issued_at` once at issue; set-once links | `CommercialLedgerService` (raise and settle), `CommercialReversalService` (refund, credit note, void), `CommercialInvoiceService::issueInvoice` (draft to issued) | After issue, each content column rejects an update; a repeated raise of the same invoice changes nothing but projections; a mismatch raises an error and a health alert instead of overwriting; the nightly check recomputes `status` and `paid_at` from the events and reports any drift |
| `commercial_documents` (legacy CRM mirror) | None for money types | None | Delete and update throw for money types |
| `acc_journal_entries`, `acc_journal_lines`, `acc_revenue_schedules` posted rows | None | Posting service inserts only | Update and delete throw; a correction is a reversing entry |

**Departures found in the code as built (22 December 2026), each to be removed in Phase 9 and proved by the tests above.**
- `CommercialLedgerService::generateInvoice` uses `CommercialInvoice::updateOrCreate` keyed on the quotation. A repeat call (it runs every time a payment is booked and after a void) rewrites `amount`, `tax_amount`, `final_amount`, seller and buyer GSTIN and state, GST fields and `due_date` from the **current** quotation, organization and lead values. Today this is harmless only because the quotation's terms lock once it is settled and invoiced (`CommercialTermsLockTest`); a later change to the seller's GSTIN or the lead's GSTIN or state would still be written onto an issued invoice. Target: raise once (`create` only when none exists), and on an existing invoice write only the projections.
- `receipt_number` is assigned by an update after the receipt row is created (`CommercialLedgerService`). Target: generated inside the insert.
- `attributePayments` and `recordPayment` update `commercial_invoice_id` and `clinic_id` after insert. Permitted by point 1 as set-once links, but today nothing enforces "once".
- `payments` is soft-deletable for `pending` and `failed` rows, and `Payment::updating` does not restrict `status` moves or the void columns.
- `commercial_payments` and `commercial_invoices` have no model guard; `CommercialInvoiceService::recordPayment` writes a `charge` row with no `payments` row.
- **Ledger posting of invoice issue (decided by the owner, 22 December 2026, decision J).** When an invoice is issued, an immutable `commercial_invoices` record is created, and the ledger posting for it (receivable, deferred revenue, GST output) is made **from that issued invoice**. A unique source identity on `acc_journal_entries`, `(source_type = 'commercial_invoice', source_id = the invoice id, event = 'issue')`, prevents a duplicate journal. A repeat request (a retry, a repeated job, a repeated call) finds the existing journal entry, **verifies** that it matches the invoice (taxable value, each GST component, total, date) and **returns** it; it never creates a second entry and never overwrites the first. If the check finds a difference it raises an error and a system-health alert and posts nothing. **No separate `invoice_issued` event table is created**: there is no duplicate financial-event store. The same source-identity pattern applies to every other posting (`source_type = 'commercial_payment'` with `event` set to receipt, refund, credit note, void or chargeback; `source_type = 'commercial_invoice'` with `event = 'void'` for an invoice voided before payment). `CommercialLedgerService::generateInvoice` is changed from `updateOrCreate` to **create-once** in Phase 9. This is mandatory, and a repeat call on an existing invoice never overwrites it.

**Acceptance criteria for immutability. Criteria 1 to 7 are Phase 9 acceptance; criterion 8 is Phase 10 acceptance. All must pass.
1. No financial column of a `commercial_payments` row or an issued `commercial_invoices` row can be changed by any code path, route or database user, and the tests above prove it.
2. Nothing can delete a `payments`, `commercial_payments` or `commercial_invoices` row, for any status, by model, service, route or database privilege.
3. A repeated invoice raise, a repeated webhook, a repeated void and a repeated payment leave every financial column unchanged.
4. A void, refund, credit note and chargeback each create their own new event; the original receipt and invoice rows are byte-identical before and after (a test compares them).
5. `status` and `paid_at` of every invoice equal the values recomputed from its events (nightly check, zero drift).
6. Only the named writers write each model (architecture test), and a database user without `DELETE` and with column-level `UPDATE` cannot break the rules.
7. **Create-once invoice raise (mandatory, decision J).** `generateInvoice` no longer uses `updateOrCreate`. A repeat call on an existing invoice returns it, changes nothing but the lifecycle projections, and never overwrites its content; a test calls it repeatedly after changing the quotation, the seller organization and the lead GSTIN and state, and proves the invoice row is byte-identical.
8. **Once-only invoice posting (Phase 10, same decision).** Issuing an invoice creates its immutable record; the ledger entry is posted from that record under the unique identity `(commercial_invoice, invoice id, issue)`. A repeated post request, job or call verifies and returns the existing entry and creates no second one; a mismatch between entry and invoice raises an error and an alert and posts nothing. No `invoice_issued` event table exists.

### 7.1.1 The canonical payment record (Revision 3, finding 4)

**Verified as built (22 December 2026, from `PaymentRecorder`, `Payment`, `PaymentObserver`, `CommercialLedgerService`, `CommercialReversalService`, `CommercialInvoiceService`, `OnlinePaymentService`).**

| Table | Exact role | Written by |
|---|---|---|
| `payments` | **Payment-intake and status-projection record (not the ledger source).** One row per attempt to receive money against a quotation: who entered it, the bank reference, the gateway payment id in `metadata`, and the attempt's status (`pending`, `successful`, `failed`, `voided`). Intake guards: unique `idempotency_key` and unique `reference_key`. It is the **trigger** for the finance record and never posts to the ledger. Update rules: 7.1.0 point 2 | `PaymentRecorder::record` (staff), `OnlinePaymentService` (gateway: pending row, then webhook sets it successful or failed); void projection by `CommercialReversalService` only |
| `commercial_payments` | **Immutable financial event history and the only source for ledger posting of money events.** One row per money event on an invoice: the receipt, and later a refund, credit note, void or chargeback. It carries the invoice link, receipt or document number, method, reference, reversal link (`reverses_id`, unique) and the date the money moved. No financial column is ever updated and no row is deleted (7.1.0 point 1). **Every report, every dashboard figure and (from Phase 10) every money-event ledger posting reads this table, with `commercial_invoices`** | `CommercialLedgerService::recordPayment` (receipt), `CommercialReversalService` (refund, credit note, void), `CommercialInvoiceService` (subscription charges, to be routed through `PaymentRecorder` in Phase 9) |
| `commercial_invoices` | Receivable document: financial content immutable once issued; `status` and `paid_at` are lifecycle projections only (7.1.0 point 3) | `CommercialLedgerService::generateInvoice` (raise once), `CommercialInvoiceService` (issue), `CommercialReversalService` (projections) |

**Exact 1:1 mapping rule (target, binding from Phase 9).**

1. Each `payments` row with status `successful` has **exactly one** `commercial_payments` row of type receipt, linked by `payment_id` (unique today, so the database already refuses a second).
2. A `pending` or `failed` attempt has **no** finance row.
3. Refunds, credit notes, voids and chargebacks are **additional** `commercial_payments` rows with `payment_id` null; a void and a chargeback also carry `reverses_id` pointing at the receipt they cancel. So the relation is one receipt per successful payment, then zero or more reversal events per receipt.
4. **Departures found as built:** (a) `CommercialInvoiceService::recordPayment` (subscription invoices) writes a `commercial_payments` row of type `charge` with **no** `payments` row, and its paid-total sums only `charge` rows, while the deal path writes type `deal`; (b) the type vocabulary is mixed (`deal`, `charge`, `refund`, `credit_note`, `void`). Phase 9 sends the subscription path through `PaymentRecorder` (extended to an invoice target), renames receipts to one type `receipt` through a mapping migration that keeps history, and adds a nightly check that rule 1 holds for every row.

**Atomic transaction (as built, for the staff and gateway paths).** `PaymentRecorder::record` runs inside `DB::transaction` with a row lock on the quotation. `Payment::create` fires `PaymentObserver::created` synchronously inside that transaction. The observer calls `CommercialLedgerService::recordPayment`, which creates or finds the `commercial_payments` row (`firstOrCreate` on `payment_id`), raises the invoice when the quotation is settled, assigns the receipt number, and then `DealAutopilot::advance` may win the deal. An exception in any of these rolls the payment back too, so the caller sees an error and nothing is half-recorded. The gateway path creates a pending row inside a transaction, and the webhook handler flips it to successful inside another; `PaymentObserver::updated` projects on the status change. **Two effects sit outside that guarantee:** `DealAlerts` and `SubscriptionOrderService::settle` run inside `rescue()`, so a failure there leaves the money booked and the entitlement or alert not applied.

**Failure recovery.**
- A failure inside the transaction: nothing was recorded; the user retries with the same form token and the same result is returned (`alreadyRecorded`).
- A payment saved outside a transaction or with the observer bypassed (`saveQuietly`, a raw query, a future code path) could exist without its finance row. As built, `CommercialLedgerService::recordPayment` is idempotent and `finance:attribute-payments` repairs history (decision D10, not applied on production). **Target (Phase 9):** the projection is an explicit call in `PaymentRecorder` and in the webhook handler (the observer stays as a guard that refuses a successful payment without a finance row), a nightly job compares successful `payments` with receipt rows and repairs idempotently, and any difference raises a system-health alert.
- `SubscriptionOrderService::settle` failure: a retry job re-applies it, keyed on the order and quotation, so it is applied once.

**Idempotency, by layer.**

| Layer | Key | Effect of a repeat |
|---|---|---|
| Staff entry | `payments.idempotency_key` (unique) | Same payment returned; a key reused for another bill is refused |
| Bank reference | `payments.reference_key` (unique, lower-case, successful only) | Refused: "That payment reference has already been recorded". Cleared when the payment is voided so the money can be entered correctly |
| Gateway event | gateway payment id in metadata and the webhook event table | One status change |
| Finance projection | `commercial_payments.payment_id` (unique) and `firstOrCreate` | One receipt row |
| Receipt number | `commercial_payments.receipt_number` (unique) with retry | One number per receipt |
| Reversal | `commercial_payments.reverses_id` (unique) | A receipt can be reversed once |
| Ledger posting (Phase 10) | `acc_journal_entries (source_type, source_id, event)` (unique), for example `(commercial_invoice, invoice id, issue)` or `(commercial_payment, payment id, receipt)` | One entry per event; a repeat verifies and returns the existing entry |

**Ledger posting source (decision J).** `commercial_payments` rows (receipt, refund, credit note, void, chargeback) are the only source for money-event posting. The issued, immutable `commercial_invoices` record is the source for the invoice posting; a unique source identity makes it once-only, and a repeat request verifies and returns the existing entry (7.1.0). `payments` rows never post. A voided receipt posts a reversing entry from its void row.

### 7.1.2 Enforcement: evidence of today and the build that makes 7.1.0 true (Revision 3, finding 3)

**What is true today.**

| Layer | Finding |
|---|---|
| Model `Payment` | Uses `SoftDeletes`. The `deleting` hook throws for status `successful` or `voided`, so a settled payment cannot be deleted; a `pending` or `failed` attempt can be soft-deleted (a gap: attempts are evidence too). The `updating` hook refuses a change to `amount`, `currency`, `lead_id`, `company_quotation_id` or `transaction_id` once settled. It does **not** stop a change to `status` or the void columns; `CommercialReversalService::void` edits the row (status `voided`, `voided_at`, `voided_by`, `void_reason`, `reference_key` null) as its way of recording a void |
| Models `CommercialPayment`, `CommercialInvoice` | No `SoftDeletes`, no `updating` or `deleting` guard. Nothing in the application deletes them (searched `app/`), but nothing prevents it either |
| Service `CommercialLedgerService::generateInvoice` | Uses `CommercialInvoice::updateOrCreate` keyed on the quotation: a repeat call rewrites amounts, tax, GST fields, seller and buyer GSTIN and state and `due_date` from current values. Safe today only because quotation terms lock once settled and invoiced. Receipt numbers are assigned by an update after the receipt row is created, and invoice and clinic links are updated after insert |
| Model `CommercialDocument` (legacy CRM mirror) | `SoftDeletes`; guard only on status transitions |
| Services | No `delete`, `forceDelete` or `truncate` on these tables in `Finance`, `CommercialLedgerService`, `CommercialInvoiceService`, `CommercialRenewalService`, `Payments`, `PaymentObserver` |
| Routes | The only `DELETE` route touching this area is `company/crm/quotations/{quotation}`; its action refuses when any payment or invoice exists for the quotation, even a voided one. No route deletes or edits a payment, invoice, receipt or credit note |
| Tests | `PaymentIntegrityTest` proves a settled `Payment` cannot be updated (amount) or deleted (throws `LogicException`). `QuotationDeleteGuardTest` proves a quotation with money is not deleted and its records stay. **No test was found that tries to update or delete a `commercial_payments` or `commercial_invoices` row** |
| Database | No trigger and no privilege restriction stops `UPDATE` or `DELETE` on these tables. Development: 2 payments, none soft-deleted; production unknown |

**What Phase 9 must build and prove to make 7.1.0 true (nothing is built in Phase 1).**

1. **`payments` soft-delete resolved.** Remove the `SoftDeletes` trait from `Payment` so `delete()` can no longer hide a row, then block deletion entirely: `deleting` throws for every status. The `deleted_at` column stays, unused, until a later migration retires it. **Before the change** a production count of rows with `deleted_at` not null is taken; any such row is reviewed with the owner, never purged. Failed and pending attempts are kept as evidence.
2. **Model guards that implement the 7.1.0 table.** `deleting` throws on `Payment`, `CommercialPayment`, `CommercialInvoice` and (for money types) `CommercialDocument`. `updating` checks the column list in 7.1.0: on `commercial_payments` only the three set-once links may change, once, from null; on `payments` only the forward status moves and the void projection; on `commercial_invoices` only `status`, `paid_at`, a once-only `issued_at` and the set-once links. Everything else throws, including when called from an authorised service.
3. **The void is a new event plus a projection.** The reversal service inserts the void row in `commercial_payments` and, in the same transaction, projects the void onto the `payments` row. No other code may write the projection columns. The reversal row, not the flag, is the legal record.
4. **Invoice raise is create-once (mandatory, decision J).** `generateInvoice` stops using `updateOrCreate`. If an invoice exists for the quotation, its content columns are left untouched, only the projections (`status`, `paid_at`) are written, and any difference between the quotation and the invoice content raises an error and a system-health alert instead of overwriting.
5. **Writer rule.** Only the classes named in 7.1.0 write each model; an architecture test fails if any other class creates, updates or deletes them.
6. **Route rule.** A test walks the route table and fails if any `DELETE`, `PUT` or `PATCH` route targets a payment, receipt, invoice, credit note, journal or settlement.
7. **Database rule.** The application database user has no `DELETE` privilege on the money and ledger tables, and only **column-level** `UPDATE` privileges: on `commercial_payments` the three link columns; on `payments` the status and void columns; on `commercial_invoices` `status`, `paid_at`, `issued_at` and the two links; no `UPDATE` at all on journal tables. Where the host cannot split privileges, `BEFORE UPDATE` and `BEFORE DELETE` triggers raise an error; creating triggers failed earlier under binary logging (`log_bin_trust_function_creators`, error 1419), so privileges are preferred (decision D-F7).
8. **Tests (Pest, Phases 9 and 10)** are the ones listed in the 7.1.0 table and its eight acceptance criteria, plus a MySQL test that the application user cannot delete or update a forbidden column, and ledger tests that a posted entry cannot be updated or deleted and that a correction is a reversing entry.

### 7.2 Documents, numbering and invoice lifecycle

Quotation, proforma, tax invoice, receipt, credit note, refund note, each with its own number series, for example `QT-2026-0001`, `INV-2627-00001`, `RCPT-2026-0001`. The invoice number carries a financial-year code, generated by `CompanyInvoiceNumbers` on `NumberingEngine`; the series, prefix and reset rule become settings in Phase 7 (decision G). Numbers are unique by database key, gap-free per series, generated inside the issuing transaction.

Invoice states: `draft`, `issued`, `part-paid`, `paid`, `void` (only before any payment), `credited` (after payment, through credit notes), plus derived `overdue`. **An issued invoice's financial content is immutable; `status` and `paid_at` are lifecycle projections only (7.1.0 point 3).** A correction is a credit note plus, where needed, a new invoice with a new number; the original stays readable forever.

### 7.3 GST

Prices include GST and are per month. Taxable value = price ÷ (1 + rate). Place of supply decides tax type: seller state equals buyer state gives CGST and SGST (half each), otherwise IGST. Stored on the invoice: `taxable_amount`, `gst_rate`, `tax_type`, `cgst_amount`, `sgst_amount`, `igst_amount`, seller and buyer GSTIN and state. Each component is rounded to two places; any one-paisa difference goes to the largest component. One calculator (`GstCalculationService`, finding B6). The **tax master** (Phase 7) holds rates, HSN or SAC codes and effective dates; invoices store the rate they used. The GST report equals the sum of invoice rows for the month; credit notes reduce the month they are issued in. GST on advance receipts is described in 7.7.6 and needs a chartered accountant's confirmation (decision D-A4).

### 7.4 Discounts

Applied before tax. Above the role's limit the quotation waits for `approve-discounts`; requester and approver are recorded. Limits become data (`approval_limits`, decision D-F4).

### 7.5 Payments, refunds, credit notes, reversals: nothing is overwritten or deleted

- **Payment.** Through `PaymentRecorder` only; not above the amount owed; unique bank reference and request key; receipt issued; GST handled per 7.7.6.
- **Void.** Allowed for a payment entered in error. Inserts a new void event in `commercial_payments` (`reverses_id`, unique) with a reason; the original receipt row is not touched. In the same transaction the reversal service projects the void onto the `payments` row (7.1.0 point 2) and the invoice `status` and `paid_at` are recomputed as projections. **The deal's sales outcome is untouched** (decision E); the payment status falls back and a collections flag appears on the deal.
- **Refund.** Against a paid invoice, up to the net paid, with a reason code. Because a tax invoice cannot be edited, a refund of an invoiced amount is always paired with a credit note; the refund row records the money leaving. Method: the original method, the gateway for gateway payments. A gateway refund is `pending` until the settlement confirms it.
- **Credit note.** Against one invoice, up to its remaining creditable value; reduces taxable value and GST; may be refunded or kept as customer credit (7.8.6).
- **Chargeback.** A reversal row carrying the gateway reference; raises a collections task.
- **Never:** update a financial column of a payment event or an issued invoice; delete or replace a payment, event, invoice, receipt, credit note or journal (including by `updateOrCreate` or delete-and-insert); reuse a number. The permitted exceptions are only those listed in 7.1.0.

### 7.6 Definitions used everywhere (frozen)

| Term | Definition |
|---|---|
| Booked ARR | Yearly contract value of deals won in the window, ex-GST |
| Invoiced | Taxable value of invoices issued in the window |
| Collected | Cash received in the window less refunds and voids, including GST (cash is cash). A second figure "collected ex-GST" removes the GST portion |
| Outstanding | Issued amount less net paid, as of today, including GST |
| MRR | Recorded monthly value of active subscription terms, ex-GST, stamped when the term is created |
| Recognised revenue | Invoiced taxable value spread evenly by day over the service term (posted monthly) |
| Deferred revenue | Invoiced taxable value not yet recognised (a liability) |
| Profit before Phase 10 | Collected ex-GST − paid expenses − paid payroll |
| Profit from Phase 10 | Income minus expenses on the ledger's Profit and Loss for the period (accrual) |

Until Phase 10 the dashboard states which basis it uses on screen (decision D-F1 is therefore closed: cash now, accrual after the ledger exists).

### 7.7 Double-entry accounting architecture (decision C; built in Phase 10)

**7.7.1 Principles.** Every entry balances (debits equal credits) or is refused. Posted entries are immutable; a correction is a reversing entry plus a new entry. Every line carries the source it came from. Entries are dated by business date and belong to exactly one period. Currency is INR. The ledger is derived (7.1 point 4).

**7.7.2 Structure (tables are in the database document).** Chart of accounts (`acc_accounts`, hierarchical, with type, normal balance, control flag, active flag); financial years and periods (`acc_financial_years`, `acc_periods`); journal entries and lines (`acc_journal_entries`, `acc_journal_lines`) with dimensions on each line: customer organization, vendor, employee, product line (Dental, Physio), department; posting map (`acc_posting_rules`) and source registry (unique `source_type, source_id, event`, which makes posting idempotent); revenue schedules (`acc_revenue_schedules`); bank accounts, statement lines, reconciliations; gateway settlements; manual journal approvals; period close log.

**7.7.3 Chart of accounts (starting set, to be approved by the owner's accountant, decision D-A7).** Four-digit codes; sub-accounts are added under these.

| Range | Accounts |
|---|---|
| 1000 Assets | 1000 Cash in hand; 1010 Bank, operating; 1020 Payment gateway clearing; 1100 Accounts receivable (control, sub-ledger by customer); 1110 Advances to vendors; 1120 Employee advances; 1210 GST input CGST; 1211 GST input SGST; 1212 GST input IGST; 1250 TDS receivable; 1300 Prepaid expenses; 1500 Fixed assets at cost and 1590 Accumulated depreciation (only if decision D-A3 includes fixed assets) |
| 2000 Liabilities | 2000 Accounts payable (control, sub-ledger by vendor); 2010 Employee claims payable; 2110 GST output CGST; 2111 GST output SGST; 2112 GST output IGST; 2150 GST payable or refundable (settlement); 2200 TDS payable (sub-account per section); 2210 PF payable; 2220 ESI payable; 2230 Professional tax payable; 2300 Salaries payable; 2400 Deferred revenue; 2410 Customer advances and credits; 2500 Refunds payable; 2900 Suspense (must be zero at every close) |
| 3000 Equity | 3000 Owner's capital; 3100 Retained earnings; 3200 Current year earnings (system, closed to 3100 at year end) |
| 4000 Income | 4000 Subscription revenue; 4010 Add-on revenue; 4020 Implementation and onboarding fees; 4090 Credit notes and discounts (contra income); 4900 Other income |
| 5000 Expenses | 5000 Hosting and infrastructure; 5010 Messaging (WhatsApp, mail); 5020 Payment gateway fees; 5100 Salaries; 5110 Incentives and commissions; 5120 Employer PF and ESI; 5200 Marketing; 5210 Rent; 5220 Software and tools; 5230 Professional fees; 5240 Travel; 5250 Office; 5260 Bad debts written off; 5300 Depreciation; 5900 Other. Existing `company_expenses.category` values map to these through an `acc_expense_category_map` |

**7.7.4 Posting rules (what each business event posts).** Dr is debit, Cr is credit. One line per tax component and per dimension as needed.

| Event | Source | Entry |
|---|---|---|
| Invoice issued | The issued, immutable `commercial_invoices` record; source identity `(commercial_invoice, invoice id, issue)`, once-only (decision J) | Dr 1100 AR (total); Cr 2400 Deferred revenue (taxable); Cr 2110/2111 or 2112 GST output (tax). When an advance already carried the tax, see 7.7.6 |
| Revenue recognised (monthly, by day) | `acc_revenue_schedules` | Dr 2400 Deferred revenue; Cr 4000 or 4010 Revenue |
| Payment received against an invoice | `commercial_payments` (receipt) | Dr 1010 Bank or 1020 Gateway clearing; Cr 1100 AR (example 2) |
| Advance received before any invoice | `commercial_payments` (receipt without an invoice) | Dr 1010 or 1020; Cr 2410 Customer advances (taxable); Cr GST output (example 4a). The later invoice clears 2410 without posting tax again (examples 4b, 5b) |
| Gateway settlement | settlement import | Dr 1010 Bank; Dr 5020 Gateway fees; Dr 1210 to 1212 GST input on fees; Cr 1020 Gateway clearing |
| Void of a payment | reversing `commercial_payments` row | Reversing entry of the original, dated the void date (example 9) |
| Credit note | `commercial_payments` (credit note) | Unpaid invoice: Dr 2400 Deferred revenue (unearned), Dr 4090 (earned), Dr GST output; Cr 1100 AR (example 8). Paid invoice: same debits; Cr 2410 Customer credit, not a negative receivable (examples 6a to 6c) |
| Refund | `commercial_payments` (refund) | Always paired with a credit note for an invoiced amount: Dr 2410 Customer credit; Cr 1010 Bank or 1020 Gateway clearing (example 7a) |
| Customer credit applied to a later invoice | credit application row | Dr 2410; Cr 1100 AR (example 7b) |
| Bad debt written off (approved) | write-off record | Dr 5260; Dr GST output (if reversed under law); Cr 1100 |
| Expense approved | `company_expenses` | Dr expense account (net); Dr 1210 to 1212 GST input where eligible and the vendor GSTIN is valid; Cr 2000 AP (vendor) or Cr 2010 (employee claim) |
| Expense paid | paid status | Dr 2000 or 2010; Cr 1010 Bank; if TDS applies, Cr 2200 TDS payable and the bank pays the net |
| Expense rejected after posting | reversal | Reversing entry |
| Payroll approved | `company_payroll_periods` approved | Dr 5100 Salaries (gross); Dr 5110 Incentives; Dr 5120 Employer PF and ESI; Cr 2300 Salaries payable (net); Cr 2210 PF payable (employee and employer); Cr 2220 ESI payable; Cr 2230 PT payable; Cr 2200 TDS payable (salary); Cr 1120 Employee advances (recovery) |
| Payroll paid | paid status | Dr 2300; Cr 1010 Bank |
| Statutory remittance | payment of a payable | Dr 2200/2210/2220/2230; Cr 1010 Bank |
| GST settlement (monthly) | return period close | Dr 2110 to 2112 output; Cr 1210 to 1212 input; difference to 2150; payment: Dr 2150, Cr 1010 |
| Depreciation (if in scope) | asset register | Dr 5300; Cr 1590 |
| Manual journal | accountant | Any balanced entry; reason and attachment required; approval above a limit |
| Year-end close | close routine | Dr or Cr every income and expense account to 3200; then 3200 to 3100 |

**7.7.5 Sub-ledgers.** Accounts receivable by customer organization (ageing buckets 0 to 30, 31 to 60, 61 to 90, over 90 days); accounts payable by vendor (ageing, due dates, vendor bills carried by `company_expenses` with a due date and invoice number added in Phase 10); employee claims and advances by employee. Sub-ledger totals equal their control accounts or the period cannot close.

**7.7.6 GST in the ledger.** Output GST is posted on the tax invoice. Where money is received before an invoice (advance), GST on services falls due on receipt, so the receipt posts Dr bank, Cr 2410 (taxable), Cr GST output, and the later invoice clears 2410 without posting tax twice. Input GST is claimed only on an expense with a valid vendor GSTIN, a tax amount, and an eligible category; reverse charge is a flagged expense type. The GST registers (output, input), the data for GSTR-1 (including credit notes) and the summary for GSTR-3B are reports; filing stays outside the portal in the pilot. This treatment is the common one, and **a chartered accountant must confirm it before Phase 10 build starts** (decision D-A4).

**7.7.7 Bank reconciliation.** Bank accounts are set up with an opening balance and date. A statement is imported by CSV (formats per bank are decision D-A6) into `fin_bank_statement_lines`. Matching proposes, in order: exact amount and reference to a payment or settlement; a gateway settlement batch to its payments (one to many); expense payments by reference. A person confirms or rejects. Unmatched lines go to a queue; bank charges and interest are posted as journals from the queue. A reconciliation is complete when statement closing balance equals ledger balance after reconciling items; completing it locks the lines. Cash accounts reconcile to counted cash through the same screen.

**7.7.8 Reports.** Trial balance (opening, movement, closing, as at any date); general ledger and account ledger; Profit and Loss (month, quarter, financial year, with prior-period comparison and by product line); Balance sheet; Cash flow statement (indirect method, with a bank-movement summary); AR ageing; AP ageing; GST output and input registers and return data; TDS register; bank reconciliation statement; deferred revenue waterfall. Every report states its basis, its period, the time it was run and the user; exports apply the viewer's masking.

**7.7.9 Financial year and period control.** The financial year runs 1 April to 31 March; periods are calendar months. States: open, soft-closed (only the accountant posts), hard-closed (nothing posts). Month close checklist: every bank account reconciled; payroll posted; revenue schedule posted; GST registers reconciled to the ledger; sub-ledgers equal control accounts; suspense is zero. Year close adds: depreciation (if in scope), accruals reviewed, then the year-end entry, then opening balances roll forward automatically. Reopening a closed period needs the owner, a reason, and writes a log row; nothing is deleted. Dashboards and reports must equal the ledger reports for the same period (parity tests, Phase 10), and the dashboard names its basis.

**7.7.10 Controls and roles.** New permissions (Phase 10): `view-ledger`, `post-journals`, `approve-journals`, `manage-chart-of-accounts`, `manage-bank-reconciliation`, `close-period`, `reopen-period`, `view-financial-statements`. The person who posts a manual journal cannot approve it. A nightly job re-adds every entry's lines and checks balance and sub-ledger equality. Journal rows carry actor, time and request id and are written to the hash-chained audit log.

**7.7.11 Go-live of the ledger (decision D-A5).** The ledger opens on a chosen date, ideally the start of a month or financial year, with opening balances from the authoritative records (open invoices, unrecognised portion, open payables, payroll liabilities, bank balances entered by the accountant). Earlier history is backfilled only if the owner wants it; the posting service can replay history from the source tables because posting is idempotent. This is rehearsed on a copy of the database first, never on production directly.

**7.7.12 Worked journal examples (Revision 3, finding 5). Every example balances; the totals were computed, not estimated.** One running case: a 12-month term invoice for ₹11,800 = taxable ₹10,000 + CGST ₹900 + SGST ₹900 (18%, seller and buyer in the same state). Accounts are those of 7.7.3. Amounts are rupees.

| # | Event | Dr | Cr | Total Dr = Total Cr |
|---|---|---|---|---|
| 1 | Invoice issued, no advance | 1100 AR 11,800.00 | 2400 Deferred revenue 10,000.00; 2110 GST output CGST 900.00; 2111 GST output SGST 900.00 | 11,800.00 |
| 2 | Customer pays through the gateway | 1020 Gateway clearing 11,800.00 | 1100 AR 11,800.00 | 11,800.00 |
| 3 | Gateway settles: fee 2% = 236.00, GST on fee 18% = 42.48 (21.24 + 21.24), net 11,521.52 | 1010 Bank 11,521.52; 5020 Gateway fees 236.00; 1210 GST input CGST 21.24; 1211 GST input SGST 21.24 | 1020 Gateway clearing 11,800.00 | 11,800.00 |
| 4a | **Advance received before any invoice** (GST on services falls due on receipt) | 1020 or 1010 11,800.00 | 2410 Customer advances 10,000.00; 2110 CGST 900.00; 2111 SGST 900.00 | 11,800.00 |
| 4b | **Invoice issued later and cleared by that advance** (tax already posted in 4a, so none is posted again; no receivable arises) | 2410 Customer advances 10,000.00 | 2400 Deferred revenue 10,000.00 | 10,000.00 |
| 5a | **Part advance** of ₹5,900 (taxable 5,000 + CGST 450 + SGST 450) | 1010 Bank 5,900.00 | 2410 5,000.00; 2110 450.00; 2111 450.00 | 5,900.00 |
| 5b | Invoice of ₹11,800 issued with that part advance on record (only the tax on the balance is new) | 2410 Customer advances 5,000.00; 1100 AR 5,900.00 | 2400 Deferred revenue 10,000.00; 2110 450.00; 2111 450.00 | 10,900.00 |
| 6a | **Credit note on a paid invoice, full value, nothing earned yet, kept as customer credit** | 2400 Deferred revenue 10,000.00; 2110 CGST 900.00; 2111 SGST 900.00 | 2410 Customer credit 11,800.00 | 11,800.00 |
| 6b | Credit note on a paid invoice for the **unused 9 of 12 months** after 3 months were recognised (taxable 7,500 + CGST 675 + SGST 675) | 2400 Deferred revenue 7,500.00; 2110 675.00; 2111 675.00 | 2410 Customer credit 8,850.00 | 8,850.00 |
| 6c | Credit note on the **earned** part (taxable 2,500 + CGST 225 + SGST 225) | 4090 Credit notes (contra income) 2,500.00; 2110 225.00; 2111 225.00 | 2410 Customer credit 2,950.00 | 2,950.00 |
| 7a | Refund of the customer credit in cash (6b) | 2410 Customer credit 8,850.00 | 1010 Bank 8,850.00 | 8,850.00 |
| 7b | Or the credit is applied to the customer's next invoice | 2410 Customer credit 8,850.00 | 1100 AR 8,850.00 | 8,850.00 |
| 8 | Credit note on an **unpaid** invoice, full value | 2400 Deferred revenue 10,000.00; 2110 900.00; 2111 900.00 | 1100 AR 11,800.00 | 11,800.00 |
| 9 | Void of the payment in example 2 (reversing entry, original untouched, dated the void date) | 1100 AR 11,800.00 | 1020 Gateway clearing 11,800.00 | 11,800.00 |
| 10 | Revenue recognised for month 1 of 12 | 2400 Deferred revenue 833.33 | 4000 Subscription revenue 833.33 | 833.33 |

**Rounding rule for recognition.** Months 1 to 11 each recognise 833.33; month 12 recognises the remainder, 833.37 (10,000.00 − 11 × 833.33), so a term never recognises more or less than its taxable value. The same remainder rule applies to a day-based schedule.

**Reading the credit-note rows.** A credit note never edits the invoice. On a paid invoice the receivable was already cleared by the payment, so the credit appears as a customer credit liability (2410), not as a negative receivable; it then goes back as cash (7a) or is applied to a later invoice (7b), each its own balanced entry. The earned and unearned parts are separate lines so recognised revenue is only reduced through contra income (6c), while unrecognised revenue is released from deferred revenue (6a, 6b).

### 7.8 Subscription changes, proration, credits and refunds (decision D)

These are the documented rules. Numerical defaults (day counts, limits) are set out so they can be built and tested; the owner ratifies them through decisions D-S1 to D-S7. Every rule produces new rows; none edits a past invoice or deletes a transaction.

**7.8.1 Terms and effective dates.** A subscription is a chain of **terms** (`company_subscription_terms`, ADD): plan, term length (1, 3, 6 or 12 months), start, end, price per month at sale (GST included), invoice, status. Every change is an order with an `effective_at`; entitlements change at that moment through a scheduled job; MRR is derived from the term in force on a date.

**7.8.2 Daily basis.** Value per day of a term = term taxable amount ÷ days in the term. Remaining value = value per day × remaining days. Amounts are ex-GST first; GST is added by the calculator; each invoice line is rounded to two places.

**7.8.3 Upgrade (to a higher plan, or more of a limit).** Effective immediately. Charge = new plan value per day × remaining days − old term value per day × remaining days (ex-GST), plus GST, as a new invoice of its own. The term end date does not move. Worked example, illustration only: Plan A ₹1,500 per month, Plan B ₹2,500 per month, both GST included at 18%, a 12-month term of 365 days, upgrade after 122 days (243 remaining). Taxable A = ₹1,271.19 a month, B = ₹2,118.64. Term A paid = ₹15,254.24, unused A = ₹10,155.56. B for the remaining days = ₹16,925.93. Difference = ₹6,770.37, GST ₹1,218.67, invoice ₹7,989.04.

**7.8.4 Downgrade.** Default: effective at the end of the current term; no refund and no credit; the renewal invoice uses the lower plan. Optional immediate downgrade (owner approval above the refund limit): effective at once, the unused value difference (same formula reversed) is issued as a **credit note** (₹6,770.38 plus GST ₹1,218.67 in the mirror example) and held as customer credit. A downgrade is refused while current usage exceeds the new plan's limits.

**7.8.5 Add-ons and limits.** Add: immediate, prorated to the term end, own invoice. Remove: effective at the end of the term; no refund.

**7.8.6 Customer credit.** `customer_credits` (ADD) records every credit with source (credit note, overpayment, downgrade, goodwill) and every application. Credit is applied automatically to the next invoice of the same customer, shown on the invoice as a line, and never expires. A cash refund of credit needs the refund approval. Posting: credit sits in 2410.

**7.8.7 Renewal.** The renewal invoice is raised 30 days before the term ends at the price in force on that date (price history, Phase 7); the customer is told 30, 15, 7 and 1 day before. Paid inside the grace period: the new term starts on the old end date, with no charge for grace days. Paid after grace: starts on the payment date. Plan-specific grace length (default 7 days) is a plan setting. Price lock for existing customers is decision D-S4.

**7.8.8 Cancellation.** Before go-live: the paid amount is credited in full (credit note) and refunded to the original method on request, less non-recoverable gateway fees only if the customer was told in the quotation terms. After go-live: cancellation takes effect at the end of the paid term, auto-renewal is switched off, no refund of the paid term unless the owner approves an exception above the refund limit. A cancelled-before-live clinic is suspended and its data retained per policy.

**7.8.9 Non-payment.** Reminders, then grace, then suspended (clinic read-only), then expired. Payment restores the subscription on the same day; the term is not extended for the suspended days.

**7.8.10 Refund approvals.** Refund and credit-note limits are data (`approval_limits`): up to the Finance Manager's limit one approver; above it a second approver (CEO). The requester cannot approve. Each refund states a reason code from a list. GST is reversed only through the credit note, in the month the credit note is issued.

**7.8.11 History is never overwritten.** Plan changes, price changes, term changes and status changes are stored as new rows with their effective time; reports "as at" any date read the row in force on that date.

### 7.9 Payroll: authorised deductions, approvals, history, accounting (decision F)

**7.9.1 What exists.** Salary components (`company_compensation_components`, type earning or deduction; fixed or percentage of base), employee compensation lines, payroll periods with status draft, calculated, pending approval, approved, locked, paid; entries and lines per employee; unpaid leave deducted as days × base salary ÷ days in month; incentives paid as a payslip line; separation of duties (preparer cannot approve; D11).

**7.9.2 Authorised deductions only.** A deduction exists only if it is an active component in the catalogue with a code, a basis, a legal or policy reference, and an owning approver. Nothing else can appear on a payslip; a screen cannot add a free-text deduction.

| Class | Components | Basis and evidence | Approval |
|---|---|---|---|
| Statutory | Provident fund (employee), ESI (employee), professional tax, TDS on salary | Rates, ceilings and slabs are settings with effective dates (decision D-H1a); TDS from the employee's declaration | Computed; reviewed by Finance at run approval |
| Attendance | Loss of pay for approved unpaid leave | Leave records | Computed |
| Recovery | Salary advance instalment | Advance record with schedule and employee acknowledgement | HR Manager at advance approval |
| Recovery | Excess salary paid earlier | Linked earlier payslip and explanation, employee informed | HR Manager and Finance Manager |
| Recovery | Asset loss or damage | Asset event, employee acknowledgement | HR Manager |
| Recovery | Notice-period shortfall | Offboarding record | HR Manager |
| Not offered | Fines or penalties | Not a deduction type; adding one needs the owner's written decision after legal advice | n/a |

A cap on total non-statutory recoveries per month is a setting (decision D-H3; the owner's adviser confirms the legal limit).

**7.9.3 Approval rules.** Preparer, calculator and submitter cannot approve (also Master Admin); an approver holds `approve-payroll`; payment needs `manage-payroll`; any manual adjustment line needs a reason and an approver other than its creator; an approved run is locked.

**7.9.4 History.** Payslips are immutable once the run is locked. A correction is an adjustment line in the next period, or a versioned replacement payslip that links to the original; both are visible. Compensation changes are effective-dated rows. Every state change is audited. Retention follows policy (decision D-H2).

**7.9.5 Accounting integration.** Approval and payment post as in 7.7.4. Statutory remittances clear the payables. Employee advances sit in 1120 until recovered. Payroll cost appears by department through the department dimension. The legacy `company_payrolls` table is retired in Phase 16.

## 8. Security and scalability

| Area | Present | Target |
|---|---|---|
| Authentication | Company login with throttle `company-login`, two-factor (authenticator, recovery codes) enforced by role, throttle `company-2fa`, invitation acceptance, employment-status session kill | Same; add password breach check and forced reset on role change |
| Authorization | Gates, policies, scope, `Gate::before` for Master Admin | Section 4 of the permission matrix; tests in Phase 17 |
| Tenant isolation | `OrganizationScope`, fail-closed principle, user-type boundary | Findings T1, T2; architecture test that every `marketing_*` and CRM query is scoped |
| Branch isolation | Clinic concern | Unchanged |
| Sessions | `database` driver; timeout and expired pages; remember-me ends with employment | Session list and revoke screen (Phase 15); absolute lifetime limit |
| Audit | Hash-chained log, verification command | Mutation matrix (A1), harness in Phase 2, full proof in Phase 17 |
| API protection | Throttles per route group, `RecordRequestMetrics`, signed webhooks | Per-user limiter for exports and PDF generation |
| Headers and input | `SecurityHeaders` middleware, malware scan for uploads | CSP review in Phase 17 |
| Backup and recovery | `backup:run` daily, `backup:verify` weekly, `backup_runs` | A timed restore drill in Phase 18; RPO and RTO stated only after the drill |
| Monitoring | `queue:monitor`, request metrics | Alerts to a person (automation document); system health block in Phase 3 |
| Database scaling | One MySQL database; `ReportingDatabase` can point to a replica; 350 tables | Replica for reports; partition or archive high-volume tables (`security_audit_logs`, `activities`, messages, journal lines) by month; review `leads` indexes |
| Queue scaling | `database` driver, single scheduler | Redis, per-queue worker pools, scheduler on one host |

**100,000-clinic position.** The design avoids known single points (idempotent jobs, a queue per concern, replica-ready reporting, tenant keys on rows, an append-only ledger that can be partitioned by period). **No capacity figure is claimed.** The development database holds almost no data, so nothing measured here predicts load. Phase 18 must run a load test with synthetic tenants in a separate database and report measured limits for writes per second on `commercial_payments` and journal lines, queue drain rate for `notifications`, and report times at that size. Until then the honest statement is "designed to scale, not yet demonstrated". The repository has `PerfSeedTenants` and `PerfBenchmark`; they must never run against the real database.

## 9. Missing functionality (every ADD, decision G)

Super Admin Command Center and five department dashboards; **approvals inbox**; **system health**; double-entry accounting (chart of accounts, journals, ledger, AR, AP, bank reconciliation, gateway settlements, GST registers, trial balance, Profit and Loss, balance sheet, cash flow, financial-year close); recognised and deferred revenue; vendor payables, vendor bills and TDS; **customer payment reminders** and **failed-payment recovery**; **renewal reminders to customers**; **plan price history**; **tax master**; **invoice numbering settings**; subscription terms, proration, customer credit; **ticket routing**, **escalation** and **customer ratings**; **scheduled reports** and saved reports; statutory payroll components and authorised deduction catalogue; **employee offboarding**; sessions screen; data retention and export; duplicate review queue; go-live evidence and onboarding cancellation; data-migration tooling; explicit product table; four-status sale model. Each is assigned to a module, a screen, a workflow and a phase in the module matrix, screen inventory, workflows and roadmap.

## 10. Architecture risks

| # | Risk | Severity | Response |
|---|---|---|---|
| R1 | Shared tree: about 650 Clinic entries remain uncommitted beside the Company work, which is now committed alone (`e73fdb8`; manifest in `docs/audit/company-portal-git-and-migration-safety-2026-12-22.md`) | Medium | Clinic sessions commit their own work; Company phases touch Company paths only |
| R2 | No ledger; "profit" is a cash figure | High | Section 7.7, Phase 10 |
| R3 | Several entry paths to money; ambiguous `organization_id` | High | Section 7.1, Phase 9; findings T1 and T4 |
| R4 | Live providers never exercised | High for launch | Smoke tests in Phase 14 and 18 |
| R5 | `database` queue, cache and sessions at fleet scale | Medium | Redis in Phase 16 |
| R6 | Audit coverage of mutations unproven | Medium | Harness Phase 2, proof Phase 17 |
| R7 | Mixed money column widths | Medium | Phase 9 |
| R8 | Time conversion (D2a) and payment repair (D10) pending on production | High at deployment | Owner approval and rehearsal |
| R9 | 29 form requests; validation inline | Low | Per module |
| R10 | Accounting built on a wrong GST or chart assumption | High | Accountant confirms 7.7.3 and 7.7.6 before build (D-A4, D-A7) |
| R11 | 11 pending migrations, two Company (7 and 8), nine Clinic (three uncommitted); 14 untracked Clinic migration files, 11 of them already applied on the development database; the Company permission `manage-support-targets` does not exist on the development database until migration 7 runs | Medium | Rehearsed on a copy; **D-G2 must be resolved before any Phase 2 code starts** |
| R12 | Money records do not yet meet the definition in 7.1.0: `payments` is soft-deletable for pending and failed rows and its status and void columns are edited without a guard; `commercial_payments` and `commercial_invoices` have no model guard, no test and no database restriction; `generateInvoice` can overwrite an issued invoice's content through `updateOrCreate` | High | Sections 7.1.0 and 7.1.2; built and proved in Phase 9 |
| R13 | `payments` to `commercial_payments` mapping is not 1:1 for subscription charges; projection depends on an observer | High | Section 7.1.1; Phase 9 |
| R14 | Shared WhatsApp number: the single-clinic fallback has no time window; unresolved replies have no quarantine queue or retention | High | Integration document section 4.1; Phase 14 |

## 11. Cross-check and closure checklist

**11.1 Traceability.** Every module appears in each document. A cell shows where.

| # | Module | Module matrix | Screens | Workflows | Database | Permissions | Automation | Integration | Phase |
|---|---|---|---|---|---|---|---|---|---|
| 1 | Command Center | 1 | Module 1 and 2 | W10 | `approval_requests`, health sources | section 4 dashboard | system-health alert | monitoring | 3 |
| 2 | Role dashboards | 2 | Module 1 and 2 | W10 | KPI sources | section 3 role model | cadence, digests | none | 4 |
| 3 | CRM and sales | 3 | Module 3 | W1, W11 (deal status) | lead and CRM tables | CRM rows | lead jobs | marketing handoff | 5 |
| 4 | Organizations | 4 | Module 4 | W2, W11 | `organizations`, state history | customers rows | snapshots | clinic link | 6 |
| 5 | Products and plans | 5 | Modules 5 and 6 | W12 (price history) | plans, price history, tax, numbering | plans rows | none | product link | 7 |
| 6 | Subscriptions | 6 | Modules 5 and 6 | W3, W13 | terms, credits, orders | subscriptions rows | renewal reminders | entitlements | 8 |
| 7 | Billing and payments | 7 | Modules 7 and 8 | W4 | invoices, payments, dunning | payments rows | reminders, recovery | gateway | 9 |
| 8 | Finance and accounting | 8 | Modules 7 and 8 | W5 | `acc_*`, `fin_*` | ledger permissions | nightly control job | gateway settlements, bank | 10 |
| 9 | Employees and HR | 9 | Module 9 | W8, W9, W14 (offboarding), W15 (payroll) | payroll, exits | payroll rows | HR reminders | none | 11 |
| 10 | Support and customer success | 10 | Module 10 and 11 | W6 | tickets, escalation, rating | support rows | escalation, rating | WhatsApp, email | 12 |
| 11 | Deployment and onboarding | 11 | Module 10 and 11 | W2 | runs, go-live evidence | onboarding rows | provisioning alert | Clinic Portal | 13 |
| 12 | Marketing and communication | 12 | Modules 12 and 13 | W7 | marketing tables | marketing rows | campaign jobs | WhatsApp isolation, email, Instagram | 14 |
| 13 | Reports and analytics | 13 | Modules 12 and 13 | W16 (scheduled reports) | `report_schedules` | report sections | scheduled delivery | email | 15 |
| 14 | Settings and security | 14 | Module 14 | W17 (system health) | audit, sessions | sections 2 and 9 | monitoring | all | 15 and 17 |

**11.2 Checklist.**
1. All nine documents exist, are revision 3 and cite evidence.
2. The 14 modules are in the module matrix with existing and missing items and classes.
3. Every screen found is in the screen inventory section 3; screens to add are listed with phases.
4. Workflows W1 to W17 show happy path, exceptions and failures.
5. Every table named as existing was found in the schema; every proposed table is marked ADD.
6. Permissions listed were read from the database; new permissions are marked ADD.
7. Each KPI has source, formula, access and drill-down.
8. Automation has idempotency, retry, duplicate and monitoring rules.
9. Company and Clinic WhatsApp isolation is stated with controls and tests.
10. Roadmap uses the approved Phase 0 to 18 numbering; every phase has scope, dependencies, deliverables, tests, acceptance, exit.
11. Open decisions are numbered (section 12).
12. No application code, production data or production schema was changed in Phase 1; the development database was dumped and a disposable copy was migrated and dropped.
13. Table counts reconcile: 350 base tables = 149 in the Company-domain catalogue + 201 others (database document section 0).
14. Every journal example balances (7.7.12); financial immutability is defined once (7.1.0), the payment roles once (7.1.1), and every other document refers to those sections.
15. The Won trigger has one wording (section 3, workflows W1 and W11, module matrix, screens).
16. `manage-support-targets` reconciles across permission matrix, role catalogue, migration 7, route, gate and tests (permission matrix section 11).
17. D-G2 is a prerequisite for any Phase 2 code (roadmap section 1, condition b; decision register).
18. All phase numbers are the approved Phase 0 to 18.
19. The two review reports (`docs/audit/company-portal-phase-1-revision-3-submission-2026-12-22.md` and `docs/audit/company-portal-git-and-migration-safety-2026-12-22.md`) agree with these documents on commits, counts, migrations, decisions and phase numbers (submission section 7).

## 12. Decision register

**12.1 Decided by the owner in the Phase 1 review (22 December 2026)**

| Ref | Decision | Where applied |
|---|---|---|
| A | One centralized navy, teal and slate design system; no module colour themes | Section 3; roadmap Phase 2; screen contract C9 |
| B | Original 18-phase roadmap numbering (Phase 0 audit to Phase 18 launch) | Roadmap; every phase reference |
| C | Complete double-entry architecture, built on one reconciled financial transaction architecture, not a duplicate system | Sections 7.1, 7.7; database document; workflows W5; roadmap Phases 9 and 10 |
| D | Proration, upgrades, downgrades, credits, refunds, credit notes and effective dates documented; no overwriting of invoices, no deletion of transactions | Section 7.8; workflows W3 and W4 |
| E | A voided payment never turns a Won deal into Lost; four separate statuses | Section 3; workflows W1 and W11 |
| F | Authorised, documented payroll deductions only; approval, history, accounting | Section 7.9; workflow W15 |
| G | All missing features added everywhere | Sections 9; module matrix; screens; workflows; roadmap |
| H | Isolate Company and Clinic changes; no mixed commit; inspect, back up and rehearse the 11 migrations; production untouched | Git and migration safety report. Done: Company set committed alone as `e73fdb8` after passing the whole Company suite in isolation (2,660 tests); Clinic work untouched; 11 migrations rehearsed on a copy |
| I | Update and cross-check all nine documents; report unresolved decisions | This section |
| J | Invoice ledger posting: issuing an invoice creates an immutable `commercial_invoices` record; the ledger entry is posted from that issued invoice; a unique source identity stops duplicates; a repeat request verifies and returns the existing entry; no `invoice_issued` event table; `generateInvoice` becomes create-once in Phase 9 | Section 7.1.0 (decision paragraph, criteria 7 and 8), 7.1.1 idempotency table, 7.1.2 item 4, 7.7.4; roadmap Phases 9 and 10; submission section 5 |

Earlier owner decisions D1, D4, D11, D12, D13, D14, D17, D18 remain as in `docs/handover/company-portal-open-decisions.md`. Closed by the above: D-U1, D-R1, D-A1, D-F1, D-B1, D-H1 (statutory payroll is in scope; settings below).

**12.2 Unresolved decisions (all still open; nothing here was decided by the assistant)**

| ID | Decision | Default proposed in this blueprint | Needed by |
|---|---|---|---|
| D-A3 | Fixed assets and depreciation in scope? | Out of scope for pilot; account 1500 reserved | Phase 10 start |
| D-A4 | GST treatment of advance receipts, reverse charge, ITC eligibility | As 7.7.6; accountant to confirm | Phase 10 start |
| D-A5 | Ledger go-live date and history backfill depth | Start of a month; opening balances only | Phase 10 |
| D-A6 | Bank statement formats and banks | CSV per bank, added one bank at a time | Phase 10 |
| D-A7 | Chart of accounts approval by the owner's accountant | Starting set in 7.7.3 | Phase 10 start |
| D-A2 | Vendor payables ageing and TDS depth | Payables yes; TDS sections configurable | Phase 10 |
| D-S1 | When a term starts (payment date or a later agreed date) | As built: on activation | Phase 8 |
| D-S2 | Immediate downgrade with credit, or next term only | Next term; credit only with approval | Phase 8 |
| D-S3 | Refund of the paid term after go-live | No refund; approved exceptions only | Phase 8 |
| D-S4 | Price lock for existing customers at renewal | Price in force at renewal | Phase 8 |
| D-S5 | Grace days | 7, a plan setting | Phase 8 |
| D-S6 | Refund and credit-note limits and second approver | Finance Manager up to a limit, CEO above | Phase 9 |
| D-S7 | Refund policy under consumer and contract law | Owner's adviser reviews 7.8.8 | Phase 8 |
| D-F4 | Discount limits per role | Table, set by the owner | Phase 7 |
| D-F5 | Expense payer must differ from approver above a limit | Yes | Phase 10 |
| D-F6 | Second approver for large refunds | Yes (same as D-S6) | Phase 9 |
| D-B2 | Credit note: refund, customer credit, or both | Both, owner chooses per case | Phase 9 |
| D-H1a | PF, ESI, professional tax applicability, rates and ceilings | Settings with effective dates; owner and adviser supply them | Phase 11 |
| D-H2 | Payroll record retention period | Owner's policy | Phase 11 |
| D-H3 | Cap on non-statutory recoveries per month | Configurable, legal limit confirmed by adviser | Phase 11 |
| D-C1 | Contacts: merge `contacts` into `marketing_contacts` | Merge | Phase 5 |
| D-C3 | Support hours and escalation owners | Owner states | Phase 12 |
| D-O1 | Who marks go-live and what evidence is required | Implementation owner; training and data checklist | Phase 13 |
| D-I1 | Shared clinic WhatsApp number: confirm the inbound rule in integration section 4.1 (reply context first, single clinic inside a time window, otherwise quarantine and ask for a clinic code) | As written | Phase 14 start |
| D-I2 | Retention of quarantined inbound messages and who may see them | 30 days, then purge; only a named Company operations role | Phase 14 |
| D-F7 | How 7.1.0 is enforced in the database: revoke `DELETE` and give only column-level `UPDATE` privileges to the application user, or use triggers | Column-level privileges; triggers only if the host cannot split them | Phase 9 start |
| D-B3 | Archive policy for failed and pending payment attempts, which are never deleted | Keep in place; move to a read-only archive table after 24 months | Phase 9 |
| D-P1 | Department scoping of Company data | Not needed unless asked | Phase 15 |
| D-G2 | When to apply the 11 pending migrations to the development database | Company ones (7 and 8) first, with a fresh backup; Clinic ones when the Clinic sessions have committed their code | **Prerequisite: must be resolved before any Phase 2 code starts** |
| D-M1 | Remove `ExecutiveDashboardService` after re-pointing its two tests | Yes, in Phase 16 | Phase 16 |
| D2a, D3, D5 to D10, D6a, D15, D16 | Carried from the 9 December list (`company-portal-open-decisions.md`), each with the phase that needs it: D2a time cut-over, Phase 18; D3 incentive amount paid, Phase 11; D5 customer reminder rules, Phase 8; D6a legacy role mapping, Phase 15; D7 lead and customer matching rules, Phase 5; D8 unique keys on invoices and subscriptions (count first), Phase 8; D9 TypeScript errors in `ovs/`, Phase 16; D10 production payment repair and migration, Phase 18; D15 role namespace, Phase 15; D16 campaign needs a connected number, Phase 14 | As recorded there | Phase named in each item |

## 13. Phase 1 acceptance status

**Ready for final owner review; not closed.** Revision 3 and the final closure round correct the ten findings of the final architecture review (correction manifest, consistency checklist, Phase 0 closure evidence and the owner-decision schedule are in `docs/audit/company-portal-phase-1-revision-3-submission-2026-12-22.md`). All nine documents are cross-checked (section 11). Phase 1 closes when the owner reviews Revision 3 and records acceptance. Decision D-G2 is a prerequisite for the first line of Phase 2 code; the other open decisions each name the phase where they are needed (12.2). Phase 2 must not start before formal closure.
