import { useEffect, useState, type FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Phone, RotateCcw, Search, SkipForward, TriangleAlert, Upload } from 'lucide-react';
import { ERROR_COPY, requestJson } from '@/clinic/http';
import { Button, buttonClasses } from '@/clinic/ui/Button';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { cn } from '@/lib/utils';
import { useQueueAction } from '@/pages/ClinicPortal/FrontDesk/components/useQueueAction';
import { Chip, FOCUS } from './blocks';
import type { Popups, QueuePopup, Range, UploadPopup } from './types';

interface Found {
    id: number;
    name: string;
    uhid: string | null;
    href: string | null;
    upload_url: string;
}

/** Patients matching what was typed, from the member's own branches. */
function usePatientSearch(url: string | null, query: string) {
    const [found, setFound] = useState<Found[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const q = query.trim();
        if (!url || q.length < 2) {
            setFound(null);
            setBusy(false);
            setFailed(false);

            return;
        }
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setBusy(true);
            requestJson<{ patients: Found[] }>('GET', url, { query: { q }, signal: controller.signal })
                .then((response) => {
                    setFound(response.patients);
                    setFailed(false);
                    setBusy(false);
                })
                .catch(() => {
                    if (!controller.signal.aborted) {
                        setFailed(true);
                        setBusy(false);
                    }
                });
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [url, query]);

    return { found, busy, failed };
}

