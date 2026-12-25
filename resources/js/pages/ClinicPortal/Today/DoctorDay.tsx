import { useState, type ReactNode } from 'react';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, Armchair, CheckCircle2, Hourglass, Users, CalendarClock, ChevronRight, FlaskConical, HeartPulse, History, Images, IndianRupee, MessageSquareText, Pill, Search, Stethoscope, UserRound, type LucideIcon } from 'lucide-react';
import { day } from '@/clinic/billing/BillingFrame';
import { BTN, BTN_PRIMARY, Chip, EmptyBlock, PatientDialog, SectionCard, type Tone } from '@/clinic/patients/kit';
import { Figures, Segments } from '@/clinic/patients/records';
import { Header as DashboardHeader } from '@/pages/ClinicPortal/Dashboard/DashboardView';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { CollectDialog, type Collectable } from '@/pages/ClinicPortal/FrontDesk/components/SidePanels';
import type { DeskBilling } from '@/pages/ClinicPortal/FrontDesk/components/types';
import type { Booking, Entry, QueueRow, TodayProps } from './Index';

/*
 * The dentist's day: the header, how the day stands, then the patients who are here beside the day's appointments.
 * What to know about a patient opens when their name is picked. Money shows only to a dentist who may take payments.
 */

export type Brief = {
    work: { title: string; teeth: number[]; done: number; total: number | null; next: string | null } | null;
    last: { on: string; complaint: string | null; done: string[] } | null;
    sitting: { stage: string | null; note: string | null; next_plan: string | null } | null;
    lab: { work: string; status: string; due_on: string | null } | null;
    medicines: string[];
    xrays: number;
};

export type Availability = { state: 'on' | 'leave' | 'off' | 'unset'; hours: { from: string; to: string }[] };

export type DayMoney = {
    currency: string;
    methods: DeskBilling['methods'];
    visits: Record<number, { state: 'due' | 'not_billed' | 'paid' | 'none'; collect: { amount: number; url: string; bills: boolean } | null; checkout: string | null }>;
    owed: Record<number, { amount: number; url: string }>;
};

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4]';
const SOLID = BTN_PRIMARY;
const SOFT = BTN;
const PAY = cn(BTN, 'border-[#FDE68A] bg-[#FFFBEB] text-[#92400E] hover:border-[#F59E0B] hover:bg-[#FEF3C7]');
const AVATARS = ['from-[#FF9F7A] to-[#F4633A]', 'from-[#7CC4FF] to-[#2F7BEF]', 'from-[#8BE3B4] to-[#1FA971]', 'from-[#C9A8FF] to-[#7C4DEB]', 'from-[#FFD36E] to-[#F59E0B]'];

