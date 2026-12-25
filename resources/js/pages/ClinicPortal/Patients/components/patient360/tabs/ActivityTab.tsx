import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Activity, Eye, History, MessageCircle, Pencil, Printer, ScrollText, Send, ShieldCheck, Trash2, type LucideIcon } from 'lucide-react';
import { Chip,EmptyBlock, ErrorBlock, Notice, PatientDialog, PButton, SectionCard, Tile, type Tone } from '@/clinic/patients/kit';
import { day, humanize, Loading, Pages, Records, Segments, time, type Column } from '@/clinic/patients/records';
import { Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';

type Paged<T> = { data: T[]; meta: { page: number; last_page: number; total: number } };
type TimelineRow = { id: number; type: string; category: string; title: string; description: string | null; at: string | null; actor: string | null; open_url: string | null };
type TimelinePage = Paged<TimelineRow> & { categories: string[] };
type MessageRow = { id: number; kind: string; channel: string; status: string; scheduled_for: string | null; sent_at: string | null; created_at: string | null; failed_reason: string | null; text: string | null };
type ShareOption = { kind: string; id: number; label: string; detail: string; preview: string; blocked: string | null };
type MessagesPage = Paged<MessageRow> & { provider_connected: boolean; share?: { url: string; options: ShareOption[] } };
type RequestRow = { id: number; action: string; target: string; reason: string; status: string; requester: string | null; approver: string | null; created_at: string | null; decided_at: string | null; last_note: string | null };
type AuditRow = { id: number; event: string; label: string; actor: string | null; subject: string | null; ip: string | null; at: string | null };

const CATEGORY: Record<string, [string, Tone]> = {
  registration: ['Patient', 'teal'],
  record: ['Profile', 'slate'],
  appointment: ['Appointments', 'blue'],
  check_in: ['Visits', 'teal'],
  consultation: ['Clinical', 'blue'],
  prescription: ['Prescriptions', 'green'],
  investigation: ['Investigations', 'violet'],
  treatment: ['Cases and plans', 'violet'],
  dental: ['Dental', 'blue'],
  physio: ['Physio', 'violet'],
  lab: ['Lab', 'amber'],
  document: ['Documents', 'blue'],
  billing: ['Billing', 'green'],
  communication: ['Messages', 'teal'],
  follow_up: ['Follow-ups', 'amber'],
  governance: ['Requests', 'rose'],
};
const categoryOf = (key: string): [string, Tone] => CATEGORY[key] ?? [humanize(key), 'slate'];
const RAIL: Record<Tone, string> = { teal: 'bg-[#0F766E]', blue: 'bg-[#2563EB]', violet: 'bg-[#7C3AED]', amber: 'bg-[#D97706]', rose: 'bg-[#E11D48]', green: 'bg-[#059669]', slate: 'bg-[#64748B]' };

type Part = 'timeline' | 'communication' | 'requests' | 'audit';
const PARTS: Record<Part, string> = { timeline: 'Timeline', communication: 'Messages', requests: 'Requests', audit: 'Who looked' };

/** Everything that happened to the record, the messages sent, the changes asked for and who opened it. */
export function ActivityTab({ props, sections }: { props: Patient360Props; sections: string[] }) {
  const parts = (Object.keys(PARTS) as Part[]).filter((part) => sections.includes(part) && props.endpoints[part]);
  const [part, setPart] = useState<Part>(parts[0] ?? 'timeline');

  return (
    <div className="space-y-4">
      <Segments label="Show" value={part} onChange={setPart} options={parts.map((key) => ({ key, label: PARTS[key] }))} />
      {part === 'timeline' && props.endpoints.timeline && <Timeline endpoint={props.endpoints.timeline} />}
      {part === 'communication' && props.endpoints.communication && <Messages endpoint={props.endpoints.communication} />}
      {part === 'requests' && props.endpoints.requests && <Requests endpoint={props.endpoints.requests} />}
      {part === 'audit' && props.endpoints.audit && <Audit endpoint={props.endpoints.audit} />}
    </div>
  );
}

/** Messages that follow one another are kept together, so the record is not buried under them. */
function bundle(rows: TimelineRow[], together: boolean): TimelineRow[][] {
  return rows.reduce<TimelineRow[][]>((list, row) => {
    const last = list[list.length - 1];
    if (together && row.type === 'message_queued' && last?.[0].type === 'message_queued') {
      last.push(row);
    } else {
      list.push([row]);
    }

    return list;
  }, []);
}

function Entry({ row }: { row: TimelineRow }) {
  const [label, tone] = categoryOf(row.category);

  return (
    <li className="relative pb-4 last:pb-0">
      <span aria-hidden="true" className={cn('absolute -left-[27px] top-4 h-3 w-3 rounded-full ring-4 ring-white', RAIL[tone])} />
      <div className="rounded-[18px] border border-[#E6EFED] px-3.5 py-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <p className="flex flex-wrap items-center gap-2 text-[14px] font-bold">
            {row.title}
            <Chip tone={tone}>{label}</Chip>
          </p>
          <span className="text-[12px] font-semibold tabular-nums text-[#6E6E73]">{time(row.at)}</span>
        </div>
        {row.description && <p className="mt-1 break-words text-[13px] text-[#475569]">{row.description}</p>}
        <div className="mt-1.5 flex flex-wrap items-center justify-between gap-2 text-[12.5px]">
          <span className="text-[#6E6E73]">{row.actor ? `By ${row.actor}` : 'Recorded by the system'}</span>
          {row.open_url && (
            <Link href={row.open_url} className="font-bold text-[#0F766E] underline-offset-2 hover:underline">
              Open record
            </Link>
          )}
        </div>
      </div>
    </li>
  );
}

function Timeline({ endpoint }: { endpoint: string }) {
  const [page, setPage] = useState(1);
  const [category, setCategory] = useState('');
  const query: Record<string, string | number> = {};
  if (page > 1) {
    query.page = page;
  }
  if (category) {
    query.category = category;
  }
  const state = useEndpoint<TimelinePage>(endpoint, Object.keys(query).length ? query : undefined);
  const base = useEndpoint<TimelinePage>(endpoint);
  const categories = base.data?.categories ?? [];
  const groups = (state.data?.data ?? []).reduce<{ day: string; rows: TimelineRow[] }[]>((list, row) => {
    const label = day(row.at) ?? 'Undated';
    const last = list[list.length - 1];
    if (last && last.day === label) {
      last.rows.push(row);
    } else {
      list.push({ day: label, rows: [row] });
    }

    return list;
  }, []);

  return (
    <SectionCard
      title="Timeline"
      icon={History}
      tone="violet"
      caption="Newest first"
      actions={
        categories.length > 1 ? (
          <Select
            aria-label="Show activity of"
            value={category}
            onChange={(event) => {
              setCategory(event.target.value);
              setPage(1);
            }}
            options={[{ value: '', label: 'All activity' }, ...categories.map((value) => ({ value, label: categoryOf(value)[0] }))]}
          />
        ) : undefined
      }
    >
      {!state.data ? (
        <Loading error={state.error} onRetry={state.reload} />
      ) : groups.length === 0 ? (
        <EmptyBlock icon={Activity} tone="violet" title="Nothing recorded yet" />
      ) : (
        <div className={cn(state.loading && 'opacity-60')}>
          {groups.map((group) => (
            <section key={group.day} className="grid gap-2 border-b border-[#EEF4F3] py-4 first:pt-0 last:border-0 md:grid-cols-[130px_minmax(0,1fr)]">
              <h3 className="text-[13px] font-bold text-[#475569] md:pt-3">{group.day}</h3>
              <ol className="relative border-l-2 border-[#E6EFED] pl-5">
                {bundle(group.rows, category === '').map((entry) =>
                  entry.length > 2 ? (
                    <li key={`run-${entry[0].id}`} className="relative pb-4 last:pb-0">
                      <span aria-hidden="true" className="absolute -left-[27px] top-4 h-3 w-3 rounded-full bg-[#0F766E] ring-4 ring-white" />
                      <details className="rounded-[18px] border border-[#E6EFED] px-3.5 py-3">
                        <summary className="cursor-pointer text-[14px] font-bold">{entry.length} messages to the patient</summary>
                        <ul className="mt-2 space-y-1.5 text-[13px] text-[#475569]">
                          {entry.map((item) => (
                            <li key={item.id} className="flex justify-between gap-3">
                              <span className="min-w-0 break-words">{item.description}</span>
                              <span className="shrink-0 text-[12px] tabular-nums text-[#6E6E73]">{time(item.at)}</span>
                            </li>
                          ))}
                        </ul>
                      </details>
                    </li>
                  ) : (
                    entry.map((row) => <Entry key={row.id} row={row} />)
                  ),
                )}
              </ol>
            </section>
          ))}
        </div>
      )}
      {state.data && <Pages page={state.data.meta.page} last={state.data.meta.last_page} onPage={setPage} busy={state.loading} />}
    </SectionCard>
  );
}

const MESSAGE_TONE: Record<string, Tone> = { sent: 'green', simulated: 'slate', queued: 'blue', scheduled: 'blue', sending: 'blue', failed: 'rose', withdrawn: 'slate' };

function Messages({ endpoint }: { endpoint: string }) {
  const state = useEndpoint<MessagesPage>(endpoint);
  const [confirming, setConfirming] = useState<ShareOption | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const share = state.data?.share;
  const reasons = Array.from(new Set((share?.options ?? []).map((option) => option.blocked)));
  const allBlocked = reasons.length === 1 && reasons[0] !== null;

  const send = () => {
    if (!share || !confirming) {
      return;
    }
    router.post(share.url, { kind: confirming.kind, id: confirming.id }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not sent.'),
      onSuccess: () => {
        setProblem(null);
        setConfirming(null);
        void state.reload();
      },
    });
  };

  return (
    <div className={cn('grid items-start gap-4', share && share.options.length > 0 && 'xl:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]')}>
      {share && share.options.length > 0 && (
        <SectionCard title="Send on WhatsApp" icon={Send} tone="green">
          {allBlocked ? (
            <Notice tone="amber">{reasons[0]}</Notice>
          ) : (
            <ul className="space-y-2">
              {share.options.map((option) => (
                <li key={`${option.kind}-${option.id}`} className="flex items-center justify-between gap-2 rounded-2xl border border-[#E6EFED] px-3 py-2.5">
                  <span className="min-w-0">
                    <span className="block text-[13.5px] font-bold">{option.label}</span>
                    <span className="block text-[12.5px] text-[#6E6E73]">{option.detail}</span>
                    {option.blocked && <span className="block text-[12.5px] font-semibold text-[#B45309]">{option.blocked}</span>}
                  </span>
                  <PButton variant="small" disabled={option.blocked !== null || busy} onClick={() => setConfirming(option)}>
                    Send
                  </PButton>
                </li>
              ))}
            </ul>
          )}
        </SectionCard>
      )}
      <SectionCard title="Messages sent" icon={MessageCircle} tone="teal">
        {problem && (
          <div className="mb-3">
            <ErrorBlock>{problem}</ErrorBlock>
          </div>
        )}
        {!state.data ? (
          <Loading error={state.error} onRetry={state.reload} />
        ) : state.data.data.length === 0 ? (
          <EmptyBlock icon={MessageCircle} tone="teal" title="No messages yet" />
        ) : (
          <ul className="space-y-2.5">
            {state.data.data.map((row) => (
              <li key={row.id} className="rounded-[18px] border border-[#E6EFED] px-3.5 py-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="text-[14px] font-bold">{row.kind}</p>
                  <Chip tone={MESSAGE_TONE[row.status] ?? 'slate'}>{humanize(row.status)}</Chip>
                </div>
                <p className="text-[12.5px] text-[#6E6E73]">{[humanize(row.channel), day(row.sent_at ?? row.created_at), row.scheduled_for ? `for ${row.scheduled_for}` : null].filter(Boolean).join(' · ')}</p>
                {row.text && <p className="mt-2 whitespace-pre-line break-words rounded-2xl rounded-tl-sm bg-[#F0FDF4] px-3 py-2 text-[13px]">{row.text}</p>}
                {row.failed_reason && <p className="mt-1 text-[12.5px] font-semibold text-[#BE123C]">{row.failed_reason}</p>}
              </li>
            ))}
          </ul>
        )}
      </SectionCard>
      {confirming && share && (
        <PatientDialog
          title={`Send: ${confirming.label}`}
          description="This message goes to the patient’s mobile number on WhatsApp."
          icon={Send}
          tone="green"
          size="sm"
          busy={busy}
          onClose={() => setConfirming(null)}
          footer={
            <>
              <PButton variant="ghost" onClick={() => setConfirming(null)} disabled={busy}>
                Cancel
              </PButton>
              <PButton variant="primary" loading={busy} onClick={send}>
                Send
              </PButton>
            </>
          }
        >
          {problem && <ErrorBlock>{problem}</ErrorBlock>}
          <p className="whitespace-pre-line break-words rounded-2xl rounded-tl-sm bg-[#F0FDF4] px-3.5 py-3 text-[13.5px]">{confirming.preview}</p>
        </PatientDialog>
      )}
    </div>
  );
}

