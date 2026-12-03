<?php

namespace App\Http\Controllers\Company\Calendar;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Services\Calendar\CompanyCalendarService;
use App\Support\CrmScope;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company calendar: everything the company has put a date on, on one page,
 * as a day, a week or a month.
 *
 * Open to everyone in the company portal; each person sees only what their own
 * permissions already let them read, and the owner sees all of it. Nothing is
 * stored here — adding a task or a holiday posts to the page that owns it.
 */
class CalendarController extends Controller
{
    /** The first is the one the page opens on. */
    private const VIEWS = ['day', 'week', 'month'];

    public function __construct(protected CompanyCalendarService $calendar) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : self::VIEWS[0];

        try {
            $anchor = CarbonImmutable::parse((string) $request->query('date', 'today'));
        } catch (\Throwable) {
            $anchor = CarbonImmutable::today();
        }

        $anchor = $anchor->startOfDay();

        /* A single day still loads its week, for the strip of days above it. */
        [$from, $to] = $view === 'month'
            ? [$anchor->startOfMonth()->startOfWeek(), $anchor->endOfMonth()->endOfWeek()]
            : [$anchor->startOfWeek(), $anchor->endOfWeek()];

        $result = $this->calendar->events($user, $from, $to, everything: true);
        $mayAddTask = Gate::allows('create', Task::class);

        return Inertia::render('Company/Calendar/Index', [
            'view' => $view,
            'date' => $anchor->toDateString(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => CarbonImmutable::today()->toDateString(),
            'events' => $result['events'],
            'truncated' => $result['truncated'],
            'kinds' => $this->calendar->kinds($user),
            'weeklyOff' => $this->calendar->weeklyOff(),
            'me' => $user->id,
            'assignees' => $mayAddTask ? $this->assignees($user) : [],
            'can' => [
                'addTask' => $mayAddTask,
                'addHoliday' => Gate::allows('manage-attendance') && Gate::allows('view-attendance'),
            ],
            'outlook' => fn () => $this->calendar->outlook($user),
        ]);
    }

    /**
     * Who a new task may be given to: a manager's own organisation, otherwise
     * only the person adding it.
     *
     * @return list<array{id: int, name: string}>
     */
    private function assignees(User $user): array
    {
        $ids = CrmScope::isManager($user) ? CrmScope::organizationUserIds($user) : [];

        return User::query()
            ->whereIn('id', [...$ids, $user->id])
            ->whereIn('user_type', [UserType::MasterAdmin->value, UserType::CompanyUser->value])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $person) => ['id' => $person->id, 'name' => $person->name])
            ->all();
    }
}
