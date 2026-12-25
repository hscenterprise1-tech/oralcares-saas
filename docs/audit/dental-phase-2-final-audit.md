# Dental Phase 2: final audit and handover

This is the one current report. Everything under "Historical record" at the end is earlier work, kept as it was; where it differs, the sections above are right.

## Verdict (23 Dec 2026): NOT READY FOR PHASE 2 CLOSURE

**Software: passing** on the verified code (section 4): full regression 6,582 passed, 0 failed, 9 skipped; MySQL concurrency 51 of 51; production build passes. I know of no code defect that blocks closure.

Closure is blocked by mandatory checks that need hardware, a live account and your approval:

| # | Blocker | Why it was not done | What closes it |
|---|---|---|---|
| 1 | Walk-through on a real phone | No physical phone is available to me. Phone layouts were checked only in an emulated window | Section 6, steps A |
| 2 | Camera capture | Camera capture only happens on a phone or tablet; a desktop browser opens a file picker instead | Section 6, steps A, "Department work" |
| 3 | Real WhatsApp delivery, failure and retry through Meta | Nothing is configured: 0 WhatsApp connections, 0 templates and 0 clinic settings in the development database, no Meta keys in `.env`, no public HTTPS address for callbacks, no consenting recipient | Section 6, steps B |
| 4 | Nothing is committed | Committing needs your approval. Until then these results are tied to a file fingerprint, not a commit | Section 10 |

## 1. What Dental Phase 2 delivers

- **Patients and Patient 360:** directory, registration, record, timeline and documents; branch limits on timeline and gum data.
- **Appointments, Reception and Queue:** booking, reschedule, reminders, history; New Case and Repeat Case; token, call and waiting screen. The page is named Reception.
- **Doctor:** My Day, consultation with tooth chart, procedures, orders and reports, prescription, signing and follow-up.
- **Dashboards:** one per role, from one engine (details in [dental-dashboard-final-audit.md](dental-dashboard-final-audit.md)).
- **X-ray, diagnostic lab and dental lab:** department modes (own department, doctor, outside provider, not available), department work list, patient calling, camera or file upload, result back to the doctor.
- **Reports and documents:** one "All reports" list in Patient 360 and Documents.
- **Billing:** treatment and visit bills, payments, receipts, day closing with its own permissions, separate money permissions. A Clinic Admin holds no money permission until the owner gives it.
- **Patient messaging:** WhatsApp only. When WhatsApp cannot carry a message, the screens say it was not sent and why.

Physiotherapy was not changed. New Case and Repeat Case workflows were not changed.

## 2. Two workstreams and file ownership

Two sessions worked in one checkout: this one (Clinic and Dental) and the Company Portal session. The Company session replied **FINISHED** at 11:42 on 23 Dec and gave its own list (230 paths), which matches. Its list and the full inventory are preserved. It started a new feature afterwards (section 4).

| Owner | Modified | New | Deleted | Total |
|---|---|---|---|---|
| Clinic and Dental | 395 | 524 | 57 | 976 |
| Company | 121 | 117 | 0 | 238 |
| Shared by both | 3 | 0 | 0 | 3 |
| **All** | **519** | **641** | **57** | **1,217** |

Counted at 11:49 on 23 Dec, every new file inside new folders included. Ownership comes from session logs (608 paths), the Company session's own list (227), removal commands (57), reading the diff (4), one earlier Company session log, and the folder a file is in (319: screenshots, documents and bulk-written files).

Every uncommitted path, with its git status, owner and how the owner was established, is in [dental-phase-2-file-inventory.csv](dental-phase-2-file-inventory.csv). "Session record" means a session's own log shows it writing the file. "Location" means no log names it (bulk scripts, screenshots) and it was assigned by the folder it is in.

**Deletions (57), all from Clinic work, none blind:**

| Files | Removed by |
|---|---|
| 51 old patient screens, the old front-desk queue row, the SMS channel stub | This session, in the patient rebuild (17 and 21 Dec) and the WhatsApp-only fix (23 Dec) |
| `Admin/Rooms.tsx`, `Settings/Holidays.tsx` (both moved into the branch page), `SeedPackageService.php` | The Clinic and Branch rebuild session, 14 and 15 Dec |
| `CommandCenter/Index.tsx` | The dashboard session, 16 Dec |

No route, page render or import still points at any of them.

## 3. Integration decisions

No code had to be changed to integrate. In the four shared files the two sessions' changes sit in separate places, and both are kept.

| File | Clinic and Dental part | Company part | Decision |
|---|---|---|---|
| `routes/web.php` | New clinic routes: password code, dashboard preferences, day closing, department work, patient cover and merge, appointment edit, history and reminders, team and sign-ins, branches, holidays, prices, fees | `can:cs.overview.view` (2 routes), `can:cs.contracts.manage` (12 routes) | Keep both |
| `app/Providers/AppServiceProvider.php` | None | Four `Gate::define` rules for Customer Success | Keep |
| `resources/css/app.css` | `.clinic-apple` and `.apple-sheet` styles | One line importing `company-content.css`, whose rules are scoped to Company pages | Keep both |
| `app/Models/User.php` | Clinic permission implication | None (only read) | Keep |

Checks on the combined tree: 1,017 routes, no duplicate names, no route pointing at a missing controller or method, every gate resolves, all 201 rendered pages have a page file.

Found and left alone: two `route()` names that do not exist (`company.crm.index`, `company.finance.index`) in `resources/js/components/enterprise-system`, unchanged since 29 Sep and part of neither workstream.

The Company session changed one assertion in `MarketingIntegrityTest` from `moduleRail` to `useModuleRail`, the renamed hook that itself calls `moduleRail()`. Reviewed: it follows the rename and does not weaken the test.

## 4. Final verification

**What was tested:** the folder as it stood at 11:43 on 23 Dec, after both sessions had reported finished. 3,979 files were fingerprinted; HEAD `c329b7c`, nothing staged.

| Run | Result |
|---|---|
| Full regression (SQLite), 11:43 to 12:05 | 6,591 tests: **6,582 passed, 0 failed, 9 skipped**; 46,779 assertions |
| of which Dental and Clinic | 2,869: 2,867 passed, 2 skipped |
| of which authorization and tenant isolation | 1,119: all passed |
| of which payment and billing | 585: all passed |
| of which WhatsApp and patient messages | 175: all passed |
| of which Company, CRM and Marketing | 3,238: all passed |
| MySQL concurrency, 12:05 to 12:19 | **51 of 51**; 1,855 assertions |
| Three WhatsApp retry tests added during the run | Passed on their own (that file: 11 of 11). The full run holds the file's 8 earlier tests |
| TypeScript | 18 errors, all older, all in `resources/js/ovs` |
| Production build | Passes |

The "of which" rows are picked by test file name and overlap each other.

**The 9 skipped** are older than this work: 7 master-area tests ("routes moved to /company"), 1 patient-search test that runs only on MySQL, 1 virus-scan test that needs a real ClamAV service.

Earlier in the day one Company test failed (a renamed hook) and 15 returned 403 while that session was still editing. All pass in this run. No assertion was weakened and no test skipped to get there.

**What changed after the run, and is not verified.** From about 12:08 the Company session has been building a new feature (a Super Admin Command Center) in the same folder, and was still doing so at 15:25: new services, a controller, a route group, a permission gate, a scheduled heartbeat and tests; some Company methods made public; `routes/web.php`, `AppServiceProvider.php` and `routes/console.php` added to. In those three shared files it removed or replaced no verified line. None of this is Dental code, and **none of it is covered by the figures above.**

