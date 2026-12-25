import { useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import { Chip, ErrorBlock, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { Field, Input } from '@/clinic/ui/controls';

export interface Kind {
  type: string;
  label: string;
  allowed: number;
  used: number;
  left: number;
}

export interface Balances {
  mine: Kind[];
  team: { id: number; name: string; kinds: Kind[] }[];
  /** Days a year for each kind; null for anyone but the owner. */
  allowance: Record<string, number> | null;
  save_url: string | null;
}

/** How much leave is left this year: my own, the team's, and the owner's yearly numbers. */
export function LeaveLeft({ balances, leaveTypes }: { balances: Balances; leaveTypes: Record<string, string> }) {
  const [editing, setEditing] = useState(false);
  const [team, setTeam] = useState(false);
  const canSet = balances.save_url !== null;

  if (balances.mine.length === 0 && balances.team.length === 0 && !canSet) {
    return null;
  }

  return (
    <SectionCard
      title="Leave left this year"
      icon={CalendarClock}
      tone="violet"
      actions={
        <>
          {balances.team.length > 0 && <PButton variant="small" onClick={() => setTeam(true)}>See everyone</PButton>}
          {canSet && <PButton variant="small" onClick={() => setEditing(true)}>Set days per year</PButton>}
        </>
      }
    >
      {balances.mine.length === 0 ? (
        <p className="rounded-2xl bg-[#F6F9F9] px-4 py-3 text-[13px] text-[#475569]">
          {balances.team.length === 0 ? 'Say how many days of leave each person gets in a year, and what is left is counted for you.' : 'Open “See everyone” for the team’s days.'}
        </p>
      ) : (
        <ul className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
          {balances.mine.map((kind) => (
            <li key={kind.type} className="rounded-[18px] border border-[#E6EFED] p-3.5">
              <p className="text-[13px] font-bold">{kind.label}</p>
              <p className="mt-1 text-[24px] font-bold leading-7 tabular-nums text-[#0F766E]">{kind.left}</p>
              <p className="text-[12px] text-[#6E6E73]">
                your days left · {kind.used} of {kind.allowed} used
              </p>
              <span className="mt-2 block h-2 overflow-hidden rounded-full bg-[#EEF4F3]" aria-hidden="true">
                <span className="block h-full rounded-full bg-[#0F766E]" style={{ width: `${Math.max(0, Math.min(100, Math.round((kind.left / Math.max(kind.allowed, 1)) * 100)))}%` }} />
              </span>
            </li>
          ))}
        </ul>
      )}

      {team && (
        <PatientDialog title="Everyone’s leave left" description="Approved leave taken this year, out of the yearly days." icon={CalendarClock} tone="violet" size="lg" onClose={() => setTeam(false)} footer={<PButton onClick={() => setTeam(false)}>Close</PButton>}>
          <ul className="space-y-2">
            {balances.team.map((person) => (
              <li key={person.id} className="flex flex-wrap items-center gap-2 rounded-[18px] border border-[#E6EFED] p-3">
                <p className="min-w-0 flex-1 basis-40 truncate text-[14px] font-bold">{person.name}</p>
                {person.kinds.map((kind) => (
                  <Chip key={kind.type} tone={kind.left < 0 ? 'rose' : kind.left === 0 ? 'amber' : 'green'}>
                    {kind.label}: {kind.left < 0 ? `${-kind.left} extra` : `${kind.left} of ${kind.allowed} left`}
                  </Chip>
                ))}
              </li>
            ))}
          </ul>
        </PatientDialog>
      )}
      {editing && balances.save_url && <AllowanceDialog url={balances.save_url} allowance={balances.allowance ?? {}} leaveTypes={leaveTypes} onClose={() => setEditing(false)} />}
    </SectionCard>
  );
}

function AllowanceDialog({ url, allowance, leaveTypes, onClose }: { url: string; allowance: Record<string, number>; leaveTypes: Record<string, string>; onClose: () => void }) {
  const kinds = Object.entries(leaveTypes).filter(([key]) => key !== 'unpaid');
  const [days, setDays] = useState<Record<string, string>>(() => Object.fromEntries(kinds.map(([key]) => [key, allowance[key] ? String(allowance[key]) : ''])));
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const save = () =>
    router.put(url, { days }, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: onClose,
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not saved.'),
    });

  return (
    <PatientDialog
      title="Leave days in a year"
      description="For each person. Leave a box empty if that kind has no limit."
      icon={CalendarClock}
      tone="violet"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" onClick={save} loading={busy}>
            Save
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      <div className="grid gap-3 sm:grid-cols-2">
        {kinds.map(([key, label]) => (
          <Field key={key} label={label} htmlFor={`lv-days-${key}`}>
            <Input id={`lv-days-${key}`} type="number" min={0} max={365} inputMode="numeric" value={days[key]} onChange={(event) => setDays({ ...days, [key]: event.target.value })} />
          </Field>
        ))}
      </div>
    </PatientDialog>
  );
}
