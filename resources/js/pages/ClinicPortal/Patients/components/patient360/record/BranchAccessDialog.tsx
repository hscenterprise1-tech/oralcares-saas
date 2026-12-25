import { useCallback, useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { ERROR_COPY, errorKind, requestJson } from '@/clinic/http';
import { Chip, EmptyBlock, ErrorBlock, GroupLabel, PatientDialog, PButton, SkeletonRows } from '@/clinic/patients/kit';
import { Field, Select } from '@/clinic/ui/controls';
import { shortDate } from '../../format';

type Open = { id: number; name: string; source: string; since: string | null; last_seen: string | null; withdrawable: boolean };
type Payload = { open: Open[]; available: { id: number; name: string }[] };

const HOW: Record<string, string> = { registration: 'Registered here', shared: 'Shared', booking: 'Booked here', visit: 'Visited', billing: 'Billed here', backfill: 'From past records' };

/**
 * Where a patient's record is open, opening it at another branch, and taking a
 * share back (`PatientController::branches`). The record is the clinic's and
 * does not move. A share is withdrawn only while that branch has recorded
 * nothing; the server decides and checks again.
 */
export function BranchAccessDialog({ urls, patientName, onClose }: { urls: { list_url: string; url: string; remove_url: string }; patientName: string; onClose: () => void }) {
  const [data, setData] = useState<Payload | null>(null);
  const [branch, setBranch] = useState('');
  const [confirming, setConfirming] = useState<Open | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => {
    requestJson<Payload>('GET', urls.list_url)
      .then(setData)
      .catch((exception) => {
        const kind = errorKind(exception);
        if (kind !== 'aborted') {
          setProblem(ERROR_COPY[kind]);
        }
      });
  }, [urls.list_url]);
  useEffect(load, [load]);

  const options = {
    preserveScroll: true,
    preserveState: true,
    onStart: () => {
      setBusy(true);
      setProblem(null);
    },
    onFinish: () => setBusy(false),
    onError: (errors: Record<string, string>) => setProblem(Object.values(errors)[0] ?? 'Not saved.'),
  };
  const share = () =>
    router.post(urls.url, { branch_id: Number(branch) }, {
      ...options,
      onSuccess: () => {
        setBranch('');
        load();
      },
    });
  const withdraw = (row: Open) =>
    router.delete(urls.remove_url.replace('__BRANCH__', String(row.id)), {
      ...options,
      onSuccess: () => {
        setConfirming(null);
        load();
      },
    });

  return (
    <PatientDialog
      title="Branch access"
      description={`${patientName}. Staff at a branch listed here can find and open the record.`}
      icon={Building2}
      tone="blue"
      busy={busy}
      onClose={onClose}
      footer={
        <PButton variant="ghost" onClick={onClose} disabled={busy}>
          Done
        </PButton>
      }
    >
      {problem && <ErrorBlock onRetry={data ? undefined : load}>{problem}</ErrorBlock>}
      {!data ? (
        !problem && <SkeletonRows rows={3} />
      ) : (
        <>
          <GroupLabel>Open at</GroupLabel>
          {data.open.length === 0 ? (
            <EmptyBlock icon={Building2} title="No branch yet">
              The record opens at a branch once the patient is registered or seen there.
            </EmptyBlock>
          ) : (
            <ul className="space-y-2">
              {data.open.map((row) => (
                <li key={row.id} className="rounded-2xl border border-[#E6EFED] px-3.5 py-2.5">
                  <div className="flex flex-wrap items-center gap-2">
                    <div className="min-w-0 flex-1 basis-[180px]">
                      <p className="text-[14px] font-bold">{row.name}</p>
                      <p className="text-[12.5px] text-[#6E6E73]">{[row.since ? `since ${shortDate(row.since)}` : null, row.last_seen ? `last activity ${shortDate(row.last_seen)}` : null].filter(Boolean).join(' · ')}</p>
                    </div>
                    <Chip tone={row.source === 'shared' ? 'violet' : 'teal'}>{HOW[row.source] ?? 'Seen here'}</Chip>
                    {row.withdrawable && confirming?.id !== row.id && (
                      <PButton variant="small" onClick={() => setConfirming(row)}>
                        Withdraw
                      </PButton>
                    )}
                  </div>
                  {confirming?.id === row.id && (
                    <div className="mt-2 flex flex-wrap items-center gap-2 rounded-2xl bg-[#FFF1F2] p-2.5">
                      <p className="min-w-0 flex-1 basis-[180px] text-[13px] font-semibold text-[#9F1239]">Staff at {row.name} will no longer find this record.</p>
                      <PButton variant="small" onClick={() => setConfirming(null)} disabled={busy}>
                        Keep
                      </PButton>
                      <PButton variant="danger" loading={busy} onClick={() => withdraw(row)}>
                        Withdraw access
                      </PButton>
                    </div>
                  )}
                </li>
              ))}
            </ul>
          )}

          {data.available.length > 0 && (
            <div className="flex flex-wrap items-end gap-2 rounded-2xl bg-[#F6F9F9] p-3">
              <Field label="Open at another branch" htmlFor="share-branch" className="flex-1 basis-[200px]">
                <Select id="share-branch" value={branch} placeholder="Choose a branch" onChange={(event) => setBranch(event.target.value)} options={data.available.map((item) => ({ value: String(item.id), label: item.name }))} />
              </Field>
              <PButton variant="primary" loading={busy} disabled={!branch} onClick={share}>
                Share
              </PButton>
            </div>
          )}
        </>
      )}
    </PatientDialog>
  );
}
