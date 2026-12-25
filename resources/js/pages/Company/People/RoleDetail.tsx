import React, { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { ShieldCheck, Check, UserPlus, X, RotateCcw, AlertTriangle } from 'lucide-react';
import {
  CrmPageHead,
  CrmSection,
  CrmCard,
  CrmButton,
  CrmModal,
  CrmFormField,
  CrmSelect,
  CrmStatusPill,
  CrmDataState,
  CrmAvatar,
  CrmConfirm,
} from '@/pages/Company/design';
import { AdministrationShell } from '@/pages/Company/design';

/**
 * One role: what it grants, and who holds it.
 *
 * The permission matrix is grouped by the subject each permission names, and
 * each name is reworded for reading only.
 * Permission names come in four conventions in this application — `view-crm`,
 * `crm.view`, `view_crm` and `manage billing` — and the server groups them
 * without renaming any of them, because the aliases are load-bearing.
 *
 * The matrix is read-only. `spatie_roles` has no column marking a system role,
 * so there is no safe rule for who may strip permissions from a seeded one.
 */

interface MatrixGroup {
  module: string;
  permissions: Array<{ name: string; label: string; sensitive: boolean; ownerOnly: boolean; granted: boolean }>;
}

interface Holder {
  id: number;
  name: string;
  email: string;
  user_type: string;
}

interface Props {
  role: {
    id: number;
    name: string;
    label: string;
    description: string | null;
    guard_name: string;
    is_template: boolean;
    permissions_count: number;
    customised: boolean;
    editable: boolean;
    recommended: string[] | null;
  };
  matrix: MatrixGroup[];
  holders: Holder[];
  assignableUsers: Array<{ id: number; name: string; email: string }>;
  locked: boolean;
}

export default function RoleDetail({ role, matrix, holders, assignableUsers, locked }: Props) {
  const [assigning, setAssigning] = useState(false);
  const [userId, setUserId] = useState('');
  const everything = matrix.flatMap((group) => group.permissions);
  const granted = everything.filter((p) => p.granted).map((p) => p.name);
  const [chosen, setChosen] = useState<Set<string>>(new Set(granted));
  /* What the server now says the role holds wins over a half-made choice, e.g. after a reset. */
  useEffect(() => setChosen(new Set(granted)), [granted.join('|')]); // eslint-disable-line react-hooks/exhaustive-deps
  const [confirming, setConfirming] = useState(false);
  const [resetting, setResetting] = useState(false);
  const added = everything.filter((p) => chosen.has(p.name) && !granted.includes(p.name));
  const removed = everything.filter((p) => !chosen.has(p.name) && granted.includes(p.name));

  const toggle = (name: string) => {
    const next = new Set(chosen);
    next.has(name) ? next.delete(name) : next.add(name);
    setChosen(next);
  };

  const save = () =>
    router.put(
      `/company/people/roles/${role.id}/permissions`,
      { permissions: [...chosen] },
      { preserveScroll: true, onSuccess: () => setConfirming(false) },
    );

  const submitAssign = (e: React.FormEvent) => {
    e.preventDefault();
    if (!userId) return;

    router.post(
      `/company/people/roles/${role.id}/assign`,
      { user_id: userId },
      { preserveScroll: true, onSuccess: () => { setAssigning(false); setUserId(''); } },
    );
  };

  const revoke = (holder: Holder) =>
    router.post(
      `/company/people/roles/${role.id}/revoke`,
      { user_id: holder.id },
      { preserveScroll: true },
    );

  return (
    <AdministrationShell title={role.label}>
      <CrmPageHead
        back={{ href: '/company/people/roles', label: 'Roles' }}
        eyebrow="Admin · Role"
        title={role.label}
        meta={
          <>
            <span className="text-[13px] text-ovs-crm-text-secondary">
              {role.permissions_count} {role.permissions_count === 1 ? 'permission' : 'permissions'}
            </span>
            {role.is_template && <CrmStatusPill tone="neutral">Template</CrmStatusPill>}
          </>
        }
        actions={
          locked ? (
            <CrmStatusPill tone="neutral">Only a master admin can give or remove this</CrmStatusPill>
          ) : (
            <CrmButton tone="primary" icon={UserPlus} onClick={() => setAssigning(true)}>
              Assign to someone
            </CrmButton>
          )
        }
      />

      <CrmSection
        title={`Who holds this role (${holders.length})`}
        className="mb-4"
      >
        {holders.length === 0 ? (
          <CrmDataState kind="empty" compact icon={ShieldCheck} title="Nobody holds this role" description="It grants nothing until somebody does." />
        ) : (
          <ul className="space-y-2">
            {holders.map((holder) => (
              <li
                key={holder.id}
                className="flex flex-wrap items-center gap-3 rounded-[16px] crm-row px-4 py-2.5"
              >
                <CrmAvatar name={holder.name} size="sm" />
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-[13px] font-medium text-ovs-crm-text-primary">{holder.name}</span>
                  <span className="block truncate text-[11.5px] text-ovs-crm-text-muted">
                    {holder.email} · {holder.user_type.replace(/_/g, ' ')}
                  </span>
                </span>
                {!locked && (
                  <CrmButton size="sm" icon={X} onClick={() => revoke(holder)}>
                    Remove
                  </CrmButton>
                )}
              </li>
            ))}
          </ul>
        )}
      </CrmSection>

      <CrmSection
        title="What it lets them do"
        description={
          role.editable
            ? 'Tick what this role may do. Nothing changes until you save, and every change is recorded.'
            : 'This role always holds everything and cannot be changed.'
        }
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {role.customised && <CrmStatusPill tone="warn">Changed from the recommended set</CrmStatusPill>}
            {role.editable && role.customised && (
              <CrmButton size="sm" icon={RotateCcw} onClick={() => setResetting(true)}>
                Back to recommended
              </CrmButton>
            )}
          </div>
        }
      >
        <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
          {matrix.map((group) => (
            <CrmCard key={group.module} className="px-4 py-3.5">
              <h3 className="mb-2 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">{group.module}</h3>
              <ul className="space-y-1.5">
                {group.permissions.map((permission) => {
                  const on = chosen.has(permission.name);
                  const id = `perm-${permission.name.replace(/[^a-z0-9]+/gi, '-')}`;

                  return (
                    <li key={permission.name} className="flex items-start gap-2 text-[12.5px]">
                      {role.editable && !permission.ownerOnly ? (
                        <input
                          id={id}
                          type="checkbox"
                          checked={on}
                          onChange={() => toggle(permission.name)}
                          className="mt-0.5 h-4 w-4 shrink-0 rounded border-ovs-crm-border accent-ovs-crm-ink"
                        />
                      ) : (
                        <span
                          className={`mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full ${on ? 'bg-ovs-crm-success-soft text-ovs-crm-success-text' : 'bg-ovs-crm-surface-inset text-ovs-crm-text-muted'}`}
                          aria-hidden="true"
                        >
                          {on ? <Check className="h-2.5 w-2.5" /> : null}
                        </span>
                      )}
                      <label htmlFor={id} className={on ? 'text-ovs-crm-text-primary' : 'text-ovs-crm-text-muted'}>
                        {permission.label}
                        {permission.sensitive && <span className="ml-1.5 rounded-full bg-ovs-crm-surface-inset px-1.5 py-0.5 text-[10px] font-semibold text-ovs-crm-text-secondary">Sensitive</span>}
                        {permission.ownerOnly && <span className="ml-1.5 text-[10px] text-ovs-crm-text-muted">(CEO only)</span>}
                      </label>
                    </li>
                  );
                })}
              </ul>
            </CrmCard>
          ))}
        </div>

        {role.editable && (
          <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-[18px] bg-white p-3 shadow-ovs-crmCard">
            <p className="text-[12.5px] text-ovs-crm-text-secondary" role="status">
              {added.length + removed.length === 0 ? 'No changes yet.' : `${added.length} to add, ${removed.length} to take away.`}
            </p>
            <div className="flex gap-2">
              <CrmButton size="sm" disabled={added.length + removed.length === 0} onClick={() => setChosen(new Set(granted))}>
                Undo my changes
              </CrmButton>
              <CrmButton size="sm" tone="primary" disabled={added.length + removed.length === 0} onClick={() => setConfirming(true)}>
                Review and save
              </CrmButton>
            </div>
          </div>
        )}
      </CrmSection>

      <CrmModal
        open={confirming}
        onClose={() => setConfirming(false)}
        title={`Save changes to ${role.label}?`}
        description="Everyone who holds this role gets the change the next time they open a page."
        footer={
          <>
            <CrmButton onClick={() => setConfirming(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" onClick={save}>Save</CrmButton>
          </>
        }
      >
        <div className="space-y-3 text-[13px]">
          {added.length > 0 && (
            <div>
              <p className="font-semibold text-ovs-crm-text-primary">They will be able to</p>
              <ul className="mt-1 list-disc pl-5 text-ovs-crm-text-secondary">{added.map((p) => <li key={p.name}>{p.label}</li>)}</ul>
            </div>
          )}
          {removed.length > 0 && (
            <div>
              <p className="font-semibold text-ovs-crm-text-primary">They will no longer be able to</p>
              <ul className="mt-1 list-disc pl-5 text-ovs-crm-text-secondary">{removed.map((p) => <li key={p.name}>{p.label}</li>)}</ul>
            </div>
          )}
          {added.some((p) => p.sensitive) && (
            <p className="flex items-start gap-2 rounded-[14px] bg-ovs-crm-surface-inset p-3 text-ovs-crm-text-secondary">
              <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
              This gives access to money, pay or security. Check it is meant.
            </p>
          )}
        </div>
      </CrmModal>

      <CrmConfirm
        open={resetting}
        onClose={() => setResetting(false)}
        onConfirm={() => {
          setResetting(false);
          router.post(`/company/people/roles/${role.id}/permissions/reset`, {}, { preserveScroll: true });
        }}
        title="Go back to the recommended permissions?"
        description="Your changes to this role are replaced by the set OralCares recommends. Everyone who holds it gets that set."
        confirmLabel="Go back to recommended"
        tone="primary"
      />

      <CrmModal
        open={assigning}
        onClose={() => setAssigning(false)}
        title={`Assign ${role.label}`}
        description="The person gains everything this role grants."
        footer={
          <>
            <CrmButton onClick={() => setAssigning(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="assign-role">
              Assign
            </CrmButton>
          </>
        }
      >
        <form id="assign-role" onSubmit={submitAssign}>
          <CrmFormField label="Person" required>
            <CrmSelect required value={userId} onChange={(e) => setUserId(e.target.value)}>
              <option value="">Choose someone</option>
              {assignableUsers.map((user) => (
                <option key={user.id} value={user.id}>
                  {user.name} — {user.email}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
        </form>
      </CrmModal>
    </AdministrationShell>
  );
}
