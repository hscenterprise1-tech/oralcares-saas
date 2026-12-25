<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\CommandCenter\CommandCenterService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Counts the whole-book figures of one Command Center set, in a worker.
 *
 * The page never counts the customer book itself: at 100,000 customers a count takes tens of seconds, so
 * it is asked for here and shown when it lands. One job exists per set at a time (the set is the viewer's
 * period, effective customer scope and visible blocks), the count runs under that set's lock, and a job
 * that finds a newer count than its own request closes without counting. It carries identifiers only —
 * never figures — and a failure is reported to the log and shown to the person as a retryable state.
 */
class RefreshCommandCenterFigures implements ShouldQueue
{
    use Queueable;

    /** A second attempt is enough for a dropped connection; a count that fails twice is a fault for a person to see. */
    public int $tries = 2;

    /** Above a count at 100,000 customers on modest hardware, below the queue's `retry_after` so no second worker takes it. */
    public int $timeout = 300;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [30];

    public function __construct(
        public int $userId,
        public string $period,
        public string $cacheKey,
        public int $requestedAt,
    ) {
        $connection = config('command_center.queue_connection');

        if (is_string($connection) && $connection !== '') {
            $this->onConnection($connection);
        }

        $this->onQueue((string) (config('command_center.queue') ?: config('queue.queues.reports')));
    }

    public function handle(CommandCenterService $center): void
    {
        $center->refresh($this->userId, $this->period, $this->cacheKey, $this->requestedAt);
    }

    public function failed(Throwable $e): void
    {
        app(CommandCenterService::class)->refreshFailed($this->cacheKey, $e);
    }
}
