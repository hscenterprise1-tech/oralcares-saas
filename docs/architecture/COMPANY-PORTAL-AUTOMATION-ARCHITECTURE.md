# Company Portal: automation architecture

Phase 1 blueprint, revision 3, 22 December 2026. SMS is excluded from the pilot.

## 0. Evidence

`php artisan schedule:list` on 22 December 2026 shows 51 scheduled entries (Company and Clinic together; the table below lists the Company ones). Jobs use `withoutOverlapping`; none uses `onOneServer`. Jobs are in `app/Jobs`, commands in `app/Console/Commands`, queues named in `config/queue.php` (`critical`, `notifications`, `search`, `imports`, `reports`, `provisioning`, plus `default`). `QUEUE_CONNECTION`, `CACHE_STORE` and `SESSION_DRIVER` are `database` in `.env.example`; mail is `log`. Nothing here was run against a live provider.

## 1. Existing automation (Company side)

| Automation | Job or command | Schedule | Idempotency and duplicate prevention | Class |
|---|---|---|---|---|
| Chase uncontacted leads | `ChaseUncontactedLeadsJob` | every 10 min | Reads current state each run | KEEP |
| Unassigned-lead SLA | `CheckUnassignedLeadSlaJob` | hourly | | KEEP |
| Overdue follow-up escalation | `EscalateOverdueFollowupsJob` | hourly | | KEEP |
| Stalled-deal escalation | `EscalateStalledDealsJob` | 08:00 | | KEEP |
| Lead score refresh | `RecalculateStaleLeadScoresJob` | 01:00 | Recomputes, safe to repeat | KEEP |
| Cold-lead tidy | `TidyColdLeadsJob` | 03:30 | | KEEP |
| Win-back | `ProcessDueWinBacksJob` | 08:30 | `winback_scheduled_at` cleared when done (verify) | KEEP |
| Demo reminders (staff, customer) | `SendDemoDayRemindersJob` 08:00, `SendCustomerDemoRemindersJob` hourly | | Per-demo sent marker (verify) | KEEP |
| Rep daily agenda, manager digest | `SendDailyRepAgendaJob` 08:30, `SendManagerDigestJob` 09:00 | | | KEEP |
| Quotation nudge and expiry | `NudgeUnansweredQuotationsJob` 10:00, `ExpireOverdueQuotationsJob` 00:30 | | State check before action | KEEP |
| Trial reminders and usage snapshot | `ProcessTrialLifecycleRemindersJob` 08:15, `TrialUsageSnapshotJob` 02:30 | | Snapshot per trial per day (unique key `trial_usage_snapshots`) | KEEP |
| Subscription lifecycle (grace, expiry, reminders, renewal quotation) | `subscriptions:sync-lifecycle` | 01:45 | `recorded()` checks `subscription_events` before reminding again | KEEP |
| Customer-success snapshots | `cs:snapshots:refresh` 02:00 and hourly for open setups; `cs:records:complete` 01:50 | | Upsert by account | KEEP |
| MRR capture | `finance:capture-mrr` | monthly, 00:15 on the 1st | Unique `company_mrr_snapshots.period` | KEEP |
| Recurring expenses | `RaiseRecurringExpensesJob` | 06:00 | Per-period guard (verify) | KEEP |
| People automation (leave accrual, incentives, checklists) | `RunPeopleAutomationJob` | 06:30 | | KEEP |
| HR reminders | `SendHrRemindersJob` | 09:15 | | KEEP |
| Attendance reminders and auto-close | `attendance:remind-missing`, `attendance:close-open-days` | every 15 min | | KEEP |
| Owner invitation expiry | `ExpireOwnerInvitationsJob` | hourly | | KEEP |
| Marketing: campaigns, automation delays | `DispatchDueCampaignsJob`, `ProcessDueMarketingAutomationDelaysJob` | every minute | Execution rows (`marketing_automation_executions`), recipient rows; rate limiter `campaign-dispatch` per WhatsApp account | KEEP |
| Instagram buffers, WhatsApp health | `instagram:maintain-buffers` hourly, `whatsapp:refresh-health` every 6 h | | | KEEP |
| Backups | `backup:run` 01:30, `backup:verify` Sunday 04:00 | | `backup_runs` row | KEEP |
| Queue monitoring | `queue:monitor` per queue with thresholds 50, 500, 2000, 100, 5000 | every minute | | FIX: only monitors; nothing alerts a person |
| Pruning | `queue:prune-failed --hours=720`, `queue:prune-batches --hours=48` | daily | | KEEP |

