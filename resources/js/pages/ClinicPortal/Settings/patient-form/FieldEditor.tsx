import { useState } from 'react';
import { ArrowDown, ArrowUp, Check, ContactRound, HeartPulse, Lock, MapPin, Monitor, PanelsTopLeft, Settings2, Stethoscope, UserRound, type LucideIcon } from 'lucide-react';
import { Chip, FOCUS, GroupLabel, PatientDialog, PButton, Tile, type Tone } from '@/clinic/patients/kit';
import { MultiChoiceChips } from '@/clinic/ui/ChoiceChips';
import { Field, Input } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { normalised, type FieldDefinition, type PatientFormProps } from './types';

/** The configurable fields, grouped as an owner thinks of them, with the forms' own wording. */
export const FIELD_GROUPS: { key: string; title: string; icon: LucideIcon; tone: Tone; note?: string; fields: [string, string][] }[] = [
  { key: 'identity', title: 'Identity', icon: UserRound, tone: 'teal', fields: [['last_name', 'Last name'], ['gender', 'Gender'], ['date_of_birth', 'Date of birth'], ['blood_group', 'Blood group']] },
  { key: 'contact', title: 'Contact', icon: ContactRound, tone: 'blue', fields: [['alternate_phone', 'Alternate mobile'], ['email', 'Email'], ['emergency_contact', 'Emergency contact'], ['referral_source', 'How they heard about you']] },
  {
    key: 'address',
    title: 'Address',
    icon: MapPin,
    tone: 'violet',
    note: 'A part you have not set follows the address line.',
    fields: [['address', 'Address line'], ['address_locality', 'Locality / area'], ['address_city', 'City'], ['address_state', 'State'], ['address_pincode', 'PIN / postal code'], ['address_country', 'Country']],
  },
  {
    key: 'medical',
    title: 'Medical and safety',
    icon: HeartPulse,
    tone: 'rose',
    note: 'Recorded by staff allowed to record clinical details. Hiding a list never removes what is already recorded.',
    fields: [['medical_conditions', 'Medical history'], ['allergies', 'Allergies'], ['medications', 'Current medications'], ['surgical_history', 'Past surgery'], ['family_history', 'Family history']],
  },
  { key: 'visit', title: 'Visit', icon: Stethoscope, tone: 'amber', fields: [['doctor_id', 'Assigned doctor']] },
];

const STATES: { value: FieldDefinition['state']; label: string; on: string }[] = [
  { value: 'required', label: 'Required', on: 'bg-[#BE123C] text-white' },
  { value: 'optional', label: 'Optional', on: 'bg-[#0F766E] text-white' },
  { value: 'hidden', label: 'Hidden', on: 'bg-[#475569] text-white' },
];

/**
 * Every configurable field, a group at a time: required, optional or hidden at
 * a tap, with the screens it shows on; labels, help, modules, roles and order
 * are in the field's own settings. The fields that cannot be changed are
 * listed first, with why.
 */
