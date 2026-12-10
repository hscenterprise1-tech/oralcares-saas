# Company Portal — production configuration, backup and restore checklists

Nothing here was run on production or staging. Each box is for the person deploying.

## 1. Production configuration
| # | Setting | Required value | Why | Checked by |
|---|---|---|---|---|
| 1 | `APP_ENV` | `production` | the sandbox and unsigned-webhook allowances apply only to local/testing; staging also refuses unsigned webhooks | ☐ |
| 2 | `APP_DEBUG` | `false` | | ☐ |
| 3 | `META_SANDBOX` | unset or `false` | with it off, a token containing `test_token` or a missing token is sent to Meta and fails; no fake "sent" | ☐ |
| 4 | `META_WHATSAPP_APP_SECRET` | the real Meta app secret | **production and staging refuse every webhook while it is empty** (tested: 3 cases); a wrong or missing signature is refused with 403 | ☐ |
| 5 | WhatsApp verify token | set on each connected number | the webhook challenge (GET) uses it | ☐ |
| 6 | `APP_TIMEZONE` | `Asia/Kolkata` | and see the time cut-over report before any stored-time conversion | ☐ |
| 7 | `php artisan security:production-check --target=production` | passes | the command reports the webhook secret among others | ☐ |
| 8 | Queue worker and scheduler | running under a supervisor | provisioning, campaigns, reminders | ☐ |
| 9 | Mail and gateway credentials | live ones set by the owner | none were used in testing | ☐ |
| 10 | Session cookie name and domain pinned | per `app_name_live_server_env` note | | ☐ |

**Verify the webhook after setting the secret** (staging first): send Meta's "Test" event from the app dashboard; expect a recorded event with signature result `verified`. Then send a request with a wrong `X-Hub-Signature-256` and expect 403. Neither was done against a real Meta app.

**Developers:** add `META_SANDBOX=true` to a local `.env` to keep fake WhatsApp/Instagram sending.

## 2. Release steps that need approval first
- ☐ Clinic owner clears the three pending Clinic migrations (see the manifest, section C) or the release names exactly which migrations run.
- ☐ `php artisan migrate` on a **restored copy** first; then the payment-attribution preview (`php artisan finance:attribute-payments`); `--apply` only after separate approval (D10).
- ☐ Time converter: do not run (D2a).
- ☐ Legacy role mapping: do not apply (D6a).

## 3. Backup
- ☐ Full logical dump of the production database immediately before release (`mysqldump --single-transaction --routines --triggers`), including the Clinic audit tables and their triggers.
- ☐ Copy of the application `storage/` (uploaded documents, payslips, `finance-repairs/`).
- ☐ Copy of the production `.env` held securely, separate from the dump.
- ☐ Record: dump file name, size, checksum (`sha256sum`), time, who took it.
- ☐ Store off the server; keep at least the last three.

## 4. Restore verification (on a scratch server, never production)
1. ☐ Create an empty database on a scratch MySQL of the same major version.
2. ☐ Load the dump; note the time taken.
3. ☐ Compare row counts for `users`, `leads`, `organizations`, `commercial_invoices`, `commercial_payments`, `payments`, `company_quotations`, `marketing_contacts`, `security_audit_logs` against production at dump time.
4. ☐ Confirm triggers exist: `SHOW TRIGGERS` includes the audit-table triggers.
5. ☐ Run the audit-chain check on the restored copy (`php artisan security:verify-audit-chain`), expect no break.
6. ☐ Boot the application against the restored copy with `APP_ENV=staging`, outgoing mail and WhatsApp disabled; sign in as one test user; open Finance → Payments and CRM → Deals.
7. ☐ Run `php artisan migrate --pretend` against it to see exactly which migrations would run.
8. ☐ Record the restore time and sign off. **A backup that has not been restored once is not a backup.**

## 5. Rollback
- Code: redeploy the previous release folder.
- Database: restore the dump taken in step 3. Do **not** roll the payment migration back after go-live (void records made since would be lost); roll forward instead.
- `finance:attribute-payments --rollback=<file>` undoes an attribution run only.

## 5a. Verification procedures (to run on staging first; none were run)
**Real Meta signature test (the one still required)**
1. ☐ On staging set `APP_ENV=staging`, `META_WHATSAPP_APP_SECRET=<staging Meta app secret>`, `META_SANDBOX` unset.
2. ☐ In the Meta app dashboard (test app, test number only) use Webhooks → "Test" on the `messages` field. Expect HTTP 200, one recorded event, signature result `verified`.
3. ☐ Replay the same body with a wrong `X-Hub-Signature-256` (curl). Expect 403 and no new event.
4. ☐ Replay with the header removed. Expect 403.
5. ☐ Blank `META_WHATSAPP_APP_SECRET`, clear config cache, repeat step 2. Expect 403 for every request. Restore the secret.
6. ☐ Record who ran it, when, and the event ids. Send no real patient or customer message.

**META_SANDBOX off:** `php artisan tinker --execute 'var_dump(App\Support\MetaSandbox::enabled());'` must print `false` on staging and production; `php artisan config:show services.meta_sandbox` must show `false` or null.

**Queue worker:** ☐ a supervisor entry runs `php artisan queue:work --queue=critical,default,notifications,provisioning,search,imports,reports,maintenance --tries=3 --max-time=3600` (without `--queue` the worker takes only `default`, and invitation and password emails, which go to `critical`, are never sent); ☐ dispatch one harmless job on staging (for example a provisioning dry run on a staging test deal) and see it leave the `jobs` table; ☐ `php artisan queue:failed` is empty; ☐ restart the worker after every deploy with `php artisan queue:restart`.

**Scheduler:** ☐ one cron entry `* * * * * php artisan schedule:run`; ☐ `php artisan schedule:list` shows the expected tasks; ☐ confirm one task ran by its log line or table row within its interval.

**Deployment and rollback rehearsal (staging):** ☐ deploy the release folder; ☐ `php artisan migrate --pretend` reviewed; ☐ `php artisan migrate` only for the named migration; ☐ `php artisan config:cache route:cache view:cache`; ☐ sign in as one test user per module; ☐ rehearse rollback by switching back to the previous release folder and restoring the staging dump; record the time each step took.

## 6. Not verified (so not production-ready)
Webhook with a real Meta signature; live WhatsApp/Instagram/gateway delivery; a restore from a real dump; the queue worker and scheduler under a supervisor; mail delivery; staging deployment itself.