## 2. Required automation not present

| Automation | Today | Target design | Phase |
|---|---|---|---|
| **Customer payment reminders** | Not sent; in-app to staff only (D5) | Rules table: days before due, on due, +3, +7, +15; channel WhatsApp then email; quiet hours 21:00 to 09:00 IST; stop when paid; stop on opt-out; max 5 per invoice | 9 |
| **Failed payment recovery** | Gateway webhook exists; no retry or follow-up | On failure: record attempt, send a fresh pay link once, create a collections task after 48 h, escalate after 7 days | 9 |
| **Renewal reminders to the customer** | Internal only | Same channel rules as payment reminders at 30, 15, 7, 1 days and on expiry | 8 |
| **Ticket escalation** | None | Hourly job: first response overdue, escalate level 1 to the support manager; resolution overdue, level 2 to the owner; log each level once | 12 |
| **Ticket customer feedback** | None | On resolve, send a one-question rating by WhatsApp; store score and time; below 3 alerts the manager | 12 |
| **Employee reminders** | Attendance, HR reminders exist | Add document expiry, probation end, asset return, payroll cut-off reminders | 11 |
| **Scheduled reports** | None for Company | `report_schedules`: report, filters, recipients, cadence, format; delivered by email with a signed link, masked by recipient role | 15 |
| **System-health alert** | Monitor only | Alert the owner when a queue is over its threshold for 10 minutes, a failed job count passes 10, a backup is older than 26 hours, or a webhook has been rejected five times | 3, 18 |
| **Lead follow-up cadence** | Chase and escalation jobs | Add a per-stage cadence setting in CRM settings (calls due after N days) | 5 |
| **Provisioning failure alert** | Visible in workspace only | Notify the implementation owner at once, again after 30 minutes | 13 |

## 3. Notification channels

| Channel | Built | Notes |
|---|---|---|
| In-app | `NotificationService`, bell, preferences | Real unread count |
| WhatsApp (Company account) | `Marketing*` services, Meta provider, templates | 17 CRM templates still to be created in Meta; no live send tested |
| WhatsApp (clinic numbers) | `SendClinicWhatsAppMessage`, `WhatsAppConnection` | See the integration document |
| Email | `CrmEmailService`, Laravel mail | Driver is `log` until configured; no live send tested |
| SMS | None | Excluded |
| Push | None | Not planned |

## 4. Standard for every automation (the contract)

1. **Idempotency.** Each run computes a deterministic key (`job:subject:period`) and records it in a table with a unique index before acting. A second run finds the row and stops. Existing patterns to reuse: `clinic_provisioning_runs.idempotency_key`, `payments.idempotency_key`, `subscription_events` lookup, `trial_usage_snapshots`, `ClinicWhatsAppMessage` claim with `lockForUpdate`.
2. **Claim, then act.** Messages follow the claim pattern in `SendClinicWhatsAppMessage`: lock the row, check status is queued, increment attempts, send, set sent or failed.
3. **Retry.** Provider rate limit: release with the provider's retry-after. Other failure: backoff steps, then `failed` after a fixed maximum (clinic messages use `MAX_ATTEMPTS` with a `BACKOFF` array). Permanent errors (invalid number, opted out) fail at once and are never retried.
4. **Duplicate prevention for people.** A person never receives the same reminder twice for the same subject and step; suppression and opt-in are checked at the last moment before the provider call (as `PatientMessageEligibility` does for clinics).
5. **Time.** All schedules are in IST. `schedule:list` shows server time; the deployment must set the application timezone and the host clock. The 5 December time conversion (D2a) is a precondition for trusting date-based jobs on old data.
6. **Failure visibility.** Every failure writes a status and reason on its row, appears in the Delivery Log (`NotificationOpsController`), and raises the system-health alert above when it repeats.
7. **Queues.** Money and provisioning use `critical` and `provisioning`; customer messages use `notifications`; imports use `imports`; exports use `reports`. A slow import must never delay a payment.
8. **Kill switch.** `emergency-marketing-killswitch` stops marketing sends; add the same switch for customer reminders.
9. **Dry run.** Every new job offers `--dry-run` (as `subscriptions:sync-lifecycle` does) and logs what it would do.
10. **Test.** Each automation has a test for first run, repeat run (no duplicate), failure, retry, and opt-out.

