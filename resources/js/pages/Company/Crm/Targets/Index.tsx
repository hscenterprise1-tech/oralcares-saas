import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Target } from 'lucide-react';
import {
  CrmShell,
  CrmPageHead,
  CrmPageStat,
  CrmCard,
  CrmSection,
  CrmButton,
  CrmInput,
  CrmSelect,
  CrmFormField,
  CrmModal,
  CrmHairlineBar,
  CrmStatusPill,
  CrmAvatar,
} from '../../design';

/**
 * Sales targets.
 *
 * One row per rep: what they were asked to close this month, what they have
 * closed, and what the open pipeline is expected to add — so a rep can tell
 * whether the month is still reachable, and a manager can tell who needs help.
 */

interface TargetRow {
  user_id: number;
  name: string;
  email: string | null;
  target_deals: number | null;
  target_revenue: number | null;
  won_deals: number;
  won_revenue: number;
  weighted_pipeline: number;
  revenue_percent: number | null;
  deals_percent: number | null;
  forecast_revenue: number;
  on_track: boolean | null;
}

interface Props {
  month: string;
  monthLabel: string;
  previousMonth: string;
  nextMonth: string;
  rows: TargetRow[];
  totals: {
    target_revenue: number;
    won_revenue: number;
    targeted_won_revenue: number;
    forecast_revenue: number;
    target_deals: number;
    won_deals: number;
  };
  reps: Array<{ id: number; name: string }>;
  canSet: boolean;
}

const inr = (value: number): string =>
  `₹${new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(value)}`;

