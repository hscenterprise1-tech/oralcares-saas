import { useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Search, UserPlus, UsersRound } from 'lucide-react';
import { ERROR_COPY, errorKind, requestJson } from '@/clinic/http';
import { BTN_SM, Chip, EmptyBlock, ErrorBlock, FOCUS, PatientDialog, PButton, SectionCard, SkeletonRows } from '@/clinic/patients/kit';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { PatientAvatar } from '../../patientVisuals';
import type { Patient360Overview } from '../types';

type Family = Patient360Overview['family'];
type Member = Family['members'][number];
type Found = { id: number; name: string; uhid: string | null; phone_last_digits: string | null };

const rupees = (value: number) => `₹${value.toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;

/** The patient's family at this clinic. Being related opens nobody's record. */
export function FamilyTab({ family }: { family: Family | undefined }) {
  const [adding, setAdding] = useState(false);
  const [removing, setRemoving] = useState<Member | null>(null);
  const [busy, setBusy] = useState(false);

  if (!family) {
    return <SkeletonRows rows={3} />;
  }

  const due = family.members.reduce((sum, member) => sum + (member.due ?? 0), 0);
  const addButton = family.add_url ? (
    <PButton variant="primary" icon={UserPlus} onClick={() => setAdding(true)}>
      Add family member
    </PButton>
  ) : null;

  return (
    <SectionCard title="Family" icon={UsersRound} tone="teal" count={family.members.length} caption={due > 0 ? `Family still owes ${rupees(due)}` : 'Relatives who are patients here.'} actions={family.members.length > 0 ? addButton : undefined}>
      {family.members.length === 0 ? (
        <EmptyBlock icon={UsersRound} tone="teal" title="No family added" action={addButton}>
          Link relatives who are already registered, so the desk can see them together.
        </EmptyBlock>
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {family.members.map((member) => (
            <li key={member.link_id} className="flex min-w-0 flex-col gap-3 rounded-[18px] border border-[#E6EFED] p-3.5">
              <div className="flex items-start gap-3">
                <PatientAvatar name={member.name ?? '?'} quiet={!member.name} />
                <div className="min-w-0">
                  {member.url && member.name ? (
                    <Link href={member.url} className={cn('break-words rounded text-[14.5px] font-bold hover:text-[#0F766E]', FOCUS)}>
                      {member.name}
                    </Link>
                  ) : (
                    <p className="text-[14.5px] font-bold text-[#6E6E73]">A relative you cannot open</p>
                  )}
                  <p className="text-[12.5px] text-[#6E6E73]">{[member.relation, member.uhid].filter(Boolean).join(' · ')}</p>
                </div>
              </div>
              <div className="mt-auto flex flex-wrap items-center gap-2">
                {member.due !== null && (member.due > 0 ? <Chip tone="amber">{rupees(member.due)} due</Chip> : <Chip tone="green">Nothing due</Chip>)}
                {family.remove_url && (
                  <button type="button" onClick={() => setRemoving(member)} className={cn(BTN_SM, 'ml-auto')}>
                    Remove
                  </button>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}

      {adding && family.add_url && <AddFamily family={family} addUrl={family.add_url} onClose={() => setAdding(false)} />}
      {removing && family.remove_url && (
        <PatientDialog
          title="Remove from family?"
          description={`${removing.name ?? 'This relative'} keeps their own record; only the family link is removed.`}
          icon={UsersRound}
          tone="rose"
          size="sm"
          busy={busy}
          onClose={() => setRemoving(null)}
          footer={
            <>
              <PButton variant="ghost" onClick={() => setRemoving(null)} disabled={busy}>
                Cancel
              </PButton>
              <PButton
                variant="danger"
                loading={busy}
                onClick={() => router.delete(family.remove_url!.replace('__LINK__', String(removing.link_id)), { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setRemoving(null) })}
              >
                Remove
              </PButton>
            </>
          }
        >
          <p className="text-[13.5px] text-[#475569]">You can add them again later.</p>
        </PatientDialog>
      )}
    </SectionCard>
  );
}

/** Find the person among the clinic's patients, say how they are related, add. */
function AddFamily({ family, addUrl, onClose }: { family: Family; addUrl: string; onClose: () => void }) {
  const [query, setQuery] = useState('');
  const [found, setFound] = useState<Found[] | null>(null);
  const [picked, setPicked] = useState<Found | null>(null);
  const [relation, setRelation] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const already = new Set(family.members.map((member) => member.patient_id));

  useEffect(() => {
    if (query.trim().length < 2) {
      setFound(null);

      return;
    }
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      requestJson<{ data: Found[] }>('GET', family.search_url, { query: { q: query.trim(), per_page: 8 }, signal: controller.signal })
        .then(({ data }) => setFound(data))
        .catch((exception) => {
          const kind = errorKind(exception);
          if (kind !== 'aborted') {
            setError(ERROR_COPY[kind]);
          }
        });
    }, 300);

    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [query, family.search_url]);

  const save = () =>
    router.post(addUrl, { relative_id: picked!.id, relation }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => setSaving(true),
      onFinish: () => setSaving(false),
      onSuccess: onClose,
      onError: (errors) => setError(Object.values(errors)[0] ?? 'Could not add.'),
    });

  return (
    <PatientDialog
      title="Add a family member"
      description="They must already be registered as a patient here."
      icon={UserPlus}
      busy={saving}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={saving}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={saving} disabled={!picked || !relation} onClick={save}>
            Add to family
          </PButton>
        </>
      }
    >
      {error && <ErrorBlock>{error}</ErrorBlock>}
      {picked ? (
        <>
          <div className="flex flex-wrap items-center gap-3 rounded-2xl bg-[#F0FDFA] p-3">
            <p className="min-w-0 flex-1 break-words text-[14px] font-bold">
              {picked.name} <span className="font-semibold text-[#6E6E73]">{picked.uhid}</span>
            </p>
            <PButton variant="small" onClick={() => setPicked(null)}>
              Change
            </PButton>
          </div>
          <Field label={`${picked.name} is the patient’s…`} htmlFor="family-relation" required>
            <Select id="family-relation" value={relation} placeholder="Choose the relation" options={family.relations} onChange={(event) => setRelation(event.target.value)} />
          </Field>
        </>
      ) : (
        <>
          <Field label="Search a patient" htmlFor="family-search">
            <div className="relative">
              <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[#0F766E]" aria-hidden="true" />
              <Input id="family-search" type="search" autoComplete="off" autoFocus value={query} placeholder="Name, mobile or patient ID" className="pl-10" onChange={(event) => setQuery(event.target.value)} />
            </div>
          </Field>
          {found && (
            <ul className="space-y-2">
              {found
                .filter((row) => !already.has(row.id))
                .map((row) => (
                  <li key={row.id}>
                    <button type="button" onClick={() => setPicked(row)} className={cn('w-full rounded-2xl border border-[#E6EFED] px-3.5 py-2.5 text-left hover:bg-[#F6FDFB]', FOCUS)}>
                      <span className="block text-[14px] font-bold">{row.name}</span>
                      <span className="text-[12.5px] text-[#6E6E73]">{[row.uhid, row.phone_last_digits ? `mobile ending ${row.phone_last_digits}` : null].filter(Boolean).join(' · ')}</span>
                    </button>
                  </li>
                ))}
              {found.length === 0 && <li className="text-[13px] text-[#6E6E73]">No patient found. Register them first.</li>}
            </ul>
          )}
        </>
      )}
    </PatientDialog>
  );
}
