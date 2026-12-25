import React from 'react';
import { Activity, FileText, Receipt, Users } from 'lucide-react';
import { CrmButton, CrmEmpty, CrmSection, CrmStatusPill, CrmTile, washStyle } from '@/pages/Company/design';
import type { TrialTelemetry } from '../trial';

/**
 * What this customer is actually doing with the product, right now.
 *
 * Four counters and a health verdict. The counters answer "are they using it",
 * the verdict answers "should I call them today", and a rep opening a trial
 * wants the second question answered first — so the health chip leads and the
 * numbers explain it.
 *
 * Absence is rendered as absence. A tenant that has not been measured shows a
 * sentence saying so, never a row of zeros: zeros tell a salesperson the
 * customer did nothing, which is a very different and far more damaging claim
 * than "we have not looked yet". The same rule governs the nightly snapshot
 * elsewhere on the page.
 */

const METRICS: { key: keyof TrialTelemetry; label: string; icon: typeof Users; hue: string }[] = [
  { key: 'patients', label: 'Patients created', icon: Users, hue: '#235496' },
  { key: 'prescriptions', label: 'Prescriptions', icon: FileText, hue: '#235496' },
  { key: 'invoices', label: 'Invoices issued', icon: Receipt, hue: '#1F9D66' },
  { key: 'appointments', label: 'Appointments', icon: Activity, hue: '#E8912D' },
];

function health(telemetry: TrialTelemetry): { tone: 'good' | 'warn' | 'neutral'; label: string } {
  if (telemetry.is_active_today) {
    return { tone: 'good', label: 'Active today' };
  }

  if (telemetry.is_inactive) {
    const hours = telemetry.hours_since_login;

    return {
      tone: 'warn',
      // "Never signed in" and "quiet for three days" need different calls, so
      // they are not collapsed into one phrase.
      label: hours === null ? 'Never signed in' : `Inactive ${Math.floor(hours / 24)}d`,
    };
  }

  return { tone: 'neutral', label: 'Seen recently' };
}

export function TrialTelemetryMeter({
  telemetry,
  onRefresh,
  refreshing = false,
  canRefresh = false,
}: {
  telemetry: TrialTelemetry | null;
  onRefresh?: () => void;
  refreshing?: boolean;
  canRefresh?: boolean;
}) {
  const measure =
    canRefresh && onRefresh ? (
      <CrmButton size="sm" tone="primary" onClick={onRefresh} disabled={refreshing}>
        {refreshing ? 'Measuring…' : 'Measure now'}
      </CrmButton>
    ) : undefined;

  if (!telemetry) {
    return (
      <CrmSection title="Live activity" icon={Activity} hue="#1F9D66">
        <CrmEmpty compact icon={Activity} hue="#1F9D66" title="Not measured yet" description="This tenant has not been measured yet." action={measure} />
      </CrmSection>
    );
  }

  const verdict = health(telemetry);

  return (
    <CrmSection title="Live activity" icon={Activity} hue="#1F9D66">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <CrmStatusPill tone={verdict.tone}>{verdict.label}</CrmStatusPill>
        {measure}
      </div>

      <dl className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
        {METRICS.map(({ key, label, icon, hue }) => (
          <div key={key} className="flex min-w-0 flex-col rounded-[18px] p-3.5" style={washStyle(hue, 13)}>
            <CrmTile icon={icon} hue={hue} size="sm" />
            <dd className="mt-2 text-[30px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">
              {Number(telemetry[key] ?? 0).toLocaleString()}
            </dd>
            <dt className="mt-1 text-[11.5px] leading-[15px] text-ovs-crm-text-secondary">{label}</dt>
          </div>
        ))}
      </dl>

      <p className="mt-3 text-[11.5px] text-ovs-crm-text-secondary">
        {telemetry.users_total} {telemetry.users_total === 1 ? 'user' : 'users'} ·{' '}
        {telemetry.logins_7d} {telemetry.logins_7d === 1 ? 'sign-in' : 'sign-ins'} in the last 7 days
        {telemetry.measured_at
          ? ` · measured ${new Date(telemetry.measured_at).toLocaleString()}`
          : ''}
      </p>
    </CrmSection>
  );
}
