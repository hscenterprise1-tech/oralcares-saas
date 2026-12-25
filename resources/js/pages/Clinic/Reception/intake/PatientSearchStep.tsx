import { useEffect, useId, useRef, useState, type KeyboardEvent } from 'react';
import { CalendarClock, Search, SearchX, UserPlus, Users } from 'lucide-react';
import { cn } from '@/lib/utils';
import { humanize, Spinner } from '@/clinic';
import { errorKind, requestJson } from '@/clinic/http';
import { BTN_PRIMARY, Chip, EmptyBlock, ErrorBlock } from '@/clinic/patients/kit';
import { PatientAvatar } from '@/pages/ClinicPortal/Patients/components/patientVisuals';
import { SafetyFlags } from './SafetyFlags';
import { formatDay, maskPhone, type IntakeConfig, type LookupPatient } from './types';

const RECENT_FRESH_MS = 30_000;
/** "Seen here lately", per branch, for the page's life: shown at once on the next opening, re-read when stale. */
const recentByBranch = new Map<number, { at: number; patients: LookupPatient[] }>();

/**
 * Repeat Case, step one: find the patient. The search box has focus the
 * moment the dialog opens. Typing searches the server (debounced, at most
 * eight results, nothing preloaded but a short "seen here lately" list);
 * arrows move through the results and Enter picks the highlighted one —
 * only once the results for what is typed have arrived; while a search is
 * still running Enter does nothing, so nobody is chosen unseen. Each row
 * carries the last four digits of the mobile to tell namesakes apart. The
 * list is a listbox the search box controls, so a screen reader follows.
 */
