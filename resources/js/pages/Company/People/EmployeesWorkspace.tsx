import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Building2, Mail, Plus, UserCheck, UserPlus, Users } from 'lucide-react';
import { PeopleShell } from './components/PeopleShell';
import {
  CrmAvatar,
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFilterBar,
  CrmPageHead,
  CrmPageStat,
  CrmStatusPill,
} from '@/pages/Company/design';
import { employeeDate, employmentStatus } from './employeeStatus';

interface Employee {
  id: number;
  employee_code: string;
  designation: string | null;
  employment_status: string;
  joining_date: string | null;
  user?: { id: number; name: string; email: string } | null;
  department?: { id: number; name: string } | null;
  team?: { id: number; name: string } | null;
}

interface Props {
  employees: Employee[];
  departments?: Array<{ id: number; name: string }>;
  kpi?: {
    total_employees: number;
    active_employees: number;
    waiting_employees?: number;
  };
  filters?: { search?: string; employment_status?: string; department_id?: string };
  can?: { manage?: boolean };
}

const STATUS_FILTERS = [
  { key: 'all', label: 'Everyone' },
  { key: 'active', label: 'Active' },
  { key: 'invited', label: 'Invited' },
  { key: 'pending_invitation', label: 'Not invited' },
  { key: 'suspended', label: 'Suspended' },
  { key: 'resigned', label: 'Resigned' },
];

export default function EmployeesWorkspace({ employees = [], departments = [], kpi, filters = {}, can }: Props) {
  const [search, setSearch] = useState(filters.search || '');
  const filtered = Boolean(filters.search || filters.employment_status || filters.department_id);

  const apply = (changes: Record<string, string | undefined>) => {
    const next: Record<string, string> = {};

    for (const [key, value] of Object.entries({ ...filters, ...changes })) {
      if (value && value !== 'all') next[key] = String(value);
    }

    router.get('/company/people/employees', next, { preserveState: true, preserveScroll: true, replace: true });
  };

  const searchTimer = React.useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  const onSearchChange = (value: string) => {
    setSearch(value);
    clearTimeout(searchTimer.current);
    searchTimer.current = setTimeout(() => apply({ search: value }), 300);
  };

  React.useEffect(() => () => clearTimeout(searchTimer.current), []);

  return (
    <PeopleShell title="Employees">
      <CrmPageHead
        eyebrow="People"
        title="Employees"
        description="Everybody who works for the company. Open a person to see or change their record."
        actions={
          can?.manage ? (
            <CrmButton tone="primary" icon={Plus} href="/company/people/employees/create">
              Add employee
            </CrmButton>
          ) : undefined
        }
        stats={
          <>
            <CrmPageStat icon={Users} value={kpi?.total_employees ?? employees.length} caption="People on record" />
            <CrmPageStat icon={UserCheck} value={kpi?.active_employees ?? 0} caption="Active" hue="#1F9D66" />
            <CrmPageStat icon={UserPlus} value={kpi?.waiting_employees ?? 0} caption="Waiting to join" hue="#E8912D" />
          </>
        }
      />

      <CrmFilterBar
        className="mb-3.5"
        searchValue={search}
        onSearchChange={onSearchChange}
        searchPlaceholder="Name, email or code"
        segments={STATUS_FILTERS}
        segmentValue={filters.employment_status || 'all'}
        onSegmentChange={(key) => apply({ employment_status: key })}
        filters={[
          {
            key: 'department_id',
            label: 'Department',
            value: filters.department_id ? String(filters.department_id) : 'all',
            options: [{ value: 'all', label: 'All departments' }, ...departments.map((item) => ({ value: String(item.id), label: item.name }))],
          },
        ]}
        onFilterChange={(key, value) => apply({ [key]: value })}
        onClearAll={() => {
          setSearch('');
          router.get('/company/people/employees', {}, { preserveState: true, preserveScroll: true, replace: true });
        }}
        resultCount={employees.length}
        resultNoun="employee"
      />

      {employees.length === 0 ? (
        <CrmCard plain className="!p-3">
          <CrmEmpty
            icon={Users}
            title={filtered ? 'Nobody matches' : 'Nobody here yet'}
            description={filtered ? 'Try another name, status or department.' : 'Add the first member of staff to give them a way in.'}
            action={! filtered && can?.manage ? <CrmButton tone="primary" icon={Plus} href="/company/people/employees/create">Add employee</CrmButton> : undefined}
          />
        </CrmCard>
      ) : (
        <ul className="grid auto-rows-fr grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
          {employees.map((employee) => {
            const status = employmentStatus(employee.employment_status);
            const name = employee.user?.name || 'Unnamed employee';

            return (
              <li key={employee.id} className="flex min-w-0">
                <Link
                  href={`/company/people/employees/${employee.id}`}
                  className="crm-lift flex w-full min-w-0 flex-col gap-3 rounded-[24px] bg-white p-4 shadow-ovs-crmPanel focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ovs-crm-ink/20"
                >
                  <span className="flex items-start gap-3">
                    <CrmAvatar name={name} size="lg" />
                    <span className="min-w-0 flex-1">
                      <span className="block truncate text-[15px] font-semibold text-ovs-crm-text-primary">{name}</span>
                      <span className="block truncate text-[12.5px] text-ovs-crm-text-secondary">{employee.designation || 'No designation'}</span>
                    </span>
                    <CrmStatusPill tone={status.tone}>{status.label}</CrmStatusPill>
                  </span>

                  <span className="flex items-center gap-2 text-[12px] text-ovs-crm-text-secondary">
                    <Building2 className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span className="truncate">{[employee.department?.name, employee.team?.name].filter(Boolean).join(' · ') || 'No department'}</span>
                  </span>
                  <span className="flex items-center gap-2 text-[12px] text-ovs-crm-text-secondary">
                    <Mail className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span className="truncate">{employee.user?.email ?? 'No email'}</span>
                  </span>

                  <span className="mt-auto flex items-center justify-between gap-2 border-t border-ovs-crm-border-soft pt-2.5 text-[11.5px] tabular-nums text-ovs-crm-text-muted">
                    <span className="truncate font-mono">{employee.employee_code}</span>
                    <span className="shrink-0">Joined {employeeDate(employee.joining_date)}</span>
                  </span>
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </PeopleShell>
  );
}
