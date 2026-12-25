import React from 'react';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Phone, Rocket, Send } from 'lucide-react';
import {
  CrmAvatar,
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmLine,
  CrmPageHead,
  CrmPagination,
  CrmProgress,
  CrmSection,
  CrmStatusPill,
  CrmTabs,
  csToneHex,
  inkOf,
  useCrmConfirm,
  washStyle,
  type PaginatorLink,
} from '@/pages/Company/design';
import { CustomerSuccessShell } from '../components/CustomerSuccessShell';
import { accountHref } from '../components/care';

/*
 * Clinics sold to or on trial and not working yet, the longest waiting first: how far
 * each has got, what it is waiting on, and which have stopped moving.
 */

interface Row {
  id: number;
  name: string;
  city: string | null;
  owner: string | null;
  mobile?: string | null;
  plan: string | null;
  status: string;
  is_trial: boolean;
  steps_total: number;
  steps_done: number;
  next_step: string | null;
  waiting_days: number;
  quiet_days: number;
  is_stuck: boolean;
  finished_on: string | null;
}

interface Props {
  view: 'waiting' | 'stuck' | 'live';
  summary: { waiting: number; stuck: number; live: number; stuck_days: number; live_days: number };
  rows: Row[];
  paginator: { links: PaginatorLink[]; from: number | null; to: number | null; total: number };
  failed?: Array<{ trial_id: number; account_id: number; account: string | null; error: string; at: string | null }>;
}

const days = (count: number) => `${count} ${count === 1 ? 'day' : 'days'}`;

export default function SetupQueue({ view, summary, rows = [], paginator, failed = [] }: Props) {
  const { confirm, dialog: confirmDialog } = useCrmConfirm();

  const resend = (row: Row) =>
    confirm({
      title: `Send ${row.name} a new setup link?`,
      description: 'The owner gets a fresh link by e-mail. The earlier link stops working.',
      confirmLabel: 'Send the link',
      onConfirm: () => router.post(`/company/customer-success/accounts/${row.id}/onboarding/resend-invite`, {}, { preserveScroll: true }),
    });

  return (
    <CustomerSuccessShell title="Setup">
      <CrmPageHead eyebrow="Customers" title="Setup" description="Sold or on trial, and not working yet. Progress updates by itself as each clinic sets up." />

      <div className="space-y-3.5 pb-16">
        {failed.length > 0 && (
          <CrmSection title="Could not be set up" description="Nobody can sign in for these until somebody looks." icon={AlertTriangle} hue={csToneHex('bad')}>
            <ul className="grid grid-cols-1 gap-2 md:grid-cols-2">
              {failed.map((problem) => (
                <li key={problem.trial_id}>
                  <CrmLine icon={AlertTriangle} hue={csToneHex('bad')} title={problem.account ?? 'Unknown customer'} sub={problem.error} end={problem.at ?? undefined} href={`/company/crm/trials/${problem.trial_id}`} />
                </li>
              ))}
            </ul>
          </CrmSection>
        )}

        <CrmTabs
          tabs={[
            { key: 'waiting', label: 'Being set up', count: summary.waiting },
            { key: 'stuck', label: `No progress for ${summary.stuck_days} days`, count: summary.stuck },
            { key: 'live', label: `Went live in ${summary.live_days} days`, count: summary.live },
          ]}
          value={view}
          onChange={(key) => router.get('/company/customer-success/setup', key === 'waiting' ? {} : { view: key }, { preserveState: true, preserveScroll: true, replace: true })}
        />

        {rows.length === 0 ? (
          <CrmCard plain className="!p-3">
            <CrmEmpty
              icon={view === 'live' ? Rocket : CheckCircle2}
              hue={csToneHex(view === 'live' ? 'info' : 'good')}
              title={view === 'live' ? 'Nobody went live recently' : view === 'stuck' ? 'Nothing is stuck' : 'Everybody is set up'}
              description={view === 'live' ? 'Customers appear here when their setup finishes.' : 'Clinics appear here as soon as a deal is won or a trial starts.'}
            />
          </CrmCard>
        ) : (
          <ul className="grid auto-rows-fr grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
            {rows.map((row) => {
              const hue = csToneHex(view === 'live' ? 'good' : row.is_stuck ? 'bad' : 'info');

              return (
                <li key={row.id} className="crm-lift flex min-w-0 flex-col rounded-[26px] bg-white shadow-ovs-crmPanel">
                  <Link href={accountHref(row.id, 'setup')} className="flex min-w-0 flex-1 flex-col p-4 pb-3">
                    <span className="flex min-w-0 items-start gap-3">
                      <CrmAvatar name={row.name} />
                      <span className="min-w-0 flex-1">
                        <span className="block truncate text-[15px] font-semibold leading-[19px] text-ovs-crm-text-primary" title={row.name}>{row.name}</span>
                        <span className="block truncate text-[12px] text-ovs-crm-text-secondary">{[row.city, row.plan, row.owner ?? 'No owner'].filter(Boolean).join(' · ')}</span>
                      </span>
                      {row.is_trial && <CrmStatusPill tone="info">Trial</CrmStatusPill>}
                      {row.is_stuck && <CrmStatusPill tone="bad">Stuck</CrmStatusPill>}
                    </span>

                    <span className="mt-3 block">
                      <CrmProgress label={`${row.steps_done} of ${row.steps_total} steps`} value={row.steps_done} max={Math.max(row.steps_total, 1)} hue={hue} display={`${row.steps_total > 0 ? Math.round((row.steps_done / row.steps_total) * 100) : 0}%`} />
                    </span>

                    <span className="mt-3 block rounded-[14px] px-3 py-2 text-[12.5px] font-semibold leading-[17px]" style={{ ...washStyle(hue, 12), color: inkOf(hue) }}>
                      {view === 'live' ? `Live since ${row.finished_on}` : row.next_step ? `Next: ${row.next_step}` : 'Waiting to start'}
                    </span>

                    <span className="mt-auto flex justify-between gap-2 pt-3 text-[12px] text-ovs-crm-text-secondary">
                      <span>{row.is_trial ? 'Trial set up' : 'Sold'} {row.waiting_days === 0 ? 'today' : `${days(row.waiting_days)} ago`}</span>
                      {view !== 'live' && <span className={row.is_stuck ? 'font-semibold text-ovs-crm-danger-text' : ''}>Last step {row.quiet_days === 0 ? 'today' : `${days(row.quiet_days)} ago`}</span>}
                    </span>
                  </Link>
                  {view !== 'live' && (
                    <div className="flex flex-wrap gap-2 px-4 pb-4">
                      <CrmButton size="sm" icon={Send} onClick={() => resend(row)}>
                        Resend link
                      </CrmButton>
                      {row.mobile && (
                        <CrmButton size="sm" icon={Phone} href={`tel:${row.mobile.replace(/\s/g, '')}`} external>
                          Call
                        </CrmButton>
                      )}
                    </div>
                  )}
                </li>
              );
            })}
          </ul>
        )}

        {paginator.total > rows.length && <CrmPagination links={paginator.links} from={paginator.from} to={paginator.to} total={paginator.total} />}
      </div>
      {confirmDialog}
    </CustomerSuccessShell>
  );
}
