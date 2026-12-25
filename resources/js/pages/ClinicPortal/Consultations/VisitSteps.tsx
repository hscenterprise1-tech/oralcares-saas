import { CalendarCheck2, ClipboardCheck, IndianRupee, MessageCircle, Package, Pill, RefreshCcw, ShieldCheck, Smile, Sparkles, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/*
 * The visit as six steps, in the order a dentist works, and in plain words
 * what happens by itself when the visit is signed. The server says which
 * rules apply (`VisitAutomation`); nothing here runs anything.
 */

export const VISIT_STEPS = [
  { key: 'complaint', label: 'Complaint', hint: 'Why did the patient come? Tap one, or type it in their words.' },
  { key: 'checkup', label: 'Teeth', hint: 'Tap a tooth to record what you find, then note the examination.' },
  { key: 'diagnosis', label: 'Diagnosis', hint: 'Check the diagnosis, its teeth, and the advice.' },
  { key: 'treatment', label: 'Treatment', hint: 'Tick the work you did today. What you leave unticked stays on the plan.' },
  { key: 'medicines', label: 'Medicines', hint: 'Add medicines with one tap. No medicine? Just go to the next step.' },
  { key: 'finish', label: 'Finish', hint: 'Choose the next visit, read what happens by itself, and finish.' },
] as const;

export type StepKey = (typeof VISIT_STEPS)[number]['key'];

/** The part of the visit another screen asks to land on; read once when the visit opens. */
export const PART_KEY = 'oralcares:visit-part';

/** `#dental` and `#prescriptions` are Patient 360's older names for two of the steps. */
export function stepFor(part: string | null | undefined): StepKey | null {
  const name = part === 'dental' ? 'checkup' : part === 'prescriptions' ? 'medicines' : part;

  return VISIT_STEPS.find((step) => step.key === name)?.key ?? null;
}

export type Automation = {
  /** Why this patient gets no messages, when they get none. */
  blocked: string | null;
  channels: Record<string, string>;
  /** Patterns of the procedures that send care instructions. */
  aftercare: string[];
  recall_months: number;
  uses_stock: boolean;
  has_token: boolean;
  sent: { label: string; channel: string; status: string; reason?: string | null; at: string | null }[];
};

// Patients are messaged on WhatsApp or not at all; `off` is a message WhatsApp cannot carry, which goes nowhere.
const CHANNEL: Record<string, string> = { whatsapp: 'WhatsApp', off: 'Not sent' };
const NOT_CARRIED = 'WhatsApp cannot send this now, so nothing goes to the patient.';

/** What became of a queued message, in words. */
function outcome(message: Automation['sent'][number]): string {
  const why = message.reason ? `: ${message.reason}` : '';

  switch (message.status) {
    case 'sent':
      return 'Sent';
    case 'delivered':
    case 'read':
      return 'Delivered';
    case 'processing':
      return 'Sending';
    case 'pending':
      if (message.channel === 'off') {
        return `${message.at ? `Due ${clockLabel(message.at)}. ` : ''}WhatsApp cannot send it now, so it will not go unless that changes.`;
      }

      return message.at ? `Goes on ${clockLabel(message.at)}` : 'Waiting to go';
    case 'cancelled':
      return 'Withdrawn';
    case 'failed':
      return `Could not be sent${why}`;
    default:
      return `Not sent${why}`;
  }
}

type Line = { icon: LucideIcon; title: string; detail?: string; channel?: string };

function Lines({ lines }: { lines: Line[] }) {
  return (
    <ul className="flex flex-col gap-2">
      {lines.map((line, index) => {
        const Icon = line.icon;

        return (
          <li key={index} className="flex items-start gap-3 rounded-2xl bg-white px-3.5 py-2.5">
            <span aria-hidden="true" className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-[#E4F7FA] text-[#0E7490]"><Icon className="h-4 w-4" /></span>
            <span className="min-w-0 flex-1 [overflow-wrap:anywhere]">
              <span className="block text-[13px] font-bold leading-5 text-cx-nav-ink">{line.title}</span>
              {line.detail && <span className="block text-[12px] leading-4 text-cx-text-2">{line.detail}</span>}
            </span>
            {line.channel && (
              <span className={cn('shrink-0 rounded-full px-2.5 py-0.5 text-[12px] font-bold', line.channel === 'whatsapp' ? 'bg-[#E3F7EF] text-[#0B7A55]' : 'bg-[#FFF3DC] text-[#9A4A06]')}>{CHANNEL[line.channel] ?? line.channel}</span>
            )}
          </li>
        );
      })}
    </ul>
  );
}

function Box({ title, note, children }: { title: string; note: string; children: React.ReactNode }) {
  return (
    <section aria-label={title} className="rounded-[24px] bg-[linear-gradient(135deg,#E6F7F9_0%,#EEF4FF_55%,#F6F2FF_100%)] p-3.5 sm:p-4">
      <h2 className="flex items-center gap-2 text-[15px] font-extrabold text-cx-nav-ink"><Sparkles className="h-4 w-4 text-[#0E7490]" aria-hidden="true" /> {title}</h2>
      <p className="mb-3 text-[12px] text-cx-text-2">{note}</p>
      {children}
    </section>
  );
}

const clockLabel = (iso: string) => new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true });

