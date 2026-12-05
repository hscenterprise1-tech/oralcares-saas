<?php

namespace App\Jobs;

use App\Models\CompanyCandidate;
use App\Models\CompanyEmployeeDocument;
use App\Services\People\WorkplaceNotifier;
use App\Shared\Notification\Enums\NotificationCategory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * HR's morning reminders. Run once a day: a paper is mentioned thirty days
 * before it runs out, again a week before, and on the day, so nothing is
 * repeated daily.
 */
class SendHrRemindersJob implements ShouldQueue
{
    use Queueable;

    private const DOCUMENT_NOTICE_DAYS = [30, 7, 0];

    public function handle(WorkplaceNotifier $notifier): void
    {
        $recipients = $notifier->holders('manage-employees');
        $today = now('Asia/Kolkata')->startOfDay();

        foreach (self::DOCUMENT_NOTICE_DAYS as $days) {
            CompanyEmployeeDocument::with('employee.user')
                ->whereDate('expires_on', $today->copy()->addDays($days)->toDateString())
                ->get()
                ->each(fn (CompanyEmployeeDocument $document) => $notifier->send(
                    $recipients,
                    $days === 0 ? 'A staff document expires today' : "A staff document expires in {$days} days",
                    "{$document->title} of ".($document->employee?->user?->name ?? 'an employee').'.',
                    route('company.people.employees.show', $document->employee_id),
                    NotificationCategory::REMINDER,
                ));
        }

        CompanyCandidate::with('opening')
            ->whereDate('next_step_on', $today->toDateString())
            ->whereNotIn('stage', ['hired', 'rejected'])
            ->get()
            ->each(fn (CompanyCandidate $candidate) => $notifier->send(
                $recipients,
                'Candidate follow-up today',
                "{$candidate->name} for {$candidate->opening->title}.",
                route('company.people.hiring.index'),
                NotificationCategory::REMINDER,
            ));
    }
}