export function FieldEditor({
  props,
  draft,
  onChange,
  onMove,
}: {
  props: PatientFormProps;
  draft: Record<string, FieldDefinition>;
  onChange: (field: string, definition: FieldDefinition) => void;
  onMove: (field: string, direction: -1 | 1, group: string[]) => void;
}) {
  const [groupKey, setGroupKey] = useState(FIELD_GROUPS[0].key);
  const [editing, setEditing] = useState<string | null>(null);
  const orderedOf = (group: (typeof FIELD_GROUPS)[number]) => group.fields.filter(([field]) => draft[field]).sort((a, b) => draft[a[0]].order - draft[b[0]].order);
  const groups = FIELD_GROUPS.filter((group) => orderedOf(group).length > 0);
  const group = groups.find((item) => item.key === groupKey) ?? groups[0];
  const ordered = group ? orderedOf(group) : [];
  const keys = ordered.map(([key]) => key);
  const label = FIELD_GROUPS.flatMap((item) => item.fields).find(([field]) => field === editing)?.[1] ?? '';

  return (
    <div className="space-y-4">
      <details className="rounded-[18px] bg-[#F6F9F9] px-4 py-3">
        <summary className={cn('flex cursor-pointer items-center gap-2 text-[13.5px] font-bold', FOCUS)}>
          <Lock className="h-4 w-4 text-[#475569]" aria-hidden="true" />
          {props.system_fields.length} fields are always required
        </summary>
        <ul className="mt-2 space-y-1.5">
          {props.system_fields.map((field) => (
            <li key={field.key} className="text-[13px]">
              <b>{field.label}</b> <span className="text-[#6E6E73]">{field.reason}</span>
            </li>
          ))}
        </ul>
      </details>

      <div role="group" aria-label="Field group" className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
        {groups.map((item) => {
          const fields = orderedOf(item);
          const asked = fields.filter(([field]) => draft[field].state !== 'hidden').length;
          const on = group?.key === item.key;

          return (
            <button key={item.key} type="button" aria-pressed={on} onClick={() => setGroupKey(item.key)} className={cn('flex min-w-0 flex-col items-center gap-1.5 rounded-[18px] border px-2 py-3 text-center', FOCUS, on ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#E6EFED] hover:bg-[#FAFDFC]')}>
              <Tile icon={item.icon} tone={item.tone} />
              <span className="text-[13px] font-bold leading-4">{item.title}</span>
              <span className="text-[12px] text-[#6E6E73]">
                {asked} of {fields.length} asked
              </span>
            </button>
          );
        })}
      </div>

      {group && (
        <section aria-label={group.title} className="space-y-2.5">
          <GroupLabel>{group.title}</GroupLabel>
          {group.note && <p className="text-[12.5px] text-[#6E6E73]">{group.note}</p>}
          <ul className="space-y-2.5">
            {ordered.map(([field, defaultLabel], index) => (
              <FieldCard
                key={field}
                defaultLabel={defaultLabel}
                props={props}
                definition={draft[field]}
                onChange={(definition) => onChange(field, normalised(definition))}
                onMove={(direction) => onMove(field, direction, keys)}
                onSettings={() => setEditing(field)}
                first={index === 0}
                last={index === ordered.length - 1}
              />
            ))}
          </ul>
        </section>
      )}

      {editing && draft[editing] && <FieldSettings defaultLabel={label} props={props} definition={draft[editing]} onChange={(definition) => onChange(editing, normalised(definition))} onClose={() => setEditing(null)} />}
    </div>
  );
}

/** A screen the field can show on, switched by pressing it. A required field is on every screen. */
function Screen({ icon: Icon, label, on, locked, onToggle }: { icon: LucideIcon; label: string; on: boolean; locked: boolean; onToggle: () => void }) {
  return (
    <button
      type="button"
      aria-pressed={on}
      disabled={locked}
      onClick={onToggle}
      className={cn('inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3 text-[12.5px] font-bold disabled:opacity-60 [@media(pointer:coarse)]:min-h-11', FOCUS, on ? 'border-[#99D5CC] bg-[#F0FDFA] text-[#0F766E]' : 'border-[#E6EFED] text-[#6E6E73]')}
    >
      {on ? <Check className="h-3.5 w-3.5" aria-hidden="true" /> : <Icon className="h-3.5 w-3.5" aria-hidden="true" />}
      {label}
    </button>
  );
}

function FieldCard({
  defaultLabel,
  props,
  definition,
  onChange,
  onMove,
  onSettings,
  first,
  last,
}: {
  defaultLabel: string;
  props: PatientFormProps;
  definition: FieldDefinition;
  onChange: (definition: FieldDefinition) => void;
  onMove: (direction: -1 | 1) => void;
  onSettings: () => void;
  first: boolean;
  last: boolean;
}) {
  const name = definition.label || defaultLabel;
  const required = definition.state === 'required';
  const hidden = definition.state === 'hidden';
  const limits = [
    definition.specialties ? `Only ${definition.specialties.map((key) => props.modules.find((module) => module.key === key)?.label ?? key).join(', ')}` : null,
    definition.visible_roles ? `Seen by ${definition.visible_roles.join(', ')}` : null,
    definition.editable_roles ? `Changed by ${definition.editable_roles.join(', ')}` : null,
  ].filter(Boolean);
  const arrow = cn('grid h-9 w-9 place-items-center rounded-full border border-[#D6E7E4] bg-white hover:bg-[#F6FDFB] disabled:opacity-35 [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11', FOCUS);

  return (
    <li className={cn('rounded-[18px] border border-[#E6EFED] p-3.5', hidden && 'bg-[#F8FAFA]')}>
      <div className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1 basis-[160px]">
          <p className={cn('break-words text-[14.5px] font-bold', hidden && 'text-[#6E6E73]')}>{name}</p>
          {definition.label && <p className="text-[12px] text-[#6E6E73]">Usually “{defaultLabel}”</p>}
          {!hidden && limits.length > 0 && (
            <p className="mt-1 flex flex-wrap gap-1">
              {limits.map((text) => (
                <Chip key={text} tone="violet">
                  {text}
                </Chip>
              ))}
            </p>
          )}
        </div>
        <div role="radiogroup" aria-label={`${name}: required, optional or hidden`} className="inline-flex gap-1 rounded-full bg-[#EEF4F3] p-1">
          {STATES.map((state) => (
            <button
              key={state.value}
              type="button"
              role="radio"
              aria-checked={definition.state === state.value}
              onClick={() => onChange({ ...definition, state: state.value })}
              className={cn('min-h-9 rounded-full px-3 text-[12.5px] font-bold [@media(pointer:coarse)]:min-h-11', FOCUS, definition.state === state.value ? state.on : 'text-[#475569] hover:bg-white')}
            >
              {state.label}
            </button>
          ))}
        </div>
      </div>
      <div className="mt-2.5 flex flex-wrap items-center gap-2 border-t border-[#EEF4F3] pt-2.5">
        {hidden ? (
          <span className="mr-auto text-[12.5px] text-[#6E6E73]">Not asked anywhere</span>
        ) : (
          <span className="mr-auto flex flex-wrap gap-1.5">
            <Screen icon={PanelsTopLeft} label="Reception popup" on={definition.new_case} locked={required} onToggle={() => onChange({ ...definition, new_case: !definition.new_case })} />
            <Screen icon={Monitor} label="Full page" on={definition.full_page} locked={required} onToggle={() => onChange({ ...definition, full_page: !definition.full_page })} />
          </span>
        )}
        <button type="button" className={arrow} disabled={first} onClick={() => onMove(-1)} aria-label={`Move ${name} up`}>
          <ArrowUp className="h-4 w-4" aria-hidden="true" />
        </button>
        <button type="button" className={arrow} disabled={last} onClick={() => onMove(1)} aria-label={`Move ${name} down`}>
          <ArrowDown className="h-4 w-4" aria-hidden="true" />
        </button>
        <PButton variant="small" icon={Settings2} onClick={onSettings} aria-label={`Settings for ${name}`}>
          Settings
        </PButton>
      </div>
    </li>
  );
}

/** Changes go into the same draft as the cards; nothing is saved until "Save changes". */
function FieldSettings({ defaultLabel, props, definition, onChange, onClose }: { defaultLabel: string; props: PatientFormProps; definition: FieldDefinition; onChange: (definition: FieldDefinition) => void; onClose: () => void }) {
  const patch = (changes: Partial<FieldDefinition>) => onChange({ ...definition, ...changes });
  const roleOptions = props.roles.map((role) => ({ value: role, label: role }));
  const box = 'space-y-2 rounded-[18px] border border-[#E6EFED] p-3.5';

  return (
    <PatientDialog
      title={definition.label || defaultLabel}
      description="Kept with your other changes until you press Save changes."
      icon={Settings2}
      size="lg"
      onClose={onClose}
      footer={
        <PButton variant="primary" onClick={onClose}>
          Done
        </PButton>
      }
    >
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Your label" htmlFor="pf-field-label" hint={`Blank uses “${defaultLabel}”`}>
          <Input id="pf-field-label" value={definition.label ?? ''} maxLength={props.limits.label} onChange={(event) => patch({ label: event.target.value || null })} placeholder={defaultLabel} />
        </Field>
        <Field label="Help text (optional)" htmlFor="pf-field-help" hint="Shown under the field">
          <Input id="pf-field-help" value={definition.help ?? ''} maxLength={props.limits.help} onChange={(event) => patch({ help: event.target.value || null })} />
        </Field>
      </div>
      {props.modules.length > 1 && (
        <div className={box}>
          <GroupLabel>For which modules</GroupLabel>
          <MultiChoiceChips label="For which modules" options={props.modules.map((module) => ({ value: module.key, label: module.label }))} value={definition.specialties} onChange={(specialties) => patch({ specialties })} noneLabel="All modules" size="sm" />
        </div>
      )}
      <div className={box}>
        <GroupLabel>Who sees it</GroupLabel>
        <MultiChoiceChips label="Who sees it" options={roleOptions} value={definition.visible_roles} onChange={(roles) => patch({ visible_roles: roles })} noneLabel="Everyone" size="sm" />
      </div>
      <div className={box}>
        <GroupLabel>Who can change it</GroupLabel>
        <MultiChoiceChips label="Who can change it" options={roleOptions} value={definition.editable_roles} onChange={(roles) => patch({ editable_roles: roles })} noneLabel="Everyone who sees it" size="sm" />
      </div>
    </PatientDialog>
  );
}
