# Company Portal — final repair report (progress, 16 December 2026)

The Antigravity audit report itself was **not attached** to the request and is not in the repository. This report works from the defects the request names. Anything the Antigravity report holds beyond them has **not** been verified or fixed.

Status words: FIXED AND VERIFIED (server tests pass) · FIXED, BROWSER VERIFICATION PENDING · ALREADY CORRECT · INTENTIONAL · NOT FIXED · NOT VERIFIED · OWNER DECISION REQUIRED.

## Verdicts

**A. Feature completeness: PARTIAL.** P0 items 1–6 and one P1 item are repaired. P1 items 8–14, all of Phase 4 (P2), the navigation checks and the unverified workflows are not started.

**B. Production readiness: BLOCKED.** Unchanged from `company-portal-final-acceptance-report.md` (no server, no restore test, nothing external run for real, no load test, uncommitted Clinic tree).

## Phase 1 — verification of the named defects

| # | Reported | Verdict after reading the code | Final status |
|---|---|---|---|
| 1 | Finance Payments: customer/deal link broken | CONFIRMED. Rows without a customer linked to `/company/crm/deals/{lead_id}`, which has no page (only the list and a few sub-routes). The lead page is `/company/crm/leads/{id}`. | FIXED, BROWSER VERIFICATION PENDING |
| 2 | Invoice "Issued" filter | CONFIRMED. The chip sent `sent`; invoices raised by the newer flow carry `issued`, so they never appeared. | FIXED AND VERIFIED |
| 3 | Voided payment shown as valid | CONFIRMED on the quotation page: a voided payment kept its ledger receipt number, so it showed a green icon and a live Receipt link, and the receipt page and PDF still rendered. The Finance Payments page was already correct (red "Voided", no void button, excluded from the received count). | FIXED AND VERIFIED (quotation page and receipt routes); Finance Payments ALREADY CORRECT |
| 4 | Part-paid quotation | PARTLY CORRECT already. Balance is taken, more than the balance is refused, the last rupee closes it; locking is covered by `CommercialTermsLockTest`. Only the stepper (item 5) was wrong. | ALREADY CORRECT; regression test added |
| 5 | Deal Money stepper | CONFIRMED. "Payment" turned done on the first successful payment, so ₹5,000 of ₹11,800 read as paid. "Invoice" was done only when the quotation was settled in full, so an invoice that existed on a part-paid deal read as missing. | FIXED AND VERIFIED |
| 5b | Won + active customer + cancelled setup contradiction | NOT VERIFIED. Needs a populated QA deal; not reproduced. | NOT VERIFIED |
| 6 | Credential autofill | CONFIRMED in part. The four fields were `type="password"` and Clinic WhatsApp used `autoComplete="off"`, which browsers ignore for password fields. | FIXED, BROWSER VERIFICATION PENDING (a real saved-password test needs a browser) |
| 7 | CRM Archive offers win-back / Mark lost on Won deals | CONFIRMED. The Archive queue is Won plus Lost and every row got "Schedule a win-back". | FIXED, BROWSER VERIFICATION PENDING |
| 8–14 | Dashboard, CRM Overview empty state, Calendar, navigation dropdowns, sticky action bar, Instagram top-up and promo copy, Package GST wording | Not examined | NOT VERIFIED |
| P2 | Command palette heading, notification categories, Load more, rail tooltip, nested interactive HTML, aria, 404 page, prefetching and others | Not examined | NOT VERIFIED |
| Phase 5 | Navigation per pillar; optional helpers (sample CSV, tag creation, callback copy, role search, claims view) | Not examined. Helpers are not built: none is shown to be an agreed requirement. Pipeline staying a redirect to Deals is an earlier decision and is kept | NOT VERIFIED / INTENTIONAL |
| Phase 6 | Populated detail and submit flows (demos, trials, marketing, customers, people, auth) | Not run | NOT VERIFIED |

## Fixes and where they live