## 5. Scale notes

- One scheduler, one `database` queue driver: acceptable for the pilot, not a basis for 100,000 clinics. Target: Redis queues with Horizon-style supervision, one worker pool per queue, and the scheduler on a single host with `onOneServer`. See the master blueprint, section 8. No throughput figure is claimed.
- `*-every-minute` jobs (`DispatchDueCampaignsJob`, `DispatchDuePatientMessages`, `ProcessDueMarketingAutomationDelaysJob`) must page their work with `chunkById` and a per-run limit; verify in Phase 14.

## 6. Automation added by the Phase 1 review (revisions 2 and 3)

All follow the contract in section 4. Phase 16 verifies each against it.

| Automation | Schedule | Idempotency key | Failure behaviour | Phase |
|---|---|---|---|---|
| Revenue recognition posting (monthly, by day per invoice) | Daily 02:00, posts the period to date | `(invoice_id, period_id)` in `acc_revenue_schedules` | Unposted rows listed in `acc_unposted_sources`; blocks period close; health alert | 10 |
| Ledger control job (entries balance; AR, AP, deferred revenue, payroll payable equal their sources) | Nightly 03:00 | Result row per run date | Difference raises a system-health failure and blocks close | 10 |
| Posting retry for unposted sources | Every 15 minutes | Unique `(source_type, source_id, event)` | Retries with backoff, then stays listed | 10 |
| Gateway settlement import and matching | Daily | `(gateway, settlement_id)` | Unmatched payments queue; alert after 3 days | 10 |
| Effective-dated change applier (plan change, entitlement change, price becomes current) | Every 5 minutes | Order id and `effective_at` applied once | Failed apply keeps the old entitlement, alerts, retries | 8 |
| Customer renewal reminders | Daily 09:00 | `(subscription_term_id, step)` | Failed send retried then logged; never twice | 8 |
| Payment reminders and recovery | Daily 09:30, within quiet hours | `(invoice_id, step)` in `billing_reminder_log` | Opt-out stops all; failure logged and retried | 9 |
| Ticket routing and escalation | Routing on creation; escalation hourly | `(ticket_id, level)` | Escalation fires once per level; manager alerted if routing finds no owner | 12 |
| Ticket rating request | On resolve, once | `ticket_id` | Not sent if no consent or no number | 12 |
| Scheduled report delivery | Per schedule | `(schedule_id, period_key)` | Retry three times, then alert the schedule owner | 15 |
| Statutory and payroll reminders (cut-off, remittance due dates, advance instalments) | Daily 09:15 | `(type, period, employee)` | Logged; manager digest | 11 |
| System-health collector | Every minute | One row per check per minute | A check that cannot run reports "unknown", never "ok" | 3 |
| Period close checklist reminder | 1st working day | Month key | | 10 |
| **Payment-to-receipt integrity check**: every successful `payments` row has exactly one receipt row in `commercial_payments`; repair is idempotent | Nightly 02:30 | Run date and `payment_id` | Missing receipt rows are repaired once and raise a system-health alert; more than zero after repair blocks the day and pages the owner | 9 |
| Subscription-order settle retry (money booked, entitlement not applied) | Every 5 minutes | Order id and quotation id | Applies once; failure alerts after three tries | 8 |
| Quarantine ageing alert (shared WhatsApp number) | Hourly | Quarantine record id | Items older than 24 hours raise a health warning | 14 |
| Quarantine purge (30 days, hold flag respected; raw event payloads included) | Daily 03:15 | Record id | Purge logged; held items skipped | 14 |

No automation edits or deletes an issued invoice, a payment or a journal entry; each writes new rows only.
