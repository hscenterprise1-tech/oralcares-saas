import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Activity, BellRing, ClipboardList, HeartPulse, Pill, Plus, Scissors, ShieldAlert, Users, type LucideIcon } from 'lucide-react';
import { ChoiceChips } from '@/clinic';
import { ClinicHttpError, requestJson } from '@/clinic/http';
import { Chip, EmptyBlock, ErrorBlock, FOCUS, PButton, Tile, type Tone } from '@/clinic/patients/kit';
import { MultiChoiceChips } from '@/clinic/ui/ChoiceChips';
import { Input, Switch } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import type { ListItem, ListKind, PatientFormProps } from './types';

const KINDS: { kind: ListKind; label: string; icon: LucideIcon; tone: Tone; hint: string }[] = [
  { kind: 'visit_reason', label: 'Visit reasons', icon: ClipboardList, tone: 'teal', hint: 'What reception can pick as the reason for today’s visit: the patient’s words, never a diagnosis.' },
  { kind: 'condition', label: 'Medical history', icon: HeartPulse, tone: 'rose', hint: 'Conditions offered as taps. High and critical ones raise a safety alert on the patient.' },
  { kind: 'allergy', label: 'Allergies', icon: ShieldAlert, tone: 'amber', hint: 'Allergies offered as taps. Every allergy raises a safety alert.' },
  { kind: 'medication', label: 'Medications', icon: Pill, tone: 'blue', hint: 'Common medications offered as taps; staff can always type another.' },
  { kind: 'surgery', label: 'Past surgery', icon: Scissors, tone: 'violet', hint: 'Operations offered as taps; staff can always type another.' },
  { kind: 'family_history', label: 'Family history', icon: Users, tone: 'green', hint: 'Conditions in the patient’s family.' },
  { kind: 'alert', label: 'Team alerts', icon: BellRing, tone: 'slate', hint: 'Operational flags such as fall risk: for the team, never a diagnosis.' },
];

const ASK_STATES = [
  { value: 'required', label: 'Required' },
  { value: 'optional', label: 'Optional' },
  { value: 'hidden', label: 'Not asked' },
];

/**
 * The clinic's lists, one at a time: switch an item on or off, keep it for
 * some modules only, or add the clinic's own. Each change is saved at once
 * through the catalogue endpoints (audited); nothing is deleted. The visit
 * reason list also says whether a reason is asked at check-in.
 */
export function ListsEditor({ props }: { props: PatientFormProps }) {
  const [kind, setKind] = useState<ListKind>('visit_reason');
  const [lists, setLists] = useState(props.lists);
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [name, setName] = useState('');
  const url = (key?: string) => props.links.catalogue.replace('__KIND__', kind) + (key ? `/${encodeURIComponent(key)}` : '');
  const offered = (of: ListKind) => (lists[of] ?? []).filter((item) => !item.archived);
  const items = offered(kind).sort((a, b) => a.position - b.position);
  const current = KINDS.find((entry) => entry.kind === kind)!;

  const save = async (key: string | null, body: Record<string, unknown>) => {
    setBusy(key ?? 'new');
    setError(null);
    try {
      const response = await requestJson<{ items: ListItem[] }>(key ? 'PUT' : 'POST', url(key ?? undefined), { body });
      setLists((all) => ({ ...all, [kind]: response.items }));
      if (!key) {
        setName('');
      }
    } catch (failure) {
      const message = failure instanceof ClinicHttpError ? ((failure.body as { message?: string } | null)?.message ?? null) : null;
      setError(message ?? 'That change was not saved. Check the connection and try again.');
    } finally {
      setBusy(null);
    }
  };

  const add = (event: FormEvent) => {
    event.preventDefault();
    if (name.trim() !== '') {
      void save(null, { name: name.trim() });
    }
  };

  return (
    <div className="space-y-4">
      <div role="tablist" aria-label="Lists" className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        {KINDS.map((entry) => (
          <button
            key={entry.kind}
            type="button"
            role="tab"
            aria-selected={kind === entry.kind}
            onClick={() => {
              setKind(entry.kind);
              setError(null);
            }}
            className={cn('flex min-w-0 items-center gap-2.5 rounded-[18px] border p-2.5 text-left', FOCUS, kind === entry.kind ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#E6EFED] hover:bg-[#FAFDFC]')}
          >
            <Tile icon={entry.icon} tone={entry.tone} size="sm" />
            <span className="min-w-0">
              <span className="block text-[13px] font-bold leading-4">{entry.label}</span>
              <span className="text-[12px] text-[#6E6E73]">{offered(entry.kind).filter((item) => item.enabled).length} offered</span>
            </span>
          </button>
        ))}
      </div>

      <div role="tabpanel" aria-label={current.label} className="space-y-3">
        <p className="text-[13px] text-[#6E6E73]">{current.hint}</p>

        {kind === 'visit_reason' && (
          <div className="rounded-[18px] bg-[#F6F9F9] p-3.5">
            <p className="mb-1.5 text-[13px] font-bold">Ask the reason at check-in</p>
            <ChoiceChips label="Ask the reason at check-in" options={ASK_STATES} value={props.visit_reason} onChange={(state) => router.put(props.links.check_in, { visit_reason: state }, { preserveScroll: true })} />
          </div>
        )}

        <form onSubmit={add} className="flex flex-wrap items-end gap-2">
          <div className="min-w-0 flex-1">
            <label htmlFor="pf-list-add" className="mb-1.5 block text-[13px] font-bold">
              Add to {current.label.toLowerCase()}
            </label>
            <Input id="pf-list-add" value={name} maxLength={120} onChange={(event) => setName(event.target.value)} placeholder="Name" />
          </div>
          <PButton type="submit" variant="primary" icon={Plus} loading={busy === 'new'} disabled={name.trim() === '' || busy !== null}>
            Add
          </PButton>
        </form>

        {error && <ErrorBlock>{error}</ErrorBlock>}

        {items.length === 0 ? (
          <EmptyBlock icon={Activity} tone="slate" title="Nothing in this list yet">
            Add the first item above.
          </EmptyBlock>
        ) : (
          <ul className="grid gap-2.5 md:grid-cols-2">
            {items.map((item) => (
              <li key={item.key} className={cn('flex min-w-0 flex-col gap-2 rounded-[18px] border border-[#E6EFED] p-3', !item.enabled && 'bg-[#F8FAFA]')}>
                <div className="flex items-center gap-3">
                  <p className={cn('flex min-w-0 flex-1 flex-wrap items-center gap-1.5 text-[13.5px] font-bold', !item.enabled && 'text-[#6E6E73]')}>
                    {item.name}
                    {item.custom && <Chip tone="violet">Your own</Chip>}
                  </p>
                  <Switch checked={item.enabled} disabled={busy === item.key} onCheckedChange={(enabled) => void save(item.key, { enabled })} aria-label={`Offer ${item.name}`} />
                </div>
                {props.modules.length > 1 && item.enabled && (
                  <MultiChoiceChips
                    label={`${item.name}: for which modules`}
                    options={props.modules.map((module) => ({ value: module.key, label: module.label }))}
                    value={item.specialty_keys}
                    onChange={(specialty_keys) => void save(item.key, { specialty_keys })}
                    noneLabel="All modules"
                    size="sm"
                  />
                )}
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