The verified folder can still be rebuilt exactly: restoring the 11:39 backup (section 9) gives all 3,978 source files with the tested fingerprint (the 3,979th is a local SQLite file that git ignores).

## 5. Patient communication and tenant isolation

- **One path out.** Every patient message goes `PatientMessaging` → `NotificationService` → `ClinicWhatsApp` → `SendClinicWhatsAppMessage`. `NotificationService` refuses SMS, and anything but WhatsApp to a patient.
- **No other route to a patient.** Every `Mail::` call goes to staff, owners, sales leads, company users or support reporters. No SMS provider, key, job or channel exists. No public page or view mentions SMS. The `ReminderService` class that could pick a channel has no caller.
- **What staff see.** Skipped and failed messages carry the reason. The payment screen and the patient's history agree in six states (tested). Old records marked delivered on another channel are shown as not sent, and were not altered.
- **Webhook** (`ClinicWhatsAppWebhookTest`). A wrong or missing signature is refused; production with no app secret refuses everything (staging too, by the same code). A replayed callback is processed once. A status only updates a message sent on the same number. A reply reaches only the clinic it answers, or none. Only a signed reply can change a booking.
- **Failure and retry** (`ClinicWhatsAppEngineTest`, against a faked Meta). Three attempts, waiting 60 then 300 seconds, then failed with Meta's reason; a rate limit waits as long as Meta asks and uses no attempt; a job that runs again after sending sends nothing. The waits, the rate limit and the repeated job had no test until 23 Dec; three were added.
- **Fake answers from Meta** need `META_SANDBOX=true` and a local or test environment. It is not set here, and staging and production always talk to Meta.
- **Limit.** A record the first release marked delivered *on WhatsApp* cannot be told apart from a real send. No production server has existed, so no real clinic has such rows.

## 6. Closing the external blockers

### A. Real phone and camera (about 30 minutes)

Do this while the Company session is idle: the command serves the live folder, which holds its unfinished work. On the PC, in a new PowerShell window, using the preserved QA database:

```powershell
cd C:\Projects\oralcares-saas\public; $env:DB_DATABASE='oralcares_restore_check_20261222'; php -S 0.0.0.0:8000 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
```

**Use this command, not `php artisan serve`.** `artisan serve` does not reliably pass `DB_DATABASE` on to the server, which could then use the development database. The command above was checked: it reads the QA database, and the login page and its assets load.

Allow it on the **private** network only if Windows asks. Find the PC's address with `ipconfig`, then open `http://<that address>:8000/clinic/login` on a phone on the same Wi-Fi. Logins exist for owner, admin, dentist, reception, billing, X-ray, lab and dental lab; their password is in `C:\Projects\oralcares-backups\dental-phase-2-evidence-2026-12-23\7-phone-test\qa-accounts-seed.php`. All three departments are already set to "our own", and the QA database has no WhatsApp connection, so nothing can be sent to anyone. Stop with Ctrl+C and close the window afterwards. While it runs, a test copy of the app is open to your local network.

It has not been tried from a phone.

| Check | Pass when |
|---|---|
| New Case and Repeat Case | Saved, token shown, nothing cut off or overlapping |
| Appointment book and reschedule | Works by thumb |
| Consultation: tooth chart, procedure, prescription, sign | Signs; bottom bar never covers a button |
| Bill, payment, receipt | Receipt opens |
| Department work: take a photo, send to doctor | **The camera opens**, the photo appears for the doctor |
| Documents: add a file | Camera or gallery offered, file opens afterwards |

### B. Real WhatsApp through Meta

Needed from you: a Meta WhatsApp Business number with its permanent token and app secret (`META_WHATSAPP_APP_SECRET`, `META_WHATSAPP_CLINIC_VERIFY_TOKEN`), approved templates, a public HTTPS address for `/webhooks/clinic-whatsapp` (a staging server or a tunnel you approve), and a recipient who has agreed to be messaged.

| Step | Pass when |
|---|---|
| Connect the number in a test clinic's WhatsApp settings | Status active |
| Book an appointment for the consenting number | Message arrives; the record moves sent → delivered → read |
| Send with a template Meta has not approved | Shows failed with the reason; no SMS or e-mail |
| Switch the sender off and book again | Shows not sent, with the reason |

## 7. Database and migration status

- Development database: 453 migration files, all run, none pending. The nine approved migrations ran on 22 Dec after a backup. **No migration was created or run since.**
- After all test runs, all 351 tables have the same checksum as at the morning handover (314,231 rows). Against the snapshot taken right after the migrations, the only row-count change is sign-in sessions (3 to 7), and the 20 content-hashed tables are identical. Earlier on 23 Dec one difference appeared and is part of both later fingerprints: a one-hour cache entry written about 10:49 by a developer tool (Laravel Boost), not application data.
- Temporary databases preserved: `oralcares_restore_check_20261222`, `oralcares_concurrency_test`.
- 22 migrations are not in the last push, and 11 of them also run data statements, mostly role permissions. Rehearse them on a copy of the real database before deploying, above all the separation of money permissions, the day-closing permissions, the fee version backfill and the removal of the reception discount permission.
- Nothing touched staging or production.

## 8. Security and tenant isolation

Evidence: the 1,119 authorization and tenant-isolation tests of the full run pass, among them the Patient 360 branch tests and `VisitPrivacyTest`; so do `DepartmentWorkTest`, `ClinicWhatsAppWebhookTest` and the MySQL branch and staff-seat races.

- Department lists check clinic, branch, patient reach, department permission and department mode on every action; operator screens carry no record, history or money; uploads are audited and de-duplicated; another clinic's item answers 404.
- **Virus scanning** is real only with ClamAV. Locally a stand-in is used. In production without ClamAV every upload is refused (section 9).
- Doctors reach only their own, assigned and covered patients.
- **Accepted or still open:** treatment plans, tooth chart and specialty records are visible across a clinic's branches (continuity of care). Patient 360 documents, follow-ups and messages are not branch-limited. The waiting-screen TV link cannot be revoked.

## 9. Deployment and rollback

Nothing here has been run. It needs your approval, and section 10 first.

**Deploy**
1. Back up the database and `storage/app`, and prove the backup restores.
2. `php artisan down`. Put the committed code on the server. `composer install --no-dev`, `npm ci`, `npm run build`.
3. `.env`: `APP_NAME=OralCares`, a real `MAIL_FROM_ADDRESS`, the Meta keys above, `META_SANDBOX=false`, `CLINIC_WHATSAPP_OTP_TEMPLATE` if used. Where users are already signed in, keep `SESSION_COOKIE` and `CACHE_PREFIX` as they were.
   **`MALWARE_SCANNER=clamav` with a running ClamAV service. The default refuses every upload in production, including report photos from Department work.**
