<?php

namespace App\Http\Controllers\Company\Marketing;

use App\Http\Controllers\Controller;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Services\Marketing\CrmTemplateRequirements;
use App\Services\Marketing\TemplateDefinition;
use App\Services\Marketing\WhatsAppTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MarketingWhatsAppTemplateController extends Controller
{
    public function __construct(
        protected WhatsAppTemplateService $templateService,
        protected CrmTemplateRequirements $requirements,
    ) {}

    /**
     * Display WhatsApp Templates Directory.
     */
    public function index(Request $request): Response
    {
        $accounts = $this->accounts($request)->get();

        $selectedAccountId = $request->input('account_id') ?? $accounts->first()?->id;
        $selected = $accounts->firstWhere('id', (int) $selectedAccountId);

        $templates = MarketingWhatsAppTemplate::query()
            ->when($request->user()?->organization_id, fn ($q, $orgId) => $q->where('organization_id', $orgId))
            ->when($selectedAccountId, fn ($q) => $q->where('whatsapp_account_id', $selectedAccountId))
            ->with('whatsappAccount')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Company/Marketing/Templates/Index', [
            'templates' => $templates,
            'accounts' => $accounts,
            'selectedAccountId' => $selectedAccountId,
            'crmRequirements' => $selected ? $this->requirements->forAccount($selected) : [],
            'categories' => TemplateDefinition::CATEGORIES,
            'can' => ['manage' => Gate::allows('manage-marketing-templates')],
        ]);
    }

    /**
     * Synchronize templates from WhatsApp Provider API.
     */
    public function sync(Request $request)
    {
        $validated = $request->validate([
            'whatsapp_account_id' => 'required|exists:marketing_whatsapp_accounts,id',
        ]);

        $account = $this->accounts($request)->findOrFail($validated['whatsapp_account_id']);

        $res = $this->templateService->syncTemplates($account);

        return redirect()->back()->with('success', "Synchronized {$res['total']} WhatsApp templates successfully.");
    }

    /**
     * Write a new template and send it to Meta for approval.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'whatsapp_account_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:512'],
            'language' => ['nullable', 'string', 'max:10'],
            'category' => ['required', Rule::in(TemplateDefinition::CATEGORIES)],
            'header' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:2000'],
            'footer' => ['nullable', 'string', 'max:200'],
            'buttons' => ['nullable', 'array', 'max:5'],
            'buttons.*' => ['nullable', 'string', 'max:100'],
            'examples' => ['nullable', 'array', 'max:20'],
            'examples.*' => ['nullable', 'string', 'max:200'],
        ]);

        $account = $this->accounts($request)->findOrFail($validated['whatsapp_account_id']);

        $template = $this->templateService->submit($account, $validated, $request->user());

        return back()->with('success', $this->submittedMessage($template));
    }

    /**
     * Create one of the templates the CRM sends by name, from its recommended wording.
     */
    public function storeRequirement(Request $request, string $key): RedirectResponse
    {
        $request->validate(['whatsapp_account_id' => ['required', 'integer']]);

        $definition = $this->requirements->definition($key);

        abort_if($definition === null, 404);

        $account = $this->accounts($request)->findOrFail($request->integer('whatsapp_account_id'));

        $template = $this->templateService->submit($account, $definition, $request->user());

        return back()->with('success', $this->submittedMessage($template));
    }

    public function destroy(Request $request, MarketingWhatsAppTemplate $template): RedirectResponse
    {
        abort_unless($this->accounts($request)->whereKey($template->whatsapp_account_id)->exists(), 404);

        $this->templateService->delete($template);

        return back()->with('success', "Template {$template->name} removed.");
    }

    /**
     * The accounts this user may see: their organisation's own.
     */
    private function accounts(Request $request)
    {
        return MarketingWhatsAppAccount::query()
            ->when($request->user()?->organization_id, fn ($q, $orgId) => $q->where('organization_id', $orgId));
    }

    private function submittedMessage(MarketingWhatsAppTemplate $template): string
    {
        return $template->isApproved()
            ? "Template {$template->name} is ready to use."
            : "Template {$template->name} was sent to Meta for review. Sync in a while to see whether it was approved.";
    }
}
