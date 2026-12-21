# Company Portal: business workflows

Phase 1 blueprint, revision 3, 22 December 2026.

Each workflow shows the **happy path as built**, the **target path**, and the **exceptions** (reversals, cancellations, failures). Steps marked **ADD** do not exist. State names follow the code where it exists. Decisions are listed as `D-xx` in the master blueprint, section 12; earlier owner decisions keep their number (D1 to D18 in `docs/handover/company-portal-open-decisions.md`).

## W1. CRM: lead to conversion

| Step | Built today | Target | Owner of the step |
|---|---|---|---|
| Capture | Manual create (`create leads`), import (`ProcessLeadImportJob`), Marketing handoff from a WhatsApp conversation (D18), public enquiry | Same. Add website form capture with source tag | Rep, Marketing |
| Duplicate check | Phone, email, GSTIN check on create; ambiguous matches are not merged | Add a "possible duplicate" queue (D7) | Rep, Manager |
| Assign | `LeadAssignmentService`, teams; unassigned SLA job (`CheckUnassignedLeadSlaJob`) | Same | System, Manager |
| Contact and qualify | Call log, email thread, score, next best action | Qualification checklist that must be complete before a demo can be booked (ADD) | Rep |
| Demo | `DemoController`; online demo needs a join link; customer and rep reminders; feedback and rating | Same | Rep |
| Trial | Start, usage snapshots, health, reminders, extension with approval | Same | Rep, Manager |
| Quotation | Versioned quotation, GST split, discount, internal approval, send, client-open tracking, proforma | Discount limit per role (D-F4) | Rep, Manager |
| Negotiation | New version of the quotation; chase job nudges unanswered quotes after 10:00 daily | Same | Rep |
| Payment | A part payment, advance or full payment is recorded against the quotation; each becomes a `payments` row and, in the same transaction, one receipt row in `commercial_payments` (master blueprint 7.1.1) | Same, through `PaymentRecorder` only (one intake path, Phase 9) | Finance, Rep |
| Conversion (Won) | **Exact rule:** the deal has a quotation in status Approved that is settled in full, meaning successful payments minus refunds are at least the grand total minus ₹0.01. It is applied automatically when a payment becomes successful, and queues clinic provisioning. A part payment or advance never wins the deal | Same rule. A later void never changes the sales outcome: the deal stays Won, the payment status falls back and a collections flag appears (decision E, W11) | System |

**Exceptions**
- **Lost:** reason mandatory; win-back date schedules `ProcessDueWinBacksJob`. Reopen needs a reason.
- **Quotation expires:** `ExpireOverdueQuotationsJob` at 00:30.
- **Duplicate lead found after creation:** merge through `LeadMergeService`; both records and the activity are kept.
- **Discount above limit:** quotation waits for `approve-discounts`; a rejected request returns to draft with the reason.
- **Trial extension on a Won deal:** refused (cannot cut a paid term short).
- **Cold lead:** `TidyColdLeadsJob` moves it out of the active board; nothing is deleted.

## W2. Customer: conversion to go-live

```
Won deal -> provisioning run (queued) -> organization + clinic + branch created
 -> owner invited (WhatsApp link) -> owner sets password -> setup checklist
 -> branch/staff setup by clinic or by Company staff -> go-live marked -> live
```

| Step | Built | Notes |
|---|---|---|
| Queue run | `ProvisionClinicFromDeal`, run key `lead:{id}`; unique `idempotency_key` | A second win cannot start a second run |
| Stages | `CustomerProvisioningEngine` records `completed_stages`, `current_stage`, `attempts`, `last_error` | Failed runs stay visible in `ProvisioningWorkspace` |
| Owner invite | `ClinicOwnerInvitation`; expires via `ExpireOwnerInvitationsJob`; resend on the account page | Link is WhatsApp-only; no email fallback (gap) |
| Checklist | `SetupController`, onboarding steps, `cs:snapshots:refresh --open-setups` hourly | |
| Go-live | Staff marks it on the account | ADD: require named evidence (training done, data loaded, owner confirmed) |

**Exceptions**
- **Run fails:** stays failed with the last error; staff may retry; after cancel, "Start clinic setup again" creates a replacement run with a new key (D17).
- **Void after provisioning:** blocked when this deal's run built the clinic; renewals allowed (D4).
- **No owner phone or email:** run stops before inviting; nobody is messaged.
- **Owner never accepts:** invitation expires; the account stays in setup and appears on the setup page.
- **Customer cancels before go-live:** ADD a cancel-onboarding action that suspends the clinic, closes the subscription and issues a credit note for unused paid term.

