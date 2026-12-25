# Approval limits and maker-checker — schema and implementation design

Prepared 24 Dec 2026 for Phase 4 (defect R8). **Nothing in this document has been run.** The schema is in `docs/audit/phase-4-pending-migrations/2026_12_25_100000_create_approval_limit_and_maker_checker_tables.php`, outside `database/migrations`, and moves there only after the owner approves it and it has been rehearsed on a restored copy. A test (`PendingMigrationsRehearsalTest`) applies and reverses that file against a throwaway in-memory database only, to prove it is valid.

## 1. What exists today, and what is missing

Today the permission is the whole authority: whoever holds `approve-expenses` may approve an expense of any amount, `approve-discounts` any discount, and so on. What already holds, for everyone including the Master Admin:

- a payroll run is approved by someone other than the person who prepared it;
- an expense is not approved by the person who raised it (the single exception is the Master Admin when nobody else holds `approve-expenses`, `ExpenseService::maySelfApprove`);
- every decision is written to the audit chain in the same transaction.

Missing: an amount a role may approve, a second approver above a threshold, a record of which limit applied to a decision, and a place to set limits that is itself audited.

## 2. The model

Three tables, all append-only.

| Table | Holds | Never |
|---|---|---|
| `approval_limits` | What a *role*, a *permission* or the *master admin* (`subject_type` = `role`, `permission`, `user_type`) may approve for one `kind`, up to `max_amount_minor` (paise), with an optional `second_approver_above_minor`; effective from and to; who set it; which row it replaced | updated or deleted. A change is a new row that supersedes the old one, so what applied on any past day can be read back |
| `approval_requests` | One row per item needing a second person: its `kind`, the record it is about (`subject_type`, `subject_id`), `amount_minor`, the maker, how many approvals it needs and has | edited after it is closed |
| `approval_decisions` | One row per checker per request: approve or reject, the limit row that let them decide, their comment | duplicated (unique per request and checker) |

`kind` is one of `expense`, `discount`, `refund`, `write_off`, `payroll_adjustment`, `credit_note`. Amounts are integers in paise, never floats.

## 3. The rules (the maker-checker contract)

1. **The maker is never the checker.** The person who created, edited or submitted the item cannot decide it, whatever they hold. No exception for the Master Admin: where today `maySelfApprove` lets them approve their own expense when nobody else holds the permission, that stays only for the case it was written for and is recorded as a decision with the reason "sole approver", and it is refused outright for any amount above the Master Admin's own limit.
2. **A checker decides only within their limit.** The applicable limit is the highest `max_amount_minor` among the rows in force today for the checker's roles, permissions and user type; `null` means no limit and is only ever granted explicitly. An amount above it is refused with the limit stated, and the request stays pending for someone with a higher limit.
3. **Above `second_approver_above_minor` two different checkers are needed.** The request has `approvals_required` = 2; the second must be neither the maker nor the first checker.
4. **No bypass of a hard financial control.** The Master Admin has a limit row like anyone else (`subject_type` = `user_type`, `subject` = `master_admin`); with none, they have no authority to approve money. A permission alone never overrides a limit.
5. **A decision cannot be reopened.** A rejected request is closed; a new one is made.
6. **Setting a limit is itself restricted and audited.** Only a role holding `manage-approval-limits` (a new permission, given to CEO and Super Admin only) may write a limit row, never one for themselves, and never one raising any limit above their own. Each write is an audit-chain entry.

## 4. Where it is enforced

One service, `ApprovalPolicy`, with two methods: `limitFor(User, kind)` and `decide(request, checker, decision)`. It is called at the single point each module already decides: `ExpenseService::transition`, the quotation discount approval service, the trial-extension approval service (no amount; maker-checker only), the refund and credit-note services when they exist, and payroll adjustment. The UI asks the same service ("you can approve up to ₹X", "this needs a second approver") so the screen and the server never disagree. The approvals inbox shows, for each item, the reason a checker cannot decide it (`blocked_reason` already exists).

## 5. Rollout without a cliff

1. Migrate the tables (empty). Nothing changes: with no limit rows the policy returns "unlimited" for a permission holder, which is today's behaviour.
2. Owner sets limits (the screen is a Phase 7 deliverable); each is audited.
3. Switch the policy to "no limit row means no authority" per kind, one kind at a time, after the owner confirms every approver has a row for it. A rehearsal on a restored copy prints, per kind, who would lose the ability to approve, before the switch.

## 6. Tests to write with it

Maker cannot decide own item (every kind, Master Admin included); checker above limit refused with the limit named; amount above the second-approver threshold needs two distinct people and the maker is neither; a limit change takes effect from its `effective_from` and an earlier decision still shows the earlier limit; a superseded row is never edited; a permission without a limit row has no authority once the kind is switched; setting a limit needs `manage-approval-limits`, cannot target oneself and cannot exceed one's own; a concurrent double approval by the same checker is one decision (unique key), by two checkers is two.

## 7. What is not decided here

The default limits (the owner's numbers), whether discount limits are a percentage or an amount (the approved discount rule today is a percentage on the quotation; this design stores an amount and the percentage rule stays as it is until the owner says otherwise), and the currency rule if a second currency is ever sold. Decisions D-F4 and D-F6 in the Phase 1 blueprint are the owner's.
