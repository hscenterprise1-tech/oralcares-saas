import React from 'react';
import { useForm } from '@inertiajs/react';
import { Mail, MessageCircle, Phone, StickyNote, Users } from 'lucide-react';
import { CrmActionBar, CrmButton, CrmDatePicker, CrmFormField, CrmInput, CrmModal, CrmSelect, CrmTextarea } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import type { ActiveSubscription, Account } from './types';

/**
 * The things somebody does while looking after a customer: write down a
 * contact, promise a next step and correct what a contract is worth.
 */

export const CONTACT_TYPES = [
  { value: 'call', label: 'Call', icon: Phone },
  { value: 'whatsapp', label: 'WhatsApp', icon: MessageCircle },
  { value: 'email', label: 'Email', icon: Mail },
  { value: 'meeting', label: 'Meeting', icon: Users },
  { value: 'note', label: 'Note', icon: StickyNote },
];

/** The contact form, used on the overview and in its own dialog. */
export function ContactForm({ accountId, onSaved, footer }: { accountId: number; onSaved?: () => void; footer?: boolean }) {
  const { data, setData, post, processing, errors, reset } = useForm({ type: 'call', summary: '' });

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    post(`/company/customer-success/accounts/${accountId}/contact`, {
      preserveScroll: true,
      onSuccess: () => {
        reset();
        onSaved?.();
      },
    });
  };

  const save = (
    <CrmButton tone="primary" type="submit" loading={processing} disabled={! data.summary.trim()}>
      Save to history
    </CrmButton>
  );

  return (
    <form onSubmit={submit} className="space-y-3">
      <div role="radiogroup" aria-label="How you were in touch" className="flex flex-wrap gap-1.5">
        {CONTACT_TYPES.map((type) => (
          <button
            key={type.value}
            type="button"
            role="radio"
            aria-checked={data.type === type.value}
            onClick={() => setData('type', type.value)}
            className={cn(
              'inline-flex min-h-[36px] items-center gap-1.5 rounded-full px-3.5 text-[12.5px] font-semibold transition-colors',
              data.type === type.value ? 'bg-ovs-crm-ink text-white' : 'bg-ovs-crm-surface-inset text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary',
            )}
          >
            <type.icon className="h-3.5 w-3.5" aria-hidden="true" />
            {type.label}
          </button>
        ))}
      </div>
      <CrmFormField label="What was said" error={errors.summary}>
        <CrmTextarea value={data.summary} onChange={(e) => setData('summary', e.target.value)} rows={3} invalid={Boolean(errors.summary)} placeholder="Asked about adding a second branch in March…" />
      </CrmFormField>
      {errors.type && <p className="text-[12px] text-ovs-crm-danger-text">{errors.type}</p>}
      {footer ? (
        <CrmActionBar inPopup>{save}</CrmActionBar>
      ) : (
        <div className="flex justify-start">{save}</div>
      )}
    </form>
  );
}

export function ContactModal({ open, onClose, account }: { open: boolean; onClose: () => void; account: Account }) {
  return (
    <CrmModal open={open} onClose={onClose} title={`Contact with ${account.name}`} description="Kept on this customer’s history. Health and “gone quiet” are read from it.">
      {open && <ContactForm accountId={account.id} onSaved={onClose} footer />}
    </CrmModal>
  );
}

export function FollowUpModal({ open, onClose, account, staff }: { open: boolean; onClose: () => void; account: Account; staff: Array<{ id: number; name: string }> }) {
  const { data, setData, post, processing, errors, reset, transform } = useForm({ title: '', due_on: '', assigned_user_id: '' });

  const today = new Date().toLocaleDateString('en-CA');

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    transform((values) => ({ ...values, assigned_user_id: values.assigned_user_id ? Number(values.assigned_user_id) : null }));
    post(`/company/customer-success/accounts/${account.id}/follow-ups`, {
      preserveScroll: true,
      onSuccess: () => {
        reset();
        onClose();
      },
    });
  };

  return (
    <CrmModal
      open={open}
      onClose={onClose}
      title="Add a follow-up"
      description={`What has to happen next with ${account.name}, and by when.`}
      footer={
        <>
          <CrmButton onClick={onClose}>Cancel</CrmButton>
          <CrmButton tone="primary" type="submit" form="follow-up" loading={processing} disabled={! data.title.trim() || ! data.due_on}>
            Add follow-up
          </CrmButton>
        </>
      }
    >
      <form id="follow-up" onSubmit={submit} className="space-y-4">
        <CrmFormField label="What to do" required error={errors.title}>
          <CrmInput value={data.title} onChange={(e) => setData('title', e.target.value)} placeholder="Send the renewal quote" invalid={Boolean(errors.title)} />
        </CrmFormField>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <CrmFormField label="By" required error={errors.due_on}>
            <CrmDatePicker value={data.due_on} min={today} onChange={(e) => setData('due_on', e.target.value)} placeholder="Choose a date" />
          </CrmFormField>
          <CrmFormField label="Who" error={errors.assigned_user_id}>
            <CrmSelect value={data.assigned_user_id} onValueChange={(value) => setData('assigned_user_id', value)} placeholder="Me">
              {staff.map((person) => (
                <option key={person.id} value={String(person.id)}>
                  {person.name}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
        </div>
      </form>
    </CrmModal>
  );
}

export function ValueModal({ open, onClose, subscription }: { open: boolean; onClose: () => void; subscription: ActiveSubscription }) {
  const { data, setData, post, processing, errors } = useForm({
    mrr: subscription.mrr_raw !== null && subscription.mrr_raw !== undefined ? String(subscription.mrr_raw) : '',
    reason: '',
  });

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    post(`/company/customer-success/subscriptions/${subscription.id}/value`, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <CrmModal
      open={open}
      onClose={onClose}
      title="What do they pay a month?"
      description={`${subscription.planName}. Type the amount actually agreed; a plan’s list price is not assumed.`}
      footer={
        <>
          <CrmButton onClick={onClose}>Cancel</CrmButton>
          <CrmButton tone="primary" type="submit" form="contract-value" loading={processing} disabled={data.mrr === ''}>
            Save value
          </CrmButton>
        </>
      }
    >
      <form id="contract-value" onSubmit={submit} className="space-y-4">
        <CrmFormField label="Monthly value (₹)" required error={errors.mrr}>
          <CrmInput type="number" min={0} step="0.01" value={data.mrr} onChange={(e) => setData('mrr', e.target.value)} invalid={Boolean(errors.mrr)} />
        </CrmFormField>
        <CrmFormField label="Note" hint="Optional. Kept on the contract history.">
          <CrmTextarea value={data.reason} onChange={(e) => setData('reason', e.target.value)} rows={2} />
        </CrmFormField>
      </form>
    </CrmModal>
  );
}
