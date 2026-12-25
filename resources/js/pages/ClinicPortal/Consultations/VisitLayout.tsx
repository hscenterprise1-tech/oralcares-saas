import { useEffect, useRef, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Check, ClipboardList, Pill, ShieldAlert, Smile, Wallet, type LucideIcon } from 'lucide-react';
import { Chip, EmptyBlock, FOCUS, SectionCard } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { GumForm } from './ClinicalPanels';
import { Button } from './parts';
import { FIELD } from './DentalPanels';

/*
 * The frame of the dental visit: the sticky section navigation, the live summary beside the work, and the gum
 * (periodontal) section. None of it keeps visit data: `Dental.tsx` owns that.
 */

export type NavItem = { key: string; label: string; icon: LucideIcon; note?: string | null };
export type NavGroup = { label: string; items: NavItem[] };

/** One bar for the whole visit: whose it is, what must not be missed, and every part of it, one tap away. */
export function VisitNav({ name, warning, groups, current, onPick }: { name: string; warning: string | null; groups: NavGroup[]; current: string; onPick: (key: string) => void }) {
  // On a narrow screen the row scrolls: keep the part being worked on in view.
  const row = useRef<HTMLElement>(null);
  useEffect(() => {
    const nav = row.current;
    const on = nav?.querySelector('[aria-current]');
    if (nav && on) {
      const [outer, inner] = [nav.getBoundingClientRect(), on.getBoundingClientRect()];
      nav.scrollLeft += inner.left - outer.left - (outer.width - inner.width) / 2;
    }
  }, [current]);

  return (
    <div className="apple-card z-30 rounded-[22px] p-2 md:sticky md:top-[80px]">
      <div className="flex flex-wrap items-center gap-2 px-2 pb-1.5 text-[13px]">
        <strong className="min-w-0 truncate">{name}</strong>
        {warning && (
          <span className="flex min-w-0 items-center gap-1 rounded-full bg-[#FFF1F2] px-2.5 py-0.5 text-[12px] font-bold text-[#BE123C]">
            <ShieldAlert className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
            <span className="truncate">{warning}</span>
          </span>
        )}
      </div>
      <nav ref={row} aria-label="Visit sections" className="flex gap-3 overflow-x-auto [scrollbar-width:none]">
        {groups.map((group) => (
          <div key={group.label} role="group" aria-label={group.label} className="flex shrink-0 items-center gap-1 border-l border-[#E6EFED] pl-3 first:border-l-0 first:pl-0">
            {group.items.map((item) => {
              const on = item.key === current;
              const Icon = item.icon;

              return (
                <button
                  key={item.key}
                  type="button"
                  aria-current={on ? 'step' : undefined}
                  onClick={() => onPick(item.key)}
                  className={cn('flex min-h-11 shrink-0 items-center gap-2 whitespace-nowrap rounded-full px-3.5 text-[13px] font-bold transition-colors', FOCUS, on ? 'bg-[#0F766E] text-white' : 'text-[#475569] hover:bg-[#F0FDFA]')}
                >
                  {item.note ? <Check className={cn('h-4 w-4', on ? '' : 'text-[#047857]')} strokeWidth={3} aria-hidden="true" /> : <Icon className="h-4 w-4" aria-hidden="true" />}
                  {item.label}
                  {item.note && <span className={cn('rounded-full px-1.5 text-[12px]', on ? 'bg-white/20' : 'bg-[#ECFDF5] text-[#047857]')}>{item.note}</span>}
                </button>
              );
            })}
          </div>
        ))}
      </nav>
    </div>
  );
}

export type SummaryProps = {
  teeth: { tooth: number; label: string }[];
  diagnoses: { description: string; teeth: number[] }[];
  work: { key: string; label: string; tooth: number | null; amount: string }[];
  medicines: string[];
  nextVisit: string | null;
  total: string;
  onTooth: (tooth: number) => void;
  onGo: (section: string) => void;
};

function Line({ title, icon, onOpen, empty, children }: { title: string; icon: LucideIcon; onOpen: () => void; empty: boolean; children: React.ReactNode }) {
  const Icon = icon;

  return (
    <section className="border-t border-[#EEF4F3] pt-3 first:border-0 first:pt-0">
      <button type="button" onClick={onOpen} className={cn('flex w-full items-center gap-2 rounded-lg text-left text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569] hover:text-[#0F766E]', FOCUS)}>
        <Icon className="h-3.5 w-3.5" aria-hidden="true" /> {title}
      </button>
      <div className="mt-1.5 text-[13px]">{empty ? <p className="text-[#6E6E73]">Nothing yet.</p> : children}</div>
    </section>
  );
}

