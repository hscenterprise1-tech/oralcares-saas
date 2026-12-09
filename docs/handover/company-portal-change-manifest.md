# Company Portal — change manifest (9 Dec 2026)

Nothing is committed. The working tree (317 entries) mixes Company work with another session's Clinic work. **Attribution below comes from the audit and checkpoint documents and from paths; it was not proven file by file.** Before committing, someone must diff each shared file and split by hunk.

## A. Company-only (new or changed by Company work)

**Marketing handoff, webhook and sandbox (this pass and 9 Dec earlier)**
- `app/Http/Controllers/Company/Marketing/MarketingWhatsAppConversationController.php`
- `app/Support/MetaSandbox.php` (new)
- `app/Services/Marketing/Providers/MetaInstagramProvider.php`
- `tests/Feature/Marketing/MarketingHandoffAuthorizationTest.php` (new, 6)
- `tests/Feature/Marketing/MetaSandboxGateTest.php` (new, 7)
- `tests/Feature/Company/RemainingRouteGapsTest.php` (new, 14)
- `tests/Feature/Company/Integrations/IntegrationsTest.php` (+3 webhook cases on production/staging)
- `tests/Feature/ExampleTest.php` (root now redirects to sign-in)

**Payroll** — `PayrollService.php`, `PayrollController.php`, `PayrollPeriodDetail.tsx`, `PayrollLifecycleTest.php`.

**Finance and provisioning (6 Dec)** — `PaymentRecorder.php`, `RevenueMetrics.php`, `app/Support/Finance/`, `FinanceController.php`, `FinanceWorkspaceService.php`, `CollectionsService.php`, `CommercialReversalService.php`, `CommercialLedgerService.php`, `PaymentService.php`, `QuotationController.php`, `DealProvisioningController.php`, `CustomerProvisioningEngine.php`, `ProvisioningRunStatus.php`, `ReplaceProvisioningCard.tsx`, `VoidPaymentModal.tsx`, `RecordPaymentModal.tsx`, `ReceivePaymentModal.tsx`, `RecordAdvancePaymentModal.tsx`, finance workspace pages, `FinanceAttributePayments.php`, migration `2026_12_06_001543_add_void_and_idempotency_columns_to_payments_table.php`, `phpunit.company-mysql.xml`, `tests/ConcurrencyCompany/`.

**CRM, customers, people, reports, roles** — `LeadPolicy.php`, `StoreLeadRequest.php`, `UpdateLeadRequest.php`, `IndianMobile.php`, `DealPageService.php`, `DealDetailService.php`, `LeadAutomationService.php`, `SalesTargetService.php`, `CrmMetricsService.php`, `LeadMergeController.php`, `AccountController.php`, `SubscriptionOrderController.php`, `SubscriptionOrderService.php`, `AccountLifecycleService.php`, `EmployeeController.php`, `RoleController.php`, `CompanyRoleService.php`, `CompanyRoleCatalogueSeeder.php`, `SettingsController.php`, `ReportController.php`, `CompanyReportService.php`, `CompanyDashboardService.php`, `OwnerCommandCenter.php`, `BusinessCalendarEvents.php`, `GoalProgressService.php`, `StoredTimeConversion.php`, `ConvertStoredTimesToIst.php` (**never run**), Company pages and `design/Crm*.tsx`, matching tests under `tests/Feature/Company/**` and `tests/Feature/Platform/StoredTimeConversionTest.php`.

**Marketing (earlier)** — `MarketingAutomationController.php`, `MarketingCampaignController.php`, Marketing builder, import and quick-reply pages.

**Documents** — `docs/handover/**`, `docs/audit/company-portal-audit-2026-12-05.md`, `docs/audit/p0-checkpoint-2026-12-06.md`.

## B. Shared files — split by hunk before committing
| File | Company hunk | Other hunks |
|---|---|---|
| `routes/web.php` | root redirect, deal provisioning route, Company routes | Clinic routes, `clinic_entitled` middleware |
| `app/Services/Marketing/Providers/MetaWhatsAppProvider.php` | sandbox gate and failing on empty credentials | **Clinic WhatsApp also uses this class**; Clinic owner must accept the behaviour change |
| `config/services.php` | `meta_sandbox` key | — |
| `phpunit.xml` | `META_SANDBOX=true` | — |
| `.env.example` | `META_SANDBOX=false` and comment | other session's lines |
| `app/Models/Payment.php`, `CommercialPayment.php`, `CommercialInvoice.php`, `Lead.php` | void, idempotency and lead rules | Clinic billing also reads `Payment` |
| `app/Http/Middleware/CompanyPortalMiddleware.php` | Company access | check |
| `tests/Concurrency/Support/Race.php`, `worker.php` | none known | Clinic race harness |
| `.claude/launch.json` | restored to its original content | — |

## C. Not Company — leave out of the Company release
Clinic controllers, models, pages and tests; `Reception/*`, `Appointments/*`, `AppointmentConflictService`, `DayClosing`, `Inventory*`, `ClinicHoliday*`; `EntitlementResolver`, `ResourceLimitService`, `EnforceSubscriptionWindow`, `SearchRepository`, `config/security.php`, `BackfillLegacySubscriptions`, `SecurityProductionCheck`; and migrations `2026_12_06_014547_add_optional_floors_to_rooms_and_doctors`, `2026_12_06_234536_create_clinic_holidays_table`, `2026_12_07_000100_prepare_inventory_for_clinic_use`. **A production `php artisan migrate` would run these three.** They must be cleared by the Clinic owner, or the release must name the migrations to run.

## D. Migrations the Company release needs
Only `2026_12_06_001543_add_void_and_idempotency_columns_to_payments_table` (additive; has `down()`; rolling back loses void records made after it).

## E. Not changed
Real `.env`, any database other than disposable QA copies, the time converter's data, legacy roles, production or staging.

## 9 Dec 2026 verification pass
No application, test or migration file was changed in this pass; only documents under `docs/handover/` changed. `routes/web.php` (41 insertions, 13 deletions against HEAD) still mixes Company and Clinic hunks and must be split by hunk. Tree: 317 entries, uncommitted, nothing deployed.
