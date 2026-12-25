<?php

namespace App\Services\Company;

use App\Models\CompanyHoliday;
use App\Models\CompanyLeaveType;
use App\Models\CompanySupportSlaTarget;
use App\Models\SecurityAuditLog;
use App\Services\People\PeopleAutomation;
use App\Services\Security\SecurityAudit;

/**
 * What a new company would otherwise have to type on day one.
 *
 * Leave types, support response targets and the fixed national holidays start empty, and each was filled by hand. This
 * fills each of them once, with the usual figures, and never again: a company that later deletes them on purpose is not
 * given them back. "Once" is the audit entry written the first time, so the record of who got what is the same record
 * that stops it repeating. Anything the company has already set up itself is left exactly as it is.
 */
class FirstDayDefaults
{
    /** Fixed-date national holidays; the ones that move each year are for the company to add. */
    public const HOLIDAYS = [
        ['01-26', 'Republic Day'],
        ['08-15', 'Independence Day'],
        ['10-02', 'Gandhi Jayanti'],
        ['12-25', 'Christmas'],
    ];

    /** Minutes to a first reply and to a fix, by priority. */
    public const SUPPORT_TARGETS = [
        'urgent' => [30, 240],
        'high' => [120, 480],
        'normal' => [480, 2880],
        'low' => [1440, 7200],
    ];

    public function __construct(protected SecurityAudit $audit) {}

    /**
     * @return array{leave_types: int, support_targets: int, holidays: int}
     */
    public function apply(): array
    {
        return [
            'leave_types' => $this->once('leave_types', fn () => $this->leaveTypes()),
            'support_targets' => $this->once('support_targets', fn () => $this->supportTargets()),
            'holidays' => $this->once('holidays', fn () => $this->holidays()),
        ];
    }

    protected function once(string $kind, callable $fill): int
    {
        $event = 'company.defaults_applied.'.$kind;

        if (SecurityAuditLog::query()->where('event', $event)->exists()) {
            return 0;
        }

        $added = $fill();

        /* Recorded even when nothing was needed, so a company that set it up itself is never filled in later. */
        $this->audit->record($event, null, ['added' => $added], ['actor_user_id' => null]);

        return $added;
    }

    protected function leaveTypes(): int
    {
        if (CompanyLeaveType::query()->exists()) {
            return 0;
        }

        foreach ([['casual', 'Casual leave', 12], ['sick', 'Sick leave', 12], ['earned', 'Earned leave', 15]] as $position => [$code, $name, $days]) {
            CompanyLeaveType::create(['code' => $code, 'name' => $name, 'days_per_year' => $days, 'is_paid' => true, 'requires_approval' => true, 'allows_half_day' => true, 'is_active' => true, 'sort_order' => $position]);
        }

        app(PeopleAutomation::class)->grantYearlyLeave();

        return 3;
    }

    protected function supportTargets(): int
    {
        if (CompanySupportSlaTarget::query()->exists()) {
            return 0;
        }

        foreach (self::SUPPORT_TARGETS as $priority => [$first, $fix]) {
            CompanySupportSlaTarget::create(['priority' => $priority, 'first_response_minutes' => $first, 'resolution_minutes' => $fix]);
        }

        return count(self::SUPPORT_TARGETS);
    }

    protected function holidays(): int
    {
        if (CompanyHoliday::query()->exists()) {
            return 0;
        }

        $year = now()->year;

        foreach (self::HOLIDAYS as [$day, $name]) {
            CompanyHoliday::create(['holiday_date' => "{$year}-{$day}", 'name' => $name, 'is_optional' => false]);
        }

        return count(self::HOLIDAYS);
    }
}
