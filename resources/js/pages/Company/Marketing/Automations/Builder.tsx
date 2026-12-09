import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import {
  CrmActionBar,
  CrmPageHead,
  CrmCard,
  CrmSection,
  CrmButton,
  CrmInput,
  CrmSelect,
  CrmFormField,
  CrmEmpty,
  CrmNotice,
  CrmSuggestion,
  CrmTile,
  washStyle,
  inkOf,
} from '@/pages/Company/design';
import { TRIGGER_GROUPS, TRIGGER_LABEL, TRIGGER_ICON, triggerDescription, STEP_ICON, STEP_HUE, stepLabel } from './labels';
import {
  Plus,
  Trash2,
  ArrowUp,
  ArrowDown,
  AlertCircle,
  Zap,
  MousePointerClick,
  ListChecks,
} from 'lucide-react';

interface StepItem {
  id: string;
  type: string;
  duration?: number;
  unit?: string;
  template_id?: number | string;
  title?: string;
  description?: string;
  tag_name?: string;
  priority?: string;
  conditions?: {
    match: 'all' | 'any';
    rules: { field: string; operator: string; value: string }[];
  };
  [key: string]: any;
}

interface AutomationModel {
  id?: number;
  name: string;
  description: string | null;
  status: string;
  trigger_type: string;
  definition: {
    version: number;
    trigger: { type: string };
    steps: StepItem[];
  };
}

interface TemplateOption {
  id: number;
  name: string;
  language: string;
  body: string;
  variables: string[] | null;
  quick_reply_labels: string[];
  whatsapp_account_name: string;
}

interface BuilderProps {
  automation: AutomationModel | null;
  templates: TemplateOption[];
}

const CONDITION_FIELDS = [
  { value: 'contact.marketing_status', label: 'Contact: Marketing status' },
  { value: 'contact.organization', label: 'Contact: Organisation' },
  { value: 'contact.city', label: 'Contact: City' },
  { value: 'contact.tag', label: 'Contact: Has tag' },
  { value: 'lead.status', label: 'Lead: Status' },
  { value: 'lead.source', label: 'Lead: Source' },
  { value: 'conversation.status', label: 'Conversation: Status' },
  { value: 'conversation.unread_count', label: 'Conversation: Unread count' },
  { value: 'event.button_id', label: 'Reply: Button tapped (ID)' },
  { value: 'event.button_title', label: 'Reply: Button tapped (label)' },
];

const CONDITION_OPERATORS = [
  { value: 'is', label: 'is' },
  { value: 'is_not', label: 'is not' },
  { value: 'contains', label: 'contains' },
  { value: 'does_not_contain', label: 'does not contain' },
  { value: 'starts_with', label: 'starts with' },
  { value: 'exists', label: 'exists' },
  { value: 'does_not_exist', label: 'does not exist' },
  { value: 'greater_than', label: 'greater than' },
  { value: 'less_than', label: 'less than' },
];

const STEP_ADD_OPTIONS: { type: string; label: string }[] = [
  { type: 'delay', label: 'Delay' },
  { type: 'condition', label: 'Condition' },
  { type: 'send_template', label: 'Send WhatsApp template' },
  { type: 'create_task', label: 'Create CRM task' },
  { type: 'create_lead', label: 'Create CRM lead' },
  { type: 'handover_to_human', label: 'Hand to a person' },
  { type: 'add_tag', label: 'Attach tag' },
  { type: 'suppress_contact', label: 'Stop messaging this contact' },
];

