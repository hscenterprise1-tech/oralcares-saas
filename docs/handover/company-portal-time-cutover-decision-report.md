# Time cut-over decision report (D2)

Status 6 Dec 2026: **the converter has not been applied anywhere and must not be.** `2026-12-05 12:29:00 UTC` was only a trial value for a dry run. No timestamp in any database was changed.

## What the decision is
Until the commit that set `APP_TIMEZONE` to `Asia/Kolkata`, the app stored "now" as UTC digits. After the first India-time build wrote to a database, it stores IST digits. A database that lived through both holds a mixture. The converter needs one fact per database: **the UTC instant the first India-time build wrote to it** (the cut-over). Rows saved at or before it are UTC and move +5:30. System-stamped rows after it are already IST and stay. Columns that can hold a future moment (due dates, expiries) on rows created before the cut-over are ambiguous and need `--ambiguous=keep|shift`.

## Evidence already found
| Evidence | Value | Meaning |
|---|---|---|
| Commit `aae5397` (set the default timezone to Asia/Kolkata in `config/app.php`) | 2026-12-05 17:59:48 +0530 = **12:29:48 UTC** | Earliest the code could have run on IST. A developer machine ran it after this. A server ran it only after it deployed. |
| Commit `399b703` (converter) | 2026-12-05 18:31:32 +0530 = 13:01 UTC | Converter did not exist before this. |
| Dev DB `security_audit_logs` ids 1–3 | 2026-12-02 14:13, 14:56; 2026-12-04 01:25 | Pre-cut-over (well before 12-05). Consistent with UTC. |
| Dev DB id 4 | 2026-12-06 01:21:54 | If IST, = 2026-12-05 19:51 UTC (after the commit). If UTC, it would be after 12-05 12:29 UTC too, so it is inside the window where the data cannot decide. **This is the ambiguous row.** |
| Dev DB ids 5–8 | 2026-12-06 09:22–09:26 | MySQL `utc_timestamp()` was 05:06 UTC when checked (10:36 IST). A UTC row cannot be at 09:2x, so these are **IST**. |
| MySQL clock | `now()` is 5:30 ahead of `utc_timestamp()` (the server's own time zone is IST) | Columns filled by the database's own clock (`DATABASE_STAMPED`) are IST regardless of the app. The converter reports this, and moves them only when the database clock is UTC. |

So on the dev DB the cut-over lies between 2026-12-04 01:25 UTC and 2026-12-05 19:51 UTC (id 3 and id 4). That is not narrow enough to choose one instant from the data alone.

## Evidence still needed (cannot be read from this repository)
1. **Per environment**, the deploy or restart time of the first release containing `aae5397`: deploy log, CI run, `git reflog` on the server, release folder timestamps.
2. The server's `.env` `APP_TIMEZONE` and whether it was overridden before or after (a value in `.env` wins over the config default).
3. PHP-FPM / queue worker restart times. A worker that stayed up on old code keeps writing UTC after deploy.
4. Web server access log: the first request after the deploy, and `storage/logs/laravel-*.log` first line stamped in IST.
5. The tightest bracket from data: on a **restored copy**, take the last row whose `created_at` is plausibly UTC and the first that is plausibly IST in busy append-only tables (`security_audit_logs.occurred_at`, `login_histories.login_time`, `activities`, `notifications`). Compare with the access log.
6. Any scheduled/queued rows created before the cut-over but dated after it (`next_followup_at`, `due_at`, `expires_at`, `scheduled_at`): their number is the ambiguous count that needs a keep/shift ruling.

## Procedure when the owner is ready (not done)
1. Restore the latest backup to a scratch database. Run the dry run there with the candidate cut-over. Read the table, the examples, the unique-index warning and the ambiguous count.
2. Run it with two candidate cut-overs a few hours apart. Rows that change category are the exposure of choosing wrongly.
3. Decide `--ambiguous`. Record the decision here.
4. Production: take a verified dump, `php artisan down`, run with `--cutover --backup --ambiguous --apply`, check `security:verify-audit-chain` (the command does this), `php artisan up`.
5. Rollback is the dump, not subtraction.

## Decision needed from the owner
The cut-over instant for each environment (dev, any staging, production), taken from the evidence in items 1–4 above.

## The deployment timestamp required, per environment
Nothing below has been inferred from data. Each cell is **empty until someone supplies verified deployment evidence**, and the converter stays unapplied until then **and** a separate explicit approval.

| Environment | What is needed | Verified evidence accepted | Value |
|---|---|---|---|
| Development (`oralcares_saas`, local MySQL) | UTC instant the first process running commit `aae5397` (or a build with `APP_TIMEZONE=Asia/Kolkata`) wrote to this database | Developer's shell/IDE history of the first `php artisan serve`/test run after pulling it; the first IST-looking row. Data brackets it between **2026-12-04 01:25 UTC** and **2026-12-05 19:51 UTC** | **not established** |
| Staging | UTC instant of the first release containing `aae5397` on the staging server, and the first queue-worker restart after it | Deploy log, CI run, release-folder timestamp, server `.env` `APP_TIMEZONE` history | **not established** (no staging server was inspected) |
| Production | Same as staging | Same as staging, plus the web access log's first request after the deploy | **not established** (production was never touched) |

Until a value exists for an environment, a dry run there may use a trial instant, but its output is exploratory only.
