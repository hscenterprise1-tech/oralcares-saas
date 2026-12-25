import React from 'react';
import { Link, router } from '@inertiajs/react';
import { CalendarDays, Check, X, RefreshCw, Phone, Mail, User, Ban } from 'lucide-react';
import {
  CrmShell,
  CrmPageHead,
  CrmCard,
  CrmSection,
  CrmStatusPill,
  CrmButton,
  CrmAvatar,
  CrmModal,
  CrmFormField,
  CrmInput,
  CrmSelect,
  CrmTextarea,
  CrmConfirm,
  type CrmStatusTone,
} from '../components';
import { CrmEmpty, CrmLine, CrmNotice, CrmTile, washStyle, inkOf } from '@/pages/Company/design';

/** A labelled passage on its own wash. */
function Note({ label, hue, children }: { label: string; hue: string; children: React.ReactNode }) {
  return (
    <div className="mb-2.5 rounded-[18px] p-3.5" style={washStyle(hue, 11)}>
      <p className="mb-1 text-[10.5px] font-bold uppercase tracking-[0.07em]" style={{ color: inkOf(hue) }}>{label}</p>
      <p className="whitespace-pre-line break-words text-[13px] leading-relaxed text-ovs-crm-text-primary">{children}</p>
    </div>
  );
}

/**
 * Demo detail.
 *
 * Replaces the 560px master-detail sheet the demos board used to slide over
 * itself. A demo is a scheduled event people forward, reschedule and chase, so
 * it needs an address; a panel that only exists while you are standing on the
 * board cannot be sent to anyone.
 */

interface Demo {
  id: number;
  scheduled_at: string | null;
  duration_minutes: number | null;
  status: string | { value: string };
  meeting_link: string | null;
  meeting_platform: string | null;
  location: string | null;
  agenda: string | null;
  outcome: string | null;
  client_rating?: string | null;
  client_rated_at?: string | null;
  notes: string | null;
  cancellation_reason: string | null;
  cancelled_at: string | null;
  cancelled_by?: { id: number; name: string } | null;
  lead?: {
    id: number;
    company_name: string;
    contact_name?: string | null;
    phone?: string | null;
    email?: string | null;
  } | null;
  presenter?: { id: number; name: string } | null;
}

const CLIENT_RATING: Record<string, string> = {
  excellent: 'Excellent',
  good: 'Good',
  needs_improvement: 'Needs improvement',
};

/** A stored timestamp is not something to show a person. */
const appointmentTime = (value: string): string => {
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return value;

  return d.toLocaleString('en-IN', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: 'numeric',
    minute: '2-digit',
  });
};

/** Which service the call is on, without making anyone read a URL. */
const meetingHost = (url: string): string => {
  try {
    return new URL(url).hostname.replace(/^www./, '');
  } catch {
    return '';
  }
};

const STATUS_TONE: Record<string, CrmStatusTone> = {
  requested: 'neutral',
  scheduled: 'warn',
  confirmed: 'warn',
  completed: 'good',
  no_show: 'bad',
  cancelled: 'neutral',
  rescheduled: 'warn',
};

const readStatus = (status: Demo['status']): string =>
  (typeof status === 'object' && status !== null ? status.value : String(status || 'requested')).toLowerCase();

const humanize = (value: string) => value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

