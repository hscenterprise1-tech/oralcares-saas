import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Laptop, Package, Pencil, Plus, UserCheck, Wrench } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmDataState,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmPageHead,
  CrmPageStat,
  CrmSelect,
  CrmStatusPill,
  CrmTabs,
  humanize,
  inr,
  useCrmConfirm,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';
import { FieldError } from './components/RecordSections';
import { employeeDate } from './employeeStatus';

interface Asset {
  id: number;
  code: string;
  name: string;
  category: string;
  serial_number: string | null;
  purchased_on: string | null;
  cost: number | null;
  status: 'available' | 'assigned' | 'repair' | 'retired';
  holder: string | null;
  assigned_on: string | null;
  notes: string | null;
  history: Array<{ action: string; who: string | null; at: string | null }>;
}

interface Props {
  assets: Asset[];
  employees: Array<{ id: number; name: string }>;
  categories: string[];
  can: { manage: boolean };
}

type Filter = 'all' | Asset['status'];

const TONE = { available: 'good', assigned: 'info', repair: 'warn', retired: 'neutral' } as const;

const blank = { name: '', category: 'laptop', serial_number: '', purchased_on: '', cost: '', notes: '' };

export default function Assets({ assets, employees, categories, can }: Props) {
  const [filter, setFilter] = useState<Filter>('all');
  const [editing, setEditing] = useState<Asset | 'new' | null>(null);
  const [handing, setHanding] = useState<Asset | null>(null);
  const [holder, setHolder] = useState('');
  const { confirm, dialog } = useCrmConfirm();
  const form = useForm(blank);

  const count = (status: Asset['status']) => assets.filter((asset) => asset.status === status).length;
  const rows = filter === 'all' ? assets : assets.filter((asset) => asset.status === filter);
  const value = assets.filter((asset) => asset.status !== 'retired').reduce((total, asset) => total + (asset.cost ?? 0), 0);

  const open = (asset: Asset | 'new') => {
    form.clearErrors();
    form.setData(
      asset === 'new'
        ? blank
        : {
            name: asset.name,
            category: asset.category,
            serial_number: asset.serial_number ?? '',
            purchased_on: asset.purchased_on ?? '',
            cost: asset.cost === null ? '' : String(asset.cost),
            notes: asset.notes ?? '',
          },
    );
    setEditing(asset);
  };

  const save = (event: React.FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: () => setEditing(null) };

    if (editing && editing !== 'new') {
      form.put(`/company/people/assets/${editing.id}`, options);
    } else {
      form.post('/company/people/assets', options);
    }
  };

  const hand = (event: React.FormEvent) => {
    event.preventDefault();
    router.post(
      `/company/people/assets/${handing!.id}/assign`,
      { employee_id: Number(holder) },
      { preserveScroll: true, preserveState: true, onSuccess: () => setHanding(null) },
    );
  };

  const setStatus = (asset: Asset, status: 'available' | 'repair' | 'retired') =>
    router.post(`/company/people/assets/${asset.id}/status`, { status }, { preserveScroll: true, preserveState: true });

  const retire = (asset: Asset) =>
    confirm({
      title: 'Retire this asset?',
      description: `${asset.name} will no longer be handed out.`,
      confirmLabel: 'Retire',
      destructive: true,
      onConfirm: () => setStatus(asset, 'retired'),
    });

  return (
    <PeopleShell title="Assets">
      <CrmPageHead
        eyebrow="People"
        title="Assets"
        stats={
          <>
            <CrmPageStat icon={Package} value={assets.length} caption={value > 0 ? `Items · ${inr(value)}` : 'Items'} />
            <CrmPageStat icon={UserCheck} value={count('assigned')} caption="With staff" />
            <CrmPageStat icon={Laptop} value={count('available')} caption="Free to hand out" />
            <CrmPageStat icon={Wrench} value={count('repair')} caption="In repair" />
          </>
        }
        actions={
          can.manage ? (
            <CrmButton tone="primary" icon={Plus} onClick={() => open('new')}>
              Add asset
            </CrmButton>
          ) : undefined
        }
      />

      <CrmTabs<Filter>
        className="mb-3"
        value={filter}
        onChange={setFilter}
        tabs={[
          { key: 'all', label: 'All', count: assets.length },
          { key: 'assigned', label: 'With staff', count: count('assigned') },
          { key: 'available', label: 'Available', count: count('available') },
          { key: 'repair', label: 'Repair', count: count('repair') },
          { key: 'retired', label: 'Retired', count: count('retired') },
        ]}
      />

      {rows.length === 0 ? (
        <CrmDataState kind="empty" icon={Laptop} title="No assets here" description="Laptops, phones, SIMs and licences the company owns, and who has each one." />
      ) : (
        <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
          {rows.map((asset) => (
            <CrmCard key={asset.id} className="flex flex-col p-5">
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="break-words text-[15px] font-semibold text-ovs-crm-text-primary">{asset.name}</p>
                  <p className="text-[12px] text-ovs-crm-text-secondary">
                    {asset.code} · {humanize(asset.category)}
                    {asset.serial_number && ` · ${asset.serial_number}`}
                  </p>
                </div>
                <CrmStatusPill tone={TONE[asset.status]}>{humanize(asset.status)}</CrmStatusPill>
              </div>

              <p className="mt-3 text-[13px] text-ovs-crm-text-primary">
                {asset.holder ? `With ${asset.holder} since ${employeeDate(asset.assigned_on)}` : 'Not with anyone'}
              </p>
              {asset.history.length > 0 && (
                <ul className="mt-2 space-y-0.5 text-[12px] text-ovs-crm-text-muted">
                  {asset.history.slice(0, 3).map((event, index) => (
                    <li key={index}>
                      {employeeDate(event.at)} · {humanize(event.action)}
                      {event.who && ` · ${event.who}`}
                    </li>
                  ))}
                </ul>
              )}

              {can.manage && asset.status !== 'retired' && (
                <div className="mt-auto flex flex-wrap gap-2 pt-4">
                  <CrmButton size="sm" icon={Pencil} onClick={() => open(asset)}>
                    Edit
                  </CrmButton>
                  {asset.status === 'available' && (
                    <CrmButton
                      size="sm"
                      tone="primary"
                      onClick={() => {
                        setHolder('');
                        setHanding(asset);
                      }}
                    >
                      Hand out
                    </CrmButton>
                  )}
                  {asset.status === 'assigned' && (
                    <CrmButton size="sm" onClick={() => setStatus(asset, 'available')}>
                      Take back
                    </CrmButton>
                  )}
                  {asset.status === 'repair' ? (
                    <CrmButton size="sm" onClick={() => setStatus(asset, 'available')}>
                      Back from repair
                    </CrmButton>
                  ) : (
                    <CrmButton size="sm" onClick={() => setStatus(asset, 'repair')}>
                      Send to repair
                    </CrmButton>
                  )}
                  <CrmButton size="sm" onClick={() => retire(asset)}>
                    Retire
                  </CrmButton>
                </div>
              )}
            </CrmCard>
          ))}
        </div>
      )}

      <CrmModal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title={editing === 'new' ? 'Add an asset' : 'Edit asset'}
        footer={
          <>
            <CrmButton onClick={() => setEditing(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="new-asset" disabled={form.processing}>
              {editing === 'new' ? 'Add asset' : 'Save'}
            </CrmButton>
          </>
        }
      >
        <form id="new-asset" onSubmit={save} className="flex flex-col gap-3.5">
          <CrmFormField label="Name" required>
            <CrmInput required placeholder="Dell Latitude 5440" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            <FieldError message={form.errors.name} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Kind" required>
              <CrmSelect value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                {categories.map((category) => (
                  <option key={category} value={category}>
                    {humanize(category)}
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>
            <CrmFormField label="Serial number">
              <CrmInput value={form.data.serial_number} onChange={(e) => form.setData('serial_number', e.target.value)} />
            </CrmFormField>
            <CrmFormField label="Bought on">
              <CrmInput type="date" value={form.data.purchased_on} onChange={(e) => form.setData('purchased_on', e.target.value)} />
            </CrmFormField>
            <CrmFormField label="Cost">
              <CrmInput type="number" min={0} step="0.01" value={form.data.cost} onChange={(e) => form.setData('cost', e.target.value)} />
              <FieldError message={form.errors.cost} />
            </CrmFormField>
          </div>
        </form>
      </CrmModal>

      <CrmModal
        open={handing !== null}
        onClose={() => setHanding(null)}
        title={`Hand out ${handing?.name ?? ''}`}
        footer={
          <>
            <CrmButton onClick={() => setHanding(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="hand-asset">
              Hand out
            </CrmButton>
          </>
        }
      >
        <form id="hand-asset" onSubmit={hand}>
          <CrmFormField label="To" required>
            <CrmSelect required value={holder} onChange={(e) => setHolder(e.target.value)}>
              <option value="">Choose a person…</option>
              {employees.map((employee) => (
                <option key={employee.id} value={employee.id}>
                  {employee.name}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
        </form>
      </CrmModal>

      {dialog}
    </PeopleShell>
  );
}
