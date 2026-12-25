# Item 23: Physio session package price authorization, status report

Date: 2026-12-15. **Status, revision 2: Option A (audit only) approved and done.** The commercial pricing model, the seller-entered price and the ₹0 / empty-price behaviour are unchanged; no floor, reference price, template or new permission was added. What changed: every sale now writes a fuller `package.sold` audit entry on all four sale paths (`patient_sale`, `treatment_sale`, `treatment_start`, `owner_template`) with price, bill raised, bill id, seller, branch, treatment, session count, time and entry point. While testing, the treatment package route turned out to have no specialty gate (a Dental treatment could be sold a package by an API call); it now refuses non-session treatments (403), keeping Dental at 403 as you stated. **Corrections to this report below:** (1) the audit gap in section 2 is closed; (2) section 7's option C says templates do not exist for Physio, but the owner's package templates per Physio problem already exist in `PhysioCatalogue` (`owner_template` path), so the free-typed price is the second path, not the only one; (3) there are four sale paths, not two. The rest of this report is the original analysis.

Original status line: blocked on authorization; read-only analysis. It is based on reading the code and the existing tests; no package was sold in a browser for this report.

## 1. What the register said, and a correction

The register line reads: "Doctor and Reception can sell a session package at any price by direct API call (no screen in Dental). The code is shared with Physio."

Reading the code again, that wording is too narrow:

- The price is **typed by the seller on the Physio consultation screen itself**, not only through the API. `can_sell_package` and the sale form are in `Consultations/Physio.tsx`. This is by design: the request file says "The price is entered at sale (never a hard-coded fee)".
- **Dental branches cannot sell**: the sale requires the `session_packages` extension on the branch's specialty, and a Dental branch does not have it, so the route answers 403. The register's "no screen in Dental" is right, and a Dental-only clinic is not affected.
- A clinic that has both Dental and Physio branches can sell packages at its Physio branches.

## 2. Current behavior (from the code)

| Question | Answer | Where |
|---|---|---|
| Route | `POST /clinic/patients/{patient}/session-packages` (also cancel) | `routes/web.php`, `PhysioController::sellPackage` |
| Who may sell | `package.sell` **and** `billing.create` | `SessionPackages::maySell` |
| Roles holding `package.sell` by default | Receptionist, Doctor (Practitioner), Billing | `ClinicPermission` role lists (the desk and treating doctor by owner decision 2026-11-05) |
| Price field | `price`, nullable number, 0 to 10,000,000 | `SellSessionPackageRequest` |
| Compared with anything | No catalogue price, no template, no limit | `SessionPackages::sell` |
| Price empty or 0 | The package is created with **no bill at all** (a free package) | `if ($price > 0)` in `sell()` |
| Price above 0 | One bill line "name (N sessions)" at exactly the typed price, tied to the treatment | `sell()` via `BillingService::createBill` |
| `price.override` or `discount.apply` checked | **No.** Neither applies to a package sale | `maySell` |
| Branch of the sale | the seller's current branch (`requireBranch`) | `sellPackage` |
| Idempotency | request key; one sale per key | `IntakeSubmissions::onceRedirect` |
| Audit | `package.sold` records treatment, session count, renewal id. **It does not record the price or whether a bill was raised.** The bill line holds the price | `SessionPackages::sell` |
| Tests | who may sell and the key behaviour are covered (`BillingPermissionSeparationTest`, `MoneyRequestIdempotencyTest`, `PhysiotherapyExtensionTest`). **No test covers price bounds, because none exist** | tests |

## 3. What the gap is, precisely

It is not a missing check on who may sell. The sale roles were decided by you. The gap is that **the price itself is unconstrained for everyone who may sell**:

1. A Doctor or Receptionist can sell any package at any price, including ₹0 or ₹1, and no permission such as `price.override` or `discount.apply` is involved. The staff discount limit does not apply to it.
2. A ₹0 or empty price sells the whole package **without a bill**, so the sessions are used without any money line.
3. The audit entry omits the price. The only record of a low price is the bill line, and a free package leaves no bill.
4. Session package renewals, and cancellation of a package, are not examined in this report.

## 4. Physio impact and Dental impact

- **Physio:** this is the Physio commercial model (price set at sale by the seller). It is working as built. Changing it is a commercial decision.
- **Dental:** no effect. Dental branches refuse the route.
- **Other code that shares it:** `ConsultationTreatmentController` also accepts a `package.price` (nullable, 0 to 10,000,000) when a treatment is started with a package, so any fix has to cover that entry point too, not only the route above.

## 5. Single branch and multi branch

- One branch: the seller types the price; nothing to inherit.
- Several branches: a branch's packages are billed at that branch. There is no clinic or branch reference price to compare with today. If you later want one, it would follow the same clinic-default / branch-override rule as the rest of Architecture A.

## 6. Historical data

Packages already sold and their bills are never rewritten. Any option below applies to **new** sales only.

## 7. Options (none is applied)

| Option | What changes | Commercial model changed? | Cost |
|---|---|---|---|
| **A. Audit only** | `package.sold` also records price, whether a bill was raised, and the seller; a report of packages sold at 0 or below a threshold. Behaviour for sellers is identical | **No** | Small; no migration |
| **B. Price floor with override** | Selling at a price below an owner-set per-package reference needs `price.override` (Billing and the owner hold it, Doctor and Reception do not) | Yes: adds a reference price | Needs a reference price per package (see C), plus tests |
| **C. Owner-defined package templates** | The owner defines package name, sessions and price (clinic default, optional branch override). Sellers pick a template; a different price needs `price.override`; ₹0 needs the owner | **Yes**: replaces typing a price at sale | Largest; likely new table, migration, screen. The Dental "Packages" catalogue (`clinic_packages`) is a different feature and is not this |
| **D. Limit by percentage** | Reuse the staff discount limit logic against a reference price | Yes (needs a reference price first) | Depends on B or C |
| **E. No change** | Keep as is; record the decision | No | None |

Recommended when you decide: **A now** (no commercial change, closes the audit hole) and **C later only if you want the price controlled**, because B and D cannot work without a reference price.

## 8. What I need from you

1. Which option: A, B, C, D or E?
2. Should a ₹0 or empty price be allowed at all, and for whom? (Today it sells a package with no bill.)
3. If a control is added, may it apply to **both** entry points (the sale route and the treatment-start path)?
4. Confirm that Dental behaviour stays as it is (no package selling).

## 9. Constraints respected

- The Physio session package sale pricing and the package price override behaviour are unchanged, as you instructed.
- No migration, commit, push or deployment.
- Company Portal untouched.
