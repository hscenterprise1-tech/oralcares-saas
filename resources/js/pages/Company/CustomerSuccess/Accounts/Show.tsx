import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { ArrowRight, CalendarClock, CalendarPlus, CreditCard, Mail, MessageCircle, MessageSquare, MessageSquarePlus, Phone, Users } from 'lucide-react';
import {
  CrmButton,
  CrmPageHead,
  CrmSelect,
  CrmStatCard,
  CrmTabs,
  csToneHex,
  inkOf,
  useCrmConfirm,
  washStyle,
} from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { CustomerSuccessShell } from '../components/CustomerSuccessShell';
import { BillModal, OrderCards, PayModal, type BillKind, type OrderRow } from '../components/Billing';
import { ContractActionModal, type ContractAction } from '../components/ContractActions';
import { StandingPill, monthly, whenText } from '../components/care';
import { ContactModal, FollowUpModal, ValueModal } from './account/CareModals';
import { Journey } from './account/Journey';
import { OverviewTab } from './account/OverviewTab';
import { ContractTab } from './account/ContractTab';
import { SetupTab } from './account/SetupTab';
import { PeopleTab } from './account/PeopleTab';
import { RecordsTab } from './account/RecordsTab';
import type { AccountPageProps } from './account/types';

/*
 * One customer.
 *
 * The top says where they stand and what to do about it, how far they have come
 * from the sale to a working clinic, anything waiting to be paid, and the four
 * things every conversation starts from. Under that, five questions: what has
 * happened, what is agreed, are they working, who to speak to, and the money
 * and paper.
 */

/* Older links name these; each now lives on one of the five tabs. */
const ABSORBED_TABS: Record<string, string> = {
  health: 'overview',
  timeline: 'overview',
  subscription: 'contract',
  usage: 'contract',
  renewal: 'contract',
  lifecycle: 'contract',
  onboarding: 'setup',
  clinics: 'setup',
  contacts: 'people',
  commercial: 'records',
  documents: 'records',
  support: 'records',
};

const TABS = [
  { key: 'overview', label: 'Overview' },
  { key: 'contract', label: 'Contract' },
  { key: 'setup', label: 'Setup' },
  { key: 'people', label: 'People' },
  { key: 'records', label: 'Money and files' },
];

type Dialog = 'contact' | 'follow-up' | 'value' | null;

