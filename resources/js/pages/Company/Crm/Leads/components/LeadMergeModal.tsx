import React, { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { CrmModal, CrmButton, CrmInput } from '@/pages/Company/design';

interface Candidate {
  id: number;
  company_name: string;
  contact_name: string | null;
  phone: string | null;
  city: string | null;
  status: string;
}

interface LeadMergeModalProps {
  isOpen: boolean;
  onClose: () => void;
  leadId: number;
  companyName: string;
}

/**
 * Folds a duplicate deal into this one. Activity, tasks, demos, contacts and
 * conversations move across; the server refuses a duplicate that already has
 * quotations, a trial or payments, and says why.
 */
export function LeadMergeModal({ isOpen, onClose, leadId, companyName }: LeadMergeModalProps) {
  const [query, setQuery] = useState('');
  const [candidates, setCandidates] = useState<Candidate[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [searching, setSearching] = useState(false);
  const latest = useRef(0);

  const search = async (value: string) => {
    setQuery(value);
    setError(null);
    const ticket = ++latest.current;
    if (value.trim().length < 2) {
      setCandidates([]);
      setSearching(false);
      return;
    }
    setSearching(true);
    try {
      const res = await fetch(`/company/crm/leads/${leadId}/merge-candidates?q=${encodeURIComponent(value)}`, {
        headers: { Accept: 'application/json' },
      });
      const found = res.ok ? await res.json() : [];
      // A slower answer to an older keystroke must not overwrite the newest one.
      if (ticket === latest.current) {
        setCandidates(found);
      }
    } catch {
      if (ticket === latest.current) {
        setCandidates([]);
      }
    } finally {
      if (ticket === latest.current) {
        setSearching(false);
      }
    }
  };

  const merge = (candidate: Candidate) => {
    if (!window.confirm(`Merge ${candidate.company_name} into ${companyName}? This cannot be undone.`)) return;
    router.post(
      `/company/crm/leads/${leadId}/merge`,
      { merge_lead_id: candidate.id },
      {
        preserveScroll: true,
        onSuccess: () => onClose(),
        onError: (errors) => setError(errors.merge_lead_id ?? 'Could not merge these deals.'),
      }
    );
  };

  return (
    <CrmModal
      open={isOpen}
      onClose={onClose}
      size="sm"
      title="Merge a duplicate deal"
      description={`Activity, tasks, demos and contacts of the duplicate move onto ${companyName}.`}
      footer={<CrmButton onClick={onClose}>Cancel</CrmButton>}
    >
      <CrmInput
        type="search"
        value={query}
        onChange={(e) => search(e.target.value)}
        placeholder="Search by name, phone or email"
        aria-label="Search for the duplicate deal"
      />
      {error && <p className="mt-3 text-[12.5px] text-ovs-semantic-danger">{error}</p>}
      <ul className="mt-3 space-y-2">
        {candidates.map((candidate) => (
          <li key={candidate.id} className="flex items-center justify-between gap-3 rounded-[14px] bg-ovs-crm-surface-inset px-3 py-2">
            <span className="min-w-0 text-[13px] text-ovs-crm-text-primary">
              <span className="block truncate font-medium">{candidate.company_name}</span>
              <span className="block truncate text-[11.5px] text-ovs-crm-text-muted">
                {[candidate.contact_name, candidate.phone, candidate.city, candidate.status.replace(/_/g, ' ')].filter(Boolean).join(' · ')}
              </span>
            </span>
            <CrmButton size="sm" tone="primary" onClick={() => merge(candidate)}>
              Merge
            </CrmButton>
          </li>
        ))}
        {query.trim().length >= 2 && ! searching && candidates.length === 0 && (
          <li className="text-[13px] text-ovs-crm-text-muted">No other deal matches.</li>
        )}
      </ul>
    </CrmModal>
  );
}
