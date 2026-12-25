<?php

use App\Jobs\ChaseUncontactedLeadsJob;
use App\Jobs\CheckUnassignedLeadSlaJob;
use App\Jobs\DispatchDueCampaignsJob;
use App\Jobs\DispatchDuePatientMessages;
use App\Jobs\EscalateOverdueFollowupsJob;
use App\Jobs\EscalateStalledDealsJob;
use App\Jobs\ExpireOverdueQuotationsJob;
use App\Jobs\ExpireOwnerInvitationsJob;
use App\Jobs\NudgeStalledOwnerSetupJob;
use App\Jobs\NudgeUnansweredQuotationsJob;
use App\Jobs\ProcessDueMarketingAutomationDelaysJob;
use App\Jobs\ProcessDueWinBacksJob;
use App\Jobs\ProcessTrialLifecycleRemindersJob;
use App\Jobs\RaiseRecurringExpensesJob;
use App\Jobs\RecalculateStaleLeadScoresJob;
use App\Jobs\ResendMissedOwnerInvitationJob;
use App\Jobs\RunPeopleAutomationJob;
use App\Jobs\SendCustomerDemoRemindersJob;
use App\Jobs\SendDailyRepAgendaJob;
use App\Jobs\SendDemoDayRemindersJob;
use App\Jobs\SendHrRemindersJob;
use App\Jobs\SendManagerDigestJob;
use App\Jobs\TidyColdLeadsJob;
use App\Jobs\TrialUsageSnapshotJob;
use App\Services\CommandCenter\SchedulerHeartbeat;
use App\Services\People\AutoAttendance;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new ProcessDueMarketingAutomationDelaysJob)->everyMinute()->withoutOverlapping();
Schedule::job(new DispatchDueCampaignsJob)->everyMinute()->withoutOverlapping();
Schedule::job(new CheckUnassignedLeadSlaJob)->hourly()->withoutOverlapping();
Schedule::job(new EscalateOverdueFollowupsJob)->hourly()->withoutOverlapping();
Schedule::command('instagram:maintain-buffers')->hourly();
Schedule::command('whatsapp:refresh-health')->everySixHours()->withoutOverlapping();
Schedule::job(new SendDemoDayRemindersJob)->dailyAt('08:00')->withoutOverlapping();
Schedule::command('clinic:expire-deletion-requests')->dailyAt('02:30')->onOneServer()->withoutOverlapping();

/*
 * The rep's whole day, in one message, before they start it.
 *
 * 08:30 India time, explicitly — stated here so `dailyAt()`
 * alone would have sent this in the middle of the afternoon. Half an hour after
 * the demo-day pass so the demos it counts are already confirmed for today.
 */
Schedule::job(new SendDailyRepAgendaJob)
    ->dailyAt('08:30')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping();

/*
 * Customer demo reminders, hourly.
 *
 * Hourly rather than at fixed times because the windows are relative to each
 * demo, not to the clock: a demo at 14:20 needs its two-hour reminder at 12:20.
 * Each window is claimed by stamping its column, so running this more often
 * sends nothing twice.
 */
Schedule::job(new SendCustomerDemoRemindersJob)->hourly()->withoutOverlapping();
Schedule::job(new ExpireOwnerInvitationsJob)->hourly()->withoutOverlapping();
Schedule::job(new ResendMissedOwnerInvitationJob)->dailyAt('10:00')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::job(new NudgeStalledOwnerSetupJob)->dailyAt('09:30')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::job(new ProcessTrialLifecycleRemindersJob)->dailyAt('08:15')->withoutOverlapping();
/*
 * Overnight, before the lifecycle pass reads the day's picture. Each run is a
 * dozen aggregate queries per live trial against a customer's clinic database,
 * so it happens when nobody is working rather than through the day.
 */
Schedule::job(new TrialUsageSnapshotJob)->dailyAt('02:30')->withoutOverlapping();
Schedule::job(new ProcessDueWinBacksJob)->dailyAt('08:30')->withoutOverlapping();

/*
 * The CRM running itself (config/crm.php `automation`, switches in CRM settings).
 * Every pass writes a marker on the lead it touched, so running more often than
 * needed sends nothing twice.
 */
