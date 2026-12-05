<?php

namespace App\Http\Middleware;

use App\Services\People\AutoAttendance;
use App\Support\PeopleScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a staff member's own page visits into their attendance: the first one of
 * a working day checks them in, later ones record that they are still here.
 */
class RecordDailyCheckIn
{
    private const SESSION_KEY = 'attendance.auto';

    /** Minutes between "still here" writes. */
    private const SEEN_EVERY = 5;

    public function __construct(private AutoAttendance $attendance) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isPageVisit($request)) {
            $this->record($request);
        }

        return $next($request);
    }

    /** A person opening a page: not a background fetch and not a hover prefetch. */
    private function isPageVisit(Request $request): bool
    {
        return $request->isMethod('GET')
            && $request->user() !== null
            && $request->header('Purpose') !== 'prefetch'
            && ($request->header('X-Inertia') !== null || ! $request->expectsJson());
    }

    private function record(Request $request): void
    {
        /* Kept in the session so ordinary browsing costs no queries. */
        $state = $request->session()->get(self::SESSION_KEY);
        $day = $request->user()->getKey().':'.now()->toDateString();
        $known = ($state['day'] ?? null) === $day;

        if ($known && (! $state['staff'] || now()->timestamp - $state['seen'] < self::SEEN_EVERY * 60)) {
            return;
        }

        $employee = PeopleScope::employeeFor($request->user());

        if ($employee && $known) {
            $this->attendance->seen($employee);
        } elseif ($employee) {
            $result = $this->attendance->arrive($employee);

            if (! $result['settled']) {
                return;
            }

            if ($result['record']) {
                $at = $result['record']->check_in_at->setTimezone($employee->resolvedTimezone())->format('g:i A');
                $request->session()->now('success', "Checked in at {$at}.");
            }
        }

        $request->session()->put(self::SESSION_KEY, ['day' => $day, 'staff' => $employee !== null, 'seen' => now()->timestamp]);
    }
}
