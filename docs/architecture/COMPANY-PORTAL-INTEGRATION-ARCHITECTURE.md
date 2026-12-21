# Company Portal: integration architecture

Phase 1 blueprint, revision 3, 22 December 2026.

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
2. The shared-number inbound rule in section 4.1 (reply context first, a 30-day single-clinic window, otherwise quarantine with a code-based disambiguation that names no clinic). Decision D-I1 asks the owner to confirm it; decision D-I2 sets the retention.
3. Credentials never shown to staff after saving (mask, rotate only).
4. Per-clinic daily send ceiling and per-number rate limiter (the company side has `campaign-dispatch`).
5. Test: a clinic user cannot see another clinic's conversation by changing an id (IDOR test per endpoint).

### 4.1 Shared-number inbound routing: quarantine and disambiguation (Revision 3, finding 8)

**Scope.** Applies only to a `whatsapp_connections` row with `mode = company_shared` (OralCares' common number, serving every clinic in common mode). A clinic's own number (`clinic_owned`) has no ambiguity: an inbound message belongs to the clinic that owns the connection.

**As built (verified in `ClinicWhatsAppWebhooks`, 22 December 2026).**
1. Every event is bound to the connection named by its `phone_number_id`; an unknown number is ignored. Every event is stored once in `clinic_whatsapp_webhook_events` (unique provider event id) with the raw payload and whether the signature was valid.
2. For a reply on the shared number the clinic is chosen in this order: (a) the clinic of the outbound message the reply answers (Meta's `context.id`); (b) otherwise the only clinic that has **ever** written to that phone on that number.
3. If neither identifies one clinic, the function returns before writing any message: the reply is "kept only as a raw event and shown to no clinic", and `PatientReplyActions` (which can change a booking) never runs.
4. A booking can be changed by a reply only when Meta's signature on the webhook was valid.

**Gaps found.** (a) Rule 2(b) has no time window: a phone that received one message from clinic A last year and has since become clinic B's patient would be routed to A. (b) The unresolved case has no queue, no screen, no retention limit and no owner: the raw payload, which contains the sender's message text, stays in the events table indefinitely. (c) The sender is never told that the message was not understood. (d) Opt-out words on the shared number are not shown to be honoured across all clinics.

**Rule to implement (Phase 14; documentation only now).** Resolution order, first match wins:

| Step | Test | Result |
|---|---|---|
| 1 | The reply carries `context.id` of an outbound message sent on this connection | That message's clinic, branch and patient |
| 2 | No context, and within the last **30 days** exactly **one** clinic sent an outbound message to this phone on this connection | That clinic |
| 3 | Anything else: no clinic ever wrote, more than one clinic wrote, or the only clinic is outside the window | **Quarantine** |

**Quarantine.**
- The inbound message is stored in a quarantine record that has **no clinic id, no branch id and no patient id**. It is not written to `clinic_whatsapp_messages`, so no clinic screen, report, notification or export can contain it.
- `PatientReplyActions` does not run for it. No booking, reminder or status changes.
- Visible only to a named Company operations role holding `view-whatsapp-quarantine`; message text is masked by default and unmasked only by an action that is audited.
- Retained for **30 days** (decision D-I2), then the record and the raw event payload are purged by a scheduled job; a hold flag is available for a complaint investigation.
- A system-health check counts quarantined items older than 24 hours.

**Disambiguation (never reveals another clinic).** For a quarantined text message the system sends at most **one** fixed reply per sender per 24 hours from the shared number: "We could not tell which clinic you are writing to. Please reply with the clinic code printed on your last message or receipt." The reply names no clinic and includes no patient data, because the sender may not be a patient of anyone, and one clinic's patient must never be disclosed to another clinic or to a stranger.
- If the sender replies with a valid clinic code **and** the phone is already a known contact of that clinic (checked on the server, without telling the sender which test failed), the quarantined message and the code message are released to that clinic only.
- If the code is invalid, or the phone is not a contact of that clinic, nothing is released and the sender receives one generic closing line: "We could not match your message. Please contact the clinic directly." After that the conversation stays quarantined until it is purged.
- A human may assign a quarantined message to a clinic only with `resolve-whatsapp-quarantine`, after stating the evidence in a mandatory note; the action is audited, and that clinic then sees that one message and no other quarantined item.

**Opt-out.** Words such as STOP, UNSUBSCRIBE and equivalents received on the shared number add the phone to a suppression list that applies to **every** clinic's sends on that number, whether the message was resolved or quarantined; the quarantine record is not needed for the opt-out to take effect.

**No cross-clinic exposure: tests to write in Phase 14.**
1. Clinic A and clinic B both message one phone; a reply with no context is quarantined and appears in neither clinic.
2. The same reply with `context.id` of A's message reaches A only.
3. A single-clinic fallback does not apply when A's last message is 31 days old.
4. A clinic user cannot open a quarantined item by changing an address or id (403 or 404 for every quarantine endpoint).
5. The disambiguation reply text contains no clinic name or patient data (assert on the exact template).
6. A valid code for a clinic the phone is not a contact of releases nothing.
7. An unsigned webhook cannot release or change anything.
8. Opt-out on the shared number suppresses sends from every clinic.
9. The purge job removes quarantine records and raw payloads at 30 days and keeps held ones.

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
| Idempotent recording through `PaymentRecorder` | Yes for the staff path; the gateway path writes a pending `payments` row and the webhook flips it inside a transaction, which projects the receipt (master blueprint 7.1.1) |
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