export default function Customer(props: AccountPageProps) {
  const { account, standing, activeTab = 'overview', can = {}, staff = [], activeSubscription, entitlements, plans = [], journey = [], orders = [], addonCatalogue = [], daysSinceContact = null } = props;
  const [dialog, setDialog] = useState<Dialog>(null);
  const [contractAction, setContractAction] = useState<ContractAction | null>(null);
  const [bill, setBill] = useState<BillKind | null>(null);
  const [paying, setPaying] = useState<OrderRow | null>(null);
  const { confirm, dialog: confirmDialog } = useCrmConfirm();

  /* Every tab's data is already on the page, so switching is instant and the address stays shareable. */
  const openTab = (requested: string) => {
    const tab = ABSORBED_TABS[requested] ?? requested;

    router.replace({
      url: `${window.location.pathname}?tab=${tab}`,
      props: (current) => ({ ...current, activeTab: tab }),
      preserveState: true,
      preserveScroll: true,
    });
  };

  const assign = (id: string) => {
    if (! id || Number(id) === account.assigned_user?.id) return;

    router.post('/company/customer-success/accounts/bulk', { ids: [account.id], assigned_user_id: Number(id) }, { preserveScroll: true });
  };

  const canBill = Boolean(can.manageContract && activeSubscription);

  /* The one thing to do, performed here where it can be, or on the tab that performs it. */
  const act = () => {
    if (standing.key === 'may_leave') return setDialog('contact');
    if (canBill && (standing.key === 'overdue' || standing.key === 'renewing')) return setBill('renewal');
    if (canBill && standing.key === 'over_limit') return setBill('plan');

    return openTab(standing.tab);
  };

  const hue = csToneHex(standing.tone);
  /* wa.me wants the country code and nothing else; a bare ten-digit Indian number gets 91. */
  const whatsAppDigits = String(account.mobile ?? '').replace(/\D/g, '');
  const whatsAppNumber = whatsAppDigits.length === 10 ? `91${whatsAppDigits}` : whatsAppDigits.length >= 11 ? whatsAppDigits : null;
  const value = activeSubscription?.mrr_raw;
  const isCustomer = ! ['no_contract', 'trial', 'trial_ended'].includes(standing.key);
  const mayLeave = ['high', 'critical'].includes(String(account.churn_risk ?? '').toLowerCase());

  /* A person's judgement, the one thing about a customer no record can tell. */
  const markLeaving = () =>
    confirm({
      title: mayLeave ? `Is ${account.name} staying?` : `Mark ${account.name} as may leave?`,
      description: mayLeave ? 'They come off the may-leave list.' : 'They appear on Today for the team to win back.',
      confirmLabel: mayLeave ? 'They are staying' : 'Mark',
      onConfirm: () =>
        router.put(`/company/customer-success/accounts/${account.id}`, mayLeave ? { clear_churn_override: true } : { churn_risk: 'High' }, { preserveScroll: true }),
    });

  return (
    <CustomerSuccessShell title={account.name}>
      <CrmPageHead
        back={{ href: '/company/customer-success/customers', label: 'Customers' }}
        eyebrow="Customer"
        title={account.name}
        description={[account.city ? [account.city, account.state].filter(Boolean).join(', ') : null, account.contact_person, account.mobile, account.email].filter(Boolean).join(' · ') || undefined}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {whatsAppNumber && (
              <CrmButton icon={MessageCircle} href={`https://wa.me/${whatsAppNumber}`} external target="_blank">
                WhatsApp
              </CrmButton>
            )}
            {account.mobile && (
              <CrmButton icon={Phone} href={`tel:${String(account.mobile).replace(/\s/g, '')}`} external>
                Call
              </CrmButton>
            )}
            {account.email && (
              <CrmButton icon={Mail} href={`mailto:${account.email}`} external>
                Email
              </CrmButton>
            )}
            <CrmButton tone="primary" icon={MessageSquarePlus} onClick={() => setDialog('contact')}>
              Log a contact
            </CrmButton>
            <CrmButton icon={CalendarPlus} onClick={() => setDialog('follow-up')}>
              Follow-up
            </CrmButton>
          </div>
        }
      />

      <div className="space-y-3.5 pb-16">
        {/* ═══ Where they stand ═══ */}
        <section aria-label="Where this customer stands" className="flex flex-col gap-3 rounded-[28px] p-4 sm:flex-row sm:items-center sm:justify-between" style={washStyle(hue, 15)}>
          <div className="min-w-0">
            <StandingPill standing={standing} className="!bg-white" />
            <p className="mt-2 break-words text-[22px] font-light leading-[1.2] tracking-[-0.03em] text-ovs-crm-text-primary">{standing.reason}</p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {can.manage && staff.length > 0 && (
              <label className="flex items-center gap-2 text-[12px] font-semibold" style={{ color: inkOf(hue) }}>
                Owner
                <CrmSelect value={account.assigned_user ? String(account.assigned_user.id) : ''} onValueChange={assign} placeholder="Nobody" className="min-w-[180px]">
                  {staff.map((person) => (
                    <option key={person.id} value={String(person.id)}>
                      {person.name}
                    </option>
                  ))}
                </CrmSelect>
              </label>
            )}
            {! can.manage && <span className="text-[12.5px] font-semibold text-ovs-crm-text-primary">Owner: {account.assigned_user?.name ?? 'Nobody'}</span>}
            {can.update && isCustomer && (
              <CrmButton onClick={markLeaving}>{mayLeave ? 'They are staying' : 'May leave?'}</CrmButton>
            )}
            {standing.action && standing.key !== 'unowned' && (
              <CrmButton tone="primary" icon={ArrowRight} onClick={act}>
                {standing.action}
              </CrmButton>
            )}
          </div>
        </section>

        <Journey steps={journey} />

        <OrderCards orders={orders} canManage={Boolean(can.manageContract)} onPay={setPaying} />

        {/* ═══ The four things every conversation starts from ═══ */}
        {isCustomer && (
          <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
            <CrmStatCard
              icon={CreditCard}
              hue="#235496"
              label={activeSubscription?.planName ?? 'Plan'}
              value={value === null || value === undefined ? 'No value' : monthly(value).replace(' a month', '')}
              hint={value === null || value === undefined ? (can.manageContract && activeSubscription ? 'Record what they pay' : 'Not recorded') : 'a month'}
              onClick={can.manageContract && activeSubscription && (value === null || value === undefined) ? () => setDialog('value') : () => openTab('contract')}
            />
            <CrmStatCard
              icon={CalendarClock}
              hue="#0E8793"
              label="Contract"
              value={activeSubscription?.daysToRenewal !== null && activeSubscription?.daysToRenewal !== undefined ? `${Math.abs(activeSubscription.daysToRenewal)}d` : '—'}
              hint={
                activeSubscription?.endsAt
                  ? (activeSubscription.daysToRenewal ?? 0) < 0
                    ? `past ${activeSubscription.endsAt}`
                    : whenText(activeSubscription.daysToRenewal, activeSubscription.endsAt).startsWith('Until')
                      ? `until ${activeSubscription.endsAt}`
                      : `left, ends ${activeSubscription.endsAt}`
                  : 'No end date'
              }
              onClick={() => openTab('contract')}
            />
            <CrmStatCard
              icon={Users}
              hue="#235496"
              label="Users"
              value={entitlements ? `${entitlements.used_seats}/${entitlements.purchased_seats || '—'}` : '—'}
              hint={entitlements ? `${entitlements.active_branches} of ${entitlements.purchased_branches || '—'} branches` : ''}
              alert={Boolean(entitlements && ((entitlements.purchased_seats > 0 && entitlements.used_seats > entitlements.purchased_seats) || (entitlements.purchased_branches > 0 && entitlements.active_branches > entitlements.purchased_branches)))}
              onClick={() => openTab('contract')}
            />
            <CrmStatCard
              icon={MessageSquare}
              hue="#E8912D"
              label="Last contact"
              value={daysSinceContact === null ? 'Never' : daysSinceContact === 0 ? 'Today' : `${daysSinceContact}d`}
              hint={daysSinceContact === null ? 'Nobody has written one down' : daysSinceContact === 0 ? 'Spoken to today' : 'ago'}
              onClick={() => setDialog('contact')}
            />
          </div>
        )}

        <CrmTabs tabs={TABS} value={activeTab} onChange={openTab} />

        {activeTab === 'overview' && <OverviewTab {...props} onAddFollowUp={() => setDialog('follow-up')} />}
        {activeTab === 'contract' && <ContractTab {...props} canManage={Boolean(can.manageContract)} onAction={setContractAction} onBill={setBill} onRecordValue={() => setDialog('value')} />}
        {activeTab === 'setup' && <SetupTab {...props} canUpdate={Boolean(can.update)} />}
        {activeTab === 'people' && <PeopleTab {...props} />}
        {activeTab === 'records' && <RecordsTab {...props} />}
      </div>

      <ContactModal open={dialog === 'contact'} onClose={() => setDialog(null)} account={account} />
      <FollowUpModal open={dialog === 'follow-up'} onClose={() => setDialog(null)} account={account} staff={staff} />
      {dialog === 'value' && activeSubscription && <ValueModal open onClose={() => setDialog(null)} subscription={activeSubscription} />}
      {confirmDialog}

      <BillModal
        kind={bill}
        contract={
          activeSubscription
            ? {
                id: activeSubscription.id,
                account: account.name,
                planId: activeSubscription.planId ?? null,
                mrr: activeSubscription.mrr_raw ?? null,
                daysLeft: activeSubscription.daysToRenewal,
                endsAt: activeSubscription.endsAt,
              }
            : null
        }
        plans={plans}
        addons={addonCatalogue}
        gstFactor={props.gstFactor}
        onClose={() => setBill(null)}
      />
      <PayModal order={paying} onClose={() => setPaying(null)} />

      <ContractActionModal
        action={contractAction}
        contract={
          activeSubscription
            ? {
                id: activeSubscription.id,
                account: account.name,
                planId: activeSubscription.planId,
                planName: activeSubscription.planName,
                mrr: activeSubscription.mrr_raw ?? null,
                maxUsers: entitlements?.purchased_seats ?? null,
                maxBranches: entitlements?.purchased_branches ?? null,
                maxDoctors: activeSubscription.max_doctors ?? null,
                maxStaff: activeSubscription.max_staff ?? null,
                endsAt: activeSubscription.endsAt,
              }
            : null
        }
        plans={plans}
        onClose={() => setContractAction(null)}
      />
    </CustomerSuccessShell>
  );
}

