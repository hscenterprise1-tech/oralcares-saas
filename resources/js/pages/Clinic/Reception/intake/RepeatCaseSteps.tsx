import { useEffect, useId, useState, type KeyboardEvent } from 'react';
import { Activity, CalendarClock, Check, ChevronRight, ClipboardList, IndianRupee, PackageCheck, Phone, RefreshCw, Search, ShieldCheck, Stethoscope, UserCheck, UserPlus, X, type LucideIcon } from 'lucide-react';
import { Chip, EmptyBlock, FOCUS, GroupLabel, Notice, PButton, SectionCard, Tile, type Tone } from '@/clinic/patients/kit';
import type { PhysioCare } from '@/clinic/patients/PhysioCare';
import { cn } from '@/lib/utils';
import { BillingPaymentSummary, type PaymentState } from './BillingPaymentSummary';
import { LeaveWarning } from './LeaveWarning';
import { SafetyFlags } from './SafetyFlags';
import { formatDay, maskPhone, type IntakeConfig, type LookupPatient, type PractitionerOption } from './types';

/*
 * Repeat Case, step by step: find the patient, then confirm today's visit and
 * check them in. Drawn from the Dashboard's parts. Presentation only: the
 * dialog (`ReceptionIntakeDialog`) keeps the state, the rules and the requests.
 */

const FIELD =
  'h-[50px] w-full rounded-2xl border border-[#D6E7E4] bg-white px-4 text-[14px] text-[#1D1D1F] placeholder:text-[#64748B] hover:border-[#99E6DA] focus:border-[#0F766E] focus:outline-none focus:ring-2 focus:ring-[#0EA5A4]/30 disabled:opacity-60';
const LABEL = 'mb-1.5 block text-[13px] font-bold text-[#1D1D1F]';

const AVATAR: Tone[] = ['teal', 'blue', 'violet', 'rose', 'green', 'amber'];
const AVATAR_LOOK: Record<string, string> = {
  teal: 'from-[#0F766E] to-[#0891B2]',
  blue: 'from-[#2563EB] to-[#4F46E5]',
  violet: 'from-[#7C3AED] to-[#5B21B6]',
  rose: 'from-[#E11D48] to-[#BE185D]',
  green: 'from-[#059669] to-[#047857]',
  amber: 'from-[#D97706] to-[#B45309]',
};

const initialsOf = (name: string): string =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('');

function Avatar({ patient, size = 'md' }: { patient: Pick<LookupPatient, 'id' | 'name'>; size?: 'md' | 'lg' }) {
  return (
    <span
      aria-hidden="true"
      className={cn('grid shrink-0 place-items-center bg-gradient-to-br font-bold text-white', size === 'lg' ? 'h-14 w-14 rounded-[18px] text-[18px]' : 'h-11 w-11 rounded-[14px] text-[14px]', AVATAR_LOOK[AVATAR[patient.id % AVATAR.length]])}
    >
      {initialsOf(patient.name)}
    </span>
  );
}

/** Where the desk is: the patient is found first, then the visit is confirmed and checked in. */
function Steps({ current }: { current: 1 | 2 }) {
  return (
    <ol aria-label="Repeat case steps" className="flex items-center gap-2 text-[13px] font-bold">
      {['Find the patient', 'Today’s visit and check-in'].map((label, index) => {
        const number = index + 1;
        const done = number < current;
        const on = number === current;

        return (
          <li key={label} aria-current={on ? 'step' : undefined} className="flex min-w-0 items-center gap-2">
            {index > 0 && <span aria-hidden="true" className={cn('h-0.5 w-6 rounded-full sm:w-12', current > 1 ? 'bg-[#0F766E]' : 'bg-[#D6E7E4]')} />}
            <span className={cn('grid h-7 w-7 shrink-0 place-items-center rounded-full text-[12px]', done || on ? 'bg-[#0F766E] text-white' : 'bg-[#EEF4F3] text-[#475569]')}>
              {done ? <Check className="h-4 w-4" aria-hidden="true" /> : number}
            </span>
            <span className={cn('truncate', on ? 'text-[#063F3B]' : 'text-[#6E6E73]', !on && 'max-sm:sr-only')}>{label}</span>
          </li>
        );
      })}
    </ol>
  );
}

