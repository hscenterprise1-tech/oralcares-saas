<?php

namespace App\Http\Controllers\Company\Calendar;

use App\Http\Controllers\Controller;
use App\Services\Calendar\CompanyCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company calendar: demos, tasks, follow-ups, trial endings and renewals on
 * one page, as a month, a week or a day.
 *
 * Read-only. Every item links to the page that owns it, so nothing is edited
 * here and nothing can disagree with the record it points at.
 */
class CalendarController extends Controller
{
    public function __construct(protected CompanyCalendarService $calendar) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view-tasks');

        $view = in_array($request->query('view'), ['month', 'week', 'day'], true) ? $request->query('view') : 'month';

        try {
            $anchor = CarbonImmutable::parse((string) $request->query('date', 'today'));
        } catch (\Throwable) {
            $anchor = CarbonImmutable::today();
        }

        $anchor = $anchor->startOfDay();

        [$from, $to] = match ($view) {
            'day' => [$anchor->startOfDay(), $anchor->endOfDay()],
            'week' => [$anchor->startOfWeek(), $anchor->endOfWeek()],
            default => [$anchor->startOfMonth()->startOfWeek(), $anchor->endOfMonth()->endOfWeek()],
        };

        $result = $this->calendar->events($request->user(), $from, $to);

        return Inertia::render('Company/Calendar/Index', [
            'view' => $view,
            'date' => $anchor->toDateString(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => CarbonImmutable::today()->toDateString(),
            'events' => $result['events'],
            'truncated' => $result['truncated'],
        ]);
    }
}