export default function AutomationBuilder({ automation, templates = [] }: BuilderProps) {
  const isEdit = Boolean(automation?.id);

  const [name, setName] = useState(automation?.name || '');
  const [description, setDescription] = useState(automation?.description || '');
  const [triggerType, setTriggerType] = useState(automation?.trigger_type || 'whatsapp.reply_received');
  const [steps, setSteps] = useState<StepItem[]>(
    /*
     * No pre-filled condition. The starter used to open with "Lead: Status is
     * new", but a contact who writes back often has no lead yet, so that rule
     * made a freshly switched-on automation quietly stop for exactly the people
     * it was meant for. Conditions are one click away when somebody wants one.
     */
    automation?.definition?.steps || [
      {
        id: 'step_1',
        type: 'delay',
        duration: 30,
        unit: 'minutes',
      },
      {
        id: 'step_2',
        type: 'create_task',
        title: 'Follow up with WhatsApp lead',
      },
    ]
  );

  const [isSaving, setIsSaving] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);

  const handleAddStep = (type: string) => {
    // Date.now() collides when two steps are added inside the same
    // millisecond — confirmed live by clicking several "add step" buttons
    // in a row — and the backend rejects the resulting duplicate step ID.
    const newId = `step_${crypto.randomUUID()}`;
    const newStep: StepItem = { id: newId, type };

    if (type === 'condition') {
      newStep.conditions = {
        match: 'all',
        rules: [{ field: 'contact.marketing_status', operator: 'is', value: 'active' }],
      };
    } else if (type === 'delay') {
      newStep.duration = 1;
      newStep.unit = 'hours';
    } else if (type === 'create_task') {
      newStep.title = 'Review new marketing inquiry';
    } else if (type === 'add_tag') {
      newStep.tag_name = 'WhatsApp Qualified';
    } else if (type === 'send_template') {
      newStep.template_id = templates[0]?.id ?? '';
    } else if (type === 'create_lead') {
      newStep.priority = 'high';
    }

    // Functional update: assembling a longer automation means clicking
    // several "add step" buttons in quick succession, and a plain
    // `setSteps([...steps, newStep])` reading the outer `steps` closure
    // silently drops all but the last of those when React batches them —
    // confirmed live, not theoretical.
    setSteps((prev) => [...prev, newStep]);
  };

  const handleAddRule = (stepIdx: number) => {
    const updated = [...steps];
    const step = updated[stepIdx];
    const rules = step.conditions?.rules ?? [];
    step.conditions = {
      match: step.conditions?.match ?? 'all',
      rules: [...rules, { field: 'contact.marketing_status', operator: 'is', value: '' }],
    };
    setSteps(updated);
  };

  const handleUpdateRule = (stepIdx: number, ruleIdx: number, patch: Partial<{ field: string; operator: string; value: string }>) => {
    const updated = [...steps];
    const rules = [...(updated[stepIdx].conditions?.rules ?? [])];
    rules[ruleIdx] = { ...rules[ruleIdx], ...patch };
    updated[stepIdx].conditions = { match: updated[stepIdx].conditions?.match ?? 'all', rules };
    setSteps(updated);
  };

  const handleRemoveRule = (stepIdx: number, ruleIdx: number) => {
    const updated = [...steps];
    const rules = [...(updated[stepIdx].conditions?.rules ?? [])];
    rules.splice(ruleIdx, 1);
    updated[stepIdx].conditions = { match: updated[stepIdx].conditions?.match ?? 'all', rules };
    setSteps(updated);
  };

  const handleRemoveStep = (index: number) => {
    // Same functional-update reasoning as handleAddStep — trimming a long
    // automation down means removing several steps in a row.
    setSteps((prev) => {
      const updated = [...prev];
      updated.splice(index, 1);
      return updated;
    });
  };

  const handleMoveStep = (index: number, direction: 'up' | 'down') => {
    // Same functional-update reasoning again — reordering a long automation
    // means clicking the up/down arrows repeatedly in a row.
    setSteps((prev) => {
      if (
        (direction === 'up' && index === 0) ||
        (direction === 'down' && index === prev.length - 1)
      ) {
        return prev;
      }
      const updated = [...prev];
      const targetIdx = direction === 'up' ? index - 1 : index + 1;
      const temp = updated[index];
      updated[index] = updated[targetIdx];
      updated[targetIdx] = temp;
      return updated;
    });
  };

  const handleSave = (activate: boolean = false) => {
    if (!name.trim()) {
      setErrors(['Please enter an automation name.']);
      return;
    }
    setIsSaving(true);
    setErrors([]);

    const payload = {
      name,
      description,
      trigger_type: triggerType,
      definition: {
        version: 1,
        trigger: { type: triggerType },
        steps,
      },
      activate,
    };

    if (isEdit && automation?.id) {
      router.put(`/company/marketing/automations/${automation.id}`, payload, {
        onError: (err: any) => {
          setErrors(Object.values(err));
          setIsSaving(false);
        },
        onSuccess: () => setIsSaving(false),
      });
    } else {
      router.post('/company/marketing/automations', payload, {
        onError: (err: any) => {
          setErrors(Object.values(err));
          setIsSaving(false);
        },
        onSuccess: () => setIsSaving(false),
      });
    }
  };

  return (
    <MarketingShell title={isEdit ? 'Edit automation' : 'New automation'}>
      <CrmPageHead
        eyebrow="Marketing"
        title={isEdit ? 'Edit automation' : 'New automation'}
        back={{ href: '/company/marketing/automations', label: 'Automations' }}
      />

      {/*
        * Wider than the 4xl a plain form would use: the step rows carry a
        * field, an operator and a value side by side, and at 896px those were
        * crowding each other while the page around them sat empty.
        */}
      <div className="mx-auto max-w-5xl space-y-4 pb-12">
        {errors.length > 0 && (
          <CrmNotice tone="bad" icon={AlertCircle} title="Please fix these first">
            <ul className="space-y-0.5">
              {errors.map((e, i) => (
                <li key={i}>{e}</li>
              ))}
            </ul>
          </CrmNotice>
        )}

        {/* ═══ Identity + trigger ═══════════════════════════════════════ */}
        <CrmSection step={0} title="Runs when" description="What starts this automation" icon={Zap} hue="#E8912D">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <CrmFormField label="Automation name" required>
              <CrmInput
                value={name}
                onChange={(e) => setName(e.target.value)}
                placeholder="e.g. Reply follow-up"
              />
            </CrmFormField>

            <CrmFormField label="Trigger">
              <CrmSelect value={triggerType} onChange={(e) => setTriggerType(e.target.value)}>
                {TRIGGER_GROUPS.map((group) => (
                  <optgroup key={group.label} label={group.label}>
                    {group.triggers.map((value) => (
                      <option key={value} value={value}>
                        {TRIGGER_LABEL[value]}
                      </option>
                    ))}
                  </optgroup>
                ))}
              </CrmSelect>
              {triggerDescription(triggerType) && (
                <p className="mt-1.5 flex items-start gap-1.5 text-[11.5px] leading-tight text-ovs-crm-text-muted">
                  {(() => {
                    const TriggerIcon = TRIGGER_ICON[triggerType];
                    return TriggerIcon ? (
                      <TriggerIcon className="mt-px h-3 w-3 shrink-0" aria-hidden="true" />
                    ) : null;
                  })()}
                  {triggerDescription(triggerType)}
                </p>
              )}
            </CrmFormField>
          </div>

          <CrmFormField label="Description" className="mt-3">
            <CrmInput
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              placeholder="e.g. Creates a follow-up task when a lead replies"
            />
          </CrmFormField>
        </CrmSection>

        {/* ═══ Steps ═══════════════════════════════════════════════════ */}
        <CrmSection
          step={1}
          icon={ListChecks}
          hue="#7C6FE0"
          title="Then, in order"
          description={`${steps.length} step${steps.length === 1 ? '' : 's'}`}
        >
          {steps.length === 0 ? (
            <CrmEmpty compact icon={ListChecks} title="No steps yet" description="Add a step below to build the automation." />
          ) : (
            <div className="space-y-2">
              {steps.map((step, idx) => (
                <div
                  key={step.id}
                  className="rounded-[18px] px-3.5 py-2.5"
                  style={washStyle(STEP_HUE[step.type] ?? '#565F73', 12)}
                >
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-3">
                      {/* A coloured tile per kind of step, so a long automation reads at a glance. */}
                      <CrmTile icon={STEP_ICON[step.type] ?? Zap} hue={STEP_HUE[step.type] ?? '#565F73'} />
                      <div className="min-w-0">
                        <p className="text-[11px] font-bold uppercase tracking-[0.08em]" style={{ color: inkOf(STEP_HUE[step.type] ?? '#565F73') }}>Step {idx + 1}</p>
                        <p className="text-[14.5px] font-semibold text-ovs-crm-text-primary">{stepLabel(step.type)}</p>
                      </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-1">
                      <CrmButton
                        size="sm"
                        tone="ghost"
                        onClick={() => handleMoveStep(idx, 'up')}
                        disabled={idx === 0}
                        aria-label="Move step up"
                      >
                        <ArrowUp className="h-3.5 w-3.5" aria-hidden="true" />
                      </CrmButton>
                      <CrmButton
                        size="sm"
                        tone="ghost"
                        onClick={() => handleMoveStep(idx, 'down')}
                        disabled={idx === steps.length - 1}
                        aria-label="Move step down"
                      >
                        <ArrowDown className="h-3.5 w-3.5" aria-hidden="true" />
                      </CrmButton>
                      <CrmButton
                        size="sm"
                        tone="ghost"
                        onClick={() => handleRemoveStep(idx)}
                        aria-label="Remove step"
                        className="text-ovs-crm-danger-text"
                      >
                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                      </CrmButton>
                    </div>
                  </div>

                  {/* STEP DETAILS */}
                  {step.type === 'condition' && (
                    <div className="mt-3 space-y-2">
                      {(step.conditions?.rules ?? []).map((rule, ruleIdx) => (
                        /* Phone: the three boxes are one equal-width stack with remove beside it. */
                        <div key={ruleIdx} className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-1.5 sm:flex sm:flex-wrap">
                          <CrmSelect
                            value={rule.field}
                            onChange={(e) => handleUpdateRule(idx, ruleIdx, { field: e.target.value })}
                            className="col-start-1 h-9 w-full sm:w-52"
                          >
                            {CONDITION_FIELDS.map((f) => (
                              <option key={f.value} value={f.value}>{f.label}</option>
                            ))}
                          </CrmSelect>
                          <CrmSelect
                            value={rule.operator}
                            onChange={(e) => handleUpdateRule(idx, ruleIdx, { operator: e.target.value })}
                            className="col-start-1 h-9 w-full sm:w-36"
                          >
                            {CONDITION_OPERATORS.map((o) => (
                              <option key={o.value} value={o.value}>{o.label}</option>
                            ))}
                          </CrmSelect>
                          {!['exists', 'does_not_exist'].includes(rule.operator) && (
                            <CrmInput
                              aria-label="Value to match"
                              value={rule.value}
                              onChange={(e) => handleUpdateRule(idx, ruleIdx, { value: e.target.value })}
                              placeholder="Value to match…"
                              className="col-start-1 h-9 w-full sm:w-40"
                            />
                          )}
                          <CrmButton
                            size="sm"
                            tone="ghost"
                            onClick={() => handleRemoveRule(idx, ruleIdx)}
                            aria-label="Remove rule"
                            className="col-start-2 row-start-1 text-ovs-crm-danger-text"
                          >
                            <Trash2 className="h-3 w-3" aria-hidden="true" />
                          </CrmButton>
                        </div>
                      ))}
                      <CrmButton size="sm" icon={Plus} onClick={() => handleAddRule(idx)}>
                        Add rule
                      </CrmButton>
                      <p className="text-[11px] text-ovs-crm-text-muted">
                        To check which button they tapped, choose "Reply: Button tapped (label)" and type the words on the button exactly, e.g. Interested.
                      </p>
                    </div>
                  )}

                  {step.type === 'send_template' && (
                    <div className="mt-3 space-y-1.5">
                      <CrmSelect
                        value={String(step.template_id || '')}
                        onChange={(e) => {
                          const updated = [...steps];
                          updated[idx].template_id = Number(e.target.value);
                          setSteps(updated);
                        }}
                        className="h-9 w-full sm:w-96"
                      >
                        {templates.length === 0 && <option value="">No approved templates yet</option>}
                        {templates.map((t) => (
                          <option key={t.id} value={String(t.id)}>
                            {t.name} ({t.language}) — {t.whatsapp_account_name}
                          </option>
                        ))}
                      </CrmSelect>
                      {(() => {
                        const selected = templates.find((t) => t.id === Number(step.template_id));
                        if (!selected) return null;
                        return (
                          <div className="space-y-1 text-[11.5px] text-ovs-crm-text-muted">
                            <p className="italic">"{selected.body}"</p>
                            {selected.quick_reply_labels.length > 0 && (
                              <p className="flex items-center gap-1 font-medium text-ovs-crm-text-secondary">
                                <MousePointerClick className="h-3 w-3" aria-hidden="true" /> Buttons: {selected.quick_reply_labels.join(' · ')}
                              </p>
                            )}
                          </div>
                        );
                      })()}
                    </div>
                  )}

                  {step.type === 'create_lead' && (
                    <p className="mt-2 text-[11.5px] text-ovs-crm-text-muted">
                      Creates a CRM lead from this conversation's contact, assigned to whoever the conversation is assigned to.
                    </p>
                  )}

                  {step.type === 'handover_to_human' && (
                    <p className="mt-2 text-[11.5px] text-ovs-crm-text-muted">
                      Gives the conversation to a person and notifies them. It goes to whoever already owns this contact's lead, then to
                      you as the author, then to an admin. A conversation someone is already handling stays with them.
                    </p>
                  )}

                  {step.type === 'suppress_contact' && (
                    <p className="mt-2 text-[11.5px] text-ovs-crm-text-muted">
                      Marks the contact as suppressed — excluded from all future marketing sends.
                    </p>
                  )}

                  {step.type === 'delay' && (
                    <div className="mt-3 flex items-center gap-2">
                      <span className="text-[12px] text-ovs-crm-text-secondary">Wait for</span>
                      <CrmInput
                        aria-label="How long to wait"
                        type="number"
                        min={1}
                        value={step.duration || 1}
                        onChange={(e) => {
                          const updated = [...steps];
                          updated[idx].duration = Number(e.target.value);
                          setSteps(updated);
                        }}
                        className="h-9 w-20"
                      />
                      <CrmSelect
                        value={step.unit || 'hours'}
                        onChange={(e) => {
                          const updated = [...steps];
                          updated[idx].unit = e.target.value;
                          setSteps(updated);
                        }}
                        className="h-9 w-28"
                      >
                        <option value="minutes">Minutes</option>
                        <option value="hours">Hours</option>
                        <option value="days">Days</option>
                      </CrmSelect>
                    </div>
                  )}

                  {step.type === 'create_task' && (
                    <CrmInput
                      value={step.title || ''}
                      onChange={(e) => {
                        const updated = [...steps];
                        updated[idx].title = e.target.value;
                        setSteps(updated);
                      }}
                      aria-label="Task title"
                      placeholder="Task title…"
                      className="mt-3 h-9 w-72"
                    />
                  )}

                  {step.type === 'add_tag' && (
                    <CrmInput
                      value={step.tag_name || ''}
                      onChange={(e) => {
                        const updated = [...steps];
                        updated[idx].tag_name = e.target.value;
                        setSteps(updated);
                      }}
                      aria-label="Tag name to attach"
                      placeholder="Tag name to attach…"
                      className="mt-3 h-9 w-60"
                    />
                  )}
                </div>
              ))}
            </div>
          )}

          {/* ADD STEP */}
          <div className="mt-5">
            <p className="mb-2 text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">Add a step</p>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
              {STEP_ADD_OPTIONS.map(({ type, label }) => (
                <CrmSuggestion key={type} icon={STEP_ICON[type] ?? Plus} hue={STEP_HUE[type] ?? '#565F73'} label={label} onClick={() => handleAddStep(type)} />
              ))}
            </div>
          </div>
        </CrmSection>

        {/* No icon on "Save as draft": with one, the pair is a few pixels too wide for a phone and stacks. */}
        <CrmActionBar>
          <CrmButton onClick={() => handleSave(false)} disabled={isSaving}>
            Save as draft
          </CrmButton>
          <CrmButton tone="primary" icon={Zap} onClick={() => handleSave(true)} disabled={isSaving}>
            Save and switch on
          </CrmButton>
        </CrmActionBar>
      </div>
    </MarketingShell>
  );
}