export default function TargetsIndex({ month, monthLabel, previousMonth, nextMonth, rows, totals, reps, canSet }: Props) {
  const [editing, setEditing] = useState(false);
  const form = useForm({ user_id: '', month, target_deals: '', target_revenue: '' });

  const go = (target: string) => router.get(route('company.crm.targets.index'), { month: target }, { preserveScroll: true });

  const openFor = (row?: TargetRow) => {
    form.setData({
      user_id: row ? String(row.user_id) : '',
      month,
      target_deals: row?.target_deals != null ? String(row.target_deals) : '',
      target_revenue: row?.target_revenue != null ? String(row.target_revenue) : '',
    });
    form.clearErrors();
    setEditing(true);
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    form.post(route('company.crm.targets.store'), {
      preserveScroll: true,
      onSuccess: () => setEditing(false),
    });
  };

  /* People with a target first (furthest behind on top), then closers with none, then the quiet. */
  const ordered = [...rows].sort((x, y) => rank(x) - rank(y) || y.won_revenue - x.won_revenue || x.name.localeCompare(y.name));

  const targetedForecast = rows
    .filter((row) => row.target_revenue != null)
    .reduce((sum, row) => sum + row.forecast_revenue, 0);

  const overall =
    totals.target_revenue > 0 ? Math.round((totals.targeted_won_revenue / totals.target_revenue) * 100) : null;

  return (
    <CrmShell title="Team & Targets">
      <CrmPageHead
        eyebrow="CRM"
        title="Team & Targets"
        description={`Closed against target for ${monthLabel}.`}
        stats={
          <>
            <CrmPageStat
              icon={Target}
              hue="#2F6BE4"
              value={overall === null ? '—' : `${overall}%`}
              caption={overall === null ? 'No revenue target set' : 'Of the revenue target closed'}
            />
            <CrmPageStat icon={Target} hue="#2FA96B" value={inr(totals.won_revenue)} caption={`${totals.won_deals} ${totals.won_deals === 1 ? 'deal' : 'deals'} won`} />
          </>
        }
        actions={
          <>
            <CrmButton icon={ChevronLeft} onClick={() => go(previousMonth)} aria-label="Previous month" />
            <CrmButton onClick={() => go(nextMonth)} aria-label="Next month" icon={ChevronRight} />
            {canSet && (
              <CrmButton tone="primary" onClick={() => openFor()}>
                Set a target
              </CrmButton>
            )}
          </>
        }
      />

      <CrmSection step={1} title={monthLabel} description="Closed means moved to Won this month, at the deal's annual value.">
        {rows.length === 0 ? (
          <p className="py-12 text-center text-[13px] text-ovs-crm-text-muted">
            No targets or closed deals for this month yet.
          </p>
        ) : (
          <>
            <div className="grid grid-cols-3 gap-3 pb-5 sm:gap-6">
              <Summary hue="#2F6BE4" label="Target" value={totals.target_revenue > 0 ? inr(totals.target_revenue) : '—'} />
              <Summary hue="#2FA96B" label="Closed" value={inr(totals.won_revenue)} />
              <Summary hue="#7C6FE0" label="Forecast" value={inr(targetedForecast)} hint="Closed plus weighted pipeline, for people with a target" />
            </div>

            <ul className="divide-y divide-ovs-crm-border border-t border-ovs-crm-border">
              {ordered.map((row) => (
                <TargetRowItem key={row.user_id} row={row} canSet={canSet} onEdit={() => openFor(row)} />
              ))}
            </ul>
          </>
        )}
      </CrmSection>

      <CrmModal
        open={editing}
        onClose={() => setEditing(false)}
        size="sm"
        title="Set a target"
        description={`For ${monthLabel}. Leave a field empty to clear it.`}
        footer={
          <>
            <CrmButton onClick={() => setEditing(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="set-target" loading={form.processing}>
              Save target
            </CrmButton>
          </>
        }
      >
        <form id="set-target" onSubmit={submit}>
          <CrmFormField label="Sales rep" error={form.errors.user_id}>
            <CrmSelect required value={form.data.user_id} onChange={(e) => form.setData('user_id', e.target.value)}>
              <option value="">Choose a rep</option>
              {reps.map((rep) => (
                <option key={rep.id} value={String(rep.id)}>
                  {rep.name}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
          <CrmFormField label="Deals to close" error={form.errors.target_deals}>
            <CrmInput
              type="number"
              min={0}
              value={form.data.target_deals}
              onChange={(e) => form.setData('target_deals', e.target.value)}
            />
          </CrmFormField>
          <CrmFormField label="Revenue to close (₹)" error={form.errors.target_revenue}>
            <CrmInput
              type="number"
              min={0}
              value={form.data.target_revenue}
              onChange={(e) => form.setData('target_revenue', e.target.value)}
            />
          </CrmFormField>
        </form>
      </CrmModal>
    </CrmShell>
  );
}

/** Sort bucket: has a target, closed something without one, or neither. */
function rank(row: TargetRow): number {
  if (row.target_revenue != null || row.target_deals != null) {
    return 0;
  }
  return row.won_deals > 0 ? 1 : 2;
}

function Summary({ label, value, hint, hue }: { label: string; value: string; hint?: string; hue: string }) {
  return (
    <div className="rounded-2xl px-3 py-3 sm:px-4" style={{ backgroundColor: `${hue}12`, boxShadow: `inset 0 3px 0 ${hue}` }}>
      <p className="text-[11px] font-semibold uppercase tracking-wide" style={{ color: hue }}>{label}</p>
      <p className="mt-0.5 text-[15px] font-semibold tabular-nums text-ovs-crm-text-primary sm:text-[22px]">{value}</p>
      {hint && <p className="hidden text-[11.5px] text-ovs-crm-text-muted sm:block">{hint}</p>}
    </div>
  );
}

function TargetRowItem({ row, canSet, onEdit }: { row: TargetRow; canSet: boolean; onEdit: () => void }) {
  const hasTarget = row.target_revenue != null || row.target_deals != null;
  const plural = (n: number) => (n === 1 ? 'deal' : 'deals');

  return (
    <li className="py-4">
      <div className="flex items-start justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <CrmAvatar name={row.name} size="md" />
          <div className="min-w-0">
            <p className="truncate text-[14px] font-medium text-ovs-crm-text-primary">{row.name}</p>
            {row.email && <p className="truncate text-[11.5px] text-ovs-crm-text-muted">{row.email}</p>}
          </div>
        </div>

        <div className="flex shrink-0 items-center gap-2">
          {row.on_track !== null && (
            <CrmStatusPill tone={row.on_track ? 'good' : 'warn'}>{row.on_track ? 'On track' : 'Behind'}</CrmStatusPill>
          )}
          {canSet && (
            <CrmButton size="sm" onClick={onEdit}>
              {hasTarget ? 'Edit' : 'Set target'}
            </CrmButton>
          )}
        </div>
      </div>

      {hasTarget ? (
        <div className="mt-3 pl-12">
          {row.target_revenue != null && (
            <CrmHairlineBar
              value={Math.min(row.won_revenue, row.target_revenue)}
              max={Math.max(row.target_revenue, 1)}
              color={row.on_track === false ? '#E0A02E' : '#2FA96B'}
            />
          )}
          <p className="mt-1.5 text-[12px] tabular-nums text-ovs-crm-text-secondary">
            <span className="font-medium text-ovs-crm-text-primary">{inr(row.won_revenue)}</span>
            {row.target_revenue != null && <> of {inr(row.target_revenue)} ({row.revenue_percent ?? 0}%)</>}
            {' · '}
            {row.won_deals}
            {row.target_deals != null && <> of {row.target_deals}</>} {plural(row.target_deals ?? row.won_deals)}
          </p>
          <p className="text-[11.5px] text-ovs-crm-text-muted">
            Forecast {inr(row.forecast_revenue)} · {inr(row.weighted_pipeline)} weighted pipeline
          </p>
        </div>
      ) : (
        <p className="mt-2 pl-12 text-[12px] text-ovs-crm-text-muted">
          {row.won_deals > 0
            ? `No target set · ${inr(row.won_revenue)} closed from ${row.won_deals} ${plural(row.won_deals)}`
            : 'No target set'}
        </p>
      )}
    </li>
  );
}
