import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Eye, LayoutTemplate, ListChecks, ListPlus, RotateCcw, Save, ShieldAlert, SlidersHorizontal } from 'lucide-react';
import { Checkbox, ChoiceChips } from '@/clinic';
import { Hero, Notice, PButton, PillTabs, SectionCard } from '@/clinic/patients/kit';
import { MultiChoiceChips } from '@/clinic/ui/ChoiceChips';
import { Switch } from '@/clinic/ui/controls';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { FieldEditor } from './patient-form/FieldEditor';
import { ListsEditor } from './patient-form/ListsEditor';
import { Preview } from './patient-form/Preview';
import type { FieldDefinition, PatientFormProps } from './patient-form/types';
import { SettingsTabs, type SettingsLinks } from './SettingsTabs';

/**
 * Settings → Patient form: what the clinic asks when a patient is
 * registered, on the Reception popup and the full page, per module and
 * role — with a live preview. Saves through the existing settings
 * endpoints (`SettingsController`), which validate and audit every change;
 * the forms and the server read the same settings, so nothing here is
 * advisory. Hiding a field never removes what patients already have.
 */
export default function PatientFormSettings(props: PatientFormProps) {
  return (
    <ClinicPortalShell title="Patient form">
      <Settings {...props} />
    </ClinicPortalShell>
  );
}

const ASK_STATES = [
  { value: 'required', label: 'Required' },
  { value: 'optional', label: 'Optional' },
  { value: 'hidden', label: 'Not asked' },
];

