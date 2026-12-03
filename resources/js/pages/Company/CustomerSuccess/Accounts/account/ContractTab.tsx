import React from 'react';
import { ArrowUpRight, Ban, FileSignature, IndianRupee, KeyRound, RefreshCw, Users } from 'lucide-react';
import type { BillKind } from '../../components/Billing';
import { CrmButton, CrmCard, CrmChip, CrmEmpty, CrmFacts, CrmItem, CrmProgress, CrmSection, CrmStatusPill, csToneHex, humanize, statusTone } from '@/pages/Company/design';
import { ContractAddons } from '../../components/ContractAddons';
import type { ContractAction } from '../../components/ContractActions';
import { monthly, whenText } from '../../components/care';
import type { AccountPageProps } from './types';

/*
 * The agreement: what they pay and until when, the changes that can be made to
 * it, how much of it they use, what was added on top, and every contract
 * before this one.
 */
/** The end date, with the days beside it only once they are worth counting. */
const endsText = (days: number | null, endsAt: string | null) => {
  if (! endsAt) return 'No end date';
  if (days === null || days > 90) return endsAt;

  return `${endsAt} · ${days < 0 ? `${Math.abs(days)} days ago` : whenText(days, endsAt)}`;
};

export function ContractTab({
  activeSubscription,
  subscriptions = [],
  entitlements,
  license,
  canManage,
  onAction,
  onBill,
  onRecordValue,
}: Pick<AccountPageProps, 'activeSubscription' | 'subscriptions' | 'entitlements' | 'license'> & {
  canManage: boolean;
  onAction: (action: ContractAction) => void;
  onBill: (kind: BillKind) => void;
  onRecordValue: () => void;
}) {
  if (! activeSubscription) {
    return (
      <CrmCard plain className="!p-3">
        <CrmEmpty icon={FileSignature} hue={csToneHex('neutral')} title="No contract" description="A contract appears here when a won deal is set up for this customer." />
      </CrmCard>
    );
  }

  const usage = entitlements
    ? [
        { label: 'Users', used: entitlements.used_seats, bought: entitlements.purchased_seats },
        { label: 'Branches', used: entitlements.active_branches, bought: entitlements.purchased_branches },
      ]
    : [];

  return (
    <div className="space-y-3.5">
      <div className="grid grid-cols-1 items-start gap-3.5 lg:grid-cols-12">
        <div className="min-w-0 space-y-3.5 lg:col-span-7">
          <CrmSection
            title={activeSubscription.planName}
            description={`${activeSubscription.status} · ${activeSubscription.billingPeriod ?? 'Monthly'}`}
            icon={FileSignature}
            hue={csToneHex('info')}
          >
            <CrmFacts
              className="!grid-cols-2"
              items={[
                { label: 'They pay', value: monthly(activeSubscription.mrr_raw) },
                { label: 'A year', value: activeSubscription.mrr_raw ? activeSubscription.arr : '—' },
                { label: 'Started', value: activeSubscription.startsAt ?? '—' },
                { label: 'Ends', value: endsText(activeSubscription.daysToRenewal, activeSubscription.endsAt) },
              ]}
            />
            {canManage && (
              <div className="mt-4 flex flex-wrap gap-2">
                <CrmButton tone="primary" icon={RefreshCw} onClick={() => onBill('renewal')}>
                  Renew
                </CrmButton>
                <CrmButton icon={ArrowUpRight} onClick={() => onBill('plan')}>
                  Change plan
                </CrmButton>
                <CrmButton icon={IndianRupee} onClick={onRecordValue}>
                  {activeSubscription.mrr_raw === null || activeSubscription.mrr_raw === undefined ? 'Record value' : 'Correct value'}
                </CrmButton>
                <CrmButton tone="ghost" icon={Ban} onClick={() => onAction('cancel')}>
                  Cancel contract
                </CrmButton>
              </div>
            )}
          </CrmSection>

          <ContractAddons subscriptionId={activeSubscription.id} addons={activeSubscription.addons ?? []} canManage={canManage} onAdd={() => onBill('addon')} />
        </div>

        <div className="min-w-0 space-y-3.5 lg:col-span-5">
          <CrmSection title="What they use" description="Against what the contract allows" icon={Users} hue={csToneHex('good')}>
            <ul className="space-y-2">
              {usage.map((row) => {
                const over = row.bought > 0 && row.used > row.bought;

                return (
                  <li key={row.label}>
                    <CrmProgress
                      label={row.label}
                      hint={over ? `${row.used - row.bought} over` : undefined}
                      value={row.used}
                      max={Math.max(row.bought, row.used, 1)}
                      display={`${row.used} of ${row.bought || '—'}`}
                      hue={csToneHex(over ? 'bad' : row.bought > 0 && row.used >= row.bought ? 'warn' : 'good')}
                    />
                  </li>
                );
              })}
            </ul>
          </CrmSection>

          {license && (
            <CrmSection
              title="Licence and modules"
              icon={KeyRound}
              hue={csToneHex('info')}
              actions={<CrmStatusPill tone={license.is_active ? 'good' : 'bad'}>{license.is_active ? 'Active' : license.status === 'active' ? 'Expired' : humanize(license.status)}</CrmStatusPill>}
            >
              <CrmFacts
                className="!grid-cols-2"
                items={[
                  { label: 'Licensed plan', value: license.plan_name || '—' },
                  { label: 'Valid until', value: license.expires_at ?? 'No end date' },
                  { label: 'Users allowed', value: license.max_users ?? '—' },
                  { label: 'Branches allowed', value: license.max_branches ?? '—' },
                  ...(license.storage_gb ? [{ label: 'Storage', value: `${license.storage_gb} GB` }] : []),
                ]}
              />
              <div className="mt-3 flex flex-wrap gap-2">
                {license.enabled_modules.length === 0 ? (
                  <span className="text-[12.5px] text-ovs-crm-text-secondary">No modules switched on.</span>
                ) : (
                  license.enabled_modules.map((module) => (
                    <CrmChip key={module} dot>
                      {humanize(module)}
                    </CrmChip>
                  ))
                )}
              </div>
            </CrmSection>
          )}
        </div>
      </div>

      <CrmSection title="Every contract" description="Newest first" icon={FileSignature} hue={csToneHex('neutral')}>
        <ul className="grid grid-cols-1 gap-2 md:grid-cols-2 xl:grid-cols-3">
          {[...subscriptions].reverse().map((contract) => (
            <CrmItem
              key={contract.id}
              as="li"
              compact
              icon={FileSignature}
              hue={csToneHex(contract.id === activeSubscription.id ? 'info' : 'neutral')}
              kicker={`SUB-${String(contract.id).padStart(4, '0')}`}
              title={contract.planName}
              meta={[contract.mrr === '—' ? 'Value not recorded' : contract.mrr, contract.renewalDate].filter(Boolean).join(' · ')}
              badges={<CrmStatusPill tone={statusTone(contract.status)}>{humanize(contract.status)}</CrmStatusPill>}
            />
          ))}
        </ul>
      </CrmSection>
    </div>
  );
}