export default function DemoShow({ demo }: { demo: Demo }) {
  const status = readStatus(demo.status);
  const isOpen = !['completed', 'no_show', 'cancelled'].includes(status);

  /* Its time has passed and nobody has said what happened. */
  const isOverdue =
    isOpen &&
    demo.scheduled_at !== null &&
    new Date(demo.scheduled_at).getTime() + (demo.duration_minutes ?? 0) * 60_000 < Date.now();

  /*
   * Only the actions that genuinely take no input are posted bare.
   *
   * "Confirm" and "No-show" are complete on their own. "Reschedule" needs a new
   * time and "Mark complete" needs an outcome, and both were posted with an
   * empty body against validators that require those fields — so two of the
   * four buttons on this page failed every time they were pressed. They now
   * collect what the endpoint asks for, in the same shape the demos board uses.
   */
  const act = (action: string, data: Record<string, string> = {}) =>
    router.post(`/company/crm/demos/${demo.id}/${action}`, data, { preserveScroll: true });

  const [rescheduling, setRescheduling] = React.useState(false);
  const [completing, setCompleting] = React.useState(false);
  const [cancelling, setCancelling] = React.useState(false);
  const [markingNoShow, setMarkingNoShow] = React.useState(false);

  const [rescheduleAt, setRescheduleAt] = React.useState('');
  const [meetingLink, setMeetingLink] = React.useState(demo.meeting_link ?? '');

  const [outcome, setOutcome] = React.useState('interested');
  const [feedback, setFeedback] = React.useState('');
  const [nextAction, setNextAction] = React.useState('');

  const [cancellationReason, setCancellationReason] = React.useState('');

  const submitReschedule = (e: React.FormEvent) => {
    e.preventDefault();
    act('reschedule', { scheduled_at: rescheduleAt, meeting_link: meetingLink });
    setRescheduling(false);
  };

  const submitComplete = (e: React.FormEvent) => {
    e.preventDefault();
    act('complete', { outcome, feedback, next_action: nextAction });
    setCompleting(false);
  };

  const submitCancel = (e: React.FormEvent) => {
    e.preventDefault();
    act('cancel', { cancellation_reason: cancellationReason });
    setCancelling(false);
  };

  return (
    <CrmShell title={demo.lead?.company_name ?? 'Demo'}>
      <CrmPageHead
        back={{
          href: demo.lead ? route('company.crm.leads.show', demo.lead.id) : route('company.crm.my-workspace'),
          label: demo.lead ? 'Deal' : 'My Work',
        }}
        eyebrow="CRM"
        title={demo.lead?.company_name ?? 'Product demo'}
        actions={
          isOpen && (
            <>
              {status !== 'confirmed' && (
                <CrmButton icon={Check} onClick={() => act('confirm')}>Confirm</CrmButton>
              )}
              <CrmButton icon={RefreshCw} onClick={() => setRescheduling(true)}>Reschedule</CrmButton>
              <CrmButton icon={X} onClick={() => setMarkingNoShow(true)}>No-show</CrmButton>
              <CrmButton tone="primary" icon={Check} onClick={() => setCompleting(true)}>
                Mark complete
              </CrmButton>
              <CrmButton icon={Ban} onClick={() => setCancelling(true)}>Cancel demo</CrmButton>
            </>
          )
        }
      />

      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        <CrmCard step={0} className="lg:col-span-8">
          {/* The appointment, on colour: the one thing somebody opens this page to check. */}
          <div className="crm-hero mb-3 flex flex-wrap items-end justify-between gap-4 rounded-[24px] p-5 [text-shadow:0_1px_10px_rgba(25,12,60,.3)]">
            <div className="min-w-0 flex-1 basis-[240px]">
              <span className="inline-block rounded-full bg-black/20 px-3 py-1.5 text-[11.5px] font-semibold backdrop-blur [text-shadow:none]">
                {[
                  demo.duration_minutes ? `${demo.duration_minutes} minutes` : null,
                  demo.presenter ? `Presented by ${demo.presenter.name}` : null,
                ]
                  .filter(Boolean)
                  .join(' · ') || 'Product demo'}
              </span>
              <h2 className="mt-5 break-words text-[28px] font-light leading-[1.15] tracking-[-0.04em] sm:text-[38px]">
                {demo.scheduled_at ? appointmentTime(demo.scheduled_at) : 'Not yet scheduled'}
              </h2>
              {demo.location && <p className="mt-1.5 text-[13px]">{demo.location}</p>}
            </div>
            <CrmStatusPill tone={STATUS_TONE[status] ?? 'neutral'} className="!bg-white [text-shadow:none]">{humanize(status)}</CrmStatusPill>
          </div>

          {isOverdue && (
            <CrmNotice tone="warn" icon={CalendarDays} className="mb-3" title="This demo’s time has passed">
              Say what happened: Mark complete, No-show or Reschedule.
            </CrmNotice>
          )}

          {demo.meeting_link && (
            <a
              href={demo.meeting_link}
              target="_blank"
              rel="noreferrer"
              className="crm-lift mb-3 flex items-center gap-3 rounded-[20px] p-3 hover:shadow-ovs-crmCard"
              style={washStyle('#235496', 14)}
            >
              <CrmTile icon={CalendarDays} hue="#235496" />
              <span className="min-w-0 flex-1 truncate text-[13.5px] font-semibold text-ovs-crm-text-primary">
                Join the meeting
                <span className="ml-1.5 text-[11.5px] text-ovs-crm-text-muted">
                  {meetingHost(demo.meeting_link)}
                </span>
              </span>
              <span className="shrink-0 rounded-full bg-ovs-crm-ink px-3 py-1.5 text-[11.5px] font-semibold text-white">Open</span>
            </a>
          )}

          {demo.agenda && <Note hue="#235496" label="Agenda">{demo.agenda}</Note>}

          {demo.outcome && <Note hue="#1F9D66" label="Outcome">{demo.outcome}</Note>}

          {/* The client's own answer to the WhatsApp message after the demo, as opposed to the rep's notes. */}
          {status === 'completed' && (
            <Note hue="#E8912D" label="Client rating">
              {demo.client_rating
                ? `${CLIENT_RATING[demo.client_rating] ?? demo.client_rating}${demo.client_rated_at ? ` · ${appointmentTime(demo.client_rated_at)}` : ''}`
                : 'Not answered yet'}
            </Note>
          )}

          {demo.notes && <Note hue="#0E8793" label="Notes">{demo.notes}</Note>}

          {status === 'cancelled' && (
            <div className="rounded-[18px] p-3.5" style={washStyle('#E5484D', 12)}>
              <p className="mb-1 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">
                Cancellation reason
              </p>
              <p className="text-[13px] leading-relaxed text-ovs-crm-text-secondary">
                {demo.cancellation_reason ?? 'No reason recorded.'}
              </p>
              <p className="mt-1.5 text-[11.5px] text-ovs-crm-text-muted">
                {[
                  demo.cancelled_at ? appointmentTime(demo.cancelled_at) : null,
                  demo.cancelled_by ? `by ${demo.cancelled_by.name}` : null,
                ]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
            </div>
          )}
        </CrmCard>

        <CrmSection step={1} icon={User} hue="#0E8793" title="Lead" description="Who this demo is for" className="lg:col-span-4">
          {demo.lead ? (
            <>
              <Link
                href={`/company/crm/leads/${demo.lead.id}`}
                className="crm-lift flex flex-col items-center rounded-[22px] p-4 text-center hover:shadow-ovs-crmCard"
                style={washStyle('#0E8793', 14)}
              >
                <CrmAvatar name={demo.lead.company_name} size="xl" ring />
                <p className="mt-2.5 break-words text-[15px] font-semibold text-ovs-crm-text-primary">{demo.lead.company_name}</p>
                <p className="text-[12px] text-ovs-crm-text-secondary">Open the lead</p>
              </Link>

              <ul className="mt-2.5 space-y-2">
                {demo.lead.contact_name && (
                  <li><CrmLine icon={User} hue="#235496" title={demo.lead.contact_name} sub="Contact" /></li>
                )}
                {demo.lead.phone && (
                  <li>
                    <a href={`tel:${demo.lead.phone}`} className="block">
                      <CrmLine icon={Phone} hue="#1F9D66" title={demo.lead.phone} sub="Call" />
                    </a>
                  </li>
                )}
                {demo.lead.email && (
                  <li>
                    <a href={`mailto:${demo.lead.email}`} className="block">
                      <CrmLine icon={Mail} hue="#235496" title={demo.lead.email} sub="Email" />
                    </a>
                  </li>
                )}
              </ul>
            </>
          ) : (
            <CrmEmpty compact icon={User} title="No lead linked" description="This demo is not linked to a lead." />
          )}
        </CrmSection>
      </div>

      <CrmModal
        open={rescheduling}
        onClose={() => setRescheduling(false)}
        title="Reschedule this demo"
        description="The new time, and where it happens."
        footer={
          <>
            <CrmButton onClick={() => setRescheduling(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="demo-reschedule">
              Reschedule
            </CrmButton>
          </>
        }
      >
        <form id="demo-reschedule" onSubmit={submitReschedule} className="flex flex-col gap-3.5">
          <CrmFormField label="New time" required>
            <CrmInput
              type="datetime-local"
              required
              value={rescheduleAt}
              onChange={(e) => setRescheduleAt(e.target.value)}
            />
          </CrmFormField>

          {demo.meeting_platform !== 'in_person' && (
            <CrmFormField label="Meeting link" required>
              <CrmInput required value={meetingLink} onChange={(e) => setMeetingLink(e.target.value)} />
            </CrmFormField>
          )}
        </form>
      </CrmModal>

      <CrmModal
        open={completing}
        onClose={() => setCompleting(false)}
        title="Complete this demo"
        description="What came of it."
        footer={
          <>
            <CrmButton onClick={() => setCompleting(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="demo-complete">
              Mark complete
            </CrmButton>
          </>
        }
      >
        <form id="demo-complete" onSubmit={submitComplete} className="flex flex-col gap-3.5">
          <CrmFormField label="Outcome" required hint="This is what moves the deal to its next stage.">
            <CrmSelect required value={outcome} onChange={(e) => setOutcome(e.target.value)}>
              <option value="highly_interested">Very interested</option>
              <option value="interested">Interested</option>
              <option value="trial_requested">Wants a trial</option>
              <option value="quotation_requested">Wants a quotation</option>
              <option value="needs_followup">Needs another conversation</option>
              <option value="no_decision">No decision yet</option>
              <option value="not_interested">Not interested</option>
              <option value="lost">Lost</option>
            </CrmSelect>
          </CrmFormField>

          <CrmFormField label="What happens next">
            <CrmInput value={nextAction} onChange={(e) => setNextAction(e.target.value)} />
          </CrmFormField>

          <CrmFormField label="Feedback" hint="What they said, in their words.">
            <CrmTextarea rows={3} value={feedback} onChange={(e) => setFeedback(e.target.value)} />
          </CrmFormField>
        </form>
      </CrmModal>

      <CrmModal
        open={cancelling}
        onClose={() => setCancelling(false)}
        title="Cancel this demo"
        description="This keeps the record — it marks it cancelled, with a reason."
        footer={
          <>
            <CrmButton onClick={() => setCancelling(false)}>Keep demo</CrmButton>
            <CrmButton tone="primary" type="submit" form="demo-cancel">
              Cancel demo
            </CrmButton>
          </>
        }
      >
        <form id="demo-cancel" onSubmit={submitCancel} className="flex flex-col gap-3.5">
          <CrmFormField label="Cancellation reason" required>
            <CrmTextarea
              rows={3}
              required
              value={cancellationReason}
              onChange={(e) => setCancellationReason(e.target.value)}
            />
          </CrmFormField>
        </form>
      </CrmModal>

      <CrmConfirm
        open={markingNoShow}
        onClose={() => setMarkingNoShow(false)}
        onConfirm={() => {
          setMarkingNoShow(false);
          act('no-show');
        }}
        title="Mark this demo as a no-show?"
        description="The customer did not turn up. The deal is told, and a follow-up is the next step."
        confirmLabel="Mark no-show"
      />
    </CrmShell>
  );
}
