import { useState, type ReactNode } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { BadgePercent, CalendarOff, Check, ReceiptText, Truck, X, type LucideIcon } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Field, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';

interface LeaveRow {
  id: number;
  name: string;
  type: string;
  from: string;
  to: string;
  days: number;
  reason: string | null;
  approve: string;
  reject: string;
}

interface ExpenseRow {
  id: number;
  title: string;
  amount: number;
  spent_on: string;
  category: string | null;
  by: string | null;
  own: boolean;
  approve: string | null;
  reject: string | null;
}

/** A discount or a purchase order staff may not allow themselves. */
interface AskRow {
  id: number;
  title: string;
  amount: number;
  of: number | null;
  by: string | null;
  reason: string;
  approve: string;
  reject: string;
}

type Asks = { total: number; rows: AskRow[]; href: string } | null;

export interface WaitingProps {
  leaves: { total: number; rows: LeaveRow[]; href: string } | null;
  expenses: { total: number; rows: ExpenseRow[]; href: string } | null;
  discounts: Asks;
  orders: Asks;
}

const dayName = (iso: string) => new Intl.DateTimeFormat('en-IN', { day: 'numeric', month: 'short' }).format(new Date(`${iso}T00:00:00`));

/** Leave and expenses waiting on this member, decided right here. */
export function Waiting({ waiting, currency }: { waiting: WaitingProps; currency: string }) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [busy, setBusy] = useState<string | null>(null);
  const [rejecting, setRejecting] = useState<{ kind: 'leave' | 'expense'; url: string; what: string } | null>(null);
  const [why, setWhy] = useState('');

  const send = (url: string, data: Record<string, string | boolean>) =>
    router.post(url, data, {
      preserveScroll: true,
      onStart: () => setBusy(url),
      onFinish: () => setBusy(null),
      onSuccess: () => setRejecting(null),
    });

  const { leaves, expenses, discounts, orders } = waiting;
  if (!leaves && !expenses && !discounts && !orders) {
    return null;
  }
  const problem = errors.leave ?? errors.expense ?? errors.discount ?? errors.inventory;
  const asks = (title: string, icon: LucideIcon, list: Asks, tint: string) =>
    list && (
      <Box title={title} icon={icon} total={list.total} href={list.href} shown={list.rows.length} tint={tint}>
        {list.rows.map((row) => (
          <li key={row.id} className="px-4 py-3.5">
            <div className="flex flex-wrap items-baseline justify-between gap-x-3">
              <p className="text-[14px] font-semibold text-cx-nav-ink">{row.title}</p>
              <p className="text-[15px] font-bold tabular-nums text-cx-nav-ink">
                {formatMoney(row.amount, currency)}
                {row.of ? <span className="text-[12px] font-medium text-cx-text-2"> off {formatMoney(row.of, currency)}</span> : null}
              </p>
            </div>
            <p className="mt-0.5 text-[13px] text-cx-text-2">{[row.reason, row.by ? `by ${row.by}` : null].filter(Boolean).join(' · ')}</p>
            <div className="mt-2.5 flex flex-wrap gap-2">
              <Button size="sm" tone="primary" icon={Check} loading={busy === row.approve} disabled={busy !== null} onClick={() => send(row.approve, {})}>
                Say yes
              </Button>
              <Button size="sm" icon={X} loading={busy === row.reject} disabled={busy !== null} onClick={() => send(row.reject, {})}>
                Say no
              </Button>
            </div>
          </li>
        ))}
      </Box>
    );

  return (
    <div className="mb-6 space-y-4">
      {problem && !rejecting && (
        <Notice tone="danger" title="That could not be done">
          {problem}
        </Notice>
      )}

      <div className="grid items-start gap-4 xl:grid-cols-2">
        {asks('Discounts', BadgePercent, discounts, 'bg-[#FCE7F3] text-[#831843]')}
        {asks('Purchase orders', Truck, orders, 'bg-[#DBEAFE] text-[#1E3A8A]')}

        {leaves && (
          <Box title="Leave requests" icon={CalendarOff} total={leaves.total} href={leaves.href} shown={leaves.rows.length} tint="bg-[#EDE9FE] text-[#4C1D95]">
            {leaves.rows.map((row) => (
              <li key={row.id} className="px-4 py-3.5">
                <p className="text-[14px] font-semibold text-cx-nav-ink">{row.name}</p>
                <p className="mt-0.5 text-[13px] text-cx-text-2">
                  {row.type} · {row.days === 1 ? dayName(row.from) : `${dayName(row.from)} to ${dayName(row.to)}`} · {row.days} {row.days === 1 ? 'day' : 'days'}
                </p>
                {row.reason && <p className="mt-0.5 text-[13px] text-cx-text-2">{row.reason}</p>}
                <div className="mt-2.5 flex flex-wrap gap-2">
                  <Button size="sm" tone="primary" icon={Check} loading={busy === row.approve} disabled={busy !== null} onClick={() => send(row.approve, { from_approvals: true })}>
                    Approve
                  </Button>
                  <Button size="sm" icon={X} disabled={busy !== null} onClick={() => { setWhy(''); setRejecting({ kind: 'leave', url: row.reject, what: `Leave for ${row.name}` }); }}>
                    Reject
                  </Button>
                </div>
              </li>
            ))}
          </Box>
        )}

        {expenses && (
          <Box title="Expenses" icon={ReceiptText} total={expenses.total} href={expenses.href} shown={expenses.rows.length} tint="bg-[#FEF3C7] text-[#78350F]">
            {expenses.rows.map((row) => (
              <li key={row.id} className="px-4 py-3.5">
                <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                  <p className="text-[14px] font-semibold text-cx-nav-ink">{row.title}</p>
                  <p className="text-[15px] font-bold tabular-nums text-cx-nav-ink">{formatMoney(row.amount, currency)}</p>
                </div>
                <p className="mt-0.5 text-[13px] text-cx-text-2">{[row.category, dayName(row.spent_on), row.by ? `by ${row.by}` : null].filter(Boolean).join(' · ')}</p>
                {row.approve && row.reject ? (
                  <div className="mt-2.5 flex flex-wrap gap-2">
                    <Button size="sm" tone="primary" icon={Check} loading={busy === row.approve} disabled={busy !== null} onClick={() => send(row.approve as string, {})}>
                      Approve
                    </Button>
                    <Button size="sm" icon={X} disabled={busy !== null} onClick={() => { setWhy(''); setRejecting({ kind: 'expense', url: row.reject as string, what: row.title }); }}>
                      Reject
                    </Button>
                  </div>
                ) : (
                  <p className="mt-2 text-[13px] text-cx-text-2">
                    {row.own ? 'You recorded this one. ' : 'Someone else has to decide this one. '}
                    <Link href={expenses.href} className="font-semibold text-cx-nav-ink underline underline-offset-2">
                      Open in Expenses
                    </Link>
                  </p>
                )}
              </li>
            ))}
          </Box>
        )}
      </div>

      {rejecting && (
        <Modal
          open
          onOpenChange={(open) => !open && busy === null && setRejecting(null)}
          size="sm"
          title="Reject"
          description={rejecting.what}
          footer={
            <>
              <Button onClick={() => setRejecting(null)} disabled={busy !== null}>
                Cancel
              </Button>
              <Button
                tone="danger"
                loading={busy !== null}
                disabled={rejecting.kind === 'expense' && why.trim() === ''}
                onClick={() => send(rejecting.url, rejecting.kind === 'expense' ? { reason: why } : { note: why })}
              >
                Reject
              </Button>
            </>
          }
        >
          <Field label={rejecting.kind === 'expense' ? 'Why are you rejecting it?' : 'Reason (optional)'} htmlFor="reject-why" error={errors.reason ?? errors.note ?? problem} required={rejecting.kind === 'expense'}>
            <Textarea id="reject-why" rows={3} maxLength={500} value={why} onChange={(event) => setWhy(event.target.value)} autoFocus />
          </Field>
        </Modal>
      )}
    </div>
  );
}

function Box({ title, icon: Icon, total, shown, href, tint, children }: { title: string; icon: LucideIcon; total: number; shown: number; href: string; tint: string; children: ReactNode }) {
  return (
    <section aria-label={title} className="overflow-hidden rounded-[20px] border border-cx-line bg-white">
      <div className={cn('flex flex-wrap items-center gap-2.5 px-4 py-3', tint)}>
        <Icon className="h-5 w-5" aria-hidden="true" />
        <h2 className="text-[15px] font-semibold">{title}</h2>
        <span className="rounded-full bg-white px-2.5 py-0.5 text-[13px] font-bold tabular-nums">{total}</span>
        <Link href={href} className="ml-auto text-[13px] font-semibold underline underline-offset-2">
          {total > shown ? `See all ${total}` : 'Open page'}
        </Link>
      </div>
      {shown === 0 ? <p className="px-4 py-6 text-center text-[13.5px] text-cx-text-2">Nothing is waiting.</p> : <ul className="divide-y divide-cx-line">{children}</ul>}
    </section>
  );
}
