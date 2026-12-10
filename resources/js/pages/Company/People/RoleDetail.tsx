import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { ShieldCheck, Check, UserPlus, X } from 'lucide-react';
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
  permissions: Array<{ id: number; name: string; granted: boolean }>;
}

interface Holder {
  id: number;
  name: string;
  email: string;
  user_type: string;
}

interface Props {
  role: { id: number; name: string; guard_name: string; is_template: boolean; permissions_count: number };
  matrix: MatrixGroup[];
  holders: Holder[];
  assignableUsers: Array<{ id: number; name: string; email: string }>;
  locked: boolean;
}

const VERBS = ['view', 'create', 'manage', 'update', 'delete', 'edit', 'approve', 'export', 'assign'];

/* view-all-leads, appointment.create and manage_activities all read as a sentence. */
const readable = (name: string) => {
  const words = name.split(/[-_. ]+/);

  if (words.length > 1 && VERBS.includes(words[words.length - 1])) {
    words.unshift(words.pop() as string);
  }

  const text = acronyms(words.join(' '));

  return text.charAt(0).toUpperCase() + text.slice(1);
};

/** "View crm" reads wrong: these are initials, not words. */
const ACRONYMS = ['crm', 'gst', 'gstin', 'api', 'sla', 'mrr', 'arr', 'pdf', 'csv', 'ovs', 'hr', 'ui', 'kyc'];

const acronyms = (text: string) =>
  text.replace(new RegExp(`\\b(${ACRONYMS.join('|')})\\b`, 'gi'), (match) => match.toUpperCase());

export default function RoleDetail({ role, matrix, holders, assignableUsers, locked }: Props) {
  const [assigning, setAssigning] = useState(false);
  const [userId, setUserId] = useState('');
  const [showAll, setShowAll] = useState(false);
  const groups = matrix
    .map((group) => ({ ...group, permissions: group.permissions.filter((p) => showAll || p.granted) }))
    .filter((group) => group.permissions.length > 0);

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
    <AdministrationShell title={role.name}>
      <CrmPageHead
        back={{ href: '/company/people/roles', label: 'Roles' }}
        eyebrow="Admin · Role"
        title={role.name}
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
        description="These cannot be edited here."
        actions={
          <CrmButton size="sm" onClick={() => setShowAll(!showAll)}>
            {showAll ? 'Only what is allowed' : 'Show what is not allowed'}
          </CrmButton>
        }
      >
        <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
          {groups.map((group) => (
            <CrmCard key={group.module} className="px-4 py-3.5">
              <h4 className="mb-2 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">
                {acronyms(group.module)}
              </h4>
              <ul className="space-y-1">
                {group.permissions.map((permission) => (
                  <li key={permission.id} className="flex items-start gap-2 text-[12.5px]">
                    <span
                      className={
                        permission.granted
                          ? 'mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-ovs-crm-success-soft text-ovs-crm-success-text'
                          : 'mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-ovs-crm-surface-inset text-ovs-crm-text-muted'
                      }
                      aria-hidden="true"
                    >
                      {permission.granted ? <Check className="h-2.5 w-2.5" /> : null}
                    </span>
                    <span className={permission.granted ? 'text-ovs-crm-text-primary' : 'text-ovs-crm-text-muted'}>
                      {readable(permission.name)}
                    </span>
                  </li>
                ))}
              </ul>
            </CrmCard>
          ))}
        </div>
      </CrmSection>

      <CrmModal
        open={assigning}
        onClose={() => setAssigning(false)}
        title={`Assign ${role.name}`}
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
