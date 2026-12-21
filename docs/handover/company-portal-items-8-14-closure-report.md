# Company Portal — items 8–14 closure and residual defects (16 December 2026)

Follows `company-portal-items-8-14-report.md`. Everything from that phase and from items 1–7 is preserved. Company files only; nothing committed, no migration, no write to any real database. Browser checks ran on throwaway SQLite copies (`qa.localhost:8766`, and `qa2.localhost:8767` for the GST-on-top setting); the second server was stopped afterwards. No Meta or OpenAI call was made: the QA Instagram account and keys are fake and the live client was never reached.

## 1. CompanyDocumentIdentityTest (quotation PDF page count)

- **Failure seen:** once, in the 12-process parallel Company suite: "repeats the footer and the page count on every page", `Page 1 of N` not found (page count 0).
- **Evidence gathered:**

| Run | Result |
|---|---|
| Whole file, serial, 5 runs | 15/15 passed each time |
| That one test alone, serial, 5 runs | passed 5/5 |
| `tests/Feature/Company/Crm` in parallel, 3 runs, while other test runs were also using the machine | 1,591 passed each time |
| That one test in 12 simultaneous processes, 3 rounds (36 runs) | passed 36/36 |
| Full Company suite, 12 processes, second run | passed (the PDF test included) |

- **Root cause: NOT IDENTIFIED.** The failure did not come back in 49 attempts. The test never checks the response status, so a failed render and a missing footer look the same (page count 0); that is why the cause could not be read off the one failure. Fonts are not the cause I can show: `storage/fonts` does not exist and dompdf is not configured with a shared font cache I could tie to it.
- **Status:** NOT REPRODUCED, cause unknown. It is **not** declared flaky as a conclusion, only "failed once under full-suite load, 49 clean runs since". A one-line `assertSuccessful()` before the parsing would make the next occurrence explain itself; I did not edit the test (the rule is not to change a test to get it green), so that is your call.

## 2. Instagram AI content (`OpenAiContentService`) — FINAL PRODUCT DECISION

**Decision (owner, 16 December 2026):** OralCares has **no Voice, Brand Voice, Tone, Personality or Writing Style selection** for AI Marketing. There are no Dental / Physio / Company voice options, no selector, no setting and no extra UI. AI content generation stays simple and task-based: the user gives a topic, the service writes a caption or image for it.

- **What I found:** `OpenAiContentService` words its prompts, topic list and no-key sample caption for a dental clinic speaking to patients. Only Company Marketing (`GenerateInstagramPostJob`) calls it.
- **What I had tried and removed:** during this phase I added a three-voice `MarketingContentContext` enum, a `MARKETING_CONTENT_CONTEXT` setting and 11 tests. That went against this decision, so all of it was taken out: `app/MarketingContentContext.php` and `tests/Feature/Marketing/MarketingContentContextTest.php` (both new, uncommitted, mine) were deleted, and `OpenAiContentService.php` and `config/services.php` were put back exactly to their committed state (their only changes were mine). A search finds no trace of the context, the setting or the old constant left over.
- **Result:** the service is exactly as before this phase. No behaviour change, no refactor, no new settings or screens.
- **Rule going forward:** do not add a voice, tone, persona or style option to AI Marketing, in code or in the UI, unless the owner reverses this decision in writing.
## 3. Instagram settings and credentials (mock account, fake tokens)

- **Overview vs Settings:** no account: Overview "off", Settings box unticked. Account saved with top-up off: both off. Ticked and saved in Settings: Overview changed to "Topped up automatically", database held true, buffer target 7 on both. **VERIFIED** in the browser; 4 new tests (`MarketingInstagramSettingsParityTest`) cover the same.
- **Saved token:** with a token and an OpenAI key on file, neither the page text nor the page data contains either value; the fields start empty, a mask and "Leave blank to keep it" show; saving the connection with the token blank keeps the old one (new test). **VERIFIED.**
- **Autofill:** the token and key fields carry `autoComplete="new-password"`, a distinct name and the password-manager ignore flags. Whether a real password manager now leaves them alone: **NOT VERIFIED** (no password manager in this browser).
- **Not clicked:** "Save connection" (it makes the live connection test) and "Draft it" (calls OpenAI). Neither was run.

## 4. Calendar

