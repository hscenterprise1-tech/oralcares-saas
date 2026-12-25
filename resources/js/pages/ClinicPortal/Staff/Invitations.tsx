import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Mail, MailX, MoreHorizontal, Send, UserRound } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { SearchPill } from '@/clinic/ui/colourful';
import { Menu, type MenuItem } from '@/clinic/ui/Menu';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { EmptyState } from '@/clinic/ui/states';
import { PillTabs } from '@/clinic/ui/Tabs';
import { cn } from '@/lib/utils';
import { Pill, SURFACE } from '@/pages/ClinicPortal/Admin/components/workspace/kit';
import { shortDate } from './components/format';
import { TeamTabs, type TeamLinks } from './components/TeamTabs';

type State = 'pending' | 'expired' | 'accepted' | 'cancelled';
type Filter = 'all' | State;

interface Row {
  id: number;
  employee_id: number;
  name: string | null;
  staff_type_label: string | null;
  email: string;
  state: State;
  sent_by: string | null;
  sent_at: string | null;
  expires_at: string | null;
  accepted_at: string | null;
  can_resend: boolean;
  can_cancel: boolean;
}

/** `LoginAccessController::invitations`: the server is the contract. */
interface Props {
  rows: Row[];
  counts: Record<Filter, number>;
  links: TeamLinks & { resend: string; revoke: string; profile: string };
}

const STATES: Record<State, ['amber' | 'rose' | 'green' | 'slate', string]> = {
  pending: ['amber', 'Waiting'],
  expired: ['rose', 'Expired'],
  accepted: ['green', 'Accepted'],
  cancelled: ['slate', 'Cancelled'],
};

export default function Invitations(props: Props) {
  return (
    <ClinicPortalShell title="Invitations">
      <InvitationsPage {...props} />
    </ClinicPortalShell>
  );
}

/** Every invitation sent: who is waiting, whose link ran out, who joined. The link itself is never shown. */
function InvitationsPage({ rows, counts, links }: Props) {
  const [filter, setFilter] = useState<Filter>('all');
  const [search, setSearch] = useState('');
  const [cancelling, setCancelling] = useState<Row | null>(null);
  const [busy, setBusy] = useState(false);
  const url = (template: string, id: number) => template.replace('__ID__', String(id));
  const stay = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setCancelling(null); } };

  const shown = useMemo(
    () => rows.filter((row) => (filter === 'all' || row.state === filter) && (search.trim() === '' || `${row.name ?? ''} ${row.email}`.toLowerCase().includes(search.trim().toLowerCase()))),
    [rows, filter, search],
  );

  const menu = (row: Row): MenuItem[] => [
    ...(row.can_resend ? [{ key: 'resend', label: row.state === 'pending' ? 'Send again' : 'Send a new invitation', icon: Mail, onSelect: () => router.post(url(links.resend, row.employee_id), {}, stay) }] : []),
    ...(row.can_cancel ? [{ key: 'cancel', label: 'Cancel invitation', icon: MailX, danger: true, onSelect: () => setCancelling(row) }] : []),
    { key: 'profile', label: 'Open profile', icon: UserRound, href: url(links.profile, row.employee_id) },
  ];

  return (
    <div className="w-full pb-12">
      <PageHeader icon={Send} title="Invitations" description="Who has been invited to sign in, who is still to accept, and whose link has run out." />
      <TeamTabs active="invitations" links={links} />

      <div className="mb-4 flex flex-wrap items-center gap-3">
        <PillTabs
          label="Invitation state"
          value={filter}
          onChange={setFilter}
          options={[
            { key: 'all', label: 'All', count: counts.all },
            { key: 'pending', label: 'Waiting', count: counts.pending },
            { key: 'expired', label: 'Expired', count: counts.expired },
            { key: 'accepted', label: 'Accepted', count: counts.accepted },
            { key: 'cancelled', label: 'Cancelled', count: counts.cancelled },
          ]}
        />
        <SearchPill className="min-w-0" label="Search invitations" placeholder="Search name or email" value={search} onChange={setSearch} />
      </div>

      {shown.length === 0 ? (
        <EmptyState
          title={rows.length === 0 ? 'No invitations yet' : 'Nothing here'}
          description={rows.length === 0 ? 'Invite someone from their staff profile or from Sign-in access.' : 'No invitation matches this view and search.'}
          action={rows.length > 0 ? <Button onClick={() => { setFilter('all'); setSearch(''); }}>Show all</Button> : undefined}
        />
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-[#EEF2F6]')}>
          {shown.map((row) => {
            const [tone, label] = STATES[row.state];

            return (
              <li key={row.id} className="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 px-4 py-3.5 sm:flex sm:flex-wrap sm:gap-x-4 sm:px-5">
                <PersonAvatar name={row.name ?? row.email} />
                <div className="min-w-0 sm:flex-1 sm:basis-48">
                  <p className="truncate text-[14.5px] font-bold text-[#1D1D1F]">{row.name ?? 'Removed person'}</p>
                  <p className="truncate text-[12.5px] text-[#55555C]">{[row.staff_type_label, row.email].filter(Boolean).join(' · ')}</p>
                </div>
                <div className="sm:order-last">
                  <Menu
                    label={`Actions for ${row.name ?? row.email}`}
                    items={menu(row)}
                    trigger={
                      <button type="button" aria-label={`Actions for ${row.name ?? row.email}`} className="grid h-11 w-11 shrink-0 place-items-center rounded-full text-[#55555C] hover:bg-[#EEF2F6] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4]">
                        <MoreHorizontal className="h-5 w-5" aria-hidden="true" />
                      </button>
                    }
                  />
                </div>
                <div className="col-span-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 sm:contents">
                  <div className="order-first sm:order-none sm:w-28 sm:shrink-0">
                    <Pill tone={tone}>{label}</Pill>
                  </div>
                  <p className="text-[12.5px] text-[#55555C] sm:w-40 sm:shrink-0">Sent {shortDate(row.sent_at)}{row.sent_by ? ` by ${row.sent_by}` : ''}</p>
                  <p className="text-[12.5px] text-[#55555C] sm:w-36 sm:shrink-0">
                    {row.state === 'accepted' ? `Joined ${shortDate(row.accepted_at)}` : row.state === 'cancelled' ? 'Link stopped' : `${row.state === 'expired' ? 'Ended' : 'Until'} ${shortDate(row.expires_at)}`}
                  </p>
                </div>
              </li>
            );
          })}
        </ul>
      )}

      <Notice tone="info" className="mt-4">
        Each invitation link works once and ends after a few days. Sending a new one stops the earlier link. Invitations use a login seat only once they are accepted.
      </Notice>

      {cancelling && (
        <Modal
          open
          onOpenChange={(open) => !open && setCancelling(null)}
          size="sm"
          title={`Cancel the invitation to ${cancelling.name ?? cancelling.email}?`}
          description="The link in their email stops working. You can send a new invitation later."
          footer={
            <>
              <Button onClick={() => setCancelling(null)} disabled={busy}>Not now</Button>
              <Button tone="danger" loading={busy} onClick={() => router.post(url(links.revoke, cancelling.id), {}, stay)}>Cancel invitation</Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">{cancelling.email}</p>
        </Modal>
      )}
    </div>
  );
}