const REQUEST_TONE: Record<string, Tone> = { pending: 'amber', executed: 'green', approved: 'green', rejected: 'rose', cancelled: 'slate', expired: 'slate', needs_info: 'amber' };

function Requests({ endpoint }: { endpoint: string }) {
  const state = useEndpoint<Paged<RequestRow>>(endpoint);
  const columns: Column<RequestRow>[] = [
    { key: 'what', label: 'Request', head: true, cell: (row) => `${humanize(row.action)} · ${row.target}` },
    { key: 'why', label: 'Reason', cell: (row) => <span className="text-[13px]">{row.reason}</span> },
    { key: 'who', label: 'Asked', cell: (row) => [row.requester, day(row.created_at)].filter(Boolean).join(' · ') || '—' },
    { key: 'decided', label: 'Decided', optional: (row) => !row.approver, cell: (row) => [row.approver, day(row.decided_at), row.last_note].filter(Boolean).join(' · ') || '—' },
    { key: 'status', label: 'Status', cell: (row) => <Chip tone={REQUEST_TONE[row.status] ?? 'slate'}>{humanize(row.status)}</Chip> },
  ];

  return (
    <SectionCard title="Requests" icon={ScrollText} tone="amber" caption="Changes asked of the owner, and what was decided">
      {!state.data ? (
        <Loading error={state.error} onRetry={state.reload} />
      ) : state.data.data.length === 0 ? (
        <EmptyBlock icon={ScrollText} tone="amber" title="No requests" />
      ) : (
        <Records label="Requests" rows={state.data.data} columns={columns} rowKey={(row) => row.id} />
      )}
    </SectionCard>
  );
}

