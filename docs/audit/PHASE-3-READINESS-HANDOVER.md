# Phase 3 readiness handover — Super Admin Command Center

Date: 2026-12-23 · From: Phase 2 (closed, `PHASE-2-CLOSURE-REPORT.md`) · **Phase 3 has not been started and no Phase 3 file exists.**

This is a handover, not a plan to execute. Phase 3 begins only on the owner's instruction.

## 1. What Phase 3 is

From `docs/architecture/COMPANY-PORTAL-PHASE-ROADMAP.md` (the approved sequence):

| | |
| --- | --- |
| Phase | **3 — Super Admin Command Center** (blueprint module 1) |
| Scope | money, sales, customers, approvals inbox, system health, exceptions |
| Depends on | Phase 2 |
| Deliverables | the Command Center; an approvals inbox covering every approval type; a system-health block with alerts |
| Required tests | per-KPI parity with drill-down; a role never receives a block it cannot see; health thresholds with a faked backlog |
| Acceptance | every KPI K1–K13, K18, K21, K22, K25–K28 and K31 has a source, a formula, a rule and a drill-down |
| Exit | the roadmap's nine standard exit conditions (section 2 there), including a `can:` gate and a 403 test on every new or changed write route, screens checked at 375, 820 and desktop widths with screenshots under `docs/handover/screenshots/`, an audit event on every mutation, and no financial record edited or deleted |

The roadmap also allows Phases 3 and 4 to run beside Phases 5 and 6 once Phase 2 is done, provided no two phases touch the same files (shared files are single-writer), and says dashboards read the **existing services** using the frozen KPI definitions: a KPI whose module has not been rebuilt shows its present source.

## 2. What Phase 2 leaves in place for it

| Foundation | Where | How Phase 3 should use it |
| --- | --- | --- |
| Tokens | `resources/js/company/tokens.json` → `tailwind.config.js` (`co-*` utilities, `--co-*` variables) | build new blocks from `co-*` and the three status colours; add no colour outside it. A Pest ratchet (56) fails if a page takes a non-token blue or violet |
| Content scope | `resources/css/company-content.css`, scoped to `#company-main` and `.company-overlay` | new content lives inside the main region; a test rejects any unscoped rule |
| Component library | `resources/js/company/ui/*` (20 files, **used by no page yet**) | the natural home for new Command Center blocks; adopting it page by page is how the legacy classes retire |
| Permission-aware navigation | `useNavAuthorization`, `useModuleRail`, `useCanReach` (`pages/Company/design/`) | any new link or tile asks the same guard as the menu, so no role is shown a destination it cannot open |
| Contract-value rule | `App\Support\Finance\ContractValueAccess`; the pattern in `OverviewController` | **the example to copy for money blocks**: the server removes value keys at any depth for a reader without the permission and says so (`can.seeValue`); the page draws a dash. A client check alone is not enough |
| Gates built from existing permissions | `cs.overview.view`, `cs.contracts.manage`, `crm.renewals.view` in `AppServiceProvider` | new gates compose existing permissions rather than adding duplicates |
| Dialog and focus | `CrmOverlay` + `overlayFocus.ts` | use `CrmModal`; do not hand-roll an overlay |
| Brand colour helper | `crmBrandHue.ts` (idempotent for brand colours) | pass a brand colour through it freely |

## 3. Rules that carry into Phase 3

1. **Locked, never edit:** `CrmShell`, `CrmModuleNav`, `CrmNotificationBell`, `CrmMessagesPopup`, `CrmCommandPalette`, `CrmFlash`, `CrmCanvas`, `crmAccent`, `resources/js/ovs/layouts/sidebar-configs.ts`. A Pest test fails if a locked file imports a content helper. A Command Center that needs a menu entry changes the registry **with the owner's separate approval**.
2. The Command Center is **content**: it renders inside `#company-main`, and the rail it shows is whatever `useModuleRail` returns for its workspace.
3. No new per-module accent, no `crmTheme.ts`, no OVS/OEDL, no `@/ovs/*` import in new code.
4. Permissions: every new read or write route has a `can:` middleware, a controller check, and a test that a role without the permission gets 403 **with no data in the body** (the static error page is 14,403 bytes). Direct URL, form post and JSON request must be refused the same way.
5. Every figure a role may not see is **absent from the payload**, not hidden by the page.
6. Browser evidence: the disposable-copy method (a read-only `mysqldump` of the development database into a throwaway database, a `php -S` server on its own hostname such as `qa.localhost`, builds served from a scratch directory chosen by cookie so a clean `HEAD` build and the working tree can be compared) is described in the implementation report §3, §5.3 and §11. **Read the entry-bundle name from the page on every run** — a malformed cookie once made a whole comparison compare a build with itself. Never write to the development database, never use a real phone number in a QA lead, and drop the copy afterwards. The measuring scripts lived in a session scratchpad and are not in the repository; the report describes what each measured.
7. Nothing is committed without the owner's separate approval, and the tree is shared with other sessions' Clinic and Dental work: stage by name, and by hunk (`git add -p`) in `routes/web.php` and `AppServiceProvider.php`.