/** In the queue, or booked today. */
function StatusPills({ patient }: { patient: LookupPatient }) {
  return (
    <>
      {patient.in_queue && <Chip tone="amber">In today’s queue</Chip>}
      {patient.appointment && !patient.in_queue && (
        <Chip tone="blue">
          <CalendarClock className="h-3 w-3" aria-hidden="true" />
          Booked {patient.appointment.time.slice(11, 16)}
        </Chip>
      )}
    </>
  );
}

const sexOf = (patient: LookupPatient): string | null => (patient.gender ? patient.gender.charAt(0).toUpperCase() + patient.gender.slice(1) : null);

/* ------------------------------------------------------------------ search */

/**
 * Find the patient: one field (name, mobile or UHID), then one list of fixed
 * height (recent patients while the field is empty, matches once it has three
 * characters) so the dialog never moves while it searches. Arrow keys move
 * through the rows, Enter picks the highlighted one; nothing is picked for the
 * receptionist. A record merged into another cannot be chosen.
 */
export function RepeatPatientSearch({
  query,
  onQueryChange,
  results,
  recent,
  searching,
  onSelect,
  onRegisterNew,
}: {
  query: string;
  onQueryChange: (query: string) => void;
  results: LookupPatient[];
  recent: LookupPatient[];
  searching: boolean;
  onSelect: (patient: LookupPatient) => void;
  /** No match: register them with New Case instead (absent when this member may not register). */
  onRegisterNew: (() => void) | null;
}) {
  const listId = useId();
  const typed = query.trim();
  const isSearch = typed.length >= 3;
  const rows = isSearch ? results : recent;
  const [active, setActive] = useState(-1);

  // A new list: nothing highlighted until the keyboard or the pointer says so.
  useEffect(() => setActive(-1), [rows]);

  const choosable = (patient: LookupPatient) => patient.status !== 'merged';

  const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (rows.length === 0) {
      return;
    }
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setActive((current) => (current + 1) % rows.length);
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      setActive((current) => (current <= 0 ? rows.length - 1 : current - 1));
    } else if (event.key === 'Enter') {
      event.preventDefault();
      const patient = rows[active];
      if (patient && choosable(patient)) {
        onSelect(patient);
      }
    }
  };

  const caption = isSearch ? (searching ? 'Searching…' : `${results.length} matching ${results.length === 1 ? 'patient' : 'patients'}`) : typed.length > 0 ? 'Type at least 3 characters' : 'Recent patients';

  return (
    <div className="space-y-4">
      <Steps current={1} />

      <div className="relative">
        <Search className="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-[#0F766E]" aria-hidden="true" />
        <input
          type="search"
          autoFocus
          role="combobox"
          aria-expanded={rows.length > 0}
          aria-controls={listId}
          aria-activedescendant={active >= 0 ? `${listId}-${active}` : undefined}
          aria-autocomplete="list"
          aria-label="Find the patient by name, mobile or UHID"
          placeholder="Name, mobile or UHID"
          value={query}
          onChange={(event) => onQueryChange(event.target.value)}
          onKeyDown={onKeyDown}
          enterKeyHint="search"
          className={cn(FIELD, 'pl-12 pr-12 text-[15px] font-semibold [&::-webkit-search-cancel-button]:hidden')}
        />
        {query && (
          <button type="button" onClick={() => onQueryChange('')} aria-label="Clear search" className={cn('absolute right-2.5 top-1/2 grid h-9 w-9 -translate-y-1/2 place-items-center rounded-full text-[#6E6E73] hover:bg-[#F1F5F9]', FOCUS)}>
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        )}
      </div>

      <div className="flex h-5 items-center justify-between" aria-live="polite">
        <GroupLabel>{caption}</GroupLabel>
        {searching && <span className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-[#0F766E] border-t-transparent motion-reduce:animate-none" aria-hidden="true" />}
      </div>

      {/* One height whatever it holds: the dialog stays put; only the list scrolls. */}
      <ul id={listId} role="listbox" aria-label="Patients" className="h-[min(420px,calc(100dvh-370px))] min-h-[220px] space-y-2 overflow-y-auto overscroll-contain rounded-[18px] bg-[#F6F9F9] p-2">
        {rows.map((patient, index) => {
          const enabled = choosable(patient);

          return (
            <li
              key={patient.id}
              id={`${listId}-${index}`}
              role="option"
              aria-selected={index === active}
              aria-disabled={!enabled || undefined}
              onMouseEnter={() => setActive(index)}
              onClick={() => enabled && onSelect(patient)}
              className={cn(
                'group grid min-h-[68px] cursor-pointer grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3.5 rounded-2xl border bg-white px-3.5 py-2.5 md:grid-cols-[auto_minmax(0,1.3fr)_minmax(0,1fr)_auto]',
                index === active ? 'border-[#0F766E] shadow-[0_8px_18px_-14px_#0F766E]' : 'border-[#E6EFED]',
                !enabled && 'cursor-not-allowed opacity-60',
              )}
            >
              <Avatar patient={patient} />
              <span className="min-w-0">
                <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                  <span className="break-words text-[15px] font-bold text-[#1D1D1F]">{patient.name}</span>
                  {patient.uhid && <span className="rounded-md bg-[#F1F5F9] px-1.5 py-0.5 font-mono text-[12px] font-bold text-[#334155]">{patient.uhid}</span>}
                  <StatusPills patient={patient} />
                </span>
                <span className="mt-0.5 flex flex-wrap items-center gap-x-2 text-[12.5px] text-[#6E6E73]">
                  <span className="inline-flex items-center gap-1 font-bold tabular-nums text-[#475569]">
                    <Phone className="h-3 w-3" aria-hidden="true" />
                    {maskPhone(patient.phone)}
                  </span>
                  {patient.age !== null && <span>{patient.age} yrs</span>}
                  {sexOf(patient) && <span>{sexOf(patient)}</span>}
                  {patient.last_seen && <span className="md:hidden">Last visit {formatDay(patient.last_seen.at)}</span>}
                </span>
              </span>
              <span className="hidden min-w-0 text-[12.5px] leading-5 text-[#6E6E73] md:block">
                {patient.last_seen ? (
                  <>
                    <span className="block font-bold text-[#475569]">Last visit {formatDay(patient.last_seen.at)}</span>
                    <span className="block truncate">{patient.last_seen.branch}</span>
                  </>
                ) : (
                  <span>No visits yet</span>
                )}
              </span>
              <span aria-hidden="true" className={cn('grid h-9 w-9 place-items-center rounded-full', index === active && enabled ? 'bg-[#0F766E] text-white' : 'bg-[#F0FDFA] text-[#0F766E]')}>
                <ChevronRight className="h-4 w-4" />
              </span>
            </li>
          );
        })}

        {isSearch && !searching && results.length === 0 && (
          <li className="grid h-full place-items-center">
            <EmptyBlock
              icon={Search}
              tone="slate"
              title={`No patient matches “${typed}”`}
              action={
                onRegisterNew ? (
                  <PButton variant="primary" icon={UserPlus} onClick={onRegisterNew}>
                    Register as a new patient
                  </PButton>
                ) : undefined
              }
            >
              Check the spelling, the mobile number or the UHID.
            </EmptyBlock>
          </li>
        )}

        {!isSearch && recent.length === 0 && (
          <li className="grid h-full place-items-center">
            <EmptyBlock icon={Search} tone="teal" title="Find the patient">
              Type a name, a mobile number or a UHID.
            </EmptyBlock>
          </li>
        )}
      </ul>
    </div>
  );
}

/* ------------------------------------------------------------- patient bar */

/** Who was chosen, once, at the top of the next step: identity, safety flags and the way back to the search. */
export function RepeatPatientBar({ patient, onChange, disabled = false }: { patient: LookupPatient; onChange: () => void; disabled?: boolean }) {
  const facts: [string, string | null][] = [
    ['Mobile', maskPhone(patient.phone) || null],
    ['Age and sex', [patient.age !== null ? `${patient.age} yrs` : null, sexOf(patient)].filter(Boolean).join(' · ') || null],
    ['Last visit', patient.last_seen ? formatDay(patient.last_seen.at) : 'No visits yet'],
    ['At', patient.last_seen?.branch ?? null],
  ];

  return (
    <div className="space-y-4">
      <Steps current={2} />
      <section aria-label="Patient" className="apple-hero rounded-[22px] p-4">
        <div className="flex items-start gap-3.5">
          <Avatar patient={patient} size="lg" />
          <div className="min-w-0 flex-1">
            <h3 className="break-words text-[19px] font-bold leading-6 tracking-[-0.01em] text-[#063F3B]">{patient.name}</h3>
            <div className="mt-1 flex flex-wrap items-center gap-1.5">
              {patient.uhid && <span className="rounded-full bg-white px-2.5 py-1 font-mono text-[12px] font-bold text-[#334155]">{patient.uhid}</span>}
              <StatusPills patient={patient} />
            </div>
          </div>
          <PButton variant="small" icon={RefreshCw} onClick={onChange} disabled={disabled} aria-label="Change patient">
            <span className="max-sm:sr-only">Change</span>
          </PButton>
        </div>
        <dl className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
          {facts
            .filter(([, value]) => value)
            .map(([label, value]) => (
              <div key={label} className="min-w-0 rounded-2xl bg-white/85 px-3 py-2">
                <dt className="text-[12px] font-semibold text-[#6E6E73]">{label}</dt>
                <dd className="break-words text-[13.5px] font-bold text-[#1D1D1F]">{value}</dd>
              </div>
            ))}
        </dl>
        {patient.safety_flags.length > 0 && <SafetyFlags flags={patient.safety_flags} compact className="mt-3" />}
      </section>
    </div>
  );
}

/** One fact inside a step: a tile, the fact, one line of detail. */
function InfoRow({ icon, tone, label, detail }: { icon: LucideIcon; tone: Tone; label: string; detail?: string }) {
  return (
    <div className="flex min-w-0 items-center gap-3 rounded-2xl border border-[#E6EFED] px-3 py-2.5">
      <Tile icon={icon} tone={tone} size="sm" />
      <span className="min-w-0">
        <span className="block break-words text-[14px] font-bold leading-5">{label}</span>
        {detail && <span className="block text-[12.5px] text-[#6E6E73]">{detail}</span>}
      </span>
    </div>
  );
}

/* -------------------------------------------------------------- care choice */

/** A combined clinic, a patient under both: which care today. Nothing is chosen for the desk. */
export function RepeatCareChoice({ onChoose }: { onChoose: (stream: 'dental' | 'physio') => void }) {
  const option = (stream: 'dental' | 'physio', title: string, hint: string, icon: LucideIcon, tone: Tone) => (
    <button type="button" onClick={() => onChoose(stream)} className={cn('apple-card group flex flex-col items-center gap-3 rounded-[22px] px-4 py-7 text-center motion-safe:transition-transform motion-safe:hover:-translate-y-0.5', FOCUS)}>
      <Tile icon={icon} tone={tone} size="lg" />
      <span className="text-[16px] font-bold">{title}</span>
      <span className="text-[13px] text-[#6E6E73]">{hint}</span>
      <span className="inline-flex items-center gap-1 text-[13px] font-bold text-[#0F766E]">
        Choose <ChevronRight className="h-4 w-4" aria-hidden="true" />
      </span>
    </button>
  );

  return (
    <section aria-label="Which visit is today?" className="space-y-3">
      <GroupLabel>Which visit is today?</GroupLabel>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        {option('dental', 'Dental follow-up', 'With the assigned doctor, fee at check-in', Stethoscope, 'blue')}
        {option('physio', 'Physiotherapy session', 'Choose today’s therapist', Activity, 'teal')}
      </div>
    </section>
  );
}

/* ------------------------------------------------------------------- physio */

/** The physiotherapists among today's practitioners at this branch; everyone, when none is recorded under physiotherapy. */
export function physioTherapists(config: IntakeConfig | null): PractitionerOption[] {
  const doctors = config?.doctors ?? [];
  const physio = doctors.filter((doctor) => doctor.module?.key === 'physiotherapy' || doctor.contexts.some((context) => context.specialty === 'physiotherapy' || context.module === 'physiotherapy'));

  return physio.length > 0 ? physio : doctors;
}

/** The therapist to offer first: one on shift, else the first listed. */
export function defaultTherapist(config: IntakeConfig | null): PractitionerOption | null {
  const therapists = physioTherapists(config);

  return therapists.find((therapist) => therapist.shift === 'on_shift') ?? therapists[0] ?? null;
}

/**
 * Physiotherapy repeat visit: the treatment and its package beside today's
 * therapist. The check-in costs nothing at the desk and uses no package
 * session (a session is counted only when the treatment is completed), so the
 * package is shown, never charged here.
 */
export function RepeatPhysioStep({
  config,
  care,
  treatmentId,
  onTreatment,
  loadingCare,
  therapistId,
  onTherapist,
  focus,
  onFocus,
  error,
  disabled = false,
}: {
  config: IntakeConfig | null;
  care: PhysioCare | null;
  /** The treatment this visit continues; with two or more under way the desk picks it. */
  treatmentId: number | null;
  onTreatment: (id: number) => void;
  loadingCare: boolean;
  therapistId: string;
  onTherapist: (id: string) => void;
  focus: string;
  onFocus: (value: string) => void;
  error?: string;
  disabled?: boolean;
}) {
  const therapists = physioTherapists(config);
  const treatment = care?.treatments.find((item) => item.id === treatmentId) ?? care?.treatments[0] ?? null;
  const usable = treatment?.packages.find((pkg) => pkg.remaining > 0) ?? null;
  const others = care && care.treatments.length > 1 ? care.treatments : [];

  return (
    <div className="grid grid-cols-1 items-start gap-4 md:grid-cols-2">
      <SectionCard title="Treatment" icon={Activity} tone="teal" caption="The care this visit continues">
        <div className="space-y-2.5">
          {loadingCare ? (
            <span role="status" aria-label="Loading the treatment" className="block h-16 animate-pulse rounded-2xl bg-[#F1F5F6] motion-reduce:animate-none" />
          ) : treatment ? (
            <>
              {others.length > 0 && (
                <div role="radiogroup" aria-label="Which treatment" className="flex flex-wrap gap-1.5">
                  {others.map((item) => (
                    <button
                      key={item.id}
                      type="button"
                      role="radio"
                      aria-checked={item.id === treatment.id}
                      disabled={disabled}
                      onClick={() => onTreatment(item.id)}
                      className={cn('min-h-10 rounded-full border px-3.5 text-[13px] font-bold', FOCUS, item.id === treatment.id ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7E4] bg-white')}
                    >
                      {item.title}
                    </button>
                  ))}
                </div>
              )}
              <InfoRow icon={ClipboardList} tone="violet" label={treatment.title} detail={`${treatment.sessions_completed} ${treatment.sessions_completed === 1 ? 'session' : 'sessions'} done${treatment.sessions_planned !== null ? ` of ${treatment.sessions_planned} planned` : ''}`} />
              {usable ? (
                <div className="rounded-2xl bg-[#ECFDF5] px-4 py-3">
                  <p className="flex items-center justify-between gap-3 text-[12.5px] font-bold text-[#047857]">
                    <span className="flex min-w-0 items-center gap-1.5">
                      <PackageCheck className="h-4 w-4 shrink-0" aria-hidden="true" />
                      <span className="truncate">{usable.name}</span>
                    </span>
                    <span className="shrink-0 text-[#475569]">of {usable.sessions_total}</span>
                  </p>
                  <p className="mt-1 text-[20px] font-bold tabular-nums">
                    {usable.remaining} {usable.remaining === 1 ? 'session' : 'sessions'} left
                  </p>
                  <span className="mt-1.5 block h-2 overflow-hidden rounded-full bg-white" aria-hidden="true">
                    <span className="block h-full rounded-full bg-[#059669]" style={{ width: `${Math.round((usable.remaining / Math.max(usable.sessions_total, 1)) * 100)}%` }} />
                  </span>
                </div>
              ) : (
                <p className="rounded-2xl bg-[#F6F9F9] px-4 py-3 text-[13px] font-semibold text-[#475569]">No package sessions left on this treatment.</p>
              )}
              {care?.amount_due !== null && care?.amount_due !== undefined && care.amount_due > 0 && <InfoRow icon={IndianRupee} tone="amber" label={`₹${care.amount_due.toLocaleString('en-IN')} due`} detail="On earlier bills" />}
            </>
          ) : (
            <InfoRow icon={ClipboardList} tone="slate" label="No treatment under way" detail="Today’s therapist can start one." />
          )}
        </div>
      </SectionCard>

      <SectionCard title="Today’s therapist" icon={UserCheck} tone="blue" caption={config?.branch?.name ?? 'For this session only'}>
        <div className="space-y-3">
          <div>
            <label htmlFor="repeat-therapist" className={LABEL}>
              Treating therapist <span className="text-[#BE123C]">*</span>
            </label>
            <select
              id="repeat-therapist"
              value={therapistId}
              onChange={(event) => onTherapist(event.target.value)}
              disabled={disabled}
              aria-invalid={error ? true : undefined}
              aria-describedby={error ? 'repeat-therapist-error' : undefined}
              className={cn(FIELD, 'font-bold', error && 'border-[#E11D48]')}
            >
              <option value="" disabled>
                Choose today’s therapist
              </option>
              {therapists.map((therapist) => (
                <option key={therapist.id} value={String(therapist.id)}>
                  {therapist.name}
                  {therapist.shift_label ? ` · ${therapist.shift_label}` : ''}
                </option>
              ))}
            </select>
            {error ? (
              <p id="repeat-therapist-error" className="mt-1.5 text-[12.5px] font-bold text-[#BE123C]">
                {error}
              </p>
            ) : (
              <p className="mt-1.5 text-[12.5px] text-[#6E6E73]">The patient joins this therapist’s queue.</p>
            )}
          </div>
          <div>
            <label htmlFor="repeat-session-focus" className={LABEL}>
              Session focus <span className="font-normal text-[#6E6E73]">(optional)</span>
            </label>
            <input id="repeat-session-focus" type="text" value={focus} onChange={(event) => onFocus(event.target.value)} placeholder="e.g. Mobilisation and strengthening" disabled={disabled} maxLength={255} className={FIELD} />
          </div>
        </div>
      </SectionCard>

      <div className="md:col-span-2">
        <Notice tone="teal">
          <span className="flex items-start gap-2">
            <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            No charge at check-in. A package session is used only when the therapist completes the treatment.
          </span>
        </Notice>
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------- dental */

/**
 * Dental repeat visit: the assigned doctor continues (shown, never chosen
 * here), then the payment as this member's rights allow, in the same payment
 * panel New Case uses. Check in completes from the footer.
 */
export function RepeatDentalStep({
  config,
  doctor,
  caseTitle,
  module,
  paymentState,
  onPayment,
  disabled = false,
}: {
  config: IntakeConfig | null;
  doctor: PractitionerOption | null;
  caseTitle: string | null;
  module: string;
  paymentState: PaymentState;
  onPayment: (patch: Partial<PaymentState>) => void;
  disabled?: boolean;
}) {
  return (
    <div className="grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
      <SectionCard title="Today’s visit" icon={Stethoscope} tone="blue" caption="With the assigned doctor">
        <div className="space-y-2.5">
          <InfoRow icon={Stethoscope} tone="blue" label={doctor?.name ?? 'No doctor available'} detail={doctor?.shift_label ? `Assigned doctor · ${doctor.shift_label}` : 'Assigned doctor'} />
          {caseTitle && <InfoRow icon={ClipboardList} tone="violet" label={caseTitle} detail="Treatment continuing" />}
          <LeaveWarning doctor={doctor} />
          <p className="flex items-start gap-2 text-[12.5px] leading-5 text-[#475569]">
            <UserCheck className="mt-0.5 h-4 w-4 shrink-0 text-[#1D4ED8]" aria-hidden="true" />
            The patient joins this doctor’s queue once you check them in.
          </p>
        </div>
      </SectionCard>

      <div className="apple-card min-w-0 rounded-[22px] p-4 sm:p-5">
        <BillingPaymentSummary config={config} doctor={doctor} module={module} paymentState={paymentState} onChange={onPayment} disabled={disabled} />
      </div>
    </div>
  );
}
