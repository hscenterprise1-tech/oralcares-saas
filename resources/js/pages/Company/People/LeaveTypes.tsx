import React from 'react';
import { Head, router } from '@inertiajs/react';
import { Plus, Tags } from 'lucide-react';
import {
  CrmPageHead,
  CrmCard,
  CrmPageStat,
  CrmStatusPill,
  CrmButton,
  CrmModal,
  CrmFormField,
  CrmInput,
  CrmSelect,
  CrmDataState,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';

/**
 * People → Leave types
 *
 * Nothing is seeded. The clinic migration once carried a comment naming
 * "casual, sick, vacation, emergency, custom" — a comment, never an enum, never
 * validated, and never this company's decision. What leave is offered is
 * defined here or not at all.
 *
 * `Paid` is configuration that changes no figure anywhere today. It is the seam
 * payroll will read when somebody decides unpaid leave should affect pay.
 */

interface TypeRow {
  id: number;
  code: string;
  name: string;
  description: string | null;
  is_paid: boolean;
  days_per_year: number | null;
  requires_approval: boolean;
  allows_half_day: boolean;
  is_active: boolean;
  sort_order: number;
  colour: string | null;
  requests_count: number;
}

interface Props {
  types: TypeRow[];
  can: { manage: boolean };
}

const BLANK = {
  open: false,
  id: null as number | null,
  code: '',
  name: '',
  description: '',
  is_paid: '1',
  days_per_year: '',
  requires_approval: '1',
  allows_half_day: '1',
  is_active: '1',
  sort_order: '0',
  colour: '#7C6FE0',
};

export default function LeaveTypes({ types, can }: Props) {
  const [form, setForm] = React.useState(BLANK);

  const openCreate = () => setForm({ ...BLANK, open: true });

  const openEdit = (type: TypeRow) =>
    setForm({
      open: true,
      id: type.id,
      code: type.code,
      name: type.name,
      description: type.description ?? '',
      is_paid: type.is_paid ? '1' : '0',
      days_per_year: type.days_per_year === null ? '' : String(type.days_per_year),
      requires_approval: type.requires_approval ? '1' : '0',
      allows_half_day: type.allows_half_day ? '1' : '0',
      is_active: type.is_active ? '1' : '0',
      sort_order: String(type.sort_order),
      colour: type.colour ?? '#7C6FE0',
    });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();

    const body = {
      code: form.code,
      name: form.name,
      description: form.description || null,
      is_paid: form.is_paid === '1',
      days_per_year: form.days_per_year === '' ? null : Number(form.days_per_year),
      requires_approval: form.requires_approval === '1',
      allows_half_day: form.allows_half_day === '1',
      is_active: form.is_active === '1',
      sort_order: Number(form.sort_order) || 0,
      colour: form.colour || null,
    };

    const done = { preserveScroll: true, onSuccess: () => setForm(BLANK) };

    if (form.id) {
      router.put(`/company/people/leave-types/${form.id}`, body, done);

      return;
    }

    router.post('/company/people/leave-types', body, done);
  };

  return (
    <PeopleShell title="Leave types">
      <Head title="Leave types — OralCares" />

      <CrmPageHead
        eyebrow="People · Leave"
        title="Leave types"
        back={{ href: '/company/people/leave', label: 'Leave' }}
        description="What this company offers. Nothing is assumed on your behalf."
        stats={
          <>
            <CrmPageStat icon={Tags} value={types.length} caption="Types defined" />
            <CrmPageStat icon={Tags} value={types.filter((type) => type.is_active).length} caption="Active" />
          </>
        }
        actions={
          can.manage ? (
            <CrmButton tone="primary" icon={Plus} onClick={openCreate}>
              Add leave type
            </CrmButton>
          ) : undefined
        }
      />

      {types.length === 0 ? (
        <CrmDataState
          kind="empty"
          icon={Tags}
          title="No leave types defined"
          description="Leave cannot be requested until at least one exists. Start with Casual 12, Sick 12 and Earned 15 days a year, and change them to match your policy."
          action={
            can.manage ? (
              <CrmButton tone="primary" onClick={() => router.post('/company/people/leave-types/usual', {}, { preserveScroll: true })}>
                Add the usual three
              </CrmButton>
            ) : undefined
          }
        />
      ) : (
        <div className="space-y-2">
          {types.map((type) => (
            <CrmCard key={type.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5">
              <span
                className="h-8 w-1.5 shrink-0 rounded-full"
                style={{ background: type.colour ?? '#7C6FE0' }}
                aria-hidden
              />

              <span className="min-w-[180px] flex-1">
                <span className="flex flex-wrap items-center gap-2">
                  <span className="text-[13.5px] font-medium text-ovs-crm-text-primary">{type.name}</span>
                  <span className="text-[11.5px] tabular-nums text-ovs-crm-text-muted">{type.code}</span>
                  {!type.is_active && <CrmStatusPill tone="neutral">Retired</CrmStatusPill>}
                </span>
                {type.description && (
                  <span className="mt-0.5 block text-[11.5px] text-ovs-crm-text-muted">{type.description}</span>
                )}
              </span>

              <span className="flex flex-wrap gap-1.5">
                {type.days_per_year !== null && type.days_per_year > 0 && <CrmStatusPill tone="info">{type.days_per_year} days a year</CrmStatusPill>}
                <CrmStatusPill tone={type.is_paid ? 'good' : 'neutral'}>{type.is_paid ? 'Paid' : 'Unpaid'}</CrmStatusPill>
                {type.allows_half_day && <CrmStatusPill tone="info">Half days</CrmStatusPill>}
                {type.requires_approval && <CrmStatusPill tone="warn">Needs approval</CrmStatusPill>}
              </span>

              <span className="min-w-[90px] text-right text-[12px] tabular-nums text-ovs-crm-text-secondary">
                {type.requests_count} {type.requests_count === 1 ? 'request' : 'requests'}
              </span>

              {can.manage && (
                <CrmButton size="sm" onClick={() => openEdit(type)}>
                  Edit
                </CrmButton>
              )}
            </CrmCard>
          ))}
        </div>
      )}

      <CrmModal
        open={form.open}
        onClose={() => setForm(BLANK)}
        title={form.id ? 'Edit leave type' : 'Add a leave type'}
        description="Paid or unpaid is recorded here and read by nothing yet — it is the seam payroll will use later."
        footer={
          <>
            <CrmButton onClick={() => setForm(BLANK)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="leave-type-form">
              {form.id ? 'Save' : 'Add type'}
            </CrmButton>
          </>
        }
      >
        <form id="leave-type-form" onSubmit={submit} className="flex flex-col gap-3.5">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Name" required>
              <CrmInput required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </CrmFormField>

            <CrmFormField label="Code" required hint="Short and unique.">
              <CrmInput required value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} />
            </CrmFormField>
          </div>

          <CrmFormField label="Days a year" hint="Granted to everyone automatically. Leave empty to grant by hand. Changing it does not alter days already granted this year.">
            <CrmInput type="number" min={0} step={0.5} value={form.days_per_year} onChange={(e) => setForm({ ...form, days_per_year: e.target.value })} />
          </CrmFormField>

          <CrmFormField label="Description">
            <CrmInput value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
          </CrmFormField>

          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Paid" required>
              <CrmSelect value={form.is_paid} onChange={(e) => setForm({ ...form, is_paid: e.target.value })}>
                <option value="1">Paid</option>
                <option value="0">Unpaid</option>
              </CrmSelect>
            </CrmFormField>

            <CrmFormField label="Half days" required>
              <CrmSelect value={form.allows_half_day} onChange={(e) => setForm({ ...form, allows_half_day: e.target.value })}>
                <option value="1">Allowed</option>
                <option value="0">Whole days only</option>
              </CrmSelect>
            </CrmFormField>

            <CrmFormField label="Approval" required>
              <CrmSelect value={form.requires_approval} onChange={(e) => setForm({ ...form, requires_approval: e.target.value })}>
                <option value="1">Needs approval</option>
                <option value="0">No approval needed</option>
              </CrmSelect>
            </CrmFormField>

            <CrmFormField label="Status" required>
              <CrmSelect value={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.value })}>
                <option value="1">Active</option>
                <option value="0">Retired</option>
              </CrmSelect>
            </CrmFormField>

            <CrmFormField label="Colour">
              <CrmInput type="color" value={form.colour} onChange={(e) => setForm({ ...form, colour: e.target.value })} />
            </CrmFormField>

            <CrmFormField label="Sort order" hint="Lower shows first.">
              <CrmInput
                type="number"
                min={0}
                value={form.sort_order}
                onChange={(e) => setForm({ ...form, sort_order: e.target.value })}
              />
            </CrmFormField>
          </div>
        </form>
      </CrmModal>
    </PeopleShell>
  );
}
