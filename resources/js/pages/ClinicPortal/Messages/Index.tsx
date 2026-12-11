import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { Clock, MessageCircle, RotateCcw, Search, Send, TriangleAlert } from 'lucide-react';
import { clean, Pager, when, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button, ButtonLink, buttonClasses } from '@/clinic/ui/Button';
import { SearchPill } from '@/clinic/ui/colourful';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { cn } from '@/lib/utils';
import { KpiCard } from '../CommandCenter/sections';

type View = 'failed' | 'waiting' | 'sent';

interface Message {
  id: number;
  kind: string;
  patient: { name: string; phone: string | null; url: string } | null;
  text: string;
  status: string;
  reason: string | null;
  due: string | null;
  at: string;
  can_retry: boolean;
  manual_url: string | null;
}

/** `MessageCentreController::index`: the server is the contract. */
interface Props {
  messages: PagedList<Message>;
  counts: Record<View, number>;
  filters: { view: View; q: string };
  days: number;
  links: { settings: string | null };
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const TITLES: Record<View, string> = { failed: 'Did not reach the patient', waiting: 'Waiting to go', sent: 'Sent' };
const CHIP: Record<string, { text: string; tone: string }> = {
  failed: { text: 'Failed', tone: 'bg-cx-rose-bg text-cx-rose-ink' },
  skipped: { text: 'Not sent', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  pending: { text: 'Waiting', tone: 'bg-[#E0EEFF] text-[#1D4ED8]' },
  processing: { text: 'Sending', tone: 'bg-[#E0EEFF] text-[#1D4ED8]' },
  retry: { text: 'Trying again', tone: 'bg-[#E0EEFF] text-[#1D4ED8]' },
  sent: { text: 'Sent', tone: 'bg-cx-green-bg text-cx-green-ink' },
  delivered: { text: 'Delivered', tone: 'bg-cx-green-bg text-cx-green-ink' },
  read: { text: 'Read', tone: 'bg-cx-green-bg text-cx-green-ink' },
};

export default function MessagesIndex(props: Props) {
  return (
    <ClinicPortalShell title="Messages">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ messages, counts, filters, days, links }: Props) {
  const [q, setQ] = useState(filters.q);
  const [retrying, setRetrying] = useState<number | null>(null);
  const show = (view: View, search = filters.q) => router.get(window.location.pathname, clean({ view, q: search }), { preserveState: true, preserveScroll: true });
  const find = (event: FormEvent) => {
    event.preventDefault();
    show(filters.view, q.trim());
  };
  const retry = (id: number) =>
    router.post(`${window.location.pathname}/${id}/retry`, {}, { preserveScroll: true, preserveState: true, onStart: () => setRetrying(id), onFinish: () => setRetrying(null) });

  return (
    <div className="w-full space-y-4 pb-10">
      <PageHeader
        className="mb-0"
        icon={MessageCircle}
        title="Messages"
        description="Every message to your patients: what went, what is waiting and what did not reach them."
        actions={links.settings ? <ButtonLink href={links.settings}>WhatsApp settings</ButtonLink> : undefined}
      />

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <KpiCard tone="rose" icon={TriangleAlert} label="Not reached" period={`Last ${days} days`} description="Messages that did not reach the patient" value={String(counts.failed)} note={null} href={null} onSelect={() => show('failed')} active={filters.view === 'failed'} />
        <KpiCard tone="blue" icon={Clock} label="Waiting" period="Will go on their own" description="Messages waiting to go" value={String(counts.waiting)} note={null} href={null} onSelect={() => show('waiting')} active={filters.view === 'waiting'} />
        <KpiCard tone="mint" icon={Send} label="Sent" period={`Last ${days} days`} description="Messages sent" value={String(counts.sent)} note={null} href={null} onSelect={() => show('sent')} active={filters.view === 'sent'} />
      </div>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-[15px] font-bold text-cx-nav-ink">{TITLES[filters.view]}</h2>
        <form onSubmit={find} className="flex w-full gap-2 sm:w-auto">
          <SearchPill label="Patient name or phone" placeholder="Patient name or phone" value={q} onChange={setQ} className="min-w-0 sm:w-72" />
          <Button type="submit" tone="primary" icon={Search} className="!h-11 shrink-0">
            Find
          </Button>
        </form>
      </div>

      {messages.data.length === 0 ? (
        <section className={cn(SURFACE, 'p-6')}>
          <EmptyState title="Nothing here" description={filters.q ? 'No message for this patient in this list.' : filters.view === 'failed' ? 'Every message reached the patient.' : 'No messages in this list.'} />
        </section>
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-cx-line/70')}>
          {messages.data.map((message) => {
            const chip = CHIP[message.status] ?? { text: message.status, tone: 'bg-[#EEF2F6] text-cx-text-2' };

            return (
              <li key={message.id} className="flex flex-col gap-3 p-4 sm:flex-row sm:items-start">
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    {message.patient ? (
                      <Link href={message.patient.url} className="break-words text-[14px] font-bold text-cx-nav-ink hover:underline">
                        {message.patient.name}
                      </Link>
                    ) : (
                      <span className="text-[14px] font-bold text-cx-nav-ink">Patient no longer here</span>
                    )}
                    <span className={cn('rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold', chip.tone)}>{chip.text}</span>
                  </div>
                  <p className="mt-0.5 text-[12.5px] text-cx-text-2">
                    {message.kind} · {message.due ? `goes on ${message.due}` : when(message.at)}
                  </p>
                  {message.text && <p className="mt-1.5 break-words rounded-xl bg-[#F4F8FB] px-3 py-2 text-[13px] text-cx-nav-ink">{message.text}</p>}
                  {message.reason && <p className="mt-1.5 text-[12.5px] font-semibold text-cx-rose-ink">Why: {message.reason}</p>}
                </div>
                {(message.can_retry || message.manual_url) && (
                  <div className="flex shrink-0 flex-wrap gap-2">
                    {message.can_retry && (
                      <Button tone="primary" size="sm" icon={RotateCcw} loading={retrying === message.id} onClick={() => retry(message.id)}>
                        Send again
                      </Button>
                    )}
                    {message.manual_url && (
                      <a href={message.manual_url} target="_blank" rel="noreferrer" className={buttonClasses('secondary', 'sm')}>
                        <MessageCircle className="h-4 w-4" aria-hidden="true" />
                        Send from my phone
                      </a>
                    )}
                  </div>
                )}
              </li>
            );
          })}
        </ul>
      )}
      <Pager page={messages} query={filters} />
    </div>
  );
}
