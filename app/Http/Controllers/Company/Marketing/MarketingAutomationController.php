<?php

namespace App\Http\Controllers\Company\Marketing;

use App\Http\Controllers\Controller;
use App\Models\MarketingAutomation;
use App\Models\MarketingAutomationExecution;
use App\Models\MarketingWhatsAppTemplate;
use App\Services\Marketing\MarketingAutomationDefinitionValidator;
use App\Services\Marketing\MarketingAutomationRecipes;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class MarketingAutomationController extends Controller
{
    public function __construct(
        protected MarketingAutomationDefinitionValidator $validator,
        protected MarketingAutomationRecipes $recipes,
    ) {}

    /**
     * Display Automations Directory with KPI Cards & Search/Status Filters.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $search = $request->input('search');
        $status = $request->input('status');

        $query = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            /* "Not live" is a group — drafts and paused rules — so the tab's count and its list agree. */
            ->when($status && $status !== 'all', fn ($q) => $q->whereIn('status', $status === 'not_live' ? ['draft', 'paused'] : [$status]))
            ->withCount(['executions'])
            ->latest();

        $automations = $query->paginate(15)->withQueryString();

        /*
         * How each rule has actually been doing, in one grouped query: runs, how many
         * finished and how many failed, and when it last ran. The list used to say
         * only "12 runs", which cannot tell a healthy rule from one failing every time.
         */
        $runStats = DB::table('marketing_automation_executions')
            ->whereIn('automation_id', $automations->getCollection()->pluck('id'))
            ->selectRaw(
                "automation_id, COUNT(*) as total,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                MAX(created_at) as last_run_at"
            )
            ->groupBy('automation_id')
            ->get()
            ->keyBy('automation_id');

        $automations->through(function (MarketingAutomation $automation) use ($runStats) {
            $stat = $runStats->get($automation->id);

            return [
                ...$automation->toArray(),
                'steps_count' => count($automation->definition['steps'] ?? []),
                'run_stats' => [
                    'total' => (int) ($stat->total ?? 0),
                    'completed' => (int) ($stat->completed ?? 0),
                    'failed' => (int) ($stat->failed ?? 0),
                    /* A rule that has never run has no stats row at all, so every read is null-safe. */
                    'last_run_at' => $stat?->last_run_at ? Carbon::parse($stat->last_run_at)->toIso8601String() : null,
                ],
            ];
        });

        // Calculate KPI Metrics
        $totalAutomations = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->count();

        $activeCount = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', 'active')
            ->count();

        $runningExecutionsCount = MarketingAutomationExecution::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('status', ['running', 'waiting'])
            ->count();

        $completedTodayCount = MarketingAutomationExecution::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', 'completed')
            ->whereDate('completed_at', now()->today())
            ->count();

        return Inertia::render('Company/Marketing/Automations/Index', [
            'recipes' => collect($this->recipes->all())->map(fn (array $recipe, string $key) => [
                'key' => $key,
                'name' => $recipe['name'],
                'summary' => $recipe['summary'],
                'status' => $this->recipes->installed($orgId)[$key] ?? null,
            ])->values(),
            'automations' => $automations,
            'metrics' => [
                'totalAutomations' => $totalAutomations,
                'activeCount' => $activeCount,
                'runningExecutionsCount' => $runningExecutionsCount,
                'completedTodayCount' => $completedTodayCount,
            ],
            'filters' => [
                'search' => $search ?? '',
                'status' => $status ?? 'all',
            ],
        ]);
    }

    /**
     * Display Visual Workflow Builder for creating a new automation.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Company/Marketing/Automations/Builder', [
            'automation' => null,
            'templates' => $this->approvedTemplatesFor($request),
        ]);
    }

    /**
     * Approved WhatsApp templates available to attach to a send_template step,
     * including their quick-reply button labels and which WhatsApp account
     * each belongs to — reusing the template's existing `whatsappAccount`
     * relationship, the same account `executeSendTemplateAction()` already
     * resolves from at send time. Purely informational for the Builder's
     * picker: an org with more than one connected number otherwise has no
     * way to see, before saving, which number a step will actually send
     * from.
     */
    protected function approvedTemplatesFor(Request $request)
    {
        $orgId = $request->user()?->organization_id;

        return MarketingWhatsAppTemplate::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->approved()
            ->with('whatsappAccount:id,verified_name,display_phone_number')
            ->orderBy('name')
            ->get(['id', 'whatsapp_account_id', 'name', 'language', 'body', 'variables', 'buttons'])
            ->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'language' => $t->language,
                'body' => $t->body,
                'variables' => $t->variables,
                'quick_reply_labels' => $t->quick_reply_labels,
                'whatsapp_account_name' => $t->whatsappAccount?->verified_name
                    ?? $t->whatsappAccount?->display_phone_number
                    ?? 'Unknown account',
            ]);
    }

    /**
     * Store new Marketing Automation draft.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'trigger_type' => 'required|string',
            'definition' => 'required|array',
        ]);

        $errors = $this->validator->validate($validated['definition'], $orgId);
        if (! empty($errors)) {
            return redirect()->back()->withErrors(['definition' => $errors[0]])->withInput();
        }

        $automation = MarketingAutomation::create([
            'organization_id' => $orgId,
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'status' => 'draft',
            'trigger_type' => $validated['trigger_type'],
            'definition' => $validated['definition'],
            'created_by_user_id' => $user->id,
        ]);

        return redirect()->route('company.marketing.automations.show', $automation->id)
            ->with('success', 'Automation draft created successfully.');
    }

    /**
     * Display Automation Detail & Execution Timeline.
     */
    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $automation = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->with(['creator'])
            ->findOrFail($id);

        $executions = $automation->executions()
            ->with(['contact', 'lead'])
            ->latest()
            ->paginate(20);

        $executionStats = [
            'total' => $automation->executions()->count(),
            'running' => $automation->executions()->whereIn('status', ['running', 'waiting'])->count(),
            'completed' => $automation->executions()->where('status', 'completed')->count(),
            'stopped' => $automation->executions()->where('status', 'stopped')->count(),
            'failed' => $automation->executions()->where('status', 'failed')->count(),
        ];

        return Inertia::render('Company/Marketing/Automations/Show', [
            'automation' => $automation,
            'executions' => $executions,
            'stats' => $executionStats,
        ]);
    }

    /**
     * Edit Automation definition in Visual Builder.
     */
    public function edit(Request $request, int $id): Response
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $automation = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        return Inertia::render('Company/Marketing/Automations/Builder', [
            'automation' => $automation,
            'templates' => $this->approvedTemplatesFor($request),
        ]);
    }

    /**
     * Update Automation definition.
     */
    public function update(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $automation = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'trigger_type' => 'required|string',
            'definition' => 'required|array',
        ]);

        $errors = $this->validator->validate($validated['definition'], $orgId);
        if (! empty($errors)) {
            return redirect()->back()->withErrors(['definition' => $errors[0]])->withInput();
        }

        $automation->update([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'trigger_type' => $validated['trigger_type'],
            'definition' => $validated['definition'],
            'updated_by_user_id' => $user->id,
        ]);

        return redirect()->route('company.marketing.automations.show', $automation->id)
            ->with('success', 'Automation definition updated successfully.');
    }

    /**
     * Activate Automation.
     */
    /**
     * Install one of the ready-made automations and switch it on.
     */
    public function installRecipe(Request $request, string $key)
    {
        try {
            $automation = $this->recipes->install($request->user()?->organization_id, $key, $request->user()?->id);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "\"{$automation->name}\" is on.");
    }

    public function activate(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $automation = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $errors = $this->validator->validate($automation->definition, $orgId);
        if (! empty($errors)) {
            return redirect()->back()->with('error', "Cannot activate: {$errors[0]}");
        }

        $automation->update([
            'status' => 'active',
            'activated_at' => now(),
        ]);

        return redirect()->back()->with('success', 'Automation activated successfully.');
    }

    /**
     * Pause Automation.
     */
    public function pause(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $automation = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $automation->update([
            'status' => 'paused',
            'paused_at' => now(),
        ]);

        return redirect()->back()->with('success', 'Automation paused.');
    }

    /**
     * Resume Automation.
     */
    public function resume(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $automation = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        /*
         * Resume undoes a pause and nothing else. It used to set any automation active — a draft that
         * had never been validated, an archived one — which skipped the check Activate makes.
         */
        if ($automation->status !== 'paused') {
            return redirect()->back()->with('error', 'Only a paused automation can be resumed.');
        }

        $errors = $this->validator->validate($automation->definition, $orgId);
        if (! empty($errors)) {
            return redirect()->back()->with('error', "Cannot resume: {$errors[0]}");
        }

        $automation->update([
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', 'Automation resumed.');
    }

    /**
     * Archive Automation.
     */
    public function archive(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $automation = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $automation->update([
            'status' => 'archived',
            'archived_at' => now(),
        ]);

        return redirect()->back()->with('success', 'Automation archived.');
    }

    /**
     * Duplicate Automation configuration into a draft (Section 38).
     */
    public function duplicate(Request $request, int $id)
    {
        $user = $request->user();
        $orgId = $user?->organization_id;

        $automation = MarketingAutomation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($id);

        $clone = MarketingAutomation::create([
            'organization_id' => $orgId,
            'name' => "{$automation->name} (Copy)",
            'description' => $automation->description,
            'status' => 'draft',
            'trigger_type' => $automation->trigger_type,
            'definition' => $automation->definition,
            'created_by_user_id' => $user->id,
        ]);

        return redirect()->route('company.marketing.automations.edit', $clone->id)
            ->with('success', 'Automation duplicated into new draft.');
    }
}
