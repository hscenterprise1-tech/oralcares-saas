# Company Portal — page and route inventory

Generated 6 December 2026 from `php artisan route:list` and the controller sources; evidence column updated 9 December 2026 (second pass).

> **Browser column (updated 9 Dec 2026).** The last column is now the strongest evidence that exists for that route; it is never "—". Legend:
> - **Browser tested**: rendered in the in-app browser at 1440/1024/768/390/360. Rows that add "all roles signed in and tried it" were also requested by every role (22 pages). Sign-in, the two-factor challenge and two-factor set-up were browser tested on 9 Dec (rows marked "real form"); nothing is excluded now.
> - **Automated covered**: a Pest test exercises the route (authorised and, for writes, refused cases). Not a browser run.
> - **Mocked**: an external sender (WhatsApp, Instagram, clinic WhatsApp). Tested against a **fake** Meta adapter only; never live.
> - **HTTP tested**: reached by the role probe with disposable fixtures; no test and no browser run.
> - **Not tested**: none left. "Automated covered" is a test, not a browser run, and some of these rows rest on tests that only mention the route.
>
> Counts (453 rows): Browser tested 112, Automated covered 309, Mocked 31, HTTP tested 1, Not tested 0. A "Browser tested" page has not had every tab, filter, sort and export driven; the controls driven on 9 Dec are listed in `company-portal-test-build-report.md` (limitation L4). The "Tests" column counts test files from the 6 December sprint and was not recounted.

Totals: 453 Company routes; 176 GET routes; 107 routes that render an Inertia page (100 distinct page components); 277 write routes.

Columns: **Gate** = authorization found in the controller method (`Gate::authorize` etc.). **MW** = route middleware that checks a permission. **Tests** = number of test files that mention the route name or path.

## / (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `//` |  | Closure | closure route |  |  | 1 | Automated covered |

## account (5)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/account/two-factor` | `company.two-factor.show` | Company\Security\TwoFactorController@show | `Company/Security/TwoFactor` | manage-own-two-factor |  | 1 | Browser tested (9 Dec, QA copy, real form) |
| POST | `/company/account/two-factor/confirm` | `company.two-factor.confirm` | Company\Security\TwoFactorController@confirm |  | manage-own-two-factor |  | 1 | Browser tested (9 Dec, QA copy, real form) |
| POST | `/company/account/two-factor/disable` | `company.two-factor.disable` | Company\Security\TwoFactorController@disable |  | manage-own-two-factor |  | 1 | Automated covered |
| POST | `/company/account/two-factor/recovery-codes` | `company.two-factor.regenerate` | Company\Security\TwoFactorController@regenerate |  | manage-own-two-factor |  | 1 | Automated covered |
| POST | `/company/account/two-factor/start` | `company.two-factor.start` | Company\Security\TwoFactorController@start |  | manage-own-two-factor |  | 1 | Browser tested (9 Dec, QA copy, real form) |

## admin (7)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| POST | `/company/admin/addons` | `company.admin.addons.store` | Company\Admin\AddonController@store |  | crm.packages.manage, can:crm.packages.manage |  | 2 | Automated covered |
| PUT | `/company/admin/addons/{addon}` | `company.admin.addons.update` | Company\Admin\AddonController@update |  | crm.packages.manage, can:crm.packages.manage |  | 0 | Automated covered |
| DELETE | `/company/admin/addons/{addon}` | `company.admin.addons.destroy` | Company\Admin\AddonController@destroy |  | crm.packages.manage, can:crm.packages.manage |  | 1 | Automated covered |
| GET | `/company/admin/packages` | `company.admin.packages.index` | Company\Admin\PackageController@index | `Company/Admin/Packages/Index` | crm.packages.view, can:crm.packages.view |  | 5 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/admin/packages` | `company.admin.packages.store` | Company\Admin\PackageController@store |  | crm.packages.manage, can:crm.packages.manage |  | 4 | Automated covered |
| PUT | `/company/admin/packages/{package}` | `company.admin.packages.update` | Company\Admin\PackageController@update |  | crm.packages.manage, can:crm.packages.manage |  | 3 | Automated covered |
| DELETE | `/company/admin/packages/{package}` | `company.admin.packages.destroy` | Company\Admin\PackageController@destroy |  | crm.packages.manage, can:crm.packages.manage |  | 3 | Automated covered |

## administration (2)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/administration/settings` | `company.administration.settings.index` | Company\Administration\SettingsController@index | `Company/Administration/Settings/Index` | company.settings.manage |  | 2 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| PUT | `/company/administration/settings/company` | `company.administration.settings.company` | Company\Administration\SettingsController@updateCompany |  | company.settings.manage, can:company.settings.manage |  | 1 | Automated covered |

## audit (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/audit` | `company.audit.index` | Company\Operations\AuditController@index | `Company/Operations/AuditWorkspace` | view-audit-logs, can:view-audit-logs |  | 1 | Browser tested (rendered 5 widths; all roles signed in and tried it) |

## browser-unsupported (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/browser-unsupported` | `company.browser-unsupported` | Closure | closure route |  |  | 0 | Automated covered |

## calendar (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/calendar` | `company.calendar` | Company\Calendar\CalendarController@index | `Company/Calendar/Index` | create, manage-attendance, view-attendance |  | 2 | Browser tested (rendered 5 widths) |

## clinic-whatsapp (9)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/clinic-whatsapp` | `company.clinic-whatsapp.index` | Company\Integrations\ClinicWhatsAppController@index | `Company/Integrations/ClinicWhatsApp` | clinic-whatsapp.view, clinic-whatsapp.manage |  | 1 | Browser tested (rendered 5 widths) |
| GET | `/company/clinic-whatsapp/clinics` | `company.clinic-whatsapp.clinics` | Company\Integrations\ClinicWhatsAppController@clinics |  | clinic-whatsapp.manage |  | 0 | Automated covered |
| POST | `/company/clinic-whatsapp/connections` | `company.clinic-whatsapp.connections.store` | Company\Integrations\ClinicWhatsAppController@store |  | clinic-whatsapp.manage |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| PUT | `/company/clinic-whatsapp/connections/{connection}` | `company.clinic-whatsapp.connections.update` | Company\Integrations\ClinicWhatsAppController@update |  | clinic-whatsapp.manage |  | 0 | Mocked (fake Meta adapter) |
| POST | `/company/clinic-whatsapp/connections/{connection}/activate` | `company.clinic-whatsapp.connections.activate` | Company\Integrations\ClinicWhatsAppController@activate |  | clinic-whatsapp.manage |  | 0 | Mocked (fake Meta adapter) |
| POST | `/company/clinic-whatsapp/connections/{connection}/check` | `company.clinic-whatsapp.connections.check` | Company\Integrations\ClinicWhatsAppController@check |  | clinic-whatsapp.manage |  | 0 | Mocked (fake Meta adapter) |
| POST | `/company/clinic-whatsapp/connections/{connection}/disable` | `company.clinic-whatsapp.connections.disable` | Company\Integrations\ClinicWhatsAppController@disable |  | clinic-whatsapp.manage |  | 0 | Mocked (fake Meta adapter) |
| POST | `/company/clinic-whatsapp/connections/{connection}/templates` | `company.clinic-whatsapp.connections.templates.store` | Company\Integrations\ClinicWhatsAppController@template |  | clinic-whatsapp.manage |  | 0 | Mocked (fake Meta adapter) |
| POST | `/company/clinic-whatsapp/connections/{connection}/templates/defaults` | `company.clinic-whatsapp.connections.templates.defaults` | Company\Integrations\ClinicWhatsAppController@seedTemplates |  | clinic-whatsapp.manage |  | 0 | Mocked (fake Meta adapter) |

## company (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company` |  | Closure | closure route |  |  | 35 | Automated covered |

