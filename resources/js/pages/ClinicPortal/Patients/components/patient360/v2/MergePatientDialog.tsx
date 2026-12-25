import { useEffect, useState } from 'react';
import { ArrowLeft, Check, GitMerge, Search } from 'lucide-react';
import { ERROR_COPY, errorKind, requestJson } from '@/clinic/http';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { Chip, ErrorBlock, FOCUS, GroupLabel, Notice, PatientDialog, PButton, SkeletonRows } from '@/clinic/patients/kit';
import { Checkbox, Field, Input, Textarea } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { shortDate } from '../../format';

/** A record that may be the same person: a look-alike from the server, or a search result. */
interface Candidate {
  id: number;
  name: string;
  uhid: string | null;
  hint: string;
}

/** One side of the comparison, as `PatientController::compare` sends it for this member. */
interface Side {
  id: number;
  name: string;
  uhid: string | null;
  gender: string | null;
  date_of_birth: string | null;
  age: number | null;
  phone: string | null;
  email: string | null;
  registered_on: string | null;
  allergies: string[] | null;
  counts: Record<string, number>;
}

interface LookAlike {
  id: number;
  name: string;
  uhid: string | null;
  phone_hint: string | null;
  matched_on: string[];
  restricted?: boolean;
}

const label = (record: { name: string; uhid: string | null }) => `${record.name}${record.uhid ? ` (${record.uhid})` : ''}`;

/**
 * Merge two records of one person (the governed `patient.merge`): find the
 * other record, compare the two side by side, choose which to keep. The owner
 * merges directly in Owner Mode, anyone else with the right asks the owner.
 * The server checks everything again.
 */
