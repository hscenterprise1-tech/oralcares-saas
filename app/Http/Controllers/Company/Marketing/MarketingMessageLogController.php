<?php

namespace App\Http\Controllers\Company\Marketing;

use App\Http\Controllers\Controller;
use App\Models\MarketingWhatsAppMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every WhatsApp message in or out, who it was with, what it said and where it
 * got to. The question this answers is "what did we send them, and did they
 * reply" — which was answerable only one conversation at a time.
 */
class MarketingMessageLogController extends Controller
{
    protected const STATUSES = ['sent', 'delivered', 'read', 'failed', 'received'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $orgId = $user->resolveOrganizationId();

        $direction = in_array($request->input('direction'), ['outbound', 'inbound'], true) ? $request->input('direction') : null;
        $status = in_array($request->input('status'), self::STATUSES, true) ? $request->input('status') : null;
        $origin = in_array($request->input('origin'), ['campaign', 'automation', 'system', 'manual'], true) ? $request->input('origin') : null;
        $search = trim((string) $request->input('search', ''));
        $from = $request->date('from');
        $to = $request->date('to');

        $base = fn (): Builder => MarketingWhatsAppMessage::query()
            ->where('marketing_whatsapp_messages.organization_id', $orgId)
            ->whereHas('conversation', fn (Builder $q) => $q->visibleTo($user));

        $messages = $base()
            ->with(['contact:id,name,phone,organization,city,interest_status', 'conversation:id,crm_lead_id,assigned_user_id,phone'])
            ->when($direction, fn (Builder $q) => $q->where('direction', $direction))
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->when($origin === 'campaign', fn (Builder $q) => $q->where('payload->idempotency_key', 'like', 'campaign:%'))
            ->when($origin === 'automation', fn (Builder $q) => $q->where('payload->idempotency_key', 'like', 'automation:%'))
            ->when($origin === 'system', fn (Builder $q) => $q->whereNotNull('payload->automated'))
            ->when($origin === 'manual', fn (Builder $q) => $q->where('direction', 'outbound')->whereNull('payload->automated')->where(function (Builder $o) {
                $o->whereNull('payload->idempotency_key')
                    ->orWhere(fn (Builder $k) => $k->where('payload->idempotency_key', 'not like', 'campaign:%')->where('payload->idempotency_key', 'not like', 'automation:%'));
            }))
            ->when($from, fn (Builder $q) => $q->where('marketing_whatsapp_messages.created_at', '>=', $from->startOfDay()))
            ->when($to, fn (Builder $q) => $q->where('marketing_whatsapp_messages.created_at', '<=', $to->endOfDay()))
            ->when($search !== '', function (Builder $q) use ($search) {
                $q->where(function (Builder $s) use ($search) {
                    $s->where('body', 'like', "%{$search}%")
                        ->orWhere('template_name', 'like', "%{$search}%")
                        ->orWhereHas('contact', fn (Builder $c) => $c
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('organization', 'like', "%{$search}%")
                            ->orWhere('normalized_phone', 'like', '%'.preg_replace('/\D+/', '', $search).'%')
                            ->orWhere('city', 'like', "%{$search}%"));
                });
            })
            ->latest('marketing_whatsapp_messages.created_at')
            ->latest('marketing_whatsapp_messages.id')
            ->paginate(30)
            ->withQueryString()
            ->through(function (MarketingWhatsAppMessage $m) {
                $key = (string) ($m->payload['idempotency_key'] ?? '');

                return [
                    'id' => $m->id,
                    'direction' => $m->direction,
                    'type' => $m->message_type,
                    'template_name' => $m->template_name ?? ($m->payload['template_name'] ?? null),
                    'body' => $m->safeBody(),
                    'status' => $m->status,
                    'failure_reason' => $m->failure_reason,
                    'at' => ($m->sent_at ?? $m->created_at)?->toIso8601String(),
                    'delivered_at' => $m->delivered_at?->toIso8601String(),
                    'read_at' => $m->read_at?->toIso8601String(),
                    'origin' => $m->direction === 'inbound' ? 'reply' : (str_starts_with($key, 'campaign:') ? 'campaign' : (str_starts_with($key, 'automation:') ? 'automation' : (($m->payload['automated'] ?? false) ? 'system' : 'manual'))),
                    'campaign_id' => str_starts_with($key, 'campaign:') ? (int) explode(':', $key)[1] : null,
                    'conversation_id' => $m->conversation_id,
                    'phone' => $m->conversation?->phone,
                    'contact' => $m->contact ? [
                        'id' => $m->contact->id,
                        'name' => $m->contact->name,
                        'phone' => $m->contact->phone,
                        'organization' => $m->contact->organization,
                        'city' => $m->contact->city,
                        'interest_status' => $m->contact->interest_status,
                    ] : null,
                    'lead_id' => $m->conversation?->crm_lead_id,
                ];
            });

        $today = $base()->whereDate('marketing_whatsapp_messages.created_at', today());

        return Inertia::render('Company/Marketing/Messages/Index', [
            'messages' => $messages,
            'summary' => [
                'sent_today' => (clone $today)->where('direction', 'outbound')->count(),
                'replies_today' => (clone $today)->where('direction', 'inbound')->count(),
                'failed_today' => (clone $today)->where('status', 'failed')->count(),
                'total' => $base()->count(),
            ],
            'filters' => [
                'search' => $search,
                'direction' => $direction ?? 'all',
                'status' => $status ?? 'all',
                'origin' => $origin ?? 'all',
                'from' => $request->input('from', ''),
                'to' => $request->input('to', ''),
            ],
        ]);
    }
}
