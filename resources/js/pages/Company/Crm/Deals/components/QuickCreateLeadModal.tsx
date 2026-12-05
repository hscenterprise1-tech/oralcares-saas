import React from 'react';
import { CrmModal, CrmButton } from '@/pages/Company/design';
import { Check } from 'lucide-react';
import { NewDealFields, useNewDealForm } from '../../Leads/components/NewDealForm';

/* New deal without leaving the list: the same form as the full page, in a popup. */
export interface QuickCreateLeadModalProps {
  open: boolean;
  onClose: () => void;
  specialties: { value: string; label: string }[];
  sources?: Record<string, string>;
}

export function QuickCreateLeadModal({ open, onClose, specialties, sources = {} }: QuickCreateLeadModalProps) {
  const { form, complete } = useNewDealForm();

  /* A closed-then-reopened popup starts clean. */
  React.useEffect(() => {
    if (open) {
      form.reset();
      form.clearErrors();
    }
  }, [open]);

  const submit = () => {
    if (!complete || form.processing) return;

    form.post(route('company.crm.leads.store'), { preserveScroll: true, preserveState: true, onSuccess: onClose });
  };

  return (
    <CrmModal
      open={open}
      onClose={onClose}
      title="New deal"
      size="md"
      footer={
        <>
          <CrmButton onClick={onClose}>Cancel</CrmButton>
          <CrmButton tone="primary" icon={Check} loading={form.processing} disabled={!complete} onClick={submit}>
            Create deal
          </CrmButton>
        </>
      }
    >
      <NewDealFields form={form} specialties={specialties} sources={sources} />
    </CrmModal>
  );
}
