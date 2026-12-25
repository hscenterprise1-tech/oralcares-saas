# Dental Phase 2: final handover (23 Dec 2026, branch access added 24 Dec)

This is the current report. Older reports are listed in section 11.

## Verdict: NOT CLOSED

The software checks in section 4 pass. Phase 2 stays open because three mandatory real-world checks have not been run: a real phone and camera, real WhatsApp delivery through Meta, and a real ClamAV virus scan. Branch-level access is also **not complete** for files added straight to a patient record (section 3).

## 1. Pending external actions

These are the only items pending.

| # | Action | What is needed | Needed for |
| --- | --- | --- | --- |
| 1 | Real phone test, with camera | About 30 minutes and a phone on the same Wi-Fi (steps in section 7) | Closing Phase 2 |
| 2 | Real WhatsApp delivery through Meta | A Meta WhatsApp Business number, permanent token, app secret, verify token, approved templates, a public HTTPS address and a consenting test phone (steps in section 7) | Closing Phase 2 |
| 3 | ClamAV | ClamAV with `freshclam` on a server and `MALWARE_SCANNER=clamav`; then run the skipped real-scanner test with `CLAMAV_TEST_HOST` | Closing Phase 2 |
| 4 | Redis and S3 production setup | A server, a Redis client (`phpredis` or a package), S3 buckets, and approval to add `league/flysystem-aws-s3-v3` | Going live |
| 5 | Branch of a file added straight to a patient record | Your approval for one migration (section 3) | Calling branch isolation complete |

**Decided: branch-level data access is APPROVED** (owner, 23 Dec 2026): patient documents, follow-ups and messages are limited by branch. It is built and tested (sections 3 to 5) **except for files added straight to a patient record**, which is item 5.

## 2. Branch and commits

| Item | Value |
| --- | --- |
| Verified snapshot | `dental-phase-2-verified` at `09d30ac` (unchanged) |
| Closure work | `dental-phase-2-closure`, in `C:\Projects\oralcares-dental-closure`: `bcf44a4` (unchanged), then the branch-access commit that contains this version of the report |
| Base of both | `wip/m0-snapshot-2026-10-22` at `c329b7c`, 95 commits ahead of `main` (`ceb03c1`) |
| Pushed, merged, deployed | nothing |
| Migrations created or run | none |

The shared folder `C:\Projects\oralcares-saas` was not edited, except that report files were copied into `docs/audit`.

## 3. What changed after `09d30ac`

| Gap | Fix | Files |
| --- | --- | --- |
| A patient replying **STOP** kept receiving messages | A signed STOP, UNSUBSCRIBE or बंद करें withdraws consent, holds back queued messages, records it in the patient's history and audit, and tells the owner. On the common number, a STOP that names no clinic stops every clinic that wrote to that phone | `PatientReplyActions.php`, `ClinicWhatsAppWebhooks.php`, 4 tests |
| My Day showed "Waiting 1" over "No one waiting" for someone just arrived | Caption reads "Just arrived" | `DoctorDay.tsx` |
| Small touch targets: switches, checkboxes, Lab list names | Invisible larger touch area. Nothing looks different. Where rows are 30 px apart the target is about 30 px | `controls.tsx`, `Lab/Index.tsx` |
| No single test proved clinic and branch isolation across every record route | Three route-wide tests (section 5) | `TenantRouteSweepTest.php`, `TenantGraph.php` |
| Webhook verify token missing from the example settings | Added, with no value | `.env.example` |

STOP limits: it covers patients of that clinic who were sent a message on that number, not a family member on the same phone who never was. A new consent taken at the desk allows messages again. STOP gets no automatic reply.

Full file list with owners: `dental-phase-2-closure-inventory.csv`.

### Branch-level data access (the second commit)

`PatientBranchAccess` remains the one policy. A record's branch is:

