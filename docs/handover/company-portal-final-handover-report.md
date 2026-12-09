# Company Portal — final handover report (9 Dec 2026, go-live preparation)

## Verdict: NOT READY FOR PRODUCTION
No known P0 or P1 is open in the code. The system is **not** production-ready because these are unverified:

1. **Webhook signature on a real server.** The code refuses unsigned and wrongly signed webhooks on production and staging, and refuses all webhooks while `META_WHATSAPP_APP_SECRET` is empty (tested). It has not been tried with a real Meta signature.
2. **Deployment configuration.** Nothing has been set or checked on staging or production.
3. **Backup and restore.** The checklist exists; no restore from a real dump has been done.
4. **Critical workflows with outside services**: WhatsApp, Instagram, gateway, mail and the queue worker were only tested against fakes (**MOCKED**), never live. Campaign creation needs a connected number.
5. **The release is not isolated.** The uncommitted tree mixes Company and Clinic work; three pending Clinic migrations would run on `migrate`.
6. **Owner decisions** D2a, D6a and D10 are open.

No commit or push. No production or staging write. The time converter was not run, D10 was not run, no legacy role was mapped, no Clinic code or migration was changed.

## Verdicts (9 Dec 2026, independent verification)
- **READY FOR CODE HANDOVER: NO, not yet.** The suite result is now reproduced (serial run 5,560 / 9 / 0; one parallel run had 2 flaky non-Company failures that pass serially). Remaining reasons: (a) the working tree of 317 entries mixes Company and Clinic work and is uncommitted; (b) three Clinic migrations would run on `migrate`; (c) `routes/web.php` and other shared files are not yet split by hunk.
- **READY FOR PRODUCTION: NO. NOT READY FOR PRODUCTION.**

## Evidence by category
**1. Verified (observed this pass)**
- Build succeeds; TypeScript has 18 errors, all in three `ovs/` files that nothing outside `ovs/` imports, so they are not in the Company bundle.
- Browser: sign-in, two-step sign-in with authenticator and with a recovery code (wrong code refused, valid code consumed, audit row written), invoices tabs and search, Support and Leave lists, Export click (200, download), 403 and 404 pages, 22 role landings, payroll separation of duties.
- Export masking in the real CSV for Support Executive (no MRR/ARR) and role-by-role status codes.
- Role probe: 14,586 pairs, 0 access changes.

**2. Automated-test verified**
- Marketing handoff authorization, minimal payloads, organisation isolation and audit (6 tests); webhook refusal on production and staging for unset secret and wrong signature (3 tests); Finance, payroll, CRM, roles. Whole suite 5,560 / 9 / 0 on two runs (serial re-run confirmed); one parallel run showed 2 flaky failures.
- Finance MySQL race tests: 13 passed, run 6 and 9 Dec.

**3. Mocked (never live)**
WhatsApp, Instagram, gateway, mail, queue worker, campaign sending, the 31 integration routes.

**4. Not verified**
Webhook with a real Meta signature; deployment configuration; a restore from a real dump; scheduler and queue under a supervisor; mail and live delivery; 419 and 500 pages; leave and support data beyond empty states; list controls on Incentives, Subscriptions, Templates.

**5. Owner approval required**
D2a (time conversion), D6a (legacy role mapping; legacy lead export still carries deal values, L29), D10 (payment repair and production migration), the Clinic owner's three pending migrations (separate), and acceptance of the Clinic WhatsApp behaviour change from the shared provider.

## What was built or fixed in this pass
- **Marketing → CRM handoff (D18).** Create or link a lead only from a conversation the user can see; status fixed to New; campaign must belong to the organisation; picker needs 3 letters and returns four fields; the conversation page now returns six lead fields instead of the whole record; both actions are audited; direct requests refused for users without Marketing access; no CRM, pipeline or account access. 6 tests.
- **Webhook security**: 3 new tests prove production and staging refuse an unset secret and a wrong signature. (An earlier statement that an unset secret let unsigned payloads through applied only to local and testing.)
- **Stale test**: `ExampleTest` expected 200 from `/`, which redirects to sign-in on purpose; updated.
- Earlier in the 9 Dec work: Meta sandbox gated to local/testing with `META_SANDBOX=true`; lead picker no longer returns deal values; payroll separation of duties browser-verified.

## Coverage
- 453 routes: Browser tested 112, Automated covered 309, Mocked 31, HTTP tested 1, none untested. The two pages left over from before, sign-in and the two-factor challenge, are now browser tested (with two-factor enrolment).
- All 31 roles, Master Admin and a no-role user signed in through the real form. Role probe: 14,586 role-route pairs, 0 access changes; matrix and CSV current.
- **Exact remaining coverage gaps:** list controls on Finance invoices, Support, Leave, Incentives, Subscriptions, Templates and other lists; downloading a file by clicking Export (the URLs were fetched per role instead); recovery-code sign-in; error states; 29 state-gated probe routes; everything live-external.

## Test and build
Whole suite: earlier run **5,560 passed, 9 skipped, 0 failed**; independent serial re-run the same day **5,560 / 9 / 0** (a 6-process parallel run gave 5,558 / 9 / 2, both failures pass serially); TypeScript 18 errors, all in `resources/js/ovs/**`; build succeeded; MySQL race tests 13 passed (run before the handoff change, which touches no Finance code). Details: `company-portal-test-build-report.md`. `tests/Concurrency` (Clinic database) not run.

## Owner decisions still open
- **D2a** time cut-over instant per environment (evidence list in the open decisions doc).
- **D6a** legacy role mapping (current and proposed permissions listed; Operations → Operations Manager is a large widening).
- **D10** production migration and payment repair (plan, backup, rollback and dry-run evidence written; production counts unknown).
- **Clinic owner:** the three pending Clinic migrations, and acceptance that Clinic WhatsApp now fails instead of faking success when credentials are empty.
- Smaller: D3, D5, D7, D8, D9, D15, D16.

## Documents (all in `docs/handover/`)
- `company-portal-change-manifest.md` — Company-only change manifest, shared files, migrations
- `company-portal-test-build-report.md` — test, build and browser evidence
- `company-portal-production-checklists.md` — production configuration, backup and restore
- `company-portal-role-permission-matrix.md` and `company-portal-role-matrix.csv`
- `company-portal-page-inventory.md`, `company-portal-feature-matrix.md`
- `company-portal-workflow-test-results.md`, `company-portal-finance-reconciliation.md`
- `company-portal-open-decisions.md`, `company-portal-known-limitations.md`
- `company-portal-time-cutover-decision-report.md`, `company-portal-void-rule-plan.md`
- `screenshots/`: 22 role landings, payroll evidence, sign-in and two-factor screenshots

**Update:** `tests/Feature/ImportPincodesCommandTest.php` now isolates its temp folder; a parallel run after that gave 5,560 / 9 / 0. `MalwareScanningTest` failure was not reproduced and is unchanged. The working tree is now 318 entries.
