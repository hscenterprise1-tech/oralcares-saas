import { Plus, X } from 'lucide-react';
import { cn } from '@/lib/utils';

export const QUICK_ALLERGIES = ['Penicillin', 'Local anaesthetic', 'Latex', 'Painkillers (NSAIDs)', 'Sulfa drugs'];

/** A list of names typed one at a time, with one-tap picks. */
export function NameList({ label, hint, values, onChange, typed, onType, quick = [], tone, disabled, commitOnBlur = false }: {
    label: string; hint: string; values: string[]; onChange: (values: string[]) => void; typed: string; onType: (value: string) => void;
    quick?: string[]; tone: string; disabled: boolean;
    /** For forms that read `values` alone on submit: a name left in the box is added when the box is left. */
    commitOnBlur?: boolean;
}) {
    const add = (name: string) => {
        const clean = name.trim();
        if (clean && !values.some((value) => value.toLowerCase() === clean.toLowerCase())) {
            onChange([...values, clean]);
        }
    };
    const addTyped = () => {
        add(typed);
        onType('');
    };
    const left = quick.filter((name) => !values.some((value) => value.toLowerCase() === name.toLowerCase()));
    const id = `names-${label.toLowerCase().replace(/\s+/g, '-')}`;

    return (
        <div>
            <label htmlFor={id} className="block text-[12.5px] font-bold text-[#0B2545]">{label}</label>
            <div className="mt-1.5 flex gap-2">
                <input
                    id={id}
                    value={typed}
                    maxLength={160}
                    disabled={disabled}
                    placeholder={hint}
                    onChange={(event) => onType(event.target.value)}
                    onBlur={commitOnBlur ? addTyped : undefined}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            addTyped();
                        }
                    }}
                    className="h-11 min-w-0 flex-1 rounded-xl border border-[#E2E4F6] bg-white px-3.5 text-[13.5px] text-[#0B2545] placeholder:text-[#64748B] focus:border-[#0B7A75] focus:outline-none focus:ring-2 focus:ring-[#0B7A75]/20"
                />
                <button type="button" disabled={disabled || !typed.trim()} onClick={addTyped} className="inline-flex h-11 shrink-0 items-center gap-1.5 rounded-full bg-[#EEE8FE] px-4 text-[13px] font-bold text-[#6D28D9] disabled:opacity-40">
                    <Plus className="h-3.5 w-3.5" aria-hidden="true" /> Add
                </button>
            </div>
            {values.length > 0 && (
                <ul className="mt-2 flex flex-wrap gap-1.5">
                    {values.map((value) => (
                        <li key={value} className={cn('inline-flex max-w-full items-center gap-1.5 rounded-full py-1 pl-3 pr-1.5 text-[12.5px] font-semibold [overflow-wrap:anywhere]', tone)}>
                            {value}
                            <button type="button" disabled={disabled} aria-label={`Remove ${value}`} onClick={() => onChange(values.filter((item) => item !== value))} className="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-white/70">
                                <X className="h-3 w-3" aria-hidden="true" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {left.length > 0 && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                    {left.map((name) => (
                        <button key={name} type="button" disabled={disabled} onClick={() => add(name)} className="rounded-full border border-dashed border-[#B9C6D8] px-2.5 py-1 text-[12px] font-semibold text-[#4A5B73] hover:bg-[#F1F6FA]">
                            + {name}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
