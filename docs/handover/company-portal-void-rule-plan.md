# Payment void and provisioning — rules, implementation and evidence

Status 6 Dec 2026: **implemented and regression-tested** (12 tests in `tests/Feature/Company/Finance/VoidAndProvisioningTest.php`; Finance + Lifecycle suites 149 passed). Nothing has been committed or pushed.

## Rules as decided by the owner
1. **New customer** — the deal's own provisioning run built the clinic → the ordinary void is blocked (use refund or credit note). The clinic is never deleted, suspended or deprovisioned and the deal is never marked Lost.
2. **Existing customer's renewal** — a wrongly entered renewal payment may be voided even though a live clinic exists, provided this deal's run did not create that clinic. The clinic, the renewal and the entitlement are untouched. The invoice's outstanding is recalculated. The original ledger entry and the cancelling entry are both kept, with actor, reason and date. Refund, gateway-payment and credit-note restrictions are unchanged.
3. **Queued run** → cancelled atomically with the void. **Failed run** → cancelled too if no clinic was created. **Running run** → void blocked. **Succeeded run that created the clinic** → void blocked.
4. **A Cancelled run is never revived** by another payment or by moving the deal to Won again. If the customer pays again, a safe, explicit replacement run is started by a person.

## Where it lives
| Piece | File | What it does |
|---|---|---|
| Void decision | `app/Services/Finance/CommercialReversalService.php` `void()` | Inside the same DB transaction, locks quotation → payment → invoice, then calls `settleForVoid()` before the payment is marked void. A refusal becomes the existing "cannot void" message. The audit context records `provisioning: cancelled\|none`. |
| Run decision | `app/Services/Provisioning/ClinicProvisioning.php` `settleForVoid()` | Locks every run of the lead. Running → refuse. Run built the clinic (`builtTheClinic`) → refuse. Queued/Failed with no clinic → atomic update to Cancelled and audit `provisioning.cancelled_by_void`. |
| "Built the clinic" test | `builtTheClinic()` | true when the run's source is `deal_won` and (the run has a `clinic_id` **or** the lead already has `customer_organization_id`). A run with source `existing_customer` never counts. |
| No revival | `requestForWonDeal()` and `retry()` unchanged | A Cancelled run is found by its key and is not requeued. |
| Replacement | `startReplacement(Lead, User)`; `php artisan clinic:provisioning-runs --replace=LEAD_ID` | Allowed only when the deal is Won, every earlier run is Cancelled, and none is live. Creates run key `lead:{id}:replacement:{n}`, audits `provisioning.replacement_started`, dispatches. |

## State transitions covered by tests
| Run state at void | Source | Result | Test |
|---|---|---|---|
| Queued | deal_won | run Cancelled, deal stays Won, payment voided, ledger original + cancel kept | yes |
| Failed, no clinic | deal_won | run Cancelled | yes |
| Running | any | void refused, nothing changed | yes |
| Succeeded (clinic built) | deal_won | void refused, payment stays successful, message points to refund/credit note | yes (3 variants) |
| Any | existing_customer (renewal) | void allowed, clinic and run untouched | yes |
| No run (part payment) | – | void allowed, no run touched | yes |
| Cancelled | – | not revived by another payment, by retry, or by re-moving to Won | yes |
| Cancelled → explicit replacement | – | allowed once; refused with a live run or a non-Won deal | yes |

## Partial-provisioning caveat (reported, not guessed)
The orchestrator sets `clinic_id` on the run at its *tenant* stage and the customer engine sets `customer_organization_id` on the lead. If a run **failed** after creating a tenant but before either field was written, the system cannot tell. The rule is conservative: a failed deal run whose lead already has a customer link is treated as "built" and the void is blocked. The residual window — tenant created, neither field written yet — is not detectable from the data and is recorded as a known limitation (K-PROV).

## Concurrency
Void and payment both lock the quotation row first, so they serialise. Proven on MySQL: two voids of one payment cancel it once; a void racing the payment that completes the bill ends consistent either way (see `company-portal-finance-reconciliation.md`). A void racing the provisioning **worker** itself is not raced on MySQL; the worker's transition Queued → Running and the void's Queued → Cancelled are both single atomic updates on the same row, so only one can win, but this has SQLite coverage only.