export function MergePatientDialog({
  onClose,
  mode,
  patient,
  urls,
}: {
  onClose: () => void;
  mode: 'direct' | 'request';
  patient: { id: number; name: string; uhid: string | null };
  urls: { duplicates: string; directory: string; compare: string; request: string; direct: string };
}) {
  const stepUp = useOwnerModeStepUp();
  const [likely, setLikely] = useState<Candidate[] | null>(null);
  const [query, setQuery] = useState('');
  const [found, setFound] = useState<Candidate[]>([]);
  const [other, setOther] = useState<Candidate | null>(null);
  const [sides, setSides] = useState<Side[] | null>(null);
  const [keep, setKeep] = useState<number>(patient.id);
  const [reason, setReason] = useState('');
  const [confirmed, setConfirmed] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const failed = (exception: unknown) => {
    const kind = errorKind(exception);
    if (kind !== 'aborted') {
      setProblem(ERROR_COPY[kind]);
    }
  };

  useEffect(() => {
    const controller = new AbortController();
    requestJson<{ matches: LookAlike[] }>('GET', urls.duplicates, { signal: controller.signal })
      .then(({ matches }) =>
        setLikely(
          matches
            .filter((match) => !match.restricted)
            .map((match) => ({ id: match.id, name: match.name, uhid: match.uhid, hint: [match.phone_hint, `same ${match.matched_on.join(', ').replaceAll('_', ' ')}`].filter(Boolean).join(' · ') })),
        ),
      )
      .catch((exception) => {
        setLikely([]);
        failed(exception);
      });

    return () => controller.abort();
  }, [urls.duplicates]);

  useEffect(() => {
    const term = query.trim();
    if (term.length < 2) {
      setFound([]);

      return;
    }
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      requestJson<{ data: { id: number; name: string; uhid: string | null; phone_last_digits: string | null }[] }>('GET', urls.directory, { query: { q: term, per_page: 8 }, signal: controller.signal })
        .then(({ data }) => setFound(data.filter((row) => row.id !== patient.id).map((row) => ({ id: row.id, name: row.name, uhid: row.uhid, hint: row.phone_last_digits ? `mobile ending ${row.phone_last_digits}` : '' }))))
        .catch(failed);
    }, 300);

    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [query, urls.directory, patient.id]);

  useEffect(() => {
    setSides(null);
    setKeep(patient.id);
    setConfirmed(false);
    if (!other) {
      return;
    }
    const controller = new AbortController();
    requestJson<{ records: Side[] }>('GET', urls.compare.replace('__OTHER__', String(other.id)), { signal: controller.signal })
      .then(({ records }) => setSides(records))
      .catch(failed);

    return () => controller.abort();
  }, [other, urls.compare, patient.id]);

  const submit = () => {
    const problems: Record<string, string> = {};
    if (reason.trim().length < 10) {
      problems.reason = 'Give a reason of at least 10 characters.';
    }
    if (!confirmed) {
      problems.confirm = 'Confirm before continuing.';
    }
    setErrors(problems);
    if (!other || Object.keys(problems).length > 0) {
      return;
    }
    const closed = keep === patient.id ? other.id : patient.id;

    stepUp.submit({
      method: 'post',
      url: mode === 'direct' ? urls.direct : urls.request,
      data: { action: 'patient.merge', target_id: closed, reason: reason.trim(), payload: { survivor_patient_id: keep } },
      onSuccess: onClose,
      onError: (serverErrors) => setErrors(serverErrors as Record<string, string>),
    });
  };

  const list = (title: string, records: Candidate[]) => (
    <div className="space-y-2">
      <GroupLabel>{title}</GroupLabel>
      <ul className="space-y-2">
        {records.map((record) => (
          <li key={record.id}>
            <button type="button" onClick={() => setOther(record)} className={cn('flex min-h-12 w-full flex-col justify-center rounded-2xl border border-[#E6EFED] px-3.5 py-2 text-left hover:border-[#99E6DA] hover:bg-[#F6FDFB]', FOCUS)}>
              <span className="text-[14px] font-bold">{label(record)}</span>
              {record.hint && <span className="text-[12.5px] text-[#6E6E73]">{record.hint}</span>}
            </button>
          </li>
        ))}
      </ul>
    </div>
  );

  const rows: [string, (side: Side) => string][] = [
    ['Patient ID', (side) => side.uhid ?? '—'],
    ['Age and gender', (side) => [side.age !== null ? `${side.age} y` : null, side.gender].filter(Boolean).join(' · ') || '—'],
    ['Date of birth', (side) => shortDate(side.date_of_birth) ?? '—'],
    ['Mobile', (side) => side.phone ?? '—'],
    ['Email', (side) => side.email ?? '—'],
    ['Registered', (side) => shortDate(side.registered_on) ?? '—'],
    ...(sides?.[0]?.allergies !== null ? ([['Allergies', (side: Side) => side.allergies?.join(', ') || 'None recorded']] as [string, (side: Side) => string][]) : []),
    ...Object.keys(sides?.[0]?.counts ?? {}).map((key) => [key, (side: Side) => String(side.counts[key] ?? 0)] as [string, (side: Side) => string]),
  ];
  const kept = sides?.find((side) => side.id === keep);
  const closedSide = sides?.find((side) => side.id !== keep);

  return (
    <>
      <PatientDialog
        title="Merge duplicate records"
        description={mode === 'direct' ? 'Recorded with your name and the time.' : 'The clinic owner decides; nothing changes until then.'}
        icon={GitMerge}
        tone="violet"
        size="lg"
        busy={stepUp.busy}
        onClose={onClose}
        footer={
          <>
            {other && (
              <PButton variant="ghost" icon={ArrowLeft} className="mr-auto" onClick={() => setOther(null)} disabled={stepUp.busy}>
                Choose another
              </PButton>
            )}
            <PButton variant="ghost" onClick={onClose} disabled={stepUp.busy}>
              Cancel
            </PButton>
            {other && (
              <PButton variant="danger" onClick={submit} loading={stepUp.busy} disabled={!sides}>
                {mode === 'direct' ? 'Merge records' : 'Send to the owner'}
              </PButton>
            )}
          </>
        }
      >
        {(errors.governance || errors.action || problem) && <ErrorBlock>{errors.governance || errors.action || problem}</ErrorBlock>}

        {!other ? (
          <>
            {likely === null ? (
              <SkeletonRows rows={2} />
            ) : likely.length > 0 ? (
              list('Looks like the same person', likely)
            ) : (
              <Notice tone="slate">No record shares this mobile number, email, or name and date of birth. Search below.</Notice>
            )}
            <Field label="Search for the other record" htmlFor="merge-search">
              <div className="relative">
                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[#0F766E]" aria-hidden="true" />
                <Input id="merge-search" type="search" autoComplete="off" value={query} placeholder="Name, mobile or patient ID" className="pl-10" onChange={(event) => setQuery(event.target.value)} />
              </div>
            </Field>
            {found.length > 0 && list('Search results', found)}
          </>
        ) : !sides ? (
          <SkeletonRows rows={4} />
        ) : (
          <>
            <GroupLabel>Choose the record to keep</GroupLabel>
            <div className="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Record to keep">
              {sides.map((side) => {
                const on = side.id === keep;

                return (
                  <button
                    key={side.id}
                    type="button"
                    role="radio"
                    aria-checked={on}
                    onClick={() => setKeep(side.id)}
                    className={cn('min-w-0 rounded-[18px] border-2 p-3.5 text-left', FOCUS, on ? 'border-[#0F766E] bg-[#F6FDFB]' : 'border-[#E6EFED] bg-white hover:border-[#99E6DA]')}
                  >
                    <span className="flex items-start justify-between gap-2">
                      <span className="min-w-0 break-words text-[15px] font-bold">{side.name}</span>
                      {on ? (
                        <Chip tone="teal">
                          <Check className="h-3 w-3" aria-hidden="true" /> Keep
                        </Chip>
                      ) : (
                        <Chip tone="rose">Close</Chip>
                      )}
                    </span>
                    <span className="mt-2 block space-y-1">
                      {rows.map(([title, value]) => (
                        <span key={title} className="flex justify-between gap-3 text-[13px]">
                          <span className="shrink-0 text-[#6E6E73]">{title}</span>
                          <span className="min-w-0 break-words text-right font-bold">{value(side)}</span>
                        </span>
                      ))}
                    </span>
                  </button>
                );
              })}
            </div>
            {kept && closedSide && (
              <Notice tone="amber">
                Visits, bills, documents and history of {label(closedSide)} move to {label(kept)}. The other record is closed. It can be undone only while nothing new is recorded on the record kept.
              </Notice>
            )}
            <Field label="Reason" htmlFor="merge-reason" required hint="For example: registered twice at the front desk." error={errors.reason}>
              <Textarea id="merge-reason" value={reason} maxLength={2000} invalid={!!errors.reason} onChange={(event) => setReason(event.target.value)} />
            </Field>
            <div>
              <Checkbox checked={confirmed} onCheckedChange={setConfirmed} label="I have checked that both records are the same person." />
              {errors.confirm && (
                <p role="alert" className="mt-1.5 text-[12px] font-medium text-[#BE123C]">
                  {errors.confirm}
                </p>
              )}
            </div>
          </>
        )}
      </PatientDialog>
      {stepUp.dialog}
    </>
  );
}
