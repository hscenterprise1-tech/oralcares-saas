# Company Portal: integration architecture

Phase 1 blueprint, revision 2, 22 December 2026.

## 0. Evidence

Read from `routes/web.php`, `app/Services/Marketing`, `app/Jobs/SendClinicWhatsAppMessage.php`, `app/Models/WhatsAppConnection.php`, `config/services.php` and the schema. No external service was called. Per the 9 December handover, WhatsApp, Instagram, the payment gateway, mail and the queue worker have only been tested against fakes (**MOCKED**).

## 1. System map

```
                +-------------------+      provisioning, entitlements       +------------------+
 Company staff->|  Company Portal   |-------------------------------------->|  Clinic Portal   |
                |  (admin. host)    |<--------------------------------------|  (clinic hosts)  |
                +---------+---------+   usage snapshots, support tickets,   +---------+--------+
                          |             subscription state, clinic WA health          |
        +-----------------+----------------+                                          |
        |                 |                |                                  Dental / Physio
   Marketing WA        Gateway          Mail / queue                          (modules inside
   (Company account)   (Razorpay)       workers                                the Clinic Portal)
```

One Laravel application, one database, two portals separated by user type, route files and middleware. No HTTP between them: Company services call Clinic services in-process.

## 2. Company Portal to Clinic Portal

| Flow | Direction | Mechanism | Rule |
|---|---|---|---|
| Provision a clinic from a won deal | Company to Clinic | `ProvisionClinicFromDeal`, `CustomerProvisioningEngine`, queue `provisioning`; run key `lead:{id}` | Idempotent, staged, cancellable; Company never edits clinical tables |
| Entitlements and limits | Company to Clinic | `company_subscription_entitlements`, `FeatureGateService`, `EnsureClinicEntitled`, `CheckLicenseLimit`, `EnsureModuleEnabled` | Clinic reads its entitlements; it cannot change them |
| Subscription window | Company to Clinic | `EnforceSubscriptionWindow` | Behaviour after expiry (read-only or blocked) to be confirmed and documented in Phase 8 |
| Usage and trial health | Clinic to Company | `trial_usage_snapshots`, `customer_success_snapshots` (derived counts) | Counts only; no patient data crosses |
| Support tickets from a clinic | Clinic to Company | `ClinicSupportTickets` queries `CompanySupportTicket` for the clinic (confirm in Phase 12 whether the clinic side also creates them) | The ticket carries clinic and organization ids and a message, never a patient record |
| Clinic WhatsApp health | Clinic to Company | `ClinicWhatsAppController` (company view) | Shows number status, not message content |
| Company-run branch and clinic edits | Company to Clinic | `AccountStructureController` | Allowed fields only: names, addresses, counts |

**Boundary rules (binding)**
1. The Company Portal never reads patient, clinical, appointment or billing rows of a clinic. Reports use aggregates from snapshot tables.
2. The Clinic Portal never reads Company CRM, payroll, finance or marketing tables.
3. A Company user cannot sign in to a clinic host and the reverse (user-type check in `CompanyPortalMiddleware` and the clinic middleware).
4. Shared code lives in services with explicit inputs (organization or clinic id), never in a controller shared by both portals.

## 3. Dental and Physio products

| Item | State | Rule |
|---|---|---|
| Product as a sold thing | Implied by plan; specialty entitlement model: a plan sells specialty products, legacy plans unrestricted | ADD an explicit product table and plan-to-product link in Phase 7 |
| Product features in the clinic | Modules enabled through `enabled_modules` and `company_features` | Company enables, clinic uses |
| Dental and Physio data | Clinic tables (`physio_*`, `tooth_*`, dental chart) | Out of Company scope |
| Product usage metrics | Counts in snapshots | Add per-product active-clinic counts to the dashboards |

## 4. WhatsApp: isolation (binding)

**Three separate sender identities exist and must never mix.**

| Identity | Tables | Owner | Used for |
|---|---|---|---|
| Company marketing account | `marketing_whatsapp_accounts` (`organization_id`, `purpose`), `marketing_whatsapp_templates`, `marketing_whatsapp_conversations`, `marketing_whatsapp_messages`, `marketing_whatsapp_webhook_events` | The provider organization | Marketing, CRM conversations, company-to-customer messages |
| OralCares shared clinic number | `whatsapp_connections` row with `mode = company_shared`, `clinic_id` null | OralCares | Patient messages for clinics in common mode |
| A clinic's own number | `whatsapp_connections` row with `mode = clinic_owned`, `clinic_id` = that clinic | The clinic | Patient messages for that clinic only |

