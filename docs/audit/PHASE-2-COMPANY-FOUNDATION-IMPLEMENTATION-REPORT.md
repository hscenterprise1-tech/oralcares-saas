# Phase 2 — Company Portal: Final Visual Refinement & Acceptance Report

Date: 2026-12-23 · Branch `wip/m0-snapshot-2026-10-22` · **Status: CLOSED on the evidence below** (closure report: `docs/audit/PHASE-2-CLOSURE-REPORT.md`; Phase 3 handover: `docs/audit/PHASE-3-READINESS-HANDOVER.md`) · **Nothing committed.** Phase 3 has not been started.

This report replaces the earlier Phase 2 reports. It answers, in order, the owner's *Sidebar Preservation & Content Redesign* correction, the *Final Visual Refinement & Acceptance* instruction (six items), the *Reviewed Bulk Colour Migration* approval (the migration under five safeguards, plus three findings), and the final *CRM Manager Permission Correction & Closure* instruction. The header navigation, floating rail and mobile menu source files are untouched.

## 1. Verdict

**Phase 2 is CLOSED: every acceptance criterion in the owner's four instructions has evidence, and nothing is open that blocks closure.** The last two corrections (the links some roles were shown but could not open, and the CRM Manager's permissions) are in section 8. Three things the owner should know before reading on: the colour migration changed more on screen than my earlier estimate said (measured: 889 elements on 82 of the 88 screens, not "about 65"; section 5); looking into Customer Success access found a real data exposure (contract values on the overview were visible to roles the account pages already withhold them from), now closed (section 8.2); and making the CRM Manager unable to run renewals needed a server gate on the contract actions, not only on the renewals page (section 8.3).

| # | Owner's item | Result | Where |
| --- | --- | --- | --- |
| 1 | Calendar banner: purple–pink–orange identity back, white text ≥ 4.5:1 | **Done**; the Calendar screen shows 0 colour changes from the migration; every gradient stop ≥ 4.93:1 | §4 |
| 2 | Audit blue/violet literals, classify, do not replace blindly | **Done and applied as a reviewed migration**: 408 candidates read one by one; **352 migrated** in 88 files; **56 held** with a reason each; 54 documented exceptions and 46 existing tokens untouched | §5 |
| 3 | Accessibility: heading skips, small targets, contrast, states | **Done.** Heading skips 0; contrast failures 0 on 88 screens × 3 widths (3,867 / 3,835 / 3,835 texts); text under 12 px 0; one inline sentence link is 23 px high (WCAG 2.5.8 exempts links in running text) | §6, §7, §9 |
| 4 | Role-based browser audit | **Done**: all 18 roles' rails checked against the server; 18 roles' links crawled | §8 |
| 5 | Sidebar lock absolute | **0 differences at all six widths**, measured again in this final round on the final build (304 values at 1920 / 1440 / 1024, 584 at 768 / 390 / 360); locked source files have no change in Git | §3 |
| 6 | Final verification | **Done**: Company suite **2,740 passed, 0 failed**; vite 0; tsc 18 baseline errors, 0 new; Clinic Portal identical; dev database unchanged | §9–§11 |
| A | Links Finance Executive, Support Manager and Executive cannot open | **Fixed without touching the locked files**; crawl: 3 + 1 + 1 refused links → 0 + 0 + 0 | §8.1 |
| B | Customer Success by address for the CRM-type roles | **Fixed on the server**, and a contract-value exposure closed | §8.2 |
| C | Escape does not return focus to the opener | **Fixed**; before: focus fell to `<body>`; after: back on the opener | §7 |
| D | **CRM Manager**: view and manage organization accounts; no renewals | **Done.** Catalogue grants `view-organizations` (no new permission); contract actions now ask for `view-renewals` as well as `manage-organizations`; 19 new tests; browser-verified | §8.3 |

What changed in the final round, in one line each: the CRM Manager role gains `view-organizations` in the company catalogue; one gate (`cs.contracts.manage`, built from two existing permissions) now guards the twelve contract routes, their four controller checks and the Account 360 and Renewals buttons; 19 tests were added and four existing fixtures were given `view-renewals`.

## 2. What was locked and what was open

Locked (owner): the header navigation with its seven module menus, the floating left rail ("Module tools"), the account and create menus, the notification and message popups, the search palette, the mobile menu, and `resources/js/ovs/layouts/sidebar-configs.ts`. Their source files have **no change in Git** (checked again at the end of this round: 0 entries for `CrmShell`, `CrmModuleNav`, `CrmNotificationBell`, `CrmMessagesPopup`, `CrmCommandPalette`, `CrmFlash`, `CrmCanvas`, `crmAccent` and `sidebar-configs`).

Open: everything inside `<main id="company-main">` and the select and date popups (`.company-overlay`). All new CSS is scoped to those two selectors; a Pest test parses `company-content.css` and fails on an unscoped rule, and another fails if a locked file imports a content helper.

## 3. Sidebar lock — evidence (item 5)