/** What the visit holds so far, beside the work, so nothing has to be remembered from another part. */
export function VisitSummary({ teeth, diagnoses, work, medicines, nextVisit, total, onTooth, onGo }: SummaryProps) {
  return (
    <aside aria-label="This visit so far" className="hidden min-w-0 xl:block">
      <div className="sticky top-[180px] max-h-[calc(100vh-290px)] overflow-y-auto">
        <SectionCard title="This visit so far" icon={ClipboardList} tone="teal">
          <div className="space-y-3">
            <Line title="Teeth" icon={Smile} onOpen={() => onGo('checkup')} empty={teeth.length === 0}>
              <ul className="flex flex-wrap gap-1.5">
                {teeth.map((row) => (
                  <li key={row.tooth}>
                    <button type="button" onClick={() => onTooth(row.tooth)} className={cn('rounded-full bg-[#EFF6FF] px-2.5 py-1 text-[12px] font-bold text-[#1D4ED8]', FOCUS)}>
                      {row.tooth} · {row.label}
                    </button>
                  </li>
                ))}
              </ul>
            </Line>
            <Line title="Diagnosis" icon={ClipboardList} onOpen={() => onGo('diagnosis')} empty={diagnoses.length === 0}>
              <ul className="space-y-1">
                {diagnoses.map((row) => (
                  <li key={row.description} className="font-semibold">
                    {row.description}
                    {row.teeth.length > 0 && <span className="font-normal text-[#6E6E73]"> · {row.teeth.join(', ')}</span>}
                  </li>
                ))}
              </ul>
            </Line>
            <Line title="Done today" icon={Wallet} onOpen={() => onGo('treatment')} empty={work.length === 0}>
              <ul className="space-y-1">
                {work.map((row) => (
                  <li key={row.key} className="flex justify-between gap-2">
                    <span className="min-w-0 break-words font-semibold">
                      {row.label}
                      {row.tooth !== null && <span className="font-normal text-[#6E6E73]"> · {row.tooth}</span>}
                    </span>
                    <span className="shrink-0 tabular-nums">{row.amount}</span>
                  </li>
                ))}
              </ul>
            </Line>
            <Line title="Medicines" icon={Pill} onOpen={() => onGo('medicines')} empty={medicines.length === 0}>
              <ul className="space-y-0.5">
                {medicines.map((name) => (
                  <li key={name} className="break-words font-semibold">
                    {name}
                  </li>
                ))}
              </ul>
            </Line>
            <div className="flex items-center justify-between gap-2 rounded-2xl bg-[#F6F9F9] px-3 py-2.5">
              <span className="text-[12px] font-semibold text-[#6E6E73]">{nextVisit ? `Next ${nextVisit}` : 'No next visit chosen'}</span>
              <span className="text-[16px] font-bold tabular-nums">{total}</span>
            </div>
          </div>
        </SectionCard>
      </div>
    </aside>
  );
}

export type Periodontal = {
  url: string | null;
  vocabulary: { stages: string[]; grades: string[]; extents: Record<string, string> };
  exams: { id: number; on: string | null; by: string | null; bop_percent: number | null; sites_4mm_plus: number | null; stage: string | null; grade: string | null }[];
};

const TEETH = [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28, 48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38];

/** Gum charting in the visit: the same form and record as the full consultation record, with the earlier exams. */
export function GumsSection({ periodontal, selectedTooth }: { periodontal: Periodontal; selectedTooth: number | null }) {
  const [tooth, setTooth] = useState<number | null>(selectedTooth);

  return (
    <SectionCard title="Gums (periodontal)" icon={AlertTriangle} tone="rose" caption="Six probing depths, bleeding, mobility and furcation, one tooth at a time.">
      <div className="space-y-4">
        {periodontal.url ? (
          <>
            <label className="block max-w-[260px] text-[13px] font-bold">
              Tooth
              <select value={tooth ?? ''} onChange={(event) => setTooth(event.target.value === '' ? null : Number(event.target.value))} className={cn(FIELD, 'mt-1.5 h-11')}>
                <option value="">Choose a tooth</option>
                {TEETH.map((number) => (
                  <option key={number} value={number}>
                    {number}
                  </option>
                ))}
              </select>
            </label>
            {tooth !== null && <GumForm key={tooth} tooth={tooth} dental={{ links: { periodontal: periodontal.url, periodontal_vocabulary: periodontal.vocabulary } }} />}
          </>
        ) : (
          <p className="text-[13px] text-[#6E6E73]">Gum charting is recorded by the treating dentist while the visit is open.</p>
        )}
        {periodontal.exams.length === 0 ? (
          <EmptyBlock icon={AlertTriangle} title="No gum charting yet" />
        ) : (
          <ul aria-label="Earlier gum exams" className="grid gap-2 md:grid-cols-2">
            {periodontal.exams.map((exam) => (
              <li key={exam.id} className="rounded-[18px] border border-[#E6EFED] p-3.5">
                <p className="text-[13.5px] font-bold">{exam.on ? new Date(exam.on).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : 'Exam'}</p>
                <p className="text-[12.5px] text-[#6E6E73]">{exam.by}</p>
                <div className="mt-1.5 flex flex-wrap gap-1.5">
                  {exam.bop_percent !== null && <Chip tone="rose">Bleeding {exam.bop_percent}%</Chip>}
                  {exam.sites_4mm_plus !== null && <Chip tone="amber">{exam.sites_4mm_plus} sites ≥4 mm</Chip>}
                  {exam.stage && <Chip tone="violet">Stage {exam.stage}</Chip>}
                  {exam.grade && <Chip>Grade {exam.grade}</Chip>}
                </div>
              </li>
            ))}
          </ul>
        )}
        <Button size="sm" onClick={() => router.reload({ only: ['dental'] })}>
          Refresh exams
        </Button>
      </div>
    </SectionCard>
  );
}

