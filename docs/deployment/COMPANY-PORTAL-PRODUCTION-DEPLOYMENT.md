# Company Portal — production deployment package

24 December 2026. Written to be followed by the person deploying. Nothing in this folder has been run on a real server:
there is no server yet. Every step marked **verified** was run on this machine against a disposable MySQL 8.0.46 database
(dropped afterwards), and says what it proved and what it did not.

| File | Purpose |
|---|---|
| `env.production.example` | Every production setting, with no secret in it. Fill it from the secret manager. |
| `release.sh` | The release, in the safe order. `DRY_RUN=1` prints the steps without running them. |
| `post-deploy-smoke.sh` | Read-only check of the deployed site: platform, transport, refused access, sign-in, 14 pages. |
| `nginx.conf.example` | TLS, redirects, headers, PHP entry point. Syntax not run here: use `nginx -t`. |
| `supervisor.conf.example` | Two queue worker pools and the scheduler. |

## 1. What was verified, and what was not

| Check | Result | What it does not prove |
|---|---|---|
| Fresh install: `php artisan migrate --force` on an empty MySQL 8 database | **Verified.** 453 migrations, 126 s, no failure. The schema equals the development database's except one orphan development table (`clinic_settings`, unreferenced by code, its migration file no longer exists). | Speed on a real server; behaviour with production data. |
| `php artisan db:seed --force` after that | **Verified.** 9 s. 31 roles, 547 role permissions. `company:sync-role-catalogue` reports no drift (so a fresh install already gives CRM Manager `view-organizations`; only the older development database lags). Audit chain intact (0 entries). | The first administrator's real password and 2FA enrolment. |
| Backup with the application's own command, then its own restore test | **Verified.** `backup:run` wrote one encrypted, compressed file (84 KB); `backup:verify` restored it into a scratch database and matched 353 of 353 tables. | Backups to S3 in a separate account; a database of production size. |
| Manual dump and restore (`mysqldump --single-transaction --routines --triggers`) | **Verified.** Dump 4 s, restore 13 s; tables, triggers, columns, indexes, foreign keys, users, roles, role permissions and migrations all equal. | Production data volume; the Clinic audit-table triggers on a restricted account. |
| The three prepared Phase 4 migrations: up, down, up | **Verified on MySQL.** Not run on any shared database. | Their effect on production data. |
| `security:production-check` with this template filled with dummy values | **16 of the 19 failures a development machine shows are cleared by the template alone; 3 remain**, all needing the real server (section 3). (The fourth, the S3 adapter, was cleared by installing it on 24 December.) | The real values. |
| `post-deploy-smoke.sh` against a restored copy | **Verified.** Passes with a good account. Fails, with the reason, on a wrong password and on an unreachable server (both tried). It first passed falsely against a broken server because 200 alone was accepted; it now also needs an application page or JSON and no PHP error text. | A real https address: the https and HSTS checks were skipped in the rehearsal and are enforced otherwise. |
| `release.sh` | **Verified in dry run:** refuses with no `.env`, with `REPLACE_ME` left, and with debug on; prints every step otherwise; the pending-migration counter was tested against real output. | The live steps (`down`, `migrate`, caches, `up`). They are ordinary Artisan commands but have not run here. |
| `route:cache` works; no `env()` call outside `config/` except in four demo seeders that production never runs | **Verified.** `config:cache` was not run here (it would freeze this development machine's settings). | |

## 2. Before the first deployment (outside the application)

- A server (or two) with PHP 8.2 + extensions used by `composer.json`, nginx, Supervisor, Redis, ClamAV (`clamd` + `freshclam`).
- Managed MySQL 8 with encryption at rest, automated backups and point-in-time recovery; a second, empty database for restore tests.
- Two S3 buckets in **separate** accounts: documents and backups. Public access blocked, server-side encryption, versioning.
- A domain with a TLS certificate, and DNS pointing at it.
- Mail credentials (SMTP) with a real sending address.
- A secret manager holding `APP_KEY`, `BACKUP_ENCRYPTION_KEY`, `SECURITY_AUDIT_CHAIN_KEY` and the database, mail, S3 and gateway credentials.
- Meta app secret (WhatsApp) and Razorpay keys, when those channels are switched on.

**Done (approved 24 December): the S3 adapter `league/flysystem-aws-s3-v3` is installed** — the exact record is under "S3 document storage" in section 7. What is still yours: the two buckets, an IAM role (or a key pair) for each, and the region.

## 3. Environment

1. Copy `env.production.example` to the server as `.env`; mode `640`, owner the deploy user, group `www-data`.
2. Replace every `REPLACE_ME`. `release.sh` stops while any is left.
3. Run `php artisan security:production-check`. With the template filled in, these three still fail until the server exists
   ("Private document storage opens" now passes: it only shows the disk can be built from its settings; `/health/ready` is what shows the bucket answers):

| Check | Clears when |
|---|---|
| The malware scanner answers | `clamd` is running on `CLAMAV_HOST:CLAMAV_PORT` |
| A recent backup exists | `php artisan backup:run` has succeeded once (it needs S3) |
| A recent restore test passed | `php artisan backup:verify` has passed once |

`SECURITY_AUDIT_CHAIN_KEY` must be set **before** the first audit entry is written and never changed afterwards.
`COMPANY_2FA_ENFORCE=true` holds master admins and role managers at the enrolment page until they have an authenticator.
`TRUSTED_PROXIES` is set only when a load balancer ends TLS in front of the app (the app then believes `X-Forwarded-Proto`
from that address and from nobody else; tested). With nginx ending TLS on the app server, leave it empty.

## 4. First install (an empty database)

```
php artisan migrate --force          # 453 migrations, about two minutes
php artisan db:seed --force          # roles, the first master admin, catalogues, onboarding templates; creates no demo account
php artisan company:sync-role-catalogue     # expect: "Every catalogue role matches this database."
php artisan security:verify-audit-chain
```

Then sign in as the master admin, enrol the authenticator, and **remove `MASTER_ADMIN_PASSWORD` from `.env`**.
Create every other account from the Employees screen, not from the database.

D2a (time cut-over) and D10 (payment repair) apply only to a database that already holds data from before 5 December.
A fresh install has none. Do not run either. D6a (legacy role mapping) applies only if a legacy role has a holder; a fresh
install has no holders.

## 5. Each release

```
APPROVED_MIGRATIONS=<the number the script printed> ./docs/deployment/release.sh
```

The order is the safety: preflight, production check, **backup and restore test**, list the pending migrations and refuse to
run them unless `APPROVED_MIGRATIONS` equals their exact number, maintenance mode, migrate, caches, `queue:restart`, back
online, smoke test. A failing step leaves the site in maintenance rather than serving a half-applied release.

The front end is built in CI (`npm ci && npm run build`) and shipped inside the release as `public/build`; the build on this
machine completed in 18 s and was written to a scratch folder, not the project's `public/build`.

**Pending migrations to name in the approval.** The three prepared Phase 4 migrations are not in `database/migrations`, so a
release never runs them by accident. When approved, copy them in with the release, or apply them explicitly:
`php artisan migrate --path=docs/audit/phase-4-pending-migrations --realpath --force`. They add three append-only
approval tables, add the Executive-level role for legacy holders (never removing anything), and retire unused permissions.

## 6. Queue workers and scheduler

Copy `supervisor.conf.example` to `/etc/supervisor/conf.d/oralcares.conf`, then `supervisorctl reread && supervisorctl update`.
Without `--queue`, a worker takes only `default`, and invitation and password mail (queue `critical`) is never sent. The
scheduler has 53 scheduled entries (`php artisan schedule:list`); each takes a Redis lock, so it is safe on more than one server. Workers restart on every
release (`queue:restart`, done by `release.sh`).

## 7. Web server, HTTPS, storage permissions

- `nginx.conf.example`: redirect 80 to 443, TLS 1.2+, HSTS, `nosniff`, one PHP entry point, dotfiles denied, 26 MB upload limit
  (the malware scanner refuses over 25 MB).
- `storage/` and `bootstrap/cache/` writable by the PHP user and nothing else; the code itself read-only to that user.
- `php artisan storage:link` is done by `release.sh`. Documents live on the private S3 disk, not under `public/`.
- Run `nginx -t` before reloading.

### S3 document storage

Patient and company documents (the `private` disk) and the encrypted backups (the `backups` disk) use S3 in production. Both are local by default
and stay local until `PRIVATE_FILESYSTEM_DRIVER` and `BACKUP_FILESYSTEM_DRIVER` are set to `s3`; nothing was switched.

**Dependency change (approved 24 December 2026), exactly:**

| | |
|---|---|
| Requested | `composer require league/flysystem-aws-s3-v3:^3.25.1` — the constraint Laravel 12 itself names for its S3 driver |
| Checked first | PHP 8.2.12; Laravel 12.73.0; `league/flysystem` 3.36.0 (the adapter requires the same major); the lock was in sync (`Nothing to install`); `composer require --dry-run` showed **5 installs, 0 updates, 0 removals** |
| Added (all in `require`, none in `require-dev`) | `league/flysystem-aws-s3-v3` 3.35.3, `aws/aws-sdk-php` 3.415.6, `aws/aws-crt-php` 1.2.7, `mtdowling/jmespath.php` 2.11.0, `symfony/filesystem` 7.4.27 |
| Changed or removed | **None.** The lock went from 143 to 148 packages; every other version is identical. No `-W`, no forced upgrade. |
| Files | `composer.json` (one line), `composer.lock` (content hash `10bc2a36…` → `7bae244c…`; before/after copies kept outside the repository during the work) |
| Security advisories | `composer audit` before and after is identical: 59 advisories on 14 *existing* packages (the framework, Symfony components, Guzzle and others), none on the five new ones. Those are old and untouched here; they are a separate upgrade decision. |
| Side effect of Composer's own scripts | `boost:update` re-wrote the Laravel Boost skill files; no tracked file changed content. |

**Configuration (`config/filesystems.php`).** The two disks already read their settings from the environment. Two defects were found and fixed while completing them:
the `root` of an S3 disk is the **key prefix inside the bucket**, and it was a path on the app server — which carries the release folder, so each release would have looked for
its documents under a different prefix. It is now empty (or `*_AWS_PATH_PREFIX`) for S3 and the same folder as before for the local driver. And S3-compatible stores (MinIO, R2, Wasabi)
need path-style addressing, now `*_AWS_USE_PATH_STYLE_ENDPOINT`. Compared with the old file, evaluated disk by disk: the default disk is still `local`, no value changed on any disk,
and the only keys added are those two inert-on-local settings.

**Variables** (all in `env.production.example`, the developer ones commented in `.env.example`): `PRIVATE_AWS_DEFAULT_REGION`, `PRIVATE_AWS_BUCKET`, `PRIVATE_AWS_ACCESS_KEY_ID` and
`PRIVATE_AWS_SECRET_ACCESS_KEY` (leave both **empty** on a server with an IAM role; the AWS SDK then finds the role's credentials and no secret is stored), `PRIVATE_AWS_ENDPOINT`,
`PRIVATE_AWS_USE_PATH_STYLE_ENDPOINT`, `PRIVATE_AWS_PATH_PREFIX`, and the same six with `BACKUP_`. No key, secret or bucket name is in the repository (a test scans for it).

**What the tests prove, and what they do not.** `tests/Feature/Platform/S3DocumentStorageTest.php` (11) drives the real AWS client and Flysystem adapter against an in-memory stand-in for the bucket
(`tests/Support/InMemoryS3.php`): put, exists, get, download, delete, 404 for a missing object, objects written private, key prefix, a locally-signed temporary link, and the whole
employee-document upload → download → delete flow with nothing left on the server's own disk. It proves how the application *uses* an S3 disk. It does **not** prove that a bucket, credentials or the
network work: the credentials in those tests are made up and go nowhere. The production check's "Private document storage opens" row passing means only that the disk can be built from its settings.
**Results after the install (24 Dec):** unit tests and all 40 test files that touch storage or uploads (local disks, Clinic, Dental and Company documents included): 530 passed, 1 skipped (the EICAR test, which needs a real ClamAV daemon), 0 failed; the Company, Platform, Marketing, navigation and whole Clinic security set: 4,095 passed, 1 skipped, 0 failed; production front-end build and TypeScript unchanged (0 new errors). One Clinic test case had to change, because its premise ended: `SecurityControlsTest` simulated a missing adapter (`'s3 adapter not installed'`); it now simulates an S3 disk that cannot be built (no region), which keeps the same failure path covered.

The real proof is on the server: `/health/ready` writes a probe file to the private disk and answers 503 if it cannot, and `php artisan backup:run` then `backup:verify` exercise the backups disk.

## 8. Logging, monitoring, error reporting, health checks

- Liveness `GET /up`; readiness `GET /health/ready` (database, cache, queue, private storage; 503 when any is down). Point the load balancer
  and an external uptime monitor at them.
- Security events go to `SECURITY_LOG_DRIVER` (syslog or stderr) and must be collected off the server; retention 365 days.
  `php artisan security:verify-audit-chain` is read-only: run it weekly and after any restore.
- `storage/logs/performance*.log` (slow queries, over-budget requests, queue backlog) and `metrics*.log` should be shipped, or set
  `PERFORMANCE_LOG_DRIVER` / `METRICS_LOG_DRIVER` to a shipped channel. Thresholds: `config/observability.php`.
- Alert on: `/health/ready` not 200; `php artisan backup:status` older than 26 hours; `php artisan queue:failed` not empty;
  a worker or scheduler process not running; disk below 20 %.
- **Not in place:** an exception-reporting service (Sentry or similar). Errors reach the log only. Choose one before go-live.

## 9. Backup and restore

- Taken by `php artisan backup:run`, scheduled daily at 01:30 on production and staging; encrypted with `BACKUP_ENCRYPTION_KEY`;
  kept 35 daily and 12 monthly.
- Proved by `php artisan backup:verify`, scheduled weekly (Sunday 04:00), into the scratch database (never the live one; the
  command refuses the same host and database). The production check requires a restore test newer than 35 days.
- **Restore** (the database was lost): create an empty database; decrypt and load the newest backup with the application's
  restore tooling or `mysql < dump.sql` for a plain dump; run `php artisan migrate:status --pending`, then
  `php artisan security:verify-audit-chain`, then the smoke test. Measured here: dump 4 s, restore 13 s for a seeded fresh
  install; production time depends on data volume and has not been measured.
- The `.env` and the encryption keys are **not** in the backup. Keep them in the secret manager. A backup without
  `BACKUP_ENCRYPTION_KEY` cannot be read.

## 10. Rollback

| Situation | Action |
|---|---|
| `release.sh` stops before maintenance mode | Nothing was changed. Fix the stated cause and run it again. |
| It stops after `down` and before `migrate` | `php artisan up`. The site is as before. |
| A migration failed part-way | Leave the site in maintenance. Restore the backup taken in step 3 of the release into the database, switch `current` back to the previous release folder, `php artisan queue:restart`, `php artisan up`. |
| The release went live and is faulty, no money moved | Switch `current` to the previous release, `queue:restart`. If a migration ran and is reversible, `php artisan migrate:rollback --path=<its folder> --realpath --force` (the three Phase 4 migrations were rolled back and re-applied on MySQL here). |
| The release went live and customers have paid | **Do not roll the payment migrations back**: payments voided since would be lost. Roll forward with a fix, or restore only with the owner's decision. |

Keep the last three release folders. Switching is `ln -sfn /var/www/oralcares/releases/<previous> /var/www/oralcares/current`.

## 11. After every deployment

1. `BASE_URL=https://<domain> SMOKE_EMAIL=<smoke account> SMOKE_PASSWORD=<its password> docs/deployment/post-deploy-smoke.sh` must end `SMOKE TEST PASSED`.
   Use a dedicated read-only account without two-factor; the script never writes.
2. Open one page of each module by hand as a non-admin role (the script signs in as one account).
3. First deployment only: send a real password-reset email; confirm it arrives. Run Meta's webhook "Test" and a wrong-signature replay
   (`docs/handover/company-portal-production-checklists.md`, section 5a). Raise one test payment link with the gateway's test keys.
4. Confirm `php artisan queue:failed` is empty and `php artisan schedule:list` shows the tasks.

## 12. Deployment status

**Not deployed. No server exists, so the deployment and its post-deployment verification have not happened.** The package above
is ready to follow; the blockers are listed in the final report of this mission.