const AUDIT_LOOK: [RegExp, { icon: LucideIcon; tone: Tone }][] = [
  [/view|open/i, { icon: Eye, tone: 'blue' }],
  [/print|download|export/i, { icon: Printer, tone: 'teal' }],
  [/delete|remov|void/i, { icon: Trash2, tone: 'rose' }],
  [/update|edit|chang|correct/i, { icon: Pencil, tone: 'amber' }],
];

type AuditGroup = { key: number; event: string; label: string; actor: string | null; count: number; first: string | null; last: string | null };

/** Consecutive identical events (same action, same person, same day) shown as one line with a count. */
function groupAudit(rows: AuditRow[]): AuditGroup[] {
  const groups: AuditGroup[] = [];
  for (const row of rows) {
    const previous = groups[groups.length - 1];
    if (previous && previous.event === row.event && previous.actor === row.actor && day(previous.first) === day(row.at)) {
      previous.count++;
      previous.first = row.at;
    } else {
      groups.push({ key: row.id, event: row.event, label: row.label, actor: row.actor, count: 1, first: row.at, last: row.at });
    }
  }

  return groups;
}

function Audit({ endpoint }: { endpoint: string }) {
  const [page, setPage] = useState(1);
  const state = useEndpoint<Paged<AuditRow>>(endpoint, page > 1 ? { page } : undefined);
  const columns: Column<AuditGroup>[] = [
    {
      key: 'what',
      label: 'What',
      head: true,
      cell: (row) => {
        const look = AUDIT_LOOK.find(([pattern]) => pattern.test(row.event))?.[1] ?? { icon: ShieldCheck, tone: 'slate' as Tone };

        return (
          <span className="flex items-center gap-2.5">
            <Tile icon={look.icon} tone={look.tone} size="sm" />
            <span className="min-w-0">{humanize(row.label.toLowerCase())}</span>
          </span>
        );
      },
    },
    { key: 'who', label: 'Who', cell: (row) => row.actor ?? 'System' },
    { key: 'date', label: 'Date', cell: (row) => day(row.first) ?? '—' },
    { key: 'time', label: 'Time', cell: (row) => (row.count > 1 && time(row.first) !== time(row.last) ? `${time(row.first)} – ${time(row.last)}` : time(row.last)) },
    { key: 'times', label: 'Times', cell: (row) => (row.count > 1 ? <Chip tone="slate">×{row.count}</Chip> : '1') },
  ];

  return (
    <SectionCard title="Who looked" icon={ShieldCheck} tone="slate" caption="Who opened, printed or changed this record">
      {!state.data ? (
        <Loading error={state.error} onRetry={state.reload} />
      ) : state.data.data.length === 0 ? (
        <EmptyBlock icon={ShieldCheck} tone="slate" title="No audited events yet" />
      ) : (
        <Records label="Audit" rows={groupAudit(state.data.data)} columns={columns} rowKey={(row) => row.key} busy={state.loading} />
      )}
      {state.data && <Pages page={state.data.meta.page} last={state.data.meta.last_page} onPage={setPage} busy={state.loading} />}
    </SectionCard>
  );
}
