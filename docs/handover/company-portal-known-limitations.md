# Company Portal — known limitations

Status words: **Defective**, **Incomplete**, **Not tested**, **Blocked by a decision**, **Limitation**. Updated 9 Dec 2026, handover completion pass.

| # | Item | Status | Detail |
|---|------|--------|--------|
| L1 | Account page wording for hidden values | Incomplete | Server hides contract values from users without the three permissions (tested). Some screens still print "No value"/"Record value" instead of using the `contractValueVisible` prop. |
| L2 | Lifecycle pages show MRR | Closed for access | The legacy Support role gets 403 on subscription and finance pages (browser walk, 9 Dec). |
| L3 | Per-role **browser** walk | Done, representative depth | All 31 roles, Master Admin and a no-role user have signed in through the real form. For the 22 walked on 9 Dec: 22 pages and 10 write attempts each, 660 results matching the HTTP matrix. Writes used empty payloads (permission check only, nothing saved); detail pages beyond one deal, exports and list controls were not driven per role. |
| L4 | Tabs, filters, sorting, pagination, exports, empty states | Partly done | Driven 9 Dec on Deals, Marketing contacts, Finance payments, Employees, Customers and Audit (see the test and build report); 5 exports fetched per role. Not driven: Finance invoices, Support, Leave, Incentives, Subscriptions, Templates and the other lists; clicking an Export button to download; error states. |
| L5 | Write routes without a test | Closed for the inventory list | The 14 routes once marked Not tested now have tests (`RemainingRouteGapsTest`). 29 routes of the role probe stay state-gated: the probe cannot reach them for every role. External senders are **MOCKED** only. |
| L19 | Meta sandbox | Fixed 9 Dec | Needs `META_SANDBOX=true` **and** APP_ENV local/testing. Developers who relied on fake sends must add that line to their `.env`. A number with no credentials now fails instead of reporting "sent". |
| L20 | Demo delete policy is looser than trial delete policy | Limitation | Observed in the probe; not changed; needs an owner ruling. |
| L22 | Replace-provisioning never sends anything in QA | Limitation | Run 5 is queued and was deliberately not processed (no worker); real invitation/WhatsApp behaviour of a replacement run is unverified. |
| L6 | MySQL race coverage | Limitation | Proven for payments (quotation and Finance routes), subscription bills, void vs payment, duplicate reference. **Not** raced: gateway confirmation vs manual payment, refund and credit-note concurrency, void vs the provisioning worker, more than 3 workers. |
| L7 | Race database lacks the Clinic audit-table triggers | Limitation | The restricted MySQL account cannot create triggers; no Company finance path touches that table. |
| L8 | Fresh `migrate` on an empty MySQL database fails | Defective (outside Company scope) | An old Clinic migration (`clinical_encounters_patient_visit_id_foreign`) cannot drop a key that does not exist. The race harness avoids it by replaying the dev schema. Needs the Clinic owner. |
| L9 | Partial provisioning window | Limitation | A failed run that created a tenant but wrote neither `run.clinic_id` nor `lead.customer_organization_id` cannot be told from one that built nothing; the void would cancel it. Narrow; recorded in the void plan. |
| L10 | Keyboard: command palette and the quick-replies overlay are not `CrmModal` | Not tested | Their focus handling was not checked. |
| L11 | Controls once flagged unlabeled | Not re-verified | `me` link/button, `crm/leads/create` priority chips, employee form selects (likely a false positive). |
| L12 | External delivery (WhatsApp, email, Instagram, payment gateway) | Not tested by design | No real message or gateway request may be sent. Campaign creation is BLOCKED without a WhatsApp connection. |
| L13 | Failed-job alert and support SLA escalation | Not verified | Code present; not exercised end to end. |
| L14 | Time conversion | Not run | See D2a. |
| L15 | 2FA challenge and sign-in | Done 9 Dec | Both browser tested, including enrolment, wrong code and wrong password. Recovery-code sign-in not driven. |
| L16 | Dev DB too small to count duplicates and orphans | Limitation | Production counts needed before any unique key (D8). |
| L17 | Notifications for employees whose access ended | Not tested | |
| L18 | Page inventory "Browser" column | Updated | Now carries a status per page; see the legend at the top of the inventory. |
| L23 | Marketing handoff | Decided and built 9 Dec | Marketing may create or link a lead only from a conversation they can see; status fixed to New; picker needs 3 letters and returns four fields; the conversation page returns six; both actions audited; no CRM, pipeline or account access. 6 tests. Remaining: the picker still lists any lead in the organisation by name and phone to anyone with Marketing access, by design of the handoff. |
| L24 | Webhook signature | Fixed and tested | Production and staging refuse every webhook while `META_WHATSAPP_APP_SECRET` is empty, and any wrong or missing signature (3 tests). Only local and testing accept unsigned payloads. A real Meta signature on a deployed server is **not verified**. |
| L25 | Clinic role names opened Company pages if given to company staff | Limitation | A company user holding Clinic Admin sees People → Roles, Audit and Security. The Roles screen prevents the assignment and clinic users are refused by user type (both tested). |
| L26 | Payroll trail on screen names only the creator and approver | Limitation | Payer and the others are stored with timestamps but their names are not printed in the trail. |
| L27 | Employees list is not paginated | Limitation | Loads every employee at once (35 in QA, fine for dozens); the audit log shows at most 200 entries per source. Add paging if the company grows past a few hundred. |
| L28 | Audit empty state wording | Defect (cosmetic) | A search with no match says "Nothing recorded here yet" instead of "No entry matches". |
| L29 | Lead export carries deal values to the four legacy roles | Blocked by D6a | In the QA copy the legacy Sales and Support roles (6 alias permissions, no holders) export all 9 leads with expected MRR and ARR. Resolved only when the legacy roles are mapped or retired. Not widened or narrowed in this pass. |
| L30 | Support search with no match says "Nothing in the queue" | Defect (cosmetic) | Found 9 Dec go-live verification. A filtered search with no result reads as an empty queue; same family as L28. |
| L31 | Invoices page "Pending collection" can differ from the ledger | Limitation (labelling) | Found 9 Dec. The tile counts unpaid agreed bills (quotations) as well as invoices (`CollectionsService::outstanding`), so it showed ₹2,950 while all four invoices were Paid. Intended definition, but the label on the Invoices page does not say so. |
| L32 | Recovery-code failure message names the authenticator app | Defect (cosmetic) | Found 9 Dec. A wrong recovery code says "Check your authenticator app and try again". |
| L33 | Leave lists seen with no data only | Coverage gap | QA has no leave types or requests, so only empty states, the status filter in the address and the balances page were driven. |
| L34 | Session-expiry (419) page and a server error (500) page not driven in the browser | Coverage gap | 403 and 404 were driven and render branded pages. |