- **Planned vs historical (found and fixed):** every day was headed "N planned", so 10 December (before today) read "21 planned". Now a day before today reads "21 entries", today and later still read "N planned"; the day dialog and the "Nothing planned" caption follow the same rule (`Nothing was planned` for a past date). Files: `calendar.ts`, `DayView.tsx`, `Dialogs.tsx`, `Index.tsx`, `Highlights.tsx`. Browser **VERIFIED** (10 Dec "21 entries", 18 Dec "9 planned", 16 Dec "0 planned").
- **Selected-date styling:** only one day is dark at a time, with its names and "+N more" in white; today without selection keeps its ring. No defect found, nothing changed. **VERIFIED.** How the day is chosen (pressed day, else today, else first busy day) is the existing design; the `date` in the address only picks the month.
- **+N more:** pressing it selects the day and shows its list; the count is right at each width (e.g. 18 Dec: +6 at 1280 and up, +7 below). **VERIFIED** at 1920 to 768; phones use dots and the list under the grid.
- **Multiple events:** 9 entries on one day and 21 on another render without cell overflow. **VERIFIED.**

## 5. Responsive

A script measured, at 1920 / 1440 / 1280 / 1024 / 768 / 518 / 430 / 390 / 360 px, page-level horizontal overflow, elements poking past the screen edge outside a scroll area, overlapping controls, and tab lists that clip.

| Page | Result |
|---|---|
| Dashboard | clean at all nine widths |
| Calendar (month) | clean at all nine |
| Deals | clean at all nine |
| Marketing Settings | clean at all nine |
| New deal (action bar) | checked at 1440 × 700 for the bar (0 of 20 controls under it); the nine-width sweep was **not** run on this page |

- One false alarm: at 360 the header icons measured 44 px and ran 1 px past the edge right after a resize. Cause: those buttons animate their width, and the page was measured mid-animation. With animations off every button is 40 px and the row ends at 349 px. **Not a defect.**
- **Touch navigation:** simulated taps (pointer plus mouse-over plus click, the order a touch screen sends) at 1024 px: first tap opens a pillar, second tap closes it, a tap elsewhere closes it, tapping another pillar switches to it. **PARTLY VERIFIED**: synthetic events, not a real touch device. Below 1024 px the top bar becomes the menu button and was not changed.
- Pages not swept at nine widths: CRM Overview, Instagram, Packages, Finance. NOT VERIFIED at all widths.

## 6. Package GST wording

- **Both settings inspected.** `commercial.prices_include_gst` true (default): ₹11,800 package → invoice ₹11,800, GST ₹1,800. False: ₹11,800 + 18% → invoice ₹13,924, GST ₹2,124. Billing already did this; it is the form wording that was fixed.
- **Defect (latent, now fixed):** the package form said "GST included" whatever the setting. The Packages page now receives `pricesIncludeGst` and `gstRate`; the price note and the preview line say "GST included … incl. GST" or "Enter the price before GST. 18% GST is added on top … + GST".
- **Files:** `PackageController.php`, `Packages/Index.tsx`, `Packages/types.ts`, `Packages/components/PackageFormModal.tsx`.
- **Tests (3, new `PackageGstWordingTest`):** for each setting the page flag matches and the invoice total and GST equal what the form promises; the shipped default is inclusive.
- **Browser:** default server shows the "GST included" wording, a second server started with `COMMERCIAL_PRICES_INCLUDE_GST=false` shows the "before GST … + GST" wording. **VERIFIED** both.
- **Remaining:** the add-on form has no GST wording at all; not changed.

## Results

| Check | Result |
|---|---|
| Company suite (parallel, final run) | 2,660 passed, 0 failed |
| CRM + Marketing + billing + Task | 595 passed |
| New tests this phase | MarketingInstagramSettingsParityTest 4, PackageGstWordingTest 3 (all pass). The 11 voice-context tests were removed with that feature, see section 2. |
| Pint | passed on every PHP file changed |
| tsc | 18 errors, all in resources/js/ovs/ (scheduler, odontogram, prescription-builder), none in Company; untouched |
| npm run build | passed |

## Files changed in this phase

PHP: `app/Http/Controllers/Company/Admin/PackageController.php` (the AI service and `config/services.php` are unchanged, see section 2).
Screens (`resources/js/pages/Company/`): `Calendar/calendar.ts`, `Calendar/Index.tsx`, `Calendar/components/DayView.tsx`, `Dialogs.tsx`, `Highlights.tsx`, `Admin/Packages/Index.tsx`, `types.ts`, `components/PackageFormModal.tsx`.
Tests (new): `tests/Feature/Marketing/MarketingInstagramSettingsParityTest.php`, `tests/Feature/Company/Crm/PackageGstWordingTest.php`.
Tooling: `.claude/launch.json` has two local QA entries (`oralcares-qa-company`, `oralcares-qa-company-nogst`) for the throwaway database.

## Open

- Decided: no voice or tone option in AI Marketing (section 2). Nothing open here.
- The PDF page-count test: cause unknown; see section 1.
- Not swept at nine widths: CRM Overview, Instagram, Packages, Finance, New deal.
- Real touch device and real password manager: not available.
- P2 polish and the rest of the original audit were not started, as asked.
