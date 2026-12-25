import { useState } from 'react';
import { day, requestKey } from '@/clinic/billing/BillingFrame';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { FormModal, useErrors } from './FormModal';
import { qty, type Batch, type Item, type Named, type Option } from './types';

export function ItemModal({ item, categories, url, onClose }: { item: Item | null; categories: Option[]; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [form, setForm] = useState({ name: item?.name ?? '', category: item?.category ?? '', unit: item?.unit ?? '', sku: item?.sku ?? '', brand: item?.brand ?? '', minimum_stock: item ? String(item.minimum_stock) : '' });
  const [active, setActive] = useState(item?.is_active ?? true);
  const set = (field: keyof typeof form) => (value: string) => setForm({ ...form, [field]: value });
  const data = item ? { name: form.name, category: form.category, unit: form.unit, brand: form.brand, minimum_stock: form.minimum_stock || '0', is_active: active } : form;

  return (
    <FormModal title={item ? 'Edit item' : 'Add item'} description={item ? undefined : 'After this, press "Add stock" to say how many you have.'} url={url} method={item ? 'put' : 'post'} data={data} onClose={onClose} submitLabel={item ? 'Save' : 'Add item'}>
      <Field label="Item name" htmlFor="item-name" required error={errors.name} className="sm:col-span-2">
        <Input id="item-name" value={form.name} onChange={(event) => set('name')(event.target.value)} maxLength={120} required autoFocus />
      </Field>
      <Field label="Kind" htmlFor="item-category" required error={errors.category}>
        <Select id="item-category" value={form.category} onChange={(event) => set('category')(event.target.value)} options={categories} placeholder="Choose" required />
      </Field>
      <Field label="Counted in" htmlFor="item-unit" required error={errors.unit} hint="Box, piece, ml…">
        <Input id="item-unit" value={form.unit} onChange={(event) => set('unit')(event.target.value)} maxLength={20} required />
      </Field>
      <Field label="Remind me to buy when only this many are left" htmlFor="item-min" error={errors.minimum_stock} hint="Leave empty for no reminder" className="sm:col-span-2">
        <Input id="item-min" type="number" min="0" step="0.01" inputMode="decimal" value={form.minimum_stock} onChange={(event) => set('minimum_stock')(event.target.value)} />
      </Field>
      <Field label="Brand" htmlFor="item-brand" error={errors.brand} hint="Optional" className={item ? 'sm:col-span-2' : undefined}>
        <Input id="item-brand" value={form.brand} onChange={(event) => set('brand')(event.target.value)} maxLength={80} />
      </Field>
      {!item && (
        <Field label="Code" htmlFor="item-sku" error={errors.sku} hint="Optional">
          <Input id="item-sku" value={form.sku} onChange={(event) => set('sku')(event.target.value)} maxLength={60} />
        </Field>
      )}
      {item && (
        <label className="flex items-center gap-2 text-[13px] text-cx-nav-ink sm:col-span-2">
          <input type="checkbox" checked={active} onChange={(event) => setActive(event.target.checked)} className="h-4 w-4 rounded border-cx-line" />
          We still use this item
        </label>
      )}
    </FormModal>
  );
}

export function ReceiveModal({ item, vendors, canAddSupplier, url, onClose }: { item: Item; vendors: Named[]; canAddSupplier: boolean; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stockin'));
  const [form, setForm] = useState({ quantity: '', batch_number: '', expiry_date: '', unit_cost: '', vendor_id: '', vendor_name: '', invoice_reference: '', notes: '' });
  const set = (field: keyof typeof form) => (value: string) => setForm({ ...form, [field]: value });

  return (
    <FormModal title={`Add stock: ${item.name}`} description={`You have ${qty(item.on_hand)} ${item.unit} now. Only the first box is needed.`} url={url} data={{ ...form, vendor_id: form.vendor_id || null, idempotency_key: key }} onClose={onClose} submitLabel="Add stock" size="lg">
      <Field label={`How many ${item.unit} came?`} htmlFor="in-qty" required error={errors.quantity}>
        <Input id="in-qty" type="number" min="0" step="0.01" inputMode="decimal" value={form.quantity} onChange={(event) => set('quantity')(event.target.value)} required autoFocus />
      </Field>
      <Field label="Expiry date" htmlFor="in-expiry" error={errors.expiry_date} hint="If printed on the pack">
        <Input id="in-expiry" type="date" value={form.expiry_date} onChange={(event) => set('expiry_date')(event.target.value)} />
      </Field>
      <Field label="Price of one (₹)" htmlFor="in-cost" error={errors.unit_cost}>
        <Input id="in-cost" type="number" min="0" step="0.01" inputMode="decimal" value={form.unit_cost} onChange={(event) => set('unit_cost')(event.target.value)} />
      </Field>
      <Field label="Batch number" htmlFor="in-batch" error={errors.batch_number} hint="If printed on the pack">
        <Input id="in-batch" value={form.batch_number} onChange={(event) => set('batch_number')(event.target.value)} maxLength={60} />
      </Field>
      <Field label="Bought from" htmlFor="in-vendor" error={errors.vendor_id}>
        <Select id="in-vendor" value={form.vendor_id} onChange={(event) => setForm({ ...form, vendor_id: event.target.value, vendor_name: '' })} options={vendors.map((v) => ({ value: String(v.id), label: v.name }))} placeholder="Choose supplier" />
      </Field>
      {canAddSupplier && (
        <Field label="Or type a new supplier" htmlFor="in-vendor-name" error={errors.vendor_name}>
          <Input id="in-vendor-name" value={form.vendor_name} onChange={(event) => setForm({ ...form, vendor_name: event.target.value, vendor_id: '' })} maxLength={120} />
        </Field>
      )}
      <Field label="Bill number" htmlFor="in-invoice" error={errors.invoice_reference}>
        <Input id="in-invoice" value={form.invoice_reference} onChange={(event) => set('invoice_reference')(event.target.value)} maxLength={80} />
      </Field>
      <Field label="Note" htmlFor="in-notes" error={errors.notes}>
        <Input id="in-notes" value={form.notes} onChange={(event) => set('notes')(event.target.value)} maxLength={500} />
      </Field>
    </FormModal>
  );
}

export function UseModal({ item, url, onClose }: { item: Item; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stockuse'));
  const [quantity, setQuantity] = useState('');
  const [notes, setNotes] = useState('');

  return (
    <FormModal title={`I used some: ${item.name}`} description={`You have ${qty(item.on_hand)} ${item.unit}.`} url={url} data={{ quantity, notes, idempotency_key: key }} onClose={onClose} submitLabel="Save" size="sm">
      <Field label={`How many ${item.unit} did you use?`} htmlFor="use-qty" required error={errors.quantity} className="sm:col-span-2">
        <Input id="use-qty" type="number" min="0" step="0.01" inputMode="decimal" value={quantity} onChange={(event) => setQuantity(event.target.value)} required autoFocus />
      </Field>
      <Field label="Note" htmlFor="use-notes" error={errors.notes} hint="Optional" className="sm:col-span-2">
        <Textarea id="use-notes" value={notes} onChange={(event) => setNotes(event.target.value)} maxLength={500} />
      </Field>
    </FormModal>
  );
}

export function SendModal({ item, branches, url, onClose }: { item: Item; branches: Named[]; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stocksend'));
  const [branch, setBranch] = useState(branches.length === 1 ? String(branches[0].id) : '');
  const [quantity, setQuantity] = useState('');
  const [notes, setNotes] = useState('');

  return (
    <FormModal title={`Send to branch: ${item.name}`} description={`You have ${qty(item.on_hand)} ${item.unit}. It moves to the other branch straight away.`} url={url} data={{ to_branch_id: branch, quantity, notes, idempotency_key: key }} onClose={onClose} submitLabel="Send" size="sm">
      <Field label="Send to" htmlFor="send-branch" required error={errors.to_branch_id} className="sm:col-span-2">
        <Select id="send-branch" value={branch} onChange={(event) => setBranch(event.target.value)} options={branches.map((b) => ({ value: String(b.id), label: b.name }))} placeholder="Choose branch" required />
      </Field>
      <Field label={`How many ${item.unit}?`} htmlFor="send-qty" required error={errors.quantity} className="sm:col-span-2">
        <Input id="send-qty" type="number" min="0.01" max={item.on_hand} step="0.01" inputMode="decimal" value={quantity} onChange={(event) => setQuantity(event.target.value)} required />
      </Field>
      <Field label="Note" htmlFor="send-notes" error={errors.notes} hint="Optional" className="sm:col-span-2">
        <Input id="send-notes" value={notes} onChange={(event) => setNotes(event.target.value)} maxLength={200} />
      </Field>
    </FormModal>
  );
}

export function AdjustModal({ item, batches, reasons, url, onClose }: { item: Item; batches: Batch[]; reasons: Option[]; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stockfix'));
  const [batchId, setBatchId] = useState(batches[0] ? String(batches[0].id) : '');
  const [reason, setReason] = useState('count');
  const [quantity, setQuantity] = useState('');
  const [notes, setNotes] = useState('');
  const batch = batches.find((b) => String(b.id) === batchId);
  const recount = reason === 'count';

  if (batches.length === 0) {
    return (
      <Modal open onOpenChange={(next) => !next && onClose()} title={`Fix count: ${item.name}`} size="sm" footer={<Button onClick={onClose}>Close</Button>}>
        <p className="text-[14px] text-cx-text-2">There is no stock to fix. Press "Add stock" first.</p>
      </Modal>
    );
  }

  return (
    <FormModal title={`Fix count: ${item.name}`} description="Use this when the number here does not match the shelf." url={url.replace('__ID__', batchId)} data={{ reason, quantity, notes, idempotency_key: key }} onClose={onClose} submitLabel="Save">
      {batches.length > 1 && (
        <Field label="Which pack?" htmlFor="fix-batch" required className="sm:col-span-2">
          <Select id="fix-batch" value={batchId} onChange={(event) => setBatchId(event.target.value)} options={batches.map((b) => ({ value: String(b.id), label: `${b.batch_number} · ${qty(b.quantity)} ${item.unit}${b.expiry_date ? ` · expires ${day(b.expiry_date)}` : ''}${b.expired ? ' (expired)' : ''}` }))} required />
        </Field>
      )}
      <Field label="What happened?" htmlFor="fix-reason" required error={errors.reason}>
        <Select id="fix-reason" value={reason} onChange={(event) => setReason(event.target.value)} options={reasons} required />
      </Field>
      <Field label={recount ? `How many ${item.unit} are there really?` : `How many ${item.unit} to remove?`} htmlFor="fix-qty" required error={errors.quantity} hint={recount && batch ? `It says ${qty(batch.quantity)} now` : undefined}>
        <Input id="fix-qty" type="number" min="0" step="0.01" inputMode="decimal" value={quantity} onChange={(event) => setQuantity(event.target.value)} required autoFocus />
      </Field>
      <Field label="Note" htmlFor="fix-notes" error={errors.notes} hint={reason === 'other' ? 'Please say what happened' : 'Optional'} className="sm:col-span-2">
        <Textarea id="fix-notes" value={notes} onChange={(event) => setNotes(event.target.value)} maxLength={500} />
      </Field>
    </FormModal>
  );
}