**Isolation controls that exist**
- Different tables for company marketing and for clinic messaging. A company message cannot be written into a clinic table by the same code path.
- `SendClinicWhatsAppMessage` re-checks at send time: the connection must be active; a shared connection must have `clinic_id = null`; an owned connection must have `clinic_id` equal to the message's clinic. Otherwise the message fails with "no longer active for this clinic".
- Templates are tied to a connection and optionally a clinic (`whatsapp_templates.whatsapp_connection_id`, `clinic_id`).
- `whatsapp_connections.phone_number_id` is unique, so one number cannot be registered twice.
- Webhook verification: `WebhookSignatureVerifier`; production and staging refuse an unset secret and wrong signatures (tested). Clinic webhook has its own verify token and its own endpoint (`webhooks/clinic-whatsapp`).
- Access tokens are stored encrypted on both sides: `access_token_encrypted` on the company table, and an `encrypted` cast plus `$hidden` on `WhatsAppConnection.access_token` and `webhook_verify_token` (checked in the model).

**Controls to add**
1. A database check or application guard that no `marketing_whatsapp_accounts.phone_number_id` equals any `whatsapp_connections.phone_number_id`.
2. A shared-number inbound router test: an inbound message on the shared number reaches only the clinic that last messaged that patient, and a patient who has messaged two clinics gets a disambiguation, not a leak. Not proven; decision D-I1.
3. Credentials never shown to staff after saving (mask, rotate only).
4. Per-clinic daily send ceiling and per-number rate limiter (the company side has `campaign-dispatch`).
5. Test: a clinic user cannot see another clinic's conversation by changing an id (IDOR test per endpoint).

## 5. Instagram

`marketing_instagram_accounts`, posts, buffers. Company-only. Token handling and refresh to be reviewed in Phase 14. No live post tested.

## 6. Email

`CrmEmailService`, `LeadEmailController`, `lead_email_threads`. Driver `log` in the example environment. Requirements for go-live: SPF, DKIM and DMARC on `oralcares.in`; a bounce and complaint webhook; suppression shared with marketing; one From address per purpose (billing, support, sales); every send recorded with a message id.

## 7. Payment gateway

`OnlinePaymentService` with `RazorpayGateway`; webhook `PaymentGatewayWebhookController`; clinic-side signed links `pay/{bill}`.

| Requirement | State |
|---|---|
| Server-side amount (never trust the client amount) | Verify in Phase 9 |
| Webhook signature verification, replay protection | Verify; tests with a real signature in staging |
| Idempotent recording through `PaymentRecorder` | Yes |
| Settlement matching to bank | Missing (ADD) |
| Refund through the gateway | Records the refund; gateway call to confirm |
| Keys | None configured on development; live keys only in production environment, never in the repository |

Company subscription payments and clinic patient payments must use separate gateway merchant configurations; the clinic patient bills are the clinic's money, not OralCares revenue.

## 8. Background workers

| Item | State | Target |
|---|---|---|
| Driver | `database` | Redis for queue and cache; keep the database for durable records |
| Supervision | None configured | Supervisor or systemd units per queue |
| Queues | critical, default, notifications, search, imports, reports, provisioning | Keep; give `critical` its own workers |
| Scheduler | `schedule:run` every minute on one host | Single scheduler host; add `onOneServer` when more than one web host exists |
| Failed jobs | Table plus 30-day prune | Alert at 10 failures (automation document) |
| Job tenancy | `RunsForClinic` concern and `ScopeToClinic` middleware for clinic jobs | Company jobs carry the owner organization id explicitly |

## 9. Integration test plan

Contract tests with fakes for each provider (exist); one live smoke test per provider in staging before go-live: WhatsApp template send and inbound webhook with a real Meta signature, a Razorpay test-mode payment and webhook, one email through the real mail provider, and one worker restart under the supervisor with no lost job.

## 10. Accounting and finance integrations (revision 2)

| Integration | Direction | Mechanism | Rules | Phase |
|---|---|---|---|---|
| Authoritative money record to ledger | Internal | `FinancialPostingService`, idempotent on `(source_type, source_id, event)` | Ledger is derived; business users never type sales, collection, expense or payroll entries; Clinic patient billing never posts here | 10 |
| Bank statements | In | CSV import per bank (formats, decision D-A6) | Duplicate import blocked by line hash; account numbers stored masked; no bank credentials stored; no automatic bank feed in the pilot | 10 |
| Payment gateway settlements | In | Settlement file or API report | One settlement matched to many payments; fees and tax on fees posted; unmatched kept | 10 |
| GST | Out (files) | Registers, GSTR-1 and GSTR-3B data exported | Filing stays outside the portal in the pilot | 10 |
| Accountant access | In | A named role with `view-ledger`, `post-journals`, `close-period` | Two-factor required; every action audited | 10 |
| Scheduled report delivery | Out | Email with a signed link | Rendered for the recipient's role; link expires | 15 |
| Payment reminders | Out | WhatsApp through the Company account, email | Quiet hours, opt-out, no more than five per invoice | 9 |
| Customer ratings | Out and in | WhatsApp one-question message | Stored once | 12 |
| Offboarding | Internal | Session end, role removal, two-factor reset | On the last working day | 11 |