| Record | Branch |
| --- | --- |
| Document or image | The order that asked for the result, else the consultation it is filed on |
| Follow-up | Its own, else the consultation that set it |
| Message | Its own |
| Names no branch | Shown only if the patient has had care at no branch outside the member's, or to whoever uploaded or added it |

It now applies to Patient 360 (documents, before and after, dental images, follow-ups, next follow-up, messages, timeline), the reports and patient edit screens, the Images page (list, mark as seen, remarks), file download by address, moving, completing, cancelling and annotating a follow-up by address, the Messages page and resend, the WhatsApp page, the patient list's follow-up filters and counts, the doctor's and dashboard counts, manual sharing and file removal requests.

- The owner and members with all-branch access see what they saw before.
- A doctor still sees only their own, assigned and covered patients. Cover already had a start, an expiry, revocation and an audit trail, and was not changed. A doctor-owner is narrowed like any doctor in Doctor Mode and has full access in Owner Mode.
- Kept from before: while a patient attends here today, a member with the cross-branch permission may open another branch's consultation files, and each opening is audited.
- Also as before: a doctor sees patients waiting today at their branch for whichever doctor is free; a doctor who also runs the desk or the clinic is not narrowed to their own patients; finding a patient at the desk searches the whole clinic, so the same person is not registered twice.

### OPEN: a file added straight to a patient record has no branch (isolation NOT complete)

`attached_documents` has no branch column. A file's branch is read from the order or consultation it is filed on. A direct upload (a Patient 360 upload filed on neither, or a New Case registration document) has neither, so who sees it is **inferred** from where the patient has had care. An upload does not itself count as care at a branch.

| Situation | What happens now |
| --- | --- |
| Patient with care at one branch | That branch's staff see the file, **even if it was uploaded by someone working at another branch** where no care is recorded |
| Patient with care at two or more branches | Only the uploader and all-branch members see it. Branch staff who need it cannot |
| Patient later gets care at a second branch | Files that were visible disappear for everyone except the uploader and all-branch members |

**Proposed fix. It needs your approval for one migration; none has been written or run.**

