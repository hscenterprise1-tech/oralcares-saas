<?php

declare(strict_types=1);

namespace App\Services\Dashboard\RoleHome;

use App\Models\User;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Shared\Notification\Models\EnterpriseNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * The reader's own notifications for a role home: unread count, priority, read state and where each one leads.
 *
 * Read through the model the bell and the inbox read, for the signed-in person only (`notifiable` is always them, there
 * is no way to ask for anyone else's). A notification is listed only when the page it leads to is one this person may
 * open: the destination is matched to a route and that route's `can:` gates are asked of them, so a notice that was
 * addressed to them for a role they no longer hold is not shown as a link into a page that would refuse them. A link that
 * leaves this site is never followed. Clinic notifications (they carry a clinic) are not Company notifications and are
 * left out.
 */
class HomeNotifications
{
    /** How many of the newest notifications are looked through to build the list and the count. */
    public const WINDOW = 200;

    /** Rows in the list: a glance, the inbox has the rest. */
    public const LIST = 6;

    private const RANK = ['emergency' => 5, 'critical' => 4, 'high' => 3, 'medium' => 2, 'normal' => 1, 'low' => 0];

    /**
     * @return array{unread: int, items: list<array<string, mixed>>, href: string, more: bool}
     */
    public function forUser(User $user): array
    {
        $rows = EnterpriseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->whereNull('archived_at')
            ->whereNull('clinic_id')
            ->latest()
            ->limit(self::WINDOW)
            ->get();

        $visible = $rows
            ->map(fn (EnterpriseNotification $row) => [$row, $this->destination($user, $row)])
            ->filter(fn (array $pair) => $pair[1] !== false)
            ->values();

        $items = $visible
            ->sortBy([
                fn (array $a, array $b) => ($a[0]->read_at === null ? 0 : 1) <=> ($b[0]->read_at === null ? 0 : 1),
                fn (array $a, array $b) => $this->rank($b[0]) <=> $this->rank($a[0]),
                fn (array $a, array $b) => $b[0]->created_at <=> $a[0]->created_at,
            ])
            ->take(self::LIST)
            ->map(fn (array $pair) => $this->row($pair[0], $pair[1]))
            ->values()
            ->all();

        return [
            'unread' => $visible->filter(fn (array $pair) => $pair[0]->read_at === null)->count(),
            'items' => $items,
            'href' => route('notifications.index'),
            'more' => $rows->count() >= self::WINDOW,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(EnterpriseNotification $row, ?string $href): array
    {
        $priority = $row->priority instanceof NotificationPriority ? $row->priority->value : (string) $row->priority;
        $data = is_array($row->data) ? $row->data : [];

        return [
            'id' => (string) $row->id,
            'title' => (string) ($row->title ?: ($data['title'] ?? 'Notification')),
            'message' => isset($data['message']) ? (string) $data['message'] : null,
            'priority' => $priority,
            'urgent' => in_array($priority, ['high', 'critical', 'emergency'], true),
            'category' => $row->category instanceof \BackedEnum ? $row->category->value : (string) $row->category,
            'read' => $row->read_at !== null,
            'at' => $row->created_at?->toIso8601String(),
            'href' => $href,
        ];
    }

    private function rank(EnterpriseNotification $row): int
    {
        $priority = $row->priority instanceof NotificationPriority ? $row->priority->value : (string) $row->priority;

        return self::RANK[$priority] ?? 1;
    }

    /**
     * Where the notification leads for this person: a path they may open, null when it has no link of its own (the
     * inbox is used then), or false when it leads somewhere they may not go and so is left out.
     */
    private function destination(User $user, EnterpriseNotification $row): string|false|null
    {
        $url = collect(is_array($row->actions) ? $row->actions : [])->first(fn ($action) => is_array($action) && ! empty($action['url']))['url'] ?? null;

        if ($url === null) {
            return null;
        }

        $parts = parse_url((string) $url);

        if ($parts === false) {
            return false;
        }

        if (isset($parts['host']) && $parts['host'] !== parse_url(url('/'), PHP_URL_HOST)) {
            return false;
        }

        $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/');

        return $this->mayOpen($user, $path) ? $path.(isset($parts['query']) ? '?'.$parts['query'] : '') : false;
    }

    /** Whether the route behind this path would let this person in, by the gates written on the route. */
    private function mayOpen(User $user, string $path): bool
    {
        try {
            $route = Route::getRoutes()->match(Request::create($path, 'GET'));
        } catch (Throwable) {
            /* A path that matches no route is not a page this person can be sent to. */
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'can:')) {
                continue;
            }

            [$ability, $arguments] = array_pad(explode(',', substr($middleware, 4), 2), 2, null);

            $allowed = $arguments === null
                ? Gate::forUser($user)->allows($ability)
                : Gate::forUser($user)->allows($ability, $arguments);

            if (! $allowed) {
                return false;
            }
        }

        return true;
    }
}
