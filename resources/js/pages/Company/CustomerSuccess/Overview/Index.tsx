import React, { useState } from 'react';
import { ArrowRight, Building2, CalendarClock, CheckCircle2, FileQuestion, IndianRupee, Receipt, UserRound } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFigureCard,
  CrmGradientCard,
  CrmLine,
  CrmPageHead,
  SectionTitle,
  Skyline,
  csToneHex,
  inkOf,
  inr,
  washStyle,
  type CsStatusTone,
} from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { CustomerSuccessShell } from '../components/CustomerSuccessShell';
import { CustomerCard, accountHref, customersHref, money, type CustomerRow } from '../components/care';

/*
 * Today: the page a customer team opens in the morning.
 *
 * It answers, in order: what is the book worth, what do I do first, what work
 * is waiting and for whom, what is coming up, and what is missing from the
 * records. A customer is listed once, under the most urgent kind of work.
 */

interface Lane {
  key: 'renew' | 'rescue' | 'grow' | 'setup';
  count: number;
  mrr: number | null;
  rows: CustomerRow[];
}

interface Money {
  customers: number;
  running: number;
  mrr: number | null;
  value_missing: number;
  renewing_90: number;
  renewing_90_mrr: number | null;
  overdue: number;
  unowned: number;
  no_contract: number;
}

interface Props {
  lanes: Lane[];
  money: Money;
  renewalHorizon?: Array<{ month: string; label: string; accounts: number; mrr: number | null }>;
  can?: { seeValue?: boolean; openRenewals?: boolean };
}

const LANE: Record<Lane['key'], { title: string; hint: string; empty: string; tone: CsStatusTone }> = {
  renew: { title: 'Renew', hint: 'Contract ended or ends in 30 days', empty: 'No contract needs renewing', tone: 'bad' },
  rescue: { title: 'May leave', hint: 'Your team marked them', empty: 'Nobody is marked as leaving', tone: 'warn' },
  grow: { title: 'Bigger plan', hint: 'Using more than they bought', empty: 'Nobody is over their plan', tone: 'good' },
  setup: { title: 'Finish setup', hint: 'Bought, not working yet', empty: 'Everybody is set up', tone: 'info' },
};

