import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button, ButtonLink } from '@/clinic/ui/Button';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { PillTabs } from '@/clinic/ui/Tabs';
import { humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { REASON_MIN, ReasonField, reasonOk } from './components/ReasonField';
import { ActivityTab, AppointmentsTab, DocumentsTab, LeaveTab, OverviewTab, ProfessionalTab, ScheduleTab, ServicesTab } from './components/ProfileTabs';
import type { Profile } from './components/types';

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const STATUS_TONE: Record<string, string> = {
  active: 'bg-cx-green-bg text-cx-green-ink',
  verified: 'bg-cx-green-bg text-cx-green-ink',
  invited: 'bg-cx-amber-bg text-cx-amber-ink',
  pending_invitation: 'bg-cx-amber-bg text-cx-amber-ink',
  suspended: 'bg-cx-rose-bg text-cx-rose-ink',
};

export default function StaffShow(props: Profile) {
  return (
    <ClinicPortalShell title={props.employee.name}>
      <StaffProfile {...props} />
    </ClinicPortalShell>
  );
}

/** One staff member: details, sign-in, and for a practitioner their professional record, services, hours and documents. */
function StaffProfile(p: Profile) {
  const e = p.employee;
  const practitioner = p.practitioner !== null;
  const tabs = [
    { key: 'overview', label: 'Overview' },
    ...(practitioner ? [{ key: 'professional', label: 'Professional' }, { key: 'services', label: 'Services' }, { key: 'schedule', label: 'Hours' }] : []),
    { key: 'documents', label: 'Documents', badge: p.documents.summary.attention > 0 ? p.documents.summary.attention : undefined },
    { key: 'leave', label: 'Leave' },
    ...(p.can.appointments && practitioner ? [{ key: 'appointments', label: 'Appointments' }] : []),
    { key: 'activity', label: 'Activity' },
  ];
  const [tab, setTab] = useState(tabs.some((t) => t.key === p.tab) ? p.tab : 'overview');
  const [confirm, setConfirm] = useState<'inactive' | 'resigned' | 'suspended' | null>(null);
  const [busy, setBusy] = useState(false);
  const away = ['inactive', 'suspended', 'resigned'].includes(e.status ?? '');

  const [reason, setReason] = useState('');
  const [reasonError, setReasonError] = useState<string | null>(null);
  const ask = (next: 'inactive' | 'resigned' | 'suspended') => {
    setReason('');
    setReasonError(null);
    setConfirm(next);
  };
  // Switching access off needs a reason; reactivating does not. A refused reason keeps the box open.
  const setStatus = (status: string, why?: string) =>
    router.patch(`${p.links.self}/status`, why ? { status, reason: why } : { status }, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: () => setConfirm(null),
      onError: (errors) => setReasonError(errors.reason ?? Object.values(errors)[0] ?? 'Something went wrong.'),
    });

  return (
    <div className="w-full pb-12">
      <header className="relative isolate mb-4 flex flex-col gap-4 overflow-hidden rounded-[26px] bg-[linear-gradient(115deg,#0F766E_0%,#0B84A5_55%,#3B82F6_100%)] px-5 py-5 text-white shadow-[0_22px_40px_-26px_#0891B2] lg:flex-row lg:items-center lg:justify-between">
        <span aria-hidden="true" className="absolute -right-10 -top-24 -z-10 h-56 w-56 rounded-full bg-white/10" />
        <div className="flex min-w-0 items-center gap-4">
          <span className="shrink-0 rounded-full ring-4 ring-white/30">
            {e.photo_url ? <img src={e.photo_url} alt="" className="h-16 w-16 rounded-full object-cover" /> : <PersonAvatar name={e.name} size="lg" />}
          </span>
          <div className="min-w-0">
            <h1 className="break-words text-[24px] font-bold leading-8 tracking-[-0.02em]">{e.name}</h1>
            <p className="text-[13px] text-white/90">{[e.staff_type_label, p.practitioner?.headline].filter(Boolean).join(' · ') || 'Staff'}</p>
            <div className="mt-1.5 flex flex-wrap gap-1.5">
              <span className={cn('rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold', STATUS_TONE[e.status ?? ''] ?? 'bg-cx-slate-bg text-cx-slate-ink')}>{humanize(e.status === 'resigned' ? 'archived' : e.status)}</span>
              {e.roles.map((role) => <span key={role} className="rounded-full bg-white/20 px-2.5 py-0.5 text-[11.5px] font-semibold">{humanize(role)}</span>)}
            </div>
          </div>
        </div>
        <div className="flex w-fit max-w-full shrink-0 flex-wrap items-center gap-2 rounded-[26px] bg-white p-1.5 text-cx-nav-ink shadow-[0_14px_24px_-16px_rgba(2,44,62,0.7)] empty:hidden">
          {p.can.edit && !e.is_self && (away ? (
            <Button onClick={() => { setReasonError(null); setStatus('active'); }} loading={busy}>Reactivate</Button>
          ) : (
            <>
              <Button onClick={() => ask('suspended')}>Suspend</Button>
              <Button onClick={() => ask('inactive')}>Deactivate</Button>
            </>
          ))}
          {p.can.edit && !e.is_self && e.status !== 'resigned' && <Button onClick={() => ask('resigned')}>Archive</Button>}
          {p.can.edit && <ButtonLink href={p.links.edit} tone="primary" icon={Pencil}>Edit</ButtonLink>}
        </div>
      </header>

      <PillTabs
        label="Staff profile"
        value={tab}
        onChange={setTab}
        options={tabs.map((t) => ({ key: t.key, label: t.label, count: t.badge }))}
        className="mb-4"
      />

      {!confirm && reasonError && (
        <Notice tone="danger" className="mb-4">
          {reasonError}
        </Notice>
      )}

      {tab === 'overview' && <OverviewTab p={p} />}
      {tab === 'professional' && <ProfessionalTab p={p} />}
      {tab === 'services' && <ServicesTab p={p} />}
      {tab === 'schedule' && <ScheduleTab p={p} />}
      {tab === 'documents' && <DocumentsTab p={p} />}
      {tab === 'leave' && <LeaveTab p={p} />}
      {tab === 'appointments' && <AppointmentsTab p={p} />}
      {tab === 'activity' && <ActivityTab p={p} />}

      {confirm && (
        <Modal
          open
          onOpenChange={(open) => !open && !busy && setConfirm(null)}
          size="sm"
          title={confirm === 'resigned' ? `Archive ${e.name}?` : confirm === 'suspended' ? `Suspend ${e.name}?` : `Deactivate ${e.name}?`}
          description={confirm === 'resigned' ? 'They leave the active staff and can no longer sign in. Their record and history stay.' : 'They cannot sign in until you reactivate them. Their record and history stay.'}
          footer={
            <>
              <Button onClick={() => setConfirm(null)} disabled={busy}>Cancel</Button>
              <Button
                tone="danger"
                loading={busy}
                onClick={() => {
                  if (!reasonOk(reason, true)) {
                    setReasonError(`Give a reason of at least ${REASON_MIN} characters.`);

                    return;
                  }
                  setStatus(confirm, reason.trim());
                }}
              >
                {confirm === 'resigned' ? 'Archive' : confirm === 'suspended' ? 'Suspend' : 'Deactivate'}
              </Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">Appointments already booked with them are not moved automatically.</p>
          <ReasonField id="status-reason" value={reason} onChange={(value) => { setReason(value); setReasonError(null); }} required error={reasonError} />
        </Modal>
      )}
    </div>
  );
}
