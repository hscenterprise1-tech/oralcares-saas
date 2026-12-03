import React from 'react';
import { CrmButton, CrmSelect } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { GROUPS, KINDS, SURFACE, type CalendarEvent, type Group, type Kind } from '../calendar';

export function FilterPanel({
  kinds,
  hidden,
  inPeriod,
  people,
  me,
  person,
  filtered,
  onPerson,
  onToggle,
  onClear,
}: {
  kinds: Kind[];
  hidden: Set<Kind>;
  inPeriod: CalendarEvent[];
  /** Everyone else who has something on the calendar. */
  people: [number, string][];
  me: number;
  person: string;
  filtered: boolean;
  onPerson: (value: string) => void;
  onToggle: (kind: Kind) => void;
  onClear: () => void;
}) {
  const groups = (Object.keys(GROUPS) as Group[])
    .map((group) => ({ group, kinds: (Object.keys(KINDS) as Kind[]).filter((kind) => KINDS[kind].group === group && kinds.includes(kind)) }))
    .filter((entry) => entry.kinds.length > 0);

  return (
    <section aria-label="Filter" className={cn(SURFACE, 'mb-3.5 p-5')}>
      {(people.length > 0 || filtered) && (
        <div className="mb-4 flex flex-wrap items-center gap-2">
          {people.length > 0 && (
            <CrmSelect value={person} onChange={(e) => onPerson(e.target.value)} aria-label="Whose calendar" className="w-auto min-w-[180px]">
              <option value="all">Everyone</option>
              <option value={String(me)}>Only mine</option>
              {people.map(([id, name]) => <option key={id} value={String(id)}>{name}</option>)}
            </CrmSelect>
          )}
          {filtered && <CrmButton size="sm" tone="ghost" onClick={onClear}>Show everything</CrmButton>}
        </div>
      )}

      <div className="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-4">
        {groups.map(({ group, kinds: members }) => (
          <div key={group} role="group" aria-label={GROUPS[group].label}>
            <p className="mb-2 flex items-center gap-1.5 text-[12px] font-semibold text-ovs-crm-text-primary">
              <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: GROUPS[group].dot }} aria-hidden="true" />
              {GROUPS[group].label}
            </p>
            <div className="flex flex-wrap gap-1.5">
              {members.map((kind) => {
                const on = !hidden.has(kind);

                return (
                  <button
                    key={kind}
                    type="button"
                    onClick={() => onToggle(kind)}
                    aria-pressed={on}
                    className={cn(
                      'rounded-full px-2.5 py-1.5 text-[11.5px] font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
                      !on && 'bg-white text-ovs-crm-text-muted line-through ring-1 ring-ovs-crm-border',
                    )}
                    style={on ? { backgroundColor: GROUPS[group].soft, color: GROUPS[group].ink } : undefined}
                  >
                    {KINDS[kind].label}
                    <span className="ml-1.5 tabular-nums opacity-80">{inPeriod.filter((event) => event.kind === kind).length}</span>
                  </button>
                );
              })}
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}
