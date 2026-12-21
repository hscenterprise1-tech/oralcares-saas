# Company Portal — items 8–14 (16 December 2026)

Items 1–7 of `company-portal-final-repair-report.md` are untouched. Only Company files changed. No migration, no database write on a real database, no commit.

Browser checks ran against a throwaway SQLite copy (`qa.localhost:8766`), never the real database. Widths tried: 1920, 1440, 1280, 1024, 768, 518, 360 (430 and 390 fall between 518 and 360 and use the same phone layout; not run separately).

## 8. Dashboard: Sales card vs Sales people, period text

- **Reproduction:** with two deals won in October, "This quarter" showed *Deals won 2 · ₹2.3L* while the Sales people panel beside it said *No deal has been won this month yet.* "This year" showed both. Browser, before and after.
- **Root cause:** the Sales tiles follow the period tabs; the Sales people list was built from this month only (`targetsBlock`), and its headings said "this month" as fixed text.
- **Files:** `app/Services/CRM/SalesTargetService.php` (new `closedBetween`, same Booked ARR basis as targets), `app/Services/Dashboard/CompanyDashboardService.php`, `resources/js/pages/Company/Dashboard.tsx`.
- **Fix:** "Closed the most" ranks over the period on screen; its heading and empty line use the period name. "Behind target" stays monthly because targets are monthly, and now says "Behind this month's target".
- **Test:** `CompanyDashboardTest` "ranks the sales people over the period it is showing…" passes.
- **Browser:** VERIFIED (quarter: *Closed the most this quarter — Harsh Contractor ₹2.3L*, matches the tile).
- **Remaining risk:** the header line "The rest shows today" and the collection card labels were already period-aware and unchanged.

## 9. CRM Overview false empty pipeline

- **Reproduction:** every deal Won or Lost, no open work: the page showed "Nothing in the pipeline yet / Waiting for the first deal" while the Won and Lost counts above were non-zero. Browser.
- **Root cause:** the empty state tested only open deals (`active_pipeline_count === 0`).
- **Files:** `app/Services/CrmMetricsService.php` (adds `total_deal_count`), `resources/js/pages/Company/Crm/Dashboard.tsx`.
- **Fix:** a brand-new CRM keeps the old invitation; a CRM whose deals are all closed says "Every deal so far is closed" with an "Open the archive" link (`?queue=archive`, a valid queue).
- **Test:** `CrmOverviewIntegrityTest` "counts every deal in view…" passes.
- **Browser:** VERIFIED on the throwaway copy.
- **Remaining risk:** none known.

## 10. Calendar month: fourth entry hidden, no +N

- **Reproduction:** 9 entries on 18 December: three named, six invisible, and only the corner count badge hinted at them; below 1280 px only two were named. Code and browser.
- **Root cause:** `MonthView` sliced the list and drew nothing for the rest.
- **File:** `resources/js/pages/Company/Calendar/components/MonthView.tsx`.
- **Fix:** a "+N more" button under the names (N differs by width because one fewer name shows below 1280), which opens that day's list. Phones keep dots plus the list under the grid.
- **Test:** none (front-end only).
- **Browser:** VERIFIED at 1920/1440/1280/1024/768: counts right (18 Dec at 1440: +6, at 1024: +7), no cell overflow, no page overflow. 518/360 use the phone layout, no page overflow.
- **Remaining risk:** the "planned vs historical" and selected-date styling parts of the original calendar finding were not part of this brief and are NOT examined.

## 11. Top navigation hover vs click

- **Reproduction:** hover opens a pillar menu; the click handler then *toggled*, so a click on the already-open pillar closed it. Reproduced from the code path; the old behaviour was not re-recorded before the fix.
- **Root cause:** `onClick` = `setOpenId(open ? null : id)` on top of hover-open.
- **File:** `resources/js/pages/Company/design/CrmModuleNav.tsx` (one component, so all six pillars, CRM and Marketing included).
- **Fix:** a click pins the menu open (mouse-leave no longer closes it); a second click, Escape, a click outside, or a page change closes it. Plain hover still opens and closes as before.
- **Test:** none (front-end only).
- **Browser:** VERIFIED at 1440 (hover then click stays open; moving away stays open; click outside closes).
- **Remaining risk:** touch devices were not tried; the mobile sheet is a separate list and unchanged.