1. Add a nullable `branch_id` to `attached_documents` (foreign key to `branches`, emptied if a branch is deleted), indexed with clinic and patient.
2. Fill it in all three places that file a patient document: Patient 360 upload (the order's branch, else the consultation's, else the branch the member is working in), New Case registration (the working branch), department work (the order's branch).
3. Read it first in `PatientBranchAccess::restrictDocuments`; keep today's rule for rows where it is empty.
4. Backfill only from evidence: the order, then the consultation, then the branch written in the file's `document.uploaded` security audit entry. Anything else stays empty.
5. Tests for the three situations above, each writer and the backfill.

**Impact:** one added column, no existing value changed, one backfill over patient documents. Who sees which file changes: branch colleagues gain their own branch's files, and a file uploaded at one branch stops showing to another. A member who can open several branches stamps the one they are working in. Rollback drops the column and returns to today's behaviour.

## 4. Test and build results

Run on the exact code in this commit.

| Check | Result |
| --- | --- |
| Full regression (SQLite) | **6,612 tests: 6,603 passed, 0 failed, 9 skipped** (46,890 assertions) |
| MySQL concurrency (`oralcares_concurrency_test`) | **51 of 51 passed** (1,855 assertions) |
| Production build | passes |
| TypeScript | 18 errors, all in three files under `resources/js/ovs` |
| Code style (Pint) on changed PHP | passes |

**Legacy TypeScript errors.** `ovs/calendar/scheduler.tsx`, `ovs/patterns/odontogram.tsx` and `ovs/patterns/prescription-builder.tsx` cannot be reached from any page (traced through the import graph, 681 files), so they are not in the live bundle and have no effect on users. They were left alone.

**The earlier 6,582 / 6,585 / 6,591 figures** are not a discrepancy. The JUnit files show:

| Run | Total | Passed | Skipped | Failed |
| --- | --- | --- | --- | --- |
| Integrated code, morning | 6,591 | 6,582 | 9 | 0 |
| Commit `09d30ac` | 6,594 | 6,585 | 9 | 0 |
| Closure commit `bcf44a4` | 6,601 | 6,592 | 9 | 0 |
| Branch-access commit (this report) | 6,612 | 6,603 | 9 | 0 |

One figure was "passed", another "total". The three extra tests in the second run are the WhatsApp retry tests, and they are the only difference between those two lists. The closure commit adds seven more: three isolation tests and four STOP tests. The branch-access commit adds eleven.

**The 9 skips:** seven master-admin route tests (the routes moved to `/company`), one wildcard search test that SQLite cannot run, and one test that needs a real ClamAV.

## 5. Security, tenancy and permissions

| Test | Covers | Result |
| --- | --- | --- |
| Other clinic | 315 clinic route cases that take a record id | Nothing shown, changed or added |
| Same clinic, mismatched parent and child | 61 nested routes | Nothing changed |
| Other branch, member limited to one branch | 216 routes, as Admin, Doctor, Receptionist, Billing | Nothing shown or changed |

What these do not prove:

- For 13 of the 315, the owner's own records were also refused by the test data, so the test proves nothing there. Their code was read and each is scoped to the clinic.
- In the branch test, the same roles on their own branch's records got through on: Admin 122, Receptionist 79, Billing 36, Doctor 1 of 216 (144 by at least one role). Refusals elsewhere may be for another reason than the branch. The Doctor row in particular proves little, because the test doctor has no patient of their own.
- The first test was checked for usefulness: removing the clinic filter from the expense receipt made it fail.

No role permission was changed.

**Documents, follow-ups and messages by branch:** 11 tests (`BranchRecordAccessTest.php`) cover lists, direct addresses and the timeline for a branch-limited Doctor, Receptionist and Admin, and a doctor-owner in both modes. With the branch rule switched off, 9 of the first 10 fail; the one that still passes checks that the owner sees everything.

**Accepted or still open:** treatment, treatment plans, tooth chart, specialty, lab and physiotherapy records are visible across a clinic's branches. The limit on files added straight to a record is in section 3. The waiting-screen TV link cannot be revoked; it shows only token numbers and doctor names. Clinic and branch logos are checked as images but not virus scanned.

## 6. Patient journey in the browser

QA database, emulated phone (375 px) and desktop (1280 px). **Not a real device.** Run before the branch-access change and not repeated for it; that change is covered by the automated tests only, and alters no screen layout.

New Case → check-in (queue #01) → consultation: complaint, caries on tooth 46, X-ray upload, composite filling → finish → bill ₹1,800 cash with receipt → Patient 360 shows the visit, the tooth history and the X-ray → reception uploads an outside report → it downloads as an attachment with `nosniff` → an HTML file renamed `.jpg` is refused. No console errors.

## 7. WhatsApp and device evidence

| Item | Status |
| --- | --- |
| Consent, templates, send, retry, webhook signature, clinic isolation, STOP | Automated tests against a **faked** Meta |
| Real delivery, read receipts, real templates | **Pending** |
| Real phone, camera | **Pending** |
| Real ClamAV | **Pending** (not installed on this PC) |

### Phone test (about 30 minutes)

QA database `oralcares_restore_check_20261222` only. **Status on 24 Dec: prepared, not yet run.** Checked on this PC: the app starts on the QA database with debug pages off, reception and owner sign-in work, X-ray is set to "Our own department", and no WhatsApp connection exists, so nothing is sent. The QA database and uploaded files were backed up first to `C:\Projects\oralcares-backups\phone-test-2026-12-24`.

**1. Open the port.** Only on your own trusted Wi-Fi. Windows currently has it as **Public**. In an **Administrator** PowerShell:

```powershell
Set-NetConnectionProfile -InterfaceAlias 'Wi-Fi' -NetworkCategory Private
```

```powershell
New-NetFirewallRule -DisplayName 'OralCares phone test 8000' -Direction Inbound -Action Allow -Protocol TCP -LocalPort 8000 -Program 'C:\xampp\php\php.exe' -Profile Private -RemoteAddress LocalSubnet
```

**2. Start the server** (after step 1, so Windows does not ask to allow PHP):

```powershell
cd C:\Projects\oralcares-dental-closure; $env:DB_DATABASE='oralcares_restore_check_20261222'; $env:APP_DEBUG='false'; php artisan serve --host=192.168.31.154 --port=8000 --no-reload
```

**3. On the phone**, on the same Wi-Fi, open `http://192.168.31.154:8000/clinic/login` (if the PC's address has changed, `ipconfig` shows it). The browser says "Not secure": this is plain HTTP on your own network with test data. Logins `p360-reception`, `-dentist`, `-owner`, `-billing` `@browser-test.test`; their password is in `database/seeders/Patient360BrowserTestSeeder.php`.

**4. Tests**

| # | Login | Do | Pass when | Result |
| --- | --- | --- | --- | --- |
| 1 | Reception | New Case with a new test name | Saved, token shown, nothing cut off | Not run |
| 2 | Reception | Book an appointment for them, then reschedule it | Works by thumb; Calendar shows the new time | Not run |
| 3 | Dentist | Open the patient from My Day, mark a tooth, add complaint and treatment, order an X-ray | Saves; the bottom bar never covers a button | Not run |
| 4 | Owner | Department work → that X-ray → Add images and send | The camera opens; the photo uploads; shows "With the doctor" | Not run |
| 5 | Dentist | Open the patient again, then finish the consultation | The photo is visible; visit finishes | Not run |
| 6 | Billing | Make the bill, take cash, open the receipt | Amount is right, bill shows paid, receipt opens | Not run |
| 7 | Reception | Patient record → Documents: add one from the camera, one from the gallery | Both offered; both files open afterwards | Not run |
| 8 | Reception | Repeat Case for the same patient | New token on the same patient, no duplicate | Not run |

**5. When done:** stop the server (Ctrl+C), then in an Administrator PowerShell:

```powershell
Remove-NetFirewallRule -DisplayName 'OralCares phone test 8000'
```

```powershell
Set-NetConnectionProfile -InterfaceAlias 'Wi-Fi' -NetworkCategory Public
```

**Meta test** (needs a public HTTPS address):

| Step | Pass when |
| --- | --- |
| Connect the number in a test clinic | Status active |
| Book for a consenting number | Arrives; sent → delivered → read |
| Send with an unapproved template | Shows failed with the reason |
| Reply CONFIRM, then on another booking CANCEL | The right booking changes |
| Reply STOP, then book again | Nothing arrives; the record says not agreed |

## 8. Company and Dental integration plan

Commit `09d30ac` holds 856 files: 700 Clinic/Dental, **153 Company** and 3 shared (`routes/web.php`, `AppServiceProvider.php`, `app.css`). The Company files are that session's earlier finished work (111 pages, 20 components, 7 controllers, 11 test files and a few others). They went in because `app.css` and `routes/web.php` mix both, and the two were only ever tested together. All Company tests passed on the commit (2,740). The closure commit adds no Company file.

The Company session has since built its Command Center in the shared folder. It reports it is finished, with 3,461 passed and 0 failed (its own figure, not rechecked here), nothing committed. No file is changed by both that work and the closure work.

1. Commit `dental-phase-2-closure`: done, local only (two commits).
2. The Company session commits its work on a branch from `09d30ac`, taking **only its own parts** of `routes/web.php`, `routes/console.php`, `AppServiceProvider.php` and `HandleInertiaRequests.php`. Copying those files whole would bring unrelated uncommitted state with them.
3. Merge the closure branch into that branch. No conflicts are expected.
4. Run the full suite, MySQL concurrency and the build on the merge.
5. Only then plan the route to `main`.

## 9. Deployment checklist

Nothing here has been run. `docs/security/production-deployment.md` is the full requirement list.

**Server must have**
- Redis for queue, cache and sessions (needs a Redis client: the `phpredis` extension or a new package).
- S3 storage for patient documents and backups. **The S3 adapter `league/flysystem-aws-s3-v3` is not installed**; adding it needs approval.
- ClamAV with `freshclam`, and `MALWARE_SCANNER=clamav`. Without it production **refuses every upload**.
- `php artisan schedule:run` every minute, or no patient message leaves.
- Workers for `critical,default,notifications,provisioning,search` and for `imports,reports,maintenance`.

**Settings**
`APP_NAME`, real `MAIL_FROM_ADDRESS`, `META_WHATSAPP_APP_SECRET`, `META_WHATSAPP_CLINIC_VERIFY_TOKEN`, `META_SANDBOX=false`, `CLINIC_SUBSCRIPTION_REQUIRED_FROM`, `BACKUP_ENCRYPTION_KEY`, `SECURITY_AUDIT_CHAIN_KEY`.

**Steps**
1. Back up the database and `storage/app`; prove the backup restores.
2. Rehearse the 22 unpushed migrations (11 also change data, mostly role permissions) on a copy of the real database.
3. `php artisan down`; put the committed code on; `composer install --no-dev`; `npm ci`; `npm run build`.
4. `php artisan migrate --force`; `php artisan security:production-check`; fix what it lists.
5. `php artisan queue:restart`; `php artisan up`.
6. Check owner, doctor, reception and billing sign-in, one booking, one bill, one message.
7. Per clinic: department modes, WhatsApp sender, `xray` and `inventory` entitlements.

**Rollback:** put the previous commit back and restore the database backup. Do not use `migrate:rollback` once real data exists.

## 10. Backup and rollback of this work

All under `C:\Projects\oralcares-backups\`.

- Before this closure work: `full-tree-2026-12-23-1139` (git bundle, every changed and new file, deletion list, patch) and `full-tree-2026-12-23-report`.
- The verified commit: `dental-phase-2-evidence-2026-12-23\9-verified-commit\dental-phase-2-verified.bundle`.
- This closure work: `dental-phase-2-closure-2026-12-23` (before the last report edits) and `dental-phase-2-closure-commit-2026-12-23` (the committed files, git bundle, test logs, checksums).
- The branch-access commit: `dental-phase-2-branch-access-2026-12-24` (files, patch, git bundle, test logs, checksums).
- Before the phone test: `phone-test-2026-12-24` (QA database dump and uploaded files).
- To set the branch-access change aside, go back to `bcf44a4` on a new branch. To set both commits aside, leave their branch unused: `09d30ac` and the shared folder do not depend on it.
- Temporary databases `oralcares_restore_check_20261222` and `oralcares_concurrency_test` are kept. The browser journey added one test patient, one bill and two files to the first; the concurrency suite rebuilds the second.

## 11. Earlier reports

| Report | Standing |
| --- | --- |
| `DENTAL-PHASE-2-FINAL-COMPLETION-REPORT.md` (22 Dec) | Historical |
| `dental-phase-2-closure-report.md` (22 Dec) | Historical |
| `dental-phase-2-final-audit.md`, sections 1–11 | True for `09d30ac`. Replaced here: section 6A (use the closure folder), section 10 (the commit was made), section 11 (outside report upload and X-ray capture now checked in the browser; touch targets widened) |
| `migration-verification-dental-2026-12-22.md` | Still current |
| Evidence folder `dental-phase-2-handover.md` | Two wrong lines: the coordination message had only been queued, not confirmed received; its Company seeder listing is out of date |

## 12. Phase 3

Scope, milestones and acceptance criteria: `dental-phase-3-scope.md`. Not started, and not to be started until the items marked "Closing Phase 2" in section 1 are done.
