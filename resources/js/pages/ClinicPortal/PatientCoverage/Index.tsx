import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { History, UserRoundCheck, UserRoundPlus, X } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Chip, EmptyBlock, Hero, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { PatientResults } from '@/pages/ClinicPortal/Dashboard/popups';

interface Cover {
    id: number;
    patient: string;
    uhid: string | null;
    original: string;
    covering: string;
    starts: string;
    ends: string;
    reason: string;
    may: string[];
    state: 'running' | 'upcoming' | 'expired' | 'ended';
    revoke_url: string;
}

interface Props {
    ready: boolean;
    covers: Cover[];
    doctors: { id: number; name: string }[];
    abilities: Record<string, string>;
    patient: { id: number; name: string; uhid: string | null } | null;
    search_url: string;
    store_url: string;
    now: string;
}

const STATE: Record<Cover['state'], [string, Tone]> = {
    running: ['Running', 'green'],
    upcoming: ['Upcoming', 'blue'],
    expired: ['Expired', 'slate'],
    ended: ['Ended early', 'rose'],
};

/** A doctor covering another's patient: who, for how long, why, and what they may do. */
export default function PatientCoverage({ ready, covers, doctors, abilities, patient, search_url, store_url, now }: Props) {
    const [chosen, setChosen] = useState(patient ? { id: patient.id, name: patient.name } : null);
    const [data, setData] = useState({ covering_doctor_id: '', starts_at: now, expires_at: '', reason: '', permissions: Object.keys(abilities) });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sending, setSending] = useState(false);
    const [ending, setEnding] = useState<number | null>(null);

    const set = <K extends keyof typeof data>(key: K, value: (typeof data)[K]) => setData((current) => ({ ...current, [key]: value }));
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.post(
            store_url,
            { ...data, patient_id: chosen?.id ?? '' },
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onError: (found) => setErrors(found),
                onSuccess: () => {
                    setErrors({});
                    setChosen(null);
                    set('reason', '');
                },
            },
        );
    };

    return (
        <ClinicPortalShell title="Doctor cover">
            <div className="space-y-4 pb-10">
                <Hero eyebrow="Clinical" title="Doctor cover" description="Let another doctor treat a patient for a set time. It ends on its own." />

                {!ready ? (
                    <EmptyBlock icon={UserRoundCheck} title="Not set up on this server yet">
                        Doctor cover needs one database update before it can be used.
                    </EmptyBlock>
                ) : (
                    <>
                        <SectionCard title="Give cover" icon={UserRoundPlus} tone="teal">
                        <form onSubmit={submit} className="grid gap-3.5 sm:grid-cols-2">
                            <div className="sm:col-span-2">
                                <p className="pb-1.5 text-[13px] font-bold">Patient</p>
                                {chosen ? (
                                    <div className="flex min-h-12 items-center justify-between gap-3 rounded-2xl border border-[#99E6DA] bg-[#F0FDFA] px-3.5">
                                        <span className="min-w-0 break-words text-[14px] font-semibold">{chosen.name}</span>
                                        <button type="button" onClick={() => setChosen(null)} aria-label="Choose another patient" className="grid h-10 w-10 shrink-0 place-items-center rounded-full hover:bg-white">
                                            <X className="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                ) : (
                                    <PatientResults url={search_url} onPick={(found) => setChosen({ id: found.id, name: found.name })} />
                                )}
                                {errors.patient_id && <p role="alert" className="pt-1 text-[12.5px] text-[#BE123C]">{errors.patient_id}</p>}
                            </div>
                            <Field label="Covering doctor" htmlFor="cover-doctor" error={errors.covering_doctor_id} required className="sm:col-span-2">
                                <Select id="cover-doctor" value={data.covering_doctor_id} onChange={(event) => set('covering_doctor_id', event.target.value)} placeholder="Choose a doctor" options={doctors.map((doctor) => ({ value: String(doctor.id), label: doctor.name }))} />
                            </Field>
                            <Field label="From" htmlFor="cover-from" error={errors.starts_at} required>
                                <Input id="cover-from" type="datetime-local" value={data.starts_at} onChange={(event) => set('starts_at', event.target.value)} />
                            </Field>
                            <Field label="Until" htmlFor="cover-until" error={errors.expires_at} required>
                                <Input id="cover-until" type="datetime-local" min={data.starts_at} value={data.expires_at} onChange={(event) => set('expires_at', event.target.value)} />
                            </Field>
                            <Field label="Reason" htmlFor="cover-reason" error={errors.reason} required className="sm:col-span-2">
                                <Textarea id="cover-reason" maxLength={255} value={data.reason} onChange={(event) => set('reason', event.target.value)} />
                            </Field>
                            <fieldset className="sm:col-span-2">
                                <legend className="pb-1.5 text-[13px] font-bold">What the covering doctor may do</legend>
                                <p className="pb-2 text-[12.5px] text-[#6E6E73]">They can always read the record. Their own role still applies.</p>
                                <div className="grid gap-2 sm:grid-cols-3">
                                    {Object.entries(abilities).map(([key, label]) => (
                                        <label key={key} className="flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl border border-[#E2E8F0] px-3 text-[13px] font-semibold">
                                            <input
                                                type="checkbox"
                                                checked={data.permissions.includes(key)}
                                                onChange={() => set('permissions', data.permissions.includes(key) ? data.permissions.filter((item) => item !== key) : [...data.permissions, key])}
                                                className="h-5 w-5 shrink-0 accent-[#0F766E]"
                                            />
                                            {label}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <div className="flex justify-end sm:col-span-2">
                                <PButton type="submit" variant="primary" loading={sending} disabled={!chosen}>
                                    Give cover
                                </PButton>
                            </div>
                        </form>
                        </SectionCard>

                        <SectionCard title="Covers" icon={History} tone="violet" count={covers.length || null}>
                            <div className="space-y-2.5">
                            {covers.length === 0 && (
                                <EmptyBlock icon={History} tone="violet" title="No cover yet">
                                    Covers you give are listed here.
                                </EmptyBlock>
                            )}
                            {covers.map((cover) => (
                                <article key={cover.id} className="flex flex-col gap-2 rounded-[18px] border border-[#E6EFED] p-3.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="min-w-0 break-words">
                                        <p className="text-[14.5px] font-bold">
                                            {cover.patient} <span className="text-[12px] font-semibold text-[#6E6E73]">{cover.uhid}</span>
                                        </p>
                                        <p className="text-[13px] text-[#334155]">
                                            {cover.covering} covering for {cover.original} · {cover.starts} – {cover.ends}
                                        </p>
                                        <p className="text-[12.5px] text-[#6E6E73]">{cover.reason}</p>
                                        <p className="text-[12px] text-[#6E6E73]">{cover.may.join(' · ')}</p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        <Chip tone={STATE[cover.state][1]}>{STATE[cover.state][0]}</Chip>
                                        {(cover.state === 'running' || cover.state === 'upcoming') && (
                                            <PButton variant="small" loading={ending === cover.id} onClick={() => router.delete(cover.revoke_url, { preserveScroll: true, onStart: () => setEnding(cover.id), onFinish: () => setEnding(null) })}>
                                                End now
                                            </PButton>
                                        )}
                                    </div>
                                </article>
                            ))}
                            </div>
                        </SectionCard>
                    </>
                )}
            </div>
        </ClinicPortalShell>
    );
}