## crm (131)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/crm` | `company.crm.dashboard` | Company\Crm\CrmDashboardController@index | `Company/Crm/Dashboard` | crm.dashboard.view, crm.overview.team, can:crm.dashboard.view |  | 12 | Browser tested (rendered 5 widths) |
| GET | `/company/crm/deals` | `company.crm.deals.index` | Company\Crm\DealController@index | `Company/Crm/Deals/Index` | viewAny, create, can:viewAny,App\Models\Lead |  | 16 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| GET | `/company/crm/deals/check-duplicate` | `company.crm.deals.check-duplicate` | Company\Crm\DealController@checkDuplicate |  | create |  | 1 | Automated covered |
| POST | `/company/crm/deals/views` | `company.crm.deals.views.store` | Company\Crm\DealController@storeSavedView |  | viewAny |  | 1 | Automated covered |
| DELETE | `/company/crm/deals/views/{savedView}` | `company.crm.deals.views.destroy` | Company\Crm\DealController@destroySavedView |  |  |  | 1 | Automated covered |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/demos` | `company.crm.demos.index` | Illuminate\Routing\RedirectController |  | can:viewAny,App\Models\Demo |  | 3 | Automated covered (redirect) |
| POST | `/company/crm/demos` | `company.crm.demos.store` | Company\Crm\DemoController@store |  | create, update | workspaceService | 7 | Automated covered |
| GET | `/company/crm/demos/{demo}` | `company.crm.demos.show` | Company\Crm\DemoController@show | `Company/Crm/Demos/Show` | view |  | 1 | Browser tested (rendered 5 widths) |
| PUT|PATCH | `/company/crm/demos/{demo}` | `company.crm.demos.update` | Company\Crm\DemoController@update |  | update |  | 4 | Automated covered |
| DELETE | `/company/crm/demos/{demo}` | `company.crm.demos.destroy` | Company\Crm\DemoController@destroy |  | delete |  | 1 | Automated covered |
| POST | `/company/crm/demos/{demo}/cancel` | `company.crm.demos.cancel` | Company\Crm\DemoController@cancel |  | update | workspaceService | 1 | Automated covered |
| POST | `/company/crm/demos/{demo}/complete` | `company.crm.demos.complete` | Company\Crm\DemoController@complete |  | update | workspaceService | 4 | Automated covered |
| POST | `/company/crm/demos/{demo}/confirm` | `company.crm.demos.confirm` | Company\Crm\DemoController@confirm |  | update | workspaceService | 3 | Automated covered |
| POST | `/company/crm/demos/{demo}/no-show` | `company.crm.demos.no-show` | Company\Crm\DemoController@noShow |  | update | workspaceService | 1 | Automated covered |
| POST | `/company/crm/demos/{demo}/reschedule` | `company.crm.demos.reschedule` | Company\Crm\DemoController@reschedule |  | update | workspaceService | 1 | Automated covered |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/leads` | `company.crm.leads.index` | Illuminate\Routing\RedirectController |  | can:viewAny,App\Models\Lead |  | 4 | Automated covered (redirect) |
| POST | `/company/crm/leads` | `company.crm.leads.store` | Company\Crm\LeadController@store |  | create | workspaceService | 8 | Automated covered |
| POST | `/company/crm/leads/batch-reassign` | `company.crm.leads.batch-reassign` | Company\Crm\LeadController@batchReassign |  | create, can:create,App\Models\Lead | workspaceService | 3 | Automated covered |
| POST | `/company/crm/leads/batch-stage` | `company.crm.leads.batch-stage` | Company\Crm\LeadController@batchStage |  | create, can:create,App\Models\Lead | workspaceService | 1 | Automated covered |
| POST | `/company/crm/leads/batch-task` | `company.crm.leads.batch-task` | Company\Crm\LeadController@batchTask |  | create, can:create,App\Models\Lead |  | 1 | Automated covered |
| GET | `/company/crm/leads/create` | `company.crm.leads.create` | Company\Crm\LeadController@create | `Company/Crm/Leads/Create` | create | workspaceService | 1 | Browser tested (rendered 5 widths) |
| GET | `/company/crm/leads/export` | `company.crm.leads.export` | Company\Crm\LeadController@export |  | viewAny, can:viewAny,App\Models\Lead | workspaceService | 4 | Automated covered |
| POST | `/company/crm/leads/import/preview` | `company.crm.leads.import.preview` | Company\Crm\LeadImportController@preview |  | create |  | 1 | Automated covered |
| POST | `/company/crm/leads/import/process` | `company.crm.leads.import.process` | Company\Crm\LeadImportController@process |  | create |  | 1 | Automated covered |
| GET | `/company/crm/leads/import/{import}/status` | `company.crm.leads.import.status` | Company\Crm\LeadImportController@status |  | create |  | 1 | Automated covered |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/leads/pipeline` | `company.crm.leads.pipeline` | Illuminate\Routing\RedirectController |  | can:viewAny,App\Models\Lead |  | 2 | Automated covered (redirect) |
| POST | `/company/crm/leads/{lead}/provisioning/replace` | `company.crm.leads.provisioning.replace` | Company\Crm\DealProvisioningController@replace |  | can:cs.accounts.manage, throttle:10,1 | ClinicProvisioning | 1 | Browser tested (authorized and restricted role) + Automated covered |
| GET | `/company/crm/leads/{lead}` | `company.crm.leads.show` | Company\Crm\LeadController@show | `Company/Crm/Leads/Show` | view | DealPageService, DealJourneyService | 19 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| PUT|PATCH | `/company/crm/leads/{lead}` | `company.crm.leads.update` | Company\Crm\LeadController@update |  | update | workspaceService | 10 | Automated covered |
| DELETE | `/company/crm/leads/{lead}` | `company.crm.leads.destroy` | Company\Crm\LeadController@destroy |  | delete |  | 2 | Automated covered |
| POST | `/company/crm/leads/{lead}/activities` | `company.crm.leads.activities.store` | Company\Crm\LeadActivityController@store |  | update |  | 5 | Automated covered |
| POST | `/company/crm/leads/{lead}/assign` | `company.crm.leads.assign` | Company\Crm\LeadController@assign |  | update | workspaceService | 2 | Automated covered |
| POST | `/company/crm/leads/{lead}/call-disposition` | `company.crm.leads.call-disposition` | Company\Crm\LeadController@dispositionCall |  | update | workspaceService | 4 | Automated covered |
| POST | `/company/crm/leads/{lead}/communications` | `company.crm.leads.communications` | Company\Crm\LeadController@logCommunication |  | update | workspaceService | 0 | Automated covered |
| POST | `/company/crm/leads/{lead}/contacts` | `company.crm.leads.contacts.store` | Company\Crm\DealContactController@store |  | update |  | 1 | Automated covered |
| PUT | `/company/crm/leads/{lead}/contacts/{contact}` | `company.crm.leads.contacts.update` | Company\Crm\DealContactController@update |  | update |  | 1 | Automated covered |
| DELETE | `/company/crm/leads/{lead}/contacts/{contact}` | `company.crm.leads.contacts.destroy` | Company\Crm\DealContactController@destroy |  | update |  | 2 | Automated covered |
| POST | `/company/crm/leads/{lead}/contacts/{contact}/promote` | `company.crm.leads.contacts.promote` | Company\Crm\DealContactController@promote |  | update |  | 1 | Automated covered |
| POST | `/company/crm/leads/{lead}/convert` | `company.crm.leads.convert` | Company\Crm\LeadController@convert |  | update | workspaceService | 4 | Automated covered |
| POST | `/company/crm/leads/{lead}/create-quotation` | `company.crm.leads.create-quotation` | Company\Crm\QuotationController@store |  | create, update | workspaceService | 6 | Automated covered |
| POST | `/company/crm/leads/{lead}/create-trial` | `company.crm.leads.create-trial` | Company\Crm\TrialController@storeForLead |  | create | leadWorkspaceService | 7 | Automated covered |
| POST | `/company/crm/leads/{lead}/documents` | `company.crm.leads.documents.store` | Company\Crm\CrmDocumentController@store |  | update |  | 2 | Automated covered |
| DELETE | `/company/crm/leads/{lead}/documents/{document}` | `company.crm.leads.documents.destroy` | Company\Crm\CrmDocumentController@destroy |  | update |  | 1 | Automated covered |
| GET | `/company/crm/leads/{lead}/documents/{document}/download` | `company.crm.leads.documents.download` | Company\Crm\CrmDocumentController@download |  | view |  | 1 | Automated covered |
| POST | `/company/crm/leads/{lead}/email` | `company.crm.leads.email.store` | Company\Crm\LeadEmailController@store |  | update |  | 2 | Automated covered |
| POST | `/company/crm/leads/{lead}/email/{thread}/retry` | `company.crm.leads.email.retry` | Company\Crm\LeadEmailController@retry |  | update |  | 1 | Automated covered |
| POST | `/company/crm/leads/{lead}/followup/complete` | `company.crm.leads.followup.complete` | Company\Crm\LeadController@completeFollowup |  | update | workspaceService | 2 | Automated covered |
| POST | `/company/crm/leads/{lead}/merge` | `company.crm.leads.merge` | Company\Crm\LeadMergeController@store |  | update |  | 1 | Automated covered |
| GET | `/company/crm/leads/{lead}/merge-candidates` | `company.crm.leads.merge-candidates` | Company\Crm\LeadMergeController@candidates |  | update |  | 1 | Automated covered |
| PUT | `/company/crm/leads/{lead}/package` | `company.crm.leads.package` | Company\Crm\LeadController@changePackage |  | update | workspaceService | 1 | Automated covered |
| GET | `/company/crm/leads/{lead}/plan-options` | `company.crm.quotations.plan-options` | Company\Crm\QuotationController@planOptions |  | update |  | 2 | Automated covered |
| GET | `/company/crm/leads/{lead}/profile` | `company.crm.leads.profile` | Company\Crm\LeadController@profile | `Company/Crm/Leads/Profile` | view | DealPageService | 3 | Browser tested (rendered 5 widths) |
| POST | `/company/crm/leads/{lead}/reopen` | `company.crm.leads.reopen` | Company\Crm\LeadController@reopen |  | update | workspaceService | 2 | Automated covered |
| POST | `/company/crm/leads/{lead}/schedule-demo` | `company.crm.leads.schedule-demo` | Company\Crm\DemoController@store |  | create, update | workspaceService | 2 | Automated covered |
| POST | `/company/crm/leads/{lead}/tasks` | `company.crm.leads.tasks.store` | Company\Crm\CrmTaskController@store |  | update |  | 5 | Automated covered |
| DELETE | `/company/crm/leads/{lead}/tasks/{task}` | `company.crm.leads.tasks.destroy` | Company\Crm\CrmTaskController@destroy |  | update |  | 1 | Automated covered |
| POST | `/company/crm/leads/{lead}/tasks/{task}/complete` | `company.crm.leads.tasks.complete` | Company\Crm\CrmTaskController@complete |  | update |  | 3 | Automated covered |
| POST | `/company/crm/leads/{lead}/transition` | `company.crm.leads.transition` | Company\Crm\LeadController@transitionStage |  | update | DealStageService, workspaceService | 10 | Automated covered |
| POST | `/company/crm/leads/{lead}/triage` | `company.crm.leads.triage` | Company\Crm\SalesOperationsController@triage |  | update | workspaceService | 1 | Automated covered |
| POST | `/company/crm/leads/{lead}/whatsapp` | `company.crm.leads.whatsapp` | Company\Crm\LeadController@sendWhatsApp |  | update | DealConversationService | 0 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/crm/leads/{lead}/winback` | `company.crm.leads.winback` | Company\Crm\SalesOperationsController@scheduleWinBack |  | update | workspaceService | 1 | Automated covered |
| GET | `/company/crm/my-workspace` | `company.crm.my-workspace` | Company\Crm\LeadController@myWorkspace | `Company/Crm/MyWorkspace` | viewAny, can:viewAny,App\Models\Lead |  | 9 | Browser tested (rendered 5 widths) |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/onboarding` | `company.crm.onboarding.index` | Illuminate\Routing\RedirectController |  | can:crm.onboarding.view |  | 5 | Automated covered (redirect) |
| GET | `/company/crm/onboarding/{onboarding}` | `company.crm.onboarding.show` | Closure | closure route | can:crm.onboarding.view |  | 0 | HTTP tested (role probe, fixtures) |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/operations` | `company.crm.operations.index` | Illuminate\Routing\RedirectController |  | can:crm.operations.view |  | 4 | Automated covered (redirect) |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/organizations` | `company.crm.organizations.index` | Illuminate\Routing\RedirectController |  | can:viewAny,App\Models\Organization |  | 5 | Automated covered (redirect) |
| GET | `/company/crm/organizations/{organization}` | `company.crm.organizations.show` | Closure | closure route | can:view,organization |  | 0 | Automated covered |
| PUT | `/company/crm/organizations/{organization}` | `company.crm.organizations.update` | Company\CustomerSuccess\AccountController@update |  | update, can:update,organization | AccountSnapshotService | 2 | Automated covered |
| GET | `/company/crm/overview` | `company.crm.overview` | Company\Crm\CrmDashboardController@index | `Company/Crm/Dashboard` | crm.dashboard.view, crm.overview.team, can:crm.dashboard.view |  | 5 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/pipeline` | `company.crm.pipeline` | Illuminate\Routing\RedirectController |  | can:viewAny,App\Models\Lead |  | 3 | Automated covered (redirect) |
| GET | `/company/crm/quotations` | `company.crm.quotations.index` | Company\Crm\QuotationController@index | `Company/Crm/Commercial/Index` | viewAny |  | 3 | Browser tested (rendered 5 widths) |
| POST | `/company/crm/quotations` | `company.crm.quotations.store` | Company\Crm\QuotationController@store |  | create, update | workspaceService | 6 | Automated covered |
| GET | `/company/crm/quotations/deal-options` | `company.crm.quotations.deal-options` | Company\Crm\QuotationController@dealOptions |  | create |  | 1 | Automated covered |
| GET | `/company/crm/quotations/{quotation}` | `company.crm.quotations.show` | Company\Crm\QuotationController@show | `Company/Crm/Commercial/Show` | view |  | 5 | Browser tested (rendered 5 widths) |
| PUT|PATCH | `/company/crm/quotations/{quotation}` | `company.crm.quotations.update` | Company\Crm\QuotationController@update |  | update |  | 3 | Automated covered |
| DELETE | `/company/crm/quotations/{quotation}` | `company.crm.quotations.destroy` | Company\Crm\QuotationController@destroy |  | delete |  | 0 | Automated covered |
| POST | `/company/crm/quotations/{quotation}/approve` | `company.crm.quotations.approve` | Company\Crm\QuotationController@approve |  | crm.quotations.approve, update | workspaceService | 4 | Automated covered |
| PUT | `/company/crm/quotations/{quotation}/discount` | `company.crm.quotations.discount` | Company\Crm\QuotationController@discount |  | update | workspaceService | 5 | Automated covered |
| POST | `/company/crm/quotations/{quotation}/payment-link` | `company.crm.quotations.payment-link` | Company\Crm\QuotationController@paymentLink |  | recordPayment |  | 1 | Automated covered |
| POST | `/company/crm/quotations/{quotation}/payments` | `company.crm.quotations.payments.store` | Company\Crm\QuotationController@storePayment |  | recordPayment | PaymentRecorder, CommercialLedgerService | 6 | Automated covered |
| GET | `/company/crm/quotations/{quotation}/payments/{payment}/receipt` | `company.crm.quotations.payments.receipt` | Company\Crm\QuotationController@receipt |  | view |  | 2 | Automated covered |
| GET | `/company/crm/quotations/{quotation}/payments/{payment}/receipt/pdf` | `company.crm.quotations.payments.receipt.pdf` | Company\Crm\QuotationController@receiptPdf |  | view |  | 1 | Automated covered |
| GET | `/company/crm/quotations/{quotation}/pdf` | `company.crm.quotations.pdf` | Company\Crm\QuotationController@pdf |  | view |  | 3 | Automated covered |
| GET | `/company/crm/quotations/{quotation}/printable` | `company.crm.quotations.printable` | Company\Crm\QuotationController@printable |  | view |  | 3 | Automated covered |
| POST | `/company/crm/quotations/{quotation}/proforma` | `company.crm.quotations.proforma.issue` | Company\Crm\QuotationController@issueProforma |  | update | workspaceService | 1 | Automated covered |
| GET | `/company/crm/quotations/{quotation}/proforma` | `company.crm.quotations.proforma` | Company\Crm\QuotationController@proforma |  | view |  | 2 | Automated covered |
| GET | `/company/crm/quotations/{quotation}/proforma/pdf` | `company.crm.quotations.proforma.pdf` | Company\Crm\QuotationController@proformaPdf |  | view |  | 1 | Automated covered |
| POST | `/company/crm/quotations/{quotation}/reject` | `company.crm.quotations.reject` | Company\Crm\QuotationController@reject |  | crm.quotations.approve, update | workspaceService | 2 | Automated covered |
| POST | `/company/crm/quotations/{quotation}/resend` | `company.crm.quotations.resend` | Company\Crm\QuotationController@resend |  | update | workspaceService | 1 | Automated covered |
| POST | `/company/crm/quotations/{quotation}/revise` | `company.crm.quotations.revise` | Company\Crm\QuotationController@revise |  | update | workspaceService | 4 | Automated covered |
| POST | `/company/crm/quotations/{quotation}/send` | `company.crm.quotations.send` | Company\Crm\QuotationController@send |  | update | workspaceService | 3 | Automated covered |
| GET | `/company/crm/quotations/{quotation}/tax-invoice` | `company.crm.quotations.tax-invoice` | Company\Crm\QuotationController@taxInvoice |  | view |  | 2 | Automated covered |
| GET | `/company/crm/quotations/{quotation}/tax-invoice/pdf` | `company.crm.quotations.tax-invoice.pdf` | Company\Crm\QuotationController@taxInvoicePdf |  | view |  | 1 | Automated covered |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/renewals` | `company.crm.renewals.index` | Illuminate\Routing\RedirectController |  | can:crm.renewals.view |  | 4 | Automated covered (redirect) |
| GET | `/company/crm/settings` | `company.crm.settings.index` | Company\Crm\CrmSettingsController@index | `Company/Crm/Settings/Index` | company.settings.manage, can:crm.dashboard.view |  | 1 | Browser tested (rendered 5 widths) |
| PUT | `/company/crm/settings` | `company.crm.settings.update` | Company\Crm\CrmSettingsController@update |  | company.settings.manage, can:company.settings.manage |  | 1 | Automated covered |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/subscriptions` | `company.crm.subscriptions.index` | Illuminate\Routing\RedirectController |  | can:crm.subscriptions.view |  | 4 | Automated covered (redirect) |
| GET | `/company/crm/targets` | `company.crm.targets.index` | Company\Crm\SalesTargetController@index | `Company/Crm/Targets/Index` | crm.targets.manage, can:crm.targets.view |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/crm/targets` | `company.crm.targets.store` | Company\Crm\SalesTargetController@store |  | crm.targets.manage |  | 1 | Automated covered |
| POST | `/company/crm/targets/copy` | `company.crm.targets.copy` | Company\Crm\SalesTargetController@copy |  | crm.targets.manage |  | 1 | Automated covered |
| POST | `/company/crm/targets/{userId}/paid` | `company.crm.targets.paid` | Company\Crm\SalesTargetController@paid |  | crm.targets.manage |  | 1 | Automated covered |
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/crm/tasks` | `company.crm.tasks.index` | Illuminate\Routing\RedirectController |  | can:viewAny,App\Models\Task |  | 3 | Automated covered (redirect) |
| POST | `/company/crm/tasks` | `company.crm.tasks.store` | Company\Crm\TaskController@store |  | create |  | 4 | Automated covered |
| PUT|PATCH | `/company/crm/tasks/{task}` | `company.crm.tasks.update` | Company\Crm\TaskController@update |  | update |  | 1 | Automated covered |
| DELETE | `/company/crm/tasks/{task}` | `company.crm.tasks.destroy` | Company\Crm\TaskController@destroy |  | delete |  | 1 | Automated covered |
| POST | `/company/crm/tasks/{task}/complete` | `company.crm.tasks.complete` | Company\Crm\TaskController@complete |  | update |  | 1 | Automated covered |
| GET | `/company/crm/teams` | `company.crm.teams.index` | Company\Crm\TeamController@index | `Company/Crm/Teams/Index` | crm.teams.view, crm.teams.manage, crm.overview.team, can:crm.teams.view |  | 5 | Browser tested (rendered 5 widths) |
| POST | `/company/crm/teams` | `company.crm.teams.store` | Company\Crm\TeamController@store |  | crm.teams.manage, can:crm.teams.manage |  | 4 | Automated covered |
| GET | `/company/crm/teams/{team}` | `company.crm.teams.show` | Company\Crm\TeamController@show | `Company/Crm/Teams/Show` | crm.teams.view, crm.overview.team, crm.teams.manage, can:crm.teams.view |  | 1 | Browser tested (rendered 5 widths) |
| PUT | `/company/crm/teams/{team}` | `company.crm.teams.update` | Company\Crm\TeamController@update |  | crm.teams.manage, can:crm.teams.manage |  | 2 | Automated covered |
| DELETE | `/company/crm/teams/{team}` | `company.crm.teams.destroy` | Company\Crm\TeamController@destroy |  | crm.teams.manage, can:crm.teams.manage |  | 2 | Automated covered |
| POST | `/company/crm/teams/{team}/members` | `company.crm.teams.members.store` | Company\Crm\TeamController@addMember |  | crm.teams.manage, can:crm.teams.manage |  | 2 | Automated covered |
| DELETE | `/company/crm/teams/{team}/members/{user}` | `company.crm.teams.members.destroy` | Company\Crm\TeamController@removeMember |  | crm.teams.manage, can:crm.teams.manage |  | 1 | Automated covered |
| POST | `/company/crm/teams/{team}/toggle-active` | `company.crm.teams.toggle-active` | Company\Crm\TeamController@toggleActive |  | crm.teams.manage, can:crm.teams.manage |  | 1 | Automated covered |
| GET | `/company/crm/trials` | `company.crm.trials.index` | Company\Crm\TrialController@index | `Company/Crm/TrialsWorkspace` | viewAny |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/crm/trials` | `company.crm.trials.store` | Company\Crm\TrialController@store |  | create | leadWorkspaceService | 3 | Automated covered |
| GET | `/company/crm/trials/{trial}` | `company.crm.trials.show` | Company\Crm\TrialController@show | `Company/Crm/Trials/Show` | view |  | 2 | Browser tested (rendered 5 widths) |
| PUT|PATCH | `/company/crm/trials/{trial}` | `company.crm.trials.update` | Company\Crm\TrialController@update |  | update |  | 3 | Automated covered |
| DELETE | `/company/crm/trials/{trial}` | `company.crm.trials.destroy` | Company\Crm\TrialController@destroy |  | delete |  | 0 | Automated covered |
| POST | `/company/crm/trials/{trial}/cancel` | `company.crm.trials.cancel` | Company\Crm\TrialController@cancel |  | provision |  | 2 | Automated covered |
| POST | `/company/crm/trials/{trial}/checklist` | `company.crm.trials.checklist` | Company\Crm\TrialController@checklist |  | update | leadWorkspaceService | 0 | Automated covered |
| POST | `/company/crm/trials/{trial}/complete` | `company.crm.trials.complete` | Company\Crm\TrialController@complete |  | complete | leadWorkspaceService | 1 | Automated covered |
| POST | `/company/crm/trials/{trial}/extend` | `company.crm.trials.extend` | Company\Crm\TrialController@extend |  | provision |  | 4 | Automated covered |
| POST | `/company/crm/trials/{trial}/extension-requests` | `company.crm.trials.extension-requests.store` | Company\Crm\TrialController@requestExtension |  | requestExtension |  | 3 | Automated covered |
| POST | `/company/crm/trials/{trial}/extension-requests/{extensionRequest}/approve` | `company.crm.trials.extension-requests.approve` | Company\Crm\TrialController@approveExtension |  | approveExtension |  | 3 | Automated covered |
| POST | `/company/crm/trials/{trial}/extension-requests/{extensionRequest}/reject` | `company.crm.trials.extension-requests.reject` | Company\Crm\TrialController@rejectExtension |  | approveExtension |  | 3 | Automated covered |
| POST | `/company/crm/trials/{trial}/mark-lost` | `company.crm.trials.mark-lost` | Company\Crm\TrialController@markLost |  | provision |  | 1 | Automated covered |
| POST | `/company/crm/trials/{trial}/resend-handover` | `company.crm.trials.resend-handover` | Company\Crm\TrialController@resendHandover |  | provision |  | 2 | Automated covered |
| POST | `/company/crm/trials/{trial}/retry` | `company.crm.trials.retry` | Company\Crm\TrialController@retry |  | provision |  | 4 | Automated covered |
| POST | `/company/crm/trials/{trial}/setup-link` | `company.crm.trials.setup-link` | Company\Crm\TrialController@setupLink |  | provision |  | 1 | Automated covered |
| POST | `/company/crm/trials/{trial}/sync-usage` | `company.crm.trials.sync-usage` | Company\Crm\TrialController@syncUsage |  | view |  | 0 | Automated covered |

## customer-success (35)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/customer-success` | `company.customer-success.overview` | Company\CustomerSuccess\OverviewController@index | `Company/CustomerSuccess/Overview/Index` | viewAny, cs.accounts.manage, can:viewAny,App\Models\Organization |  | 6 | Browser tested (rendered 5 widths) |
| GET | `/company/customer-success/accounts` | `company.customer-success.accounts.index` | Company\CustomerSuccess\AccountController@index | `Company/CustomerSuccess/Accounts/Index` | viewAny, cs.accounts.manage, manage-organizations, can:viewAny,App\Models\Organization | CustomerStateService | 9 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/customer-success/accounts/bulk` | `company.customer-success.accounts.bulk` | Company\CustomerSuccess\AccountController@bulkUpdate |  | cs.accounts.manage, can:cs.accounts.manage | AccountSnapshotService | 1 | Automated covered |
| GET | `/company/customer-success/accounts/export` | `company.customer-success.accounts.export` | Company\CustomerSuccess\AccountController@export |  | viewAny, can:viewAny,App\Models\Organization |  | 2 | Automated covered |
| GET | `/company/customer-success/accounts/{organization}` | `company.customer-success.accounts.show` | Company\CustomerSuccess\AccountController@show | `Company/CustomerSuccess/Accounts/Show` | view, cs.accounts.manage, update, can:view,organization | AccountLifecycleService, CustomerStateService, CustomerJourneyService, SubscriptionOrderService | 11 | Browser tested (rendered 5 widths) |
| PUT | `/company/customer-success/accounts/{organization}` | `company.customer-success.accounts.update` | Company\CustomerSuccess\AccountController@update |  | update, can:update,organization | AccountSnapshotService | 3 | Automated covered |
| POST | `/company/customer-success/accounts/{organization}/clinics` | `company.customer-success.accounts.clinics.store` | Company\CustomerSuccess\AccountStructureController@storeClinic |  | update, can:update,organization |  | 3 | Automated covered |
| PUT | `/company/customer-success/accounts/{organization}/clinics/{clinic}` | `company.customer-success.accounts.clinics.update` | Company\CustomerSuccess\AccountStructureController@updateClinic |  | update, can:update,organization |  | 1 | Automated covered |
| POST | `/company/customer-success/accounts/{organization}/clinics/{clinic}/branches` | `company.customer-success.accounts.clinics.branches.store` | Company\CustomerSuccess\AccountStructureController@storeBranch |  | update, can:update,organization |  | 2 | Automated covered |
| PUT | `/company/customer-success/accounts/{organization}/clinics/{clinic}/branches/{branch}` | `company.customer-success.accounts.clinics.branches.update` | Company\CustomerSuccess\AccountStructureController@updateBranch |  | update, can:update,organization |  | 1 | Automated covered |
| POST | `/company/customer-success/accounts/{organization}/contact` | `company.customer-success.accounts.contact` | Company\CustomerSuccess\AccountActivityController@storeContact |  | can:view,organization |  | 1 | Automated covered |
| POST | `/company/customer-success/accounts/{organization}/follow-ups` | `company.customer-success.accounts.follow-ups.store` | Company\CustomerSuccess\AccountActivityController@storeFollowUp |  | can:view,organization |  | 1 | Automated covered |
| POST | `/company/customer-success/accounts/{organization}/follow-ups/{task}/complete` | `company.customer-success.accounts.follow-ups.complete` | Company\CustomerSuccess\AccountActivityController@completeFollowUp |  | can:view,organization |  | 1 | Automated covered |
| POST | `/company/customer-success/accounts/{organization}/onboarding/complete-step` | `company.customer-success.accounts.onboarding.complete-step` | Company\CustomerSuccess\AccountController@completeOnboardingStep |  | update, can:update,organization | AccountSnapshotService | 5 | Automated covered |
| POST | `/company/customer-success/accounts/{organization}/onboarding/mark-go-live` | `company.customer-success.accounts.onboarding.mark-go-live` | Company\CustomerSuccess\AccountController@markGoLive |  | update, can:update,organization | AccountSnapshotService | 3 | Automated covered |
| POST | `/company/customer-success/accounts/{organization}/onboarding/resend-invite` | `company.customer-success.accounts.onboarding.resend-invite` | Company\CustomerSuccess\AccountController@resendOnboardingInvite |  | update, can:update,organization | OwnerInvitationService | 2 | Automated covered |
| GET | `/company/customer-success/customers` | `company.customer-success.customers.index` | Company\CustomerSuccess\AccountController@index | `Company/CustomerSuccess/Accounts/Index` | viewAny, cs.accounts.manage, manage-organizations, can:viewAny,App\Models\Organization | CustomerStateService | 1 | Browser tested (rendered 5 widths) |
| GET | `/company/customer-success/lifecycle` | `company.customer-success.lifecycle.index` | Company\Lifecycle\ProvisioningController@index | `Company/Lifecycle/ProvisioningWorkspace` | view-provisioning, can:view-provisioning |  | 2 | Browser tested (rendered 5 widths) |
| DELETE | `/company/customer-success/orders/{order}` | `company.customer-success.orders.destroy` | Company\CustomerSuccess\SubscriptionOrderController@destroy |  | can:cs.accounts.manage |  | 0 | Automated covered |
| POST | `/company/customer-success/orders/{order}/payments` | `company.customer-success.orders.payments.store` | Company\CustomerSuccess\SubscriptionOrderController@pay |  | recordPayment, can:cs.accounts.manage |  | 1 | Automated covered |
| GET | `/company/customer-success/renewals` | `company.customer-success.renewals.index` | Company\CustomerSuccess\RenewalController@index | `Company/CustomerSuccess/Renewals/Index` | cs.renewals.view, cs.accounts.manage, view-organizations, can:cs.renewals.view | renewalService, SubscriptionOrderService, MrrService | 5 | Browser tested (rendered 5 widths) |
| GET | `/company/customer-success/setup` | `company.customer-success.setup.index` | Company\CustomerSuccess\SetupController@index | `Company/CustomerSuccess/Setup/Index` | viewAny, can:viewAny,App\Models\Organization |  | 2 | Browser tested (rendered 5 widths) |
| GET | `/company/customer-success/subscriptions` | `company.customer-success.subscriptions.index` | Company\Lifecycle\SubscriptionController@index | `Company/Lifecycle/SubscriptionsWorkspace` | view-subscriptions, view-renewals, view-organizations, can:view-subscriptions |  | 3 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/customer-success/subscriptions/bill-renewals` | `company.customer-success.subscriptions.bill-renewals` | Company\CustomerSuccess\SubscriptionOrderController@billRenewals |  | cs.accounts.manage, can:cs.accounts.manage |  | 0 | Automated covered |
| POST | `/company/customer-success/subscriptions/bulk-renew` | `company.customer-success.subscriptions.bulk-renew` | Company\CustomerSuccess\SubscriptionActionController@bulkRenew |  | cs.accounts.manage, can:cs.accounts.manage |  | 1 | Automated covered |
| GET | `/company/customer-success/subscriptions/{subscription}` | `company.customer-success.subscriptions.show` | Company\Lifecycle\SubscriptionController@show | `Company/Lifecycle/SubscriptionDetail` | view-subscriptions, view-renewals, view-organizations, can:view-subscriptions |  | 2 | Browser tested (rendered 5 widths) |
| POST | `/company/customer-success/subscriptions/{subscription}/addons` | `company.customer-success.subscriptions.addons.store` | Company\CustomerSuccess\SubscriptionActionController@addAddon |  | can:cs.accounts.manage |  | 1 | Automated covered |
| DELETE | `/company/customer-success/subscriptions/{subscription}/addons/{addon}` | `company.customer-success.subscriptions.addons.destroy` | Company\CustomerSuccess\SubscriptionActionController@removeAddon |  | can:cs.accounts.manage |  | 1 | Automated covered |
| POST | `/company/customer-success/subscriptions/{subscription}/cancel` | `company.customer-success.subscriptions.cancel` | Company\CustomerSuccess\SubscriptionActionController@cancel |  | can:cs.accounts.manage |  | 1 | Automated covered |
| POST | `/company/customer-success/subscriptions/{subscription}/change-plan` | `company.customer-success.subscriptions.change-plan` | Company\CustomerSuccess\SubscriptionActionController@changePlan |  | can:cs.accounts.manage |  | 2 | Automated covered |
| POST | `/company/customer-success/subscriptions/{subscription}/entitlements` | `company.customer-success.subscriptions.entitlements` | Company\CustomerSuccess\SubscriptionActionController@adjustEntitlements |  | can:cs.accounts.manage |  | 2 | Automated covered |
| POST | `/company/customer-success/subscriptions/{subscription}/orders` | `company.customer-success.subscriptions.orders.store` | Company\CustomerSuccess\SubscriptionOrderController@store |  | can:cs.accounts.manage |  | 1 | Automated covered |
| POST | `/company/customer-success/subscriptions/{subscription}/renew` | `company.customer-success.subscriptions.renew` | Company\CustomerSuccess\SubscriptionActionController@renew |  | can:cs.accounts.manage |  | 4 | Automated covered |
| POST | `/company/customer-success/subscriptions/{subscription}/value` | `company.customer-success.subscriptions.value` | Company\CustomerSuccess\SubscriptionActionController@recordValue |  | can:cs.accounts.manage |  | 1 | Automated covered |
| GET | `/company/customer-success/usage` | `company.customer-success.usage.index` | Company\Lifecycle\SubscriptionController@usage | `Company/Lifecycle/UsageWorkspace` | view-usage, can:view-usage |  | 3 | Browser tested (rendered 5 widths) |

