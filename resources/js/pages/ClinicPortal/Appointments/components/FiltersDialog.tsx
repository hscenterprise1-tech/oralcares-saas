import { useEffect, useState } from 'react';
import { SlidersHorizontal } from 'lucide-react';
import { FOCUS, GroupLabel, PatientDialog, PButton } from '@/clinic/patients/kit';
import { Field, Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { statusStyle } from '../lib/status';
import type { CalendarProps, Filters, StatusValue } from '../lib/types';

/** Narrow the calendar by status and service. The doctor has their own control. */
export function FiltersDialog({ open, onOpenChange, props, onApply }: { open: boolean; onOpenChange: (open: boolean) => void; props: CalendarProps; onApply: (filters: Filters) => void }) {
  const [draft, setDraft] = useState<Filters>(props.filters);

  useEffect(() => {
    if (open) {
      setDraft(props.filters);
    }
  }, [open, props.filters]);

  if (!open) {
    return null;
  }

  const toggleStatus = (status: StatusValue) => setDraft((current) => ({ ...current, statuses: current.statuses.includes(status) ? current.statuses.filter((value) => value !== status) : [...current.statuses, status] }));

  return (
    <PatientDialog
      title="Filter appointments"
      icon={SlidersHorizontal}
      onClose={() => onOpenChange(false)}
      footer={
        <>
          <PButton variant="ghost" onClick={() => onApply({ ...draft, service_id: null, statuses: [] })}>
            Clear
          </PButton>
          <PButton variant="primary" onClick={() => onApply(draft)}>
            Show
          </PButton>
        </>
      }
    >
      <fieldset className="space-y-2">
        <legend className="mb-2">
          <GroupLabel>Status</GroupLabel>
        </legend>
        <div className="flex flex-wrap gap-1.5">
          {props.options.statuses.map((option) => {
            const on = draft.statuses.includes(option.value as StatusValue);

            return (
              <button
                key={option.value}
                type="button"
                aria-pressed={on}
                onClick={() => toggleStatus(option.value as StatusValue)}
                className={cn('inline-flex min-h-11 items-center gap-1.5 rounded-full border px-3.5 text-[13px] font-bold sm:min-h-10', FOCUS, on ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7E4] bg-white')}
              >
                <span className={cn('h-2.5 w-2.5 rounded-full', statusStyle(option.value).dot)} aria-hidden="true" />
                {option.label}
              </button>
            );
          })}
        </div>
      </fieldset>
      <Field label="Service" htmlFor="fl-service">
        <Select
          id="fl-service"
          value={draft.service_id === null ? '' : String(draft.service_id)}
          onChange={(event) => setDraft({ ...draft, service_id: event.target.value ? Number(event.target.value) : null })}
          options={[{ value: '', label: 'Any service' }, ...props.services.map((service) => ({ value: String(service.id), label: service.name }))]}
        />
      </Field>
    </PatientDialog>
  );
}

export function activeFilterCount(filters: Filters): number {
  return (filters.service_id ? 1 : 0) + (filters.statuses.length > 0 ? 1 : 0);
}
