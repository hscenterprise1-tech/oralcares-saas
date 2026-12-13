import { useState } from 'react';
import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';
import { NameList, QUICK_ALLERGIES } from './NameList';

export interface MedicineAllergyData {
    medications: Array<{ label: string }>;
    allergies: Array<{ label: string }>;
    /** "No known allergies", confirmed (distinct from not asked). */
    allergy_none: boolean;
}

/** What a new patient takes and what they react to, asked once at the desk. */
export function MedicinesAndAllergies({ data, onChange, disabled = false }: {
    data: MedicineAllergyData;
    onChange: (patch: Partial<MedicineAllergyData>) => void;
    disabled?: boolean;
}) {
    const [typed, setTyped] = useState({ medicine: '', allergy: '' });
    const medications = data.medications.map((item) => item.label);
    const allergies = data.allergies.map((item) => item.label);
    const none = data.allergy_none && allergies.length === 0;

    return (
        <div className="space-y-3">
            <NameList
                label="Medicines taken"
                hint="e.g. Metformin — press Enter"
                values={medications}
                onChange={(next) => onChange({ medications: next.map((label) => ({ label })) })}
                typed={typed.medicine}
                onType={(medicine) => setTyped((current) => ({ ...current, medicine }))}
                tone="bg-[#FFF1D6] text-[#92500A]"
                disabled={disabled}
                commitOnBlur
            />
            <NameList
                label="Allergies"
                hint="e.g. Penicillin — press Enter"
                values={allergies}
                onChange={(next) => onChange({ allergies: next.map((label) => ({ label })), allergy_none: false })}
                typed={typed.allergy}
                onType={(allergy) => setTyped((current) => ({ ...current, allergy }))}
                quick={QUICK_ALLERGIES}
                tone="bg-[#FFE7EB] text-[#AE1E3A]"
                disabled={disabled}
                commitOnBlur
            />
            {allergies.length === 0 && (
                <button
                    type="button"
                    aria-pressed={none}
                    disabled={disabled}
                    onClick={() => onChange({ allergy_none: !none })}
                    className={cn(
                        'inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 text-[12.5px] font-bold transition-colors',
                        none ? 'border-emerald-400 bg-emerald-50 text-emerald-700' : 'border-[#E2E4F6] bg-white text-slate-700 hover:bg-slate-100/60',
                    )}
                >
                    {none && <Check className="h-3.5 w-3.5" aria-hidden="true" />} No known allergy
                </button>
            )}
        </div>
    );
}
