import React, { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Copy, Minus, Plus, Target, Wallet } from 'lucide-react';
import {
  CrmShell,
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmButton,
  CrmInput,
  CrmFormField,
  CrmModal,
  CrmStatusPill,
  CrmAvatar,
  CrmEmpty,
  CrmRing,
  washStyle,
  inkOf,
} from '../../design';

/**
 * Team & Targets.
 *
 * What each rep is asked to close this month, what they have closed, and what
 * they have earned for it. A manager can set or change a target at any time,
 * give several reps the same one in a single step, and mark an incentive paid.
 */

interface Incentive {
  bonus: number | null;
  commission_percent: number | null;
  accelerator_percent: number | null;
  earned: number;
  at_target: number | null;
  target_reached: boolean;
  paid_at: string | null;
}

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
  incentive: Incentive | null;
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
    incentive_earned: number;
    incentive_unpaid: number;
  };
  reps: Array<{ id: number; name: string }>;
  canSet: boolean;
}

const inr = (value: number): string =>
  `₹${new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(value)}`;

const num = (value: string): number => (value.trim() === '' || Number.isNaN(Number(value)) ? 0 : Number(value));

/** What a rep earns for closing `closed`, under the same rules the server applies. */
function earnings(closed: number, target: number, bonus: number, commission: number, accelerator: number): number {
  return (
    (closed * commission) / 100 +
    (target > 0 && closed >= target ? bonus : 0) +
    (target > 0 ? (Math.max(0, closed - target) * accelerator) / 100 : 0)
  );
}

