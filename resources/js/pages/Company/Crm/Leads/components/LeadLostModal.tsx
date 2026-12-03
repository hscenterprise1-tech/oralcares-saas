import React from 'react';
import { useForm } from '@inertiajs/react';
import { CircleSlash, AlertTriangle } from 'lucide-react';
import {
  CrmModal,
  CrmButton,
  CrmFormField,
  CrmSelect,
  CrmTextarea,
  CrmInput,
} from '@/pages/Company/design';

interface LeadLostModalProps {
  isOpen: boolean;
  onClose: () => void;
  leadId: number;
  companyName: string;
  lostReasons: { value: string; label: string }[];
}

export function LeadLostModal({
  isOpen,
  onClose,
  leadId,
  companyName,
  lostReasons = [],
}: LeadLostModalProps) {
  const { data, setData, post, processing, errors, reset } = useForm({
    stage: 'lost',
    reason: lostReasons[0]?.value || 'price_too_high',
    notes: '',
    competitor: '',
    winback_scheduled_at: '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(route('company.crm.leads.transition', leadId), {
      preserveScroll: true,
      onSuccess: () => {
        reset();
        onClose();
      },
    });
  };

  return (
    <CrmModal
      open={isOpen}
      onClose={onClose}
      title={`Mark ${companyName} as lost`}
      description="Say why it was lost, so the team learns from it and knows when to try again."
    >
      <form onSubmit={handleSubmit} className="space-y-3.5">
        <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-[12px] text-rose-800 flex items-start gap-2">
          <AlertTriangle className="h-4 w-4 text-rose-600 shrink-0 mt-0.5" />
          <span>
            Marking it lost takes this deal out of the working pipeline. It stays on the Lost list, and you can reopen it any time.
          </span>
        </div>

        <CrmFormField label="Main reason" required>
          <CrmSelect
            value={data.reason}
            onValueChange={(val) => setData('reason', val)}
            options={
              lostReasons.length > 0
                ? lostReasons
                : [
                    { value: 'price_too_high', label: 'Price or budget' },
                    { value: 'competitor_chosen', label: 'Chose a competitor' },
                    { value: 'feature_gap', label: 'Missing a feature they need' },
                    { value: 'no_decision', label: 'Postponed, no decision' },
                    { value: 'unresponsive', label: 'Stopped responding' },
                    { value: 'bad_timing', label: 'Not ready yet' },
                  ]
            }
          />
        </CrmFormField>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <CrmFormField label="Went to (if a competitor)">
            <CrmInput
              value={data.competitor}
              onChange={(e) => setData('competitor', e.target.value)}
              placeholder="e.g. Practo, Dentrix"
            />
          </CrmFormField>

          <CrmFormField label="Try again on">
            <CrmInput
              type="date"
              min={new Date().toISOString().slice(0, 10)}
              value={data.winback_scheduled_at}
              onChange={(e) => setData('winback_scheduled_at', e.target.value)}
            />
          </CrmFormField>
        </div>

        <CrmFormField label="What happened">
          <CrmTextarea
            rows={2}
            value={data.notes}
            onChange={(e) => setData('notes', e.target.value)}
            placeholder="Why did they say no? What would make them reconsider?"
          />
        </CrmFormField>

        <div className="pt-3 border-t border-ovs-crm-border flex items-center justify-end gap-2">
          <CrmButton tone="ghost" size="sm" onClick={onClose}>
            Cancel
          </CrmButton>
          <CrmButton tone="danger" size="sm" type="submit" loading={processing}>
            Mark as lost
          </CrmButton>
        </div>
      </form>
    </CrmModal>
  );
}
