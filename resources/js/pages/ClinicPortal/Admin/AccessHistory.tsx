import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, History, Undo2 } from 'lucide-react';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';

interface Entry {
  id: number;
  at: string;
  by: string;
  text: string;
  can_undo: boolean;
}

/** `AccessHistoryController::index`: the server is the contract. */
interface Props {
  entries: Entry[];
  limit: number;
  links: { base: string; roles: string };
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';

const when = (iso: string) => new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });

export default function AccessHistory(props: Props) {
  return (
    <ClinicPortalShell title="Access history">
      <HistoryPage {...props} />
    </ClinicPortalShell>
  );
}

/** Every change to what anyone may do, newest first, with undo where putting it back is still safe. */
function HistoryPage({ entries, limit, links }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const stepUp = useOwnerModeStepUp();
  const [undoing, setUndoing] = useState<Entry | null>(null);

  return (
    <div className="w-full pb-12">
      <Link href={links.roles} className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-cx-text-2 hover:text-cx-nav-ink">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Roles & permissions
      </Link>
      <PageHeader icon={History} title="Access history" description={`Who changed what anyone may do. The last ${limit} changes are shown.`} />
      {errors.access && <Notice tone="danger" className="mb-4">{errors.access}</Notice>}

      {entries.length === 0 ? (
        <EmptyState title="Nothing has been changed yet" description="Changes to roles and people's access appear here." />
      ) : (
        <ul className={`${SURFACE} divide-y divide-cx-line/60`}>
          {entries.map((entry) => (
            <li key={entry.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
              <div className="min-w-[220px] flex-1">
                <p className="text-[13.5px] font-semibold text-cx-nav-ink">{entry.text}</p>
                <p className="text-[12px] text-cx-text-3">
                  {entry.by} · {when(entry.at)}
                </p>
              </div>
              {entry.can_undo && (
                <Button size="sm" icon={Undo2} disabled={stepUp.busy} onClick={() => setUndoing(entry)}>
                  Undo
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}

      {undoing && (
        <Modal
          open
          onOpenChange={(open) => !open && setUndoing(null)}
          size="sm"
          title="Undo this change?"
          description={undoing.text}
          footer={
            <>
              <Button onClick={() => setUndoing(null)} disabled={stepUp.busy}>Cancel</Button>
              <Button tone="primary" disabled={stepUp.busy} onClick={() => stepUp.submit({ method: 'post', url: `${links.base}/${undoing.id}/undo`, onSuccess: () => setUndoing(null), onError: () => setUndoing(null) })}>Undo</Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">It goes back to how it was before, from the person's next page. The undo is recorded too.</p>
        </Modal>
      )}
      {stepUp.dialog}
    </div>
  );
}
