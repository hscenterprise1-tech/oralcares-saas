import React from 'react';
import { router } from '@inertiajs/react';
import { Activity, Check, LifeBuoy, ListChecks, Mail, MessageCircle, Phone, Plus, StickyNote, Users } from 'lucide-react';
import {
  CrmButton,
  CrmEmpty,
  CrmItem,
  CrmLine,
  CrmSection,
  CrmStatusPill,
  csToneHex,
  humanize,
  priorityTone,
} from '@/pages/Company/design';
import { ContactForm } from './CareModals';
import type { AccountPageProps } from './types';

/*
 * What has happened with this customer and what happens next: the history, with
 * the box to add to it on top; the follow-ups promised; and anything they are
 * waiting on from support.
 */

const KIND_ICON: Record<string, typeof Phone> = {
  call: Phone,
  whatsapp: MessageCircle,
  email: Mail,
  meeting: Users,
  demo: Users,
  note: StickyNote,
  follow_up: ListChecks,
};

const when = (iso?: string) => (iso ? new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '');

export function OverviewTab({
  account,
  activities = [],
  followUps = [],
  supportTickets = [],
  onAddFollowUp,
}: Pick<AccountPageProps, 'account' | 'activities' | 'followUps' | 'supportTickets'> & {
  onAddFollowUp: () => void;
}) {
  const open = supportTickets.filter((ticket) => ! ticket.resolved_at);

  return (
    <div className="grid grid-cols-1 items-start gap-3.5 lg:grid-cols-12">
      <div className="min-w-0 space-y-3.5 lg:col-span-7">
        <CrmSection title="History" description="Every call, message and meeting, newest first." icon={Activity} hue={csToneHex('info')}>
          <ContactForm accountId={account.id} />

          {activities.length === 0 ? (
            <div className="mt-4">
              <CrmEmpty compact icon={Activity} hue={csToneHex('info')} title="Nothing written down yet" description="Save the first call or message above." />
            </div>
          ) : (
            <ol className="mt-4 space-y-2">
              {activities.map((entry) => {
                const personal = entry.type in KIND_ICON;

                return (
                  <CrmItem
                    key={entry.id}
                    as="li"
                    compact
                    icon={KIND_ICON[entry.type] ?? Activity}
                    hue={csToneHex(personal ? 'info' : 'neutral')}
                    kicker={[humanize(entry.type), entry.user?.name ?? 'System', when(entry.created_at)].filter(Boolean).join(' · ')}
                    title={<span className="whitespace-pre-line font-medium">{entry.description}</span>}
                  />
                );
              })}
            </ol>
          )}
        </CrmSection>
      </div>

      <div className="min-w-0 space-y-3.5 lg:col-span-5">
        <CrmSection
          title="Next steps"
          icon={ListChecks}
          hue={csToneHex('good')}
          actions={
            <CrmButton size="sm" icon={Plus} onClick={onAddFollowUp}>
              Add
            </CrmButton>
          }
        >
          {followUps.length === 0 ? (
            <CrmEmpty compact icon={ListChecks} hue={csToneHex('good')} title="Nothing promised" description="Add a follow-up so this customer is not forgotten." />
          ) : (
            <ul className="space-y-2">
              {followUps.map((task) => (
                <li key={task.id} className="flex min-w-0 items-center gap-3 rounded-[18px] bg-ovs-crm-surface-inset p-3">
                  <button
                    type="button"
                    onClick={() => router.post(`/company/customer-success/accounts/${account.id}/follow-ups/${task.id}/complete`, {}, { preserveScroll: true })}
                    aria-label={`Mark done: ${task.title}`}
                    title="Mark done"
                    className="group grid h-7 w-7 shrink-0 place-items-center rounded-full border-2 border-ovs-crm-border bg-white transition-colors hover:border-ovs-crm-ink hover:bg-ovs-crm-ink"
                  >
                    <Check className="h-3.5 w-3.5 text-white opacity-0 group-hover:opacity-100" aria-hidden="true" />
                  </button>
                  <span className="min-w-0 flex-1">
                    <span className="block break-words text-[13px] font-semibold text-ovs-crm-text-primary">{task.title}</span>
                    <span className={task.is_overdue ? 'text-[11.5px] font-semibold text-ovs-crm-danger-text' : 'text-[11.5px] text-ovs-crm-text-secondary'}>
                      {task.is_overdue ? 'Overdue · ' : ''}
                      {[task.due_on, task.assignee].filter(Boolean).join(' · ')}
                    </span>
                  </span>
                </li>
              ))}
            </ul>
          )}
        </CrmSection>

        {open.length > 0 && (
          <CrmSection title="Waiting on support" icon={LifeBuoy} hue={csToneHex('bad')}>
            <ul className="space-y-2">
              {open.slice(0, 4).map((ticket) => (
                <li key={ticket.id}>
                  <CrmLine
                    icon={LifeBuoy}
                    hue={csToneHex(ticket.breaching_sla ? 'bad' : 'warn')}
                    title={ticket.subject}
                    sub={`${ticket.reference} · ${ticket.opened_at ?? ''}`}
                    href={`/company/support/${ticket.id}`}
                    end={<CrmStatusPill tone={ticket.breaching_sla ? 'bad' : priorityTone(ticket.priority)}>{ticket.breaching_sla ? 'Late' : humanize(ticket.priority)}</CrmStatusPill>}
                  />
                </li>
              ))}
            </ul>
          </CrmSection>
        )}
      </div>
    </div>
  );
}
