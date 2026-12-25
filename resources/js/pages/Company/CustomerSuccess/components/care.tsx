import React from 'react';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { CrmAvatar, CrmStatusPill, csToneHex, inkOf, inr, washStyle, type CsStatusTone } from '@/pages/Company/design';
import { cn } from '@/lib/utils';

/**
 * What Today, Customers, Renewals and the customer's own page all share: where
 * a customer stands, as the server words it, and how a customer is drawn.
 */

export interface Standing {
  key: string;
  label: string;
  tone: CsStatusTone;
  reason: string;
  action: string | null;
  tab: string;
}

export interface CustomerRow {
  id: number;
  name: string;
  city: string | null;
  owner: string | null;
  plan: string | null;
  plan_id: number | null;
  subscription_id: number | null;
  mrr: number | null;
  ends_on: string | null;
  days: number | null;
  health: number;
  standing: Standing;
}

export const accountHref = (id: number, tab?: string) =>
  `/company/customer-success/accounts/${id}${tab && tab !== 'overview' ? `?tab=${tab}` : ''}`;

export const customersHref = (view: string) => `/company/customer-success/customers?view=${view}`;

/**
 * Money for a figure on a card, shortened only from a lakh up: below that,
 * ₹1,500 shortened reads as ₹2K. An unrecorded value is said so, never zero.
 */
export const money = (value: number | null | undefined) => (value === null || value === undefined ? 'Not recorded' : inr(value, { compact: value >= 100000 }));

/* One customer's price is shown exactly: rounding ₹2,500 to ₹3K reads as a different price. */
export const monthly = (value: number | null | undefined) => (value === null || value === undefined ? 'Value not recorded' : `${inr(value)} a month`);

/** When the contract has to be decided, in the words somebody would use. */
export function whenText(days: number | null, endsOn: string | null): string {
  if (days === null || endsOn === null) return 'No end date';
  if (days < 0) return `Ended ${endsOn}`;
  if (days === 0) return 'Ends today';
  if (days <= 90) return `${days} ${days === 1 ? 'day' : 'days'} left`;

  return `Until ${endsOn}`;
}

/**
 * Where a customer stands, always two lines tall: the word, then why. Fixed so
 * that cards side by side line up row for row.
 */
export function StandingBox({ standing }: { standing: Standing }) {
  const hue = csToneHex(standing.tone);

  return (
    <div className="rounded-[16px] px-3 py-2.5" style={washStyle(hue, 12)}>
      <p className="flex items-center gap-1.5 text-[13px] font-bold leading-[18px]" style={{ color: inkOf(hue) }}>
        <span aria-hidden="true" className="h-2 w-2 shrink-0 rounded-full" style={{ background: hue }} />
        <span className="truncate">{standing.label}</span>
      </p>
      <p className="truncate text-[12px] leading-[17px] text-ovs-crm-text-secondary" title={standing.reason}>
        {standing.reason}
      </p>
    </div>
  );
}

export function StandingPill({ standing, className }: { standing: Standing; className?: string }) {
  return (
    <CrmStatusPill tone={standing.tone} className={className}>
      {standing.label}
    </CrmStatusPill>
  );
}

/**
 * One customer as a card: who, why they are here, what they are worth, and the
 * one thing to do. Every card of a set is the same height.
 */
export function CustomerCard({
  row,
  action,
  className,
  showValue = true,
}: {
  row: CustomerRow;
  /** Replaces the default action, which opens the tab that performs it. */
  action?: { label: string; onClick: () => void };
  className?: string;
  /** False for a reader who may open the account but not read what the customer pays. */
  showValue?: boolean;
}) {
  const href = accountHref(row.id, row.standing.tab);
  const place = [row.city, row.owner ?? 'No owner'].filter(Boolean).join(' · ');

  return (
    <article className={cn('flex h-full min-w-0 flex-col rounded-[22px] bg-white p-3.5 shadow-ovs-crmPanel', className)}>
      <div className="flex min-w-0 items-center gap-2.5">
        <CrmAvatar name={row.name} size="sm" />
        <div className="min-w-0 flex-1">
          <Link href={accountHref(row.id)} title={row.name} className="block truncate text-[13.5px] font-semibold leading-[18px] text-ovs-crm-text-primary hover:underline">
            {row.name}
          </Link>
          <span className="block truncate text-[11.5px] leading-[16px] text-ovs-crm-text-secondary">{place}</span>
        </div>
      </div>

      <div className="mt-3">
        <StandingBox standing={row.standing} />
      </div>

      <dl className="mt-3 flex items-baseline justify-between gap-2 text-[12px] leading-[18px]">
        <dt className="sr-only">Value</dt>
        <dd className="min-w-0 truncate font-semibold tabular-nums text-ovs-crm-text-primary">{showValue ? monthly(row.mrr) : '—'}</dd>
        <dt className="sr-only">Contract</dt>
        <dd className="shrink-0 text-ovs-crm-text-secondary">{whenText(row.days, row.ends_on)}</dd>
      </dl>

      <div className="mt-auto pt-3">
        {action ? (
          <button type="button" onClick={action.onClick} className={ACTION}>
            {action.label}
            <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        ) : (
          <Link href={href} className={ACTION}>
            {row.standing.action ?? 'Open'}
            <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
          </Link>
        )}
      </div>
    </article>
  );
}

const ACTION =
  'inline-flex min-h-[36px] w-full items-center justify-center gap-1.5 rounded-full bg-ovs-crm-surface-inset px-3 text-[12.5px] font-semibold text-ovs-crm-text-primary transition-colors hover:bg-ovs-crm-ink hover:text-white focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ovs-crm-ink/25';