export default function CustomerSuccessToday({ lanes = [], money: book, renewalHorizon = [], can }: Props) {
  /* What a customer pays is for Finance and Customer Success; everyone else who opens the page sees the counts. */
  const showValue = can?.seeValue !== false;
  const renewalsHref = can?.openRenewals === false ? customersHref('customers') : '/company/customer-success/renewals';
  const busy = lanes.filter((lane) => lane.count > 0);
  const waiting = busy.reduce((sum, lane) => sum + lane.count, 0);
  const first = busy[0]?.rows[0] ?? null;

  const [chosen, setChosen] = useState<Lane['key'] | null>(null);
  const open = lanes.find((lane) => lane.key === chosen) ?? busy[0] ?? lanes[0] ?? null;

  const gaps = [
    { count: book.value_missing, key: 'value', icon: Receipt, tone: 'warn' as CsStatusTone, title: `${book.value_missing} ${book.value_missing === 1 ? 'contract has' : 'contracts have'} no price`, sub: 'Revenue figures leave them out', href: customersHref('no_value') },
    { count: book.unowned, key: 'owner', icon: UserRound, tone: 'info' as CsStatusTone, title: `${book.unowned} customers have no owner`, sub: 'Nobody is looking after them', href: customersHref('unowned') },
    { count: book.no_contract, key: 'contract', icon: FileQuestion, tone: 'neutral' as CsStatusTone, title: `${book.no_contract} records have no contract`, sub: 'Not counted as customers', href: customersHref('no_contract') },
  ].filter((gap) => gap.count > 0);

  return (
    <CustomerSuccessShell title="Today">
      <CrmPageHead
        eyebrow="Customers"
        title="Today"
        description="Who needs you, what they pay, and what is coming up."
        actions={
          <CrmButton tone="primary" icon={ArrowRight} href={customersHref('customers')}>
            All customers
          </CrmButton>
        }
      />

      <div className="space-y-4 pb-16">
        <div className="grid grid-cols-1 gap-3 lg:grid-cols-12">
          <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-3 lg:col-span-8 max-sm:[&>*:last-child]:col-span-2">
            <CrmFigureCard
              icon={IndianRupee}
              label="Monthly revenue"
              value={showValue ? money(book.mrr) : '—'}
              hint={!showValue ? 'Shown to Finance and Customer Success' : book.value_missing > 0 ? `${book.value_missing} without a price` : `${money((book.mrr ?? 0) * 12)} a year`}
              href={customersHref(book.value_missing > 0 ? 'no_value' : 'customers')}
              hue={csToneHex('good')}
            />
            <CrmFigureCard
              icon={Building2}
              label="Customers"
              value={book.customers}
              hint={book.overdue > 0 ? `${book.overdue} ${book.overdue === 1 ? 'contract' : 'contracts'} ended` : 'All contracts running'}
              href={customersHref('customers')}
              hue={csToneHex('info')}
            />
            <CrmFigureCard
              icon={CalendarClock}
              label="Renewing in 90 days"
              value={book.renewing_90}
              hint={showValue && (book.renewing_90_mrr ?? 0) > 0 ? `${money(book.renewing_90_mrr)} a month` : 'Contracts ending soon'}
              href={renewalsHref}
              hue={csToneHex('warn')}
            />
          </div>

          <div className="lg:col-span-4">
            {first ? (
              <CrmGradientCard
                className="h-full"
                eyebrow="Do this first"
                timestamp={first.standing.reason}
                headline={first.name}
                href={accountHref(first.id, first.standing.tab)}
                label={first.standing.action ?? 'Open'}
                tone={first.standing.tone === 'bad' ? 'urgent' : 'calm'}
              />
            ) : (
              <CrmGradientCard className="h-full" eyebrow="All clear" headline="Nothing needs you" emphasis="today." tone="calm" />
            )}
          </div>
        </div>

        <SectionTitle strong={waiting} trail={waiting === 1 ? 'customer needs you' : 'customers need you'} hint="Choose a kind of work to see who." />

        {/* Four kinds of work as four equal choices; the customers of the chosen one stand below. */}
        <div role="tablist" aria-label="Kinds of work" className="grid grid-cols-2 gap-2.5 lg:grid-cols-4 lg:gap-3">
          {lanes.map((lane) => {
            const meta = LANE[lane.key];
            const hue = csToneHex(meta.tone);
            const active = open?.key === lane.key;

            return (
              <button
                key={lane.key}
                type="button"
                role="tab"
                aria-selected={active}
                onClick={() => setChosen(lane.key)}
                className={cn('flex min-w-0 flex-col rounded-[24px] p-4 text-left transition-shadow', active ? 'text-white shadow-ovs-crmCard' : 'shadow-ovs-crmPanel hover:shadow-ovs-crmCard')}
                style={active ? { background: `linear-gradient(145deg, color-mix(in srgb, ${hue} 70%, #08162B), color-mix(in srgb, ${hue} 45%, #08162B))` } : washStyle(hue, 12)}
              >
                <span className={cn('truncate text-[14px] font-semibold', ! active && 'text-ovs-crm-text-primary')}>{meta.title}</span>
                <span className={cn('mt-1 text-[28px] font-light leading-none tracking-[-0.04em] tabular-nums', ! active && 'text-ovs-crm-text-primary')}>{lane.count}</span>
                <span className="mt-2 line-clamp-2 min-h-[30px] text-[11.5px] leading-[15px]" style={active ? undefined : { color: inkOf(hue) }} title={meta.hint}>
                  {meta.hint}
                </span>
              </button>
            );
          })}
        </div>

        {open &&
          (open.count === 0 ? (
            <CrmCard plain className="!p-3">
              <CrmEmpty compact icon={CheckCircle2} hue={csToneHex('good')} title={LANE[open.key].empty} />
            </CrmCard>
          ) : (
            <section aria-label={LANE[open.key].title} className="space-y-3">
              <ul className="grid auto-rows-fr grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {open.rows.map((row) => (
                  <li key={row.id} className="min-w-0">
                    <CustomerCard row={row} showValue={showValue} />
                  </li>
                ))}
              </ul>
              {open.count > open.rows.length && (
                <div className="flex justify-center">
                  <CrmButton icon={ArrowRight} href={customersHref(`lane_${open.key}`)}>
                    See all {open.count}
                  </CrmButton>
                </div>
              )}
            </section>
          ))}

        {renewalHorizon.length > 0 && (
          <>
            <SectionTitle lead="Coming" strong="renewals" hint="Contracts by the month they end, for the next six months." />
            <CrmCard plain>
              <Skyline
                noun="contracts"
                points={renewalHorizon.map((month) => ({
                  key: month.month,
                  label: month.label,
                  count: month.accounts,
                  value: showValue ? (month.mrr ?? 0) : month.accounts,
                  display: showValue && (month.mrr ?? 0) > 0 ? money(month.mrr) : `${month.accounts} ${month.accounts === 1 ? 'contract' : 'contracts'}`,
                  href: renewalsHref,
                }))}
              />
            </CrmCard>
          </>
        )}

        {gaps.length > 0 && (
          <>
            <SectionTitle lead="Records to" strong="complete" hint="Until these are filled in, some figures stay incomplete." />
            <ul className="grid grid-cols-1 gap-3 md:grid-cols-3">
              {gaps.map((gap) => (
                <li key={gap.key} className="rounded-[22px] bg-white p-2 shadow-ovs-crmPanel">
                  <CrmLine icon={gap.icon} hue={csToneHex(gap.tone)} title={gap.title} sub={gap.sub} href={gap.href} />
                </li>
              ))}
            </ul>
          </>
        )}
      </div>
    </CustomerSuccessShell>
  );
}
