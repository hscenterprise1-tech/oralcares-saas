import React from 'react';
import { CrmShell, CrmPageHead, CrmCard, CrmButton, CrmActionBar } from '@/pages/Company/design';
import { Check } from 'lucide-react';
import { NewDealFields, useNewDealForm } from './components/NewDealForm';

interface CreateProps {
  leadSources: Record<string, string>;
  specialties: { value: string; label: string }[];
  assignableUsers: { id: number; name: string; email: string }[];
  assignableTeams: { id: number; name: string }[];
}

export default function CreateDeal({ leadSources, specialties, assignableUsers, assignableTeams }: CreateProps) {
  const { form, missing, complete } = useNewDealForm();

  return (
    <CrmShell title="New deal">
      <div className="mx-auto w-full min-w-0 max-w-[760px] pb-16">
        <CrmPageHead back={{ href: route('company.crm.deals.index'), label: 'Deals' }} title="New deal" />

        <form
          onSubmit={(e) => {
            e.preventDefault();
            form.post(route('company.crm.leads.store'));
          }}
        >
          <CrmCard className="px-4 py-4 sm:px-5 sm:py-5">
            <NewDealFields form={form} specialties={specialties} sources={leadSources} users={assignableUsers} teams={assignableTeams} />
          </CrmCard>

          <CrmActionBar note={complete ? 'Ready to save.' : `Still needed: ${missing.join(', ')}.`}>
            <CrmButton href={route('company.crm.deals.index')}>Cancel</CrmButton>
            <CrmButton tone="primary" icon={Check} type="submit" loading={form.processing} disabled={!complete}>
              Create deal
            </CrmButton>
          </CrmActionBar>
        </form>
      </div>
    </CrmShell>
  );
}