/** What signing this visit, as it stands now, sets off without anyone having to remember it. */
export function WillHappen({ automation, done, total, chartChanged, medicines, booking }: {
  automation: Automation;
  /** Names of the work ticked as done today. */
  done: string[];
  total: number;
  chartChanged: boolean;
  medicines: number;
  /** The next visit that will be booked, in words; null when none is chosen. */
  booking: { first: string; count: number } | null;
}) {
  const patterns = automation.aftercare.map((source) => new RegExp(source, 'i'));
  const careFor = done.filter((name) => patterns.some((pattern) => pattern.test(name)));
  const messages = !automation.blocked;
  const via = (code: string) => (messages ? automation.channels[code] : undefined);
  const money = `₹${Math.round(total).toLocaleString('en-IN')}`;

  const lines: Line[] = [
    { icon: ShieldCheck, title: 'The visit is signed and saved in the patient’s record', detail: automation.has_token ? 'The reception sees the token as done.' : undefined },
  ];
  if (done.length > 0 || chartChanged) {
    lines.push({ icon: Smile, title: 'Tooth chart and treatment plan update themselves' });
  }
  if (total > 0) {
    lines.push({ icon: IndianRupee, title: `${money} is ready to bill`, detail: 'Take the payment on the next screen. No money is taken by itself.' });
  }
  if (medicines > 0) {
    lines.push({ icon: Pill, title: 'Prescription is issued, numbered and ready to print', detail: messages ? (via('prescription_ready') === 'off' ? NOT_CARRIED : 'The patient is told it is ready.') : undefined, channel: via('prescription_ready') });
  }
  if (booking) {
    lines.push({ icon: CalendarCheck2, title: `${booking.count === 1 ? 'Next visit is' : `${booking.count} visits are`} booked from ${booking.first}`, detail: messages ? (via('appointment_confirmed') === 'off' ? NOT_CARRIED : 'Confirmation now, and a reminder before each visit.') : undefined, channel: via('appointment_confirmed') });
  }
  if (careFor.length > 0 && messages) {
    const off = via('procedure_aftercare') === 'off';
    lines.push({ icon: ClipboardCheck, title: off ? 'Care instructions are not sent' : 'Care instructions go to the patient', detail: off ? NOT_CARRIED : `For ${careFor.join(', ')}.`, channel: via('procedure_aftercare') });
  }
  if (messages) {
    lines.push({ icon: MessageCircle, title: 'Feedback request in 2 hours, after-visit check tomorrow morning', detail: via('dental_procedure_followup') === 'off' ? NOT_CARRIED : undefined, channel: via('dental_procedure_followup') });
  }
  if (automation.recall_months > 0 && done.length > 0) {
    lines.push({ icon: RefreshCcw, title: `When the whole treatment plan is complete, a check-up is set for ${automation.recall_months} months later`, detail: 'It appears in Follow-ups with its own reminder.' });
  }
  if (automation.uses_stock && done.length > 0) {
    lines.push({ icon: Package, title: 'Materials for this work are taken out of stock' });
  }

  return (
    <Box title="These happen by themselves when you finish" note={automation.blocked ?? 'You do not have to remember any of them.'}>
      <Lines lines={lines} />
    </Box>
  );
}

/** A signed visit: what was booked and which messages were queued. */
export function Happened({ automation, upcoming }: { automation: Automation; upcoming: string[] }) {
  const lines: Line[] = [{ icon: ShieldCheck, title: 'Visit signed and saved in the patient’s record' }];
  if (upcoming.length > 0) {
    lines.push({ icon: CalendarCheck2, title: `Next visit: ${upcoming[0]}`, detail: upcoming.length > 1 ? `Then ${upcoming.slice(1, 4).join(', ')}` : undefined });
  }
  for (const message of automation.sent) {
    lines.push({
      icon: MessageCircle,
      title: message.label,
      detail: outcome(message),
      channel: message.channel,
    });
  }

  return (
    <Box title="Done for you" note={automation.blocked ?? (automation.sent.length === 0 ? 'No message was queued for this visit.' : 'Messages queued for this visit.')}>
      <Lines lines={lines} />
    </Box>
  );
}