## W3. Subscription lifecycle

```
Plan chosen -> quotation -> payment -> subscription active (term 1/3/6/12 months)
 -> usage and limits -> renewal reminders -> renewal quotation -> payment -> next term
 -> or: change plan / add-on -> or: grace -> expired -> or: cancelled
```

| Step | Built | Gap |
|---|---|---|
| Activation | Created on payment in full; access equals the paid term | |
| Prices | Per month, GST included; whole term paid up front | |
| Renewal | `subscriptions:sync-lifecycle` daily 01:45 raises a renewal quotation and reminds; `bill-renewals`, `bulk-renew` | Reminders reach internal users only (D5); customer reminders at 30, 15, 7 and 1 day and on expiry are ADD in Phase 8 |
| Upgrade or downgrade | `change-plan` order; add-ons through `subscription_orders` | Rules are written in blueprint section 7.8 (daily proration, effective dates); built in Phase 8 |
| Grace | `grace_ends_at`, shown on the calendar | Grace length per plan is not a setting |
| Cancel | `cancel` action with `canceled_at` | Refund and credit-note rules in blueprint 7.8.8 and 7.8.10; default no refund after go-live (D-S3) |
| Expiry | `expire()` inside `SubscriptionLifecycleService` | Clinic access after expiry is read-only or blocked: confirm with `EnforceSubscriptionWindow` in Phase 8 |

**Exceptions:** payment voided after activation (the payment status falls back and the non-payment rules apply: reminder, grace, suspended; the term and the invoice are never edited); duplicate payment (refused by reference key); failed online payment (see W4); downgrade below current usage (blocked by `CheckLicenseLimit`, message explains which limit).

## W4. Billing: invoice to payment

| Step | Built | Target |
|---|---|---|
| Document | Quotation then proforma then tax invoice (`commercial_invoices`, unique number per invoice and per document) | Same. Invoice states: draft, issued, part-paid, paid, void, credited (lifecycle in master blueprint section 7.2) |
| Payment | `PaymentRecorder`: row lock on the bill, unique `reference_key`, `idempotency_key`, unique receipt and document numbers | Same |
| Online payment | `OnlinePaymentService`, Razorpay gateway, webhook controller | Prove the webhook on a real signature in staging |
| Receipt | Receipt number and PDF per payment | |
| Void | `CommercialReversalService`; creates a reversing row (`reverses_id` unique), original kept | |
| Refund and credit note | Routes `invoices/{invoice}/refunds`, `credit-notes`; credit-note PDF | Credit note must reduce taxable value and GST in the GST report (verify in Phase 9) |

**Atomicity and recovery.** A payment, its receipt row and any invoice it completes commit together or not at all; a failure shows the user an error and a retry with the same form token returns the same result. Money that is booked but whose entitlement could not be applied is retried by a job. A nightly check proves every successful payment has exactly one receipt row (master blueprint 7.1.1). Financial events and issued invoices follow the single definition in master blueprint 7.1.0: nothing is deleted or replaced, only the named lifecycle projections and set-once links change, through their authorised services, and corrections (void, refund, credit note, chargeback) are new events.

**Failed operations:** duplicate reference refused; overpayment refused with the amount still owed; a gateway callback arriving twice is recorded once; a payment on a voided invoice is refused. ADD (Phase 9): customer payment reminders and failed-payment recovery (reminder rules, a fresh pay link once, a collections task after 48 hours, escalation after 7 days), and a chargeback case. Nothing in these flows edits or deletes an issued invoice or a recorded payment.

## W5. Finance and accounting: money in to financial statements

```
Invoice issued ---> payment received ---> gateway settlement ---> bank statement ---> reconciliation
Expense / vendor bill approved ---> paid ---> bank statement ---> reconciliation
Payroll approved ---> paid ---> statutory remittance
   every step above posts one balanced journal entry (derived, not typed) ---> ledger ---> trial balance ---> statements ---> period close
```

