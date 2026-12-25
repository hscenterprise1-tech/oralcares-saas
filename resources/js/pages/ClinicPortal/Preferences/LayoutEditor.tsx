import { useState } from 'react';
import { ArrowDown, ArrowUp, Maximize2 } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Field, Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { FOCUS } from '@/pages/ClinicPortal/Dashboard/blocks';
import type { WidgetMeta } from '@/pages/ClinicPortal/Dashboard/types';

export type EditableWidget = WidgetMeta & { fixed_width: boolean };

export interface LayoutChoice {
    order: string[];
    hidden: string[];
    wide: string[];
    period: string;
}

const PERIODS = [
    { value: 'today', label: 'Today' },
    { value: '7d', label: 'Last 7 days' },
    { value: '30d', label: 'Last 30 days' },
    { value: 'month', label: 'This month' },
];

/** Which widgets show, in what order, how wide, and the dates analytics open on. Only permitted widgets are listed. */
export function LayoutEditor({ widgets, labels, period, saving, canReset, resetLabel, saveLabel, onSave, onReset }: {
    widgets: EditableWidget[];
    labels: Record<string, string>;
    period: string;
    saving: boolean;
    canReset: boolean;
    resetLabel: string;
    saveLabel: string;
    onSave: (choice: LayoutChoice) => void;
    onReset: () => void;
}) {
    const [items, setItems] = useState(widgets);
    const [days, setDays] = useState(period);

    const change = (id: string, patch: Partial<EditableWidget>) => setItems((current) => current.map((item) => (item.id === id ? { ...item, ...patch } : item)));

    /** Swaps a widget with its neighbour in the same section. */
    const move = (id: string, step: -1 | 1) =>
        setItems((current) => {
            const from = current.findIndex((item) => item.id === id);
            const to = from + step;
            if (from < 0 || !current[to] || current[to].section !== current[from].section) {
                return current;
            }
            const next = [...current];
            [next[from], next[to]] = [next[to], next[from]];

            return next;
        });

    const icon = cn('grid h-10 w-10 shrink-0 place-items-center rounded-full hover:bg-[#F1F5F9] disabled:opacity-30', FOCUS);

    return (
        <form
            className="space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                onSave({
                    order: items.map((item) => item.id),
                    hidden: items.filter((item) => item.hidden).map((item) => item.id),
                    wide: items.filter((item) => item.full && !item.fixed_width).map((item) => item.id),
                    period: days,
                });
            }}
        >
            <div className="apple-card rounded-[22px] p-4">
                <Field label="Analytics open on" htmlFor="layout-period" hint="Today’s figures always show today.">
                    <Select id="layout-period" value={days} onChange={(event) => setDays(event.target.value)} options={PERIODS} />
                </Field>
            </div>

            {Object.entries(labels).map(([section, label]) => {
                const group = items.filter((item) => item.section === section && item.type !== 'setup');

                return group.length === 0 ? null : (
                    <fieldset key={section} className="apple-card rounded-[22px] p-3 sm:p-4">
                        <legend className="sr-only">{label}</legend>
                        <p aria-hidden="true" className="pb-2 text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569]">{label}</p>
                        <ul className="space-y-1.5">
                            {group.map((item, index) => (
                                <li key={item.id} className="flex min-h-12 items-center gap-1 rounded-2xl border border-[#E2E8F0] pl-3.5 pr-1.5">
                                    <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-3 py-2 text-[14px] font-semibold">
                                        <input type="checkbox" checked={!item.hidden} onChange={() => change(item.id, { hidden: !item.hidden })} className="h-5 w-5 shrink-0 accent-[#0F766E]" />
                                        <span className="min-w-0 break-words">{item.name}</span>
                                    </label>
                                    {!item.fixed_width && !['kpi', 'action'].includes(item.type) && (
                                        <button type="button" aria-pressed={item.full} aria-label={`Show ${item.name} full width`} title="Full width on wide screens" onClick={() => change(item.id, { full: !item.full })} className={cn(icon, 'hidden sm:grid', item.full && 'bg-[#CCFBF1] text-[#0F766E]')}>
                                            <Maximize2 className="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    )}
                                    <button type="button" aria-label={`Move ${item.name} up`} disabled={index === 0} onClick={() => move(item.id, -1)} className={icon}>
                                        <ArrowUp className="h-4 w-4" aria-hidden="true" />
                                    </button>
                                    <button type="button" aria-label={`Move ${item.name} down`} disabled={index === group.length - 1} onClick={() => move(item.id, 1)} className={icon}>
                                        <ArrowDown className="h-4 w-4" aria-hidden="true" />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </fieldset>
                );
            })}

            <div className="flex flex-wrap items-center justify-end gap-2">
                {canReset && (
                    <Button tone="ghost" disabled={saving} onClick={onReset}>
                        {resetLabel}
                    </Button>
                )}
                <Button type="submit" tone="primary" loading={saving}>
                    {saveLabel}
                </Button>
            </div>
        </form>
    );
}