## dashboard (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/dashboard` | `company.dashboard` | Company\CompanyDashboardController@index | `Company/Dashboard` | can:view executive dashboard |  | 9 | Browser tested (rendered 5 widths; all roles signed in and tried it) |

## error (3)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/error/403` | `company.error.403` | Closure | closure route |  |  | 0 | Automated covered |
| GET | `/company/error/404` | `company.error.404` | Closure | closure route |  |  | 0 | Automated covered |
| GET | `/company/error/500` | `company.error.500` | Closure | closure route |  |  | 0 | Automated covered |

## expense-receipts (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/expense-receipts/{expense}` | `company.expense-receipts.show` | Company\People\MySpaceController@receipt |  | view-expenses |  | 1 | Automated covered |

## finance (22)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/finance` | `company.finance.overview` | Company\Finance\FinanceController@overview | `Company/Finance/FinanceOverview` | view-expenses, view-payroll, view-invoices, can:view-finance | workspaceService | 6 | Browser tested (rendered 5 widths) |
| GET | `/company/finance/expenses` | `company.finance.expenses.index` | Company\Finance\FinanceController@expensesIndex | `Company/Finance/ExpensesWorkspace` | manage-expenses, approve-expenses, can:view-expenses | workspaceService | 3 | Browser tested (rendered 5 widths) |
| POST | `/company/finance/expenses` | `company.finance.expenses.store` | Company\Finance\FinanceController@expensesStore |  | manage-expenses, can:manage-expenses |  | 1 | Automated covered |
| POST | `/company/finance/expenses/{expense}/transition` | `company.finance.expenses.transition` | Company\Finance\FinanceController@expensesTransition |  | can:view-expenses |  | 2 | Automated covered |
| GET | `/company/finance/gst` | `company.finance.gst.index` | Company\Finance\GstReportController@index | `Company/Finance/GstReport` | can:view-invoices |  | 2 | Browser tested (rendered 5 widths) |
| GET | `/company/finance/gst/export` | `company.finance.gst.export` | Company\Finance\GstReportController@export |  | can:view-invoices |  | 2 | Automated covered |
| GET | `/company/finance/invoices` | `company.finance.invoices.index` | Company\Finance\FinanceController@invoices | `Company/Finance/InvoicesWorkspace` | manage-refunds, can:view-invoices | workspaceService | 3 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/finance/invoices/{invoice}/credit-notes` | `company.finance.invoices.credit-note` | Company\Finance\FinanceController@creditNote |  | manage-refunds, can:manage-refunds |  | 1 | Automated covered |
| GET | `/company/finance/invoices/{invoice}/credit-notes/{payment}` | `company.finance.invoices.credit-note.show` | Company\Finance\FinanceController@creditNoteDocument |  | view-invoices, can:view-invoices |  | 1 | Automated covered |
| GET | `/company/finance/invoices/{invoice}/credit-notes/{payment}/pdf` | `company.finance.invoices.credit-note.pdf` | Company\Finance\FinanceController@creditNotePdf |  | view-invoices, can:view-invoices |  | 1 | Automated covered |
| GET | `/company/finance/invoices/{invoice}/pdf` | `company.finance.invoices.pdf` | Company\Finance\FinanceController@invoicePdf |  | view-invoices, can:view-invoices |  | 1 | Automated covered |
| POST | `/company/finance/invoices/{invoice}/refunds` | `company.finance.invoices.refund` | Company\Finance\FinanceController@refund |  | manage-refunds, can:manage-refunds |  | 2 | Automated covered |
| GET | `/company/finance/payments` | `company.finance.payments.index` | Company\Finance\FinanceController@payments | `Company/Finance/PaymentsWorkspace` | manage-refunds, can:view-payments | workspaceService | 4 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/finance/payments/{payment}/void` | `company.finance.payments.void` | Company\Finance\FinanceController@voidPayment |  | manage-refunds, can:manage-refunds |  | 1 | Automated covered |
| POST | `/company/finance/payments/{quotation}` | `company.finance.payments.store` | Company\Finance\FinanceController@receivePayment |  | recordPayment, can:view-payments | CommercialLedgerService | 2 | Automated covered |
| POST | `/company/finance/recurring` | `company.finance.recurring.store` | Company\Finance\VendorController@storeRecurring |  | manage-expenses, can:manage-expenses |  | 1 | Automated covered |
| PUT | `/company/finance/recurring/{recurring}` | `company.finance.recurring.update` | Company\Finance\VendorController@updateRecurring |  | manage-expenses, can:manage-expenses |  | 1 | Automated covered |
| POST | `/company/finance/recurring/{recurring}/toggle` | `company.finance.recurring.toggle` | Company\Finance\VendorController@toggleRecurring |  | manage-expenses, can:manage-expenses |  | 1 | Automated covered |
| GET | `/company/finance/revenue` | `company.finance.revenue.index` | Company\Finance\FinanceController@revenue | `Company/Finance/RevenueWorkspace` | can:view-revenue | workspaceService | 2 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| GET | `/company/finance/vendors` | `company.finance.vendors.index` | Company\Finance\VendorController@index | `Company/Finance/Vendors` | manage-expenses, can:view-expenses |  | 2 | Browser tested (rendered 5 widths) |
| POST | `/company/finance/vendors` | `company.finance.vendors.store` | Company\Finance\VendorController@store |  | manage-expenses, can:manage-expenses |  | 1 | Automated covered |
| PUT | `/company/finance/vendors/{vendor}` | `company.finance.vendors.update` | Company\Finance\VendorController@update |  | manage-expenses, can:manage-expenses |  | 0 | Automated covered |