| Step | Built today | Target (blueprint section 7) | Phase |
|---|---|---|---|
| Revenue figures | `RevenueMetrics`: booked ARR, invoiced, collected, outstanding | Same definitions; add recognised and deferred revenue from revenue schedules | 10 |
| Receivable | `commercial_invoices` with GST split; payments in `commercial_payments` | One intake path and one transaction; customer organization on the invoice | 9 |
| Expenses | submit, approve, pay, reject (migration pending on development); vendors; recurring | Add vendor bill fields (invoice number, date, due date, GSTIN, tax) and payables ageing | 10 |
| Payroll | run, calculate, approve, pay; separation of duties | Posts to the ledger; statutory payables | 11 |
| Posting | None | `FinancialPostingService`: one idempotent entry per business event, keyed on source; an invoice posts once from the issued, immutable invoice and a repeat request verifies and returns the existing entry (decision J) | 10 |
| Bank and gateway reconciliation | None | Statement import, matching, unmatched queue, reconciliation statement, lock | 10 |
| GST | Report from invoices | Output and input registers, return data, ledger parity | 10 |
| Manual journals | None | Accountant posts with reason and attachment; second person approves above a limit | 10 |
| Statements | Net figure on dashboard | Trial balance, Profit and Loss, Balance sheet, Cash flow, ageing | 10 |
| Period and year close | None | Monthly checklist, soft and hard close, year-end entry, opening balances roll forward | 10 |

Every posting above is shown as a balanced journal in master blueprint 7.7.12 (invoice, payment, settlement, advance and its clearing, credit notes on paid and unpaid invoices, customer credit refund and application, void, revenue recognition).

**Exceptions and failures**
- Expense rejected before posting: no entry. Rejected after posting: reversing entry and the reason kept.
- Paid expense found wrong: reversing entry and a new entry; never an edit.
- Payroll error after payment: adjustment line in the next run, or a versioned payslip; reversing journal for the difference.
- Posting fails (for example an unmapped expense category): the source record is flagged "not posted", a system-health alert fires, and the period cannot close until it is fixed; the source is not blocked.
- Posting repeated by a retry: refused by the unique source key; nothing doubles.
- Ledger and sub-ledger disagree: the nightly control job alerts; close is blocked.
- Bank line matches nothing: stays in the unmatched queue; never auto-posted to a revenue or expense account.
- Posting into a closed period: refused; the correction goes to the open period with a reference.
- Reopening a closed period: owner only, reason required, logged.

## W6. Support: ticket to feedback

| Step | Built | Gap |
|---|---|---|
| Create | Staff, clinic-raised (`ClinicSupportTickets`), email in (ADD) | Channel field exists |
| SLA | `company_support_sla_targets`; first-response and resolution due times stored | |
| Assign | Manual | ADD (Phase 12): routing rules by category, product and load; unassigned tickets alert the support manager |
| Investigate | Replies and internal notes (`is_internal` events) | |
| Escalate | None (the service states there is no escalation) | ADD (Phase 12): when first response or resolution is overdue, notify the manager and raise priority (level 1); second level to the owner (level 2); each level fires once |
| Resolve and close | `resolved_at`, `closed_at`, note | |
| Feedback | None | ADD (Phase 12): one-tap rating (1 to 5) sent through WhatsApp after resolve, stored once; a score below 3 alerts the manager and offers reopen |

**Exceptions:** customer replies after close (reopens within 7 days, else new ticket linked to the old); ticket raised for the wrong organization (move with audit); duplicate tickets (merge).

## W7. Marketing to CRM handoff

Contact imported or captured, suppression and opt-in check, audience, campaign or automation, message sent, reply lands in the inbox, staff creates or links a lead from the visible conversation (D18). Exceptions: contact opts out (suppressed everywhere, logged); template not approved (campaign cannot start); provider rate limit (job released with retry delay); webhook signature invalid (refused, logged).

## W8. HR: hire to payroll

Opening, candidate, hired, "Add as employee", invitation, documents and checklist, compensation, attendance and leave, payroll (W15), payslip, offboarding (W14). Exceptions: invitation expires; leave cancelled after payroll (adjustment); employee exits (ADD offboarding: access removed, assets returned, final pay, documents).

## W9. Expense claim by an employee

Claim in My Space, manager with `approve-expenses` decides, Finance pays, payslip or bank reference recorded. Rejected claim returns with a reason.

## W10. Approvals (cross-cutting)

| Approval | Authority today | Separation rule |
|---|---|---|
| Discount over limit | `approve-discounts` (`crm.quotations.approve`) | Requester cannot approve own request (verify) |
| Trial extension | `approve-trial-extensions` | |
| Expense | `approve-expenses` | Submitter cannot approve own claim (check present in `ExpenseService`; payer rule is D-F5) |
| Leave | `approve-leave` | |
| Payroll | `approve-payroll` | Preparer cannot approve, Master Admin included (D11) |
| Refund | `manage-refunds` | Add second approver above an amount (D-F6) |
| Role change | `roles.manage` | Audit entry mandatory |

"Verify" means the rule is expected but was not proven in this phase; Phases 9, 10 and 11 must test it.

