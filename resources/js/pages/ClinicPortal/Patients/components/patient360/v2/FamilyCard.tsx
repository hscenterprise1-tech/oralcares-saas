import { useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { UserPlus, UsersRound, X } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Chips, SearchPill } from '@/clinic/ui/colourful';
import { Modal } from '@/clinic/ui/Modal';
import type { Patient360Overview } from '../types';
import { BTN_SM, Card, Empty, Pill, money } from './ui';

type Family = Patient360Overview['family'];
type Found = { id: number; name: string; uhid: string | null; phone_last_digits: string | null };

/** The patient's family at this clinic, with what each still owes. */
export function FamilyCard({ family }: { family: Family }) {
  const [adding, setAdding] = useState(false);
  const total = family.members.reduce((sum, member) => sum + (member.due ?? 0), 0);

  if (family.members.length === 0 && !family.add_url) {
    return null;
  }

  const remove = (linkId: number, name: string) => {
    if (family.remove_url && window.confirm(`Remove ${name} from this family? Their record stays as it is.`)) {
      router.delete(family.remove_url.replace('__LINK__', String(linkId)), { preserveScroll: true });
    }
  };

  return (
    <Card
      title="Family"
      caption={total > 0 ? `Family still owes ${money(total)}` : 'Family members at this clinic'}
      icon={UsersRound}
      tone="teal"
      action={
        family.add_url ? (
          <button type="button" className={BTN_SM} onClick={() => setAdding(true)}>
            <UserPlus className="h-3.5 w-3.5" aria-hidden="true" /> Add
          </button>
        ) : null
      }
    >
      {family.members.length === 0 ? (
        <Empty>No family added yet.</Empty>
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {family.members.map((member) => (
            <li key={member.link_id} className="flex items-start gap-3 rounded-2xl bg-gradient-to-br from-[#F0FDFA] to-white p-3 ring-1 ring-[#D6E7EC]">
              <div className="min-w-0 flex-1">
                <Link href={member.url} className="break-words text-[14.5px] font-bold text-cx-nav-ink hover:text-[#0F766E] hover:underline">
                  {member.name}
                </Link>
                <p className="text-[12.5px] text-cx-text-2">{[member.relation, member.uhid].filter(Boolean).join(' · ')}</p>
                {member.due !== null && <p className="mt-1.5">{member.due > 0 ? <Pill tone="amber">{money(member.due)} due</Pill> : <Pill tone="mint">Nothing due</Pill>}</p>}
              </div>
              {family.remove_url && (
                <button type="button" onClick={() => remove(member.link_id, member.name)} aria-label={`Remove ${member.name} from the family`} className="grid h-8 w-8 shrink-0 place-items-center rounded-full text-cx-text-3 hover:bg-rose-50 hover:text-rose-700">
                  <X className="h-4 w-4" aria-hidden="true" />
                </button>
              )}
            </li>
          ))}
        </ul>
      )}
      {adding && family.add_url && <AddFamily family={family} addUrl={family.add_url} onClose={() => setAdding(false)} />}
    </Card>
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
    const abort = new AbortController();
    const timer = window.setTimeout(() => {
      fetch(`${family.search_url}?q=${encodeURIComponent(query.trim())}`, { headers: { Accept: 'application/json' }, signal: abort.signal })
        .then((response) => (response.ok ? response.json() : Promise.reject()))
        .then((page: { data: Found[] }) => setFound(page.data.slice(0, 8)))
        .catch(() => !abort.signal.aborted && setError('Search did not work. Try again.'));
    }, 300);

    return () => {
      window.clearTimeout(timer);
      abort.abort();
    };
  }, [query, family.search_url]);

  const save = () => {
    if (!picked || !relation) {
      return;
    }
    router.post(
      addUrl,
      { relative_id: picked.id, relation },
      {
        preserveScroll: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
        onSuccess: onClose,
        onError: (errors) => setError(Object.values(errors)[0] ?? 'Could not add.'),
      },
    );
  };

  return (
    <Modal open onOpenChange={(open) => !open && onClose()} title="Add a family member" description="They must already be registered as a patient here.">
      <div className="space-y-4">
        {picked ? (
          <div className="flex items-center justify-between gap-3 rounded-2xl bg-[#F0FDFA] p-3 ring-1 ring-[#D6E7EC]">
            <p className="min-w-0 break-words text-[14px] font-bold text-cx-nav-ink">
              {picked.name} <span className="font-medium text-cx-text-2">{picked.uhid}</span>
            </p>
            <button type="button" className={BTN_SM} onClick={() => setPicked(null)}>
              Change
            </button>
          </div>
        ) : (
          <>
            <SearchPill label="Search a patient" placeholder="Name, phone or file number" value={query} onChange={setQuery} className="sm:max-w-none" />
            {found && (
              <ul className="space-y-2">
                {found.filter((row) => !already.has(row.id)).map((row) => (
                  <li key={row.id}>
                    <button type="button" onClick={() => setPicked(row)} className="w-full rounded-2xl p-3 text-left ring-1 ring-[#D6E7EC] hover:bg-[#F0FDFA]">
                      <span className="block break-words text-[14px] font-bold text-cx-nav-ink">{row.name}</span>
                      <span className="text-[12.5px] text-cx-text-2">{[row.uhid, row.phone_last_digits ? `mobile ending ${row.phone_last_digits}` : null].filter(Boolean).join(' · ')}</span>
                    </button>
                  </li>
                ))}
                {found.length === 0 && <li className="text-[13px] text-cx-text-2">No patient found. Register them first.</li>}
              </ul>
            )}
          </>
        )}

        {picked && (
          <div>
            <p className="mb-2 text-[13px] font-bold text-cx-nav-ink">{picked.name} is the patient’s…</p>
            <Chips label="Relation" value={relation} options={family.relations} onChange={setRelation} />
          </div>
        )}
        {error && (
          <p role="alert" className="text-[13px] font-semibold text-rose-700">
            {error}
          </p>
        )}
        <div className="flex justify-end gap-2">
          <Button onClick={onClose}>Cancel</Button>
          <Button tone="primary" onClick={save} disabled={!picked || !relation || saving}>
            Add to family
          </Button>
        </div>
      </div>
    </Modal>
  );
}
