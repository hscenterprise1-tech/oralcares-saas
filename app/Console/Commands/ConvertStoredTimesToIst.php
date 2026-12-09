<?php

namespace App\Console\Commands;

use App\Support\StoredTimeConversion;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Run once on a server that saved data while the application was on UTC, and then, for a
 * while, on India time. The cut-over is the instant in UTC that the first India-time build
 * saved anything to this database; it is never guessed.
 *
 *   php artisan data:convert-times-to-ist --cutover="2026-12-05 12:29:00"          # report only
 *   php artisan down
 *   php artisan data:convert-times-to-ist --cutover=... --backup=PATH --apply       # changes it
 *   php artisan up
 *
 * Restore plan: the dump named by --backup. A conversion is not reversed by subtracting the
 * hours again, because the rows it left alone and the rows it moved cannot be told apart afterwards.
 */
class ConvertStoredTimesToIst extends Command
{
    protected $signature = 'data:convert-times-to-ist
        {--cutover= : UTC date and time the first India-time build saved to this database, e.g. "2026-12-05 12:29:00"}
        {--ambiguous= : For values the data cannot classify: keep or shift. Required to apply when there are any}
        {--backup= : Path of a database dump taken in the last 24 hours. Required to apply}
        {--apply : Change the data. Without this nothing is written}';

    protected $description = 'Move date-times saved in UTC to India time, once, around a stated cut-over';

    public function handle(StoredTimeConversion $conversion): int
    {
        $apply = (bool) $this->option('apply');

        if (config('app.timezone') !== StoredTimeConversion::TIMEZONE) {
            $this->error('The application time zone is '.config('app.timezone').'. Set it to '.StoredTimeConversion::TIMEZONE.' first.');

            return self::FAILURE;
        }

        if ($convertedAt = $conversion->convertedAt()) {
            $this->info("The stored times were already converted on {$convertedAt->format('d M Y, h:i A')}. Nothing to do.");

            return $apply ? self::FAILURE : self::SUCCESS;
        }

        $cutover = $this->cutover();

        if ($cutover === null) {
            return self::FAILURE;
        }

        $plan = $conversion->plan($cutover);
        $this->show($plan, $conversion->databaseClockMinutes());
        $this->line('Cut-over read as '.$cutover->format('Y-m-d H:i:s').' UTC. Values at or before it are treated as UTC and move; later ones in system-stamped columns were written in India time and stay.');

        foreach ($conversion->examples($plan, $cutover) as $example) {
            $this->line("  e.g. {$example['column']}: {$example['from']} becomes {$example['to']}");
        }

        if ($indexes = $conversion->uniqueIndexesOnMovingColumns($plan)) {
            $this->warn('Unique indexes that include a time column that moves (check for collisions): '.implode(', ', $indexes));
        }

        $unsure = (int) collect($plan)->sum('ambiguous');

        if ($unsure > 0) {
            $this->warn("{$unsure} values are in columns that can hold a future moment, on rows created before the cut-over. The data cannot say whether they are UTC or India time. Review them, then choose --ambiguous=keep or --ambiguous=shift.");
        }

        if (! $apply) {
            $this->warn('Dry run: nothing was changed. Take a database backup, run `php artisan down`, then add --backup=PATH --apply.');

            return self::SUCCESS;
        }

        $ambiguous = $this->option('ambiguous') ?: null;

        if ($ambiguous !== null && ! in_array($ambiguous, ['keep', 'shift'], true)) {
            $this->error('--ambiguous must be keep or shift.');

            return self::FAILURE;
        }

        if ($unsure > 0 && $ambiguous === null) {
            $this->error('Refusing to apply: choose --ambiguous=keep or --ambiguous=shift for the values listed above.');

            return self::FAILURE;
        }

        if (! $this->backupIsUsable()) {
            return self::FAILURE;
        }

        if (! $this->laravel->isDownForMaintenance()) {
            $this->error('Run `php artisan down` first, so nothing is saved while the times are being moved.');

            return self::FAILURE;
        }

        try {
            $summary = $conversion->apply($cutover, $ambiguous);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Moved {$summary['values']} values in {$summary['columns']} columns by 5 hours 30 minutes.");

        return $this->call('security:verify-audit-chain');
    }

    private function cutover(): ?CarbonImmutable
    {
        $given = (string) $this->option('cutover');

        if ($given === '') {
            $this->error('State the cut-over with --cutover="YYYY-MM-DD HH:MM:SS" (UTC): the moment the first India-time build saved anything to this database. It is not guessed.');

            return null;
        }

        try {
            $cutover = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $given, 'UTC');
        } catch (Throwable) {
            $cutover = null;
        }

        if (! $cutover || $cutover->format('Y-m-d H:i:s') !== $given) {
            $this->error('The cut-over must look like 2026-12-05 12:29:00 (UTC).');

            return null;
        }

        if ($cutover->isFuture()) {
            $this->error('The cut-over is in the future.');

            return null;
        }

        return $cutover;
    }

    /** A real, recent, finished dump: the restore point for a change that cannot be undone by arithmetic. */
    private function backupIsUsable(): bool
    {
        $path = (string) $this->option('backup');

        if ($path === '' || ! File::isFile($path) || File::size($path) < 1024) {
            $this->error('Give --backup=PATH to a database dump taken before this run.');

            return false;
        }

        if (File::lastModified($path) < now()->subDay()->getTimestamp()) {
            $this->error('That backup is more than 24 hours old. Take a fresh one.');

            return false;
        }

        $handle = fopen($path, 'rb');
        fseek($handle, -512, SEEK_END);
        $tail = (string) fread($handle, 512);
        fclose($handle);

        if (! str_contains($tail, 'Dump completed')) {
            $this->error('That backup does not end with "Dump completed", so it may be cut short.');

            return false;
        }

        return true;
    }

    /**
     * @param  list<array{table: string, column: string, rule: string, move: int, ambiguous: int, stay: int}>  $plan
     */
    private function show(array $plan, int $databaseClock): void
    {
        $filled = collect($plan)->filter(fn (array $row) => $row['move'] + $row['ambiguous'] + $row['stay'] > 0);

        $this->table(
            ['Column', 'How it was saved', 'Will move', 'Unclear', 'Will stay'],
            $filled->map(fn (array $row) => [
                "{$row['table']}.{$row['column']}",
                match ($row['rule']) {
                    StoredTimeConversion::SHIFT => 'UTC before the cut-over',
                    StoredTimeConversion::MIXED => 'mixed: clock readings move, typed times stay',
                    StoredTimeConversion::KEEP => 'already India time',
                    StoredTimeConversion::DATABASE => "database clock (UTC+{$databaseClock} min)",
                    default => 'NOT RECOGNISED: left alone',
                },
                $row['move'],
                $row['ambiguous'],
                $row['stay'],
            ])->all(),
        );

        $this->line("Total: {$filled->sum('move')} values to move, {$filled->sum('ambiguous')} unclear, {$filled->sum('stay')} to leave as they are.");

        $unknown = collect($plan)->where('rule', StoredTimeConversion::UNKNOWN)->map(fn (array $row) => "{$row['table']}.{$row['column']}");

        if ($unknown->isNotEmpty()) {
            $this->warn('Not recognised, so left alone: '.$unknown->implode(', '));
        }
    }
}