/** "14:30" as 2:30 pm. */
function hour(value: string): string {
    const [h, m] = value.split(':').map(Number);

    return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'am' : 'pm'}`;
}

/** An appointment's start as "10:30 am", read as the clinic's own clock time. */
function clock(value: string | null): string | null {
    const match = value?.match(/[T ](\d{2}):(\d{2})/);
    if (!match) {
        return null;
    }
    const at = Number(match[1]);

    return `${at % 12 || 12}:${match[2]} ${at < 12 ? 'am' : 'pm'}`;
}

function onDate(value: string | null): string {
    return value ? day(value.slice(0, 10)) : '';
}

function duty(availability: Availability | null): string | null {
    if (!availability || availability.state === 'unset') {
        return null;
    }
    if (availability.state === 'leave') {
        return 'On leave today';
    }
    if (availability.state === 'off') {
        return 'Not on the timetable today';
    }

    return `On duty ${availability.hours.map((window) => `${hour(window.from)} – ${hour(window.to)}`).join(', ')}`;
}

function who(entry: Entry): string {
    const patient = entry.row?.patient;

    return [patient?.age != null ? `${patient.age} years` : null, patient?.gender ? patient.gender.charAt(0).toUpperCase() + patient.gender.slice(1) : null, entry.uhid].filter(Boolean).join(' · ');
}

/** What the patient is here for: the running treatment with its tooth, else the desk's complaint. */
function reason(entry: Entry, brief: Brief | undefined): string {
    const work = brief?.work;
    if (work) {
        return `${work.title}${work.teeth.length > 0 ? ` · tooth ${work.teeth.join(', ')}` : ''}`;
    }

    return entry.complaint ?? entry.treatment ?? entry.type ?? 'Consultation';
}

function Face({ name, size = 'h-10 w-10 text-[13px]' }: { name: string; size?: string }) {
    const initials = name
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');

    return (
        <span aria-hidden="true" className={cn('grid shrink-0 place-items-center rounded-full bg-gradient-to-b font-semibold text-white', AVATARS[(name.charCodeAt(0) + name.length) % AVATARS.length], size)}>
            {initials}
        </span>
    );
}

function Sitting({ brief }: { brief: Brief | undefined }) {
    const work = brief?.work;
    if (!work?.total) {
        return null;
    }

    return (
        <span className="flex items-center gap-2">
            <span className="flex w-20 gap-1" aria-hidden="true">
                {Array.from({ length: Math.min(work.total, 12) }, (_, index) => (
                    <span key={index} className={cn('h-1.5 flex-1 rounded-full', index < work.done ? 'bg-[#0F766E]' : index === work.done ? 'bg-[#5EEAD4]' : 'bg-[#E5E7EB]')} />
                ))}
            </span>
            <span className="whitespace-nowrap text-[12px] tabular-nums text-[#6B7280]">
                Sitting {Math.min(work.done + 1, work.total)}/{work.total}
            </span>
        </span>
    );
}

interface Handlers {
    money: DayMoney | null;
    onStart: (row: QueueRow) => void;
    onCollect: (item: Collectable) => void;
    busy: string | null;
    checkIn: string | null;
}

/** A booked patient who has walked in: the desk's check-in, for a dentist who also runs the desk. */
function Arrived({ url, id }: { url: string; id: number }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    return (
        <span className="inline-flex flex-col items-end gap-1">
            <button
                type="button"
                disabled={busy}
                onClick={() =>
                    router.post(url, { appointment_id: id }, {
                        preserveScroll: true,
                        onStart: () => {
                            setBusy(true);
                            setError(null);
                        },
                        onError: (errors) => setError(Object.values(errors)[0] ?? 'The patient was not checked in.'),
                        onFinish: () => setBusy(false),
                    })
                }
                className={SOFT}
            >
                Mark arrived
            </button>
            {error && <span role="alert" className="max-w-[220px] text-right text-[12px] text-[#B91C1C]">{error}</span>}
        </span>
    );
}

/** The one thing to do next for this patient: start, sign, take the money, or read the note. */
function NextStep({ entry, money, onStart, onCollect, busy, checkIn }: { entry: Entry } & Handlers) {
    const row = entry.row;
    if (entry.kind === 'scheduled' && entry.bookingId && checkIn) {
        return <Arrived url={checkIn} id={entry.bookingId} />;
    }
    const draft = row?.encounter?.status === 'draft';

    if (row && entry.kind !== 'completed' && (draft || row.links.start)) {
        return (
            <button type="button" onClick={() => onStart(row)} disabled={busy === row.key} className={SOLID}>
                <Stethoscope className="h-4 w-4" aria-hidden="true" />
                {draft || entry.kind === 'consulting' ? 'Continue' : 'Start'}
            </button>
        );
    }
    if (!row?.encounter) {
        return null;
    }
    if (draft) {
        return (
            <Link href={row.encounter.url} className={SOLID}>
                Sign note
            </Link>
        );
    }
    const payment = money?.visits[row.encounter.id];
    if (payment?.collect) {
        const { amount, url, bills } = payment.collect;

        return (
            <button type="button" onClick={() => onCollect({ key: entry.key, name: entry.name, detail: entry.complaint ?? 'This visit', amount, url, bills })} className={PAY}>
                <IndianRupee className="h-4 w-4" aria-hidden="true" />
                {bills ? 'Bill & take' : 'Take'} {formatMoney(amount, money!.currency)}
            </button>
        );
    }

    if (payment?.checkout) {
        return (
            <Link href={payment.checkout} className={PAY}>
                <IndianRupee className="h-4 w-4" aria-hidden="true" />
                Take payment
            </Link>
        );
    }

    return (
        <Link href={row.encounter.url} className={SOFT}>
            Visit note
        </Link>
    );
}

/** One line of the side panel: a coloured mark, what it is, and what it says. */
function Fact({ icon: Icon, tint, label, children, href }: { icon: LucideIcon; tint: string; label: string; children: ReactNode; href?: string | null }) {
    const body = (
        <>
            <span aria-hidden="true" className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-[10px] text-white', tint)}>
                <Icon className="h-4 w-4" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block text-[12px] text-[#6B7280]">{label}</span>
                <span className="block text-[13.5px] font-medium leading-5 text-[#111827] [overflow-wrap:anywhere]">{children}</span>
            </span>
            {href && <ChevronRight className="h-4 w-4 shrink-0 text-[#C4C7CF]" aria-hidden="true" />}
        </>
    );
    const style = 'flex items-center gap-3 py-2.5';

    return (
        <li className="border-t border-[#EEF0F3] first:border-0">
            {href ? (
                <Link href={href} className={cn(style, 'rounded-lg hover:bg-[#F7F8FA]', FOCUS)}>
                    {body}
                </Link>
            ) : (
                <div className={style}>{body}</div>
            )}
        </li>
    );
}

/** What to read about the picked patient before calling them in. */
function Details({ entry, brief, ...handlers }: { entry: Entry; brief: Brief | undefined } & Handlers) {
    const allergies = entry.safety.filter((flag) => flag.kind === 'allergy');
    const conditions = entry.safety.filter((flag) => flag.kind !== 'allergy');
    const owed = handlers.money?.owed[entry.row?.patient?.id ?? 0];
    const sitting = brief?.sitting;
    const lab = brief?.lab;

    return (
        <div>
            <div className="text-center">
                <span className="inline-block">
                    <Face name={entry.name} size="h-16 w-16 text-[20px]" />
                </span>
                <p className="mt-2 text-[18px] font-semibold leading-6 tracking-[-0.02em] text-[#111827] [overflow-wrap:anywhere]">{entry.name}</p>
                <p className="text-[12.5px] text-[#6B7280]">{who(entry)}</p>
                <div className="mt-3 flex flex-wrap justify-center gap-2">
                    <NextStep entry={entry} {...handlers} />
                    {entry.patientUrl && (
                        <Link href={entry.patientUrl} className={SOFT}>
                            Full record
                        </Link>
                    )}
                </div>
            </div>
            <ul className="mt-3">
                {allergies.length > 0 && (
                    <Fact icon={AlertTriangle} tint="bg-[#EF4444]" label="Allergy">
                        <span className="text-[#B91C1C]">{allergies.map((flag) => flag.label).join(', ')}</span>
                    </Fact>
                )}
                {conditions.length > 0 && (
                    <Fact icon={HeartPulse} tint="bg-[#F97316]" label="Medical condition">
                        {conditions.map((flag) => flag.label).join(', ')}
                    </Fact>
                )}
                {entry.complaint && (
                    <Fact icon={MessageSquareText} tint="bg-[#0891B2]" label="Today's complaint">
                        {entry.complaint}
                    </Fact>
                )}
                {brief?.work && (
                    <Fact icon={Stethoscope} tint="bg-[#10B981]" label="Treatment">
                        {reason(entry, brief)}
                        <span className="mt-1 block">
                            <Sitting brief={brief} />
                        </span>
                        {brief.work.next && <span className="block text-[12px] text-[#6B7280]">Next step: {brief.work.next}</span>}
                    </Fact>
                )}
                <Fact icon={History} tint="bg-[#3B82F6]" label={brief?.last ? `Last visit · ${onDate(brief.last.on)}` : 'Last visit'}>
                    {brief?.last ? brief.last.done.join(', ') || brief.last.complaint || 'Consultation' : 'First signed visit'}
                    {sitting?.next_plan && <span className="block text-[12px] text-[#6B7280]">Plan: {sitting.next_plan}</span>}
                </Fact>
                {!!brief?.medicines?.length && (
                    <Fact icon={Pill} tint="bg-[#EC4899]" label="Last prescription">
                        {brief.medicines.join(', ')}
                    </Fact>
                )}
                {!!brief?.xrays && (
                    <Fact icon={Images} tint="bg-[#64748B]" label="X-rays" href={entry.patientUrl}>
                        {brief.xrays} on file
                    </Fact>
                )}
                {lab && (
                    <Fact icon={FlaskConical} tint="bg-[#8B5CF6]" label="Lab">
                        {lab.work} · {lab.status}
                        {lab.due_on && ` · due ${onDate(lab.due_on)}`}
                    </Fact>
                )}
                {owed && handlers.money && (
                    <Fact icon={IndianRupee} tint="bg-[#D97706]" label="Balance due">
                        <button type="button" onClick={() => handlers.onCollect({ key: `owed-${entry.key}`, name: entry.name, detail: 'Balance due', amount: owed.amount, url: owed.url, bills: false })} className={cn('font-semibold text-[#92400E] underline underline-offset-4', FOCUS)}>
                            Take {formatMoney(owed.amount, handlers.money.currency)}
                        </button>
                    </Fact>
                )}
            </ul>
        </div>
    );
}

/** One side of the screen: a card of one fixed height, so choosing a filter never moves anything on the page. */
/** The height of a list card: a few rows need a short card, a long list scrolls inside a tall one. */
function listHeight(rows: number): string {
    if (rows <= 1) {
        return 'h-[272px]';
    }
    if (rows === 2) {
        return 'h-[344px]';
    }

    return rows === 3 ? 'h-[420px]' : 'h-[440px]';
}

function Column({ title, total, size, icon, tone, tools, aside, hidden, children }: { title: string; total: number; size: number; icon: LucideIcon; tone: Tone; tools?: ReactNode; aside?: ReactNode; hidden: boolean; children: ReactNode }) {
    return (
        <SectionCard title={title} icon={icon} tone={tone} count={total} actions={aside} flush className={cn(listHeight(size), 'overflow-hidden lg:flex', hidden ? '!hidden lg:!flex' : '')}>
            <div className="flex h-full min-h-0 flex-col">
                {tools && <div className="shrink-0 border-b border-[#EEF4F3] px-4 pb-3">{tools}</div>}
                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-2">{children}</div>
            </div>
        </SectionCard>
    );
}

/** The small heading over a block of the page, as the Dashboard writes its sections. */
function SectionLabel({ children }: { children: ReactNode }) {
    return <h2 className="px-1 text-[13px] font-bold uppercase tracking-[0.06em] text-[#475569]">{children}</h2>;
}

/** An empty list, centred in its card. */
function Nothing({ icon, children }: { icon: LucideIcon; children: string }) {
    return <EmptyBlock icon={icon} title={children} />;
}
interface Props {
    doctor: string;
    branch: string;
    availability: Availability | null;
    appointments: Booking[] | null;
    tomorrow: Booking[] | null;
    reminders: { label: string; href: string }[];
    money: DayMoney | null;
    entries: Entry[];
    briefs: Record<number, Brief>;
    links: TodayProps['links'];
    onStart: (row: QueueRow) => void;
    busy: string | null;
}

/** What an appointment's status reads as, and its colour. */
const BOOKED: Record<string, { text: string; tone: string }> = {
    scheduled: { text: 'Booked', tone: 'text-[#2563EB]' },
    confirmed: { text: 'Confirmed', tone: 'text-[#2563EB]' },
    arrived: { text: 'Arrived', tone: 'text-[#B45309]' },
    checked_in: { text: 'Arrived', tone: 'text-[#B45309]' },
    in_consultation: { text: 'In chair', tone: 'text-[#7C3AED]' },
    completed: { text: 'Done', tone: 'text-[#15803D]' },
    no_show: { text: 'Did not come', tone: 'text-[#B91C1C]' },
};

export function DoctorDay({ doctor, branch, availability, appointments, tomorrow, reminders, money, entries, briefs, links, onStart, busy }: Props) {
    const [search, setSearch] = useState('');
    const [show, setShow] = useState<'all' | 'waiting' | 'consulting' | 'completed'>('all');
    const [picked, setPicked] = useState<string | null>(null);
    const [paying, setPaying] = useState<Collectable | null>(null);

    const handlers: Handlers = {
        money,
        onStart,
        onCollect: (item) => {
            setPicked(null);
            setPaying(item);
        },
        busy,
        checkIn: links.check_in ?? null,
    };
    const brief = (entry: Entry): Brief | undefined => briefs[entry.row?.patient?.id ?? 0];
    const words = search.trim().toLowerCase();
    // The patients who are here: in the chair first, then the waiting in calling order, then the finished.
    const rank: Record<Entry['kind'], number> = { consulting: 0, waiting: 1, scheduled: 2, completed: 3 };
    const here = entries.filter((entry) => entry.kind !== 'scheduled').sort((a, b) => rank[a.kind] - rank[b.kind]);
    const of = (kind: Entry['kind']) => here.filter((entry) => entry.kind === kind);
    const shown = (show === 'all' ? here : of(show)).filter((entry) => !words || `${entry.name} ${entry.uhid ?? ''}`.toLowerCase().includes(words));
    const selected = entries.find((entry) => entry.key === picked) ?? null;
    const [when, setWhen] = useState<'today' | 'tomorrow'>('today');
    const [side, setSide] = useState<'patients' | 'appointments'>('patients');
    const rows = (when === 'today' ? appointments : tomorrow) ?? [];
    // A booking whose time has passed with nobody arrived.
    const now = new Date();
    const clockNow = now.getHours() * 60 + now.getMinutes();
    const isLate = (booking: Booking) => {
        const match = booking.start?.match(/[T ](\d{2}):(\d{2})/);

        return when === 'today' && !!match && Number(match[1]) * 60 + Number(match[2]) + 15 < clockNow;
    };
    const coming = entries.filter((entry) => entry.kind === 'scheduled').length;
    const longest = of('waiting').reduce((max, entry) => Math.max(max, entry.wait ?? 0), 0);
    const onLeaveWithQueue = availability?.state === 'leave' ? of('waiting').length : 0;
    const listed = rows;

    return (
        <>
            <DashboardHeader
                name={doctor}
                where={[branch, duty(availability)].filter(Boolean).join(' · ')}
                extra={
                    reminders.length > 0 || onLeaveWithQueue > 0 ? (
                        <ul className="mt-2 flex flex-wrap gap-2">
                            {onLeaveWithQueue > 0 && (
                                <li className="flex items-center">
                                    <Chip tone="amber">
                                        <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />
                                        {onLeaveWithQueue} waiting · you are on leave
                                    </Chip>
                                </li>
                            )}
                            {reminders.map((item) => (
                                <li key={item.label}>
                                    <Link href={item.href} className={SOFT}>
                                        {item.label}
                                        <ChevronRight className="h-4 w-4" aria-hidden="true" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : null
                }
            />

            <SectionLabel>Key figures</SectionLabel>
            <Figures
                label="Today in numbers"
                items={[
                    { label: 'Patients', value: here.length, note: here.length === 0 ? 'None yet' : `${here.length - of('completed').length} still to finish`, icon: Users, tone: 'blue' },
                    { label: 'Waiting', value: of('waiting').length, note: longest > 0 ? `Longest ${longest} min` : 'No one waiting', icon: Hourglass, tone: 'amber'  },
                    { label: 'In chair', value: of('consulting').length, note: of('consulting')[0]?.name ?? 'Chair is free', icon: Armchair, tone: 'violet'  },
                    { label: 'Done', value: of('completed').length, note: `of ${here.length}`, icon: CheckCircle2, tone: 'green'  },
                    { label: 'Coming', value: coming, note: 'Not here yet', icon: CalendarClock, tone: 'teal' },
                ]}
            />

            <SectionLabel>{appointments ? 'Patients and appointments' : 'Patients'}</SectionLabel>
            {appointments && (
                <div className="lg:hidden">
                    <Segments
                        stretch
                        label="Patients or appointments"
                        value={side}
                        onChange={setSide}
                        options={[
                            { key: 'patients', label: 'Patients', count: here.length },
                            { key: 'appointments', label: 'Appointments', count: appointments.length },
                        ]}
                    />
                </div>
            )}

            <div className={cn('grid items-start gap-4', appointments && 'lg:grid-cols-[minmax(0,1fr)_360px] xl:grid-cols-[minmax(0,1fr)_380px]')}>
                <Column
                    icon={UserRound}
                    tone="teal"
                    hidden={appointments !== null && side !== 'patients'}
                    title="Patients"
                    total={here.length}
                    size={Math.max(here.length, rows.length)}
                    // A search is for a long list: with a few patients it is only another row.
                    aside={
                        here.length > 6 && (
                        <label className="relative w-40 shrink-0 sm:w-48">
                            <span className="sr-only">Search patients</span>
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#86868B]" aria-hidden="true" />
                            <input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search" className="h-10 w-full rounded-full border border-[#D6E7E4] bg-white pl-9 pr-3 text-[13.5px] text-[#1D1D1F] outline-none focus:ring-2 focus:ring-[#0EA5A4]" />
                        </label>
                        )
                    }
                    tools={
                        <>
                            <Segments
                                label="Show patients"
                                value={show}
                                onChange={setShow}
                                options={[
                                    { key: 'all', label: 'All', count: here.length },
                                    { key: 'waiting', label: 'Waiting', count: of('waiting').length },
                                    { key: 'consulting', label: 'In chair', count: of('consulting').length },
                                    { key: 'completed', label: 'Done', count: of('completed').length },
                                ]}
                            />
                        </>
                    }
                >
                    {shown.length === 0 ? (
                        <Nothing icon={UserRound}>{words ? 'No patient found.' : here.length === 0 ? 'No patient has arrived yet.' : 'No patient in this list.'}</Nothing>
                    ) : (
                        <ul>
                            {shown.map((entry) => {
                                const draft = entry.row?.encounter?.status === 'draft';
                                const alert = entry.safety.find((flag) => flag.kind === 'allergy');
                                const payment = entry.row?.encounter ? money?.visits[entry.row.encounter.id] : undefined;
                                const state =
                                    entry.kind === 'consulting'
                                        ? { text: 'In chair', tone: 'text-[#7C3AED]' }
                                        : entry.kind === 'waiting'
                                          ? { text: entry.wait !== null ? `Waiting ${entry.wait} min` : 'Waiting', tone: 'text-[#B45309]' }
                                          : draft
                                            ? { text: 'Note to sign', tone: 'text-[#B91C1C]' }
                                            : { text: payment?.state === 'paid' ? 'Done · paid' : payment?.state === 'not_billed' ? 'Done · not billed' : payment?.state === 'due' ? 'Done · payment due' : 'Done', tone: 'text-[#15803D]' };

                                return (
                                    <li key={entry.key} className="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-[#EDEDF0] px-2 py-3.5 first:border-0">
                                        <button type="button" onClick={() => setPicked(entry.key)} aria-haspopup="dialog" className={cn('flex min-w-0 flex-1 basis-[150px] items-center gap-3 rounded-xl text-left', FOCUS)}>
                                            <Face name={entry.name} size="h-11 w-11 text-[14px]" />
                                            <span className="min-w-0">
                                                <span className="flex flex-wrap items-center gap-x-2">
                                                    <span className="truncate text-[15.5px] font-semibold text-[#1D1D1F]">{entry.name}</span>
                                                    {alert && <span className="rounded-full bg-[#FEE2E2] px-2 text-[12px] font-semibold text-[#B91C1C]">{alert.label}</span>}
                                                    {entry.priority !== 'normal' && <span className="rounded-full bg-[#FEE2E2] px-2 text-[12px] font-semibold capitalize text-[#B91C1C]">{entry.priority}</span>}
                                                </span>
                                                <span className="line-clamp-2 block text-[13px] text-[#6E6E73]">{[entry.row?.patient?.age != null ? `${entry.row.patient.age}y` : null, reason(entry, brief(entry))].filter(Boolean).join(' · ')}</span>
                                                <span className={cn('block text-[12.5px] font-semibold', entry.kind === 'waiting' && (entry.wait ?? 0) >= 30 ? 'text-[#B91C1C]' : state.tone)}>{state.text}</span>
                                            </span>
                                        </button>
                                        <span className="ml-auto flex min-w-[88px] justify-end sm:min-w-[112px] [&>*]:w-full">
                                            <NextStep entry={entry} {...handlers} />
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Column>

                <div className="min-w-0 space-y-4">
                {appointments && (
                    <Column
                        icon={CalendarClock}
                        tone="blue"
                        hidden={side !== 'appointments'}
                        title="Appointments"
                        total={rows.length}
                        size={Math.max(here.length, rows.length)}
                        aside={
                            tomorrow && (
                                <Segments
                                    label="Day"
                                    value={when}
                                    onChange={setWhen}
                                    options={[{ key: 'today', label: 'Today' }, { key: 'tomorrow', label: 'Tomorrow' }]}
                                />
                            )
                        }
                    >
                        {listed.length === 0 ? (
                            <Nothing icon={CalendarClock}>{rows.length === 0 ? `No appointment ${when}.` : 'No appointment in this list.'}</Nothing>
                        ) : (
                            <ul>
                                {listed.map((booking) => {
                                    const [clockTime, half] = (clock(booking.start) ?? '').split(' ');
                                    const status = BOOKED[booking.status] ?? { text: booking.status.replace(/_/g, ' '), tone: 'text-[#6E6E73]' };
                                    const name = booking.patient?.name ?? booking.new_case?.name ?? 'Patient';
                                    const open = booking.status === 'scheduled' || booking.status === 'confirmed';
                                    const body = (
                                        <>
                                            <span className="w-12 shrink-0 text-right leading-tight">
                                                <span className="block text-[17px] font-semibold tabular-nums text-[#1D1D1F]">{clockTime}</span>
                                                <span className="block text-[12px] uppercase text-[#86868B]">{half}</span>
                                            </span>
                                            <span className="min-w-0">
                                                <span className="block truncate text-[15px] font-semibold text-[#1D1D1F]">{name}</span>
                                                <span className="block truncate text-[13px] text-[#6E6E73]">{booking.service ?? (booking.new_case ? 'New patient' : 'Consultation')}</span>
                                                <span className={cn('block text-[12.5px] font-semibold capitalize', open && isLate(booking) ? 'text-[#B91C1C]' : status.tone)}>{open && isLate(booking) ? 'Late, not here' : status.text}</span>
                                            </span>
                                        </>
                                    );

                                    return (
                                        <li key={booking.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-[#EDEDF0] px-2 py-3.5 first:border-0">
                                            {booking.patient_url ? (
                                                <Link href={booking.patient_url} className={cn('flex min-w-0 flex-1 basis-[150px] items-center gap-3 rounded-xl', FOCUS)}>
                                                    {body}
                                                </Link>
                                            ) : (
                                                <span className="flex min-w-0 flex-1 basis-[150px] items-center gap-3">{body}</span>
                                            )}
                                            {open && when === 'today' && (links.check_in || (isLate(booking) && links.calendar)) && (
                                                <span className="ml-auto flex flex-wrap items-center justify-end gap-2">
                                                    {isLate(booking) && links.calendar && (
                                                        <Link href={links.calendar} className={SOFT}>
                                                            Reschedule
                                                        </Link>
                                                    )}
                                                    {links.check_in && <Arrived url={links.check_in} id={booking.id} />}
                                                </span>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Column>
                )}
                </div>
            </div>

            {selected && (
                <PatientDialog title="Patient" icon={UserRound} onClose={() => setPicked(null)}>
                    <Details entry={selected} brief={brief(selected)} {...handlers} />
                </PatientDialog>
            )}
            {paying && money && <CollectDialog item={paying} billing={money} onClose={() => setPaying(null)} />}
        </>
    );
}