## 12. Sticky action bar covers form controls

- **Reproduction:** on New deal at 1440×700, tabbing to the optional Priority and Owner controls put six of them under the floating bar. Browser.
- **Root cause:** keyboard focus scrolls a control to the screen edge, which is where the sticky pill sits.
- **File:** `resources/js/pages/Company/design/CrmActionBar.tsx` (shared, used by CRM and Marketing pages).
- **Fix:** while a floating bar is on the page it sets the page's bottom scroll padding to its own height plus 36 px, and removes it when it goes. Popup footers are untouched.
- **Test:** none (front-end only).
- **Browser:** VERIFIED on New deal (0 of 20 controls under the bar after) and Marketing Settings (padding applied, 0 hidden).
- **Remaining risk:** only those two pages were exercised; the other pages use the same component.

## 13. Instagram auto top-up and clinic copy

- **Reproduction:** with no Instagram account, Overview said "Auto top-up is off" with a "Turn on" button, while the Settings checkbox was ticked. Code.
- **Root cause:** Overview reads `?? false`, Settings read `?? true`.
- **Files:** `resources/js/pages/Company/Marketing/Instagram/Settings.tsx`, `resources/js/pages/Company/Marketing/Instagram/Index.tsx`.
- **Fix:** Settings starts unticked until an account exists. Topic chips now suit OralCares selling to clinics (Offer for clinics, Tip for running a clinic, Customer milestone, Feature spotlight) and the placeholder says "our customers".
- **Test:** none (copy and a default).
- **Browser:** NOT VERIFIED (no Instagram account in the QA copy; not opened).
- **DECIDED (16 Dec 2026):** the AI post wording stays task-based, with no voice or tone option; see the closure report, section 2.

## 14. Package GST copy vs billing

- **Reproduction:** NOT REPRODUCED. The package form says "GST included"; with the current setting (`commercial.prices_include_gst` = true) billing takes GST out of the price (₹11,800 → ₹10,000 + ₹1,800), so they agree. `SaaSCommercialBillingTest` and the pricing tests pass.
- **Latent risk:** the form hard-codes the wording; if `COMMERCIAL_PRICES_INCLUDE_GST=false` were set, the form would be wrong. Not changed, as nothing is broken today. Say if you want the form to read the setting.
- **Files changed:** none.

## Test and build results

| Check | Result |
|---|---|
| Company suite (parallel, 12 processes) | 2,656 passed, **1 failed** (13,470 assertions): `CompanyDocumentIdentityTest` "repeats the footer and the page count on every page", a quotation-PDF page count. Run alone it passes (2 assertions). It touches none of the files above; treated as a load-sensitive test, not proven flaky: it needs a few repeat runs |
| CRM + Marketing + billing + task suites | 580 passed, 0 failed (2,740 assertions) |
| New tests | dashboard ranking, CRM total deals: both pass |
| Frontend production build (`npm run build`) | passes |
| TypeScript | 18 errors, all in `resources/js/ovs/` as before; none in Company pages |
| Pint | passes on every PHP file changed |

Files changed in this phase: `SalesTargetService.php`, `CompanyDashboardService.php`, `CrmMetricsService.php`; `Dashboard.tsx`, `Crm/Dashboard.tsx`, `Calendar/components/MonthView.tsx`, `design/CrmModuleNav.tsx`, `design/CrmActionBar.tsx`, `Marketing/Instagram/Index.tsx` and `Settings.tsx`; tests `CompanyDashboardTest.php`, `CrmOverviewIntegrityTest.php`. `.claude/launch.json` gained a local QA entry (`oralcares-qa-company`) for the throwaway browser database.