## integrations (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/integrations` | `company.integrations.index` | Company\Integrations\IntegrationsController@index | `Company/Integrations/IntegrationsWorkspace` | view-integrations, manage-marketing-settings, can:view-integrations |  | 1 | Browser tested (rendered 5 widths) |

## lifecycle (2)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/lifecycle` | `company.lifecycle.index` | Closure | closure route | can:view-provisioning |  | 2 | Automated covered |
| GET | `/company/lifecycle/{organization}` | `company.lifecycle.show` | Closure | closure route | can:view-provisioning |  | 2 | Automated covered |

## login (2)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/login` | `company.login` | Auth\CompanyLoginController@create | `Auth/CompanyLogin` |  |  | 10 | Browser tested (9 Dec, QA copy, real form) |
| POST | `/company/login` |  | Auth\CompanyLoginController@store |  |  |  | 6 | Browser tested (9 Dec, QA copy, real form) |

## logout (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| POST | `/company/logout` | `company.logout` | Auth\CompanyLoginController@destroy |  |  |  | 3 | Automated covered |

## maintenance (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/maintenance` | `company.maintenance` | Closure | closure route |  |  | 0 | Automated covered |

## marketing (111)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET|POST|PUT|PATCH|DELETE|OPTIONS | `/company/marketing` | `company.marketing.` | Illuminate\Routing\RedirectController |  | can:view-marketing |  | 7 | Automated covered (redirect) |
| GET | `/company/marketing/analytics` | `company.marketing.analytics.index` | Company\Marketing\MarketingAnalyticsController@index | `Company/Marketing/Analytics/Index` | can:view-marketing | analyticsService | 3 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/analytics/audiences/{id}` | `company.marketing.analytics.audience` | Company\Marketing\MarketingAnalyticsController@audience | `Company/Marketing/Analytics/Audience` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/analytics/campaigns/{id}` | `company.marketing.analytics.campaign` | Company\Marketing\MarketingAnalyticsController@campaign |  | can:view-marketing |  | 1 | Automated covered |
| GET | `/company/marketing/analytics/export` | `company.marketing.analytics.export` | Company\Marketing\MarketingAnalyticsController@export |  | can:view-marketing | campaignAnalyticsService | 1 | Automated covered |
| GET | `/company/marketing/analytics/journey/{contact}` | `company.marketing.analytics.journey` | Company\Marketing\MarketingAnalyticsController@journey | `Company/Marketing/Analytics/Journey` | can:view-marketing | journeyService | 0 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/audiences` | `company.marketing.audiences.index` | Company\Marketing\MarketingAudienceController@index | `Company/Marketing/Audiences/Index` | can:view-marketing | audienceService | 3 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/audiences` | `company.marketing.audiences.store` | Company\Marketing\MarketingAudienceController@store |  | can:view-marketing, can:manage-marketing-contacts | audienceService | 2 | Automated covered |
| GET | `/company/marketing/audiences/create` | `company.marketing.audiences.create` | Company\Marketing\MarketingAudienceController@create | `Company/Marketing/Audiences/Builder` | can:view-marketing, can:manage-marketing-contacts |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/audiences/preview-count` | `company.marketing.audiences.preview-count` | Company\Marketing\MarketingAudienceController@previewCount |  | can:view-marketing | audienceService | 0 | Automated covered |
| GET | `/company/marketing/audiences/{audience}` | `company.marketing.audiences.show` | Company\Marketing\MarketingAudienceController@show | `Company/Marketing/Audiences/Show` | can:view-marketing | audienceService | 2 | Browser tested (rendered 5 widths) |
| PUT|PATCH | `/company/marketing/audiences/{audience}` | `company.marketing.audiences.update` | Company\Marketing\MarketingAudienceController@update |  | can:view-marketing, can:manage-marketing-contacts | audienceService | 0 | Automated covered |
| DELETE | `/company/marketing/audiences/{audience}` | `company.marketing.audiences.destroy` | Company\Marketing\MarketingAudienceController@destroy |  | can:view-marketing, can:manage-marketing-contacts |  | 1 | Automated covered |
| POST | `/company/marketing/audiences/{audience}/duplicate` | `company.marketing.audiences.duplicate` | Company\Marketing\MarketingAudienceController@duplicate |  | can:view-marketing, can:manage-marketing-contacts |  | 1 | Automated covered |
| GET | `/company/marketing/audiences/{audience}/edit` | `company.marketing.audiences.edit` | Company\Marketing\MarketingAudienceController@edit | `Company/Marketing/Audiences/Builder` | can:view-marketing, can:manage-marketing-contacts |  | 0 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/automations` | `company.marketing.automations.index` | Company\Marketing\MarketingAutomationController@index | `Company/Marketing/Automations/Index` | can:view-marketing |  | 2 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/automations` | `company.marketing.automations.store` | Company\Marketing\MarketingAutomationController@store |  | can:view-marketing, can:send-marketing-campaigns |  | 3 | Automated covered |
| GET | `/company/marketing/automations/create` | `company.marketing.automations.create` | Company\Marketing\MarketingAutomationController@create | `Company/Marketing/Automations/Builder` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/automations/executions/{executionId}` | `company.marketing.automations.executions.show` | Company\Marketing\MarketingAutomationExecutionController@show | `Company/Marketing/Automations/Executions/Show` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/automations/recipes/{key}` | `company.marketing.automations.recipes.install` | Company\Marketing\MarketingAutomationController@installRecipe |  | can:view-marketing, can:send-marketing-campaigns |  | 1 | Automated covered |
| GET | `/company/marketing/automations/{id}` | `company.marketing.automations.show` | Company\Marketing\MarketingAutomationController@show | `Company/Marketing/Automations/Show` | can:view-marketing |  | 1 | Browser tested (rendered 5 widths) |
| PUT | `/company/marketing/automations/{id}` | `company.marketing.automations.update` | Company\Marketing\MarketingAutomationController@update |  | can:view-marketing, can:send-marketing-campaigns |  | 0 | Automated covered |
| POST | `/company/marketing/automations/{id}/activate` | `company.marketing.automations.activate` | Company\Marketing\MarketingAutomationController@activate |  | can:view-marketing, can:send-marketing-campaigns |  | 0 | Automated covered |
| POST | `/company/marketing/automations/{id}/archive` | `company.marketing.automations.archive` | Company\Marketing\MarketingAutomationController@archive |  | can:view-marketing, can:send-marketing-campaigns |  | 0 | Automated covered |
| POST | `/company/marketing/automations/{id}/duplicate` | `company.marketing.automations.duplicate` | Company\Marketing\MarketingAutomationController@duplicate |  | can:view-marketing, can:send-marketing-campaigns |  | 0 | Automated covered |
| GET | `/company/marketing/automations/{id}/edit` | `company.marketing.automations.edit` | Company\Marketing\MarketingAutomationController@edit | `Company/Marketing/Automations/Builder` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/automations/{id}/executions` | `company.marketing.automations.executions.index` | Company\Marketing\MarketingAutomationExecutionController@index | `Company/Marketing/Automations/Executions/Index` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/automations/{id}/pause` | `company.marketing.automations.pause` | Company\Marketing\MarketingAutomationController@pause |  | can:view-marketing, can:send-marketing-campaigns |  | 0 | Automated covered |
| POST | `/company/marketing/automations/{id}/resume` | `company.marketing.automations.resume` | Company\Marketing\MarketingAutomationController@resume |  | can:view-marketing, can:send-marketing-campaigns |  | 0 | Automated covered |
| GET | `/company/marketing/campaigns` | `company.marketing.campaigns.index` | Company\Marketing\MarketingCampaignController@index | `Company/Marketing/Campaigns/Index` | can:view-marketing | CampaignAnalyticsService | 4 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/marketing/campaigns` | `company.marketing.campaigns.store` | Company\Marketing\MarketingCampaignController@store |  | can:view-marketing, can:send-marketing-campaigns | MarketingSettingsService | 4 | Automated covered |
| GET | `/company/marketing/campaigns/create` | `company.marketing.campaigns.create` | Company\Marketing\MarketingCampaignController@create | `Company/Marketing/Campaigns/Builder` | can:view-marketing | audienceQueryService, MarketingSettingsService | 3 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/campaigns/{campaign}` | `company.marketing.campaigns.show` | Company\Marketing\MarketingCampaignController@show | `Company/Marketing/Campaigns/Show` | can:view-marketing | campaignAnalyticsService | 3 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/campaigns/{campaign}/cancel` | `company.marketing.campaigns.cancel` | Company\Marketing\MarketingCampaignController@cancel |  | can:view-marketing, can:send-marketing-campaigns |  | 1 | Automated covered |
| POST | `/company/marketing/campaigns/{campaign}/duplicate` | `company.marketing.campaigns.duplicate` | Company\Marketing\MarketingCampaignController@duplicate |  | can:view-marketing, can:send-marketing-campaigns |  | 2 | Automated covered |
| GET | `/company/marketing/campaigns/{campaign}/export` | `company.marketing.campaigns.export` | Company\Marketing\MarketingCampaignController@export |  | can:view-marketing |  | 1 | Automated covered |
| POST | `/company/marketing/campaigns/{campaign}/launch` | `company.marketing.campaigns.launch` | Company\Marketing\MarketingCampaignController@launch |  | can:view-marketing, can:send-marketing-campaigns |  | 2 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/campaigns/{campaign}/pause` | `company.marketing.campaigns.pause` | Company\Marketing\MarketingCampaignController@pause |  | can:view-marketing, can:send-marketing-campaigns |  | 0 | Automated covered |
| POST | `/company/marketing/campaigns/{campaign}/retry-failed` | `company.marketing.campaigns.retry-failed` | Company\Marketing\MarketingCampaignController@retryFailed |  | can:view-marketing, can:send-marketing-campaigns |  | 1 | Automated covered |
| GET | `/company/marketing/canned-replies` | `company.marketing.canned-replies.index` | Company\Marketing\MarketingCannedReplyController@index |  | can:view-marketing |  | 1 | Automated covered |
| POST | `/company/marketing/canned-replies` | `company.marketing.canned-replies.store` | Company\Marketing\MarketingCannedReplyController@store |  | manage-marketing-settings, can:view-marketing |  | 1 | Automated covered |
| PUT | `/company/marketing/canned-replies/{id}` | `company.marketing.canned-replies.update` | Company\Marketing\MarketingCannedReplyController@update |  | can:view-marketing |  | 1 | Automated covered |
| DELETE | `/company/marketing/canned-replies/{id}` | `company.marketing.canned-replies.destroy` | Company\Marketing\MarketingCannedReplyController@destroy |  | can:view-marketing |  | 1 | Automated covered |
| POST | `/company/marketing/canned-replies/{id}/used` | `company.marketing.canned-replies.used` | Company\Marketing\MarketingCannedReplyController@used |  | can:view-marketing |  | 1 | Automated covered |
| GET | `/company/marketing/contacts` | `company.marketing.contacts.index` | Company\Marketing\MarketingContactController@index | `Company/Marketing/Contacts/Index` | can:view-marketing |  | 7 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/marketing/contacts` | `company.marketing.contacts.store` | Company\Marketing\MarketingContactController@store |  | can:view-marketing, can:manage-marketing-contacts | MarketingSuppressionService | 8 | Automated covered |
| POST | `/company/marketing/contacts/bulk-tag` | `company.marketing.contacts.bulk-tag` | Company\Marketing\MarketingContactController@bulkTag |  | can:view-marketing, can:manage-marketing-contacts |  | 1 | Automated covered |
| GET | `/company/marketing/contacts/export` | `company.marketing.contacts.export` | Company\Marketing\MarketingContactController@export |  | can:view-marketing, can:manage-marketing-contacts |  | 1 | Automated covered |
| GET | `/company/marketing/contacts/import` | `company.marketing.contacts.import.index` | Company\Marketing\MarketingContactImportController@index | `Company/Marketing/Contacts/ImportBatches/Index` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/contacts/import/preview` | `company.marketing.contacts.import.preview` | Company\Marketing\MarketingContactImportController@preview |  | can:view-marketing, can:manage-marketing-contacts | importService | 2 | Automated covered |
| POST | `/company/marketing/contacts/import/process` | `company.marketing.contacts.import.process` | Company\Marketing\MarketingContactImportController@process |  | can:view-marketing, can:manage-marketing-contacts | importService | 3 | Automated covered |
| GET | `/company/marketing/contacts/import/status/{import}` | `company.marketing.contacts.import.status` | Company\Marketing\MarketingContactImportController@status |  | can:view-marketing |  | 1 | Automated covered |
| GET | `/company/marketing/contacts/import/template` | `company.marketing.contacts.import.template` | Company\Marketing\MarketingContactImportController@template |  | can:view-marketing | importService | 1 | Automated covered |
| GET | `/company/marketing/contacts/import/{import}` | `company.marketing.contacts.import.show` | Company\Marketing\MarketingContactImportController@show | `Company/Marketing/Contacts/ImportBatches/Show` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/contacts/{contact}` | `company.marketing.contacts.show` | Company\Marketing\MarketingContactController@show | `Company/Marketing/Contacts/Show` | can:view-marketing |  | 1 | Browser tested (rendered 5 widths) |
| PUT|PATCH | `/company/marketing/contacts/{contact}` | `company.marketing.contacts.update` | Company\Marketing\MarketingContactController@update |  | can:view-marketing, can:manage-marketing-contacts | MarketingSuppressionService | 2 | Automated covered |
| DELETE | `/company/marketing/contacts/{contact}` | `company.marketing.contacts.destroy` | Company\Marketing\MarketingContactController@destroy |  | can:view-marketing, can:manage-marketing-contacts |  | 1 | Automated covered |
| POST | `/company/marketing/contacts/{id}/merge` | `company.marketing.contacts.merge` | Company\Marketing\MarketingContactController@merge |  | can:view-marketing, can:manage-marketing-contacts |  | 1 | Automated covered |
| GET | `/company/marketing/contacts/{id}/merge-candidates` | `company.marketing.contacts.merge-candidates` | Company\Marketing\MarketingContactController@mergeCandidates |  | can:view-marketing |  | 1 | Automated covered |
| GET | `/company/marketing/conversations` | `company.marketing.conversations.index` | Company\Marketing\MarketingWhatsAppConversationController@index | `Company/Marketing/Conversations/Index` | manage-marketing-settings, can:view-marketing | conversationService, leadService | 3 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/conversations-recent` | `company.marketing.conversations.recent` | Company\Marketing\MarketingWhatsAppConversationController@recent |  | can:view-marketing |  | 1 | Automated covered |
| GET | `/company/marketing/conversations/search-leads` | `company.marketing.conversations.search-leads` | Company\Marketing\MarketingWhatsAppConversationController@searchLeads |  | can:view-marketing | leadService | 0 | Automated covered |
| POST | `/company/marketing/conversations/{id}/assign` | `company.marketing.conversations.assign` | Company\Marketing\MarketingWhatsAppConversationController@assign |  | assign, can:view-marketing |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/conversations/{id}/create-lead` | `company.marketing.conversations.create-lead` | Company\Marketing\MarketingWhatsAppConversationController@createLead |  | view, can:view-marketing | leadService | 2 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/conversations/{id}/link-lead` | `company.marketing.conversations.link-lead` | Company\Marketing\MarketingWhatsAppConversationController@linkLead |  | view, can:view-marketing | leadService | 1 | Mocked (fake Meta adapter) + Automated covered |
| GET | `/company/marketing/conversations/{id}/messages` | `company.marketing.conversations.messages` | Company\Marketing\MarketingWhatsAppConversationController@messages |  | view, can:view-marketing |  | 1 | Automated covered |
| GET | `/company/marketing/conversations/{id}/messages/{messageId}/media` | `company.marketing.conversations.media` | Company\Marketing\MarketingWhatsAppConversationController@media |  | view, can:view-marketing |  | 1 | Automated covered |
| GET | `/company/marketing/conversations/{id}/notes` | `company.marketing.conversations.notes` | Company\Marketing\MarketingWhatsAppConversationController@notes |  | view, can:view-marketing |  | 1 | Automated covered |
| POST | `/company/marketing/conversations/{id}/notes` | `company.marketing.conversations.notes.store` | Company\Marketing\MarketingWhatsAppConversationController@addNote |  | reply, can:view-marketing |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/conversations/{id}/read` | `company.marketing.conversations.read` | Company\Marketing\MarketingWhatsAppConversationController@markRead |  | view, can:view-marketing | conversationService | 0 | Mocked (fake Meta adapter) |
| POST | `/company/marketing/conversations/{id}/reply` | `company.marketing.conversations.reply` | Company\Marketing\MarketingWhatsAppConversationController@reply |  | reply, can:view-marketing | messageService | 4 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/conversations/{id}/status/{status}` | `company.marketing.conversations.status` | Company\Marketing\MarketingWhatsAppConversationController@setStatus |  | reply, can:view-marketing |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| GET | `/company/marketing/executions` | `company.marketing.executions.index` | Company\Marketing\MarketingAutomationExecutionController@index | `Company/Marketing/Automations/Executions/Index` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/instagram` | `company.marketing.instagram.index` | Company\Marketing\MarketingInstagramPostController@index | `Company/Marketing/Instagram/Index` | can:view-marketing |  | 4 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/instagram/generate` | `company.marketing.instagram.generate` | Company\Marketing\MarketingInstagramPostController@generate |  | can:view-marketing, can:send-marketing-campaigns |  | 2 | Mocked (fake Meta adapter) + Automated covered |
| GET | `/company/marketing/instagram/settings` | `company.marketing.instagram.settings` | Company\Marketing\MarketingInstagramAccountController@index | `Company/Marketing/Instagram/Settings` | can:view-marketing |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/instagram/settings` | `company.marketing.instagram.settings.store` | Company\Marketing\MarketingInstagramAccountController@store |  | can:view-marketing, can:manage-marketing-settings |  | 2 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/instagram/settings/ai` | `company.marketing.instagram.settings.ai` | Company\Marketing\MarketingInstagramAccountController@saveAiSettings |  | can:view-marketing, can:manage-marketing-settings |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/instagram/settings/automation` | `company.marketing.instagram.settings.automation` | Company\Marketing\MarketingInstagramAccountController@saveAutomationSettings |  | can:view-marketing, can:manage-marketing-settings |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/instagram/settings/logo` | `company.marketing.instagram.settings.logo` | Company\Marketing\MarketingInstagramAccountController@uploadLogo |  | can:view-marketing, can:manage-marketing-settings |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| DELETE | `/company/marketing/instagram/settings/{id}` | `company.marketing.instagram.settings.destroy` | Company\Marketing\MarketingInstagramAccountController@destroy |  | can:view-marketing, can:manage-marketing-settings |  | 0 | Mocked (fake Meta adapter) |
| POST | `/company/marketing/instagram/settings/{id}/test` | `company.marketing.instagram.settings.test` | Company\Marketing\MarketingInstagramAccountController@testConnection |  | can:view-marketing, can:manage-marketing-settings |  | 0 | Mocked (fake Meta adapter) |
| PUT | `/company/marketing/instagram/{id}` | `company.marketing.instagram.update` | Company\Marketing\MarketingInstagramPostController@update |  | can:view-marketing, can:send-marketing-campaigns |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| DELETE | `/company/marketing/instagram/{id}` | `company.marketing.instagram.destroy` | Company\Marketing\MarketingInstagramPostController@destroy |  | can:view-marketing, can:send-marketing-campaigns |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/instagram/{id}/approve` | `company.marketing.instagram.approve` | Company\Marketing\MarketingInstagramPostController@approve |  | can:view-marketing, can:send-marketing-campaigns |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/instagram/{id}/reject` | `company.marketing.instagram.reject` | Company\Marketing\MarketingInstagramPostController@reject |  | can:view-marketing, can:send-marketing-campaigns |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| POST | `/company/marketing/instagram/{id}/retry` | `company.marketing.instagram.retry` | Company\Marketing\MarketingInstagramPostController@retry |  | can:view-marketing, can:send-marketing-campaigns |  | 1 | Mocked (fake Meta adapter) + Automated covered |
| GET | `/company/marketing/lead-sources` | `company.marketing.lead-sources.index` | Company\Marketing\MarketingLeadSourceController@index | `Company/Marketing/LeadSources/Index` | can:view-marketing |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/lead-sources` | `company.marketing.lead-sources.store` | Company\Marketing\MarketingLeadSourceController@store |  | can:view-marketing, can:manage-marketing-settings |  | 1 | Automated covered |
| POST | `/company/marketing/lead-sources/capture-token` | `company.marketing.lead-sources.capture-token` | Company\Marketing\MarketingLeadSourceController@regenerateToken |  | can:view-marketing, can:manage-marketing-settings | MarketingSettingsService | 1 | Automated covered |
| PUT | `/company/marketing/lead-sources/{id}` | `company.marketing.lead-sources.update` | Company\Marketing\MarketingLeadSourceController@update |  | can:view-marketing, can:manage-marketing-settings |  | 1 | Automated covered |
| DELETE | `/company/marketing/lead-sources/{id}` | `company.marketing.lead-sources.destroy` | Company\Marketing\MarketingLeadSourceController@destroy |  | can:view-marketing, can:manage-marketing-settings |  | 0 | Automated covered |
| GET | `/company/marketing/messages` | `company.marketing.messages.index` | Company\Marketing\MarketingMessageLogController@index | `Company/Marketing/Messages/Index` | can:view-marketing |  | 2 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/overview` | `company.marketing.overview` | Company\Marketing\MarketingOverviewController@index | `Company/Marketing/Overview/Index` | can:view-marketing | CampaignAnalyticsService, settingsService | 5 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/settings` | `company.marketing.settings.index` | Company\Marketing\MarketingSettingsController@index | `Company/Marketing/Settings/Index` | can:view-marketing | settingsService | 4 | Browser tested (rendered 5 widths) |
| PUT | `/company/marketing/settings` | `company.marketing.settings.update` | Company\Marketing\MarketingSettingsController@update |  | can:view-marketing, can:manage-marketing-settings | settingsService | 5 | Automated covered |
| POST | `/company/marketing/settings/emergency-freeze` | `company.marketing.settings.emergency-freeze` | Company\Marketing\MarketingSettingsController@toggleEmergencyFreeze |  | can:view-marketing, can:emergency-marketing-killswitch | settingsService | 3 | Automated covered |
| GET | `/company/marketing/suppression` | `company.marketing.suppression.index` | Company\Marketing\MarketingSuppressionController@index | `Company/Marketing/Suppression/Index` | can:view-marketing | suppressionService | 1 | Browser tested (rendered 5 widths) |
| GET | `/company/marketing/suppression/{contact}` | `company.marketing.suppression.show` | Company\Marketing\MarketingSuppressionController@show | `Company/Marketing/Suppression/Show` | can:view-marketing |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/suppression/{contact}/opt-out` | `company.marketing.suppression.opt-out` | Company\Marketing\MarketingSuppressionController@optOut |  | can:view-marketing, can:manage-marketing-compliance | suppressionService | 1 | Automated covered |
| POST | `/company/marketing/suppression/{contact}/suppress` | `company.marketing.suppression.suppress` | Company\Marketing\MarketingSuppressionController@suppress |  | can:view-marketing, can:manage-marketing-compliance | suppressionService | 1 | Automated covered |
| POST | `/company/marketing/suppression/{contact}/unsuppress` | `company.marketing.suppression.unsuppress` | Company\Marketing\MarketingSuppressionController@unsuppress |  | can:view-marketing, can:manage-marketing-compliance | suppressionService | 1 | Automated covered |
| GET | `/company/marketing/templates` | `company.marketing.templates.index` | Company\Marketing\MarketingWhatsAppTemplateController@index | `Company/Marketing/Templates/Index` | manage-marketing-templates, can:view-marketing |  | 2 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/templates` | `company.marketing.templates.store` | Company\Marketing\MarketingWhatsAppTemplateController@store |  | can:view-marketing, can:manage-marketing-templates | templateService | 1 | Automated covered |
| POST | `/company/marketing/templates/requirements/{key}` | `company.marketing.templates.requirements.store` | Company\Marketing\MarketingWhatsAppTemplateController@storeRequirement |  | can:view-marketing, can:manage-marketing-templates | templateService | 1 | Automated covered |
| POST | `/company/marketing/templates/sync` | `company.marketing.templates.sync` | Company\Marketing\MarketingWhatsAppTemplateController@sync |  | can:view-marketing, can:manage-marketing-templates | templateService | 1 | Automated covered |
| DELETE | `/company/marketing/templates/{template}` | `company.marketing.templates.destroy` | Company\Marketing\MarketingWhatsAppTemplateController@destroy |  | can:view-marketing, can:manage-marketing-templates | templateService | 1 | Automated covered |
| GET | `/company/marketing/whatsapp` | `company.marketing.whatsapp.index` | Company\Marketing\MarketingWhatsAppAccountController@index | `Company/Marketing/WhatsApp/Index` | can:view-marketing |  | 3 | Browser tested (rendered 5 widths) |
| POST | `/company/marketing/whatsapp` | `company.marketing.whatsapp.store` | Company\Marketing\MarketingWhatsAppAccountController@store |  | can:view-marketing, can:manage-marketing-settings | accountService | 2 | Mocked (fake Meta adapter) + Automated covered |
| DELETE | `/company/marketing/whatsapp/{id}` | `company.marketing.whatsapp.destroy` | Company\Marketing\MarketingWhatsAppAccountController@destroy |  | can:view-marketing, can:manage-marketing-settings | accountService | 0 | Mocked (fake Meta adapter) |
| POST | `/company/marketing/whatsapp/{id}/test` | `company.marketing.whatsapp.test` | Company\Marketing\MarketingWhatsAppAccountController@testConnection |  | can:view-marketing, can:manage-marketing-settings | accountService | 0 | Mocked (fake Meta adapter) |

