# Phase 5 readiness handover — CRM and sales

Prepared 24 Dec 2026 at the close of Phase 4. Source: `docs/architecture/COMPANY-PORTAL-PHASE-ROADMAP.md` (Phase 5 row), the master blueprint (decision E, B8, B9, D-C1) and the code as it stands. **Phase 5 has not been started.**

## 1. What Phase 5 is

Roadmap row 5: *CRM: four-status sale model; duplicate review queue; qualification gate; stage cadence; contact model (D-C1); `leads` index review; task models (B8).* Acceptance: *Lead to Won end to end with no manual database step; a voided payment never changes the outcome.* Required tests: status transition tests; a void leaves a Won deal Won with a collections flag; scope and duplicate tests. Depends on Phase 2 (closed).

## 2. What Phases 2–4 already give it (so nothing is rebuilt)

| Already in place | Where |
|---|---|
| CRM scope by designation (all / organisation / team / assigned), with the contract-value mask on every list, sort, export and detail | `CrmScope`, `ContractValueAccess`; probed per role |
| CRM Manager can change the CRM settings and import leads (R4) | gates `company.crm.settings.manage`, `crm.leads.import` |
| Landing per role; My Work as the Sales Executive's and Team Leader's home; CRM overview as the Manager's | `CompanyHome`, role matrices |
| A role-route probe over 31 roles and every Company page, ID-tampering tests, a generated role matrix document | `RoleRouteProbeTest`, `RoleObjectAccessTest`, `RoleMatricesDocumentTest` |
| The approvals inbox (discounts, trial extensions) and the personal task queue | `ApprovalsInboxService`, `MyWorkspaceService` |

## 3. The actual blockers, in the order they bite

| # | Blocker | Why it blocks | Who unblocks |
|---|---|---|---|
| 1 | **Migration approval.** The four-status model needs new columns (or a table) on `leads`, and the duplicate review queue needs a table; the `leads` index review adds indexes to a hot table | Standing rule: no migration without written approval, a verified backup and a rehearsal on a copy. Nothing in Phase 5 is code-only | Owner approves, in writing, the schema in section 4 below once it is drafted |
| 2 | **D-C1: contacts.** Merge `contacts` into `marketing_contacts` (the blueprint recommends Merge), or keep two | The duplicate review queue, the qualification gate and the lead form all key on "who is the person". Building them before the answer means building them twice | Owner answers D-C1 |
| 3 | **Qualification gate and stage cadence need the owner's numbers.** Which fields make a lead "qualified"; how many days a lead may sit in each stage before it is flagged; who is told | These are business rules, not engineering choices; defaults invented here would be policy nobody approved | Owner (or the Sales Manager the owner names) gives the rules |
| 4 | **Task models (B8).** CRM tasks (`tasks`) and the Clinic's `clinic_tasks` are separate; My Work, the Command Center and the new homes read the CRM one | Which one survives, and whether any is merged, decides what the "your tasks" queue on four homes reads. Phase 4 read the CRM table only and did not touch Clinic | Owner confirms CRM tasks stay Company-only (recommended) so no Clinic file is touched |
| 5 | **The four-status model is consumed by Phases 6, 8, 9 and 10.** Phase 9's rule "a voided payment never turns a Won deal Lost" needs the payment status to exist separately | Phase 5 must define `sale_status`, `payment_status`, `delivery_status` and `collection_flag` with their allowed transitions before billing is built on them | Part of the Phase 5 design; the owner reviews the transition table |
| 6 | **Dental is working in the same tree.** `routes/web.php`, `AppServiceProvider.php`, `routes/console.php` and `HandleInertiaRequests.php` hold other sessions' uncommitted hunks | Any Phase 5 route or gate edit has to be one-line and by name; a commit must be staged with `git add -p` | Process, not a decision |

## 4. What can be prepared now without any approval

- The transition table for the four statuses and the void-leaves-Won rule, as a test file written first (red), so the build has a target.
- The duplicate-detection rules (email, phone, company name and domain) as a pure service with unit tests and no schema, run against a read-only copy to count how many duplicates the real data holds, so the owner sees the size of the problem before approving a table.
- The prepared migration for the four statuses and the review queue, written into `docs/audit/phase-5-pending-migrations/` like Phases 3 and 4, rehearsed on the in-memory test database only.
- An audit-matrix pass over every CRM mutation route (the roadmap asks for it from Phase 5).

## 5. Decisions the owner should make before Phase 5 starts

1. D-C1 — merge contacts or keep two.
2. The qualification rule and the stage-days limits (or name the person who decides them).
3. Whether CRM tasks stay Company-only.
4. Approve drafting, then separately approve running, the Phase 5 migration.

## 6. Carried over from Phase 4 (not Phase 5 work, listed so they are not lost)

- **R10:** done on 24 December (one permission, `view-organizations` on CRM Manager; zero drift afterwards; audited). See `PHASE-4-ROLE-EXPERIENCE-REPORT.md` section 7a.
- **Prepared, awaiting the owner:** the legacy-role mapping table (R6), the retirement of ten unused permissions (R4), the approval-limit schema (R8). Each is in `docs/audit/phase-4-pending-migrations/` and rehearsed on a throwaway database.
- **Open risk R13:** the Company suite needs `-d memory_limit=1536M`.
