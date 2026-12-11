<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\ClinicWhatsAppMessage;
use App\Models\Notification;
use App\Models\Patient;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Services\TemplateService;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every message to a patient in one place: not sent, waiting, sent. A message
 * WhatsApp refused can be sent again; one that never could go (WhatsApp off,
 * no consent) says why, and the desk can send the same words from their own
 * phone. The WhatsApp settings stay on the owner's WhatsApp page.
 */
class MessageCentreController extends Controller
{
    private const VIEWS = [
        'failed' => ['failed', 'skipped'],
        'waiting' => ['pending', 'processing', 'retry'],
        'sent' => ['sent', 'delivered', 'read'],
    ];

    /** How far back sent and unsent messages are listed. */
    private const DAYS = 30;

    public function __construct(
        protected ClinicContext $context,
        protected PatientBranchAccess $patientAccess,
        protected ClinicWhatsApp $whatsApp,
        protected TemplateService $templates,
    ) {}

    public function index(Request $request): Response
    {
        $view = array_key_exists((string) $request->query('view'), self::VIEWS) ? (string) $request->query('view') : 'failed';
        $q = trim((string) $request->query('q'));

        $page = $this->inView($this->messages(), $view)
            ->when($q !== '', fn (Builder $query) => $query->whereIn('recipient_id', Patient::query()->where('clinic_id', $this->context->clinic()->id)->matchingSearch($q)->select('id')))
            ->with(['template' => fn ($query) => $query->withoutGlobalScopes()])
            // What is waiting reads soonest first; what has happened, newest first.
            ->when($view === 'waiting', fn (Builder $query) => $query->orderByRaw('CASE WHEN scheduled_at IS NULL THEN 0 ELSE 1 END')->orderBy('scheduled_at')->orderBy('id'))
            ->when($view !== 'waiting', fn (Builder $query) => $query->orderByDesc('id'))
            ->paginate(25)->withQueryString();

        $items = collect($page->items());
        $patients = Patient::query()->withoutGlobalScopes()->where('clinic_id', $this->context->clinic()->id)->whereIn('id', $items->pluck('recipient_id'))->get()->keyBy('id');
        $deliveries = ClinicWhatsAppMessage::query()->where('clinic_id', $this->context->clinic()->id)->whereIn('notification_id', $items->pluck('id'))->get()->keyBy('notification_id');

        return Inertia::render('ClinicPortal/Messages/Index', [
            'messages' => $page->through(fn (Notification $message) => $this->present($message, $patients->get($message->recipient_id), $deliveries->get($message->id), $view)),
            'counts' => collect(self::VIEWS)->keys()->mapWithKeys(fn (string $of) => [$of => $this->inView($this->messages(), $of)->count()]),
            'filters' => ['view' => $view, 'q' => $q],
            'days' => self::DAYS,
            'links' => [
                'settings' => auth()->user()->hasClinicPermission('settings.manage') ? route('clinic.whatsapp.index') : null,
            ],
        ]);
    }

    public function retry(Request $request, int $message): RedirectResponse
    {
        $record = $this->messages()->findOrFail($message);
        $delivery = ClinicWhatsAppMessage::query()->where('clinic_id', $record->clinic_id)->where('notification_id', $record->id)
            ->where('status', ClinicWhatsAppMessage::FAILED)->first();

        if (! $delivery || ! $this->whatsApp->retry($delivery, $request->user())) {
            return back()->with('error', $delivery?->fresh()?->failure_reason ?? 'This message cannot be sent again.');
        }

        return back()->with('success', 'Sending again.');
    }

    /** This clinic's patient messages, limited to the member's branches. */
    private function messages(): Builder
    {
        $clinic = $this->context->clinic() ?? abort(403);
        $branchIds = $this->patientAccess->branchIds();

        return Notification::query()->where('clinic_id', $clinic->id)->where('recipient_type', 'patient')
            ->when($branchIds !== null, fn (Builder $query) => $query->whereIn('recipient_id', $this->patientAccess->restrict(Patient::query()->where('clinic_id', $clinic->id))->select('id')));
    }

    private function inView(Builder $messages, string $view): Builder
    {
        $messages->whereIn('status', self::VIEWS[$view]);

        // Waiting messages may have been written long before they are due.
        return $view === 'waiting' ? $messages : $messages->where('created_at', '>=', now()->subDays(self::DAYS));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Notification $message, ?Patient $patient, ?ClinicWhatsAppMessage $delivery, string $view): array
    {
        $code = (string) $message->template?->code;
        $text = $delivery?->preview
            ?? ($message->template ? $this->templates->renderTemplate($message->template, (array) ($message->metadata['placeholders'] ?? []))['content'] : '');
        $phone = ClinicWhatsApp::normalizePhone($patient?->phone);

        return [
            'id' => $message->id,
            'kind' => ClinicWhatsApp::catalog()[$code]['label'] ?? $message->template?->name ?? 'Message',
            'patient' => $patient ? ['name' => $patient->name, 'phone' => $patient->phone, 'url' => route('clinic.patients.show', $patient->id)] : null,
            'text' => $text,
            'status' => $delivery?->status === ClinicWhatsAppMessage::READ ? 'read' : $message->status,
            'reason' => $view === 'failed' ? ($message->failed_reason ?? $delivery?->failure_reason) : null,
            // Scheduled times are the clinic's own wall clock; the rest are stored moments.
            'due' => $view === 'waiting' && $message->scheduled_at && $message->scheduled_at->format('Y-m-d H:i') > ClinicClock::now()->format('Y-m-d H:i')
                ? $message->scheduled_at->format('d M, h:i A')
                : null,
            'at' => CarbonImmutable::instance($message->sent_at ?? $message->created_at)->toIso8601String(),
            'can_retry' => $view === 'failed' && $delivery?->status === ClinicWhatsAppMessage::FAILED,
            'manual_url' => $view === 'failed' && $phone && $text !== '' ? "https://wa.me/{$phone}?text=".rawurlencode($text) : null,
        ];
    }
}
