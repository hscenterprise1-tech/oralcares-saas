# Company Portal — test and build report (9 Dec 2026)

All runs were on the final code of this pass. Database for the suite: in-memory SQLite (phpunit.xml), so no shared database was touched.

## Independent re-verification (9 Dec 2026, 14:37–14:57 IST, tree of 317 entries, unchanged by this pass)
| Check | Result |
|---|---|
| Whole suite re-run, 6 parallel processes, 570 s | **5,558 passed, 9 skipped, 2 failed** (34,795 assertions). **The earlier "5,560 / 9 / 0" was not reproduced in this run.** |
| The 2 failures | `ImportPincodesCommandTest` (live mode: missing file under `storage/framework/testing/geo`) and `Clinic\Security\MalwareScanningTest` (infected file: `private` fake disk held two `scan.pdf` files). Both read or write the shared `storage/framework/testing` folder. **Run alone, both pass** (2 passed; 12 passed, 1 skipped). Cause is believed to be parallel-process interference on that shared folder; not proven. Neither is a Company test. |
| Serial whole-suite run, one process, 15:40–16:05 IST (1,502 s) | **5,560 passed, 9 skipped, 0 failed (34,804 assertions): the earlier result is reproduced on the same tree.** |
| What can be claimed | Serial run 5,560/9/0 (twice, identical counts). Parallel run with 6 processes: 5,558/9/2 once; the 2 failures pass alone and in the serial run, so they are parallel-only flakiness in tests sharing `storage/framework/testing` (cause not proven). Use a serial run for a go/no-go number, or fix those two tests first. |
| `npx tsc --noEmit` | 18 errors: `ovs/calendar/scheduler.tsx` 12, `ovs/patterns/odontogram.tsx` 2, `ovs/patterns/prescription-builder.tsx` 4 |
| Do they affect Company? | **No.** None of the three files is imported from outside `resources/js/ovs/` (grep of `resources/js`; the only mention is a comment in `CrmDatePicker.tsx`). They are not in the Company bundle, and `npm run build` succeeds (13 s). Type-check is not a build gate here, so the errors do not block compilation, but they would fail a CI step that runs `tsc`. |
| `npm run build` | succeeded, same hashed assets as the QA session used |

### Additional browser evidence, same day (QA copy, `qa.localhost`, SQLite)
| Flow | Result |
|---|---|
| Finance → Invoices | tabs (Overdue shows "Nothing matches these filters", 0 invoices); `?status=paid&search=Fixcheck` narrows to 1; tile "Pending collection" ₹2,950 while all 4 invoices Paid (see L31) |
| Support list | 1 ticket; no-match search updates the address and shows "Nothing in the queue" (L30) |
| Leave list and balances | empty states, status filter reflected in the address; **no leave data in QA** (L33) |
| Export click | clicking Export on the customers list returned 200 and the browser aborted the navigation (a file download); page stayed. The saved file was not opened; the CSV content is the fetch evidence below |
| Recovery-code sign-in | wrong code refused with a message (wording L32); a valid code reached Employees; audit `two_factor.recovery_code_used` with 9 remaining |
| Error pages | 404 (mistyped URL) and 403 (HR Executive on Finance → Payments) render the branded pages. 419 and 500 not driven (L34) |

| Run | Result |
|---|---|
| Whole application suite (Unit + Feature), 6 processes | **5,560 passed, 9 skipped, 0 failed** (34,804 assertions, 486 s) |
| Marketing folder (before the webhook cases) | 539 passed |
| `MarketingHandoffAuthorizationTest` | 6 passed |
| `IntegrationsTest` (3 new production/staging webhook cases) | 21 passed |
| Company Finance MySQL races, isolated database, 6 Dec and 9 Dec | 13 passed (93 assertions); database and account destroyed after. Not re-run after the handoff change, which touches no Finance code |
| `npx tsc --noEmit` | 18 errors, all in `resources/js/ovs/**` (D9); none elsewhere |
| `npm run build` | succeeded (18 s) |
| Role probe, 14,586 role-route pairs | 0 access changes against the published matrix and CSV |
| `vendor/bin/pint --format agent` on changed PHP files | passed |

