import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Building, Pencil, Plus, Repeat } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmPageHead,
  CrmSelect,
  CrmStatusPill,
  CrmTextarea,
  humanize,
  inr,
} from '@/pages/Company/design';
import { FinanceShell } from './components/FinanceShell';
import { FieldError } from '@/pages/Company/People/components/RecordSections';
import { employeeDate } from '@/pages/Company/People/employeeStatus';

interface Vendor {
  id: number;
  name: string;
  contact_name: string | null;
  email: string | null;
  phone: string | null;
  gstin: string | null;
  notes: string | null;
  is_active: boolean;
  spent: number;
}

interface Bill {
  id: number;
  description: string;
  category: string;
  amount: number;
  tax_amount: number;
  vendor_id: number | null;
  frequency: string;
  next_due_on: string;
  vendor: string | null;
  is_active: boolean;
}

interface Props {
  vendors: Vendor[];
  recurring: Bill[];
  can: { manage: boolean };
}

const CATEGORIES = ['software', 'infrastructure', 'marketing', 'office', 'travel', 'miscellaneous'];

const blankVendor = { name: '', contact_name: '', email: '', phone: '', gstin: '', notes: '', is_active: true };

const blankBill = { vendor_id: '', description: '', category: 'software', amount: '', tax_amount: '', frequency: 'monthly', next_due_on: '' };

