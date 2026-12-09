# Company Portal – finance reconciliation and concurrency evidence

Status: **verified on MySQL in an isolated database** (13 race tests passing), plus a read-only reconciliation of the preserved development QA records. Nothing here touched production or staging.

## 1. Isolated concurrency database

| Item | Value |
| --- | --- |
| Database | `oralcares_company_finance_race` (created for this sprint; **not** `oralcares_concurrency_test`, which the Clinic work uses) |
| Account | `oralcares_cfr@localhost`, granted `ALL` on that one database only (no global privilege; it sees no other database – asserted by the first test) |
| Server | local MySQL on port 3307; identity pinned by `@@server_uuid` in the git-ignored `.env.concurrency.company` |
| Guard | `tests/ConcurrencyCompany/Support/RaceDatabase.php` checks database, account, server uuid and port on the live connection before any truncate, migrate or race; every worker process re-checks and exits 3 otherwise |
| Schema | the restricted account cannot create triggers (`log_bin_trust_function_creators` is off) and a fresh `migrate` stops on an old Clinic migration (`clinical_encounters_patient_visit_id_foreign`), so the schema was built by replaying `SHOW CREATE TABLE` from the development schema (structure only, no rows; `migrations` rows copied) and then running the one pending migration |
| Known difference | the append-only audit **triggers** on `patient_clinical_access_audits` (Clinic table) do not exist in the race database. No Company finance path touches that table |
| Run | `php tests/ConcurrencyCompany/provision.php create`, then `php tests/ConcurrencyCompany/prepare.php`, then `vendor/bin/pest -c phpunit.company-mysql.xml`. `provision.php destroy` drops the database and the account and deletes the secrets file. It refuses to run unless `.env` is local and never takes a name from the command line. |
| Lifecycle in this sprint | Created, run twice (the second time after a full destroy and recreate, to prove it is reproducible: 13/13 passed, 93 assertions), then **destroyed**. No race database exists now. |
| Not in the everyday suite | `phpunit.xml` only lists `tests/Unit` and `tests/Feature` |

## 2. How the races are forced

Each request runs in its own PHP process on its own MySQL connection. The parent holds the bill's row `FOR UPDATE`, releases the workers, and waits until `SHOW PROCESSLIST` shows **every** worker blocked on a `FOR UPDATE` of `company_quotations` inside its own transaction. Only then does it commit. So the transactions provably overlap; this is not a sequence of requests and not SQLite.

## 3. Results (13 of 13 passed)

| # | Scenario | Route(s) | Outcome proved |
| --- | --- | --- | --- |
| 1 | Guard | – | database is exactly the isolated one; `SHOW DATABASES` shows no other schema |
| 2–4 | Same bill, 3 simultaneous requests: same form key / same bank reference / no reference | `crm/quotations/{id}/payments` | 3 workers blocked, **1** payment, ledger ₹11,800, **1** invoice |
| 5 | Same, via Finance receive | `finance/payments/{id}` | 1 payment, 1 invoice |
| 6 | Two different payments (₹7,000 + ₹7,000) from two routes against ₹11,800 | both | only the first is taken (₹7,000); no invoice; the second is refused inside the lock |
| 7 | One bank reference to two different bills at once | both | recorded once (case-insensitive) |
| 8–9 | Subscription bill: same form / same reference ×3 | `customer-success/orders/{id}/payments` | 1 payment, order **Applied** once |
| 10 | Subscription bill: two payers of ₹8,000 on ₹11,800 | same | 1 payment, order still awaiting payment |
| 11 | Subscription bill: ₹5,000 + ₹6,800 together | same | both taken, order Applied **once**, 1 invoice |
| 12 | Two voids of one payment | `finance/payments/{id}/void` | voided once; the other refused with the settled-only message |
| 13 | Void of a ₹5,000 part payment racing the ₹6,800 that completes the bill | void + receive | either order ends with ₹6,800 settled, one voided payment, ledger equal to settled |

After every payment race the helper asserts: reconciled settled equals the sum of successful payments; settled never exceeds the bill; no `reference_key` is repeated; and, once an invoice exists, the live ledger sum equals the settled payments.

The CRM quotation route and the Finance route share one writer (`PaymentRecorder::record`), which locks the quotation row, then re-checks idempotency, reference and balance inside the lock. The void also locks the quotation first, so payment and void serialise on the same row (consistent lock order, no deadlock seen in 13 runs).

## 4. Development QA records (read-only reconciliation)

| Record | Value |
| --- | --- |
| Quotation 1 (QT-2026-0001) | ₹11,800 |
| Payment 1 | ₹5,000, successful, reference `qa-test-utr-0001` |
| Payment 2 | ₹6,800, **voided** |
| Ledger | +5,000 (payment 1), +6,800 (payment 2), −6,800 (void entry reversing row 2, with actor/reason/date) = **₹5,000** |
| Invoice INV-2627-00001 | issued; outstanding ₹6,800 |
| Result | settled (₹5,000) equals ledger net (₹5,000); the void preserved the original and the cancellation. **Reconciles.** |

## 5. Not covered

- Online-gateway (Razorpay-style) confirmation racing a manual payment: the gateway path (`OnlinePaymentService`) has its own lock but is not exercised here because no real gateway request may be made. Covered only by existing SQLite feature tests.
- Refund and credit-note concurrency (`CommercialReversalService::refund/creditNote` lock the invoice row; not raced here).
- Deadlock behaviour under more than 3 workers.

## Re-run, 9 Dec 2026
Race database recreated, 13 of 13 passed (93 assertions), database and account destroyed afterwards. `tests/Feature/Company/Finance`: 110 passed. `finance:attribute-payments` preview on the development database: nothing to link, no repeated reference, no over-paid bill; nothing changed. The payment amounts in the sections above are the 6 December reconciliation and were not re-added by hand.
