import React from 'react';
import { useForm } from '@inertiajs/react';
import { Briefcase, Check, KeyRound, StickyNote, UserRound } from 'lucide-react';
import {
  CrmActionBar,
  CrmAvatar,
  CrmButton,
  CrmCard,
  CrmDatePicker,
  CrmFacts,
  CrmFormField,
  CrmInput,
  CrmNotice,
  CrmPageHead,
  CrmSection,
  CrmSelect,
  CrmTextarea,
  washStyle,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';
import { RolePreview, type RoleChoice } from './components/RolePreview';
import { employeeDate } from './employeeStatus';

/**
 * Adding a member of staff, and changing one.
 *
 * Three questions in the order they are answered on a first day: who they are,
 * what their job is, and how they get in. The card beside the form shows what
 * is about to be saved.
 */

interface Option {
  id: number;
  name: string;
}

interface Props {
  employee: {
    id: number;
    name: string | null;
    email: string | null;
    phone: string | null;
    employee_code: string;
    designation: string | null;
    department_id: number | null;
    team_id: number | null;
    manager_id: number | null;
    joining_date: string | null;
    notes: string | null;
  } | null;
  departments: Option[];
  teams: Array<Option & { department_id: number }>;
  managers: Array<Option & { designation: string | null }>;
  roles: Array<Option & RoleChoice>;
  suggestedCode: string;
  /** Carried over from Hiring when somebody is added straight from a hired candidate. */
  prefill?: {
    name: string;
    email: string | null;
    phone: string | null;
    designation: string;
    department_id: number | null;
    notes: string | null;
  } | null;
}

/* Today where the person filling the form is, not in London. */
const today = () => {
  const now = new Date();

  return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 10);
};

const text = (value: string | number | null | undefined) => (value === null || value === undefined ? '' : String(value));