## 4. Baselines to hold

| | Value on 2026-12-23 |
| --- | --- |
| Company suite | **2,740 passed**, 14,135 assertions, 0 failed (622 s) |
| Foundation tests | 41 (colour ratchet **56**) |
| `npx tsc --noEmit` | 18 errors, all in `resources/js/ovs/` (baseline); **0 elsewhere** |
| `npx vite build` | exit 0 (build to a scratch folder; never the project's `public/build`) |
| 88 screens × 1440 / 390 / 360 | 0 contrast, 12 px, unnamed-control, heading-skip and overflow failures; 1 exempt inline link |
| Development database | 1 user, 456 migrations, 31 roles, 177 permissions, 546 role-permission rows, 1 organization; 9 migrations pending, all Clinic, per the D-G2 report of 22 December (not re-checked) |

## 5. Carry-overs: decisions and gaps the owner should settle before or at the start of Phase 3

**A. Roadmap Phase 2 items that were outside the owner's Phase 2 instructions and were not built.** The roadmap's Phase 2 row also lists the routes split (`routes/company.php`; routes are still one `web.php`), the **audit-matrix test harness** (every mutation route has an audit event; the roadmap says "harness in Phase 2, proof in Phase 17"), and a settings shell. Phase 3's exit condition 5 ("every mutation writes an audit event; the matrix is updated") assumes the harness exists. *Decision needed:* build the harness first (small, and Phase 3 depends on it), fold it into Phase 3, or waive the matrix until Phase 5.

**B. Screen count.** The roadmap says 103 screens; Phase 2 audited the **88** that render inside the Company shell (the router has 117 plain GET and 59 record routes; JSON, PDF, redirects, sign-in and error pages are excluded). The Command Center's screens are additions to that inventory.

**C. Owner decisions recorded by Phase 2** (none blocks Phase 3):
1. Keep or revert the 16 shading-colour literals (≤ 5/255 shift on status tiles).
2. Whether to sync the development database's *CRM Manager* role to the catalogue (`CompanyRoleCatalogueSeeder`; needs approval and a backup).
3. Accept that the CRM Manager opens *Today* and *Setup* (follows from `view-organizations`).
4. Whether Sales Manager, Sales Executive and Team Leader should keep reading customer accounts through `view-crm`.
5. When to schedule the 56 held colours and the retirement of the legacy `ovs-crm-*` classes (about 197 files).

**D. Things a Command Center will meet that Phase 2 did not fix.**
- The Dashboard page (`Company/Dashboard.tsx`, `CompanyDashboardService`, `ExecutiveDashboardService`) is hand-built from legacy classes and token-adjacent colours. Its customers and finance blocks are gated by *section*, but each tile's link was only made permission-aware this phase; its figures were not re-audited for value visibility the way the Customer Success overview was.
- The Customer Success overview's queries are scoped by `CrmScope`; a cross-scope test for that one page does not exist (the account pages have one).
- Font-size and card-shadow variety is measured, not reduced (up to 17 sizes on CRM overview).

## 6. Suggested order of work (for the owner to approve, not started)

1. Owner closes the open decisions in section 5 (A is the only one that shapes the work).
2. Commit the Phase 2 set in an isolated change, by name and hunk.
3. Freeze the KPI catalogue for Phase 3 (K1–K13, K18, K21, K22, K25–K28, K31): source, formula, rule, drill-down, and the permission that sees it.
4. Server first: one service per block that returns only what the reader may see, with the per-KPI parity and "never receives a block it cannot see" tests.
5. Then the page, from `co-*` tokens and `resources/js/company/ui/*`, checked at 375, 820 and desktop widths with screenshots.
6. The approvals inbox and system-health block last, each with its own gate and 403 test.