## me (6)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/me` | `company.me.index` | Company\People\MySpaceController@index | `Company/People/MySpace` |  |  | 2 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/me/claims` | `company.me.claims.store` | Company\People\MySpaceController@storeClaim |  |  |  | 1 | Automated covered |
| POST | `/company/me/documents` | `company.me.documents.store` | Company\People\MySpaceController@storeDocument |  |  |  | 1 | Automated covered |
| POST | `/company/me/leave` | `company.me.leave.store` | Company\People\MySpaceController@storeLeave |  |  |  | 1 | Automated covered |
| GET | `/company/me/payslips/{entry}` | `company.me.payslips.show` | Company\People\MySpaceController@payslip | `Company/People/Payslip` |  |  | 0 | Browser tested (rendered 5 widths) |
| GET | `/company/me/payslips/{entry}/pdf` | `company.me.payslips.pdf` | Company\People\MySpaceController@payslipPdf |  |  |  | 1 | Automated covered |

## notifications-ops (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/notifications-ops` | `company.notifications.ops` | Company\Operations\NotificationOpsController@index | `Company/Operations/NotificationsWorkspace` | view-notifications, can:view-notifications |  | 2 | Browser tested (rendered 5 widths) |

## offline (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/offline` | `company.offline` | Closure | closure route |  |  | 0 | Automated covered |