4. `php artisan migrate --force`, then `php artisan security:production-check` and fix what it lists.
5. Company role grant (the CRM Manager's `view-organizations`) lives in `CompanyRoleCatalogueSeeder`. Running it is the Company workstream's open decision; review it first.
6. Queue workers as in `docs/security/production-deployment.md` (queues `critical, default, notifications, provisioning, search` and `imports, reports, maintenance`). Cron: `php artisan schedule:run` every minute, or no patient message ever leaves.
7. `php artisan up`. Check: owner, doctor, reception and billing sign-in; a booking; a bill; a queued message.
8. Per clinic: department modes, WhatsApp sender, plan entitlements `xray` and `inventory`, outside provider names.

**Roll back:** redeploy the previous commit and restore the database backup. Do not use `migrate:rollback` once real data exists.

**Recover this uncommitted work:** `C:\Projects\oralcares-backups\full-tree-2026-12-23-1139` holds a git bundle, an exact copy of every changed and new file, the list of deletions and a patch. Restore: clone `repository.bundle`, check out `wip/m0-snapshot-2026-10-22`, extract `current-files.tar` over it, delete the paths in `deleted-files.txt`. Done on 23 Dec: 1,159 of 1,159 changed and new files identical, no deleted file left. This backup is the verified code. A second one, `full-tree-2026-12-23-report` beside it, holds the folder as it was when this report was written, the Company session's unfinished work included. Both exclude `.env`, `vendor`, `node_modules`, `storage` and `public/build`. The test logs and fingerprints are in `dental-phase-2-evidence-2026-12-23\8-integrated-final`.

## 10. Commit proposal (nothing staged)

One integration commit of the **verified** code: both workstreams' code, tests, migrations and documents, plus the three added tests. It was verified as a whole and neither half was tested alone: `app.css` imports a Company stylesheet, and `routes/web.php` holds both.

**Build it from the verified backup in a separate folder, not from the live folder**, which now holds the Company session's unfinished Command Center, partly inside files this commit also needs. Leave out the 352 screenshot images. Rerun both suites on the commit before any deployment. `.env` and the backups never go in. The Command Center is committed later, after its own verification.

## 11. Known limitations

- The dental lab cannot attach a file to a case (needs a migration).
- A result corrected before review keeps the earlier text in the timeline; there is no version list.
- Doctors are told of results and lab steps in the app only.
- An outside report uploaded as a file, and the doctor's own X-ray capture, were not rechecked by hand.
- Switches in Settings and Roles, and name links in Reception and Lab lists, are small tap targets on phones.
- There are no automated front-end tests.

---

# Historical record

## Earlier verification, 23 Dec 2026 morning (superseded by the sections above)

### Verdict: NOT READY FOR PHASE 2 CLOSURE

The automated checks pass. Closure is blocked by checks that need a device or a live account, none of which has been done:

| # | Blocker | What closes it |
|---|---|---|
| 1 | No walk-through on a physical phone (phone layouts were only checked in an emulated window) | 15 minutes on a real phone: New Case, consultation, billing, Department work |
| 2 | Camera capture never tried on a real device | Take an X-ray photo from Department work, and add one from Documents |
| 3 | No real WhatsApp delivery: nothing has been sent through Meta, and no delivery or read callback has come back | A connected number with an approved template, one real message, its status followed to "read" |
| 4 | Everything is uncommitted, in a checkout another session is editing at the same time, so this result cannot be tied to a commit | Stop the other work, commit the Dental files, rerun the suite on that commit |

Also not done: a walk-through on the development database, which has no clinic or patient records.

### 1. Full regression

Run on 23 Dec, after the last code change, with `phpunit.xml` (SQLite in memory).

**Run used as evidence: the complete suite on a frozen copy of the working tree** (taken 09:55, so another session's edits could not change files mid-run).

| Total | Passed | Failed | Skipped | Assertions | Time |
|---|---|---|---|---|---|
| 6,569 | 6,544 | 16 | 9 | 46,159 | 1,741 s |

| Area | Passed | Failed | Skipped |
|---|---|---|---|
| Clinic: billing, security, communication, Dental and the rest | 2,804 | **0** | 2 |
| Company, Marketing, CRM | 3,327 | 16 | 0 |
| Everything else | 413 | 0 | 7 |

**The 16 failures**, none in a file this work changed:

| Failures | Message | Cause | On the current code |
|---|---|---|---|
| 15 in `Company/CustomerSuccess/RenewalWorkspaceRebuildTest` | Expected 200, got 403 | The Company session was changing Customer Success access gates; its test file was still being updated when the copy was taken | All pass when rerun |
| `MarketingIntegrityTest` > it calls the WhatsApp line by one name everywhere | `MarketingShell.tsx` should contain `moduleRail` | The Company session moved that shell to `useModuleRail` at 09:19. Despite its name the test is about a Marketing menu, not patient messaging. It passed on 23 Dec 01:04 | **Still fails.** Not fixed: the file belongs to work in progress |

The 9 skips are older and unrelated: the Master Admin area (7), one patient wildcard search case, and the ClamAV virus-scan check.

An earlier run of the same code on the live folder (09:12) gave 6,522 passed, 13 failed, 9 skipped. The other session edited 27 files during it, including `routes/web.php`; 12 of those failures passed on rerun, and the thirteenth is the `MarketingShell` one above. That run is why the frozen copy was used.

`tsc`: 18 errors, all older, in `resources/js/ovs`; none elsewhere. `npm run build` passes.

### 2. WhatsApp-only audit

Searched `app`, `config`, `routes`, `database`, `bootstrap` and `resources`, and the package and environment files.

| Looked for | Found |
|---|---|
| SMS channel classes | None. The stub `SmsChannel` was deleted in the remediation. The `NotificationChannel` enum still has an `SMS` case for stored staff preferences; no channel is registered for it |
| SMS provider packages or settings (Twilio, MSG91, Vonage and others) | None. One code comment in an old migration mentions Twilio |
| SMS jobs and notification routes | No job sends SMS; no `toSms` or `routeNotificationForSms` |
| SMS fallback conditions | None. `queueNotification` throws for `sms`, and for anything but WhatsApp to a patient. The payment gateway is told not to text |
| Patient preferred channel `sms` | Not offered on any screen. Still accepted by the registration and update requests, so an old record keeps it when edited. Nothing reads it to send. The record now shows "SMS (not used)" |
| Screens that say SMS will be sent | One, fixed: the registration consent switch said "WhatsApp, SMS, email" |
| Staff alert preferences | Email and WhatsApp only |
| Remaining uses of the word | Company notification log labels and developer feature flags (another area, not patient messaging); the old `resources/js/ovs` components |

**Defects found in this pass and fixed.** All are about what a screen says; nothing about sending, stored records, permissions or the schema changed.

| Defect | Where |
|---|---|
| Consent wording named SMS and e-mail | Patient registration |
| A record the first release (20 July) marked `delivered`, on SMS or any other channel, read as sent. That release sent nothing | Message centre Sent list and count, appointment reminders, follow-up board, visit screen |
| A skipped follow-up reminder read "Reminder goes out" | Follow-up board |
| A waiting message read as going out while WhatsApp could not send it | Message centre ("Will go on their own"), appointment reminders, follow-up board |
| The same message read "skipped" on the payment status and "failed" in the patient's history | Patient history and message centre now say "skipped" when WhatsApp never attempted it |

**Confirmed, by test.**
- No patient message can be queued or sent by SMS (`WhatsAppOnlyTest`).
- WhatsApp off or its number down ends skipped, with the reason; a refused send ends failed (`WhatsAppOnlyTest`, `PatientMessageDeliveryStatusTest`).
- Payment status and patient history agree in six states: not set up, own number not connected, no approved template, no agreement, refused by WhatsApp, sent. Where the sender or the patient stopped it, both give the same reason (`ReceiptAndPaymentMessagesTest`).
- Old records keep their channel, status and time; they are only shown differently. No preference or record was deleted or rewritten.
- Tenant isolation is unchanged: `ClinicWhatsApp` and its webhooks were not touched, and their tests pass.

One limit: a record the July release marked as delivered **on WhatsApp** was also only simulated, and cannot be told apart from a real one. No clinic has ever run this live, so only development copies can hold such rows.

### 3. MySQL concurrency

**Final run: 51 passed, 0 failed, 0 skipped** (1,855 assertions, 877 s), `phpunit.mysql.xml`, isolated database `oralcares_concurrency_test`, on the same frozen copy. Real MySQL, separate worker processes, row locks held to force the overlap.

Two different things, kept apart:

- **Test expectation corrections (18 tests).** They acted as a Clinic Admin, who holds no money permission, so they were refused before any race happened. The actor was changed to Billing Staff, Reception (desk collect, day closing), or a member the owner gives the expense permission through a custom role. In the money race file the shared cashier changed, so tests that already passed also act as Billing Staff now. Three expense tests also needed the permission rows created in the emptied test database.
- **Actual concurrency verification (all 51).** With the right actors the requests get past authorization and really collide. No concurrency, locking, idempotency or duplicate-payment defect was found, and no application code was changed for these failures.

Confirmed:
- **No permission was given to Clinic Admin**, to Billing Staff or to any role. Two Clinic Admin requests were added to one race test and expect 403.
- **No assertion was removed or loosened and no test skipped.** Compared with the copies taken before editing: the same number of tests and assertion calls, no `skip` or `todo`, and one line changed, which now checks two more refusals.

| # | File | Test | Final run | Actor corrected |
|---|---|---|---|---|
| 1 | BranchRaceTest | branches added at once never exceed the plan limit with data set "dataset "one place left, two requests"" | pass |  |
| 2 | BranchRaceTest | branches added at once never exceed the plan limit with data set "dataset "two places left, four requests"" | pass |  |
| 3 | ClinicMoneyRaceTest | two refunds at once that are each fine but together exceed what was collected refund once | pass |  |
| 4 | ClinicMoneyRaceTest | two full refunds at once refund the bill once and mark it refunded once | pass |  |
| 5 | ClinicMoneyRaceTest | two valid partial refunds at once are both recorded, with their own numbers | pass |  |
| 6 | ClinicMoneyRaceTest | the same refund request sent twice at once with one key refunds once, and the second is turned away while the first is still saving | pass |  |
| 7 | ClinicMoneyRaceTest | a refund retried after its answer was lost gets the first result, not a second refund | pass |  |
| 8 | ClinicMoneyRaceTest | a refund key is bound to its bill: reused on another bill it is refused, and a new key refunds normally | pass |  |
| 9 | ClinicMoneyRaceTest | a refused refund frees its key, so the same form can be sent again with a smaller amount | pass |  |
| 10 | ClinicMoneyRaceTest | refunds on two different bills at once get different refund numbers | pass |  |
| 11 | ClinicMoneyRaceTest | a refund and a collection on one bill at once leave the bill, its rows and the day's cash in agreement | pass | Yes |
| 12 | ClinicMoneyRaceTest | the same payment form sent twice at once with one key takes one payment, and the second is turned away while the first is still saving | pass | Yes |
| 13 | ClinicMoneyRaceTest | the desk's Collect Payment request sent twice at once with one key takes one payment | pass | Yes |
| 14 | ClinicMoneyRaceTest | a payment retried after its answer was lost gets the first result, not a second payment or receipt | pass | Yes |
| 15 | ClinicMoneyRaceTest | a request whose worker died after claiming its key is refused on retry rather than charged again (fail-safe, not self-healing) | pass | Yes |
| 16 | ClinicMoneyRaceTest | two legitimate payments on one bill at once, each with its own key, are both taken with their own receipts | pass | Yes |
| 17 | ClinicMoneyRaceTest | two different keyed payments that together exceed the amount due take one, and the refused one's key can be used again | pass | Yes |
| 18 | ClinicMoneyRaceTest | payments on two different bills at once get different receipt numbers | pass | Yes |
| 19 | ClinicMoneyRaceTest | every place the clinic reads its money from agrees after every payment and refund, and nothing is counted twice | pass | Yes |
| 20 | ClinicMoneyRaceTest | a payment whose worker is killed mid-transaction leaves a claim that is refused while fresh, taken over once stale, and never charged twice | pass | Yes |
| 21 | ClinicMoneyRaceTest | a refund whose worker is killed mid-transaction is recovered the same way and refunds once | pass |  |
| 22 | ClinicMoneyRaceTest | a worker thought dead that is in fact alive cannot add a second payment once its claim was taken over | pass | Yes |
| 23 | ClinicMoneyRaceTest | collecting from the patient's billing section at once, through its own pay link, takes both payments and the section reads back the rows | pass | Yes |
| 24 | ClinicMoneyRaceTest | day closing recorded while a payment is still saving counts only what was committed, and the late payment is in the figures of the day | pass | Yes |
| 25 | DatabaseGuardTest | a connection to another database is refused, by what the server reports | pass |  |
| 26 | DatabaseGuardTest | a SQLite connection is refused | pass |  |
| 27 | DatabaseGuardTest | an unexpected server, or no expected server at all, is refused | pass |  |
| 28 | DatabaseGuardTest | the restricted account cannot reach the development database | pass |  |
| 29 | DatabaseGuardTest | cleanup runs nothing when the guard refuses the connection | pass |  |
| 30 | DatabaseGuardTest | the default connection is the isolated database, as the restricted account | pass |  |
| 31 | FinancialRaceTest | the same expense paid twice at once is paid once | pass | Yes |
| 32 | FinancialRaceTest | two sole-owner direct payments at once pay once | pass |  |
| 33 | FinancialRaceTest | an approval and a rejection at once leave one decision | pass | Yes |
| 34 | FinancialRaceTest | a rejection and a payment at once never pay a rejected expense | pass | Yes |
| 35 | FinancialRaceTest | two collections at once never take more than is due | pass | Yes |
| 36 | FinancialRaceTest | two adjustments at once never write off more than is due | pass |  |
| 37 | FinancialRaceTest | concurrent requests do not get past branch or clinic authorization (request-level overlap) | pass | Yes |
| 38 | InventoryRaceTest | two uses of stock at once that together exceed what is held take one and refuse the other, and the batch never goes negative | pass |  |
| 39 | InventoryRaceTest | two uses that both fit are both recorded, and the batch holds exactly what is left | pass |  |
| 40 | InventoryRaceTest | the same use request sent twice at once with one key takes the stock off once | pass |  |
| 41 | InventoryRaceTest | two deliveries into the same batch at once are both added | pass |  |
| 42 | InventoryRaceTest | a use and a correction at once leave the batch equal to the sum of its movements | pass |  |
| 43 | PaymentRaceTest | simultaneous attempts to pay one bill record the money once with data set "dataset "one form sent three times"" | pass |  |
| 44 | PaymentRaceTest | simultaneous attempts to pay one bill record the money once with data set "dataset "one bank reference entered three times"" | pass |  |
| 45 | PaymentRaceTest | simultaneous attempts to pay one bill record the money once with data set "dataset "no reference at all"" | pass |  |
| 46 | PaymentRaceTest | two different payments that together exceed the balance cannot both be taken | pass |  |
| 47 | PaymentRaceTest | two part payments that fit the balance are both taken and raise one invoice | pass |  |
| 48 | PaymentRaceTest | one bank reference sent to two bills at once is recorded once | pass |  |
| 49 | StaffSeatRaceTest | doctor logins reactivated at once never exceed the plan with data set "dataset "one seat free, three requests"" | pass |  |
| 50 | StaffSeatRaceTest | doctor logins reactivated at once never exceed the plan with data set "dataset "no seat free, two requests"" | pass |  |
| 51 | StaffSeatRaceTest | staff logins reactivated at once never exceed the staff or the total seats | pass |  |


### 4. Files, database and git

**Files changed by the Dental remediation and this pass**

| Kind | Files |
|---|---|
| Application | `FollowUpBoardController`, `MessageCentreController`, `Models/Notification`, `NotificationServiceProvider`, `AppointmentReminders`, `PaymentMessages`, `ChannelResolverService`, `PatientMessaging`, `VisitAutomation`, `NotificationService`, `Patient360Sections` |
| Deleted | `app/Shared/Notification/Channels/SmsChannel.php` (a stub that logged "sent"; recoverable from git) |
| Screens | `VisitSteps.tsx`, `FollowUps/Index.tsx`, `Messages/Index.tsx`, `Patients/Create.tsx`, `patient360/record/RecordOverview.tsx` |
| Tests | `ClinicMoneyRaceTest`, `FinancialRaceTest`, `ReceiptAndPaymentMessagesTest`, `PatientMessageDeliveryStatusTest`, `WhatsAppOnlyTest` (new), `FollowUpBoardTest`, `ClinicWhatsAppEngineTest`, `CommunicationHubTest`, `NotificationEngineTest` |
| Documents | this report, the closure report, the migration verification note |

`.claude/launch.json` had a temporary server entry, since removed. `public/build` was rebuilt (not in git). Assertions that expected the old SMS fallback were replaced with WhatsApp-only ones. `FollowUpBoardTest` now sets up a working WhatsApp so that its original "scheduled" assertion stays as it was.

**Other changes in the working tree that are not from this work:** the Company portal files, which another session is editing now; the earlier removal of 55 old Clinic pages; and the deletion of `app/Services/SeedPackageService.php`, made before this remediation.

| Check | Result |
|---|---|
| Migrations created or run | None. No migration file is newer than 22 Dec 01:20; the development database is at 456 migrations, batch 228, as after the approved run |
| Development database | Unchanged by this pass: all 351 tables have the same row count and `CHECKSUM TABLE` before and after. Since the 22 Dec migration the only difference is 4 anonymous session rows from that night's smoke check |
| Staging or production | No access. Database commands went to `127.0.0.1:3307`; the suite uses SQLite in memory |
| Commits and pushes | None. Nothing staged; last push 12 Dec |
| Temporary databases | `oralcares_restore_check_20261222` and `oralcares_concurrency_test` both kept. The restore copy holds browser test data, including four old SMS rows now marked skipped |

---

## Earlier verdict (historical, 22 Dec): not ready

The code and tests are in good shape. Closure is blocked by approvals and checks that were not possible or not done (sections 10 and 11). **The closing round of 22 Dec (Reports/Documents, X-ray calling, phone and tablet walks, role matrix, migration review) is written up in [dental-phase-2-closure-report.md](dental-phase-2-closure-report.md); where the two differ, the closure report is the later one.**

## 1. Module-by-module status

| Module | Status |
|---|---|
| Dashboard (Phase 1) | Closed, not touched |
| Patient Management, Appointments, Reception, Queue | Complete (earlier reports) |
| Doctor consultation | Complete; now holds orders and reports inside the visit |
| Patient 360 | Complete; gum data and timeline entries are branch-limited |
| Treatment, Billing, Branch operations, Reports | Complete for what exists (screens load, no defects found; see section 4) |
| X-ray, diagnostic lab, dental lab workflow | **New this round:** department modes, work lists, notifications |
| Department configuration | **New:** Settings, Departments |
| Unified Reports/Documents list | **Built in the closing round**: Patient 360, Documents, "All reports" (closure report, section 2) |

## 2. Existing functionality preserved

The order lifecycle (`ClinicalOrderService`: ordered, collected, resulted, reviewed, cancelled), the dental lab case lifecycle (`LaboratoryWorkflowService`), document intake and the imaging screens were reused. One order system serves doctor-operated, department-operated and outside-provider work; only the operator differs. Nothing was deleted. Draft recovery, signing, amendments and historical protection were not changed; the full suite below includes their tests.

## 3. New functionality

- **Department modes** for X-ray, diagnostic lab and dental lab: our own department, the doctor, an outside provider, or not available (Settings, Departments; stored in `clinics.staff_config`, no migration). A clinic that chooses nothing keeps the old behaviour (the doctor does it), so a one-doctor clinic needs no extra logins.
- **Not available** stops ordering (refused with a clear message). **Outside provider** names the provider on each order.
- **Department work list** (`/clinic/department-work`): each tab only for a member whose role holds that department's permission (`imaging.manage`, new `diagnostics.manage`, new `dental_lab.manage`) and only when the department is "our own". Shows patient name, UHID, age, sex, the order, tooth or site, urgency and the doctor's instructions; no record, history, money or patient directory. Orders limited to the member's branches (and, for a doctor, their patients).
- **Imaging and lab:** start, then send to the doctor with a result, files or both (camera capture on phones). Files are scanned and stored first; the order moves only after they are stored. The same file sent twice is stored once. The file is linked to patient, visit, order and tooth. The doctor gets an in-app notification and reviews as before; after review nothing can be changed.
- **Dental lab:** statuses now include design and dispatched. The lab takes: order received, design, in progress, ready, dispatched. The clinic then receives and fits. Cases stay linked to the treatment and patient after the consultation is signed. The requesting doctor is notified when the case is ready or dispatched.
- **In the visit:** "Orders and reports" shows this patient's orders (own branches), what is waiting and which reports arrived, and places a new order for the chosen tooth. Only departments the clinic offers are listed.
- **Safety:** the same investigation cannot be ordered twice while open in one consultation; a bug that made the X-ray operator unable to file after "images taken" was fixed.

## 4. Desktop, tablet and mobile results

Browser audit on a throwaway SQLite copy (seeded test data), pages loaded in a hidden frame at 360, 390, 430, 768, 1024 and 1440 px. Checked: page loads, no horizontal overflow, no error page, touch targets under 28 px at phone widths.

| Login | Pages | Widths | Result |
|---|---|---|---|
| Dentist | 12 | all six | 0 overflow, 0 errors |
| Reception | 8 | all six | 0 overflow, 0 errors |
| Billing | 4 | all six | 0 overflow, 0 errors |
| Owner | 11 (including the new pages) | all six | 0 overflow, 0 errors |

Earlier in the day: owner 70 pages at 375/768/1440, dentist 23 pages, reception 11, billing 10, clinic admin 8.

Phone layout, second pass (your report that cards differ in size and sit on top of each other): the visit section strip no longer floats over content on phones; the "To pay / Next" bar is docked above the bottom navigation with room left under the content; the at-a-glance strip is one even list; patient header cells are equal with the last one full width; tab and lane rows scroll in one line with the open tab centred (they wrapped into uneven pills); stat cards on Patients and Billing are equal height and an odd last card spans the row. A regression of my own (scroll rows widening the page and cutting off the header on Front Desk) was found by a real-tab check and fixed; the hidden-frame check cannot see that kind of overflow, so it is not enough alone.

Front Desk: the dental Front Desk page no longer repeats the Dashboard (greeting, four figures). It is named Reception (page, sidebar and owner menu), with New Case, Repeat Case, the patient flow and its side panels. The Dashboard itself was not touched. Dental Physio desk unchanged.

Fixed earlier: phone sign bars covering the bottom navigation (visit, patient form, new patient, settings form); the visit section row not scrolling to the current part; truncated at-a-glance values; "Start again" tap height; a new order defaulting to lab instead of imaging.

By hand on a phone-size window: department work list, start and send result, doctor's notification bell, "Orders and reports" in the visit, placing an order. (The closing round added the odontogram, prescription, billing and payment, registration, appointments and queue; only the camera remains untested.)

Small tap targets still present: switch toggles in Settings and Roles (24 px), name links in the Reception and Lab lists (about 20 px).

## 5. Roles and permissions

Covered by `DepartmentWorkTest` and the existing role tests: an imaging-only member cannot open the patient record, the orders page or billing, and cannot work the lab tab; a doctor has no department list when the department is not "our own"; only someone with `settings.manage` changes modes. Reception, billing, admin and dentist pages were walked in the browser (403 only where the role has no access).

There is no built-in "X-Ray Operator", "Lab Staff" or "Dental Lab Staff" role template: the owner makes each as a custom role (Roles and permissions) with the matching permission. A custom role with no standard role was used in the tests.

## 6. End-to-end workflows (all executed)

| Workflow | Where | Result |
|---|---|---|
| A. One-doctor clinic: order, result, review; no department list | `DepartmentWorkTest` | Pass |
| B. Departments: X-ray image with file, lab result, dental lab steps after signing; doctor notified, doctor reviews | `DepartmentWorkTest` | Pass |
| C. Outside provider: provider named on the order, report filed by the doctor | `DepartmentWorkTest` | Pass (report entered as text; an outside report as a file uses the existing order page upload, not retested) |
| D. Mobile: operator and doctor flows on a phone-size window | Browser, by hand | Pass for the screens listed in section 4 |
| E. Security: other branch, other clinic, wrong permission | `DepartmentWorkTest`, `Patient360*BranchTest`, `VisitPrivacyTest` | Pass |
| F. Record integrity: drafts, signing, amendments | existing suites | Pass in the full run |

## 7. Regression (historical, 22 Dec)

Closing round, full suite on the final code: **6,489 passed, 1 failed, 9 skipped** (46,002 assertions, 1,660 s); the one failure was another worker's half-written Company test, which passes on its own (35 passed). Earlier in the day, on the PHP code of that time: **6,475 passed, 9 skipped, 0 failed** (45,664 assertions, 1,644 s). Before that run, three tests of mine had failed (lists that did not know the new navigation entry and permissions) and were fixed. The suite was not rerun after the last screen-only edits; those are checked in the browser (see `dental-dashboard-final-audit.md`).

`npm run build` passes. TypeScript: 18 errors, all older, in `resources/js/ovs`. There are no automated frontend tests.

## 8. Security and tenancy

Fixed this session: Patient 360 timeline and gum data branch limits, visit-page history, draft storage and history encryption (earlier reports). New: department lists check clinic, branch, patient reach, department permission and department mode on every action; operator payloads carry no record, history or money; uploads are scanned, audited and de-duplicated. An item of another clinic or branch answers 404.

Still open and decided as continuity of care (not restricted): treatment, plans, tooth chart and specialty records across branches. Not branch-limited: Patient 360 documents, follow-ups, messages.

## 9. Bugs and defects found and fixed this round

Wrong namespace in a new controller that returned 500 while a test still passed (caught by asserting the redirect); the operator unable to file after "images taken"; "Orders and reports" did not open when tapped; the sign bar covering navigation.

## 10. Pending migrations and deployment

The development database has **9** pending migrations on 22 Dec (read with `migrate:status`; the two company-side ones listed in `DENTAL-PHASE-2-FINAL-COMPLETION-REPORT.md` have since been run by someone else). Each is explained in the closure report, section 9. They are the eight earlier clinic ones plus the new `2026_12_22_090000_add_department_work_clinic_permissions`. None was run on it. The new one adds `diagnostics.manage` and `dental_lab.manage` and gives them to the Clinic Admin role; without it existing admins do not hold them (owners do). Take a backup first; restore it to roll back. Production and staging were not touched. A QA copy was migrated and seeded on a scratch SQLite file only.

Also needed: plan entitlements `xray`, `inventory`; a queue worker; WhatsApp sender setup; outside-provider names entered in Settings.

## 11. Not done or not verified

- ~~Unified patient Reports/Documents page~~ and ~~operator patient calling~~: built in the closing round (see the closure report). The dental lab still cannot attach a file to a case (no link column; needs a migration).
- **Report versions:** a result corrected before review keeps the earlier text in the timeline; there is no version list screen. Files are never overwritten.
- **Notifications** are in-app only for results and lab steps; WhatsApp to doctors was not added.
- External report file upload and the doctor's own X-ray capture were not re-tested this round.
- Interactive checks: the odontogram, prescription, billing and payment, reception, appointments and the department screens were clicked through on a phone in the closing round. **Still not done: real camera capture, a real device.**
- No real WhatsApp (Meta) send; the TV display link cannot be revoked.
- Everything is uncommitted.

## Dashboard architecture (final, 22 Dec)

One main dashboard per role, from one engine: the owner and administrator Command Center (the Dashboard, with no row of buttons above the figures and an order of figures, money, work, people, alerts); the doctor's My Day (complete: day, pending work, results, follow-ups, lab, covering, treatments, own numbers); Reception's Dashboard; Billing's Dashboard; and department dashboards for the lab, dental lab and X-ray. The Front Desk is the Reception work page, not a dashboard. The Waiting Room TV is a separate signed-link screen. Details, role-by-role results and open items: [dental-dashboard-final-audit.md](dental-dashboard-final-audit.md).

The dashboard changes added a permission migration (`2026_12_22_090000_add_department_work_clinic_permissions`) to the pending list; none was run. Pint was run once over `app` and `tests` after the dashboard changes, which may have restyled files other work had already touched (style only).

## Remediation, 23 Dec 2026, first round (historical): WhatsApp only, and the MySQL concurrency failures

Phase 2 is **not** declared closed by this section. Nothing was committed or pushed; no migration was created or run; the development database was not touched.

### A. Patient messaging is WhatsApp only

**What was wrong.** When WhatsApp could not carry a message, `PatientMessaging::channelFor` picked SMS, then e-mail, then in-app. The visit screen showed "Waiting to go · SMS". Nothing was transmitted (no SMS provider), but the pilot rule was broken and a doctor could think the patient would be told.

**Every path to a patient, and what it does now.** All automatic messages are queued by one method (`PatientMessaging::send`), which now always writes `whatsapp`.

| Path | What causes it | When WhatsApp cannot carry it |
|---|---|---|
| Appointment confirmed, moved, cancelled, missed | Booking changes | Skipped or failed with the reason |
| Appointment reminders (day before, second reminder) | Scheduled | Same |
| Check-in token, called in | Reception and queue | Same |
| Follow-up reminder and "due today" | Follow-ups | Same |
| Visit finished: feedback, after-visit check, care instructions, plan waiting, treatment stage | Signing a visit | Same |
| Prescription ready, lab work ready, report ready | Prescription, lab, results | Same |
| Bill, payment received, receipt, payment due and overdue | Billing | Same |
| Physiotherapy next session, balance, package expiry | Sessions and packages | Same |
| Birthday | Daily schedule | Same |
| Sent by hand (Print & Send, message centre) | Staff | Only offered when WhatsApp can carry it |
| Due-message job | `DispatchDuePatientMessages` | Skipped or failed; never re-routed |
| Retry and resend | Message centre, payment messages | WhatsApp only, only for failed deliveries |
| WhatsApp send job with backoff | `SendClinicWhatsAppMessage` | Ends `failed` with the reason |
| `ReminderService` (no caller outside tests) | - | A patient resolves to WhatsApp only |
| Staff notification engine | Internal alerts | The SMS channel is no longer registered; its stub class is deleted |
| Payment links (Razorpay) | - | Already told not to text or e-mail |

**Statuses.** WhatsApp off for this message: `skipped`, "WhatsApp is off for this message." Own number not connected: `skipped`, with that reason; the shared number is not used instead. No approved template, no mobile number, or no agreement: `failed`, with the reason (as before). A send the provider refuses: `failed` after retries.

**Guards.** `NotificationService::queueNotification` refuses `sms` for anyone, and anything but WhatsApp for a patient. A test fails if application code names an SMS channel outside the places that refuse it, read old records or hide it.

**Screens.** The visit panel says "WhatsApp" only when WhatsApp can carry the message now; otherwise "Not sent", with the reason or "WhatsApp cannot send it now, so it will not go unless that changes". It also shows delivered and sending correctly (before, both read "Not sent"). The patient's Communication list shows a waiting message as WhatsApp. An old timeline entry reads "SMS (not used, not sent)".

The payment message status says "not on WhatsApp" (or skipped, with the reason) rather than "waiting" when WhatsApp cannot carry it, and the patient's message list says why a waiting message will not go.

**History.** No row was deleted or rewritten. A message an earlier version queued as SMS and still waiting is moved to WhatsApp when it comes due, then sent or skipped by the normal rules. On the temporary copy, four such rows became `skipped`, "WhatsApp is off for this message."

**Tenant isolation** is unchanged: a clinic's own number is used only by that clinic (`ClinicWhatsAppEngineTest`, `ClinicWhatsAppWebhookTest`, the message-log tests).

**Left as it was, for your decision:** a patient's stored "preferred channel" can still hold `sms` on old records and is accepted by the registration request. The screens do not offer it and it sends nothing.

**Tests.** New `WhatsAppOnlyTest` (6). Updated because they expected the old fallback: `PatientMessageDeliveryStatusTest`, `ClinicWhatsAppEngineTest` (one case), `CommunicationHubTest` (two), `NotificationEngineTest` (the SMS case now asserts nothing is sent). `ReceiptAndPaymentMessagesTest` gained the skipped-message case.

### B. The 18 MySQL concurrency failures

**Cause.** The race tests acted as a Clinic Admin, who has held no money permission since the 16 Dec change (`ClinicPermission::money()`), so requests were refused with 403 before any race. The tests were last written on 10 Dec. **No genuine concurrency, locking, idempotency or authorization defect was found: no application code was changed for part B.** Clinic Admin was given nothing.

**Actors now used:** Billing Staff for payments; Reception for the desk's collect and for day closing; a member the owner gives `expense.approve` / `expense.manage` through a custom role for expenses. No assertion was removed or loosened and no test skipped. One test gained two assertions (a Clinic Admin is refused a payment and an expense payment).

| # | Test | Failure message before | Root cause | Class |
|---|---|---|---|---|
| 1 | Money: a refund and a collection on one bill at once | Worker 1 stopped before every worker blocked (403) | Admin cannot collect | Outdated authorization assumption |
| 2 | Money: the same payment form sent twice with one key | Timed out waiting for every worker blocked | Both refused before the lock | Same |
| 3 | Money: the desk's Collect Payment sent twice with one key | Timed out waiting for every worker blocked | Same | Same |
| 4 | Money: a payment retried after its answer was lost | Invalid expectation value type (success was null) | Refused, so no success text | Same |
| 5 | Money: a worker died after claiming its key, retry refused | Expected "This is still being saved…", got "" | 403 has no form message | Same |
| 6 | Money: two legitimate payments on one bill | Worker 0 stopped (403) | Admin cannot collect | Same |
| 7 | Money: two keyed payments that together exceed the due | Worker 0 stopped (403) | Same | Same |
| 8 | Money: payments on two bills get different receipt numbers | Worker 0 stopped (403) | Same | Same |
| 9 | Money: every money reading agrees after each step | 0.0 does not match 400.0 | No payment was recorded | Same |
| 10 | Money: worker killed mid-transaction, claim taken over once stale | Worker 0 stopped (403) | Admin cannot collect | Same |
| 11 | Money: a live worker cannot add a second payment | Worker 0 stopped (403) | Same | Same |
| 12 | Money: collecting from the patient's billing section | Expected 200, got 403 | Admin cannot read the bill | Same |
| 13 | Money: day closing while a payment is saving | Timed out waiting for every worker blocked | Admin can neither collect nor close | Same |
| 14 | Financial: the same expense paid twice | Worker 0 stopped (403) | Admin cannot manage expenses; then, the permission row missing in the emptied test database | Outdated assumption, then test setup |
| 15 | Financial: an approval and a rejection at once | Worker 0 stopped (403) | Same | Same |
| 16 | Financial: a rejection and a payment at once | Worker 0 stopped (403) | Same | Same |
| 17 | Financial: two collections never take more than due | Worker 0 stopped (403) | Admin cannot collect | Outdated authorization assumption |
| 18 | Financial: concurrent requests do not pass branch or clinic authorization | Status map: 403 where 302 expected | Admin refused everywhere, so the other refusals in this test proved nothing | Outdated assumption; now meaningful |

**One thing noticed, not changed** (fails closed, so no money or data risk): `User::hasClinicPermissionAt` returns false for a permission that has no row in the permission table even when a custom role grants it, while `hasClinicPermission` says true. A real database has every row (seeders and migrations create them).

### C. Results of the first round (historical; do not use as current evidence)

**MySQL concurrency suite** (`phpunit.mysql.xml`, isolated database `oralcares_concurrency_test`, restricted account), final test code: **51 passed, 0 failed, 0 skipped** (1,855 assertions, 639 s). Earlier: 33 passed and 18 failed; after the actors were corrected 48 passed and 3 failed (the missing permission rows); then 51 passed.

#### All 51 tests, final run

| # | File | Test | Result |
|---|---|---|---|
| 1 | BranchRaceTest | branches added at once never exceed the plan limit with data set "dataset "one place left, two requests"" | pass |
| 2 | BranchRaceTest | branches added at once never exceed the plan limit with data set "dataset "two places left, four requests"" | pass |
| 3 | ClinicMoneyRaceTest | two refunds at once that are each fine but together exceed what was collected refund once | pass |
| 4 | ClinicMoneyRaceTest | two full refunds at once refund the bill once and mark it refunded once | pass |
| 5 | ClinicMoneyRaceTest | two valid partial refunds at once are both recorded, with their own numbers | pass |
| 6 | ClinicMoneyRaceTest | the same refund request sent twice at once with one key refunds once, and the second is turned away while the first is still saving | pass |
| 7 | ClinicMoneyRaceTest | a refund retried after its answer was lost gets the first result, not a second refund | pass |
| 8 | ClinicMoneyRaceTest | a refund key is bound to its bill: reused on another bill it is refused, and a new key refunds normally | pass |
| 9 | ClinicMoneyRaceTest | a refused refund frees its key, so the same form can be sent again with a smaller amount | pass |
| 10 | ClinicMoneyRaceTest | refunds on two different bills at once get different refund numbers | pass |
| 11 | ClinicMoneyRaceTest | a refund and a collection on one bill at once leave the bill, its rows and the day's cash in agreement | pass |
| 12 | ClinicMoneyRaceTest | the same payment form sent twice at once with one key takes one payment, and the second is turned away while the first is still saving | pass |
| 13 | ClinicMoneyRaceTest | the desk's Collect Payment request sent twice at once with one key takes one payment | pass |
| 14 | ClinicMoneyRaceTest | a payment retried after its answer was lost gets the first result, not a second payment or receipt | pass |
| 15 | ClinicMoneyRaceTest | a request whose worker died after claiming its key is refused on retry rather than charged again (fail-safe, not self-healing) | pass |
| 16 | ClinicMoneyRaceTest | two legitimate payments on one bill at once, each with its own key, are both taken with their own receipts | pass |
| 17 | ClinicMoneyRaceTest | two different keyed payments that together exceed the amount due take one, and the refused one's key can be used again | pass |
| 18 | ClinicMoneyRaceTest | payments on two different bills at once get different receipt numbers | pass |
| 19 | ClinicMoneyRaceTest | every place the clinic reads its money from agrees after every payment and refund, and nothing is counted twice | pass |
| 20 | ClinicMoneyRaceTest | a payment whose worker is killed mid-transaction leaves a claim that is refused while fresh, taken over once stale, and never charged twice | pass |
| 21 | ClinicMoneyRaceTest | a refund whose worker is killed mid-transaction is recovered the same way and refunds once | pass |
| 22 | ClinicMoneyRaceTest | a worker thought dead that is in fact alive cannot add a second payment once its claim was taken over | pass |
| 23 | ClinicMoneyRaceTest | collecting from the patient's billing section at once, through its own pay link, takes both payments and the section reads back the rows | pass |
| 24 | ClinicMoneyRaceTest | day closing recorded while a payment is still saving counts only what was committed, and the late payment is in the figures of the day | pass |
| 25 | DatabaseGuardTest | a connection to another database is refused, by what the server reports | pass |
| 26 | DatabaseGuardTest | a SQLite connection is refused | pass |
| 27 | DatabaseGuardTest | an unexpected server, or no expected server at all, is refused | pass |
| 28 | DatabaseGuardTest | the restricted account cannot reach the development database | pass |
| 29 | DatabaseGuardTest | cleanup runs nothing when the guard refuses the connection | pass |
| 30 | DatabaseGuardTest | the default connection is the isolated database, as the restricted account | pass |
| 31 | FinancialRaceTest | the same expense paid twice at once is paid once | pass |
| 32 | FinancialRaceTest | two sole-owner direct payments at once pay once | pass |
| 33 | FinancialRaceTest | an approval and a rejection at once leave one decision | pass |
| 34 | FinancialRaceTest | a rejection and a payment at once never pay a rejected expense | pass |
| 35 | FinancialRaceTest | two collections at once never take more than is due | pass |
| 36 | FinancialRaceTest | two adjustments at once never write off more than is due | pass |
| 37 | FinancialRaceTest | concurrent requests do not get past branch or clinic authorization (request-level overlap) | pass |
| 38 | InventoryRaceTest | two uses of stock at once that together exceed what is held take one and refuse the other, and the batch never goes negative | pass |
| 39 | InventoryRaceTest | two uses that both fit are both recorded, and the batch holds exactly what is left | pass |
| 40 | InventoryRaceTest | the same use request sent twice at once with one key takes the stock off once | pass |
| 41 | InventoryRaceTest | two deliveries into the same batch at once are both added | pass |
| 42 | InventoryRaceTest | a use and a correction at once leave the batch equal to the sum of its movements | pass |
| 43 | PaymentRaceTest | simultaneous attempts to pay one bill record the money once with data set "dataset "one form sent three times"" | pass |
| 44 | PaymentRaceTest | simultaneous attempts to pay one bill record the money once with data set "dataset "one bank reference entered three times"" | pass |
| 45 | PaymentRaceTest | simultaneous attempts to pay one bill record the money once with data set "dataset "no reference at all"" | pass |
| 46 | PaymentRaceTest | two different payments that together exceed the balance cannot both be taken | pass |
| 47 | PaymentRaceTest | two part payments that fit the balance are both taken and raise one invoice | pass |
| 48 | PaymentRaceTest | one bank reference sent to two bills at once is recorded once | pass |
| 49 | StaffSeatRaceTest | doctor logins reactivated at once never exceed the plan with data set "dataset "one seat free, three requests"" | pass |
| 50 | StaffSeatRaceTest | doctor logins reactivated at once never exceed the plan with data set "dataset "no seat free, two requests"" | pass |
| 51 | StaffSeatRaceTest | staff logins reactivated at once never exceed the staff or the total seats | pass |


**Full regression suite** (SQLite, `vendor/bin/pest`): 6,526 passed, 1 failed, 9 skipped (46,284 assertions, 1,713 s). It contains the payment, billing, permission, security and Dental tests.

- The one failure was caused by this remediation: with WhatsApp off, a payment's message status read "waiting" instead of "not on WhatsApp", because it was worked out from the channel, which is now always WhatsApp. Fixed in `PaymentMessages` (a skipped message also no longer reads "waiting"). The patient's message list had the same weakness for waiting messages and now says why they will not go.
- After the fix, Billing, Communication, WhatsApp, Patients, CommunicationHub and Notification were rerun: **797 passed, 1 skipped, 0 failed** (7,763 assertions). The full suite was not run a second time after this last fix.
- The 9 skipped tests were not added or changed here: the Master Admin area (7), one patient wildcard search case, and the ClamAV virus-scan check.
- `tsc`: the 18 errors that were already there, all in the old `resources/js/ovs` folder, none new. `npm run build` passed. Pint run on the changed PHP files.

**Permission checks** covered by the tests above: a Clinic Admin holds no money permission until the owner gives one and is refused a payment and an expense payment under concurrency; Billing Staff and Reception received nothing new; two simultaneous requests never record a second payment.

**Screen check** (temporary database only, Dentist, 390px): the visit's "Done for you" panel shows each message as "Not sent" with the reason while WhatsApp is off, and no "SMS" appears. Processing that copy's four old queued SMS rows left all four `skipped`.

### Still open

- Camera capture, a real phone and a real WhatsApp send are not tested.
- The temporary database `oralcares_restore_check_20261222` and the test database `oralcares_concurrency_test` are kept; say the word to drop the temporary one.
- Decisions: whether old `sms` preferred-channel values should be cleared; the earlier open items (branch limits on documents and messages, the TV link, the full mobile number in the appointment search).