export default function Vendors({ vendors, recurring, can }: Props) {
  const [editing, setEditing] = useState<Vendor | 'new' | null>(null);
  const [editingBill, setEditingBill] = useState<Bill | 'new' | null>(null);
  const vendor = useForm(blankVendor);
  const bill = useForm(blankBill);

  const openVendor = (row: Vendor | 'new') => {
    vendor.clearErrors();
    vendor.setData(
      row === 'new'
        ? blankVendor
        : {
            name: row.name,
            contact_name: row.contact_name ?? '',
            email: row.email ?? '',
            phone: row.phone ?? '',
            gstin: row.gstin ?? '',
            notes: row.notes ?? '',
            is_active: row.is_active,
          },
    );
    setEditing(row);
  };

  const saveVendor = (event: React.FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: () => setEditing(null) };

    if (editing && editing !== 'new') {
      vendor.put(`/company/finance/vendors/${editing.id}`, options);
    } else {
      vendor.post('/company/finance/vendors', options);
    }
  };

  const openBill = (row: Bill | 'new') => {
    bill.clearErrors();
    bill.setData(
      row === 'new'
        ? blankBill
        : {
            vendor_id: row.vendor_id ? String(row.vendor_id) : '',
            description: row.description,
            category: row.category,
            amount: String(row.amount),
            tax_amount: row.tax_amount ? String(row.tax_amount) : '',
            frequency: row.frequency,
            next_due_on: row.next_due_on,
          },
    );
    setEditingBill(row);
  };

  const saveBill = (event: React.FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: () => setEditingBill(null) };

    if (editingBill && editingBill !== 'new') {
      bill.put(`/company/finance/recurring/${editingBill.id}`, options);
    } else {
      bill.post('/company/finance/recurring', options);
    }
  };

  return (
    <FinanceShell title="Vendors">
      <CrmPageHead
        eyebrow="Finance"
        title="Vendors and bills"
        description="Who you buy from, and the bills that repeat. A repeating bill is raised for approval on its date."
        actions={
          can.manage ? (
            <>
              <CrmButton tone="primary" icon={Plus} onClick={() => openVendor('new')}>
                Add vendor
              </CrmButton>
              <CrmButton icon={Repeat} onClick={() => openBill('new')}>
                Add repeating bill
              </CrmButton>
            </>
          ) : undefined
        }
      />

      <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
        <CrmCard className="p-5">
          <h2 className="mb-3 text-[15px] font-semibold text-ovs-crm-text-primary">Repeating bills</h2>
          {recurring.length === 0 ? (
            <CrmEmpty compact icon={Repeat} title="No repeating bills" description="Rent, hosting and subscriptions go here." />
          ) : (
            <ul className="space-y-2">
              {recurring.map((row) => (
                <li key={row.id} className="crm-row flex flex-wrap items-center gap-x-3 gap-y-2 rounded-[16px] px-4 py-3">
                  <span className="min-w-0 flex-1 basis-[180px]">
                    <span className="block break-words text-[13.5px] font-medium text-ovs-crm-text-primary">{row.description}</span>
                    <span className="block text-[12px] text-ovs-crm-text-secondary">
                      {[row.vendor, humanize(row.frequency), row.is_active ? `next ${employeeDate(row.next_due_on)}` : null].filter(Boolean).join(' · ')}
                    </span>
                  </span>
                  <span className="text-[13.5px] font-semibold tabular-nums text-ovs-crm-text-primary">{inr(row.amount)}</span>
                  {!row.is_active && <CrmStatusPill tone="neutral">Stopped</CrmStatusPill>}
                  {can.manage && (
                    <CrmButton size="sm" icon={Pencil} onClick={() => openBill(row)}>
                      Edit
                    </CrmButton>
                  )}
                  {can.manage && (
                    <CrmButton size="sm" onClick={() => router.post(`/company/finance/recurring/${row.id}/toggle`, {}, { preserveScroll: true })}>
                      {row.is_active ? 'Stop' : 'Resume'}
                    </CrmButton>
                  )}
                </li>
              ))}
            </ul>
          )}
        </CrmCard>

        <CrmCard className="p-5">
          <h2 className="mb-3 text-[15px] font-semibold text-ovs-crm-text-primary">Vendors</h2>
          {vendors.length === 0 ? (
            <CrmEmpty compact icon={Building} title="No vendors yet" />
          ) : (
            <ul className="space-y-2">
              {vendors.map((row) => (
                <li key={row.id} className="crm-row flex flex-wrap items-center gap-x-3 gap-y-2 rounded-[16px] px-4 py-3">
                  <span className="min-w-0 flex-1 basis-[180px]">
                    <span className="block break-words text-[13.5px] font-medium text-ovs-crm-text-primary">{row.name}</span>
                    <span className="block break-words text-[12px] text-ovs-crm-text-secondary">
                      {[row.contact_name, row.phone, row.email, row.gstin].filter(Boolean).join(' · ') || 'No contact details'}
                    </span>
                  </span>
                  <span className="text-[13px] tabular-nums text-ovs-crm-text-secondary">{inr(row.spent)} spent</span>
                  {!row.is_active && <CrmStatusPill tone="neutral">Inactive</CrmStatusPill>}
                  {can.manage && (
                    <CrmButton size="sm" icon={Pencil} onClick={() => openVendor(row)}>
                      Edit
                    </CrmButton>
                  )}
                </li>
              ))}
            </ul>
          )}
        </CrmCard>
      </div>

      <CrmModal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title={editing === 'new' ? 'Add vendor' : 'Edit vendor'}
        footer={
          <>
            <CrmButton onClick={() => setEditing(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="vendor-form" disabled={vendor.processing}>
              Save
            </CrmButton>
          </>
        }
      >
        <form id="vendor-form" onSubmit={saveVendor} className="flex flex-col gap-3.5">
          <CrmFormField label="Name" required>
            <CrmInput required value={vendor.data.name} onChange={(e) => vendor.setData('name', e.target.value)} />
            <FieldError message={vendor.errors.name} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Contact person">
              <CrmInput value={vendor.data.contact_name} onChange={(e) => vendor.setData('contact_name', e.target.value)} />
            </CrmFormField>
            <CrmFormField label="Phone">
              <CrmInput value={vendor.data.phone} onChange={(e) => vendor.setData('phone', e.target.value)} />
            </CrmFormField>
            <CrmFormField label="Email">
              <CrmInput type="email" value={vendor.data.email} onChange={(e) => vendor.setData('email', e.target.value)} />
              <FieldError message={vendor.errors.email} />
            </CrmFormField>
            <CrmFormField label="GSTIN">
              <CrmInput maxLength={15} value={vendor.data.gstin} onChange={(e) => vendor.setData('gstin', e.target.value.toUpperCase())} />
              <FieldError message={vendor.errors.gstin} />
            </CrmFormField>
          </div>
          <CrmFormField label="Note">
            <CrmTextarea rows={2} value={vendor.data.notes} onChange={(e) => vendor.setData('notes', e.target.value)} />
          </CrmFormField>
          {editing !== 'new' && (
            <label className="flex items-center gap-2 text-[13px] text-ovs-crm-text-primary">
              <input type="checkbox" checked={vendor.data.is_active} onChange={(e) => vendor.setData('is_active', e.target.checked)} />
              Still buying from them
            </label>
          )}
        </form>
      </CrmModal>

      <CrmModal
        open={editingBill !== null}
        onClose={() => setEditingBill(null)}
        title={editingBill === 'new' ? 'Add a repeating bill' : 'Edit repeating bill'}
        footer={
          <>
            <CrmButton onClick={() => setEditingBill(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="bill-form" disabled={bill.processing}>
              Save
            </CrmButton>
          </>
        }
      >
        <form id="bill-form" onSubmit={saveBill} className="flex flex-col gap-3.5">
          <CrmFormField label="What for" required>
            <CrmInput required value={bill.data.description} onChange={(e) => bill.setData('description', e.target.value)} />
            <FieldError message={bill.errors.description} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Vendor">
              <CrmSelect value={bill.data.vendor_id} onChange={(e) => bill.setData('vendor_id', e.target.value)}>
                <option value="">None</option>
                {vendors
                  .filter((row) => row.is_active || String(row.id) === bill.data.vendor_id)
                  .map((row) => (
                    <option key={row.id} value={row.id}>
                      {row.name}
                    </option>
                  ))}
              </CrmSelect>
            </CrmFormField>
            <CrmFormField label="Category" required>
              <CrmSelect value={bill.data.category} onChange={(e) => bill.setData('category', e.target.value)}>
                {CATEGORIES.map((category) => (
                  <option key={category} value={category}>
                    {humanize(category)}
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>
            <CrmFormField label="Amount (with tax)" required>
              <CrmInput type="number" min={1} step="0.01" required value={bill.data.amount} onChange={(e) => bill.setData('amount', e.target.value)} />
              <FieldError message={bill.errors.amount} />
            </CrmFormField>
            <CrmFormField label="GST inside it">
              <CrmInput type="number" min={0} step="0.01" value={bill.data.tax_amount} onChange={(e) => bill.setData('tax_amount', e.target.value)} />
              <FieldError message={bill.errors.tax_amount} />
            </CrmFormField>
            <CrmFormField label="Repeats" required>
              <CrmSelect value={bill.data.frequency} onChange={(e) => bill.setData('frequency', e.target.value)}>
                <option value="monthly">Every month</option>
                <option value="quarterly">Every 3 months</option>
                <option value="yearly">Every year</option>
              </CrmSelect>
            </CrmFormField>
            <CrmFormField label="Next date" required>
              <CrmInput type="date" required value={bill.data.next_due_on} onChange={(e) => bill.setData('next_due_on', e.target.value)} />
              <FieldError message={bill.errors.next_due_on} />
            </CrmFormField>
          </div>
        </form>
      </CrmModal>
    </FinanceShell>
  );
}
