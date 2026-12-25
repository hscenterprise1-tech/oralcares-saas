<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\Http\Controllers\Company\Operations\AuditController;
use App\Models\SecurityAuditLog;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The latest things people and the system did in the Company portal.
 *
 * Two sources, both already written by the code that does the work: the CRM and
 * account timeline (`activities`, limited to the same company subjects the Audit
 * page limits itself to) and the tamper-evident security trail. Nothing here
 * writes a row of its own, so the feed can only say what was recorded.
 *
 * The security trail is shared with the clinic portal, so it is filtered twice
 * over before anything reaches the page: only event families that belong to the
 * Company side are admitted, and only when the actor is Company staff (or the
 * system), or the event is about provisioning or a subscription — which are
 * Company operations on a customer. A clinic user's sign-in, a clinic's
 * WhatsApp setting or a staff change inside a clinic is never shown, whoever is
 * looking.
 */
class ActivityFeedService
{
    public const LIMIT = 15;

    /** Event families that describe Company-side operations. */
    public const EVENT_FAMILIES = ['company.', 'command_center.', 'provisioning.', 'subscription.', 'auth.', 'two_factor.', 'session.'];

    /** Events that are about a customer and so stay in even when a clinic was in context. */
    public const CUSTOMER_FAMILIES = ['provisioning.', 'subscription.'];

    private const SUBJECT_LABELS = [
        'Lead' => 'Deal', 'lead' => 'Deal', 'Organization' => 'Customer', 'organization' => 'Customer', 'Contact' => 'Contact', 'contact' => 'Contact',
        'Clinic' => 'Clinic', 'clinic' => 'Clinic', 'CompanyQuotation' => 'Quotation', 'Demo' => 'Demo', 'Trial' => 'Trial',
        'CompanySubscription' => 'Subscription', 'CompanyExpense' => 'Expense', 'PayrollPeriod' => 'Payroll run', 'User' => 'User',
    ];

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $entries = $this->activities()->concat($this->securityEvents())
            ->sortByDesc(fn (array $entry) => $entry['at'])
            ->take(self::LIMIT)
            ->values()
            ->map(fn (array $entry) => ['at' => $entry['at']->toIso8601String()] + $entry)
            ->all();

        return [
            'entries' => $entries,
            'href' => route('company.audit.index'),
            'limit' => self::LIMIT,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function activities(): Collection
    {
        return DB::table('activities')
            ->whereIn('activities.subject_type', AuditController::COMPANY_SUBJECTS)
            ->leftJoin('users', 'users.id', '=', 'activities.user_id')
            ->orderByDesc('activities.id')
            ->limit(self::LIMIT)
            ->get(['activities.id', 'activities.subject_type', 'activities.subject_id', 'activities.type', 'activities.description', 'activities.created_at', 'users.name as actor'])
            ->map(fn ($row) => [
                'id' => 'activity-'.$row->id,
                'source' => 'timeline',
                'at' => CarbonImmutable::parse($row->created_at),
                'actor' => $row->actor ?: 'System',
                'action' => $this->sentence((string) $row->type),
                'detail' => $row->description ? Str::limit((string) $row->description, 140) : null,
                'entity' => $this->entity((string) $row->subject_type, $row->subject_id),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function securityEvents(): Collection
    {
        $likeAny = fn ($query, array $families) => $query->where(function ($inner) use ($families) {
            foreach ($families as $family) {
                $inner->orWhere('security_audit_logs.event', 'like', $family.'%');
            }
        });

        return SecurityAuditLog::query()
            ->leftJoin('users', 'users.id', '=', 'security_audit_logs.actor_user_id')
            ->tap(fn ($query) => $likeAny($query, self::EVENT_FAMILIES))
            ->where(function ($query) use ($likeAny) {
                $query->whereNull('security_audit_logs.clinic_id')
                    ->orWhere(fn ($customer) => $likeAny($customer, self::CUSTOMER_FAMILIES));
            })
            ->where(function ($query) {
                $query->whereNull('security_audit_logs.actor_user_id')
                    ->orWhereIn('users.user_type', [UserType::MasterAdmin->value, UserType::CompanyUser->value]);
            })
            ->orderByDesc('security_audit_logs.id')
            ->limit(self::LIMIT)
            ->get(['security_audit_logs.id', 'security_audit_logs.event', 'security_audit_logs.subject_type', 'security_audit_logs.subject_id', 'security_audit_logs.context', 'security_audit_logs.occurred_at', 'users.name as actor'])
            ->map(fn ($row) => [
                'id' => 'security-'.$row->id,
                'source' => 'security',
                'at' => CarbonImmutable::instance($row->occurred_at),
                'actor' => $row->actor ?: 'System',
                'action' => $this->sentence((string) $row->event),
                'detail' => isset($row->context['title']) ? Str::limit((string) $row->context['title'], 140) : null,
                'entity' => $row->subject_type ? $this->entity((string) $row->subject_type, $row->subject_id) : null,
            ]);
    }

    /**
     * @return array{label: string, id: int|string|null, href: string|null}
     */
    protected function entity(string $type, int|string|null $id): array
    {
        $basename = class_basename($type);
        $isOrganization = in_array($basename, ['Organization', 'organization'], true) && $id !== null;

        return [
            'label' => self::SUBJECT_LABELS[$basename] ?? Str::headline($basename),
            'id' => $id,
            'href' => $isOrganization ? route('company.customer-success.accounts.show', $id) : null,
        ];
    }

    /** "company.role_assigned" and "whatsapp_sent" read as sentences, not identifiers. */
    protected function sentence(string $identifier): string
    {
        $text = trim(str_replace(['.', '_', '-'], ' ', $identifier));

        return ucfirst(strtolower($text));
    }
}
