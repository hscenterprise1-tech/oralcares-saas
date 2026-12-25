import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Ban, KeyRound, LockOpen, LogOut, Mail, MailX, MoreHorizontal, RotateCcw, ShieldCheck, UserRound } from 'lucide-react';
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
import { humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { Pill, SURFACE } from '@/pages/ClinicPortal/Admin/components/workspace/kit';
import { ago, shortDate } from './components/format';
import { REASON_MIN, ReasonField, reasonOk } from './components/ReasonField';
import { TeamTabs, type TeamLinks } from './components/TeamTabs';

type State = 'active' | 'pending' | 'expired' | 'inactive' | 'suspended' | 'no_login';
type Filter = 'all' | 'active' | 'pending' | 'inactive' | 'no_login' | 'locked';

interface Person {
  lock: { locked: boolean; seconds_left: number; failures: number; last_failed_at: string | null } | null;
  sessions: { count: number; last_active_at: string | null } | null;
  can_unlock: boolean;
  id: number;
  name: string;
  employee_code: string | null;
  staff_type_label: string | null;
  email: string | null;
  state: State;
  roles: string[];
  primary_branch: string | null;
  branches: string[];
  has_all_branches: boolean;
  last_login: string | null;
  invitation_expires_at: string | null;
  is_owner: boolean;
  is_self: boolean;
  can_resend: boolean;
  can_revoke: boolean;
  can_reset: boolean;
  can_sign_out: boolean;
  invitation_id: number | null;
}

/** `LoginAccessController::index`: the server is the contract. */
interface Props {
  people: Person[];
  counts: Record<Filter, number>;
  seats: { doctors: { used: number; allowed: number | null }; staff: { used: number; allowed: number | null }; users: { used: number; allowed: number | null } } | null;
  links: TeamLinks & { resend: string; reset: string; signOut: string; unlock: string; revoke: string; status: string; profile: string };
}

const STATES: Record<State, ['green' | 'amber' | 'slate' | 'rose', string]> = {
  active: ['green', 'Can sign in'],
  pending: ['amber', 'Invitation sent'],
  expired: ['rose', 'Invitation expired'],
  inactive: ['slate', 'Switched off'],
  suspended: ['rose', 'Suspended'],
  no_login: ['slate', 'No login'],
};

const FILTER_STATES: Record<Exclude<Filter, 'all' | 'locked'>, State[]> = {
  active: ['active'],
  pending: ['pending', 'expired'],
  inactive: ['inactive', 'suspended'],
  no_login: ['no_login'],
};

type Action = { kind: 'signOut' | 'suspend' | 'reset' | 'revoke' | 'unlock'; person: Person };

/** "about 1 minute" for a lock with `seconds` left: it clears itself, so never a bare count of seconds. */
const lockLeft = (seconds: number) => (seconds <= 60 ? 'under a minute' : `${Math.ceil(seconds / 60)} minutes`);

export default function Logins(props: Props) {
  return (
    <ClinicPortalShell title="Sign-in access">
      <LoginsPage {...props} />
    </ClinicPortalShell>
  );
}

/** Who can sign in, who is waiting to, and the controls over each login. */
function LoginsPage({ people, counts, seats, links }: Props) {
  const [filter, setFilter] = useState<Filter>('all');
  const [search, setSearch] = useState('');
  const [action, setAction] = useState<Action | null>(null);
  const [busy, setBusy] = useState(false);
  const url = (template: string, id: number) => template.replace('__ID__', String(id));

  const shown = useMemo(
    () =>
      people.filter(
        (person) =>
          (filter === 'all' || (filter === 'locked' ? person.lock?.locked : FILTER_STATES[filter].includes(person.state))) &&
          (search.trim() === '' || `${person.name} ${person.email ?? ''} ${person.employee_code ?? ''} ${person.roles.join(' ')}`.toLowerCase().includes(search.trim().toLowerCase())),
      ),
    [people, filter, search],
  );

  const [reason, setReason] = useState('');
  const [reasonError, setReasonError] = useState<string | null>(null);
  /** A refused reactivation (no free seat): said on the page, since no box is open to carry it. */
  const [statusError, setStatusError] = useState<string | null>(null);
  const ask = (next: Action) => {
    setReason('');
    setReasonError(null);
    setAction(next);
  };
  const stay = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
  // A refused reason keeps the box open with the server's message; anything else closes it.
  const stayOpen = { ...stay, onSuccess: () => setAction(null), onError: (errors: Record<string, string>) => setReasonError(errors.reason ?? Object.values(errors)[0] ?? 'Something went wrong.') };
  const post = (target: string, data: Record<string, string> = {}) => router.post(target, data, { ...stay, onSuccess: () => setAction(null), onError: stayOpen.onError });
  const reasonRequired = action?.kind === 'suspend';
  const withReason: Record<string, string> = reason.trim() === '' ? {} : { reason: reason.trim() };

  const confirm = () => {
    if (!action) {
      return;
    }
    if (!reasonOk(reason, reasonRequired)) {
      setReasonError(`Give a reason of at least ${REASON_MIN} characters.`);

      return;
    }
    const { kind, person } = action;
    if (kind === 'signOut') {
      post(url(links.signOut, person.id), withReason);
    } else if (kind === 'reset') {
      post(url(links.reset, person.id));
    } else if (kind === 'unlock') {
      post(url(links.unlock, person.id), withReason);
    } else if (kind === 'revoke' && person.invitation_id) {
      post(url(links.revoke, person.invitation_id));
    } else if (kind === 'suspend') {
      router.patch(url(links.status, person.id), { status: 'suspended', ...withReason }, stayOpen);
    }
  };

  const menu = (person: Person): MenuItem[] => [
    ...(person.can_unlock && person.lock?.locked ? [{ key: 'unlock', label: 'Unlock sign-in', icon: LockOpen, onSelect: () => ask({ kind: 'unlock', person }) }] : []),
    ...(person.can_resend ? [{ key: 'resend', label: person.state === 'no_login' ? 'Send invitation' : 'Resend invitation', icon: Mail, onSelect: () => post(url(links.resend, person.id)) }] : []),
    ...(person.can_revoke ? [{ key: 'revoke', label: 'Cancel invitation', icon: MailX, onSelect: () => ask({ kind: 'revoke', person }) }] : []),
    ...(person.can_reset ? [{ key: 'reset', label: 'Email a password link', icon: KeyRound, onSelect: () => ask({ kind: 'reset', person }) }] : []),
    ...(person.can_sign_out ? [{ key: 'signOut', label: 'Sign out of all devices', icon: LogOut, onSelect: () => ask({ kind: 'signOut', person }) }] : []),
    ...(!person.is_owner && !person.is_self && person.state === 'active' ? [{ key: 'suspend', label: 'Suspend', icon: Ban, danger: true, onSelect: () => ask({ kind: 'suspend', person }) }] : []),
    ...(!person.is_owner && !person.is_self && (person.state === 'inactive' || person.state === 'suspended') ? [{ key: 'reactivate', label: 'Reactivate', icon: RotateCcw, onSelect: () => { setStatusError(null); router.patch(url(links.status, person.id), { status: 'active' }, { ...stay, onError: (errors: Record<string, string>) => setStatusError(errors.status ?? Object.values(errors)[0] ?? 'That could not be done.') }); } }] : []),
    { key: 'profile', label: 'Open profile', icon: UserRound, href: url(links.profile, person.id) },
  ];

  const copy: Record<Action['kind'], { title: (name: string) => string; body: string; button: string; danger: boolean }> = {
    signOut: { title: (name) => `Sign ${name} out of every device?`, body: 'They are signed out now and must sign in again. This ends their sessions at every clinic they work at, not only this one. To stop them using this clinic, suspend them instead.', button: 'Sign out', danger: true },
    suspend: { title: (name) => `Suspend ${name}?`, body: 'They cannot open this clinic from their next click, and their login stops using a seat. Their records stay. You can reactivate them later if a seat is free.', button: 'Suspend', danger: true },
    reset: { title: (name) => `Email ${name} a password link?`, body: 'A one-time link goes to their own email address and works for an hour. You never see it, and their current password keeps working until they choose a new one.', button: 'Send link', danger: false },
    unlock: { title: (name) => `Unlock ${name}’s sign-in?`, body: 'They can try again straight away. Their password is not changed. If they have forgotten it, email them a password link instead.', button: 'Unlock', danger: false },
    revoke: { title: (name) => `Cancel the invitation to ${name}?`, body: 'The link in their email stops working. You can send a new invitation later.', button: 'Cancel invitation', danger: true },
  };

  return (
    <div className="w-full pb-12">
      <PageHeader icon={ShieldCheck} title="Sign-in access" description="Who can sign in to this clinic, where they can work, and when they last did." />
      <TeamTabs active="logins" links={links} />

      {statusError && (
        <Notice tone="danger" className="mb-4" action={<button type="button" className="text-[12.5px] font-semibold underline" onClick={() => setStatusError(null)}>Dismiss</button>}>
          {statusError}
        </Notice>
      )}

      {seats && (
        <div className="mb-4 flex flex-wrap gap-2 text-[13px] font-semibold text-[#1D1D1F]">
          {([['Doctor logins', seats.doctors], ['Staff logins', seats.staff], ['All logins', seats.users]] as const).map(([label, seat]) => (
            <span key={label} className={cn('rounded-full px-3.5 py-1.5', seat.allowed !== null && seat.used >= seat.allowed ? 'bg-[#FFE4E8] text-[#C01048]' : 'bg-[#E6F7F4]')}>
              {label}: {seat.used} of {seat.allowed ?? 'any'}
            </span>
          ))}
        </div>
      )}

      <div className="mb-4 flex flex-wrap items-center gap-3">
        <PillTabs
          label="Sign-in state"
          value={filter}
          onChange={setFilter}
          options={[
            { key: 'all', label: 'Everyone', count: counts.all },
            { key: 'active', label: 'Can sign in', count: counts.active },
            { key: 'pending', label: 'Invited', count: counts.pending },
            { key: 'inactive', label: 'Switched off', count: counts.inactive },
            { key: 'no_login', label: 'No login', count: counts.no_login },
            ...(counts.locked > 0 ? [{ key: 'locked' as const, label: 'Locked', count: counts.locked }] : []),
          ]}
        />
        <SearchPill className="min-w-0" label="Search people" placeholder="Search name, email or role" value={search} onChange={setSearch} />
      </div>

      {shown.length === 0 ? (
        <EmptyState title={people.length === 0 ? 'Nobody yet' : 'Nobody here'} description={people.length === 0 ? 'Add staff first, then invite them to sign in.' : 'Nobody matches this view and search.'} />
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-[#EEF2F6]')}>
          {shown.map((person) => {
            const [tone, label] = STATES[person.state];
            const items = menu(person);

            return (
              <li key={person.id} className="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2.5 px-4 py-3.5 sm:flex sm:flex-wrap sm:gap-x-4 sm:px-5">
                <PersonAvatar name={person.name} />
                <div className="min-w-0 sm:flex-1 sm:basis-48">
                  <p className="truncate text-[14.5px] font-bold text-[#1D1D1F]">
                    {person.name}
                    {person.is_owner && <span className="ml-2 text-[12px] font-semibold text-[#0F766E]">Owner</span>}
                    {person.is_self && !person.is_owner && <span className="ml-2 text-[12px] font-semibold text-[#6E6E73]">You</span>}
                  </p>
                  <p className="truncate text-[12.5px] text-[#55555C]">{[person.staff_type_label, person.email].filter(Boolean).join(' · ') || 'No contact details'}</p>
                </div>
                {items.length > 0 && (
                  <div className="sm:order-last">
                    <Menu
                      label={`Actions for ${person.name}`}
                      items={items}
                      trigger={
                        <button type="button" aria-label={`Actions for ${person.name}`} className="grid h-11 w-11 shrink-0 place-items-center rounded-full text-[#55555C] hover:bg-[#EEF2F6] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4]">
                          <MoreHorizontal className="h-5 w-5" aria-hidden="true" />
                        </button>
                      }
                    />
                  </div>
                )}
                {/* One wrapped line on a phone; on a wide screen the pieces join the row as aligned columns. */}
                <div className="col-span-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 sm:contents">
                  <div className="flex min-w-0 flex-wrap gap-1.5 sm:w-52 sm:shrink-0">
                    {person.roles.length === 0 ? (
                      <span className="hidden text-[12.5px] text-[#6E6E73] sm:inline">{person.state === 'active' && !person.is_owner ? 'No role' : '—'}</span>
                    ) : (
                      person.roles.map((role) => <Pill key={role} tone="violet">{humanize(role)}</Pill>)
                    )}
                  </div>
                  <p className="min-w-0 truncate text-[12.5px] text-[#55555C] sm:w-36 sm:shrink-0" title={person.has_all_branches ? 'All branches' : person.branches.join(', ')}>
                    {person.has_all_branches ? 'All branches' : person.primary_branch ?? person.branches[0] ?? 'No branch'}
                    {!person.has_all_branches && person.branches.length > 1 ? ` +${person.branches.length - 1}` : ''}
                  </p>
                  <p className="text-[12.5px] text-[#55555C] sm:w-28 sm:shrink-0">
                    {person.state === 'pending' ? `Until ${shortDate(person.invitation_expires_at)}` : ['active', 'inactive', 'suspended'].includes(person.state) ? `Seen ${ago(person.last_login).toLowerCase()}` : <span className="hidden sm:inline">—</span>}
                    {person.sessions !== null && person.sessions.count > 0 && <span className="block text-[12px] text-[#6E6E73]">{person.sessions.count} {person.sessions.count === 1 ? 'device' : 'devices'} signed in</span>}
                    {person.lock?.locked && <span className="block text-[12px] font-semibold text-[#C01048]">{person.lock.failures} wrong passwords · clears in {lockLeft(person.lock.seconds_left)}</span>}
                  </p>
                  <div className="order-first flex w-auto shrink-0 flex-col items-start gap-1 sm:order-none sm:w-36">
                    <Pill tone={tone}>{label}</Pill>
                    {person.lock?.locked && <Pill tone="rose">Locked</Pill>}
                  </div>
                </div>
              </li>
            );
          })}
        </ul>
      )}

      <Notice tone="info" className="mt-4">
        Suspending or switching off a login also signs it out of every device. A login locked by too many wrong passwords clears itself after a minute; you can unlock it sooner.
      </Notice>

      {action && (
        <Modal
          open
          onOpenChange={(open) => !open && !busy && setAction(null)}
          size="sm"
          title={copy[action.kind].title(action.person.name)}
          description={copy[action.kind].body}
          footer={
            <>
              <Button onClick={() => setAction(null)} disabled={busy}>Not now</Button>
              <Button tone={copy[action.kind].danger ? 'danger' : 'primary'} loading={busy} onClick={confirm}>{copy[action.kind].button}</Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">{action.person.email}</p>
          {(action.kind === 'suspend' || action.kind === 'signOut' || action.kind === 'unlock') && (
            <ReasonField id="access-reason" value={reason} onChange={(value) => { setReason(value); setReasonError(null); }} required={reasonRequired} error={reasonError} />
          )}
        </Modal>
      )}
    </div>
  );
}
