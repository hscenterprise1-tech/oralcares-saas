<?php

namespace App\Services\Reception;

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicQueue;
use App\Models\ClinicQueueItem;
use App\QueueItemStatus;
use App\Services\ClinicContext;
use App\Support\ClinicClock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * The waiting-room screen of a branch: which token is going in now and which
 * come next. It is opened on a TV with no login, through a signed link, so it
 * carries token numbers and doctors' names and nothing about any patient.
 */
class QueueScreen
{
    /** How many waiting tokens the screen lists. */
    private const NEXT = 8;

    private const GOING_IN = [QueueItemStatus::Calling, QueueItemStatus::Called, QueueItemStatus::Recalled];

    public function __construct(
        protected ClinicContext $clinicContext,
    ) {}

    /** The branch's screen link. It does not expire; it only ever shows token numbers. */
    public function url(Branch $branch): string
    {
        return url(URL::signedRoute('public.queue-screen', ['branch' => $branch->id], absolute: false));
    }

    /**
     * @return array{now: list<array{token: int, doctor: string|null, called: bool, at: int|null, floor: string|null}>, next: list<array{token: int, doctor: string|null}>, waiting: int}
     */
    public function today(Clinic $clinic, Branch $branch): array
    {
        return $this->clinicContext->runForClinic($clinic, $branch, function () use ($clinic, $branch) {
            $now = ClinicClock::now();
            $queueIds = ClinicQueue::query()->withoutGlobalScopes()
                ->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->whereOnDate('queue_date', $now)->pluck('id');

            $items = ClinicQueueItem::query()->whereIn('clinic_queue_id', $queueIds)
                ->whereIn('status', [QueueItemStatus::Waiting, QueueItemStatus::InConsultation, ...self::GOING_IN])
                ->with(['doctor', 'appointment'])
                ->get();

            $waiting = QueueBoard::order($items->where('status', QueueItemStatus::Waiting), $now);
            // Whoever was just called leads, so a patient looking up sees their own number first.
            $seeing = $items->where('status', '!=', QueueItemStatus::Waiting)
                ->sortByDesc(fn (ClinicQueueItem $item) => [in_array($item->status, self::GOING_IN, true), $item->called_at?->getTimestamp() ?? 0]);

            return [
                'now' => $seeing->map(fn (ClinicQueueItem $item) => [
                    'token' => (int) $item->position,
                    'doctor' => $item->doctor?->name,
                    'called' => in_array($item->status, self::GOING_IN, true),
                    // Changes on every call, so the screen rings again when someone is called a second time.
                    'at' => $item->called_at?->getTimestamp(),
                    'floor' => $item->current_floor,
                ])->values()->all(),
                'next' => $this->tokens($waiting->take(self::NEXT)),
                'waiting' => $waiting->count(),
            ];
        });
    }

    /**
     * @param  Collection<int, ClinicQueueItem>  $items
     * @return list<array{token: int, doctor: string|null}>
     */
    private function tokens(Collection $items): array
    {
        return $items->map(fn (ClinicQueueItem $item) => ['token' => (int) $item->position, 'doctor' => $item->doctor?->name])->values()->all();
    }
}