export type VisitOrders = {
  url: string | null;
  categories: { key: string; label: string }[];
  items: { id: number; name: string; category: string; status: string; site: string | null; provider: string | null; on: string | null; this_visit: boolean; url: string }[];
};

const ORDER_STATE: Record<string, [string, 'slate' | 'blue' | 'amber' | 'green']> = {
  ordered: ['Waiting', 'slate'],
  collected: ['Being done', 'blue'],
  resulted: ['Report arrived', 'amber'],
  reviewed: ['Reviewed', 'green'],
};

/** X-ray and lab orders from inside the visit: what is pending, what has arrived, and a new order for the tooth in hand. */
export function OrdersSection({ orders, selectedTooth }: { orders: VisitOrders; selectedTooth: number | null }) {
  const form = useForm({ category: orders.categories.find((c) => c.key === 'imaging')?.key ?? orders.categories[0]?.key ?? 'imaging', name: '', site: selectedTooth ? String(selectedTooth) : '', priority: 'routine' });
  const place = (event: React.FormEvent) => {
    event.preventDefault();
    if (!orders.url || form.processing) {
      return;
    }
    form.transform((data) => ({ priority: data.priority, items: [{ item_name: data.name, category: data.category, body_site: data.site || null }] }) as never);
    form.post(orders.url, { preserveScroll: true, preserveState: true, onSuccess: () => form.setData('name', '') });
  };
  const failed = Object.values(form.errors)[0];

  return (
    <div className="space-y-4">
      <SectionCard title="X-ray and lab orders" icon={ClipboardList} tone="blue">
        {orders.items.length === 0 ? (
          <EmptyBlock icon={ClipboardList} tone="blue" title="Nothing ordered yet">
            Orders for this patient show here with their reports.
          </EmptyBlock>
        ) : (
          <ul className="grid gap-2 2xl:grid-cols-2">
            {orders.items.map((item) => {
              const [label, tone] = ORDER_STATE[item.status] ?? [item.status, 'slate'];

              return (
                <li key={item.id}>
                  <Link href={item.url} className={cn('flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-2xl border border-[#E6EFED] px-3 py-2 hover:bg-[#F0FDFA]', FOCUS)}>
                    <span className="min-w-0 text-[14px] font-bold text-[#1D1D1F]">
                      {item.name}
                      <span className="block text-[12px] font-normal text-[#6E6E73]">
                        {[item.site ? `tooth / site ${item.site}` : null, item.provider, item.this_visit ? 'this visit' : item.on].filter(Boolean).join(' · ')}
                      </span>
                    </span>
                    <Chip tone={tone}>{label}</Chip>
                  </Link>
                </li>
              );
            })}
          </ul>
        )}
      </SectionCard>
      {orders.url && orders.categories.length > 0 && (
        <SectionCard title="New order" icon={ClipboardList} tone="teal">
          <form onSubmit={place} className="grid gap-3 sm:grid-cols-2">
            <label className="block text-[13px] font-semibold">
              Type
              <select value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} className={cn(FIELD, 'mt-1 h-11 w-full')}>
                {orders.categories.map((c) => (
                  <option key={c.key} value={c.key}>{c.label}</option>
                ))}
              </select>
            </label>
            <label className="block text-[13px] font-semibold">
              Test or image
              <input value={form.data.name} maxLength={150} placeholder="IOPA, OPG, CBCT, CBC…" onChange={(e) => form.setData('name', e.target.value)} className={cn(FIELD, 'mt-1 h-11 w-full')} />
            </label>
            <label className="block text-[13px] font-semibold">
              Tooth or site
              <input value={form.data.site} maxLength={100} onChange={(e) => form.setData('site', e.target.value)} className={cn(FIELD, 'mt-1 h-11 w-full')} />
            </label>
            <label className="block text-[13px] font-semibold">
              Priority
              <select value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)} className={cn(FIELD, 'mt-1 h-11 w-full')}>
                <option value="routine">Routine</option>
                <option value="urgent">Urgent</option>
                <option value="stat">Immediate</option>
              </select>
            </label>
            {failed && <p role="alert" className="text-[13px] font-semibold text-[#BE123C] sm:col-span-2">{failed}</p>}
            <div className="sm:col-span-2">
              <Button type="submit" tone="primary" loading={form.processing} disabled={form.processing || form.data.name.trim() === ''}>Place order</Button>
            </div>
          </form>
        </SectionCard>
      )}
    </div>
  );
}