**Method.** The same server answered both builds, chosen by a cookie: **pristine** = a clean `git archive` of `HEAD` (c329b7c) built on its own, and **final** = the working tree with this phase (it also carries other sessions' uncommitted Clinic files, which the Company shell does not use). For the CRM Deals page at 1920, 1440, 1024, 768, 390 and 360 px a script recorded the rectangle and 13 computed style properties of the header, the pillar navigation and each item, the floating rail and each icon, the header buttons and a hash of each element's HTML — and, with the CRM menu open (≥ 1024) or the mobile menu open (< 1024), the same for the opened panel. **Every capture waited 4 seconds** so the rail's rise-in animation had finished. The two sets were compared value by value.

| Width | Values compared | Differences |
| --- | --- | --- |
| 1920 | 304 | **0** |
| 1440 | 304 | **0** |
| 1024 | 304 | **0** |
| 768 | 584 | **0** |
| 390 | 584 | **0** |
| 360 | 584 | **0** |

The 1920 difference of the previous round (28 values) is gone: it was the earlier baseline being captured mid-animation, as suspected. Screenshots: `docs/audit/phase-2-screenshots/after/shell-settled-{1920,1440,1024,0768,0390,0360}-crm-deals.jpg` (and the older `before/`, `after/shell-*` sets).

**Repeated in the final round, on the final build** (colour migration, rail and link hooks, dialog change, CRM Manager correction, all in): the same method and the same page, the clean `HEAD` build (entry `app-BehGHkNB.js`) against the final build (`app-DZ0S3_1r.js`), the bundle name read from the page before it was measured at **all six widths**, 4 s settle, CRM menu and mobile menu open: **0 differences at all six widths** (304 values at 1920, 1440 and 1024; 584 at 768, 390 and 360). In the colour comparison of section 5.3, **0 of the elements in the header, rail and mobile menu changed colour on any of the 88 screens**. For a non-administrator the rail now lists fewer tools (section 8.1); the rail itself, its look and its source are unchanged, and the administrator, who may open everything, sees exactly what the clean build shows.

**Controls under the header and rail** (previous round; not repeated, since this round changed no shell code and the comparison above is equal). A hit test on all 88 screens (does the centre of every link, button, input, select and tab answer the click, or is something drawn over it?) found **1,069 controls at 1440 px and 1,012 at 390 px on the pristine build, and 1,070 and 1,013 on the final build; obscured controls: 3 and 3**, and no screen has more obscured controls in the final build than in the pristine one. The final build counts one more control at each width; every control the hit test found answers the click except 3, as before. Nothing became covered by this phase.

## 4. Calendar banner (item 1)

The owner approved the purple–pink–orange Calendar look. The previous round wrongly turned it navy–teal. It is back, with each end made deeper so white text passes:

| Banner | Gradient (118°) | Weakest stop, bare | Weakest stop under the 10% layer (22% at the foot) |
| --- | --- | --- | --- |
| Next up (Day) | `#4F3FC4 → #8E3AAE → #B53A6A → #B4551C` (indigo → magenta → rose → orange) | 4.93:1 (orange end) | 5.69:1 (6.82:1) |
| This week | `#2F4FB8 → #4F3FC4 → #8E3AAE → #B53A6A` (blue → violet → magenta → rose) | 5.56:1 (rose end) | 6.37:1 (7.51:1) |
| This month | `#0F6F6E → #2A5FB4 → #4F3FC4 → #8E3AAE` (teal → blue → violet → magenta) | 5.97:1 (teal end) | 6.80:1 (7.98:1) |

A soft dark layer (10% at the top to 22% at the foot, `rgba(20,10,60)`) lies over the gradient; the white glow is reduced from 40% to 26%. The activity bars use the original violet pair (`#7C6CF0 → #4F3FC4`, `#C7BEFA → #A597F4`). Pest test *keeps the Calendar banners purple, pink and orange while holding white text at AA* parses all three gradients: each stop must hold 4.5:1 bare and 5:1 under the lightest overlay, and the Day banner's hues must run indigo (235–270°) → magenta (280–320°) → rose (325–355°) → orange (15–40°), so the identity cannot drift back to navy–teal.

Screenshots: `after/calendar-day-banner-1440.jpg`, `calendar-week-banner-1440.jpg`, `calendar-month-banner-1440.jpg`, `calendar-day-banner-0390.jpg`.

## 5. Colour audit and the reviewed migration (item 2)

**Scope and method.** A script read every `.ts` and `.tsx` file under `resources/js/pages/Company` (the locked shell files excluded) and listed each hex colour whose hue is between 185° and 335° with saturation of at least 0.28, including 8-digit forms with an alpha suffix: **508 occurrences in 101 files** at the moment the migration was approved. The file now records, for every one of them, the file, line, column, colour, class, how it is used, **the result** (migrated, held, already a token, documented exception), the replacement and the reason: `docs/audit/phase-2-colour-inventory.csv` (508 rows). `docs/audit/phase-2-colour-migration-by-file.csv` gives the per-file counts (94 files: 88 changed, 6 where every literal was held).

### 5.1 What was approved and how it was done

Before replacing anything: the 408 candidate occurrences (381 classed decorative, 20 semantic, 7 chart) were printed as *colour → token → file:line* and each was read against its code. A line-level classifier is not enough, so for every name-to-colour map the consumers were read as well. That review overturned the classifier in both directions:

- **6 "semantic" rows were really decorative** (the default branch of a binary ternary beside a status colour, a conversation-selected highlight, an info row) and were migrated.
- **Several "decorative" rows were not**: a status map keyed by campaign status, the attendance status colours, the Finance chart hues that feed the donut and trend lines, the funnel-stage and skyline palettes, a leave-type colour that is saved as data, and the `crmTheme` tone table. Collapsing blue and violet into one navy would have made two attendance statuses, two donut slices or two chart lines identical. These were held.

During replacement: a script applied **only the approved rows, each addressed by file, line and column**, and aborted before writing anything if any literal was not exactly where the inventory said (it was). Each original file was copied first. It never ran as a global search-and-replace, and it refused any path in Calendar, Instagram, the locked shell, Clinic or OVS.

### 5.2 Result

| | Count |
| --- | --- |
| Candidate occurrences reviewed | 408 |
| **Migrated** (decorative → navy / teal / slate token) | **352 occurrences, 315 lines, 88 files** |
| **Held** (left unchanged, reason recorded per row) | **56** |
| Already a design token (untouched) | 46 |
| Documented exceptions (Calendar 23, Instagram 30, read-receipt tick 1) | 54 |

The 28 replacements, by count: `#2F6BE4`→`#235496` 122 · `#7C6FE0`→`#235496` 106 · `#2A9DB0`→`#0E8793` 37 · `#3E93A3`→`#0E8793` 13 · `#8B5CF6`→`#235496` 12 · `#17123F`→`#08162B` 11 · `#C2478C`→`#0B6B76` 7 · `#4B4FD8`→`#235496` 7 · `#C25A8A`→`#0B6B76` 6 · `#8B7FE8`→`#235496` 4 · `#E7F0FF`→`#F1F5FA` 3 · and 17 more pairs of 1–2 occurrences each (the full list is the CSV). Three were set by hand, not by the rule, so a gradient stays a gradient and text stays readable: the "slowest stage" banner (`#2858C4`→`#235496`, `#5436B0`→`#12335F`), the sales-rep progress bar (`#9D8FF5`→`#3A6BB0`, `#4F3FC4`→`#235496`), and a link in the template preview (`#027EB5`→ teal 700 `#0B6B76`, because teal 600 is 4.4:1 as text on white).

**The 56 held, by reason:**

| Held | Rows | Why |
| --- | --- | --- |
| State or status maps | 14 | a stepper's done / current / stopped colours, settled / approved, the tone map's *neutral*, failed / completed, a selected-filter chip |
| Chart series and their legend | 8 | area-chart gradient and stroke, two bar fills, two gradient stops, the legend dot that must match its line |
| Finance chart hues | 3 | blue and violet draw different donut slices and trend lines |
| Skyline and funnel palettes | 12 | one gradient pair per bar; colour per funnel stage |
| Campaign status map | 3 | draft, sending, cancelled |
| Attendance status map | 6 | on leave, holiday, weekly off |
| Leave-type colour | 3 | the default is saved with the record, so it is data |
| `crmTheme` tone table | 3 | hex values for SVG strokes and canvas fills |
| Deep gradient stops chosen this phase for white-text contrast | 3 | not in the token ramp; changing them would lower the contrast |
| Red-to-purple "biggest drop" alert banner | 1 | an intentional gradient |

The Pest ratchet that counts these literals now stands at **56** (it was 408): it equals the held list, and can only go down.

### 5.3 What the migration changed on screen — measured, and a correction

I had estimated "about 65" occurrences would be visible. **That was wrong.** I compared a build of the code before the migration with a build after it, loading each of the 88 screens at 1440 px twice and comparing the computed colour of every element (colour, background, gradient, border, shadow, fill, stroke, outline). Result:

- **889 elements changed colour on 82 of the 88 screens.** The six unchanged screens include Calendar, so the Calendar banners are exactly as the owner approved.
- **0 elements changed in the header navigation, the floating rail or the mobile menu**, and the page structure is identical (same elements in the same order on all 88).
- Almost all of it is five value changes: blue `#2F6BE4` → navy `#235496` (the icon, link and ring colour of cards and tiles), violet `#7C6FE0` and `#8B7FE8` → navy, cyan `#3E93A3` → teal `#0E8793`, and `#10132B` → `#08162B` (one tab fill). The cool icons that previously drew raw blue or violet now draw navy.
- A smaller, subtler change: the shared tiles, avatars and inks mix each colour with a very dark "shading" colour (`#17123F`, `#10132B`, `#1B1559`, `#141233`, a violet-black). Those 16 literals moved to navy-black (`#08162B` / `#0B2545`). The mixing applies to **every** hue, including green, amber and red tiles: their hue is unchanged, but the dark end of their gradient and their label ink move by up to about 5 / 255 per channel (for example a green ink from `rgb(30,88,72)` to `rgb(26,90,72)`). I judged that part of the one-palette decision; it is the single judgement call in the migration that touches status-coloured elements, it is not perceptible side by side, and reverting it is 16 literals (the rows are marked in the CSV).

**A defect the measurement found and the migration would otherwise have shipped.** The brand-hue helper maps any cool hue to navy or teal, but teal 700 (`#0B6B76`, hue 186°) sits in the cyan band and came back as teal 600 (`#0E8793`). The pink and magenta literals that had rendered as teal 700 were migrated to the token `#0B6B76` and were then lightened a second time: about ten tiles, whose white text would have dropped from 6:1 to 4.4:1. `brandHue` now returns a brand colour unchanged (`crmBrandHue.ts`, six lines), a node-run Pest check proves it is idempotent for the nine commonest migrated source colours and leaves green, amber, red and orange alone, and the re-measurement shows 0 teal-700 → teal-600 changes.

### 5.4 The diff, reviewed file by file

For each of the 88 changed files, reversing exactly the approved replacements reproduces the original file **byte for byte** (88 of 88; 315 lines; no other character moved), and the lines that differ are exactly the approved lines. The 6 files whose every literal was held are unchanged. No file in Calendar, Marketing/Instagram, the nine locked shell files, any Clinic folder or OVS was written by the migration.

**Hand-fixes from the earlier round** (not part of the migration): on CRM overview the six "block" tiles and three "podium" bars carried white text at 3.9–4.2:1 and were re-keyed in `CrmShowpieces.tsx` to navy, teal and slate steps (white ≥ 5.07:1). Their deep shades are held, not migrated.

**Undoing it.** `git checkout` would discard this phase's other edits in the same files. The CSV lists every replacement (file, line, column, old, new), so the inverse can be generated from it exactly.

## 6. Accessibility results (item 3)

Measured by a script running inside the page on each of the 88 screens at 1440, 390 and 360 px, signed in as the master administrator (so every screen renders). Text contrast is computed against the real background (translucent layers composited; gradients scored at their worst stop; `color-mix()` washes resolved to the mixed colour); controls are every visible button, link, input, select and tab.

| Measure | Start of Phase 2 | After the first Phase 2 round | **Final** (all 88 screens, 1440 / 390 / 360 px) |
| --- | --- | --- | --- |
| Text below AA contrast (4.5:1) | 285 instances on 85 screens (1440); 306 (390) | 3 (1 screen) | **0 / 0 / 0** |
| Text under 12 px | 1,322 instances (580 uses of four small-text classes) | 33, all chart axis labels (10–11 px, grey `#7A8598`, ≈3.7:1); a further 57 on 19 screens at 390 px were found this round | **0 / 0 / 0**; chart axes are 12 px slate `#475569` (7.5:1), checked on the chart screens at 1440 and 390 px (66 labels at each width) |
| Heading level skipped (e.g. `h1 → h3`) | 19 screens | 19 screens | **0 screens** |
| Links and controls under 24 px (WCAG 2.5.8) | 26 on 9 screens at 390 px | 26 on 9 screens | **0 / 1 / 1** (the one is a link inside a sentence, which 2.5.8 exempts; section 9) |
| Buttons, links, inputs, images with no name | 0 | 0 | **0 / 0 / 0** |
| Page wider than the window (overflow) | 0 | 0 | **0 / 0 / 0** |
| Controls under 32 px on a phone (390; our own stricter target) | 258 on 46 screens | 52 on 20 screens | **65 and 64 on 20 screens** (390 and 360; WCAG 2.2's own minimum, 24 px, is met apart from the one exempt link) |

**What fixed each one.**

- *Heading skips (19 → 0).* Four sources: the shared empty-state title (`CrmDataState.tsx`, `CrmInner.tsx` `CrmEmpty`) `h3 → h2`; the department titles in the org structure (`StructureWorkspace.tsx`) `h3 → h2`; the permission-group titles in a role (`RoleDetail.tsx`) `h4 → h3`. Re-measured on every screen at three widths.
- *Small links (26 → 0).* Scoped rules in `company-content.css`: standalone list-row links and "see all" links get 3 px of vertical padding, inline and block link buttons a 24 px minimum height, table sort buttons 24 px, checkboxes and radios 24 × 24 px at every width, and on phones pills and tabs 36 px.
- *Chart axes.* Ten one-line edits in four chart components (`Finance/FinanceOverview.tsx`, `Finance/RevenueWorkspace.tsx`, `Marketing/components/ActivityChart.tsx`, `Marketing/components/BestTimeCard.tsx`): font size 12, fill slate `#475569`.
- *Small text inside cards.* `CrmSection.tsx` stepped a section's description down to 11 px on phones (`max-sm:text-[11px]`); it now stays at 12 px. This accounted for the last 57 instances on 19 screens at 390 px.
- *Contrast of banners, tiles and bars.* Calendar banners deepened (section 4); the `crm-hero` banner is navy → teal; CRM overview blocks and podium bars re-keyed (section 5); the shared poster, avatar, chip and wash helpers map cool hues to navy and teal; muted text is slate-600 (`#475569`).

**Contrast of banners, buttons, badges and interactive states** — measured, not assumed:

| Element | Colours | Ratio |
| --- | --- | --- |
| Calendar banners, white text, weakest gradient stop | see section 4 | 4.93–5.97:1 bare, ≥ 5.69:1 under the dark layer |
| `crm-hero` banner, white text, weakest stop | navy-900 → navy-700 → teal-700 | ≥ 7:1 |
| CRM overview blocks and podium, white text, weakest stop | section 5 | ≥ 5.07:1 |
| Primary button (New deal), rest / hover | white on `#0B0B0F` / on `#191A20` | 19.64 / 17.36:1 |
| Secondary button (Export, Import), rest / hover | `#0B0B0F` on `#ECEFF5` / white | 17.05–19.64 / 17.05:1 |
| Filter pill (Stalled, More) and inactive tab, rest / hover | slate `#565F73` on white / `#0B0B0F` on white | 6.40 / 19.64:1 |
| Selected tab | white on `#0B0B0F` | 19.64:1 |
| Badges and status chips | measured as part of the 88-screen text audit (every text, every screen) | 0 failures |

Status colours kept their meaning: green stays "good / done", amber "attention", red "failed / overdue"; only the blue/violet *fallback* branch of a status chain and decorative hues were moved to brand navy and teal.

## 7. Interactive states (item 3, "interactive states")

Checked in the real browser on CRM Deals, its New-deal dialog, the Specialty select popup and the Calendar:

- **Hover** (real pointer): every sampled control keeps ≥ 17:1 (table above); no hover turns text light on a light fill.
- **Selected**: the selected tab is white on near-black, 19.64:1 (the selected Calendar view is the same black pill), and `aria-selected` follows the click (the `Demos` tab sets `?queue=demos`, selected = `Demos`, list re-filters).
- **Disabled**: the dialog's *Create deal* button is a muted grey with white text and stays disabled until the required fields (doctor, mobile, clinic, city) are filled; disabled controls are exempt from the contrast rule, and the state is also shown by the grey fill.
- **Keyboard focus — one defect found and fixed.** Filter selects drew a 2 px ring at 15% black (about 1.4:1 on white), the *More* and *Stalled* pills fell back to the browser's own ring, and search inputs showed only a pale tint. `company-content.css` now draws a **2 px navy ring (`#1A437A`, 9.9:1 on white, 2 px offset) on `:focus-visible`** for links, buttons, tabs, comboboxes, inputs, selects, textareas, summaries and options inside the content scope. It appears for keyboard focus only; mouse users see exactly what they saw before. Confirmed by pressing Tab through the Deals toolbar: *More*, *Stalled*, the select-all checkbox and a table row each show the ring (`after/state-keyboard-focus-1440.jpg`, `after/state-dialog-focus-disabled-1440.jpg`).
- **Dialog and popup behaviour** (unchanged, confirmed): *New deal* opens, Tab moves through the fields with the navy ring, Escape closes it without saving; the Specialty popup opens as a listbox carrying the `company-overlay` scope and closes on Escape; no uncaught JavaScript error appeared in the console (the only errors logged were the 403 responses to the role audit's deliberate requests for refused screens).
- **Dialog focus after Escape — fixed this round (item C).** The shared dialog (`CrmOverlay.tsx`, used by 115 call sites) is documented as returning focus to what opened it, and it did not in one common case. It remembered `document.activeElement` when it opened, but a field with `autoFocus` inside the panel has already taken focus by then, so the "opener" it remembered was a field that is gone when the dialog closes. **Reproduced in the real browser on the build before the fix:** *New deal* → Escape left focus on `<body>` (the top of the page). **After the fix:** the same sequence puts focus back on the *New deal* button. A row menu that closes on click (*More actions* → *Reassign owner*) already returned to *More actions* before and still does. The rule is now one small module (`overlayFocus.ts`): the opener if it is still on the page; else the control that opened the menu it sat in, then an equivalent control (same id, else same name); else the page's main region, so a reader never resumes at the top of the document. Two related defects were closed on the way: the effect depended on `onClose`, which callers typically pass as a fresh arrow function (117 inline arrows in the Company pages), so any render of the page behind an open dialog could re-run it and moved focus out of the field being typed in (now a ref; the effect depends on `open` only), and Safari and Firefox on a Mac, which do not focus a button when it is clicked, gave the dialog nothing to hand focus back to (it now also remembers the control pressed in the last second). Typing six characters into *New deal*'s first field kept focus in the field. **Regression tests:** `Foundation/OverlayFocusTest.php` runs `overlay-focus.check.mjs` with `node` against the real module (8 groups: opener present; opener removed; menu trigger; same id; disabled or hidden opener; aria-label match; no opener) and holds the component to using it. The project has no browser or component test runner and adding one needs approval, so the check is the module's logic, run for real, plus the browser reproduction above.

## 8. Role-based browser audit (item 4) — all 18 catalogued company roles and the master administrator

**Method (round one).** One throwaway user per role in `CompanyRoleCatalogue` (CEO, Super Admin, Operations Manager, Sales Manager, CRM Manager, Team Leader, Sales Executive, Marketing Manager, Marketing Executive, Customer Success Manager, Customer Success Executive, Support Manager, Support Executive, Finance Manager, Finance Executive, HR Manager, HR Executive, System Administrator) plus a master administrator, on a disposable copy of the database. For each, in the real browser, signed in as that user: every one of the 88 screens was requested; the header navigation was opened module by module and every link requested; up to 14 permitted screens were measured; every internal link on those screens was requested; every refused response was searched for business data (names, phone numbers, field names from the seeded deals and employees).

**What round one found, and what became of it.**

- **No restricted information is exposed by a refusal.** Across 16 non-administrator roles 904 requests to refused screens returned the same static error page (14,403 bytes); none contained any seeded business data. The Dashboard is not refused to roles that lack it: it redirects to the role's own home, as designed.
- **The header menu never offers a refused page** (0 of 18 roles; every menu link opens). Unchanged.
- **Three roles were shown links they could not open** (Finance Executive: Revenue, Renewals, one deal; Support Manager and Executive: Renewals). **Fixed — section 8.1.**
- **Four roles could open Customer Success pages by address that their menu did not list.** **Fixed on the server — section 8.2**, which also found and closed a contract-value exposure.
- Visual and accessibility measures are the same for every role as for the administrator: the role changes *which* screens exist, not how they are drawn.

### 8.1 Links a role cannot open (item A)

**Cause.** `moduleRail()` returns every tool a workspace declares and carries no permission, and the shell draws what it is given, so the floating rail listed *Revenue* on every Finance screen and *Renewals* on every Customer Success and Support screen to roles that hold neither. The header menu was correct because it asks the shared guard (`useNavAuthorization`) for every entry. Separately, page content linked to destinations without asking: a payment row to the deal behind it, overview cards to Revenue and Renewals.

**Fix — nothing locked was edited.** `CrmShell`, `CrmModuleNav`, the registry and the rail component are untouched; the rail's look, position and behaviour are the same. Two new hooks in `design/` ask the same guard, with the same permission the registry declared:

- `useModuleRail(id)` returns the workspace's rail minus the tools the reader would be refused. The eight places that drew a rail from `moduleRail()` (Finance, Marketing, People, Customer Success and Administration shells; Profile, Notifications, Notification preferences) now call it; a Pest test fails if any page calls `moduleRail()` directly.
- `useCanReach()` answers whether a Company address is open to the reader, from the registry (longest matching prefix; an address the registry does not know is treated as open, as before). It gates the deal link on a payment (`PaymentsWorkspace`), the Dashboard's tiles, queue rows and department rows, and the employee back-link on a compensation page. The shared `CrmFactTile` and `CrmMiniTile` accept an absent `href` and draw the same tile without a link.
- Two links use a server-supplied flag instead, as their pages already did for expenses and payroll: `can.viewRevenue` on Finance overview, `can.openRenewals` on Customer Success Today.

**Evidence, in the real browser, after the fix (final build).**

1. *Rail against the server, all 18 roles.* For each role, on seven module pages, the rail was compared with the master administrator's and every tool was requested. **0 tools drawn that return 403, for any role.** Every tool the filter removed returns 403 for that role — with one explained exception: on Administration pages the five executive roles (Marketing, Customer Success, Support, Finance and HR Executive) hold none of the administration tools, so the rail is empty, the shell draws no rail for an empty list, and its *Settings* entry (the page they are on, which opens normally) goes with it.
2. *Links, crawled as each role* (every opened screen loaded at 1440 px; every internal rail and content link requested):

| Role | Screens opened (before → after) | Links checked | Shown but refused (before → after) |
| --- | --- | --- | --- |
| Finance Executive | 24 → 24 | 32 | **3 → 0** |
| Support Manager | 21 → 21 | 24 | **1 → 0** |
| Support Executive | 20 → 20 | 22 | **1 → 0** |
| Sales Manager | 35 → 32 | 66 | 0 → 0 |
| Sales Executive | 30 → 27 | 31 | 0 → 0 |
| CRM Manager | 33 → 30 | 63 | 0 → 0 |
| Team Leader | 31 → 28 | 31 | 0 → 0 |
| Customer Success Manager | 26 → 26 | 32 | 0 → 0 |

A second group was crawled on the 14 screens whose links changed this round that each role can open (Dashboard, Finance overview, Payments, Invoices, Customer Success Today, Renewals and Customers, compensation, Employees, Payroll, Support, the CRM and Marketing overviews, Settings):

| Role | Screens crawled | Links checked | Shown but refused |
| --- | --- | --- | --- |
| Finance Manager | 10 | 33 | **1 → 0** (the compensation back link, below) |
| CEO | 14 | 109 | 0 |
| Super Admin | 14 | 109 | 0 |
| Operations Manager | 12 | 103 | 0 |
| Marketing Manager | 3 | 14 | 0 |
| Marketing Executive | 3 | 12 | 0 |
| Customer Success Executive | 6 | 14 | 0 |
| HR Manager | 5 | 37 | 0 |
| HR Executive | 3 | 34 | 0 |
| System Administrator | 3 | 42 | 0 |

**18 roles crawled, 0 links shown but refused.** The first table crawled every screen each role can open; the second the screens listed above.

The crawl found one more refused link that round one had not reached (it measured 14 screens per role): the Finance Manager sees an employee's compensation page but not the employee, and its back link opened the 403 page. It is fixed (`CompensationHistory.tsx`) and re-crawled. The three screens dropped by each CRM-type role are the ones in 8.2.

### 8.2 Customer Success by address for the CRM-type roles (item B)

**Why they could open it.** Three places accepted the CRM read permission `view-crm` in place of the permission the menu asks for. The four roles (Sales Manager, Sales Executive, CRM Manager, Team Leader) held `view-crm` and neither `view-organizations` nor `view-renewals`; the menu asks for those two, so it hid the pages; the routes did not. (Section 8.3 later gave the CRM Manager `view-organizations`, as the owner specified.)

| Page | Menu asks for | Server accepted | Now |
| --- | --- | --- | --- |
| Today, Setup | `view-organizations` | `view-organizations` **or** `view-crm` (Organization policy `viewAny`) | new gate `cs.overview.view` = `view-organizations`, on the routes and in both controllers |
| Renewals queue | `view-renewals` | `view-renewals` **or** `view-crm` (`cs.renewals.view`) | `view-renewals` only |
| `/company/crm/renewals` (redirects to the queue) | — | the same, `crm.renewals.view` | `view-renewals` only |

All three pages build their queries from the reader's own accounts (`CrmScope::customerAccounts`, read in code), so other reps' customers were not reachable; this round did not add a cross-scope test for the overview.

**Data exposure found while investigating — and closed.** The account list, account page and export already withhold what a customer pays from roles that lack `ContractValueAccess` (Finance, Customer Success, account managers; not Support) and have tests for it. **The Customer Success overview did not apply that rule.** It summed monthly and yearly revenue across the reader's book, listed per-customer monthly values and a renewal-by-month value chart, and sent them to every reader who could open it: the four CRM roles, and also Support, who open Today legitimately. The renewals queue likewise carries contract values and the plan price list. Now: the queue is for `view-renewals` holders only, and the overview removes `mrr`, `arr`, `mrr_at_risk` and `renewing_90_mrr` at any depth from every part of the payload (`kpis`, `money`, `lanes`, `workQueue`, `renewalHorizon`) for a reader without contract-value access, and says so (`can.seeValue`). The page shows an em dash and "Shown to Finance and Customer Success" in place of the figures; counts still show. The refused pages send the same static error page as before (14,403 bytes, no data).

**Deliberately kept, and why.** Reading *customer accounts* (list, account page, export) with `view-crm` stays: it is read-only, scoped to the reader's accounts, already hides contract value, is asserted by an existing test as the design ("a sales rep has view access, but not manage-organizations"), and the CRM's own *Organizations* address redirects to it. The CRM Manager, which holds `manage-organizations`, opens accounts *with* contract value and can edit them; its remaining gaps (no `view-organizations`, and the contract actions) are closed in section 8.3. *Sales Teams* stays reachable for the roles that have it: its gate says a rep may see their own roster.

**Tests.** `CustomerSuccess/ModuleAccessTest.php` (17 tests when written, 20 now): the sales roles are refused Today and Setup and all four CRM-type roles the queue and the CRM renewals address; the sales roles still open their accounts without the price; Customer Success roles still open the module; the queue opens to `view-renewals` and not to `view-crm`; a reader without contract-value access gets a Today payload with no value and no `4321`, one with `view-subscriptions` or `view-finance` still gets it; the Finance overview tells the page whether Revenue opens. **To prove they test the defect, the three old gate definitions were temporarily restored: 5 of the 17 failed** (the four role cases and the queue), and the fix was put back. Two existing files assumed that `view-crm` opened the queue: `RenewalWorkspaceRebuildTest` (legacy *CRM Manager* and *Sales Representative* fixtures; 18 tests, of which 17 depended on it) now gives those fixtures `view-renewals`; their assertions (scoping, `can.manageContract` false for a rep) are unchanged.

### 8.3 CRM Manager: view and manage accounts, no renewals (final correction)

**The requirement.** The CRM Manager must view customer accounts, open an account, edit and manage it as `manage-organizations` allows, and see only data inside its permitted scope. It must **not** receive `view-renewals`, the renewals queue, renewals management actions, or any unrelated Customer Success permission.

**What the inspection found** (catalogue, grants, routes, controllers, frontend):

| Layer | Finding |
| --- | --- |
| Catalogue | The CRM Manager held `manage-organizations` and no `view-organizations`, so it could edit accounts its menu never listed (the *Customers* entries ask for `view-organizations`). The grant cannot live in the CRM seeder: that seeder creates and rewrites only the CRM slice of every role, and `view-organizations` is not a CRM permission (a first attempt there failed 313 tests, because the seeder could not find the permission); making it one would have the seeder strip it from Finance, Support, Operations and HR on its next run. |
| Routes and controllers | Twelve contract routes (renew, bulk renew, change plan, record value, entitlements, add-ons, raise a bill, bill renewals, take payment, cancel a bill, cancel) and four controller checks asked only for `manage-organizations`. The renewals queue itself was already closed in §8.2, but **a CRM Manager could still renew a contract by posting to the address.** |
| Frontend | The Account 360 page showed contract buttons (renew, bill, record value, add-ons) on the single `can.manage` flag, which also drives account administration (owner assignment). |

**The smallest consistent correction — no new permission:**

1. `CompanyRoleCatalogue`: the CRM Manager's list is the CRM slice plus `view-organizations`. The permission already exists (one row; a test asserts there is still exactly one), and it is the one the menu asks for.
2. One gate, `cs.contracts.manage` = `manage-organizations` **and** `view-renewals`, both existing permissions. It replaces `cs.accounts.manage` on the twelve contract routes, in the four controller checks, and in the `can.manageContract` flag of the Renewals page. Account administration (update, owner, bulk reassign, onboarding, clinics, branches) still asks for `cs.accounts.manage`.
3. Account 360 gets a separate `can.manageContract`; the contract buttons use it and the owner control keeps `can.manage`.

**Who is affected.** CRM Manager: account administration kept, contract actions gone. Customer Success Manager and Operations Manager hold both permissions and keep every contract action. Customer Success Executive and Finance Manager hold `view-renewals` without `manage-organizations` and were already read-only; they still are. Sales Manager, Sales Executive, Team Leader: unchanged (they hold neither; they read accounts through `view-crm`). Master administrator, CEO and Super Admin: unchanged.

**One consequence to know.** *Today* and *Setup* are gated by `view-organizations` (the permission their menu entries ask for), so a CRM Manager who now holds `view-organizations` opens them, and sees the *Customers* group in its menu. *Today*'s renewals card and chart link to the customer list, not the queue (`can.openRenewals` is false), and the queue itself is refused. Keeping the CRM Manager off *Today* and *Setup* while letting it read accounts would need a second, duplicate permission, which the instruction rules out. A CRM-type user *without* `view-organizations` is refused both pages and still reads accounts through `view-crm`.

**Contract value.** `ContractValueAccess` treats `manage-organizations` as a contract-value permission ("whoever manages customer accounts"), so a CRM Manager sees contract values. A CRM-type reader without it does not: their Account 360 shows no value, and the *Today* payload carries none (tested).

**Tests — `CustomerSuccess/CrmManagerAccessTest.php`, 19:**

- the catalogue: the CRM Manager holds `view-organizations`, `manage-organizations`, `view-crm`, `view-all-leads` and none of `view-renewals`, `view-subscriptions`, `view-all-customers`, `view-support`, `manage-support`, `view-usage`, `view-provisioning`, `view-onboarding`; the CRM seeder neither carries nor strips `view-organizations`; the permission exists once;
- the other CRM roles (Sales Manager, Sales Executive, Team Leader) hold neither organization permission and still open the accounts they are scoped to;
- scope: the CRM Manager's list contains an in-scope account and not one belonging to another company's user; the out-of-scope account is 403 on the page and on update, and the refusal contains neither its name nor its value;
- management: update and bulk reassign work on an account in scope;
- the Account 360 flags are `can.manage` true and `can.manageContract` false;
- renewals: the queue and the CRM renewals address are 403 as a page and as a JSON request, with no data in the body;
- **eleven of the twelve contract routes** (renew, bulk renew, change plan, value, entitlements, raise a bill, add an add-on, bill renewals, take a payment, cancel a bill, cancel the contract) are 403 as a form post and as a JSON request, and the contract is unchanged afterwards (monthly value, end date, no new order); the twelfth, removing an add-on, takes the same gate on the same route group and was not posted separately;
- *Today* and *Setup* open to the CRM Manager; without `view-organizations` they are 403 while the accounts stay readable; without `manage-organizations` no value appears on the account or on *Today*;
- the roles that run renewals (Customer Success Manager, Operations Manager) still reach the queue, still see `can.manageContract`, and are not refused a contract action; the read-only renewals roles (Customer Success Executive, Finance Manager) open the queue and are refused the action; a Sales Executive gets 403 and no data from every page.

Four existing fixtures (`ContractAddonsTest`, `Phase4CustomerSuccessTest`, `RenewalLifecycleTest`, and the earlier `RenewalWorkspaceRebuildTest`) used the legacy *CRM Manager* or *Sales Manager* role as the person who acts on a contract; they now give that user `view-renewals`. Their assertions are unchanged. `ModuleAccessTest` now refuses the CRM Manager only the renewals queue and the three sales roles also *Today* and *Setup* (20 tests).

**Browser evidence, as the CRM Manager on the final build (disposable copy).** The menu shows *CRM*, *Customers* (*Today*, *Customers*, *Setup*) and no *Renewals* (`after/crm-manager-customers-menu-1440.jpg`). Today and Setup return 200; the renewals queue, the CRM renewals address, the subscriptions workspace and usage return 403 with the same static 14,403-byte page and no data; posts to `bulk-renew` and `bill-renewals` return 403. On an account in scope, Account 360 shows the owner selector (`can.manage` true, `can.manageContract` false), contract value visible, and **no contract action buttons** on the Contract tab (`after/crm-manager-account-contract-tab-no-actions-1440.jpg`).

**Deployment step (owner action, not done here).** The catalogue is code; the development database's *CRM Manager* role still holds only `manage-organizations` (checked, read-only). Until the catalogue seeder is run there with the owner's approval, the CRM Manager keeps reading accounts through `view-crm` and its menu does not list *Customers*; the contract gate is already effective because it is code. No migration is involved. The seeder was run on the disposable copy only.

## 9. All 88 screens at every width (item 6)

The 88 screens that render inside the Company shell (117 plain GET routes and 59 record routes were enumerated from the router; JSON, PDF, redirect and sign-in/error pages excluded), each loaded at **1440, 390 and 360 px on the final build** (entry `app-DZ0S3_1r.js`, which is also what a clean rebuild of the final source produces), signed in as the master administrator on a disposable copy of the database seeded with the repository's own demo seeders. In-page script, real browser, real layout: text contrast against the real background (translucent layers composited, gradients at their worst stop), text size, controls with no name, skipped heading levels, controls under 24 px (and under 32 px), horizontal overflow.

| Measure | 1440 px | 390 px | 360 px |
| --- | --- | --- | --- |
| Screens loaded without a script error | 88 | 88 | 88 |
| Text checked for contrast | 3,867 | 3,835 | 3,835 |
| **Contrast below 4.5:1** (3:1 for large text) | **0** | **0** | **0** |
| **Text under 12 px** | **0** | **0** | **0** |
| **Buttons, links, inputs, images with no name** | **0** | **0** | **0** |
| **Skipped heading levels** | **0** | **0** | **0** |
| **Horizontal overflow** | **0** | **0** | **0** |
| Controls under 24 px (WCAG 2.5.8) | 1 | 1 | 1 |
| Controls under 32 px (our own phone target) | 263 on 47 screens (not a phone width) | 65 on 20 screens | 64 on 20 screens |

The count of texts differs a little from the previous run because each QA copy is seeded afresh with random demo data. The one control under 24 px is the same on all three widths: the sentence link *Connect one in WhatsApp settings* on the new-campaign page, 209 × 23 px, inline in a paragraph. WCAG 2.5.8 exempts a target that sits in a sentence, and the link is the same size in the pre-migration build, so it is not a regression; it is listed rather than hidden. The 32 px figure was 62 on 18 screens two rounds ago and is 65 / 64 on 20 now; I did not trace the extra controls to a cause, and WCAG's own 24 px minimum is unaffected. The per-screen, per-width table is `docs/audit/phase-2-final-88-screens.csv`.

The 1920, 1024 and 768 px widths were verified for the locked shell (section 3, 0 differences). The content was audited at the three widths where its layout actually changes (≥ 1280 desktop, ≈ 390 and 360 phones); 1024 and 768 use the same breakpoints as 1440 and 390 respectively and were not separately swept for content.

### Classification of the 88 screens (from the first round, before the changes)

*Written in the first round. Where it counts hard-coded colours, section 5 now records them as migrated (352) or held (56).*

Rules (applied to the **before** measurements): a screen is **IMPROVE** if it had any of: three or more low-contrast texts; eight or more hard-coded blue/violet colours of its own; 13 or more font sizes; two or more card shadow styles; six or more touch targets under 32 px at 390 px; a skipped heading level. Otherwise **KEEP**. **REBUILD** is reserved for a demonstrated structural or content problem; none was found — every screen renders, nothing overflows, and every control has a name. Every screen also receives the shared fixes.

Totals: **KEEP 34 · IMPROVE 54 · REBUILD 0.** After this round, every one of the 88 passes all the measures above; the *Reason* column is what the screen needed, and the fixes were applied through the shared components and one scoped stylesheet, so no screen was rebuilt.

| Screen | Component | Class | Reason |
| --- | --- | --- | --- |
| `/account/two-factor` | Security/TwoFactor | KEEP | no screen-specific defect; global fixes only |
| `/admin/packages` | Admin/Packages/Index | IMPROVE | 5 low-contrast texts; 8 touch targets under 32 px at 390 |
| `/administration/settings` | Administration/Settings/Index | IMPROVE | 7 touch targets under 32 px at 390 |
| `/audit` | Operations/AuditWorkspace | KEEP | no screen-specific defect; global fixes only |
| `/calendar` | Calendar/Index | IMPROVE | 11 low-contrast texts; 13 font sizes (weak hierarchy) |
| `/clinic-whatsapp` | Integrations/ClinicWhatsApp | KEEP | no screen-specific defect; global fixes only |
| `/crm/overview` | Crm/Dashboard | IMPROVE | 19 low-contrast texts; 17 font sizes (weak hierarchy); 7 card shadow styles; 9 touch targets under 32 px at 390 |
| `/crm/deals` | Crm/Deals/Index | IMPROVE | 24 low-contrast texts; 8 touch targets under 32 px at 390 |
| `/crm/leads/create` | Crm/Leads/Create | IMPROVE | 11 touch targets under 32 px at 390 |
| `/crm/my-workspace` | Crm/MyWorkspace | IMPROVE | 11 low-contrast texts; 21 touch targets under 32 px at 390 |
| `/crm/quotations` | Crm/Commercial/Index | KEEP | no screen-specific defect; global fixes only |
| `/crm/settings` | Crm/Settings/Index | IMPROVE | 14 low-contrast texts; 10 touch targets under 32 px at 390 |
| `/crm/targets` | Crm/Targets/Index | KEEP | no screen-specific defect; global fixes only |
| `/crm/teams` | Crm/Teams/Index | IMPROVE | heading level skipped |
| `/crm/trials` | Crm/TrialsWorkspace | IMPROVE | 13 low-contrast texts |
| `/customer-success` | CustomerSuccess/Overview/Index | IMPROVE | 4 low-contrast texts; 2 card shadow styles |
| `/customer-success/accounts` | CustomerSuccess/Accounts/Index | IMPROVE | 4 low-contrast texts; 12 touch targets under 32 px at 390 |
| `/customer-success/lifecycle` | Lifecycle/ProvisioningWorkspace | IMPROVE | 5 low-contrast texts |
| `/customer-success/renewals` | CustomerSuccess/Renewals/Index | IMPROVE | 3 low-contrast texts; heading level skipped |
| `/customer-success/setup` | CustomerSuccess/Setup/Index | IMPROVE | heading level skipped |
| `/customer-success/subscriptions` | Lifecycle/SubscriptionsWorkspace | IMPROVE | 14 low-contrast texts; 7 touch targets under 32 px at 390 |
| `/customer-success/usage` | Lifecycle/UsageWorkspace | KEEP | no screen-specific defect; global fixes only |
| `/dashboard` | Dashboard | IMPROVE | 3 low-contrast texts; 15 font sizes (weak hierarchy); 2 card shadow styles |
| `/finance` | Finance/FinanceOverview | IMPROVE | 5 low-contrast texts; 14 font sizes (weak hierarchy); 2 card shadow styles |
| `/finance/expenses` | Finance/ExpensesWorkspace | IMPROVE | 11 low-contrast texts; 6 touch targets under 32 px at 390 |
| `/finance/gst` | Finance/GstReport | KEEP | no screen-specific defect; global fixes only |
| `/finance/invoices` | Finance/InvoicesWorkspace | IMPROVE | 3 low-contrast texts; 6 touch targets under 32 px at 390 |
| `/finance/payments` | Finance/PaymentsWorkspace | KEEP | no screen-specific defect; global fixes only |
| `/finance/revenue` | Finance/RevenueWorkspace | KEEP | no screen-specific defect; global fixes only |
| `/finance/vendors` | Finance/Vendors | KEEP | no screen-specific defect; global fixes only |
| `/integrations` | Integrations/IntegrationsWorkspace | IMPROVE | 6 touch targets under 32 px at 390; heading level skipped |
| `/marketing/analytics` | Marketing/Analytics/Index | KEEP | no screen-specific defect; global fixes only |
| `/marketing/audiences` | Marketing/Audiences/Index | KEEP | no screen-specific defect; global fixes only |
| `/marketing/audiences/create` | Marketing/Audiences/Builder | IMPROVE | 7 low-contrast texts; 2 card shadow styles |
| `/marketing/automations` | Marketing/Automations/Index | IMPROVE | 5 low-contrast texts |
| `/marketing/automations/create` | Marketing/Automations/Builder | KEEP | no screen-specific defect; global fixes only |
| `/marketing/campaigns` | Marketing/Campaigns/Index | IMPROVE | 6 touch targets under 32 px at 390 |
| `/marketing/campaigns/create` | Marketing/Campaigns/Builder | KEEP | no screen-specific defect; global fixes only |
| `/marketing/contacts` | Marketing/Contacts/Index | IMPROVE | 8 touch targets under 32 px at 390 |
| `/marketing/contacts/import` | Marketing/Contacts/ImportBatches/Index | KEEP | no screen-specific defect; global fixes only |
| `/marketing/conversations` | Marketing/Conversations/Index | IMPROVE | heading level skipped |
| `/marketing/executions` | Marketing/Automations/Executions/Index | KEEP | no screen-specific defect; global fixes only |
| `/marketing/instagram` | Marketing/Instagram/Index | KEEP | no screen-specific defect; global fixes only |
| `/marketing/instagram/settings` | Marketing/Instagram/Settings | IMPROVE | 10 touch targets under 32 px at 390 |
| `/marketing/lead-sources` | Marketing/LeadSources/Index | IMPROVE | 9 touch targets under 32 px at 390; heading level skipped |
| `/marketing/messages` | Marketing/Messages/Index | KEEP | no screen-specific defect; global fixes only |
| `/marketing/overview` | Marketing/Overview/Index | IMPROVE | 4 low-contrast texts; 2 card shadow styles |
| `/marketing/settings` | Marketing/Settings/Index | IMPROVE | 9 touch targets under 32 px at 390 |
| `/marketing/suppression` | Marketing/Suppression/Index | KEEP | no screen-specific defect; global fixes only |
| `/marketing/whatsapp` | Marketing/WhatsApp/Index | IMPROVE | 9 touch targets under 32 px at 390 |
| `/me` | People/MySpace | IMPROVE | heading level skipped |
| `/notifications-ops` | Operations/NotificationsWorkspace | KEEP | no screen-specific defect; global fixes only |
| `/people/announcements` | People/Announcements | IMPROVE | heading level skipped |
| `/people/assets` | People/Assets | IMPROVE | heading level skipped |
| `/people/attendance` | People/AttendanceOverview | IMPROVE | 7 low-contrast texts |
| `/people/employees` | People/EmployeesWorkspace | IMPROVE | 7 low-contrast texts; 6 touch targets under 32 px at 390 |
| `/people/employees/create` | People/EmployeeForm | IMPROVE | 4 low-contrast texts; 2 card shadow styles |
| `/people/hiring` | People/Hiring | IMPROVE | heading level skipped |
| `/people/incentives` | People/IncentivesWorkspace | IMPROVE | heading level skipped |
| `/people/leave` | People/LeaveOverview | IMPROVE | heading level skipped |
| `/people/leave-types` | People/LeaveTypes | IMPROVE | heading level skipped |
| `/people/leave/balances` | People/LeaveBalances | KEEP | no screen-specific defect; global fixes only |
| `/people/payroll` | People/PayrollWorkspace | IMPROVE | heading level skipped |
| `/people/roles` | People/RolesWorkspace | KEEP | no screen-specific defect; global fixes only |
| `/people/structure` | People/StructureWorkspace | IMPROVE | 10 low-contrast texts; heading level skipped |
| `/people/working-calendar` | People/WorkingCalendar | IMPROVE | 10 low-contrast texts |
| `/performance` | People/Performance | KEEP | no screen-specific defect; global fixes only |
| `/reports` | Operations/ReportsWorkspace | KEEP | no screen-specific defect; global fixes only |
| `/security` | Security/SecurityWorkspace | KEEP | no screen-specific defect; global fixes only |
| `/support` | Operations/SupportWorkspace | IMPROVE | heading level skipped |
| `/support/library` | Operations/SupportLibrary | KEEP | no screen-specific defect; global fixes only |
| `/work` | People/Tasks | KEEP | no screen-specific defect; global fixes only |
| `/workflows` | Workflow/WorkflowWorkspace | IMPROVE | heading level skipped |
| `/notifications` | Account/Notifications | KEEP | no screen-specific defect; global fixes only |
| `/notifications/preferences` | Account/NotificationPreferences | IMPROVE | 7 touch targets under 32 px at 390 |
| `/profile` | Account/Profile | KEEP | no screen-specific defect; global fixes only |
| `/crm/demos/1` | Crm/Demos/Show | IMPROVE | 4 low-contrast texts; 2 card shadow styles |
| `/crm/leads/1` | Crm/Leads/Show | IMPROVE | 7 low-contrast texts; 6 touch targets under 32 px at 390 |
| `/crm/leads/1/profile` | Crm/Leads/Profile | KEEP | no screen-specific defect; global fixes only |
| `/crm/quotations/1` | Crm/Commercial/Show | IMPROVE | 14 font sizes (weak hierarchy) |
| `/crm/trials/1` | Crm/Trials/Show | KEEP | no screen-specific defect; global fixes only |
| `/customer-success/accounts/2` | CustomerSuccess/Accounts/Show | KEEP | no screen-specific defect; global fixes only |
| `/customer-success/subscriptions/4` | Lifecycle/SubscriptionDetail | KEEP | no screen-specific defect; global fixes only |
| `/people/attendance/employees/1` | People/AttendanceDetail | KEEP | no screen-specific defect; global fixes only |
| `/people/employees/1` | People/EmployeeDetail | IMPROVE | 3 low-contrast texts |
| `/people/employees/1/compensation` | People/CompensationHistory | IMPROVE | heading level skipped |
| `/people/employees/1/edit` | People/EmployeeForm | IMPROVE | 4 low-contrast texts; 2 card shadow styles |
| `/people/roles/18` | People/RoleDetail | IMPROVE | 3 low-contrast texts; heading level skipped |

## 10. Regression results

| Check | Result |
| --- | --- |
| `npx tsc --noEmit` | exit 1 with **18 errors, all in `resources/js/ovs/`, identical to the pre-Phase-2 baseline**; **0 in any other folder**. (It caught one real gap in this round: `can.manageContract` was not declared in the account page's type; fixed in `account/types.ts`. The type is erased at build, so the shipped bundle is unchanged.) |
| `npx vite build` (scratch folder; project `public/build` untouched) | exit 0; the entry bundle of the final source is `app-DZ0S3_1r.js`, the one the browser checks ran on |
| Foundation tests `tests/Feature/Company/Foundation` | **41 passed**, the colour ratchet at **56** |
| `CustomerSuccess/CrmManagerAccessTest` | **19 passed** |
| `CustomerSuccess/ModuleAccessTest` | **20 passed** (5 of the original 17 failed against the old gates when written) |
| Tests that read navigation source, the design kit or access rules (`SidebarNavigationTest`, Navigation, `CrmDesignInvariantTest`, `NavigationPermissionAlignmentTest`) | passed with the Foundation, CRM Manager and module tests: **124 tests, 924 assertions**, run after the last source edit |
| **Full Company suite** `php artisan test --compact tests/Feature/Company` | **2,740 passed, 14,135 assertions, 0 failed, exit 0** (622 s). Previous run 2,718; the difference is the 19 new tests plus 3 from splitting the module-access cases. Earlier runs in this round had failures, all explained and fixed before this one: 313 from a first attempt that put the grant in the CRM seeder (reverted; it lives in the catalogue), then 15 in four contract test files whose fixtures used the legacy CRM Manager or Sales Manager role to act on a contract. The suite ran before a type-only edit and an import-order fix in one new test file; the affected files were re-run (above). |
| Pint | passed on every PHP file this round created or changed that no other session has edited; not run on `routes/web.php` or `AppServiceProvider.php` (they carry other sessions' edits) nor on the working tree, as the project notes require |
| Browser workflows | master administrator on 88 screens; role users on rails, links, Today, the account page, the renewals address and contract posts; dialogs with Escape and typing; no uncaught script error |

**Existing tests changed in this round (declared):** `ContractAddonsTest`, `Phase4CustomerSuccessTest`, `RenewalLifecycleTest`, `RenewalWorkspaceRebuildTest` — fixtures gain `view-renewals`; `ModuleAccessTest` — dataset split; `CompanyFoundationTest` — ratchet 408 → 56. No test was deleted and no assertion was weakened.

## 11. Clinic Portal: no visual or functional change (item 6)

- **No Clinic file, route, permission, migration or table was changed by this phase.** `git status` shows no entry of mine under any Clinic folder; the roughly 640 Clinic and Dental entries in the working tree belong to other sessions.
- **The two builds were compared by content, again on the final source.** A clean `HEAD` build (`app-BehGHkNB.js`) and a `HEAD + Phase 2 only` build (`app-Rag7Bcfk.js`, built from a separate archive so other sessions' uncommitted Clinic work cannot confuse the comparison) were compared chunk by chunk: for all **227 Clinic, sign-in and error page chunks** the compiled JavaScript is identical once the hashes in the import names are normalised (227 of 227, 0 different, 0 missing).
- **CSS cannot reach it.** The generated CSS diffed rule by rule against `HEAD`: **removed 25** (Company colour classes that were replaced, the two `max-sm` 11 px text classes, and `.rounded-t-lg` / `.sm:rounded-lg`, merged by the minifier), **added 155** (111 `co-*` utilities no Clinic file uses; 14 rules scoped to `#company-main` / `.company-overlay`; the rest utilities and arbitrary-colour classes used only by Company files), **changed 1: `:root`, which only gains the `--co-*` variables**. Unchanged from the previous round, as this round added no CSS.
- **The browser agrees.** Signed in as the seeded Clinic owner on the disposable copy, the Clinic sign-in page, Dashboard, Patients and Appointments were rendered at 1440 px by the clean `HEAD` build and by the `HEAD + Phase 2` build, each twice. A fingerprint of every element (tag, classes, position and size, 21 computed style properties) is **identical on all four pages** (129, 571, 810 and 1,022 elements; 0 differences; each build equal to itself on repeat).
- **The development database was not written to.** The disposable database is a read-only dump of it (`mysqldump --single-transaction`), dropped at the end. Counts taken before and after the whole round are **identical: 1 user, 456 migrations, 31 roles, 177 permissions, 546 role-permission rows, 1 organization**; the *CRM Manager* role there still holds only `manage-organizations`. No migration and no seeder was run against it. The catalogue seeder and the local-only Clinic test seeder ran on the disposable copy only.

## 12. Screenshot index

`docs/audit/phase-2-screenshots/` (all taken in the real browser):

- **Sidebar lock, six widths, before and after:** `before/shell-{1920,1440,1024,0768,0390,0360}-crm-deals.jpg`, `after/shell-*` and `after/shell-settled-*` (the 4-second-settled set used for the comparison).
- **Calendar banners:** `after/calendar-day-banner-1440.jpg`, `calendar-week-banner-1440.jpg`, `calendar-month-banner-1440.jpg`, `calendar-day-banner-0390.jpg` (compare with `before/page-1440-calendar.jpg`, the navy–teal version).
- **Pages at 1440 px, before and after:** `page-1440-{dashboard,crm-overview,crm-my-work,customer-success,finance-overview,marketing-overview,people-employees,employee-form,calendar,admin-packages}.jpg`.
- **States:** `after/state-keyboard-focus-1440.jpg` (navy focus ring on *More*), `after/state-dialog-focus-disabled-1440.jpg` (dialog, focus ring, disabled submit).
- **Role homes, 1440 px, 18 roles:** `after/role-<role>-<home>-1440.jpg` — CEO, Super Admin and Operations Manager (Dashboard); Sales Manager and CRM Manager (CRM overview); Sales Executive and Team Leader (My work); Marketing Manager and Executive (Marketing overview); Customer Success Manager and Executive (Today); Support Manager and Executive (Support); Finance Manager (Finance overview) and Finance Executive (Payments); HR Manager and Executive (Employees); System Administrator (Settings). The administrator is covered by the page screenshots.
- **Closing round:** `after/migration-crm-overview-before-1440.jpg` and `after/migration-crm-overview-after-1440.jpg` (the same screen before and after the colour migration; the pane is small, so the change reads as a shade shift of icons and rings, not a re-style); `after/role-support-manager-customers-today-value-hidden-1440.jpg` (Today without contract value, and a rail with no *Renewals*); `after/role-finance-executive-payments-rail-1440.jpg` (a rail with no *Revenue*).
- **Final round, CRM Manager:** `after/crm-manager-customers-menu-1440.jpg` (the *Customers* group: Today, Customers, Setup, and no Renewals) and `after/crm-manager-account-contract-tab-no-actions-1440.jpg` (Account 360 with the owner selector and the contract tab without any contract action).

## 13. Exact changed files (all uncommitted)

New:
- `resources/css/company-content.css`
- `resources/js/pages/Company/design/crmBrandHue.ts`, `useModuleRail.ts`, `useCanReach.ts`, `overlayFocus.ts`
- `resources/js/company/**` (tokens, resolver, hooks, `ui/*`; 20 files; used by no page yet)
- Tests: `tests/Feature/Company/Foundation/CompanyFoundationTest.php`, `OverlayFocusTest.php`, `overlay-focus.check.mjs`, `NavigationReachTest.php`, `brand-hue.check.mjs`; `tests/Feature/Company/CustomerSuccess/ModuleAccessTest.php`, `CrmManagerAccessTest.php`
- Docs: this report, `PHASE-2-CLOSURE-REPORT.md`, `PHASE-3-READINESS-HANDOVER.md`, `phase-2-colour-inventory.csv` (508 rows), `phase-2-colour-migration-by-file.csv` (94 files), `phase-2-final-88-screens.csv`, `phase-2-screenshots/`

Modified:
- `tailwind.config.js`; `resources/css/app.css` (one `@import` line; the file also carries other sessions' changes)
- **Colour migration: 88 files under `resources/js/pages/Company`** (`phase-2-colour-migration-by-file.csv`)
- Earlier rounds (kit and pages): `CrmChip`, `CrmDataState`, `CrmDatePicker`, `CrmFilterPanel`, `CrmSelectPrimitives`, `Calendar/components/Highlights.tsx`, `People/RoleDetail.tsx`, `People/StructureWorkspace.tsx`, four chart components (axis text)
- **Closing fixes, front end:** `design/CrmOverlay.tsx`, `design/CrmCards.tsx`, the five module shells and three account pages that draw a rail, `Dashboard.tsx`, `Finance/PaymentsWorkspace.tsx`, `Finance/FinanceOverview.tsx`, `CustomerSuccess/Overview/Index.tsx`, `CustomerSuccess/components/care.tsx`, `People/CompensationHistory.tsx`, **`CustomerSuccess/Accounts/Show.tsx` and `Accounts/account/types.ts` (final round)**
- **Closing fixes, server:** `app/Providers/AppServiceProvider.php` (gates `cs.renewals.view`, `crm.renewals.view`, `cs.overview.view`, and **`cs.contracts.manage`** in the final round), `routes/web.php` (two overview routes and **twelve contract routes**), `CustomerSuccess/OverviewController.php`, `SetupController.php`, `RenewalController.php`, `AccountController.php`, `SubscriptionActionController.php`, `SubscriptionOrderController.php`, `Finance/FinanceController.php`, **`app/Support/Company/CompanyRoleCatalogue.php` (CRM Manager)**
- Tests edited: `CompanyFoundationTest.php` (ratchet), `RenewalWorkspaceRebuildTest.php`, `ContractAddonsTest.php`, `Phase4CustomerSuccessTest.php`, `RenewalLifecycleTest.php` (fixtures), `ModuleAccessTest.php` (dataset)

Not touched (verified by `git status` at the end of this round): the nine locked shell files, Marketing/Instagram, every other Calendar file, the frozen sign-in and error pages, every Clinic file, OVS, all migrations, models, policies and seeders (the CRM seeder was edited and restored; `git` shows no change to it).

Other sessions' changes in the same working tree (not mine, left exactly as found): `resources/js/clinic/**`, several Dental and Clinic audit documents, and the roughly 640 Clinic and Dental entries already present before this phase. **Nothing was staged by me and nothing is committed.** When the owner commits, stage the files above by name. Two of them, `routes/web.php` and `app/Providers/AppServiceProvider.php`, also contain other sessions' hunks: stage mine with `git add -p`. In `routes/web.php` mine are the two `->middleware('can:cs.overview.view')` lines, the twelve `->middleware('can:cs.contracts.manage')` lines and the one comment above them; in the provider they are the four gate definitions with their comments (`cs.renewals.view`, `crm.renewals.view`, `cs.overview.view`, `cs.contracts.manage`). A blanket `git add -A` would commit other sessions' work.

## 14. Unresolved issues, stated plainly

None of these blocks the closure of Phase 2; each is either an owner decision or a recorded limit.

1. **56 colour literals are held on purpose** (section 5.2): status maps, chart series, data defaults. Each has a reason in the CSV; rebuilding those screens' colour is module work for the owner to schedule. The ratchet keeps the number from rising.
2. **The migration's shading-colour change touches status-coloured tiles slightly** (up to about 5 / 255 per channel at the dark end of a gradient or label ink; section 5.3). A judgement call; 16 literals revert it if the owner prefers the old shading.
3. **Legacy `ovs-crm-*` colour classes** (about 197 files) still draw most of the content palette; the foundation components exist to replace them module by module, and no page uses them yet.
4. **CRM Manager: the role sync on the development database is an owner action.** The catalogue (code) now grants `view-organizations`; the development database's role does not have it until the catalogue seeder is run there with the owner's approval (section 8.3). Nothing breaks in the meantime.
5. **CRM Manager opens *Today* and *Setup*** because they ask for `view-organizations` (section 8.3); it sees contract values because `manage-organizations` is a contract-value permission. Both follow from the permissions the owner specified; a narrower result needs a new permission.
6. **Read access to customer accounts by `view-crm` is kept** for Sales Manager, Sales Executive and Team Leader (scoped, read-only, no contract value; asserted by an existing test as the design). Closing it is a change to the Organization policy and to that test.
7. **Rail on Administration pages for roles with no administration tool is empty** (the shell draws no rail for an empty list). Recorded.
8. **One inline sentence link is 23 px high** (new-campaign page; WCAG 2.5.8 exempts links in running text).
9. **Visual consistency not addressed, only measured:** up to 17 distinct font sizes on CRM overview, 15 on Dashboard, 14 on Finance, and 7 card-shadow styles on CRM overview.
10. **Coverage limits.** Content was swept at 1440, 390 and 360 px; 1920, 1024 and 768 were verified for the locked shell only. Role screens were measured for 14 per role in round one; the later rounds re-crawled the links of 18 roles, checked all 18 rails against the server and re-measured the administrator on 88 screens × 3 widths, not contrast per role. The keyboard walk covered the Deals toolbar, two dialogs and the Calendar; no screen-reader walk was done. Marketing record pages, printable PDFs and the Instagram module's own palette were not part of the sweep. Create and update flows were exercised by the server-side suite rather than by submitting forms in the browser (QA leads must not carry a real phone number). The Customer Success overview's queries are scoped by `CrmScope`; a cross-scope test for that one page was not added (the account pages have one).
11. **No frontend unit-test runner** (adding one needs approval); the dialog and brand-hue rules are tested by running the real TypeScript with `node` (22.18 or newer; the tests skip otherwise). The foundation component library has no page using it yet.
12. **Roadmap Phase 2 items outside the owner's Phase 2 instructions were not built**: the routes split (`routes/company.php`), the audit-matrix test harness and the settings shell. They are carried into the Phase 3 handover as explicit decisions.

## 15. Acceptance checklist and decision

| Criterion | Evidence | Status |
| --- | --- | --- |
| Sidebar, rail and mobile menu unchanged (source, style, size, position, behaviour) | 0 source changes; 0 value differences at all six widths, re-measured on the final build with the bundle names read from each page; 0 shell elements changed in the colour comparison | **Met** |
| Calendar banner purple–pink–orange with white text ≥ 4.5:1 | Pest test + measured ratios + screenshots | **Met** |
| Every blue/violet colour classified; decorative migrated; status, chart and exceptions preserved; unclassifiable left alone | 508-row inventory; 352 migrated, 56 held with reasons; per-file byte proof | **Met** |
| Accessibility: headings, targets, contrast, states | 0 contrast / 12 px / name / heading / overflow failures on 88 screens × 3 widths; one exempt inline link | **Met** |
| Links a role cannot open | crawl 3 + 1 + 1 → 0 + 0 + 0; 18 rails checked against the server | **Met** |
| Customer Success by address; server-side fix; no restricted data | gates and routes tightened; contract value withheld on Today; tests | **Met** |
| Dialog focus returns to the opener on Escape | before → `<body>`, after → the opener; tests | **Met** |
| **CRM Manager: view and manage accounts, in scope; no `view-renewals`, queue, renewals actions** | catalogue grant + `cs.contracts.manage`; 19 tests; browser: menu, 403s, no contract buttons | **Met** |
| Direct URL and API enforce what navigation shows | eleven of the twelve contract routes are 403 for the CRM Manager as form post and JSON request, the renewals pages as page and JSON; refusals carry no data | **Met** |
| Other roles keep their access; nothing weakened | Customer Success Manager, Operations Manager act on contracts; read-only roles stay read-only; Sales roles unchanged; no server check removed | **Met** |
| Contract values hidden without the permission | tested for the account page, Today and the export | **Met** |
| Full Company suite; permission, CRM, Customer Success and navigation tests; build; type checks | 2,740 passed, 0 failed; 124 targeted; vite 0; tsc 18 baseline, 0 new | **Met** |
| 88 screens at 1440, 390, 360 | 0 / 0 / 0 on every measure except one exempt inline link | **Met** |
| Clinic Portal unchanged | 227 of 227 chunks identical; CSS additive and scoped; same fingerprint on 4 Clinic pages | **Met** |
| Development database unchanged; nothing committed; nothing staged; other sessions' work preserved | counts identical before and after; `git` has no commit or staged entry from this work | **Met** |

**Decision: Phase 2 is CLOSED.** Every acceptance criterion in the owner's four instructions passes with evidence above. What remains is not a closure condition: the four owner decisions in section 14 (items 2, 4, 5, 6), the 56 held colours, and the Phase 3 preconditions in `docs/audit/PHASE-3-READINESS-HANDOVER.md`. Phase 3 has not been started; nothing is committed.