**The 9 skipped** are tests marked skipped in the repository: 7 are in `tests/Feature/Auth`; the other 2 were not identified. None was enabled.
**Not run:** `tests/Concurrency` (Clinic MySQL database, shared; out of scope).
**Earlier in this pass, per folder:** Company 2,581; Platform 33; Security 18; Auth 24 (+7 skipped); Navigation 8; CRM 25; Notification 7; provisioning 3; payroll 34; Company Finance 110. These were run before the handoff change; the final whole-suite run above includes everything.

## Browser evidence (QA copy, `qa.localhost`, SQLite, no outside service)
| Area | Result |
|---|---|
| Sign-in page | 5 widths (1440, 1024, 768, 390, 360) with no horizontal overflow; wrong password shows the error; correct password reaches the code step |
| Two-factor challenge | Enrolled through the real security page and confirmed with a code; challenge appears after the password; dashboard URLs stay redirected until it is passed; wrong code refused with a message; correct code reaches the home page. Recovery code path not driven |
| Deals list | 49 rows: page 1 shows "Showing 1–25 of 49", page 2 "26–49"; search narrows (4 rows); sort ascending and descending by company correct; filter panel opens (8 filters) |
| Marketing contacts | 31 rows paginate 25 + 6; search to one row |
| Finance payments | month filter: November empty state "Nothing matches", December 10 rows |
| Employees | status tabs update the address and list (Suspended shows 1 of 35) |
| Customers | search with no match shows an empty state; the Export link carries the current search |
| Audit | search applies on Enter and the address updates |
| Exports (fetched in the signed-in session, not saved) | see below |

### Exports and masking, per role
| Role | leads | accounts | GST | contacts | reports |
|---|---|---|---|---|---|
| CEO | 200 (value columns) | 200 (MRR/ARR) | 200 | 200 | 200 |
| Sales (legacy) / Support (legacy) | 200, 9 rows, **with expected MRR/ARR** | 200, 0 rows | 403 | 403 | 403 |
| Sales Manager | 200 | 200 | 403 | 403 | 200 |
| Customer Success Manager | 403 | 200 (MRR/ARR) | 403 | 403 | 200 |
| Finance Executive | 403 | 200 (MRR/ARR) | 200 | 403 | 403 |
| **Support Executive** | 403 | 200, **no MRR/ARR columns** | 403 | 403 | 403 |
| Marketing Manager | 403 | 403 | 403 | 200 | 200 |
| System Administrator | 403 | 403 | 403 | 403 | 200 |

The masking of customer contract values holds in the real CSV. Lead exports carry deal values for roles that may see deals, which is intended.

**Not done:** clicking an Export button to download a file (a download needs the owner's permission; the same URLs were fetched instead), the recovery-code sign-in, sorting through a column header (there is none; sort works through the address), pagination on Finance, Support and Audit pages (their data is below one page in QA).

QA data added for pagination (disposable, QA copy only): 40 leads named "Pager Clinic NN", 30 contacts "Pager Contact NN". QA user "QA HR Executive" now has two-factor on.

### Follow-up: parallel flakiness (9 Dec 2026, after the serial run)
- `tests/Feature/ImportPincodesCommandTest.php` changed: each test now uses its own temp folder (`storage/framework/testing/geo-<unique>`) instead of the shared `geo` folder, and deletes only that one. This is the only file changed.
- `MalwareScanningTest` not changed: the failure did not reproduce (Clinic folder in parallel twice: 1,949 passed, 2 skipped each; whole suite). Cause unproven; suspected a concurrent test process in the same checkout.
- Whole suite, 6 parallel processes, after the change: **5,560 passed, 9 skipped, 0 failed** (34,804 assertions, 313 s). Serial run earlier: same counts. One earlier parallel run had the 2 failures.
