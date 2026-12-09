<?php

namespace App\Support;

use App\Models\SecurityAuditLog;
use App\Services\Security\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The one-time move of date-times saved while the application ran on UTC to India time.
 *
 * Not every saved value is UTC. Appointments, the reception queue and anything a person
 * typed were already stored as India wall-clock digits, and moving those would break
 * them. So each column is listed by what wrote it, and a column that is not listed is
 * reported and left alone.
 *
 * Run it once, while the application is down, before the India-time code writes anything.
 */
class StoredTimeConversion
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const MINUTES = 330;

    public const EVENT = 'platform.stored_times_converted';

    /** Stamped by the application in UTC: move it. */
    public const SHIFT = 'shift';

    /** Typed by a person in some rows, stamped by the system in others. */
    public const MIXED = 'mixed';

    /** Already India time. */
    public const KEEP = 'keep';

    /** Filled by the database's own clock, so it depends on what that clock is set to. */
    public const DATABASE = 'database';

    public const UNKNOWN = 'unknown';

    /** Typed by a person, or written with `ClinicClock`. */
    private const ALREADY_INDIA = [
        'appointments.scheduled_at',
        'appointment_series.starts_at',
        'demos.scheduled_at',
        'lab_case_trials.scheduled_at',
        'marketing_instagram_posts.scheduled_at',
        'notifications.scheduled_at',
        'clinic_queue_items.checked_in_at',
        'clinic_queue_items.called_at',
        'clinic_queue_items.started_at',
        'clinic_queue_items.completed_at',
        'clinic_queues.closed_at',
        'patient_cases.opened_at',
        'patient_cases.closed_at',
        'queue_histories.created_at',
    ];

    private const MIXED_COLUMNS = [
        'tasks.due_at',
        'leads.next_followup_at',
        'trials.next_followup_at',
        'lead_call_logs.next_followup_at',
        'trials.grace_ends_at',
        'trial_usage_snapshots.captured_at',
        'company_subscriptions.starts_at',
        'company_subscriptions.ends_at',
        'company_subscriptions.trial_ends_at',
        'company_subscriptions.grace_ends_at',
        'company_subscriptions.canceled_at',
        'customer_success_snapshots.ends_at',
        'licenses.expires_at',
        'catalog_price_versions.effective_from',
        'catalog_price_versions.effective_to',
    ];

    /** Columns with a database default that the application never fills itself. */
    private const DATABASE_STAMPED = [
        'company_employee_activities.created_at',
        'company_quotation_activities.created_at',
        'workflow_histories.created_at',
        'api_audit_logs.created_at',
    ];

    /** Columns whose name means different things on different tables, so they are listed by table. */
    private const STAMPED_COLUMNS = [
        'marketing_campaigns.scheduled_at',
        'marketing_automation_execution_steps.scheduled_at',
        'api_tokens.expires_at',
        'clinic_employee_invitations.expires_at',
        'clinic_owner_invitations.expires_at',
        'clinic_password_tokens.expires_at',
        'company_employee_invitations.expires_at',
        'deletion_requests.expires_at',
    ];

    /** Stamped columns that can hold a moment still to come, so a value after the cut-over is not proof of India time. */
    private const FUTURE_NAMES = [
        'expires_at', 'scheduled_at', 'next_run_at', 'due_at', 'ends_at', 'trial_ends_at', 'grace_ends_at',
        'starts_at', 'effective_from', 'effective_to', 'next_followup_at',
    ];

    /** Column names the application stamps itself, wherever they appear. */
    private const STAMPED_NAMES = [
        'created_at', 'updated_at', 'deleted_at',
        'accepted_at', 'accessed_at', 'activated_at', 'allergy_reviewed_at', 'applied_at', 'approved_at',
        'archived_at', 'assigned_at', 'blocked_at', 'calculated_at', 'called_at', 'called_time',
        'cancelled_at', 'captured_at', 'check_in_at', 'check_in_time', 'check_out_at', 'checked_in_at',
        'churn_risk_overridden_at', 'client_opened_at', 'client_rated_at', 'closed_at', 'collected_at',
        'completed_at', 'completed_time', 'computed_at', 'confirmed_at', 'consent_recorded_at',
        'customer_reminder_24h_at', 'customer_reminder_2h_at', 'deactivated_at', 'death_recorded_at',
        'decided_at', 'declined_at', 'delivered_at', 'done_at', 'draft_saved_at', 'email_verified_at',
        'ended_at', 'enrolled_at', 'executed_at', 'expired_at', 'extended_at', 'failed_at', 'finalised_at',
        'finalized_at', 'finished_at', 'first_responded_at', 'first_response_due_at', 'first_seen_at',
        'fitted_at', 'health_score_overridden_at', 'incentive_paid_at', 'interest_changed_at', 'issued_at',
        'last_activity_at', 'last_autosaved_at', 'last_checked_at', 'last_connected_at', 'last_inbound_at',
        'last_login', 'last_login_at', 'last_message_at', 'last_outbound_at', 'last_seen_at', 'last_used_at',
        'last_webhook_at', 'locked_at', 'logged_at', 'login_time', 'logout_time', 'lost_at', 'merged_at',
        'next_run_at', 'notes_updated_at', 'occurred_at', 'onboarding_completed_at', 'onboarding_started_at',
        'opened_at', 'original_created_at', 'own_requested_at', 'paid_at', 'paused_at', 'performed_at',
        'processed_at', 'profile_completed_at', 'proforma_issued_at', 'provisioned_at', 'published_at',
        'qualified_at', 'queued_at', 'read_at', 'received_at', 'recorded_at', 'rejected_at',
        'rep_notified_at', 'replied_at', 'reported_at', 'rescheduled_at', 'resolution_due_at', 'resolved_at',
        'resulted_at', 'retired_at', 'reversed_at', 'reviewed_at', 'revoked_at', 'scanned_at', 'searched_at',
        'sent_at', 'shared_at', 'signed_at', 'skipped_at', 'stage_entered_at', 'started_at',
        'status_changed_at', 'stopped_at', 'submitted_at', 'uploaded_at', 'used_at', 'verified_at', 'voided_at',
    ];

    public function __construct(private readonly SecurityAudit $audit) {}

    public static function ruleFor(string $table, string $column): string
    {
        $key = "{$table}.{$column}";

        return match (true) {
            in_array($key, self::ALREADY_INDIA, true) => self::KEEP,
            in_array($key, self::DATABASE_STAMPED, true) => self::DATABASE,
            in_array($key, self::MIXED_COLUMNS, true) => self::MIXED,
            in_array($key, self::STAMPED_COLUMNS, true), in_array($column, self::STAMPED_NAMES, true) => self::SHIFT,
            default => self::UNKNOWN,
        };
    }

    public function convertedAt(): ?CarbonImmutable
    {
        return SecurityAuditLog::query()->where('event', self::EVENT)->first()?->occurred_at?->toImmutable();
    }

    /**
     * The cut-over rule. Every value is read against one instant, `$cutover`: the moment, in
     * UTC, that code writing India time first saved to this database.
     *
     * - A value at or before the cut-over was written by the UTC code: it moves.
     * - A value after it, in a column the system stamps with "now", was written by the India
     *   code: it stays. A UTC stamp can never be later than the cut-over.
     * - A value after it in a column that can legitimately lie in the future (a due date, an
     *   expiry, a next run) on a row created before the cut-over is AMBIGUOUS. It may be a UTC
     *   value written for a future moment, or an India value written later. The data cannot say,
     *   so the run is blocked until the operator states which reading to take.
     * - Columns a person types, and columns written with the clinic clock, never move.
     *
     * @return list<array{table: string, column: string, rule: string, move: int, ambiguous: int, stay: int}>
     */
    public function plan(CarbonImmutable $cutover): array
    {
        $databaseClock = $this->databaseClockMinutes();
        $tables = $this->dateTimeColumns();
        $plan = [];

        foreach ($tables as $table => $columns) {
            foreach ($columns as $column) {
                $rule = self::ruleFor($table, $column);
                $values = DB::table($table)->whereNotNull($column)->count();
                [$shift, $ambiguous] = $this->conditions($table, $column, $rule, $cutover, $databaseClock, in_array('created_at', $columns, true));

                $move = $shift === null ? 0 : DB::table($table)->whereNotNull($column)->whereRaw($shift)->count();
                $unsure = $ambiguous === null ? 0 : DB::table($table)->whereNotNull($column)->whereRaw($ambiguous)->count();

                $plan[] = ['table' => $table, 'column' => $column, 'rule' => $rule, 'move' => $move, 'ambiguous' => $unsure, 'stay' => $values - $move - $unsure];
            }
        }

        return $plan;
    }

    /**
     * A few real values and what they would become, the largest movers first.
     *
     * @param  list<array{table: string, column: string, rule: string, move: int, ambiguous: int, stay: int}>  $plan
     * @return list<array{column: string, from: string, to: string}>
     */
    public function examples(array $plan, CarbonImmutable $cutover, int $limit = 5): array
    {
        $databaseClock = $this->databaseClockMinutes();
        $tables = $this->dateTimeColumns();
        $examples = [];

        foreach (collect($plan)->where('move', '>', 0)->sortByDesc('move')->take($limit) as $row) {
            [$shift] = $this->conditions($row['table'], $row['column'], $row['rule'], $cutover, $databaseClock, in_array('created_at', $tables[$row['table']], true));
            $value = DB::table($row['table'])->whereNotNull($row['column'])->whereRaw($shift)->orderByDesc($row['column'])->value($row['column']);

            if ($value !== null) {
                $examples[] = [
                    'column' => "{$row['table']}.{$row['column']}",
                    'from' => (string) $value,
                    'to' => CarbonImmutable::parse($value)->addMinutes(self::MINUTES)->format('Y-m-d H:i:s'),
                ];
            }
        }

        return $examples;
    }

    /**
     * Unique indexes that include a time column the run would move. Moving every value in
     * such a column by the same amount keeps equal values equal, but two rows that differed only
     * by the value they hold on either side of the cut-over could now collide.
     *
     * @param  list<array{table: string, column: string, rule: string, move: int, ambiguous: int, stay: int}>  $plan
     * @return list<string>
     */
    public function uniqueIndexesOnMovingColumns(array $plan): array
    {
        $moving = collect($plan)->filter(fn (array $row) => $row['move'] + $row['ambiguous'] > 0)
            ->map(fn (array $row) => "{$row['table']}.{$row['column']}")->all();
        $found = [];

        foreach (collect($plan)->pluck('table')->unique() as $table) {
            foreach (Schema::getIndexes($table) as $index) {
                if (! ($index['unique'] ?? false)) {
                    continue;
                }

                foreach ($index['columns'] as $column) {
                    if (in_array("{$table}.{$column}", $moving, true)) {
                        $found[] = "{$table}({$index['name']})";
                        break;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Move the values, all or nothing, and record that it was done.
     *
     * @param  'keep'|'shift'|null  $ambiguous  What to do with values the cut-over cannot classify. Null refuses to run if there are any.
     * @return array{columns: int, values: int, ambiguous: int}
     */
    public function apply(CarbonImmutable $cutover, ?string $ambiguous = null): array
    {
        return DB::transaction(function () use ($cutover, $ambiguous): array {
            if ($this->convertedAt()) {
                throw new RuntimeException('The stored times have already been converted.');
            }

            $plan = collect($this->plan($cutover));
            $unsure = (int) $plan->sum('ambiguous');

            if ($unsure > 0 && ! in_array($ambiguous, ['keep', 'shift'], true)) {
                throw new RuntimeException("{$unsure} values cannot be classified from the data. State --ambiguous=keep or --ambiguous=shift.");
            }

            $moving = $plan->filter(fn (array $row) => $row['move'] > 0 || ($ambiguous === 'shift' && $row['ambiguous'] > 0));
            $databaseClock = $this->databaseClockMinutes();
            $tables = $this->dateTimeColumns();

            foreach ($moving->pluck('table')->unique() as $table) {
                $assignments = [];
                $columns = $tables[$table];

                /*
                 * `created_at` is assigned last. MySQL applies the SET list left to right, so a
                 * later column that tests the row's creation time would otherwise see it already moved.
                 */
                usort($columns, fn (string $a, string $b) => ($a === 'created_at') <=> ($b === 'created_at'));

                foreach ($columns as $column) {
                    $rule = self::ruleFor($table, $column);
                    $wrapped = $this->wrap($column);
                    [$shift, $unclear] = $this->conditions($table, $column, $rule, $cutover, $databaseClock, in_array('created_at', $tables[$table], true));
                    $when = $shift === null ? null : ($ambiguous === 'shift' && $unclear !== null ? "({$shift}) or ({$unclear})" : $shift);

                    /*
                     * Every date-time column of the row is assigned, the unmoved ones to
                     * themselves: MySQL otherwise re-stamps an ON UPDATE CURRENT_TIMESTAMP column.
                     */
                    $assignments[$column] = DB::raw($when === null
                        ? ($ambiguous === 'shift' && $unclear !== null ? "case when {$unclear} then {$this->shifted($column)} else {$wrapped} end" : $wrapped)
                        : "case when {$when} then {$this->shifted($column)} else {$wrapped} end");
                }

                DB::table($table)->update($assignments);
            }

            $summary = [
                'columns' => $moving->count(),
                'values' => (int) $moving->sum(fn (array $row) => $row['move'] + ($ambiguous === 'shift' ? $row['ambiguous'] : 0)),
                'ambiguous' => $unsure,
            ];

            $this->audit->record(self::EVENT, context: $summary + ['minutes' => self::MINUTES, 'cutover_utc' => $cutover->format('Y-m-d H:i:s'), 'ambiguous_policy' => $ambiguous]);

            // The audit writer swallows its own failures, and without this entry a second run would move everything again.
            if (! $this->convertedAt()) {
                throw new RuntimeException('The conversion could not be recorded, so nothing was changed.');
            }

            return $summary;
        });
    }

    /**
     * The two SQL conditions for one column: which values move, and which cannot be classified.
     * Null means none. Values are matched against the cut-over written as UTC digits.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function conditions(string $table, string $column, string $rule, CarbonImmutable $cutover, int $databaseClock, bool $hasCreated): array
    {
        $wrapped = $this->wrap($column);
        $at = $cutover->setTimezone('UTC')->format('Y-m-d H:i:s');
        $before = "{$wrapped} <= '{$at}'";
        $after = "{$wrapped} > '{$at}'";
        $born = $this->wrap('created_at')." <= '{$at}'";
        $mayLieAhead = $rule === self::MIXED
            || in_array($column, self::FUTURE_NAMES, true)
            || str_ends_with($column, '_due_at')
            || str_ends_with($column, '_ends_at');

        $unclear = $mayLieAhead && $hasCreated && $column !== 'created_at' ? "{$after} and {$born}" : null;

        return match (true) {
            $rule === self::SHIFT => [$before, $unclear],
            $rule === self::MIXED => [$this->stampedBySystem($column)." and {$before}", $unclear === null ? null : $this->stampedBySystem($column)." and {$unclear}"],
            $rule === self::DATABASE && $databaseClock === 0 => [$before, null],
            default => [null, null],
        };
    }

    /** How far the database's own clock is ahead of UTC, in minutes. */
    public function databaseClockMinutes(): int
    {
        if ($this->driver() === 'sqlite') {
            return 0;
        }

        return (int) DB::selectOne('select timestampdiff(minute, utc_timestamp(), now()) as minutes')->minutes;
    }

    /** @return array<string, list<string>> */
    private function dateTimeColumns(): array
    {
        $tables = [];

        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
            $columns = collect(Schema::getColumns($table['name']))
                ->filter(fn (array $column) => in_array($column['type_name'], ['datetime', 'timestamp'], true))
                ->pluck('name')->values()->all();

            if ($columns !== []) {
                $tables[$table['name']] = $columns;
            }
        }

        ksort($tables);

        return $tables;
    }

    /**
     * A mixed column: a clock reading has seconds, while a date and time typed into a form
     * is a whole minute and a day boundary is 23:59:59.
     */
    private function stampedBySystem(string $column): string
    {
        $wrapped = $this->wrap($column);

        return $this->driver() === 'sqlite'
            ? "(strftime('%S', {$wrapped}) <> '00' and time({$wrapped}) <> '23:59:59')"
            : "(second({$wrapped}) <> 0 and time({$wrapped}) <> '23:59:59')";
    }

    private function shifted(string $column): string
    {
        $wrapped = $this->wrap($column);
        $minutes = self::MINUTES;

        return $this->driver() === 'sqlite'
            ? "datetime({$wrapped}, '+{$minutes} minutes')"
            : "date_add({$wrapped}, interval {$minutes} minute)";
    }

    private function wrap(string $column): string
    {
        return DB::connection()->getQueryGrammar()->wrap($column);
    }

    private function driver(): string
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException("Converting stored times is not supported on a {$driver} database.");
        }

        return $driver;
    }
}