| Item | Change | Regression test |
|---|---|---|
| 1 | `resources/js/pages/Company/Finance/PaymentsWorkspace.tsx`: link to `/company/crm/leads/{id}` | None (a link in a screen); browser check pending |
| 2 | `app/Services/FinanceWorkspaceService.php`: `sent` and `issued` both match the Issued chip | `FinanceWorkspaceTest` "lists an invoice as issued…" |
| 3 | `app/Services/CRM/CommercialPageService.php`: receipt number and link only for a successful payment; `QuotationController::receipt` and `receiptPdf` return 404 for a voided payment; `Commercial/Show.tsx` draws a voided payment in red | `DealCommercialLifecycleTest` "shows a voided payment as voided…" |
| 5 | `app/Services/CRM/DealCommercialService.php`: Payment is done only when an approved quotation is settled in full, and shows "₹200,000 of ₹540,000" while partly paid; Invoice is done when an approved quotation has a live (not draft, cancelled or void) invoice | `DealCommercialLifecycleTest` part-payment and cancelled-invoice tests |
| 4 | none needed | `DealCommercialLifecycleTest` "takes the balance after a part payment and refuses more than is owed" |
| 6 | `Marketing/Instagram/Settings.tsx` (2 fields), `Marketing/WhatsApp/Index.tsx`, `Integrations/ClinicWhatsApp.tsx` (2 fields): `autoComplete="new-password"`, distinct `name`, password-manager ignore hints | None; credentials are write-only and were already absent from page props |
| 7 | `resources/js/pages/Company/Crm/Deals/Index.tsx`: no win-back or Mark lost on a Won row | None; browser check pending |

Finance reconciliation (invoice ₹11,800 = taxable ₹10,000 + GST ₹1,800; collected ₹5,000; outstanding ₹6,800) was not touched. No historical record was edited.

## Regression results

| Check | Result |
|---|---|
| Company suite (parallel) | 2,655 passed (13,449 assertions), 0 failed. CRM + Marketing: 568 passed, 0 failed |
| TypeScript | 18 errors, all in `resources/js/ovs/calendar/scheduler.tsx`, `ovs/patterns/odontogram.tsx`, `ovs/patterns/prescription-builder.tsx`. No Company page imports these three (the only Company mention is a comment in `CrmDatePicker.tsx`). Whether Clinic pages import them was **not** checked, so "harmless" is shown for Company only. 0 errors in Company |
| Pint | Run on every PHP file changed: pass |
| Frontend build, browser checks, responsive checks | **Not run** |
| Full suite | Not run |

## Files changed (uncommitted)

PHP: `app/Services/FinanceWorkspaceService.php`, `app/Services/CRM/CommercialPageService.php`, `app/Services/CRM/DealCommercialService.php`, `app/Http/Controllers/Company/Crm/QuotationController.php`.
Screens: `Finance/PaymentsWorkspace.tsx`, `Crm/Commercial/Show.tsx`, `Crm/Deals/Index.tsx`, `Marketing/Instagram/Settings.tsx`, `Marketing/WhatsApp/Index.tsx`, `Integrations/ClinicWhatsApp.tsx` (all under `resources/js/pages/Company/`).
Tests: `tests/Feature/Company/Crm/DealCommercialLifecycleTest.php`, `tests/Feature/Company/Finance/FinanceWorkspaceTest.php`.
No migration. No Clinic file. Company/Clinic separation: every file above sits under a Company path or is a Company-only service; none is in `routes/web.php`.

## Owner decisions still open

D2a, D6a, D10; require 2FA for Master Admin and finance; who edits the support library; which missing screens and exports are wanted. Unchanged.

## Next steps, in order

1. Browser pass of items 1, 6, 7 and the Reject popup (needs `npm run build` or `npm run dev`).
2. Attach the Antigravity report, or confirm the named list is the full inventory.
3. P1 items 8–14, one at a time, each with a test or a browser check.
4. Navigation checks per pillar, then the populated workflows with disposable QA data.
5. P2 accessibility and polish.