export default function EmployeeForm({ employee, departments, teams, managers, roles, suggestedCode, prefill = null }: Props) {
  const editing = employee !== null;
  /* A person being edited wins; a hired candidate only fills a blank form. */
  const known = employee ?? prefill;

  const form = useForm({
    name: text(known?.name),
    email: text(known?.email),
    phone: text(known?.phone),
    employee_code: '',
    designation: text(known?.designation),
    department_id: text(known?.department_id),
    team_id: text(employee?.team_id),
    manager_id: text(employee?.manager_id),
    joining_date: employee ? text(employee.joining_date) : today(),
    notes: text(known?.notes),
    role_id: '',
    send_invite: true,
  });
  const { data, setData, errors, processing } = form;

  const departmentTeams = teams.filter((team) => text(team.department_id) === data.department_id);
  const department = departments.find((item) => text(item.id) === data.department_id);
  const team = departmentTeams.find((item) => text(item.id) === data.team_id);
  const manager = managers.find((item) => text(item.id) === data.manager_id);
  const role = roles.find((item) => text(item.id) === data.role_id);

  const back = editing
    ? { href: `/company/people/employees/${employee.id}`, label: employee.name ?? 'Employee' }
    : { href: '/company/people/employees', label: 'Employees' };

  const submit = (event: React.FormEvent) => {
    event.preventDefault();

    form.transform((values) => ({
      ...values,
      employee_code: values.employee_code.trim() || null,
      phone: values.phone.trim() || null,
      team_id: values.team_id || null,
      manager_id: values.manager_id || null,
      role_id: values.role_id || null,
    }));

    if (editing) {
      form.put(`/company/people/employees/${employee.id}`);
    } else {
      form.post('/company/people/employees');
    }
  };

  const problems = Object.keys(errors).length;

  return (
    <PeopleShell title={editing ? 'Edit employee' : 'Add employee'}>
      <CrmPageHead
        back={back}
        eyebrow="People"
        title={editing ? 'Edit employee' : 'Add employee'}
        description={editing ? 'Changes are saved to their record straight away.' : 'Their record, their place in the company and their way in.'}
      />

      <form onSubmit={submit} noValidate>
        <div className="grid grid-cols-1 items-start gap-3.5 lg:grid-cols-[minmax(0,1fr)_340px]">
          <div className="min-w-0 space-y-3.5">
            <CrmSection title="Who they are" description="Their name and how to reach them" icon={UserRound} hue="#235496">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <CrmFormField label="Full name" required error={errors.name} className="sm:col-span-2">
                  <CrmInput value={data.name} onChange={(e) => setData('name', e.target.value)} invalid={Boolean(errors.name)} placeholder="e.g. Aryan Sharma" autoComplete="off" autoFocus={! editing} />
                </CrmFormField>
                <CrmFormField label="Work email" required={! editing} error={errors.email} hint={editing ? 'The address they sign in with. It is not changed here.' : 'They sign in with this address.'}>
                  <CrmInput type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} invalid={Boolean(errors.email)} placeholder="name@oralcares.in" autoComplete="off" disabled={editing} />
                </CrmFormField>
                <CrmFormField label="Mobile number" error={errors.phone}>
                  <CrmInput type="tel" inputMode="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} invalid={Boolean(errors.phone)} placeholder="+91 98765 43210" autoComplete="off" />
                </CrmFormField>
              </div>
            </CrmSection>

            <CrmSection title="Their job" description="Where they sit and who they report to" icon={Briefcase} hue="#235496">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <CrmFormField label="Designation" required error={errors.designation}>
                  <CrmInput value={data.designation} onChange={(e) => setData('designation', e.target.value)} invalid={Boolean(errors.designation)} placeholder="e.g. Sales Executive" />
                </CrmFormField>
                <CrmFormField label="Joining date" required error={errors.joining_date}>
                  <CrmDatePicker value={data.joining_date} onChange={(e) => setData('joining_date', e.target.value)} invalid={Boolean(errors.joining_date)} required />
                </CrmFormField>
                <CrmFormField label="Department" required error={errors.department_id}>
                  <CrmSelect
                    value={data.department_id}
                    onValueChange={(value) => setData((current) => ({ ...current, department_id: value, team_id: '' }))}
                    invalid={Boolean(errors.department_id)}
                    placeholder="Choose a department"
                  >
                    {departments.map((item) => (
                      <option key={item.id} value={item.id}>{item.name}</option>
                    ))}
                  </CrmSelect>
                </CrmFormField>
                <CrmFormField label="Team" error={errors.team_id} hint={data.department_id && departmentTeams.length === 0 ? 'This department has no teams yet.' : undefined}>
                  <CrmSelect value={data.team_id} onValueChange={(value) => setData('team_id', value)} disabled={departmentTeams.length === 0} placeholder={data.department_id ? 'No team' : 'Choose a department first'}>
                    {departmentTeams.map((item) => (
                      <option key={item.id} value={item.id}>{item.name}</option>
                    ))}
                  </CrmSelect>
                </CrmFormField>
                <CrmFormField label="Reports to" error={errors.manager_id}>
                  <CrmSelect value={data.manager_id} onValueChange={(value) => setData('manager_id', value)} placeholder="Nobody">
                    {managers.map((item) => (
                      <option key={item.id} value={item.id}>{item.designation ? `${item.name} · ${item.designation}` : item.name}</option>
                    ))}
                  </CrmSelect>
                </CrmFormField>
                <CrmFormField label="Employee code" error={errors.employee_code} hint={editing ? 'A code stays with the person.' : `Left empty, they get ${suggestedCode}.`}>
                  <CrmInput
                    value={editing ? employee.employee_code : data.employee_code}
                    onChange={(e) => setData('employee_code', e.target.value)}
                    invalid={Boolean(errors.employee_code)}
                    placeholder={suggestedCode}
                    disabled={editing}
                    className="font-mono"
                  />
                </CrmFormField>
              </div>
            </CrmSection>

            {! editing && (
              <CrmSection title="Access" description="What they can open, and how they get in" icon={KeyRound} hue="#1F9D66">
                {roles.length > 0 && (
                  <div className="space-y-3">
                    <CrmFormField label="Role" error={errors.role_id} hint="A role decides which parts of the portal they can open.">
                      <CrmSelect value={data.role_id} onValueChange={(value) => setData('role_id', value)} placeholder="Choose a role">
                        {roles.map((item) => (
                          <option key={item.id} value={item.id}>{item.name}</option>
                        ))}
                      </CrmSelect>
                    </CrmFormField>
                    {role && <RolePreview role={role} />}
                    {! data.role_id && <CrmNotice tone="warn" title="Without a role they only see their calendar, attendance and leave">You can also give one later from their page.</CrmNotice>}
                  </div>
                )}

                <label className="mt-3 flex cursor-pointer items-start gap-3 rounded-[18px] p-3.5" style={washStyle('#1F9D66', data.send_invite ? 14 : 6)}>
                  <input type="checkbox" checked={data.send_invite} onChange={(e) => setData('send_invite', e.target.checked)} className="peer sr-only" />
                  <span aria-hidden="true" className="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-[8px] border-2 border-ovs-crm-border bg-white text-transparent peer-checked:border-[#1F9D66] peer-checked:bg-[#1F9D66] peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-[#1F9D66]/25">
                    <Check className="h-4 w-4" />
                  </span>
                  <span className="min-w-0">
                    <span className="block text-[13.5px] font-semibold text-ovs-crm-text-primary">Email them a link to set their password</span>
                    <span className="mt-0.5 block text-[12px] leading-[17px] text-ovs-crm-text-secondary">The link works once, for 3 days. Untick to add them now and invite them later.</span>
                  </span>
                </label>
              </CrmSection>
            )}

            <CrmSection title="Notes" description="Seen only by people who manage staff" icon={StickyNote} hue="#E8912D">
              <CrmFormField label="Notes" error={errors.notes}>
                <CrmTextarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} invalid={Boolean(errors.notes)} rows={2} />
              </CrmFormField>
            </CrmSection>
          </div>

          <aside className="min-w-0 space-y-3 lg:sticky lg:top-24">
            {/* A preview beside the form. Stacked under it, it only repeats what was just typed. */}
            <CrmCard plain className="!p-3 max-lg:!hidden">
              <div className="crm-hero flex flex-col items-center rounded-[22px] p-5 text-center">
                <CrmAvatar name={data.name || 'New employee'} size="xl" ring />
                <p className="mt-3 w-full break-words text-[24px] font-light leading-[1.15] tracking-[-0.03em]">{data.name || 'New employee'}</p>
                <p className="mt-1 text-[12.5px] font-semibold">{data.designation || 'Designation not set'}</p>
              </div>
              <CrmFacts
                className="mt-3 !grid-cols-2"
                items={[
                  { label: 'Department', value: department?.name ?? '—' },
                  { label: 'Team', value: team?.name ?? '—' },
                  { label: 'Reports to', value: manager?.name ?? 'Nobody' },
                  { label: 'Joins', value: employeeDate(data.joining_date) },
                  ...(editing ? [] : [{ label: 'Role', value: role?.name ?? 'None yet' }, { label: 'Invitation', value: data.send_invite ? 'Sent on saving' : 'Not now' }]),
                ]}
              />
            </CrmCard>
          </aside>
        </div>

        <CrmActionBar note={problems > 0 ? <span className="font-semibold text-[#D6364B]">{problems === 1 ? 'One field needs attention — it is marked above.' : `${problems} fields need attention — they are marked above.`}</span> : undefined}>
          <CrmButton href={back.href}>Cancel</CrmButton>
          <CrmButton tone="primary" type="submit" loading={processing}>
            {editing ? 'Save changes' : 'Add employee'}
          </CrmButton>
        </CrmActionBar>
      </form>
    </PeopleShell>
  );
}