## people (70)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/people/announcements` | `company.people.announcements.index` | Company\People\AnnouncementController@index | `Company/People/Announcements` | manage-employees |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/people/announcements` | `company.people.announcements.store` | Company\People\AnnouncementController@store |  | manage-employees |  | 1 | Automated covered |
| PUT | `/company/people/announcements/{announcement}` | `company.people.announcements.update` | Company\People\AnnouncementController@update |  | manage-employees |  | 1 | Automated covered |
| DELETE | `/company/people/announcements/{announcement}` | `company.people.announcements.destroy` | Company\People\AnnouncementController@destroy |  | manage-employees |  | 0 | Automated covered |
| GET | `/company/people/assets` | `company.people.assets.index` | Company\People\AssetController@index | `Company/People/Assets` | manage-employees, can:view-employees |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/people/assets` | `company.people.assets.store` | Company\People\AssetController@store |  | manage-employees |  | 1 | Automated covered |
| PUT | `/company/people/assets/{asset}` | `company.people.assets.update` | Company\People\AssetController@update |  | manage-employees |  | 1 | Automated covered |
| POST | `/company/people/assets/{asset}/assign` | `company.people.assets.assign` | Company\People\AssetController@assign |  | manage-employees |  | 1 | Automated covered |
| POST | `/company/people/assets/{asset}/status` | `company.people.assets.status` | Company\People\AssetController@status |  | manage-employees |  | 1 | Automated covered |
| GET | `/company/people/attendance` | `company.people.attendance.index` | Company\People\AttendanceController@index | `Company/People/AttendanceOverview` | view-attendance, manage-attendance |  | 4 | Browser tested (rendered 5 widths) |
| POST | `/company/people/attendance` | `company.people.attendance.store` | Company\People\AttendanceController@store |  | manage-attendance, view-attendance, can:manage-attendance |  | 1 | Automated covered |
| POST | `/company/people/attendance/clock` | `company.people.attendance.clock` | Company\People\AttendanceController@clock |  |  |  | 1 | Automated covered |
| GET | `/company/people/attendance/employees/{employee}` | `company.people.attendance.show` | Company\People\AttendanceController@show | `Company/People/AttendanceDetail` | manage-attendance, view-attendance |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/people/attendance/{record}/correct` | `company.people.attendance.correct` | Company\People\AttendanceController@correct |  | manage-attendance, view-attendance, can:manage-attendance |  | 1 | Automated covered |
| PUT | `/company/people/candidates/{candidate}` | `company.people.hiring.candidates.update` | Company\People\HiringController@updateCandidate |  | manage-employees |  | 2 | Automated covered |
| POST | `/company/people/checklist/{item}/toggle` | `company.people.checklist.toggle` | Company\People\ChecklistController@toggle |  | manage-employees |  | 1 | Automated covered |
| GET | `/company/people/documents/{document}` | `company.people.documents.download` | Company\People\EmployeeDocumentController@download |  | manage-employees |  | 1 | Automated covered |
| DELETE | `/company/people/documents/{document}` | `company.people.documents.destroy` | Company\People\EmployeeDocumentController@destroy |  | manage-employees |  | 1 | Automated covered |
| GET | `/company/people/employees` | `company.people.employees.index` | Company\People\EmployeeController@index | `Company/People/EmployeesWorkspace` | manage-employees, can:view-employees | workspaceService | 3 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/people/employees` | `company.people.employees.store` | Company\People\EmployeeController@store |  | roles.manage, can:manage-employees | workspaceService | 4 | Automated covered |
| GET | `/company/people/employees/create` | `company.people.employees.create` | Company\People\EmployeeController@create | `Company/People/EmployeeForm` | can:manage-employees | workspaceService | 1 | Browser tested (rendered 5 widths) |
| GET | `/company/people/employees/{employee}` | `company.people.employees.show` | Company\People\EmployeeController@show | `Company/People/EmployeeDetail` | roles.manage, manage-employees, can:view-employees | workspaceService | 2 | Browser tested (rendered 5 widths) |
| PUT | `/company/people/employees/{employee}` | `company.people.employees.update` | Company\People\EmployeeController@update |  | can:manage-employees | workspaceService | 1 | Automated covered |
| POST | `/company/people/employees/{employee}/checklist` | `company.people.employees.checklist.store` | Company\People\ChecklistController@store |  | manage-employees |  | 0 | Automated covered |
| POST | `/company/people/employees/{employee}/checklist/start` | `company.people.employees.checklist.start` | Company\People\ChecklistController@start |  | manage-employees |  | 1 | Automated covered |
| GET | `/company/people/employees/{employee}/compensation` | `company.people.employees.compensation.index` | Company\People\CompensationController@index | `Company/People/CompensationHistory` | view-payroll, manage-payroll |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/people/employees/{employee}/compensation` | `company.people.employees.compensation.store` | Company\People\CompensationController@store |  | manage-payroll |  | 0 | Automated covered |
| POST | `/company/people/employees/{employee}/documents` | `company.people.employees.documents.store` | Company\People\EmployeeDocumentController@store |  | manage-employees |  | 0 | Automated covered |
| GET | `/company/people/employees/{employee}/edit` | `company.people.employees.edit` | Company\People\EmployeeController@edit | `Company/People/EmployeeForm` | can:manage-employees |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/people/employees/{employee}/invite` | `company.people.employees.invite` | Company\People\EmployeeController@invite |  | can:manage-employees |  | 1 | Automated covered |
| POST | `/company/people/employees/{employee}/transition` | `company.people.employees.transition` | Company\People\EmployeeController@transitionStatus |  | can:manage-employees | workspaceService | 1 | Automated covered |
| GET | `/company/people/hiring` | `company.people.hiring.index` | Company\People\HiringController@index | `Company/People/Hiring` | manage-employees |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/people/hiring` | `company.people.hiring.openings.store` | Company\People\HiringController@storeOpening |  | manage-employees |  | 1 | Automated covered |
| POST | `/company/people/hiring/{opening}/candidates` | `company.people.hiring.candidates.store` | Company\People\HiringController@storeCandidate |  | manage-employees |  | 1 | Automated covered |
| POST | `/company/people/hiring/{opening}/status` | `company.people.hiring.openings.status` | Company\People\HiringController@openingStatus |  | manage-employees |  | 1 | Automated covered |
| GET | `/company/people/incentives` | `company.people.incentives.index` | Company\People\IncentiveController@index | `Company/People/IncentivesWorkspace` | view-incentives, manage-incentives |  | 4 | Browser tested (rendered 5 widths) |
| POST | `/company/people/incentives` | `company.people.incentives.store` | Company\People\IncentiveController@store |  | manage-incentives |  | 1 | Automated covered |
| GET | `/company/people/leave` | `company.people.leave.index` | Company\People\LeaveController@index | `Company/People/LeaveOverview` | view-leave, manage-leave, approve-leave |  | 2 | Browser tested (rendered 5 widths) |
| POST | `/company/people/leave` | `company.people.leave.store` | Company\People\LeaveController@store |  | manage-leave, view-leave, can:manage-leave |  | 1 | Automated covered |
| POST | `/company/people/leave-balances/entries` | `company.people.leave-balances.entries.store` | Company\People\LeaveTypeController@recordBalanceEntry |  | manage-leave, can:manage-leave |  | 1 | Automated covered |
| GET | `/company/people/leave-types` | `company.people.leave-types.index` | Company\People\LeaveTypeController@index | `Company/People/LeaveTypes` | view-leave, manage-leave, can:view-leave |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/people/leave-types` | `company.people.leave-types.store` | Company\People\LeaveTypeController@store |  | manage-leave, can:manage-leave |  | 1 | Automated covered |
| POST | `/company/people/leave-types/usual` | `company.people.leave-types.usual` | Company\People\LeaveTypeController@storeUsual |  | manage-leave |  | 1 | Automated covered |
| PUT | `/company/people/leave-types/{leaveType}` | `company.people.leave-types.update` | Company\People\LeaveTypeController@update |  | manage-leave, can:manage-leave |  | 0 | Automated covered |
| GET | `/company/people/leave/balances` | `company.people.leave.balances` | Company\People\LeaveController@balances | `Company/People/LeaveBalances` | manage-leave |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/people/leave/{leave}/cancel` | `company.people.leave.cancel` | Company\People\LeaveController@cancel |  | manage-leave |  | 1 | Automated covered |
| POST | `/company/people/leave/{leave}/decide` | `company.people.leave.decide` | Company\People\LeaveController@decide |  |  |  | 1 | Automated covered |
| GET | `/company/people/payroll` | `company.people.payroll.index` | Company\People\PayrollController@index | `Company/People/PayrollWorkspace` | view-payroll, manage-payroll, approve-payroll |  | 7 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/people/payroll` | `company.people.payroll.store` | Company\People\PayrollController@store |  | manage-payroll |  | 3 | Automated covered |
| GET | `/company/people/payroll/{period}` | `company.people.payroll.show` | Company\People\PayrollController@show | `Company/People/PayrollPeriodDetail` | view-payroll, manage-payroll, approve-payroll |  | 0 | Browser tested (rendered 5 widths) |
| POST | `/company/people/payroll/{period}/calculate` | `company.people.payroll.calculate` | Company\People\PayrollController@calculate |  | manage-payroll |  | 1 | Automated covered |
| GET | `/company/people/payroll/{period}/payslip/{entry}` | `company.people.payroll.payslip` | Company\People\PayrollController@payslip | `Company/People/Payslip` | view-payroll |  | 1 | Browser tested (rendered 5 widths) |
| GET | `/company/people/payroll/{period}/payslip/{entry}/pdf` | `company.people.payroll.payslip.pdf` | Company\People\PayrollController@payslipPdf |  | view-payroll |  | 1 | Automated covered |
| POST | `/company/people/payroll/{period}/transition` | `company.people.payroll.transition` | Company\People\PayrollController@transition |  |  |  | 1 | Automated covered |
| GET | `/company/people/roles` | `company.people.roles.index` | Company\People\RoleController@index | `Company/People/RolesWorkspace` | roles.manage |  | 1 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| GET | `/company/people/roles/{role}` | `company.people.roles.show` | Company\People\RoleController@show | `Company/People/RoleDetail` | roles.manage |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/people/roles/{role}/assign` | `company.people.roles.assign` | Company\People\RoleController@assign |  | roles.manage |  | 2 | Automated covered |
| POST | `/company/people/roles/{role}/revoke` | `company.people.roles.revoke` | Company\People\RoleController@revoke |  | roles.manage |  | 1 | Automated covered |
| POST | `/company/people/salary-components` | `company.people.salary-components.store` | Company\People\CompensationComponentController@store |  | manage-payroll |  | 1 | Automated covered |
| PATCH | `/company/people/salary-components/{component}` | `company.people.salary-components.update` | Company\People\CompensationComponentController@update |  | manage-payroll |  | 1 | Automated covered |
| GET | `/company/people/structure` | `company.people.structure.index` | Company\People\StructureController@index | `Company/People/StructureWorkspace` | viewAny, create |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/people/structure/departments` | `company.people.structure.departments.store` | Company\People\StructureController@storeDepartment |  | create |  | 1 | Automated covered |
| PUT | `/company/people/structure/departments/{department}` | `company.people.structure.departments.update` | Company\People\StructureController@updateDepartment |  | update |  | 1 | Automated covered |
| POST | `/company/people/structure/departments/{department}/teams` | `company.people.structure.teams.store` | Company\People\StructureController@storeTeam |  | create |  | 1 | Automated covered |
| PUT | `/company/people/structure/departments/{department}/teams/{team}` | `company.people.structure.teams.update` | Company\People\StructureController@updateTeam |  | update |  | 1 | Automated covered |
| GET | `/company/people/working-calendar` | `company.people.working-calendar.index` | Company\People\WorkingCalendarController@index | `Company/People/WorkingCalendar` | view-attendance, manage-attendance, can:view-attendance |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/people/working-calendar/holidays` | `company.people.working-calendar.holidays.store` | Company\People\WorkingCalendarController@storeHoliday |  | manage-attendance, can:manage-attendance |  | 2 | Automated covered |
| DELETE | `/company/people/working-calendar/holidays/{holiday}` | `company.people.working-calendar.holidays.destroy` | Company\People\WorkingCalendarController@destroyHoliday |  | manage-attendance, can:manage-attendance |  | 1 | Automated covered |
| PUT | `/company/people/working-calendar/office-hours` | `company.people.working-calendar.office-hours.update` | Company\People\WorkingCalendarController@updateOfficeHours |  | manage-attendance, can:manage-attendance |  | 0 | Automated covered |
| PUT | `/company/people/working-calendar/pattern` | `company.people.working-calendar.pattern.update` | Company\People\WorkingCalendarController@updatePattern |  | manage-attendance, can:manage-attendance |  | 1 | Automated covered |