export function PatientSearchStep({
  config,
  query,
  onQueryChange,
  onSelect,
  onRegisterNew = null,
}: {
  config: IntakeConfig;
  query: string;
  onQueryChange: (query: string) => void;
  onSelect: (patient: LookupPatient) => void;
  /** Nobody matches: offer New Case instead (when this member may register). */
  onRegisterNew?: (() => void) | null;
}) {
  const [results, setResults] = useState<LookupPatient[]>([]);
  // Which query the results answer: Enter never picks from an older search.
  const [resultsFor, setResultsFor] = useState('');
  const [recent, setRecent] = useState<LookupPatient[] | null>(null);
  const [state, setState] = useState<'idle' | 'loading' | 'error'>('idle');
  // The highlighted row: none until reception hovers or uses the arrow keys, so nothing looks chosen by itself.
  const [active, setActive] = useState(-1);
  const listId = useId();
  const inputRef = useRef<HTMLInputElement>(null);
  const searching = query.trim().length >= 3;
  const shown = searching ? (resultsFor === query.trim() ? results : []) : (recent ?? []);

  useEffect(() => {
    inputRef.current?.focus();
    // The last list read at this branch shows at once; it is re-read when older than half a minute.
    const kept = recentByBranch.get(config.branch.id);
    if (kept) {
      setRecent(kept.patients);
    }
    if (!kept || Date.now() - kept.at > RECENT_FRESH_MS) {
      requestJson<{ patients: LookupPatient[] }>('GET', route('clinic.reception.check-in.recent'))
        .then((response) => {
          recentByBranch.set(config.branch.id, { at: Date.now(), patients: response.patients });
          setRecent(response.patients);
        })
        .catch(() => setRecent((current) => current ?? []));
    }
  }, [config.branch.id]);

  useEffect(() => {
    if (!searching) {
      setResults([]);
      setState('idle');

      return;
    }
    const controller = new AbortController();
    const timer = window.setTimeout(async () => {
      setState('loading');
      try {
        const response = await requestJson<{ patients: LookupPatient[] }>('GET', route('clinic.reception.check-in.search'), { query: { q: query.trim() }, signal: controller.signal });
        setResults(response.patients);
        setResultsFor(query.trim());
        setActive(-1);
        setState('idle');
      } catch (error) {
        if (errorKind(error) !== 'aborted') {
          setState('error');
        }
      }
    }, 250);

    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [query, searching]);

  const fresh = !searching || resultsFor === query.trim();
  const noMatch = searching && fresh && state === 'idle' && results.length === 0;

  const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    // Results for what is typed have not arrived yet: Enter waits for the receptionist to see them.
    if (event.key === 'Enter' && searching && !fresh) {
      event.preventDefault();

      return;
    }
    if (shown.length === 0) {
      return;
    }
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setActive((index) => (index + 1) % shown.length);
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      setActive((index) => (index <= 0 ? shown.length - 1 : index - 1));
    } else if (event.key === 'Enter') {
      event.preventDefault();
      // Only a row reception has highlighted is taken: Enter alone never picks the top result.
      if (active >= 0 && active < shown.length) {
        pick(shown[active]);
      }
    }
  };

  function pick(patient: LookupPatient) {
    onSelect(patient);
  }

  const specialtyLabel = (key: string) => config.specialties.find((specialty) => specialty.key === key)?.label ?? humanize(key);

  return (
    <div className="space-y-2.5">
      <div className="relative">
        <Search className="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-[#0F766E]" aria-hidden="true" />
        <input
          ref={inputRef}
          type="search"
          role="combobox"
          aria-expanded={shown.length > 0}
          aria-controls={listId}
          aria-activedescendant={active >= 0 && active < shown.length ? `${listId}-${active}` : undefined}
          aria-autocomplete="list"
          aria-label="Find the patient by mobile, patient number or name"
          placeholder="Name, mobile or patient ID"
          value={query}
          onChange={(event) => onQueryChange(event.target.value)}
          onKeyDown={onKeyDown}
          enterKeyHint="search"
          className="h-14 w-full rounded-full border border-[#D6E7E4] bg-white pl-12 pr-12 text-[16px] font-semibold text-[#1D1D1F] shadow-[0_14px_28px_-22px_rgba(6,63,59,0.45)] placeholder:font-normal placeholder:text-[#6E6E73] focus:border-[#0F766E] focus:outline-none focus:ring-4 focus:ring-[#0F766E]/15"
        />
        {state === 'loading' && <Spinner className="absolute right-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-[#14917F]" />}
      </div>

      {/* No results is said once, in the box below; this line counts, or says what it is listing. */}
      {!noMatch && (
        <p className="flex items-center gap-1.5 text-[12px] font-semibold text-[#64748B]" aria-live="polite">
          {searching ? (
            <>
              <Search className="h-3.5 w-3.5" aria-hidden="true" />
              {state === 'loading' || !fresh ? 'Searching…' : `${results.length} matching ${results.length === 1 ? 'patient' : 'patients'} · choose one`}
            </>
          ) : (
            <>
              <Users className="h-3.5 w-3.5" aria-hidden="true" />
              {query.trim() !== '' ? 'Type at least 3 characters' : recent === null ? 'Loading recent patients…' : `Seen at ${config.branch.name} lately`}
            </>
          )}
        </p>
      )}

      {state === 'error' && <ErrorBlock>The search did not finish. Check the connection and type again.</ErrorBlock>}

      <ul id={listId} role="listbox" aria-label="Patients" className="space-y-2">
        {shown.map((patient, index) => {
          const isActive = index === active;
          const facts = [patient.uhid, maskPhone(patient.phone), [patient.age !== null ? `${patient.age}` : null, patient.gender ? humanize(patient.gender) : null].filter(Boolean).join(' · ')].filter(Boolean);

          return (
            <li
              key={patient.id}
              id={`${listId}-${index}`}
              role="option"
              aria-selected={isActive}
              onMouseEnter={() => setActive(index)}
              onClick={() => pick(patient)}
              className={cn(
                'apple-card group flex cursor-pointer items-center gap-3 rounded-[18px] px-3.5 py-3 text-[#1D1D1F]',
                isActive && 'apple-card-on',
              )}
            >
              <PatientAvatar name={patient.name} />
              <div className="min-w-0 flex-1">
                <p className="break-words text-[15px] font-bold leading-5">{patient.name}</p>
                <p className="text-[12.5px] tabular-nums text-[#6E6E73]">{facts.join(' · ')}</p>
                <div className="mt-1 flex flex-wrap items-center gap-1.5">
                  {patient.specialties.length > 0 && <Chip tone="teal">{patient.specialties.map(specialtyLabel).join(', ')}</Chip>}
                  {patient.last_seen && <Chip tone="slate">Last visit {formatDay(patient.last_seen.at)}</Chip>}
                  {patient.appointment && (
                    <Chip tone="blue">
                      <CalendarClock className="h-3 w-3" aria-hidden="true" />
                      Booked {patient.appointment.time.slice(11, 16)}
                    </Chip>
                  )}
                  {patient.in_queue && <Chip tone="amber">In today&apos;s queue</Chip>}
                </div>
                <SafetyFlags flags={patient.safety_flags} compact className="mt-1.5" />
              </div>
              <span aria-hidden="true" className={cn('hidden rounded-full px-3 py-1.5 text-[12px] font-bold sm:inline', isActive ? 'bg-[#0F766E] text-white' : 'bg-[#F1F6F5] text-[#475569]')}>
                Select ↵
              </span>
            </li>
          );
        })}
      </ul>

      {noMatch && (
        <div role="status" className="apple-card rounded-[22px]">
          <EmptyBlock
            icon={SearchX}
            tone="amber"
            title={`No patient matches “${query.trim()}”`}
            action={
              onRegisterNew ? (
                <button type="button" onClick={onRegisterNew} className={BTN_PRIMARY}>
                  <UserPlus className="h-4 w-4" aria-hidden="true" />
                  Register as a new patient
                </button>
              ) : undefined
            }
          >
            Check the spelling, or try the mobile number.
          </EmptyBlock>
        </div>
      )}
    </div>
  );
}
