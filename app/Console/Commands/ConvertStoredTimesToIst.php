<?php

namespace App\Console\Commands;

use App\Support\StoredTimeConversion;
use Illuminate\Console\Command;

/**
 * Run once on a server that saved data while the application was on UTC:
 *
 *   php artisan down
 *   (take a database backup, deploy the code, php artisan migrate --force)
 *   php artisan data:convert-times-to-ist            # shows what would change
 *   php artisan data:convert-times-to-ist --apply    # changes it
 *   php artisan up
 */
class ConvertStoredTimesToIst extends Command
{
    protected $signature = 'data:convert-times-to-ist {--apply : Change the data. Without this nothing is written}';

    protected $description = 'Move date-times saved in UTC to India time, once';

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

        $this->show($conversion->plan(), $conversion->databaseClockMinutes());

        if ($ahead = $conversion->tablesAlreadyOnIndiaTime()) {
            $this->error('Some rows were already saved in India time, so converting would move them twice. Tables: '.implode(', ', $ahead));

            return self::FAILURE;
        }

        if (! $apply) {
            $this->warn('Dry run: nothing was changed. Take a database backup, run `php artisan down`, then add --apply.');

            return self::SUCCESS;
        }

        if (! $this->laravel->isDownForMaintenance()) {
            $this->error('Run `php artisan down` first, so nothing is saved while the times are being moved.');

            return self::FAILURE;
        }

        $summary = $conversion->apply();
        $this->info("Moved {$summary['values']} values in {$summary['columns']} columns by 5 hours 30 minutes.");

        return $this->call('security:verify-audit-chain');
    }

    /**
     * @param  list<array{table: string, column: string, rule: string, move: int, stay: int}>  $plan
     */
    private function show(array $plan, int $databaseClock): void
    {
        $filled = collect($plan)->filter(fn (array $row) => $row['move'] + $row['stay'] > 0);

        $this->table(
            ['Column', 'How it was saved', 'Will move', 'Will stay'],
            $filled->map(fn (array $row) => [
                "{$row['table']}.{$row['column']}",
                match ($row['rule']) {
                    StoredTimeConversion::SHIFT => 'UTC',
                    StoredTimeConversion::MIXED => 'mixed: clock readings move, typed times stay',
                    StoredTimeConversion::KEEP => 'already India time',
                    StoredTimeConversion::DATABASE => "database clock (UTC+{$databaseClock} min)",
                    default => 'NOT RECOGNISED: left alone',
                },
                $row['move'],
                $row['stay'],
            ])->all(),
        );

        $this->line("Total: {$filled->sum('move')} values to move, {$filled->sum('stay')} to leave as they are.");

        $unknown = collect($plan)->where('rule', StoredTimeConversion::UNKNOWN)->map(fn (array $row) => "{$row['table']}.{$row['column']}");

        if ($unknown->isNotEmpty()) {
            $this->warn('Not recognised, so left alone: '.$unknown->implode(', '));
        }
    }
}