## performance (7)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/performance` | `company.performance.index` | Company\People\PerformanceController@index | `Company/People/Performance` | manage-employees |  | 2 | Browser tested (rendered 5 widths) |
| POST | `/company/performance/goals` | `company.performance.goals.store` | Company\People\PerformanceController@storeGoal |  | manage-employees |  | 2 | Automated covered |
| PUT | `/company/performance/goals/{goal}` | `company.performance.goals.update` | Company\People\PerformanceController@updateGoal |  | manage-employees |  | 1 | Automated covered |
| DELETE | `/company/performance/goals/{goal}` | `company.performance.goals.destroy` | Company\People\PerformanceController@destroyGoal |  | manage-employees |  | 0 | Automated covered |
| POST | `/company/performance/goals/{goal}/progress` | `company.performance.goals.progress` | Company\People\PerformanceController@progress |  | manage-employees |  | 2 | Automated covered |
| POST | `/company/performance/reviews` | `company.performance.reviews.store` | Company\People\PerformanceController@storeReview |  | manage-employees |  | 1 | Automated covered |
| POST | `/company/performance/reviews/{review}/share` | `company.performance.reviews.share` | Company\People\PerformanceController@shareReview |  | manage-employees |  | 1 | Automated covered |

## reports (2)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/reports` | `company.reports.index` | Company\Operations\ReportController@index | `Company/Operations/ReportsWorkspace` | view-reports, can:view-reports |  | 5 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| GET | `/company/reports/export` | `company.reports.export` | Company\Operations\ReportController@export |  | view-reports, can:view-reports |  | 3 | Automated covered |

