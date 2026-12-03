import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Building, Check, Plus, Rocket, Send } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmProgress,
  CrmSection,
  CrmSelect,
  CrmStatusPill,
  csToneHex,
  humanize,
  useCrmConfirm,
  washStyle,
} from '@/pages/Company/design';
import type { AccountPageProps, Branch, Clinic } from './types';

/*
 * Getting them working: the setup steps of their kind of business, the way in
 * for their administrator, and the clinics and branches on the account.
 */

interface ClinicDraft {
  id: number | null;
  name: string;
  status: string;
  primaryBranch: string;
  ownerId: string;
}

interface BranchDraft {
  clinicId: number;
  id: number | null;
  name: string;
  status: string;
  isMain: boolean;
}

const STATUSES = ['active', 'inactive', 'suspended'];

export function SetupTab({
  account,
  onboarding,
  clinics = [],
  eligibleOwners = [],
  primaryAdmin,
  canUpdate,
}: Pick<AccountPageProps, 'account' | 'onboarding' | 'clinics' | 'eligibleOwners' | 'primaryAdmin'> & { canUpdate: boolean }) {
  const [clinic, setClinic] = useState<ClinicDraft | null>(null);
  const [branch, setBranch] = useState<BranchDraft | null>(null);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const { confirm, dialog } = useCrmConfirm();

  const base = `/company/customer-success/accounts/${account.id}`;
  const steps = onboarding?.steps ?? [];
  const done = onboarding?.completed_steps ?? [];
  const finished = onboarding?.status === 'completed';
  const count = steps.filter((step) => done.includes(step.key)).length;

  const resend = () =>
    confirm({
      title: 'Send the welcome invitation again?',
      description: `${primaryAdmin?.email ?? account.email} receives a fresh link to set a password. The earlier link stops working.`,
      confirmLabel: 'Send invitation',
      onConfirm: () => router.post(`${base}/onboarding/resend-invite`, {}, { preserveScroll: true }),
    });

  const send = (method: 'post' | 'put', url: string, body: Record<string, string | boolean | number | null>, after: () => void) => {
    setSaving(true);
    setErrors({});
    router[method](url, body, {
      preserveScroll: true,
      onSuccess: after,
      onError: (found) => setErrors(found as Record<string, string>),
      onFinish: () => setSaving(false),
    });
  };

  const submitClinic = (event: React.FormEvent) => {
    event.preventDefault();
    if (! clinic) return;

    if (clinic.id) {
      send('put', `${base}/clinics/${clinic.id}`, { name: clinic.name, status: clinic.status }, () => setClinic(null));

      return;
    }

    send(
      'post',
      `${base}/clinics`,
      { name: clinic.name, status: clinic.status, primary_branch_name: clinic.primaryBranch || null, owner_id: clinic.ownerId || null },
      () => setClinic(null),
    );
  };

  const submitBranch = (event: React.FormEvent) => {
    event.preventDefault();
    if (! branch) return;

    const url = `${base}/clinics/${branch.clinicId}/branches${branch.id ? `/${branch.id}` : ''}`;
    send(branch.id ? 'put' : 'post', url, { name: branch.name, status: branch.status, is_main: branch.isMain }, () => setBranch(null));
  };

  const editClinic = (held?: Clinic) => {
    setErrors({});
    setClinic({ id: held?.id ?? null, name: held?.name ?? '', status: held?.status ?? 'active', primaryBranch: '', ownerId: '' });
  };

  const editBranch = (clinicId: number, held?: Branch) => {
    setErrors({});
    setBranch({ clinicId, id: held?.id ?? null, name: held?.name ?? '', status: held?.status ?? 'active', isMain: Boolean(held?.is_main) });
  };

  return (
    <div className="space-y-3.5">
      <CrmSection
        title={finished ? 'Live' : 'Setup'}
        description={finished ? 'This clinic is up and running' : 'Updates by itself as the clinic sets up'}
        icon={Rocket}
        hue={csToneHex(finished ? 'good' : 'info')}
        actions={
          canUpdate && primaryAdmin && ! primaryAdmin.email_verified_at ? (
            <CrmButton size="sm" icon={Send} onClick={resend}>
              Send invitation again
            </CrmButton>
          ) : undefined
        }
      >
        {steps.length > 0 && (
          <CrmProgress label={`${count} of ${steps.length} steps done`} value={count} max={steps.length} display={`${Math.round((count / steps.length) * 100)}%`} hue={csToneHex(finished ? 'good' : 'info')} />
        )}

        <ol className="mt-3 grid auto-rows-fr grid-cols-1 gap-2.5 md:grid-cols-2 xl:grid-cols-3">
          {steps.map((step, index) => {
            const isDone = done.includes(step.key);
            const isNext = ! isDone && onboarding?.current_step === step.key;
            const tone = isDone ? 'good' : isNext ? 'info' : 'neutral';
            const hue = csToneHex(tone);

            return (
              <li key={step.key} className="flex min-w-0 flex-col items-start rounded-[22px] p-3.5" style={washStyle(hue, isDone || isNext ? 15 : 8)}>
                <span className="grid h-9 w-9 place-items-center rounded-full text-[13px] font-bold text-white" style={{ background: hue }}>
                  {isDone ? <Check className="h-4 w-4" aria-hidden="true" /> : index + 1}
                </span>
                <h4 className="mt-2.5 break-words text-[13.5px] font-semibold leading-[18px] text-ovs-crm-text-primary">
                  {step.label}
                  {! step.is_required && <span className="ml-1.5 text-[11.5px] font-normal text-ovs-crm-text-secondary">optional</span>}
                </h4>
                {step.description && <p className="mt-0.5 break-words text-[12px] leading-[17px] text-ovs-crm-text-secondary">{step.description}</p>}
                <div className="mt-auto pt-3">
                  <CrmStatusPill tone={tone} className="!bg-white">
                    {isDone ? 'Done' : isNext ? 'Waiting for clinic' : 'Not yet'}
                  </CrmStatusPill>
                </div>
              </li>
            );
          })}
        </ol>
      </CrmSection>

      <CrmSection
        title="Clinics and branches"
        description="The places this customer works from"
        icon={Building}
        hue={csToneHex('info')}
        actions={
          canUpdate ? (
            <CrmButton size="sm" tone="primary" icon={Plus} onClick={() => editClinic()}>
              Add clinic
            </CrmButton>
          ) : undefined
        }
      >
        {clinics.length === 0 ? (
          <CrmEmpty compact icon={Building} hue={csToneHex('info')} title="No clinic yet" description="Add the first clinic to set up its branches." />
        ) : (
          <div className="space-y-3">
            {clinics.map((held) => (
              <CrmCard key={held.id} plain className="!p-3" >
                <div className="flex flex-wrap items-center gap-3">
                  <div className="min-w-0 flex-1 basis-[180px]">
                    <h4 className="break-words text-[16px] font-semibold tracking-[-0.01em] text-ovs-crm-text-primary">{held.name}</h4>
                    <span className="break-all font-mono text-[11.5px] text-ovs-crm-text-muted">/{held.slug}</span>
                  </div>
                  <CrmStatusPill tone={held.status === 'active' ? 'good' : 'neutral'}>{humanize(held.status)}</CrmStatusPill>
                  {canUpdate && (
                    <>
                      <CrmButton size="sm" onClick={() => editClinic(held)}>
                        Edit
                      </CrmButton>
                      <CrmButton size="sm" icon={Plus} onClick={() => editBranch(held.id)}>
                        Branch
                      </CrmButton>
                    </>
                  )}
                </div>

                <ul className="mt-3 grid auto-rows-fr grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                  {held.branches.map((place) => (
                    <li key={place.id} className="flex min-w-0 flex-col rounded-[18px] p-3" style={washStyle(csToneHex('info'), 10)}>
                      <span className="flex flex-wrap items-center gap-1.5">
                        <span className="break-words text-[13.5px] font-semibold text-ovs-crm-text-primary">{place.name}</span>
                        {place.is_main && <CrmStatusPill tone="info" className="!bg-white">Main</CrmStatusPill>}
                      </span>
                      <span className="text-[12px] text-ovs-crm-text-secondary">
                        {[place.city, place.state].filter(Boolean).join(', ') || 'No address yet'} · {place.chairs ?? 1} {(place.chairs ?? 1) === 1 ? 'chair' : 'chairs'}
                      </span>
                      {canUpdate && (
                        <span className="mt-auto pt-2.5">
                          <CrmButton size="sm" onClick={() => editBranch(held.id, place)}>
                            Edit branch
                          </CrmButton>
                        </span>
                      )}
                    </li>
                  ))}
                </ul>
              </CrmCard>
            ))}
          </div>
        )}
      </CrmSection>

      <CrmModal
        open={clinic !== null}
        onClose={() => setClinic(null)}
        title={clinic?.id ? 'Edit clinic' : 'Add a clinic'}
        footer={
          <>
            <CrmButton onClick={() => setClinic(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="clinic" loading={saving} disabled={! clinic?.name.trim()}>
              {clinic?.id ? 'Save' : 'Add clinic'}
            </CrmButton>
          </>
        }
      >
        {clinic && (
          <form id="clinic" onSubmit={submitClinic} className="space-y-4">
            <CrmFormField label="Clinic name" required error={errors.name}>
              <CrmInput value={clinic.name} onChange={(e) => setClinic({ ...clinic, name: e.target.value })} placeholder="Apex South Clinic" />
            </CrmFormField>
            {! clinic.id && (
              <CrmFormField label="First branch" hint="Left empty, it is called Main Branch." error={errors.primary_branch_name}>
                <CrmInput value={clinic.primaryBranch} onChange={(e) => setClinic({ ...clinic, primaryBranch: e.target.value })} />
              </CrmFormField>
            )}
            {! clinic.id && eligibleOwners.length > 0 && (
              <CrmFormField label="Owner" error={errors.owner_id}>
                <CrmSelect value={clinic.ownerId} onValueChange={(value) => setClinic({ ...clinic, ownerId: value })} placeholder="Nobody yet">
                  {eligibleOwners.map((person) => (
                    <option key={person.id} value={String(person.id)}>
                      {person.name} ({person.email})
                    </option>
                  ))}
                </CrmSelect>
              </CrmFormField>
            )}
            <CrmFormField label="Status" error={errors.status}>
              <CrmSelect value={clinic.status} onValueChange={(value) => setClinic({ ...clinic, status: value })}>
                {STATUSES.map((status) => (
                  <option key={status} value={status}>
                    {humanize(status)}
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>
          </form>
        )}
      </CrmModal>

      <CrmModal
        open={branch !== null}
        onClose={() => setBranch(null)}
        title={branch?.id ? 'Edit branch' : 'Add a branch'}
        footer={
          <>
            <CrmButton onClick={() => setBranch(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="branch" loading={saving} disabled={! branch?.name.trim()}>
              {branch?.id ? 'Save' : 'Add branch'}
            </CrmButton>
          </>
        }
      >
        {branch && (
          <form id="branch" onSubmit={submitBranch} className="space-y-4">
            <CrmFormField label="Branch name" required error={errors.name}>
              <CrmInput value={branch.name} onChange={(e) => setBranch({ ...branch, name: e.target.value })} placeholder="Andheri West" />
            </CrmFormField>
            <CrmFormField label="Status" error={errors.status}>
              <CrmSelect value={branch.status} onValueChange={(value) => setBranch({ ...branch, status: value })}>
                {STATUSES.map((status) => (
                  <option key={status} value={status}>
                    {humanize(status)}
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>
            <label className="flex items-center gap-2.5 text-[13px] font-semibold text-ovs-crm-text-primary">
              <input type="checkbox" checked={branch.isMain} onChange={(e) => setBranch({ ...branch, isMain: e.target.checked })} className="h-4 w-4 rounded" />
              This is the clinic’s main branch
            </label>
          </form>
        )}
      </CrmModal>

      {dialog}
    </div>
  );
}
