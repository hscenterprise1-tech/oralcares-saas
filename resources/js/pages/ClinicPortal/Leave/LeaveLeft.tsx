import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/clinic/ui/Button';
import { Field, Input } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { cn } from '@/lib/utils';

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

const TONES = ['from-teal-500 to-emerald-600', 'from-sky-500 to-blue-600', 'from-violet-500 to-purple-600', 'from-amber-500 to-orange-600', 'from-rose-500 to-pink-600'];

/** How much leave is left this year: my own as cards, the team's as a list, and the owner's yearly numbers. */
export function LeaveLeft({ balances, leaveTypes }: { balances: Balances; leaveTypes: Record<string, string> }) {
  const [editing, setEditing] = useState(false);
  const [team, setTeam] = useState(false);
  const canSet = balances.save_url !== null;

  if (balances.mine.length === 0 && balances.team.length === 0 && !canSet) {
    return null;
  }

  const empty = balances.mine.length === 0 && balances.team.length === 0;

  return (
    <section aria-label="Leave left this year" className="mb-5">
      <div className="mb-2 flex flex-wrap items-center gap-2">
        <h2 className="text-[14px] font-bold text-cx-nav-ink">Leave left this year</h2>
        <div className="ml-auto flex gap-2">
          {balances.team.length > 0 && <Button size="sm" onClick={() => setTeam(true)}>See everyone</Button>}
          {canSet && <Button size="sm" onClick={() => setEditing(true)}>Set days per year</Button>}
        </div>
      </div>
      {empty ? (
        <p className="rounded-2xl border border-dashed border-cx-line bg-white px-4 py-3 text-[13px] text-cx-text-2">
          Say how many days of leave each person gets in a year, and what is left is counted for you.
        </p>
      ) : (
        <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          {balances.mine.map((kind, index) => (
            <li key={kind.type} className={cn('rounded-2xl bg-gradient-to-br p-4 text-white shadow-cx-card', TONES[index % TONES.length])}>
              <p className="text-[12.5px] font-semibold">{kind.label}</p>
              <p className="mt-1 text-[26px] font-bold leading-none tabular-nums">{kind.left}</p>
              <p className="mt-1 text-[12px]">your days left · {kind.used} of {kind.allowed} used</p>
            </li>
          ))}
        </ul>
      )}

      {team && (
        <Modal open onOpenChange={(open) => !open && setTeam(false)} size="lg" title="Everyone's leave left" description="Approved leave taken this year, out of the yearly days." footer={<Button onClick={() => setTeam(false)}>Close</Button>}>
          <ul className="divide-y divide-cx-line/60">
            {balances.team.map((person) => (
              <li key={person.id} className="flex flex-wrap items-center gap-2 py-3">
                <p className="min-w-0 flex-1 basis-40 truncate text-[14px] font-semibold text-cx-nav-ink">{person.name}</p>
                {person.kinds.map((kind) => (
                  <span key={kind.type} className={cn('rounded-full px-2.5 py-1 text-[12px] font-semibold', kind.left < 0 ? 'bg-cx-rose-bg text-cx-rose-ink' : kind.left === 0 ? 'bg-cx-amber-bg text-cx-amber-ink' : 'bg-cx-green-bg text-cx-green-ink')}>
                    {kind.label}: {kind.left < 0 ? `${-kind.left} extra` : `${kind.left} of ${kind.allowed} left`}
                  </span>
                ))}
              </li>
            ))}
          </ul>
        </Modal>
      )}
      {editing && balances.save_url && <AllowanceDialog url={balances.save_url} allowance={balances.allowance ?? {}} leaveTypes={leaveTypes} onClose={() => setEditing(false)} />}
    </section>
  );
}

function AllowanceDialog({ url, allowance, leaveTypes, onClose }: { url: string; allowance: Record<string, number>; leaveTypes: Record<string, string>; onClose: () => void }) {
  const kinds = Object.entries(leaveTypes).filter(([key]) => key !== 'unpaid');
  const [days, setDays] = useState<Record<string, string>>(() => Object.fromEntries(kinds.map(([key]) => [key, allowance[key] ? String(allowance[key]) : ''])));
  const [busy, setBusy] = useState(false);
  const save = () => router.put(url, { days }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose });

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="md"
      title="Leave days in a year"
      description="For each person. Leave a box empty if that kind has no limit."
      footer={<><Button onClick={onClose} disabled={busy}>Cancel</Button><Button tone="primary" onClick={save} loading={busy}>Save</Button></>}
    >
      <div className="grid gap-4 sm:grid-cols-2">
        {kinds.map(([key, label]) => (
          <Field key={key} label={label} htmlFor={`lv-days-${key}`}>
            <Input id={`lv-days-${key}`} type="number" min={0} max={365} inputMode="numeric" value={days[key]} onChange={(e) => setDays({ ...days, [key]: e.target.value })} />
          </Field>
        ))}
      </div>
    </Modal>
  );
}