## search (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/search` | `company.search` | Company\CompanySearchController |  | can:company.search |  | 2 | Automated covered |

## security (2)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/security` | `company.security.index` | Company\Security\SecurityController@index | `Company/Security/SecurityWorkspace` | view-audit-logs, roles.manage, can:view-audit-logs |  | 1 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/security/sessions/{session}/revoke` | `company.security.sessions.revoke` | Company\Security\SecurityController@revokeSession |  | roles.manage, can:roles.manage |  | 2 | Automated covered |

## session-expired (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/session-expired` | `company.session-expired` | Closure | closure route |  |  | 0 | Automated covered |

## session-timeout (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/session-timeout` | `company.session-timeout` | Closure | closure route |  |  | 0 | Automated covered |

## subscriptions (2)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/subscriptions` | `company.subscriptions.index` | Closure | closure route | can:view-subscriptions |  | 4 | Automated covered |
| GET | `/company/subscriptions/{subscription}` | `company.subscriptions.show` | Closure | closure route | can:view-subscriptions |  | 3 | Automated covered |

## support (10)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/support` | `company.support.index` | Company\Operations\SupportController@index | `Company/Operations/SupportWorkspace` | view-support, manage-support, can:view-support |  | 3 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/support` | `company.support.store` | Company\Operations\SupportController@store |  | manage-support, can:manage-support |  | 1 | Automated covered |
| GET | `/company/support/library` | `company.support.library.index` | Company\Operations\SupportLibraryController@index | `Company/Operations/SupportLibrary` | manage-support, can:view-support |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/support/library` | `company.support.library.store` | Company\Operations\SupportLibraryController@store |  | manage-support, can:manage-support |  | 1 | Automated covered |
| PUT | `/company/support/library/{reply}` | `company.support.library.update` | Company\Operations\SupportLibraryController@update |  | manage-support, can:manage-support |  | 0 | Automated covered |
| DELETE | `/company/support/library/{reply}` | `company.support.library.destroy` | Company\Operations\SupportLibraryController@destroy |  | manage-support, can:manage-support |  | 0 | Automated covered |
| POST | `/company/support/sla` | `company.support.sla.update` | Company\Operations\SupportController@updateSla |  | manage-support, can:manage-support |  | 1 | Automated covered |
| GET | `/company/support/{ticket}` | `company.support.show` | Company\Operations\SupportController@show | `Company/Operations/SupportTicketDetail` | view-support, manage-support, can:view-support |  | 1 | Browser tested (rendered 5 widths) |
| POST | `/company/support/{ticket}/comment` | `company.support.comment` | Company\Operations\SupportController@comment |  | manage-support, can:manage-support |  | 2 | Automated covered |
| POST | `/company/support/{ticket}/update` | `company.support.update` | Company\Operations\SupportController@update |  | manage-support, can:manage-support |  | 1 | Automated covered |

## two-factor-challenge (2)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/two-factor-challenge` | `company.two-factor.challenge` | Auth\CompanyTwoFactorChallengeController@create | `Auth/TwoFactorChallenge` |  |  | 1 | Browser tested (9 Dec, QA copy, real form) |
| POST | `/company/two-factor-challenge` | `company.two-factor.verify` | Auth\CompanyTwoFactorChallengeController@store |  |  |  | 1 | Browser tested (9 Dec, QA copy, real form) |

## unauthorized (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/unauthorized` | `company.unauthorized` | Closure | closure route |  |  | 0 | Automated covered |

## usage (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/usage` | `company.usage.index` | Closure | closure route | can:view-usage |  | 3 | Automated covered |

## work (5)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/work` | `company.work.index` | Company\People\WorkItemController@index | `Company/People/Tasks` | manage-employees |  | 2 | Browser tested (rendered 5 widths; all roles signed in and tried it) |
| POST | `/company/work` | `company.work.store` | Company\People\WorkItemController@store |  | manage-employees |  | 2 | Automated covered |
| PUT | `/company/work/{item}` | `company.work.update` | Company\People\WorkItemController@update |  | manage-employees |  | 1 | Automated covered |
| DELETE | `/company/work/{item}` | `company.work.destroy` | Company\People\WorkItemController@destroy |  | manage-employees |  | 1 | Automated covered |
| POST | `/company/work/{item}/toggle` | `company.work.toggle` | Company\People\WorkItemController@toggle |  | manage-employees |  | 1 | Automated covered |

## workflows (1)

| Method | URL | Route name | Controller@action | Page component | Gate / middleware | Services | Tests | Browser |
|---|---|---|---|---|---|---|---|---|
| GET | `/company/workflows` | `company.workflows.index` | Company\Workflow\WorkflowController@index | `Company/Workflow/WorkflowWorkspace` | view-platform, can:view-platform |  | 1 | Browser tested (rendered 5 widths) |