Schedule::job(new ChaseUncontactedLeadsJob)->everyTenMinutes()->withoutOverlapping();
Schedule::job(new NudgeUnansweredQuotationsJob)->dailyAt('10:00')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::job(new SendManagerDigestJob)->dailyAt('09:00')->timezone('Asia/Kolkata')->withoutOverlapping();
/* Staff papers about to run out, and candidate follow-ups due today. */
Schedule::job(new SendHrRemindersJob)->dailyAt('09:15')->timezone('Asia/Kolkata')->withoutOverlapping();
/* Bills that repeat are raised on their date, still to be approved. */
/* Both are safe to repeat: a reminder goes once a day and a closed day stays closed. */
Schedule::call(fn () => app(AutoAttendance::class)->remindMissing())->name('attendance:remind-missing')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(fn () => app(AutoAttendance::class)->closeOpenDays())->name('attendance:close-open-days')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('company:apply-defaults')->dailyAt('06:20')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::job(new RunPeopleAutomationJob)->dailyAt('06:30')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::job(new RaiseRecurringExpensesJob)->dailyAt('06:00')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::job(new TidyColdLeadsJob)->dailyAt('03:30')->withoutOverlapping();

/*
 * Database backups (docs/security/backups.md). Only where real
 * infrastructure exists. Locally there is no mysqldump and no backup bucket,
 * and a failing nightly job would only add noise. A restore test runs weekly;
 * the production check fails when the newest passing one is older than
 * BACKUP_MAX_VERIFICATION_AGE_DAYS.
 */
Schedule::command('backup:run')->dailyAt('01:30')->withoutOverlapping()->environments(['production', 'staging']);
Schedule::command('backup:verify')->weeklyOn(0, '04:00')->withoutOverlapping()->environments(['production', 'staging']);
Schedule::job(new ExpireOverdueQuotationsJob)->dailyAt('00:30')->withoutOverlapping();

/*
 * Stalled deals get one escalation task and one notification, not a fresh
 * pair every morning — see the job's own docblock for how it recognises the
 * one it already raised. Ahead of the daily rep agenda so a stalled deal's
 * task is already on today's list, not tomorrow's.
 */
Schedule::job(new EscalateStalledDealsJob)->dailyAt('08:00')->withoutOverlapping();

/*
 * Reruns the live scoring formula for every open lead nobody touched today —
 * not a second scoring rule, just the one `LeadObserver` already applies on
 * write, kept current for leads that never get written. Early, so a stale
 * score does not linger into the day's own dashboards.
 */
Schedule::job(new RecalculateStaleLeadScoresJob)->dailyAt('01:00')->withoutOverlapping();

/*
 * The Customer Success projection, nightly.
 *
 * Without this the snapshot only ever moves when somebody writes to an account,
 * and most of what it holds moves on its own: `days_to_expiry` counts down, a
 * subscription lapses, a trial's window closes, an account goes quiet. A book
 * refreshed only on write would have told the renewals queue that a contract
 * expiring in thirty days was still thirty days away a month later — and the
 * "renewing in 30 days", "lapsed" and "over capacity" worklists are all read
 * from these columns.
 *
 * 02:00, ahead of the trial usage snapshot at 02:30, so both read a settled
 * picture. Chunked by `refreshAllChunks()`, so memory is bounded at 120,000
 * accounts rather than proportional to them.
 */
/* Gaps first, so the projection built at 02:00 already has an owner and a price for everyone. */
Schedule::command('cs:records:complete')->dailyAt('01:50')->withoutOverlapping();

Schedule::command('cs:snapshots:refresh')->dailyAt('02:00')->withoutOverlapping();

/*
 * Setup progress is read from what each clinic has done, so the accounts still
 * being set up are checked through the day as well.
 */
Schedule::command('cs:snapshots:refresh --open-setups')->hourlyAt(15)->withoutOverlapping();

/*
 * Subscription lifecycle: expire lapsed terms, raise the next term's invoice,
 * send renewal reminders. Before the 02:00 snapshot refresh so the account
 * health it computes already reflects the expiry. Idempotent and catch-up
 * safe, see SubscriptionLifecycleService.
 */
Schedule::command('subscriptions:sync-lifecycle')->dailyAt('01:45')->withoutOverlapping();

/*
 * MRR, once a month, on the last day.
 *
 * Recorded rather than recomputed: this row is what Revenue's growth figure and
 * trend chart read months later, and a plan price change afterwards must not be
 * able to rewrite it. Running it again within the same month replaces that
 * month only.
 */
Schedule::command('finance:capture-mrr')->monthlyOn(1, '00:15')->withoutOverlapping();

