<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Proof that the scheduler is running.
 *
 * Laravel keeps no record of whether `schedule:run` is being called, so "the
 * scheduler is healthy" cannot be read from anywhere. This writes the one fact
 * that can be known — the last minute it ran — from a task scheduled every
 * minute, and the System Health block reads it back.
 *
 * Until the first beat has been recorded the block says so ("no heartbeat yet")
 * rather than reporting the scheduler healthy or failed: not having heard from
 * it is a different thing from having heard it is down.
 */
final class SchedulerHeartbeat
{
    public const CACHE_KEY = 'command-center:scheduler-heartbeat';

    /** One missed run is noise; this many minutes of silence is a stopped scheduler. */
    public const STALE_AFTER_MINUTES = 5;

    public static function beat(): void
    {
        try {
            Cache::put(self::CACHE_KEY, now()->toIso8601String(), now()->addDay());
        } catch (Throwable) {
            /* A cache that cannot be written must not fail the scheduler it is measuring. */
        }
    }

    public static function lastBeat(): ?CarbonImmutable
    {
        try {
            $value = Cache::get(self::CACHE_KEY);
        } catch (Throwable) {
            return null;
        }

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }
}
