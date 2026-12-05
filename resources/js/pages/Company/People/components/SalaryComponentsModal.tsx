import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { CrmActionBar, CrmButton, CrmFormField, CrmInput, CrmModal, CrmSelect, CrmStatusPill } from '@/pages/Company/design';

export interface SalaryComponent {
  id: number;
  name: string;
  type: 'earning' | 'deduction';
  calculation_type: 'fixed' | 'percentage_of_base';
  is_active: boolean;
}

const EMPTY = { name: '', type: 'earning', calculation_type: 'fixed' };

/** The allowances and deductions a salary can be made of. */
export function SalaryComponentsModal({ open, onClose, components }: { open: boolean; onClose: () => void; components: SalaryComponent[] }) {
  const [form, setForm] = useState(EMPTY);
  const { errors } = usePage().props as unknown as { errors: Record<string, string> };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    router.post('/company/people/salary-components', form, { preserveScroll: true, preserveState: true, onSuccess: () => setForm(EMPTY) });
  };

  return (
    <CrmModal open={open} onClose={onClose} title="Salary components" description="Allowances and deductions you can add to a person’s salary.">
      <div className="space-y-4">
        {components.length === 0 ? (
          <p className="text-[12.5px] text-ovs-crm-text-muted">None yet. Add the first one below, for example House rent allowance.</p>
        ) : (
          <ul className="space-y-1.5">
            {components.map((component) => (
              <li key={component.id} className="crm-row grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 rounded-[16px] px-3 py-2">
                <span className="min-w-0">
                  <span className="block break-words text-[13px] font-semibold text-ovs-crm-text-primary">{component.name}</span>
                  <span className="mt-1 flex flex-wrap items-center gap-1.5">
                    <CrmStatusPill tone={!component.is_active ? 'neutral' : component.type === 'earning' ? 'good' : 'warn'}>
                      {!component.is_active ? 'Off' : component.type === 'earning' ? 'Earning' : 'Deduction'}
                    </CrmStatusPill>
                    <span className="text-[11.5px] text-ovs-crm-text-muted">
                      {component.calculation_type === 'percentage_of_base' ? '% of base' : 'fixed amount'}
                    </span>
                  </span>
                </span>
                <CrmButton
                  size="sm"
                  className="w-[104px] justify-center whitespace-nowrap"
                  onClick={() =>
                    router.patch(`/company/people/salary-components/${component.id}`, { is_active: !component.is_active }, { preserveScroll: true, preserveState: true })
                  }
                >
                  {component.is_active ? 'Switch off' : 'Switch on'}
                </CrmButton>
              </li>
            ))}
          </ul>
        )}

        <form onSubmit={submit} className="flex flex-col gap-3 border-t border-ovs-crm-border pt-4">
          <CrmFormField label="Name" required error={errors.name}>
            <CrmInput required maxLength={100} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="It">
              <CrmSelect value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })}>
                <option value="earning">Adds to pay</option>
                <option value="deduction">Is taken from pay</option>
              </CrmSelect>
            </CrmFormField>
            <CrmFormField label="Worked out as">
              <CrmSelect value={form.calculation_type} onChange={(e) => setForm({ ...form, calculation_type: e.target.value })}>
                <option value="fixed">A fixed amount</option>
                <option value="percentage_of_base">A percentage of base salary</option>
              </CrmSelect>
            </CrmFormField>
          </div>
          <CrmActionBar inPopup>
            <CrmButton tone="primary" type="submit">
              Add component
            </CrmButton>
          </CrmActionBar>
        </form>
      </div>
    </CrmModal>
  );
}