/*
 * Reception day close: every 15 minutes, each branch whose own operating
 * hours (split shifts included) have ended gets its queue closed and its
 * never-checked-in bookings marked no-show. See CloseQueueDay.
 */
Schedule::command('queue:close-day')->everyFifteenMinutes()->withoutOverlapping();

/*
 * Patient messages (confirmations, reminders, follow-ups, prescriptions,
 * reports) that have come due. Each is claimed before sending, so overlapping
 * runs never send twice.
 */
Schedule::job(new DispatchDuePatientMessages)->everyMinute()->withoutOverlapping();

/*
 * Calendar-driven patient messages (balance due/overdue, follow-up day,
 * package expiry) for clinics whose WhatsApp sends them. Event keys make
 * each message once-only, so an hourly run is safe.
 */
Schedule::command('clinic:queue-scheduled-messages')->hourly()->withoutOverlapping();

/* The morning summary for each doctor and clinic owner, clinic time. Once a day per person. */
Schedule::command('clinic:morning-digest')->dailyAt('08:30')->timezone(config('reception.timezone', 'Asia/Kolkata'))->withoutOverlapping();

/*
 * The clinic's own work that should not slip (unsigned consultations, results
 * waiting for review, overdue lab cases, stalled plans, quiet cases), told to
 * the staff who own it each evening, clinic time. Event keys make every alert
 * once-only.
 */
Schedule::command('clinic:staff-alerts')->dailyAt('19:30')->timezone(config('reception.timezone', 'Asia/Kolkata'))->withoutOverlapping();

/* The owner's evening: what the clinic took in today, and stock that needs attention. */
Schedule::command('clinic:owner-alerts')->dailyAt('21:00')->timezone(config('reception.timezone', 'Asia/Kolkata'))->withoutOverlapping();

/* And next morning, a reminder if yesterday's money was never counted. */
Schedule::command('clinic:owner-alerts --morning')->dailyAt('09:00')->timezone(config('reception.timezone', 'Asia/Kolkata'))->withoutOverlapping();

/* On the 1st, last month's salaries worked out as a draft for the owner to check. */
Schedule::command('clinic:open-payroll')->monthlyOn(1, '07:00')->timezone(config('reception.timezone', 'Asia/Kolkata'))->withoutOverlapping();

/* Then last month's profit and loss, after the salaries above are in it. */
Schedule::command('clinic:monthly-report')->monthlyOn(1, '08:00')->timezone(config('reception.timezone', 'Asia/Kolkata'))->withoutOverlapping();

/*
 * Queue health (config/observability.php). `queue:monitor` raises QueueBusy
 * when a named queue backs up past its threshold, which the performance log
 * and metrics record. Failed jobs stay inspectable and retryable
 * (`queue:retry`) for the retention window, then are pruned so the table
 * cannot grow without bound at scale.
 */
foreach (config('observability.queue_backlog') as $queue => $max) {
    Schedule::command('queue:monitor', [config('queue.default').':'.config("queue.queues.{$queue}"), '--max' => $max])
        ->everyMinute()
        ->name("queue-monitor:{$queue}");
}
Schedule::command('queue:prune-failed', ['--hours' => config('observability.failed_job_retention_hours')])->daily()->at('03:15');
Schedule::command('queue:prune-batches', ['--hours' => 48])->daily()->at('03:20');

/*
 * Recurring clinic expenses (rent, contracts) that have fallen due, recorded
 * once per period for approval.
 */
Schedule::command('clinic:raise-recurring-expenses')->dailyAt('06:00')->withoutOverlapping();

/*
 * Every scheduled task runs on one server.
 *
 * Production runs the scheduler on more than one app server; without this each
 * of them would send every reminder, expire every invitation and take every
 * backup once per server. The lock lives in the shared cache store (Redis in
 * production). Applied to every event above, so a new entry cannot forget it.
 */
/* Proof the scheduler is running: the Command Center's System Health reads the last beat back. */
Schedule::call(fn () => SchedulerHeartbeat::beat())->name('command-center-scheduler-heartbeat')->everyMinute();
/* Counts the Command Center's whole-book figures ahead of the readers, so opening the page never has to. */
Schedule::command('command-center:warm')->cron('*/'.max(1, (int) config('command_center.warm_every_minutes', 5)).' * * * *')->name('command-center-warm')->withoutOverlapping(30);

foreach (Schedule::events() as $event) {
    $event->onOneServer();
}

// Covers end on time by themselves; this records that they did.
Schedule::command('patient-coverage:expire')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
