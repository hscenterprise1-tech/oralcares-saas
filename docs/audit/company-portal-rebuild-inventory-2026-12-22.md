# Company Portal: inventory and classification (Phase 0, 22 December 2026)

This builds on the earlier evidence in `company-portal-audit-2026-12-05.md`, `docs/handover/` (9 December) and the 10 December hands-on walk. That work was not repeated.

## Method and limits

Checked today: route list, every routed Company action exists, Company page files, orphan frontend files, TypeScript, pending migrations, Company feature tests.

Not checked today: browser walk (the local app is at the sign-in page), MySQL race tests, any live external service. Page and popup behaviour rests on the 9 and 10 December walks. 34 Company files have uncommitted changes made after those walks.

Meaning of the labels:

- **KEEP**: works and has test or walk evidence. Change only its styling when the design system reaches it.
- **FIX**: keep it, repair a named defect or gap.
- **REBUILD**: the screen or structure is to be redone; business rules stay.
- **REMOVE**: unused, proven by reference search.

## Size

| Item | Count |
|---|---|
| Company routes | 456 (of 1,009 application routes) |
| Routed Company actions with a missing method | 0 |
| Company page and component files | 216 before today's removal |
| Design kit files (`Company/design`) | 34 |
| TypeScript errors | all in the unused `resources/js/ovs/` folder |

## Modules by phase

| Phase | Module | What exists | Class | Open items |
|---|---|---|---|---|
| 1 | Dashboard | One dashboard composed by permission (`CompanyDashboardService`), approved layout of 9 Dec | KEEP, restyle | No separate Super Admin command view; decide whether the permission-composed page is enough |
| 1 | Design system | `Company/design` kit, `crm*` colour tokens, six per-module accent pairs | REBUILD the tokens, KEEP the components | Current palette is blue, violet, orange and pink, not navy, teal and slate. Owner decision needed |
| 2 | Shell and navigation | One registry `COMPANY_MODULES`, 7 modules, command palette | KEEP | `NavigationPermissionAlignmentTest` pins the order |
| 3 | CRM | Leads/deals, demos, trials, quotations, targets, teams, tasks (48 files) | KEEP | 17 WhatsApp templates not created in Meta |
| 4 | Organizations | Customer Success accounts, clinics, branches, health, follow-ups | KEEP | Customers list and export show account value to every `view-organizations` role (decision) |
| 5 | Products and plans | Packages and add-ons (7 routes) | KEEP | Uncommitted GST wording changes |
| 6 | Subscriptions | Renew, cancel, change plan, add-ons, entitlements, usage | KEEP | Invoice and subscription numbers have no database unique key (re-check before changing) |
| 7 | Billing and payments | Payments, invoices, void, refund, credit note, one recorder | KEEP | Deal stays Won after a payment is voided (decision). Race tests cover the quotation route only |
| 8 | Finance | Overview, revenue, expenses, vendors, recurring, GST report | KEEP | D10 payment repair not applied to production |
| 9 | Employees and HR | Employees, attendance, leave, payroll, hiring, assets, roles | KEEP | D6a legacy role mapping (decision) |
| 10 | Support | Tickets, SLA targets, library, replies | KEEP | List controls not browser-walked |
| 11 | Deployment and onboarding | Provisioning runs, setup page, owner invite | FIX | No server, deploy configuration or tested restore |
| 12 | Marketing | Contacts, audiences, campaigns, automations, inbox, Instagram (44 files) | FIX | Controllers scope by `$user->organization_id`, so a login with no organisation saves unowned rows. Sending never tried live |
| 13 | Communication | Notifications, announcements, clinic WhatsApp, delivery log | KEEP | Live WhatsApp, mail and webhook signature unverified |
| 14 | Analytics | Reports workspace, marketing analytics | KEEP | |
| 15 | Settings and security | Settings has 2 routes (company profile only); security page, two-factor, audit log | FIX | What else belongs in Settings is not specified |

No module is classed REBUILD as a whole. The handover and walk evidence does not support rebuilding working modules.

## Remove

| Item | Evidence | Status |
|---|---|---|
| `pages/Company/dashboard-data.ts` | No importer; fake sample data | Removed today (staged, not committed) |
| `Crm/Leads/components/modalStyles.ts` | No importer | Removed today (staged, not committed) |
| Old address redirects (11 redirect routes) and lifecycle/usage/subscription closures | They keep old bookmarks working | KEEP until go-live; no live users have them yet, so removal can be decided then |
| `resources/js/ovs/` | 14 Company imports still use its navigation registry | Not removable yet (deferred by the owner) |
| Unused folders under `resources/js/components/` (`cleanup-candidates.md` C-6) | Zero importers on the earlier audit | Re-verify in Phase 16 |

`Company/Crm/components/` is a deliberate re-export layer, not a duplicate.

## Release blockers carried forward

1. Large uncommitted tree mixing Company and Clinic work.
2. 11 migrations pending on the development database, including two Company ones: `2026_12_13_150853_grant_support_targets_permission_to_support_managers` and `2026_12_15_125614_add_rejection_to_company_expenses`. Expense rejection is committed but its columns are missing there.
3. Webhook signature never tried with a real Meta signature.
4. No server, no restore test.
5. Owner decisions D2a (time conversion), D6a (legacy roles), D10 (payment repair).

## Missing input

The brief refers to an "approved master blueprint" for missing functionality. No such Company document was found in the repository. Until it is supplied, Phases 3 to 15 can fix and restyle what exists but cannot say what is missing from it.

## Acceptance criteria for each phase

A phase is complete when: its routes have server-side permission tests; its money figures are covered by tests; its screens are checked at 375, 820 and desktop widths; its tests pass; and its open items above are either closed or recorded as an owner decision.