export function PatientResults({ url, onPick, autoFocus }: { url: string; onPick?: (patient: Found) => void; autoFocus?: boolean }) {
    const [query, setQuery] = useState('');
    const { found, busy, failed } = usePatientSearch(url, query);

    return (
        <div>
            <div className="relative">
                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[#64748B]" aria-hidden="true" />
                <Input autoFocus={autoFocus} type="search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Name, patient ID or phone" aria-label="Search patients" className="pl-10" />
            </div>
            <p role="status" className="mt-2 min-h-5 text-[12.5px] text-[#64748B]">
                {failed ? ERROR_COPY.network : busy ? 'Searching…' : query.trim().length < 2 ? 'Type at least 2 letters.' : found?.length === 0 ? 'No patient matches.' : ''}
            </p>
            <ul className="space-y-1.5">
                {(found ?? []).map((patient) => {
                    const body = (
                        <>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-[14px] font-bold">{patient.name}</span>
                                <span className="block text-[12px] text-[#64748B]">{patient.uhid ?? 'No patient ID'}</span>
                            </span>
                            <ArrowRight className="h-4 w-4 shrink-0 text-[#0F766E]" aria-hidden="true" />
                        </>
                    );
                    const classes = cn('flex min-h-[52px] w-full items-center gap-3 rounded-2xl border border-[#E2E8F0] px-3 py-2 text-left hover:bg-[#F0F9FA]', FOCUS);

                    return (
                        <li key={patient.id}>
                            {onPick ? (
                                <button type="button" onClick={() => onPick(patient)} className={classes}>
                                    {body}
                                </button>
                            ) : patient.href ? (
                                <Link href={patient.href} className={classes}>
                                    {body}
                                </Link>
                            ) : (
                                <div className={classes}>{body}</div>
                            )}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

export function PatientSearchDialog({ url, onClose }: { url: string; onClose: () => void }) {
    return (
        <Modal open onOpenChange={(open) => !open && onClose()} title="Find a patient" description="Patients at your branches">
            <PatientResults url={url} autoFocus />
        </Modal>
    );
}

export function DoctorsDialog({ doctors, onClose }: { doctors: NonNullable<Popups['doctors']>; onClose: () => void }) {
    return (
        <Modal open onOpenChange={(open) => !open && onClose()} title="Doctor availability" description="Today at this branch">
            {doctors.length === 0 ? (
                <p className="rounded-2xl bg-[#F8FAFC] px-4 py-8 text-center text-[13.5px] text-[#475569]">No doctor is set up for this branch yet.</p>
            ) : (
                <ul className="space-y-2">
                    {doctors.map((doctor) => (
                        <li key={doctor.id} className="flex items-center gap-3 rounded-2xl border border-[#E2E8F0] px-3 py-2.5">
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-[14px] font-bold">{doctor.primary}</span>
                                <span className="block text-[12px] text-[#64748B]">{doctor.secondary}</span>
                            </span>
                            <Chip tone={doctor.tone}>{doctor.badge}</Chip>
                        </li>
                    ))}
                </ul>
            )}
        </Modal>
    );
}

/** One patient in the queue: who they are, what to watch for, and what the desk can do next. */
export function QueueDialog({ queue, rowId, onClose }: { queue: QueuePopup; rowId: number; onClose: () => void }) {
    const { busy, error, run } = useQueueAction();
    const act = (action: 'call' | 'recall' | 'skip' | 'requeue') => {
        if (queue.status_url) {
            run(rowId, action, queue.status_url, { action }, (ok) => ok && onClose());
        }
    };
    const actions = queue.called
        ? ([
              { key: 'recall', label: 'Call again', icon: Phone },
              { key: 'requeue', label: 'Back to waiting', icon: RotateCcw },
              { key: 'skip', label: 'Skip', icon: SkipForward },
          ] as const)
        : ([
              { key: 'call', label: 'Call patient', icon: Phone },
              { key: 'skip', label: 'Skip', icon: SkipForward },
          ] as const);

    return (
        <Modal
            open
            onOpenChange={(open) => !open && onClose()}
            title={queue.title}
            description="Queue details"
            footer={
                <>
                    {queue.patient_href && (
                        <Link href={queue.patient_href} className={buttonClasses('secondary')}>
                            Open patient
                        </Link>
                    )}
                    {queue.desk_href && (
                        <Link href={queue.desk_href} className={buttonClasses('secondary')}>
                            Front desk
                        </Link>
                    )}
                    {queue.status_url &&
                        actions.map((action, index) => (
                            <Button key={action.key} tone={index === 0 ? 'primary' : 'secondary'} icon={action.icon} loading={busy === `${rowId}:${action.key}`} disabled={busy !== null} onClick={() => act(action.key)}>
                                {action.label}
                            </Button>
                        ))}
                </>
            }
        >
            {queue.alerts.length > 0 && (
                <div role="note" className="mb-4 flex items-start gap-2.5 rounded-2xl bg-[#FFF1F2] px-3.5 py-3 text-[13px] font-semibold text-[#BE123C]">
                    <TriangleAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                    <span>{queue.alerts.join(' · ')}</span>
                </div>
            )}
            <dl className="grid grid-cols-2 gap-2.5">
                {queue.facts.map((fact) => (
                    <div key={fact.label} className="rounded-2xl bg-[#F8FAFC] px-3 py-2.5">
                        <dt className="text-[11.5px] font-semibold text-[#64748B]">{fact.label}</dt>
                        <dd className="mt-0.5 text-[14px] font-bold">{fact.value}</dd>
                    </div>
                ))}
            </dl>
            {error && (
                <p role="alert" className="mt-3 text-[13px] font-semibold text-[#B42318]">
                    {error.message}
                </p>
            )}
        </Modal>
    );
}

const headline = (value: string) => value.charAt(0).toUpperCase() + value.slice(1).replace(/_/g, ' ');

export function ExpenseDialog({ expense, onClose }: { expense: NonNullable<Popups['expense']>; onClose: () => void }) {
    const methods = Array.isArray(expense.methods) ? expense.methods : Object.keys(expense.methods);
    const form = useForm({ title: '', amount: '', spent_on: expense.today, category_id: '', payment_method: '', notes: '', branch_id: expense.branch_id ?? '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(expense.url, {
            preserveScroll: true,
            onSuccess: (page) => {
                // A refusal comes back as a flash message, not a field error: keep the form open then.
                if (!(page.props as { flash?: { error?: string | null } }).flash?.error) {
                    onClose();
                }
            },
        });
    };

    return (
        <Modal
            open
            onOpenChange={(open) => !open && onClose()}
            title="Add an expense"
            description={expense.branch ?? 'Whole clinic'}
            footer={
                <Button type="submit" form="dashboard-expense" tone="primary" loading={form.processing}>
                    Save expense
                </Button>
            }
        >
            <form id="dashboard-expense" onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                <Field label="What was it for" htmlFor="expense-title" error={form.errors.title} required className="sm:col-span-2">
                    <Input id="expense-title" autoFocus required maxLength={160} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                </Field>
                <Field label="Amount" htmlFor="expense-amount" error={form.errors.amount} required>
                    <Input id="expense-amount" type="number" inputMode="decimal" min="0.01" step="0.01" required value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value)} />
                </Field>
                <Field label="Date" htmlFor="expense-date" error={form.errors.spent_on} required>
                    <Input id="expense-date" type="date" max={expense.today} required value={form.data.spent_on} onChange={(event) => form.setData('spent_on', event.target.value)} />
                </Field>
                <Field label="Category" htmlFor="expense-category" error={form.errors.category_id} required>
                    <Select
                        id="expense-category"
                        required
                        value={form.data.category_id}
                        onChange={(event) => form.setData('category_id', event.target.value)}
                        placeholder="Choose"
                        options={expense.categories.map((category) => ({ value: String(category.id), label: category.name }))}
                    />
                </Field>
                <Field label="Paid by" htmlFor="expense-method" error={form.errors.payment_method}>
                    <Select
                        id="expense-method"
                        value={form.data.payment_method}
                        onChange={(event) => form.setData('payment_method', event.target.value)}
                        placeholder="Not paid yet"
                        options={methods.map((method) => ({ value: method, label: method === 'upi' ? 'UPI' : headline(method) }))}
                    />
                </Field>
                <Field label="Note" htmlFor="expense-notes" error={form.errors.notes} className="sm:col-span-2">
                    <Textarea id="expense-notes" maxLength={1000} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}

interface UploadForm {
    document: File | null;
    document_type: string;
    image_kind: string;
    title: string;
    remarks: string;
}

function UploadFields({ url, orderItemId, options, onClose }: { url: string; orderItemId: number | null; options: NonNullable<Popups['upload']>; onClose: () => void }) {
    const [data, setData] = useState<UploadForm>({ document: null, document_type: 'xray', image_kind: '', title: '', remarks: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sending, setSending] = useState(false);
    const set = <K extends keyof UploadForm>(key: K, value: UploadForm[K]) => setData((current) => ({ ...current, [key]: value }));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!data.document) {
            setErrors({ document: 'Choose the image file.' });

            return;
        }
        router.post(
            url,
            { ...data, document: data.document, clinical_order_item_id: orderItemId ?? '' },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onSuccess: onClose,
                onError: (failed) => setErrors(failed as Record<string, string>),
            },
        );
    };

    return (
        <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
            <Field label="Image or PDF" htmlFor="upload-file" error={errors.document} hint="JPG, PNG, WebP or PDF, up to 10 MB" required className="sm:col-span-2">
                <Input id="upload-file" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(event) => set('document', event.target.files?.[0] ?? null)} className="py-2" />
            </Field>
            <Field label="Type" htmlFor="upload-type" error={errors.document_type}>
                <Select id="upload-type" value={data.document_type} onChange={(event) => set('document_type', event.target.value)} options={Object.entries(options.types).map(([value, label]) => ({ value, label }))} />
            </Field>
            <Field label="View" htmlFor="upload-kind" error={errors.image_kind}>
                <Select id="upload-kind" value={data.image_kind} onChange={(event) => set('image_kind', event.target.value)} placeholder="Not set" options={Object.entries(options.kinds).map(([value, label]) => ({ value, label: String(label) }))} />
            </Field>
            <Field label="Title" htmlFor="upload-title" error={errors.title} className="sm:col-span-2">
                <Input id="upload-title" maxLength={150} value={data.title} onChange={(event) => set('title', event.target.value)} />
            </Field>
            <Field label="Remarks" htmlFor="upload-remarks" error={errors.remarks} className="sm:col-span-2">
                <Textarea id="upload-remarks" maxLength={500} value={data.remarks} onChange={(event) => set('remarks', event.target.value)} />
            </Field>
            <div className="flex justify-end sm:col-span-2">
                <Button type="submit" tone="primary" icon={Upload} loading={sending}>
                    Upload
                </Button>
            </div>
        </form>
    );
}

/** Upload an image: for the request that was opened, else for a patient picked here first. */
export function UploadDialog({ request, searchUrl, options, onClose }: { request: UploadPopup | null; searchUrl: string | null; options: NonNullable<Popups['upload']>; onClose: () => void }) {
    const [picked, setPicked] = useState<{ name: string; url: string } | null>(request ? { name: request.patient.name, url: request.url } : null);

    return (
        <Modal open onOpenChange={(open) => !open && onClose()} title="Upload imaging" description={picked ? picked.name : 'Choose the patient first'}>
            {picked ? (
                <UploadFields url={picked.url} orderItemId={request?.order_item_id ?? null} options={options} onClose={onClose} />
            ) : searchUrl ? (
                <PatientResults url={searchUrl} autoFocus onPick={(patient) => setPicked({ name: patient.name, url: patient.upload_url })} />
            ) : (
                <p className="text-[13.5px] text-[#475569]">Open the patient's record to upload an image.</p>
            )}
        </Modal>
    );
}

const PRESETS: { value: Range['preset']; label: string }[] = [
    { value: 'today', label: 'Today' },
    { value: '7d', label: 'Last 7 days' },
    { value: '30d', label: 'Last 30 days' },
    { value: 'month', label: 'This month' },
];

export function RangeDialog({ section, range, onClose }: { section: string; range: Range; onClose: () => void }) {
    const [from, setFrom] = useState(range.from);
    const [to, setTo] = useState(range.to);
    const go = (query: Record<string, string>) => {
        // Only this section's dates change; another section keeps its own.
        const next: Record<string, string> = Object.fromEntries(new URLSearchParams(window.location.search));
        for (const key of ['range', 'from', 'to']) {
            delete next[`${key}_${section}`];
        }
        for (const [key, value] of Object.entries(query)) {
            next[`${key}_${section}`] = value;
        }
        router.get(window.location.pathname, next, { preserveScroll: true });
        onClose();
    };

    return (
        <Modal open onOpenChange={(open) => !open && onClose()} title="Choose dates" description="Charts and lists show this period" size="sm">
            <div className="grid grid-cols-2 gap-2">
                {PRESETS.map((preset) => (
                    <button
                        key={preset.value}
                        type="button"
                        aria-pressed={range.preset === preset.value}
                        onClick={() => go({ range: preset.value })}
                        className={cn('min-h-12 rounded-2xl border text-[13.5px] font-bold', range.preset === preset.value ? 'border-transparent bg-gradient-to-r from-[#0F766E] to-[#0891B2] text-white' : 'border-[#E2E8F0] hover:bg-[#F0F9FA]', FOCUS)}
                    >
                        {preset.label}
                    </button>
                ))}
            </div>
            <form
                className="mt-4 grid grid-cols-2 gap-3 border-t border-[#E2E8F0] pt-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    go({ range: 'custom', from, to });
                }}
            >
                <Field label="From" htmlFor="range-from">
                    <Input id="range-from" type="date" required max={to} value={from} onChange={(event) => setFrom(event.target.value)} />
                </Field>
                <Field label="To" htmlFor="range-to">
                    <Input id="range-to" type="date" required min={from} max={range.today} value={to} onChange={(event) => setTo(event.target.value)} />
                </Field>
                <div className="col-span-2 flex justify-end">
                    <Button type="submit" tone="primary">
                        Show these dates
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

