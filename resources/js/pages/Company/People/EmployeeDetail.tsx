import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Activity, KeyRound, Mail, Pencil, Phone, Send, UserRound, Users, X } from 'lucide-react';
import {
  CrmAvatar,
  CrmButton,
  CrmEmpty,
  CrmFacts,
  CrmFormField,
  CrmItem,
  CrmLine,
  CrmModal,
  CrmNotice,
  CrmPageHead,
  CrmSection,
  CrmSelect,
  CrmStatusPill,
  useCrmConfirm,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';
import { RolePreview, type RoleChoice } from './components/RolePreview';
import { EMPLOYMENT_STATUSES, employeeDate, employmentStatus } from './employeeStatus';
import { ChecklistCard, DocumentsCard, type ChecklistRow, type StaffDocumentRow } from './components/RecordSections';

/**
 * One member of staff: their job, how to reach them, how they get in, who
 * reports to them and what has happened to their record.
 */

interface Person {
  id: number;
  user?: { name?: string; email?: string } | null;
}

interface Props {
  employee: {
    id: number;
    employee_code: string;
    designation: string | null;
    employment_status: string;
    joining_date: string | null;
    notes?: string | null;
    user?: { id: number; name?: string; email?: string; phone?: string | null; user_type?: string } | null;
    department?: { name?: string } | null;
    team?: { name?: string } | null;
    manager?: { id?: number; user?: { name?: string } | null } | null;
    direct_reports?: Person[];
    activities?: Array<{ id: number; event?: string | null; description?: string | null; created_at?: string | null }>;
  };
  roles?: Array<{ id: number; name: string }>;
  assignableRoles?: Array<{ id: number; name: string } & RoleChoice>;
  invitation?: { sent_at: string | null; expires_at: string; state: 'waiting' | 'accepted' | 'revoked' | 'expired' } | null;
  can?: { manage?: boolean; assignRoles?: boolean };
  documents?: StaffDocumentRow[];
  checklist?: ChecklistRow[];
}

export default function EmployeeDetail({ employee, roles = [], assignableRoles = [], invitation = null, can, documents = [], checklist = [] }: Props) {
  const [changingStatus, setChangingStatus] = useState(false);
  const [status, setStatus] = useState(employee.employment_status || 'active');
  const [roleId, setRoleId] = useState('');
  const [sending, setSending] = useState(false);
  const { confirm, dialog } = useCrmConfirm();

  const person = employee.user ?? null;
  const name = person?.name ?? employee.employee_code;
  const current = employmentStatus(employee.employment_status);
  const reports = employee.direct_reports ?? [];
  const activities = employee.activities ?? [];
  const waiting = ['pending_invitation', 'invited'].includes(employee.employment_status);
  const unheld = assignableRoles.filter((role) => ! roles.some((held) => held.id === role.id));
  /* The company administrator opens everything, whatever roles are listed. */
  const fullAccess = person?.user_type === 'master_admin';

  const submitStatus = (event: React.FormEvent) => {
    event.preventDefault();
    router.post(
      route('company.people.employees.transition', employee.id),
      { employment_status: status },
      { preserveScroll: true, onSuccess: () => setChangingStatus(false) },
    );
  };

  const invite = () => {
    setSending(true);
    router.post(`/company/people/employees/${employee.id}/invite`, {}, { preserveScroll: true, onFinish: () => setSending(false) });
  };

  const addRole = () => {
    if (! roleId || ! person) return;

    router.post(`/company/people/roles/${roleId}/assign`, { user_id: person.id }, { preserveScroll: true, onSuccess: () => setRoleId('') });
  };

  const removeRole = (role: { id: number; name: string }) => {
    if (! person) return;

    confirm({
      title: `Remove ${role.name}?`,
      description: `${name} loses everything that only this role allows.`,
      confirmLabel: 'Remove role',
      onConfirm: () => router.post(`/company/people/roles/${role.id}/revoke`, { user_id: person.id }, { preserveScroll: true }),
    });
  };

  const inviteSentence =
    invitation?.state === 'waiting'
      ? `Sent ${employeeDate(invitation.sent_at)}. The link works until ${employeeDate(invitation.expires_at)}.`
      : invitation?.state === 'expired'
        ? `The link sent ${employeeDate(invitation.sent_at)} has expired.`
        : 'No working invitation is out.';

  return (
    <PeopleShell title={name}>
      <CrmPageHead
        back={{ href: route('company.people.employees.index'), label: 'Employees' }}
        eyebrow="People"
        title={name}
        meta={
          <>
            <span className="text-[13px] tabular-nums text-ovs-crm-text-secondary">{employee.employee_code}</span>
            <CrmStatusPill tone={current.tone}>{current.label}</CrmStatusPill>
          </>
        }
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {can?.manage && (
              <CrmButton tone="primary" icon={Pencil} href={`/company/people/employees/${employee.id}/edit`}>
                Edit
              </CrmButton>
            )}
            {/* Compensation belongs to the person, so it is reached from here. */}
            <CrmButton href={`/company/people/employees/${employee.id}/compensation`}>Compensation</CrmButton>
            {can?.manage && <CrmButton onClick={() => setChangingStatus(true)}>Change status</CrmButton>}
          </div>
        }
      />

      <div className="space-y-3.5">
        {waiting && (
          <CrmNotice
            tone="warn"
            title={`${name} has not signed in yet`}
            actions={
              can?.manage ? (
                <CrmButton tone="primary" size="sm" icon={Send} onClick={invite} loading={sending}>
                  {invitation ? 'Send the invitation again' : 'Send invitation'}
                </CrmButton>
              ) : undefined
            }
          >
            {inviteSentence}
          </CrmNotice>
        )}

        <div className="grid grid-cols-1 gap-3.5 lg:grid-cols-2">
          <CrmSection title="Job" icon={UserRound} hue="#235496">
            <CrmFacts
              className="!grid-cols-2"
              items={[
                { label: 'Designation', value: employee.designation || '—' },
                { label: 'Joined', value: employeeDate(employee.joining_date) },
                { label: 'Department', value: employee.department?.name ?? '—' },
                { label: 'Team', value: employee.team?.name ?? '—' },
                { label: 'Reports to', value: employee.manager?.user?.name ?? 'Nobody' },
                { label: 'Employee code', value: employee.employee_code },
                ...(employee.notes ? [{ label: 'Notes', value: employee.notes, wide: true }] : []),
              ]}
            />
          </CrmSection>

          <CrmSection title="Contact and access" icon={KeyRound} hue="#1F9D66">
            <ul className="space-y-2">
              <li>
                {person?.email ? (
                  <a href={`mailto:${person.email}`} className="block">
                    <CrmLine icon={Mail} hue="#235496" title={person.email} sub="Signs in with this" />
                  </a>
                ) : (
                  <CrmLine icon={Mail} hue="#6B7488" title="No email" />
                )}
              </li>
              <li>
                {person?.phone ? (
                  <a href={`tel:${person.phone}`} className="block">
                    <CrmLine icon={Phone} hue="#1F9D66" title={person.phone} sub="Mobile" />
                  </a>
                ) : (
                  <CrmLine icon={Phone} hue="#6B7488" title="No mobile number" sub={can?.manage ? 'Add one with Edit' : undefined} />
                )}
              </li>
            </ul>

            <p className="mb-2 mt-4 text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">Roles</p>
            {fullAccess ? (
              <CrmNotice tone="good" title="Full access">This is an administrator account. It opens every page without a role.</CrmNotice>
            ) : roles.length === 0 ? (
              <CrmNotice tone="warn" title="No role yet">Without one they only see their calendar, attendance and leave.</CrmNotice>
            ) : (
              <ul className="flex flex-wrap gap-2">
                {roles.map((role) => (
                  <li key={role.id} className="inline-flex items-center gap-1.5 rounded-full bg-ovs-crm-surface-inset py-1.5 pl-3.5 pr-1.5 text-[12.5px] font-semibold text-ovs-crm-text-primary">
                    {can?.assignRoles ? (
                      <Link href={`/company/people/roles/${role.id}`} className="hover:underline">{role.name}</Link>
                    ) : (
                      <span className="pr-2">{role.name}</span>
                    )}
                    {can?.assignRoles && (
                      <button type="button" onClick={() => removeRole(role)} aria-label={`Remove ${role.name}`} className="grid h-6 w-6 place-items-center rounded-full text-ovs-crm-text-secondary hover:bg-white">
                        <X className="h-3.5 w-3.5" aria-hidden="true" />
                      </button>
                    )}
                  </li>
                ))}
              </ul>
            )}

            {can?.assignRoles && ! fullAccess && unheld.length > 0 && (
              <div className="mt-3 flex flex-wrap items-end gap-2">
                <CrmFormField label="Give a role" className="min-w-0 flex-1 basis-[200px]">
                  <CrmSelect value={roleId} onValueChange={setRoleId} placeholder="Choose a role">
                    {unheld.map((role) => (
                      <option key={role.id} value={role.id}>{role.name}</option>
                    ))}
                  </CrmSelect>
                </CrmFormField>
                <CrmButton onClick={addRole} disabled={! roleId}>Add role</CrmButton>
              </div>
            )}

            {can?.assignRoles && ! fullAccess && roleId && unheld.some((role) => String(role.id) === roleId) && (
              <div className="mt-3">
                <RolePreview role={unheld.find((role) => String(role.id) === roleId)!} />
              </div>
            )}
          </CrmSection>
        </div>

        <div className="grid grid-cols-1 gap-3.5 lg:grid-cols-2">
          <CrmSection title={`Direct reports (${reports.length})`} icon={Users} hue="#0E8793">
            {reports.length === 0 ? (
              <CrmEmpty compact icon={Users} hue="#0E8793" title="Nobody reports to this person" />
            ) : (
              <ul className="space-y-2">
                {reports.map((report) => (
                  <li key={report.id}>
                    <CrmLine
                      leading={<CrmAvatar name={report.user?.name ?? '—'} size="sm" />}
                      title={report.user?.name ?? '—'}
                      sub={report.user?.email}
                      href={`/company/people/employees/${report.id}`}
                    />
                  </li>
                ))}
              </ul>
            )}
          </CrmSection>

          <CrmSection title="History" icon={Activity} hue="#E8912D">
            {activities.length === 0 ? (
              <CrmEmpty compact icon={Activity} hue="#E8912D" title="Nothing recorded yet" description="Invitations, status changes and first sign-in appear here." />
            ) : (
              <ol className="space-y-2">
                {activities.map((entry) => (
                  <CrmItem
                    key={entry.id}
                    as="li"
                    compact
                    icon={Activity}
                    hue="#E8912D"
                    kicker={entry.created_at ? new Date(entry.created_at).toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' }) : undefined}
                    title={<span className="font-medium">{entry.description ?? entry.event ?? 'Activity'}</span>}
                  />
                ))}
              </ol>
            )}
          </CrmSection>
        </div>
      </div>

      <CrmModal
        open={changingStatus}
        onClose={() => setChangingStatus(false)}
        title="Change employment status"
        description="Only Active can sign in. The change is recorded in their history."
        footer={
          <>
            <CrmButton onClick={() => setChangingStatus(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="employee-status">
              Update status
            </CrmButton>
          </>
        }
      >
        <form id="employee-status" onSubmit={submitStatus}>
          <CrmFormField label="New status" required>
            <CrmSelect required value={status} onChange={(e) => setStatus(e.target.value)}>
              {EMPLOYMENT_STATUSES.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
        </form>
      </CrmModal>

      {can?.manage && (
        <div className="mt-3 grid grid-cols-1 gap-3 lg:grid-cols-3">
          <DocumentsCard documents={documents} uploadUrl={`/company/people/employees/${employee.id}/documents`} canRemove />
          <ChecklistCard items={checklist} kind="joining" employeeId={employee.id} />
          <ChecklistCard items={checklist} kind="exit" employeeId={employee.id} />
        </div>
      )}

      {dialog}
    </PeopleShell>
  );
}