**Approvals inbox (Phase 3).** One screen lists every request waiting for the signed-in person, by type, with age, requester, amount and a decision button that calls the existing approval action (the inbox never decides on its own). Types: discount, trial extension, expense, leave, payroll run, refund and credit note above limit, manual journal, period reopen, bad-debt write-off, non-statutory payroll recovery, plan price change, role change. A person never sees a request they may not decide, never decides their own, and every decision is audited with a reason. Counts feed KPI K28 and the Command Center.

## W11. Sale status model (decision E)

A deal carries four statuses that change independently (blueprint section 3).

| Event | Sales outcome | Payment status | Contract status | Subscription status |
|---|---|---|---|---|
| Deal created through to quotation sent | open | unbilled | draft, sent | none |
| Customer accepts quotation (quotation status Approved) | open | unbilled or invoiced | accepted | pending |
| **Approved quotation settled in full** (net successful payments at least the grand total minus ₹0.01; also fires from a gateway webhook) | **won** | paid | active | active (after provisioning) |
| Part payment or advance recorded | open (stage may become Payment received) | part-paid | accepted | pending |
| Payment voided | **unchanged (stays won)** | falls back to part-paid or unbilled; collections flag | unchanged | follows non-payment rules (reminder, grace, suspended) |
| Refund or credit note | unchanged | refunded or credited | unchanged unless terminated | unchanged unless cancelled |
| Contract terminated | unchanged | per credit note | terminated | cancelled at term end |
| Deal lost | **lost** (person, reason) | n/a | draft or expired | none |
| Reopened after lost | open | | | |

Rules: only a person can set `lost`; no financial event sets it; `won` has the single trigger written in W1 and in master blueprint section 3; the history table keeps every transition with actor and time.

## W12. Price history, tax master and numbering (Phase 7)

1. An owner or `manage-packages` user changes a plan price on a future effective date; the old price row is closed, never edited.
2. A quotation, invoice or renewal reads the price in force on the document date and stores it on the document.
3. Tax rates and HSN or SAC codes live in the tax master with effective dates; an invoice stores the rate it used.
4. Numbering series (prefix, financial-year code, padding, reset rule) are settings; issuing a number locks the series row, so numbers are gap-free and unique; a used number is never reused or edited.
Exceptions: a price change that would alter an issued invoice is refused; a series change takes effect on the next number only; a duplicate number is blocked by the database key.

## W13. Subscription change with proration (Phase 8)

Choose change (upgrade, downgrade, add-on, remove add-on, cancel); the screen shows the effective date, the daily calculation, the amount, GST and the resulting term; the user confirms; the system creates an order with `effective_at`, a new invoice or credit note, and, for an upgrade, applies the entitlements at once. Exceptions: usage above the new limits blocks a downgrade; payment fails (the order stays pending, entitlements do not change); the same request sent twice creates one order (idempotency key); a credit larger than the next invoice carries forward as customer credit. Nothing edits an earlier invoice (blueprint 7.8).

## W14. Employee offboarding (Phase 11)

Resignation or termination recorded with a last working day; checklist opens: handover of deals and tickets (reassignment), return of assets (`company_assets`), access removal on the last day (sessions ended, role removed, two-factor reset), final attendance and leave settlement, notice-period shortfall or advance recovery as authorised deductions, final payslip, documents issued, exit interview note. Exceptions: assets not returned (recovery needs HR approval and the employee's acknowledgement); open approvals reassigned before access ends; rehire reopens the earlier record.

## W15. Payroll with authorised deductions (Phase 11)

Open period; calculate from compensation lines, attendance and approved leave; statutory deductions from effective-dated settings; recoveries from approved advance, asset or excess-pay records; incentives as lines; submit; a different user with `approve-payroll` approves; run locks; payment recorded with reference; payslips released; journal posted (blueprint 7.7.4). Exceptions: manual adjustment without reason or second approver is refused; a deduction not in the catalogue is impossible; correction after lock goes to the next period or a versioned payslip.

## W16. Scheduled reports (Phase 15)

A user with the report's permission saves a report with filters and a schedule (daily, weekly, monthly), recipients and format; the job renders the report as the recipient's role would see it (masking applied), stores a delivery row, and sends a signed link by email. Exceptions: a recipient who loses the permission stops receiving it; a failed send retries with backoff then alerts the owner of the schedule; the same period is never sent twice (unique schedule and period key).

## W17. System health (Phase 3, alerts live in Phase 18)

Sources: queue backlog per queue against its threshold, failed jobs, hours since the last good backup, webhook rejections, provisioning failures, unposted source records, ledger control differences. The Command Center shows each as ok, warning or failing with a link to its detail; the owner is alerted when a failure persists for ten minutes. Exceptions: a health check that itself fails shows "unknown", never "ok".
