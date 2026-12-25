<?php

namespace App\Services\People;

use App\EmploymentStatus;
use App\Models\CompanyEmployee;
use App\Models\CompanyLeaveRequest;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Services\NotificationEngineService;
use App\UserType;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Throwable;

/**
 * In-app notices about the company's own people: what is waiting for somebody,
 * and what was decided about somebody.
 */
class WorkplaceNotifier
{
    public function __construct(private readonly NotificationEngineService $engine) {}

    /**
     * @param  User|Collection<int, User>|null  $recipients
     */
    public function send(User|Collection|null $recipients, string $title, string $message, string $url, NotificationCategory $category = NotificationCategory::INFORMATION): void
    {
        $recipients = $recipients instanceof User ? collect([$recipients]) : ($recipients ?? collect());

        $notice = new SendNotificationDTO(
            title: $title,
            message: $message,
            category: $category,
            actions: [new NotificationActionDTO('Open', $url)],
        );

        /*
         * One at a time: the engine takes a single user or an Eloquent
         * collection, and one person's failure must not stop the others. A
         * notice that cannot be delivered never undoes the thing it is about.
         */
        foreach ($recipients as $recipient) {
            try {
                $this->engine->send($recipient, $notice);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** The person's own manager decides; with none on record, whoever approves leave. */
    public function leaveToDecide(CompanyLeaveRequest $leave, User $actor): void
    {
        $employee = $leave->employee;
        $manager = $employee->manager?->user;

        $this->send(
            $manager && $manager->id !== $actor->id ? $manager : $this->holders('approve-leave', $actor->id),
            'Leave request to decide',
            ($employee->user?->name ?? $employee->employee_code).': '.$leave->start_date->format('d M').' to '.$leave->end_date->format('d M').'.',
            route('company.people.leave.index'),
            NotificationCategory::APPROVAL,
        );
    }

    /**
     * Everybody who may do something: the permission holders on staff, and the
     * company's own administrator.
     *
     * @return Collection<int, User>
     */
    public function holders(string $permission, ?int $except = null): Collection
    {
        setPermissionsTeamId(CompanyRoleService::TEAM);

        return $this->candidates()
            ->filter(fn (User $user) => $user->id !== $except && $user->can($permission))
            ->values();
    }

    /**
     * Whether anybody at all holds the permission — the same answer as `! holders()->isEmpty()`, which stops at the
     * first holder instead of working through everyone.
     */
    public function hasHolder(string $permission, ?int $except = null): bool
    {
        setPermissionsTeamId(CompanyRoleService::TEAM);

        return $this->candidates()->contains(fn (User $user) => $user->id !== $except && $user->can($permission));
    }

    /**
     * Everyone who might hold a permission, with their roles and permissions already read.
     *
     * `can()` works from the person's own roles and permissions. Left to load them itself it asks the database twice for
     * every person on staff, which is what made a page that only needed to know whether somebody could approve cost
     * hundreds of queries; here it is three in all, however many people there are.
     *
     * @return Collection<int, User>
     */
    private function candidates(): Collection
    {
        $people = $this->staff()
            ->merge(User::where('user_type', UserType::MasterAdmin->value)->get())
            ->unique('id')
            ->values();

        EloquentCollection::make($people)->load(['roles.permissions', 'permissions']);

        return $people;
    }

    /** @return Collection<int, User> */
    public function staff(): Collection
    {
        return CompanyEmployee::with('user')
            ->where('employment_status', EmploymentStatus::Active->value)
            ->get()
            ->pluck('user')
            ->filter()
            ->values();
    }
}