function Settings(props: PatientFormProps) {
  const [draft, setDraft] = useState<Record<string, FieldDefinition>>(props.fields);
  const [saving, setSaving] = useState(false);
  const [template, setTemplate] = useState<string | null>(null);
  const [replaceCustomised, setReplaceCustomised] = useState(false);
  const [section, setSection] = useState<'fields' | 'safety' | 'lists' | 'templates'>('fields');

  // A save or a template brings the server's settings back: start from them.
  useEffect(() => setDraft(props.fields), [props.fields]);

  const changed = useMemo(() => Object.keys(draft).filter((field) => JSON.stringify(draft[field]) !== JSON.stringify(props.fields[field])), [draft, props.fields]);
  const dirty = changed.length > 0;

  // Leaving with unsaved changes asks first.
  useEffect(() => {
    if (!dirty) {
      return;
    }
    const removeBefore = router.on('before', (event) => {
      if (event.detail.visit.method === 'get' && !window.confirm('Leave without saving your patient form changes?')) {
        event.preventDefault();
      }
    });
    const onUnload = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener('beforeunload', onUnload);

    return () => {
      removeBefore();
      window.removeEventListener('beforeunload', onUnload);
    };
  }, [dirty]);

  const save = () => {
    router.put(props.links.fields, Object.fromEntries(changed.map((field) => [field, draft[field]])) as never, {
      preserveScroll: true,
      onStart: () => setSaving(true),
      onFinish: () => setSaving(false),
    });
  };

  const move = (field: string, direction: -1 | 1, group: string[]) => {
    const index = group.indexOf(field);
    const other = group[index + direction];
    if (!other) {
      return;
    }
    setDraft((current) => ({ ...current, [field]: { ...current[field], order: current[other].order }, [other]: { ...current[other], order: current[field].order } }));
  };

  const applyTemplate = (key: string) => {
    router.post(props.links.template, { template: key, replace_customised: replaceCustomised }, { preserveScroll: true, onStart: () => setTemplate(key), onFinish: () => setTemplate(null) });
  };

  const quickCare = (patch: Partial<PatientFormProps['quick_care']>) => router.put(props.links.quick_care, patch as never, { preserveScroll: true });

  return (
    <div className="space-y-4 pb-8">
      <SettingsTabs active="patient-form" links={props.settings_links} />
      <Hero eyebrow="Patient settings" title="Registration fields and preferences" description="What your clinic asks when a patient is registered, at the front desk and on the full page, and for whom." />

      <PillTabs
        label="Patient settings"
        value={section}
        onChange={setSection}
        options={[
          { key: 'fields', label: 'Fields', icon: SlidersHorizontal, count: dirty ? changed.length : null },
          { key: 'safety', label: 'Allergies and alerts', icon: ShieldAlert },
          { key: 'lists', label: 'Lists', icon: ListPlus },
          { key: 'templates', label: 'Templates', icon: LayoutTemplate },
        ]}
      />

      <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-4">
          {section === 'templates' && (
            <SectionCard
              title="Start from a template"
              icon={LayoutTemplate}
              tone="violet"
              caption={`Sensible settings for what you practise. Nothing medical is made required.${props.customised.length > 0 ? ` ${props.customised.length} field${props.customised.length === 1 ? '' : 's'} you set yourself ${props.customised.length === 1 ? 'is' : 'are'} kept unless you choose to replace them.` : ''}`}
            >
              <ul className="grid gap-3 md:grid-cols-3">
                {props.templates.map((option) => (
                  <li key={option.key} className="flex flex-col justify-between gap-3 rounded-[18px] border border-[#E6EFED] p-3.5">
                    <div>
                      <p className="text-[14px] font-bold">{option.label}</p>
                      <p className="mt-0.5 text-[12.5px] text-[#6E6E73]">{option.description}</p>
                    </div>
                    <PButton onClick={() => applyTemplate(option.key)} loading={template === option.key} disabled={template !== null || dirty}>
                      Apply
                    </PButton>
                  </li>
                ))}
              </ul>
              <div className="mt-3 space-y-2">
                {props.customised.length > 0 && <Checkbox checked={replaceCustomised} onCheckedChange={setReplaceCustomised} label="Also replace the fields I have set myself" />}
                {dirty && <Notice tone="amber">Save or undo your field changes before applying a template.</Notice>}
              </div>
            </SectionCard>
          )}

          {section === 'fields' && (
            <SectionCard title="Fields" icon={ListChecks} tone="teal" caption="Required, optional or hidden; then where each shows and for whom.">
              <FieldEditor props={props} draft={draft} onChange={(field, definition) => setDraft((current) => ({ ...current, [field]: definition }))} onMove={move} />
              <div className="apple-card sticky bottom-[calc(env(safe-area-inset-bottom)+88px)] lg:bottom-3 z-10 mt-4 flex flex-wrap items-center gap-2 rounded-[18px] p-3">
                <p className="mr-auto px-1 text-[13px] font-semibold text-[#6E6E73]">{dirty ? `${changed.length} unsaved change${changed.length === 1 ? '' : 's'}` : 'Everything is saved.'}</p>
                <PButton variant="ghost" icon={RotateCcw} onClick={() => setDraft(props.fields)} disabled={!dirty || saving}>
                  Undo
                </PButton>
                <PButton variant="primary" icon={Save} onClick={save} loading={saving} disabled={!dirty || saving}>
                  {saving ? 'Saving…' : 'Save changes'}
                </PButton>
              </div>
            </SectionCard>
          )}

          {section === 'safety' && (
            <SectionCard title="Allergies and alerts" icon={ShieldAlert} tone="rose" caption="These take effect as you choose them.">
              <div className="space-y-4">
                <div>
                  <p className="mb-1 text-[13px] font-bold">Ask whether the patient has allergies</p>
                  <p className="mb-1.5 text-[12.5px] text-[#6E6E73]">Required means reception records allergies or ticks “No known allergies”. “Not asked yet” stays different from “none”.</p>
                  <ChoiceChips label="Ask about allergies" options={ASK_STATES} value={props.quick_care.allergy_status} onChange={(state) => quickCare({ allergy_status: state as PatientFormProps['quick_care']['allergy_status'] })} />
                </div>
                <Switch checked={props.quick_care.alerts} onCheckedChange={(alerts) => quickCare({ alerts })} label="Offer team alerts at registration" description="Fall risk, needs assistance and the like: for the team, never a diagnosis." />
                {props.quick_care.alerts && (
                  <div>
                    <p className="mb-1.5 text-[13px] font-bold">Who may set team alerts</p>
                    <MultiChoiceChips label="Who may set team alerts" options={props.roles.map((role) => ({ value: role, label: role }))} value={props.quick_care.alert_roles} onChange={(roles) => quickCare({ alert_roles: roles })} noneLabel="Everyone who registers" size="sm" />
                  </div>
                )}
                <Switch
                  checked={props.quick_care.conditions_from_catalogue}
                  onCheckedChange={(conditionsFromCatalogue) => quickCare({ conditions_from_catalogue: conditionsFromCatalogue })}
                  label="Record medical conditions only from the clinic's list"
                  description="A condition typed by name is refused unless it is on the list; conditions already recorded stay. Add your own under Lists."
                />
              </div>
            </SectionCard>
          )}

          {section === 'lists' && (
            <SectionCard title="Lists" icon={ListPlus} tone="blue" caption="What can be picked while registering.">
              <ListsEditor props={props} />
            </SectionCard>
          )}
        </div>

        <div className="min-w-0 xl:sticky xl:top-4">
          <SectionCard title="Preview" icon={Eye} tone="slate" caption={dirty ? 'Showing your unsaved changes.' : 'As your team sees it.'}>
            <Preview props={props} draft={draft} allergyStatus={props.quick_care.allergy_status} />
          </SectionCard>
        </div>
      </div>
    </div>
  );
}
