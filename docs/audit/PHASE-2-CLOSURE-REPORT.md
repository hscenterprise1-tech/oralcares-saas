# Phase 2 closure report — Company Portal foundation and content

Date: 2026-12-23 · Branch `wip/m0-snapshot-2026-10-22` (HEAD `c329b7c`) · **Nothing committed, nothing staged.**

## 1. Decision

**Phase 2 is CLOSED.** Every acceptance criterion in the owner's four instructions passes, each with evidence in `PHASE-2-COMPANY-FOUNDATION-IMPLEMENTATION-REPORT.md` (the "implementation report"; section numbers below refer to it). Phase 3 has not been started.

The four instructions, in the order given:

1. *Sidebar Preservation & Content Redesign* — keep the header menu, floating rail and mobile menu exactly as they were; improve the content only where evidence shows it is needed.
2. *Final Visual Refinement & Acceptance* — six items: Calendar identity, colour audit, accessibility, role audit, sidebar lock, final verification.
3. *Reviewed Bulk Colour Migration* — approved under five safeguards, plus three findings (links refused to some roles, Customer Success reachable by address, dialog focus).
4. *CRM Manager Permission Correction & Closure* — this round.

## 2. What Phase 2 delivered

| Area | Delivered | Report |
| --- | --- | --- |
| Shell | **Untouched.** The nine locked files have no change in Git; 0 value differences against a clean `HEAD` build at 1920, 1440, 1024, 768, 390 and 360 px, measured in the final round | §3 |
| Design foundation | One token file (`resources/js/company/tokens.json`: navy, teal, slate, three status colours) feeding Tailwind (`co-*` utilities, `--co-*` variables); a scoped content stylesheet; a component library (20 files, not yet used by a page) | §2, §5, §13 |
| Content | Colour migration: 352 literals to tokens in 88 files, 56 held with reasons, 54 documented exceptions; Calendar banners restored to the approved purple–pink–orange at AA contrast; CRM overview tiles re-keyed for contrast | §4, §5 |
| Accessibility | 88 screens × 3 widths: 0 contrast, 12 px text, unnamed-control, heading-skip and overflow failures; one inline sentence link at 23 px (exempt under WCAG 2.5.8); keyboard focus ring; chart axis text | §6, §7, §9 |
| Permissions | Rails and page links filtered by the same guard as the menu; Customer Success *Today*, *Setup* and the renewals queue gated on the permissions their menu asks for; contract values withheld from readers without contract-value access; **CRM Manager: accounts yes, renewals no** (new gate `cs.contracts.manage` from two existing permissions) | §8 |
| Dialog | Focus returns to the opener on Escape (reproduced and fixed) | §7 |
| Tests | Foundation 41 (including the dialog-focus, reach and brand-hue checks, two of which run the real TypeScript with node); access 39 (ModuleAccess 20, CrmManagerAccess 19); colour ratchet at 56 | §10 |

## 3. Acceptance criteria and where each is evidenced

| Criterion | Status | Evidence |
| --- | --- | --- |
| Sidebar, rail, mobile menu unchanged | **Met** | impl. report §3, §15; 6 widths, both builds' bundle names recorded |
| Calendar identity at AA | **Met** | §4; Pest test; Calendar screen has 0 colour changes from the migration |
| Every blue/violet literal classified; decorative migrated; status, chart, exceptions preserved | **Met** | §5; `phase-2-colour-inventory.csv` (508 rows with the result of each); 88 files proven byte-identical to the originals apart from approved lines |
| Accessibility on 88 screens × 3 widths | **Met** | §9; `phase-2-final-88-screens.csv` |
| No link shown that a role cannot open | **Met** | §8.1; 18 roles crawled, 18 rails checked against the server |
| Customer Success by address; no restricted data | **Met** | §8.2 |
| CRM Manager permission correction | **Met** | §8.3; 19 tests; browser evidence |
| Direct URL and API enforce what navigation shows | **Met** | eleven of twelve contract routes tested as form post and JSON request; the twelfth shares the same gate |
| Other roles keep their access; no server check weakened | **Met** | role-by-role tests in `CrmManagerAccessTest` and `ModuleAccessTest` |
| Company suite, targeted tests, build, types | **Met** | 2,740 passed, 0 failed; 124 targeted; vite 0; tsc 18 baseline errors (all in `ovs/`), 0 new |
| Clinic Portal isolation | **Met** | 227/227 chunks identical; CSS additive and scoped; 4 pages' element fingerprints identical |
| Development database unchanged | **Met** | counts identical before and after (1 user, 456 migrations, 31 roles, 177 permissions, 546 role-permission rows, 1 organization) |
| Git: nothing committed, nothing staged, other sessions' work preserved | **Met** | `HEAD` unchanged; no stash; locked, Instagram, Clinic and OVS paths untouched |

## 4. What this closure does not claim

- **The 56 held colour literals remain** by design (status maps, chart series, data defaults); they are the ratchet's ceiling.
- **No browser test runner exists.** The dialog and brand-hue rules are tested by running the real TypeScript with `node`; the remaining front-end behaviour was verified by hand in a real browser, not by an automated suite.
- **Content was swept at 1440, 390 and 360 px**; 1920, 1024 and 768 were verified for the shell only. No screen-reader walk was done.
- **The development database's *CRM Manager* role has not been synced** to the catalogue (an owner action, section 6 below).
- **Three things in the roadmap's Phase 2 row were not part of the owner's Phase 2 instructions and were not built** (routes split, audit-matrix harness, settings shell); see the handover.

## 5. Judgement calls the owner can reverse

| Call | Effect | How to reverse |
| --- | --- | --- |
| 16 dark "shading" literals moved from violet-black to navy-black | status-coloured tiles shift by at most about 5/255 per channel | restore the 16 literals marked in `phase-2-colour-inventory.csv` |
| CRM Manager opens *Today* and *Setup* | follows from `view-organizations`, which the instruction requires | needs a new permission (ruled out), or drop `view-organizations` |
| `view-crm` still reads customer accounts for Sales Manager, Sales Executive, Team Leader | read-only, scoped, no contract value; an existing test asserts it as the design | change the Organization policy and that test |
| Catalogue (not the CRM seeder) carries the CRM Manager grant | the CRM seeder only creates and rewrites CRM permissions | none needed |

## 6. Owner actions outside this closure

1. **Sync the development database role** (approval and a backup, per the roadmap's exit condition 7): `php artisan db:seed --class=CompanyRoleCatalogueSeeder` against `oralcares_saas`. Not run. Until then the CRM Manager reads accounts through `view-crm` and its menu does not list *Customers*; the contract gate is already effective because it is code.
2. **Commit.** The Phase 2 set is uncommitted and shares the working tree with other sessions' Clinic and Dental work. `routes/web.php` and `app/Providers/AppServiceProvider.php` also contain other sessions' hunks: stage mine with `git add -p` (listed in implementation report §13). A blanket `git add -A` would commit other sessions' work.

## 7. Evidence index

- `docs/audit/PHASE-2-COMPANY-FOUNDATION-IMPLEMENTATION-REPORT.md` — the full report, 15 sections.
- `docs/audit/phase-2-colour-inventory.csv`, `phase-2-colour-migration-by-file.csv`, `phase-2-final-88-screens.csv`.
- `docs/audit/phase-2-screenshots/` — 52 images in `after/` (shell, pages, states, roles, the CRM Manager).
- Tests added: `Company/Foundation/*` (5 files), `Company/CustomerSuccess/ModuleAccessTest.php`, `CrmManagerAccessTest.php`.
- Next: `docs/audit/PHASE-3-READINESS-HANDOVER.md`.