export default function TargetsIndex({ month, monthLabel, previousMonth, nextMonth, rows, totals, reps, canSet }: Props) {
  const [editing, setEditing] = useState(false);
  const [single, setSingle] = useState(false);
  const form = useForm({
    user_ids: [] as number[],
    month,
    target_deals: '',
    target_revenue: '',
    incentive_bonus: '',
    incentive_commission_percent: '',
    incentive_accelerator_percent: '',
  });

  const go = (target: string) => router.get(route('company.crm.targets.index'), { month: target }, { preserveScroll: true });

  const openFor = (row?: TargetRow) => {
    form.setData({
      user_ids: row ? [row.user_id] : [],
      month,
      target_deals: row?.target_deals != null ? String(row.target_deals) : '',
      target_revenue: row?.target_revenue != null ? String(row.target_revenue) : '',
      incentive_bonus: row?.incentive?.bonus != null ? String(row.incentive.bonus) : '',
      incentive_commission_percent: row?.incentive?.commission_percent != null ? String(row.incentive.commission_percent) : '',
      incentive_accelerator_percent: row?.incentive?.accelerator_percent != null ? String(row.incentive.accelerator_percent) : '',
    });
    form.clearErrors();
    setSingle(Boolean(row));
    setEditing(true);
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    form.post(route('company.crm.targets.store'), {
      preserveScroll: true,
      onSuccess: () => setEditing(false),
    });
  };

  const toggleRep = (id: number) =>
    form.setData('user_ids', form.data.user_ids.includes(id) ? form.data.user_ids.filter((x) => x !== id) : [...form.data.user_ids, id]);

  /** Raise or lower a rep's revenue and deal targets by a share, keeping their incentive as it is. */
  const nudge = (row: TargetRow, percent: number) => {
    const scale = (value: number | null) => (value == null ? '' : String(Math.max(0, Math.round(value * (1 + percent / 100)))));
    router.post(
      route('company.crm.targets.store'),
      {
        user_ids: [row.user_id],
        month,
        target_deals: scale(row.target_deals),
        target_revenue: scale(row.target_revenue),
        incentive_bonus: row.incentive?.bonus ?? '',
        incentive_commission_percent: row.incentive?.commission_percent ?? '',
        incentive_accelerator_percent: row.incentive?.accelerator_percent ?? '',
      },
      { preserveScroll: true },
    );
  };

  const copyLastMonth = () => router.post(route('company.crm.targets.copy'), { month }, { preserveScroll: true });

  const markPaid = (row: TargetRow, paid: boolean) =>
    router.post(route('company.crm.targets.paid', row.user_id), { month, paid }, { preserveScroll: true });

  /* People with a target first (furthest behind on top), then closers with none, then the quiet. */
  const ordered = [...rows].sort((x, y) => rank(x) - rank(y) || y.won_revenue - x.won_revenue || x.name.localeCompare(y.name));

  const targetedForecast = rows
    .filter((row) => row.target_revenue != null)
    .reduce((sum, row) => sum + row.forecast_revenue, 0);

  const overall =
    totals.target_revenue > 0 ? Math.round((totals.targeted_won_revenue / totals.target_revenue) * 100) : null;

  const preview = useMemo(() => {
    const target = num(form.data.target_revenue);
    const bonus = num(form.data.incentive_bonus);
    const commission = num(form.data.incentive_commission_percent);
    const accelerator = num(form.data.incentive_accelerator_percent);
    return {
      target,
      hasIncentive: bonus > 0 || commission > 0 || accelerator > 0,
      half: earnings(target / 2, target, bonus, commission, accelerator),
      atTarget: earnings(target, target, bonus, commission, accelerator),
      stretch: earnings(target * 1.25, target, bonus, commission, accelerator),
    };
  }, [form.data.target_revenue, form.data.incentive_bonus, form.data.incentive_commission_percent, form.data.incentive_accelerator_percent]);

  const adjustField = (percent: number) => {
    const current = num(form.data.target_revenue);
    if (current > 0) {
      form.setData('target_revenue', String(Math.max(0, Math.round(current * (1 + percent / 100)))));
    }
  };

  const everyoneChosen = reps.length > 0 && form.data.user_ids.length === reps.length;

  return (
    <CrmShell title="Team & Targets">
      <CrmPageHead
        eyebrow="CRM"
        title="Team & Targets"
        description={`What each rep should close in ${monthLabel}, and the incentive they earn for it.`}
        stats={
          <>
            <CrmPageStat
              icon={Target}
              hue="#2F6BE4"
              value={overall === null ? '—' : `${overall}%`}
              caption={overall === null ? 'No revenue target set' : 'Of the revenue target closed'}
            />
            <CrmPageStat icon={Target} hue="#2FA96B" value={inr(totals.won_revenue)} caption={`${totals.won_deals} ${totals.won_deals === 1 ? 'deal' : 'deals'} won`} />
            <CrmPageStat
              icon={Wallet}
              hue="#7C6FE0"
              value={inr(totals.incentive_earned)}
              caption={totals.incentive_unpaid > 0 ? `Incentive earned · ${inr(totals.incentive_unpaid)} unpaid` : 'Incentive earned'}
            />
          </>
        }
        actions={
          <>
            <CrmButton icon={ChevronLeft} onClick={() => go(previousMonth)} aria-label="Previous month" />
            <CrmButton onClick={() => go(nextMonth)} aria-label="Next month" icon={ChevronRight} />
            {canSet && (
              <>
                <CrmButton icon={Copy} onClick={copyLastMonth}>
                  Copy last month
                </CrmButton>
                <CrmButton tone="primary" onClick={() => openFor()}>
                  Set targets
                </CrmButton>
              </>
            )}
          </>
        }
      />

      <div className="grid grid-cols-1 gap-2.5 pb-1 sm:grid-cols-3">
        <Explain hue="#2F6BE4" title="1 · Set a target" body="A revenue figure and a number of deals for each rep, for one month. You can change it whenever you like." />
        <Explain hue="#2FA96B" title="2 · Closed counts itself" body="A deal counts when it moves to Won during the month, at its yearly value. Nobody types it in." />
        <Explain hue="#7C6FE0" title="3 · Incentive follows" body="A share of what they close, a bonus for reaching the target, and an extra share for going past it. All optional." />
      </div>

      <CrmSection step={1} icon={Target} hue="#2F6BE4" title={monthLabel} description="Closed means moved to Won this month, at the deal's annual value.">
        {rows.length === 0 ? (
          <CrmEmpty
            icon={Target}
            title="No targets for this month yet"
            description={canSet ? 'Set targets for your reps, or copy last month’s and adjust them.' : 'No targets or closed deals for this month yet.'}
          />
        ) : (
          <>
            <div className="grid grid-cols-1 gap-2.5 pb-4 sm:grid-cols-3">
              <Summary hue="#2F6BE4" label="Target" value={totals.target_revenue > 0 ? inr(totals.target_revenue) : '—'} />
              <Summary hue="#2FA96B" label="Closed" value={inr(totals.won_revenue)} />
              <Summary hue="#7C6FE0" label="Forecast" value={inr(targetedForecast)} hint="Closed plus weighted pipeline, for people with a target" />
            </div>

            <ul className="grid grid-cols-1 gap-2.5 md:grid-cols-2 xl:grid-cols-3">
              {ordered.map((row) => (
                <TargetRowItem
                  key={row.user_id}
                  row={row}
                  canSet={canSet}
                  onEdit={() => openFor(row)}
                  onNudge={(percent) => nudge(row, percent)}
                  onPaid={(paid) => markPaid(row, paid)}
                />
              ))}
            </ul>
          </>
        )}
      </CrmSection>

      <CrmModal
        open={editing}
        onClose={() => setEditing(false)}
        size="lg"
        title={single ? 'Change target and incentive' : 'Set targets and incentive'}
        description={`For ${monthLabel}. Leave a field empty to clear it.`}
        footer={
          <>
            <CrmButton onClick={() => setEditing(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="set-target" loading={form.processing}>
              {form.data.user_ids.length > 1 ? `Save for ${form.data.user_ids.length} reps` : 'Save'}
            </CrmButton>
          </>
        }
      >
        <form id="set-target" onSubmit={submit} className="grid gap-6 md:grid-cols-2">
          <div className="min-w-0">
            <p className="text-[11px] font-bold uppercase tracking-[0.07em] text-ovs-crm-text-secondary">Who</p>
            {single ? (
              <div className="mt-2 flex items-center gap-3 rounded-[16px] bg-ovs-crm-surface-inset px-3 py-2.5">
                <CrmAvatar name={reps.find((rep) => rep.id === form.data.user_ids[0])?.name ?? ''} size="md" />
                <span className="truncate text-[13.5px] font-semibold text-ovs-crm-text-primary">
                  {reps.find((rep) => rep.id === form.data.user_ids[0])?.name}
                </span>
              </div>
            ) : (
              <>
                <label className="mt-2 flex cursor-pointer items-center gap-2.5 rounded-[14px] px-2 py-1.5 text-[13px] font-semibold text-ovs-crm-text-primary hover:bg-ovs-crm-surface-inset">
                  <input
                    type="checkbox"
                    checked={everyoneChosen}
                    onChange={() => form.setData('user_ids', everyoneChosen ? [] : reps.map((rep) => rep.id))}
                  />
                  Everyone ({reps.length})
                </label>
                <div className="max-h-64 overflow-y-auto rounded-[16px] bg-ovs-crm-surface-inset p-1.5">
                  {reps.map((rep) => (
                    <label key={rep.id} className="flex cursor-pointer items-center gap-2.5 rounded-[12px] px-2 py-1.5 text-[13px] text-ovs-crm-text-primary hover:bg-white">
                      <input type="checkbox" checked={form.data.user_ids.includes(rep.id)} onChange={() => toggleRep(rep.id)} />
                      <span className="truncate">{rep.name}</span>
                    </label>
                  ))}
                </div>
                <p className="mt-1.5 text-[11.5px] text-ovs-crm-text-secondary">Pick one or many — they all get the same target and incentive.</p>
              </>
            )}
            {(form.errors as Record<string, string>).user_ids && (
              <p className="mt-1.5 text-[12px] text-ovs-crm-danger">{(form.errors as Record<string, string>).user_ids}</p>
            )}
          </div>

          <div className="min-w-0 space-y-5">
            <div>
              <p className="text-[11px] font-bold uppercase tracking-[0.07em] text-ovs-crm-text-secondary">Target</p>
              <div className="mt-2 grid grid-cols-2 gap-3">
                <CrmFormField label="Revenue to close (₹)" error={form.errors.target_revenue}>
                  <CrmInput type="number" min={0} value={form.data.target_revenue} onChange={(e) => form.setData('target_revenue', e.target.value)} />
                </CrmFormField>
                <CrmFormField label="Deals to close" error={form.errors.target_deals}>
                  <CrmInput type="number" min={0} value={form.data.target_deals} onChange={(e) => form.setData('target_deals', e.target.value)} />
                </CrmFormField>
              </div>
              <div className="mt-1 flex flex-wrap gap-1.5">
                {[-20, -10, 10, 20].map((percent) => (
                  <CrmButton key={percent} size="sm" type="button" onClick={() => adjustField(percent)} icon={percent < 0 ? Minus : Plus}>
                    {Math.abs(percent)}%
                  </CrmButton>
                ))}
              </div>
            </div>

            <div>
              <p className="text-[11px] font-bold uppercase tracking-[0.07em] text-ovs-crm-text-secondary">Incentive</p>
              <div className="mt-2 grid grid-cols-2 gap-3">
                <CrmFormField label="Commission on all closed (%)" hint="Of every ₹ they close" error={form.errors.incentive_commission_percent}>
                  <CrmInput type="number" min={0} max={100} step="0.1" value={form.data.incentive_commission_percent} onChange={(e) => form.setData('incentive_commission_percent', e.target.value)} />
                </CrmFormField>
                <CrmFormField label="Bonus at target (₹)" hint="Paid once the target is reached" error={form.errors.incentive_bonus}>
                  <CrmInput type="number" min={0} value={form.data.incentive_bonus} onChange={(e) => form.setData('incentive_bonus', e.target.value)} />
                </CrmFormField>
                <CrmFormField label="Extra above target (%)" hint="Of every ₹ past the target" error={form.errors.incentive_accelerator_percent}>
                  <CrmInput type="number" min={0} max={100} step="0.1" value={form.data.incentive_accelerator_percent} onChange={(e) => form.setData('incentive_accelerator_percent', e.target.value)} />
                </CrmFormField>
              </div>
            </div>

            <div className="rounded-[18px] px-4 py-3" style={washStyle('#7C6FE0', 12)}>
              <p className="text-[11px] font-bold uppercase tracking-[0.07em]" style={{ color: inkOf('#7C6FE0') }}>What a rep would earn</p>
              {preview.target > 0 && preview.hasIncentive ? (
                <dl className="mt-1.5 grid grid-cols-3 gap-2 text-center">
                  <Earn label="Half the target" value={preview.half} />
                  <Earn label="The target" value={preview.atTarget} />
                  <Earn label="125% of target" value={preview.stretch} />
                </dl>
              ) : (
                <p className="mt-1 text-[12.5px] text-ovs-crm-text-secondary">Enter a revenue target and at least one incentive to see it.</p>
              )}
            </div>
          </div>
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

function Explain({ hue, title, body }: { hue: string; title: string; body: string }) {
  return (
    <div className="min-w-0 rounded-[20px] px-4 py-3" style={washStyle(hue, 10)}>
      <p className="text-[12.5px] font-semibold" style={{ color: inkOf(hue) }}>{title}</p>
      <p className="mt-0.5 text-[12px] leading-[17px] text-ovs-crm-text-secondary">{body}</p>
    </div>
  );
}

function Earn({ label, value }: { label: string; value: number }) {
  return (
    <div className="min-w-0">
      <dt className="text-[11px] text-ovs-crm-text-secondary">{label}</dt>
      <dd className="text-[16px] font-semibold tabular-nums text-ovs-crm-text-primary">{inr(value)}</dd>
    </div>
  );
}

function Summary({ label, value, hint, hue }: { label: string; value: string; hint?: string; hue: string }) {
  return (
    <div className="min-w-0 rounded-[20px] px-4 py-3.5" style={washStyle(hue, 15)}>
      <p className="text-[10.5px] font-bold uppercase tracking-[0.07em]" style={{ color: inkOf(hue) }}>{label}</p>
      <p className="mt-1 break-words text-[30px] font-light leading-[34px] tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">{value}</p>
      {hint && <p className="mt-0.5 text-[11.5px] leading-[15px] text-ovs-crm-text-secondary">{hint}</p>}
    </div>
  );
}

function TargetRowItem({
  row,
  canSet,
  onEdit,
  onNudge,
  onPaid,
}: {
  row: TargetRow;
  canSet: boolean;
  onEdit: () => void;
  onNudge: (percent: number) => void;
  onPaid: (paid: boolean) => void;
}) {
  const hasTarget = row.target_revenue != null || row.target_deals != null;
  const plural = (n: number) => (n === 1 ? 'deal' : 'deals');
  const hue = !hasTarget ? '#6B7488' : row.on_track === false ? '#E8912D' : '#1F9D66';

  return (
    <li className="flex min-w-0 flex-col items-center rounded-[24px] p-4 text-center" style={washStyle(hue, hasTarget ? 15 : 8)}>
      {row.target_revenue != null ? (
        <CrmRing
          value={Math.min(row.won_revenue, row.target_revenue)}
          max={Math.max(row.target_revenue, 1)}
          color={hue}
          size={96}
          thickness={9}
          caption={<span className="text-[24px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">{row.revenue_percent ?? 0}%</span>}
        />
      ) : (
        <CrmAvatar name={row.name} size="xl" ring />
      )}

      <p className="mt-2.5 w-full truncate text-[14px] font-semibold text-ovs-crm-text-primary">{row.name}</p>
      {row.email && <p className="w-full truncate text-[11.5px] text-ovs-crm-text-secondary">{row.email}</p>}

      {row.on_track !== null && (
        <CrmStatusPill tone={row.on_track ? 'good' : 'warn'} className="mt-2 !bg-white">{row.on_track ? 'On track' : 'Behind'}</CrmStatusPill>
      )}

      {hasTarget ? (
        <div className="mt-2 w-full rounded-[16px] bg-white px-3 py-2">
          <p className="text-[12.5px] tabular-nums text-ovs-crm-text-secondary">
            <span className="font-semibold text-ovs-crm-text-primary">{inr(row.won_revenue)}</span>
            {row.target_revenue != null && <> of {inr(row.target_revenue)}</>}
            {' · '}
            {row.won_deals}
            {row.target_deals != null && <> of {row.target_deals}</>} {plural(row.target_deals ?? row.won_deals)}
          </p>
          <p className="text-[11.5px] text-ovs-crm-text-secondary">
            Forecast {inr(row.forecast_revenue)} · {inr(row.weighted_pipeline)} weighted pipeline
          </p>
        </div>
      ) : (
        <p className="mt-2 text-[12px] text-ovs-crm-text-secondary">
          {row.won_deals > 0
            ? `No target set · ${inr(row.won_revenue)} closed from ${row.won_deals} ${plural(row.won_deals)}`
            : 'No target set'}
        </p>
      )}

      {row.incentive && (
        <div className="mt-2 w-full rounded-[16px] bg-white px-3 py-2 text-left">
          <div className="flex items-center justify-between gap-2">
            <span className="text-[11px] font-bold uppercase tracking-[0.07em] text-ovs-crm-text-secondary">Incentive</span>
            {row.incentive.earned > 0 && (
              <CrmStatusPill tone={row.incentive.paid_at ? 'good' : 'warn'}>{row.incentive.paid_at ? 'Paid' : 'To pay'}</CrmStatusPill>
            )}
          </div>
          <p className="mt-0.5 text-[15px] font-semibold tabular-nums text-ovs-crm-text-primary">
            {inr(row.incentive.earned)} <span className="text-[11.5px] font-normal text-ovs-crm-text-secondary">earned</span>
          </p>
          <p className="text-[11.5px] text-ovs-crm-text-secondary">
            {row.incentive.at_target != null && <>{inr(row.incentive.at_target)} if the target is hit · </>}
            {row.incentive.target_reached ? 'target reached' : 'target not reached'}
          </p>
        </div>
      )}

      {canSet && (
        <div className="mt-auto flex flex-wrap items-center justify-center gap-1.5 pt-3">
          {row.target_revenue != null && (
            <>
              <CrmButton size="sm" icon={Minus} onClick={() => onNudge(-10)} aria-label={`Lower ${row.name}'s target by 10%`}>10%</CrmButton>
              <CrmButton size="sm" icon={Plus} onClick={() => onNudge(10)} aria-label={`Raise ${row.name}'s target by 10%`}>10%</CrmButton>
            </>
          )}
          <CrmButton size="sm" tone={hasTarget ? undefined : 'primary'} onClick={onEdit}>
            {hasTarget ? 'Edit' : 'Set target'}
          </CrmButton>
          {row.incentive && row.incentive.earned > 0 && (
            <CrmButton size="sm" onClick={() => onPaid(!row.incentive?.paid_at)}>
              {row.incentive.paid_at ? 'Undo paid' : 'Mark paid'}
            </CrmButton>
          )}
        </div>
      )}
    </li>
  );
}
