import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, IndianRupee, MessageCircle, PackageCheck,Phone, Plus, Trash2, Truck } from 'lucide-react';
import { day, requestKey, when } from '@/clinic/billing/BillingFrame';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { EmptyState } from '@/clinic/ui/states';
import { formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { FormModal, useErrors } from './FormModal';

export interface OrderLine {
  id: number;
  item: string;
  unit: string;
  ordered: number;
  received: number;
  unit_cost: number;
}

export interface Order {
  id: number;
  number: string;
  supplier: string | null;
  supplier_phone: string | null;
  ordered_at: string | null;
  status: string;
  open: boolean;
  total: number;
  notes: string | null;
  lines: OrderLine[];
}

export interface Supplier {
  id: number;
  name: string;
  contact_name: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  gst_number: string | null;
  notes: string | null;
  is_active: boolean;
  bought: number;
  paid: number;
  due: number;
  last_delivery: string | null;
}

export interface OrderableItem {
  id: number;
  name: string;
  unit: string;
  minimum_stock: number;
  on_hand: number;
  is_active: boolean;
  status: string;
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const STATUS: Record<string, { label: string; chip: string }> = {
  requested: { label: "Waiting for owner's yes", chip: 'bg-[#EDE9FE] text-[#4C1D95]' },
  ordered: { label: 'Waiting for goods', chip: 'bg-cx-amber-bg text-cx-amber-ink' },
  partially_received: { label: 'Partly arrived', chip: 'bg-cx-amber-bg text-cx-amber-ink' },
  received: { label: 'All arrived', chip: 'bg-cx-green-bg text-cx-green-ink' },
  cancelled: { label: 'Cancelled', chip: 'bg-cx-slate-bg text-cx-text-3' },
};

const qty = (value: number): string => formatNumber(Math.round(value * 100) / 100);

/** A WhatsApp link with the order written out, for the person to check and send. */
function whatsappLink(order: Order): string | null {
  const digits = (order.supplier_phone ?? '').replace(/\D/g, '');
  if (digits.length < 10) return null;
  const lines = order.lines.map((line) => `- ${line.item}: ${qty(line.ordered)} ${line.unit}`).join('\n');

  return `https://wa.me/${digits.length === 10 ? `91${digits}` : digits}?text=${encodeURIComponent(`Order ${order.number}\n${lines}`)}`;
}

export function Orders({ orders, canManage, canAddSupplier, hasSuppliers, receiveUrl, cancelUrl, approveUrl, onNew, onAddSupplier }: { orders: Order[]; canManage: boolean; canAddSupplier: boolean; hasSuppliers: boolean; receiveUrl: string; cancelUrl: string; approveUrl: string | null; onNew: () => void; onAddSupplier: () => void }) {
  const [receiving, setReceiving] = useState<Order | null>(null);
  const [cancelling, setCancelling] = useState<Order | null>(null);

  if (orders.length === 0) {
    return (
      <EmptyState
        title="No orders yet"
        description={!canManage ? 'Nothing has been ordered for this branch.' : hasSuppliers ? 'Write down what you ask a supplier for. When it arrives, one click adds it to stock.' : 'Add the shop or company you buy from, then make your first order.'}
        action={canManage && (hasSuppliers || canAddSupplier) ? <Button tone="primary" onClick={hasSuppliers ? onNew : onAddSupplier}>{hasSuppliers ? 'New order' : 'Add supplier'}</Button> : undefined}
      />
    );
  }

  return (
    <>
      <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,380px),1fr))] gap-4">
        {orders.map((order) => {
          const status = STATUS[order.status] ?? { label: order.status, chip: 'bg-cx-slate-bg text-cx-text-3' };
          const waiting = order.status === 'requested';
          // An order the owner has not allowed yet is not sent to anyone.
          const link = order.open && !waiting ? whatsappLink(order) : null;

          return (
            <li key={order.id} className={cn(SURFACE, 'flex flex-col p-4 sm:p-5')}>
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <h3 className="text-[15px] font-bold text-cx-nav-ink">{order.supplier ?? 'Supplier'}</h3>
                  <p className="text-[12px] text-cx-text-3">
                    {order.number} · ordered {when(order.ordered_at)}
                  </p>
                </div>
                <span className={cn('rounded-full px-2.5 py-1 text-[11.5px] font-semibold', status.chip)}>{status.label}</span>
              </div>

              <ul className="mt-3 divide-y divide-cx-line/60 text-[13px]">
                {order.lines.map((line) => (
                  <li key={line.id} className="flex items-center justify-between gap-3 py-1.5">
                    <span className="text-cx-nav-ink">{line.item}</span>
                    <span className="shrink-0 font-semibold text-cx-nav-ink">
                      {qty(line.ordered)} {line.unit}
                      {line.received > 0 && line.received < line.ordered && <span className="font-medium text-cx-text-3"> · {qty(line.received)} came</span>}
                    </span>
                  </li>
                ))}
              </ul>
              {order.notes && <p className="mt-2 text-[12px] text-cx-text-3">{order.notes}</p>}

              <div className="mt-auto flex flex-wrap items-center gap-2 pt-4">
                {order.total > 0 && <p className="mr-auto text-[13px] text-cx-text-3">Order value <strong className="text-cx-nav-ink">{formatMoney(order.total, 'INR')}</strong></p>}
                <span className="ml-auto flex flex-wrap gap-2">
                  {link && (
                    <a href={link} target="_blank" rel="noreferrer" className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-[#D6E7EC] bg-white px-3 text-[13px] font-semibold text-cx-nav-ink hover:bg-[#F4F8FB]">
                      <MessageCircle className="h-4 w-4" aria-hidden="true" /> WhatsApp
                    </a>
                  )}
                  {order.open && canManage && (
                    <>
                      <Button tone="ghost" size="sm" onClick={() => setCancelling(order)}>
                        Cancel order
                      </Button>
                      {!waiting && (
                        <Button tone="primary" size="sm" icon={PackageCheck} onClick={() => setReceiving(order)}>
                          Goods arrived
                        </Button>
                      )}
                      {waiting && approveUrl && (
                        <Button tone="primary" size="sm" icon={Check} onClick={() => router.post(approveUrl.replace('__ID__', String(order.id)), {}, { preserveScroll: true })}>
                          Say yes
                        </Button>
                      )}
                    </>
                  )}
                </span>
              </div>
            </li>
          );
        })}
      </ul>

      {receiving && <ReceiveOrderModal order={receiving} url={receiveUrl.replace('__ID__', String(receiving.id))} onClose={() => setReceiving(null)} />}
      {cancelling && (
        <Modal
          open
          onOpenChange={(next) => !next && setCancelling(null)}
          title={`Cancel order ${cancelling.number}?`}
          size="sm"
          footer={
            <div className="flex w-full justify-end gap-2">
              <Button onClick={() => setCancelling(null)}>Keep it</Button>
              <Button tone="danger" onClick={() => router.post(cancelUrl.replace('__ID__', String(cancelling.id)), {}, { preserveScroll: true, onFinish: () => setCancelling(null) })}>
                Cancel order
              </Button>
            </div>
          }
        >
          <p className="text-[14px] text-cx-text-2">Use this when the goods are not coming. Anything that already arrived stays in stock.</p>
        </Modal>
      )}
    </>
  );
}

function ReceiveOrderModal({ order, url, onClose }: { order: Order; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stockorderin'));
  const [invoice, setInvoice] = useState('');
  const awaited = order.lines.filter((line) => line.ordered > line.received);
  const [rows, setRows] = useState(() => awaited.map((line) => ({ line_id: line.id, quantity: String(Math.round((line.ordered - line.received) * 100) / 100), batch_number: '', expiry_date: '' })));
  const set = (index: number, field: 'quantity' | 'batch_number' | 'expiry_date', value: string) => setRows(rows.map((row, i) => (i === index ? { ...row, [field]: value } : row)));
  const firstError = Object.entries(errors).find(([name]) => name.startsWith('lines'))?.[1];

  return (
    <FormModal title="Goods arrived" description={`${order.supplier ?? 'Supplier'} · ${order.number}. Change the number if less came.`} url={url} data={{ lines: rows.map((row) => ({ ...row, quantity: row.quantity || '0' })), invoice_reference: invoice, idempotency_key: key }} onClose={onClose} submitLabel="Add to stock" size="lg">
      {awaited.map((line, index) => (
        <fieldset key={line.id} className="grid gap-3 rounded-xl border border-[#D6E7EC] p-3 sm:col-span-2 sm:grid-cols-3">
          <legend className="px-1 text-[13px] font-semibold text-cx-nav-ink">{line.item}</legend>
          <Field label={`Came (${line.unit})`} htmlFor={`po-qty-${line.id}`}>
            <Input id={`po-qty-${line.id}`} type="number" min="0" max={line.ordered - line.received} step="0.01" inputMode="decimal" value={rows[index].quantity} onChange={(event) => set(index, 'quantity', event.target.value)} />
          </Field>
          <Field label="Batch number" htmlFor={`po-batch-${line.id}`}>
            <Input id={`po-batch-${line.id}`} value={rows[index].batch_number} onChange={(event) => set(index, 'batch_number', event.target.value)} maxLength={60} placeholder="Optional" />
          </Field>
          <Field label="Expiry date" htmlFor={`po-expiry-${line.id}`}>
            <Input id={`po-expiry-${line.id}`} type="date" value={rows[index].expiry_date} onChange={(event) => set(index, 'expiry_date', event.target.value)} />
          </Field>
        </fieldset>
      ))}
      {firstError && <p role="alert" className="text-[13px] font-medium text-rose-700 sm:col-span-2">{firstError}</p>}
      <Field label="Supplier's bill number" htmlFor="po-invoice" className="sm:col-span-2">
        <Input id="po-invoice" value={invoice} onChange={(event) => setInvoice(event.target.value)} maxLength={80} />
      </Field>
    </FormModal>
  );
}

interface DraftLine {
  item_id: string;
  quantity: string;
  unit_cost: string;
}

const EMPTY_LINE: DraftLine = { item_id: '', quantity: '', unit_cost: '' };

export function NewOrderModal({ items, vendors, url, onClose }: { items: OrderableItem[]; vendors: { id: number; name: string }[]; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stockorder'));
  const usable = items.filter((item) => item.is_active);
  const short = usable.filter((item) => item.status === 'out' || item.status === 'low');
  const [vendor, setVendor] = useState(vendors.length === 1 ? String(vendors[0].id) : '');
  const [notes, setNotes] = useState('');
  const [lines, setLines] = useState<DraftLine[]>(() => (short.length ? short.slice(0, 50).map((item) => ({ ...EMPTY_LINE, item_id: String(item.id) })) : [EMPTY_LINE]));
  const set = (index: number, field: keyof DraftLine, value: string) => setLines(lines.map((line, i) => (i === index ? { ...line, [field]: value } : line)));
  const total = lines.reduce((sum, line) => sum + Number(line.quantity || 0) * Number(line.unit_cost || 0), 0);
  const firstError = errors.vendor_id ?? Object.entries(errors).find(([name]) => name.startsWith('lines'))?.[1];

  return (
    <FormModal
      title="New order"
      description={short.length ? 'Items that are running low are already added. Remove any you do not want.' : 'What are you asking the supplier for?'}
      url={url}
      data={{ vendor_id: vendor, lines: lines.map((line) => ({ item_id: line.item_id, quantity: line.quantity, unit_cost: line.unit_cost || null })), notes, idempotency_key: key }}
      onClose={onClose}
      submitLabel="Save order"
      size="lg"
    >
      <Field label="Supplier" htmlFor="po-vendor" required className="sm:col-span-2">
        <Select id="po-vendor" value={vendor} onChange={(event) => setVendor(event.target.value)} options={vendors.map((v) => ({ value: String(v.id), label: v.name }))} placeholder="Choose" required />
      </Field>

      <div className="flex flex-col gap-3 sm:col-span-2">
        {lines.map((line, index) => {
          const item = usable.find((candidate) => String(candidate.id) === line.item_id);

          return (
            <div key={index} className="grid grid-cols-[1fr_1fr_auto] items-end gap-2 sm:grid-cols-[minmax(0,1fr)_110px_120px_auto]">
              <Field label="Item" htmlFor={`new-item-${index}`} hint={item ? `${qty(item.on_hand)} ${item.unit} in stock now` : undefined} className="col-span-3 sm:col-span-1">
                <Select id={`new-item-${index}`} value={line.item_id} onChange={(event) => set(index, 'item_id', event.target.value)} options={usable.filter((candidate) => String(candidate.id) === line.item_id || !lines.some((other) => other.item_id === String(candidate.id))).map((candidate) => ({ value: String(candidate.id), label: candidate.name }))} placeholder="Choose" required />
              </Field>
              <Field label="How many" htmlFor={`new-qty-${index}`} hint={item ? item.unit : undefined}>
                <Input id={`new-qty-${index}`} type="number" min="0.01" step="0.01" inputMode="decimal" value={line.quantity} onChange={(event) => set(index, 'quantity', event.target.value)} required />
              </Field>
              <Field label="Price each (₹)" htmlFor={`new-cost-${index}`} hint={item ? 'Optional' : undefined}>
                <Input id={`new-cost-${index}`} type="number" min="0" step="0.01" inputMode="decimal" value={line.unit_cost} onChange={(event) => set(index, 'unit_cost', event.target.value)} />
              </Field>
              <Button tone="ghost" size="sm" icon={Trash2} aria-label="Remove this item" disabled={lines.length === 1} onClick={() => setLines(lines.filter((_, i) => i !== index))} className={item ? 'mb-6' : 'mb-0.5'} />
            </div>
          );
        })}
        <div className="flex flex-wrap items-center justify-between gap-2">
          <Button size="sm" icon={Plus} disabled={lines.length >= Math.min(usable.length, 50)} onClick={() => setLines([...lines, EMPTY_LINE])}>
            Add another item
          </Button>
          {total > 0 && <p className="text-[13px] text-cx-text-3">Order value <strong className="text-cx-nav-ink">{formatMoney(total, 'INR')}</strong></p>}
        </div>
        {firstError && <p role="alert" className="text-[13px] font-medium text-rose-700">{firstError}</p>}
        {usable.length === 0 && <Notice tone="warning">Add an item on the Stock tab first.</Notice>}
      </div>

      <Field label="Note" htmlFor="po-notes" className="sm:col-span-2">
        <Textarea id="po-notes" value={notes} onChange={(event) => setNotes(event.target.value)} maxLength={500} />
      </Field>
    </FormModal>
  );
}

export function PaySupplierModal({ supplier, url, onClose }: { supplier: Supplier; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [amount, setAmount] = useState(String(supplier.due));
  const [paidOn, setPaidOn] = useState(() => new Date().toLocaleDateString('en-CA'));
  const [method, setMethod] = useState('upi');
  const [note, setNote] = useState('');

  return (
    <FormModal title={`Paid ${supplier.name}`} description={`You owe them ${formatMoney(supplier.due, 'INR')}.`} url={url} data={{ amount, paid_on: paidOn, payment_method: method, note }} onClose={onClose} submitLabel="Save payment">
      <Field label="How much did you pay? (₹)" htmlFor="sp-amount" required error={errors.amount}>
        <Input id="sp-amount" type="number" min="0.01" step="0.01" inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} required autoFocus />
      </Field>
      <Field label="On which day" htmlFor="sp-date" required error={errors.paid_on}>
        <Input id="sp-date" type="date" value={paidOn} onChange={(event) => setPaidOn(event.target.value)} required />
      </Field>
      <Field label="How" htmlFor="sp-method" error={errors.payment_method} className="sm:col-span-2">
        <Select
          id="sp-method"
          value={method}
          onChange={(event) => setMethod(event.target.value)}
          options={[
            { value: 'upi', label: 'UPI' },
            { value: 'cash', label: 'Cash' },
            { value: 'bank_transfer', label: 'Bank transfer' },
            { value: 'card', label: 'Card' },
            { value: 'cheque', label: 'Cheque' },
          ]}
        />
      </Field>
      <Field label="Note" htmlFor="sp-note" error={errors.note} className="sm:col-span-2">
        <Input id="sp-note" value={note} onChange={(event) => setNote(event.target.value)} maxLength={255} placeholder="Optional" />
      </Field>
      {errors.inventory && <p role="alert" className="text-[13px] font-medium text-rose-700 sm:col-span-2">{errors.inventory}</p>}
    </FormModal>
  );
}

export function Suppliers({ suppliers, canManage, onOpen, onPay }: { suppliers: Supplier[]; canManage: boolean; onOpen: (supplier: Supplier | null) => void; onPay: ((supplier: Supplier) => void) | null }) {
  if (suppliers.length === 0) {
    return (
      <EmptyState
        title="No suppliers yet"
        description="The shops and companies you buy materials from, with their phone numbers."
        action={canManage ? <Button tone="primary" onClick={() => onOpen(null)}>Add supplier</Button> : undefined}
      />
    );
  }

  return (
    <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,280px),1fr))] gap-4">
      {suppliers.map((supplier) => (
        <li key={supplier.id} className={cn(SURFACE, 'flex flex-col p-4 sm:p-5', !supplier.is_active && 'opacity-70')}>
          <div className="flex items-start gap-3">
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#E6F4F2] text-[#0F766E]">
              <Truck className="h-5 w-5" aria-hidden="true" />
            </span>
            <div className="min-w-0">
              <h3 className="break-words text-[15px] font-bold text-cx-nav-ink">{supplier.name}</h3>
              <p className="text-[12px] text-cx-text-3">{[supplier.contact_name, supplier.gst_number && `GST ${supplier.gst_number}`, !supplier.is_active && 'Not in use'].filter(Boolean).join(' · ') || 'Supplier'}</p>
            </div>
          </div>
          {supplier.phone && (
            <a href={`tel:${supplier.phone}`} className="mt-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-[#0F766E]">
              <Phone className="h-4 w-4" aria-hidden="true" /> {supplier.phone}
            </a>
          )}
          <p className="mt-2 text-[13px] text-cx-text-3">
            {supplier.last_delivery ? (
              <>
                Bought <strong className="text-cx-nav-ink">{formatMoney(supplier.bought, 'INR')}</strong> · last delivery {day(supplier.last_delivery.slice(0, 10))}
              </>
            ) : (
              'Nothing received from them yet'
            )}
          </p>
          {supplier.last_delivery && (
            <p className={cn('mt-2 rounded-xl px-3 py-2 text-[13px] font-semibold', supplier.due > 0 ? 'bg-cx-amber-bg text-cx-amber-ink' : 'bg-cx-green-bg text-cx-green-ink')}>
              {supplier.due > 0 ? `You have to pay ${formatMoney(supplier.due, 'INR')}` : 'Nothing left to pay'}
            </p>
          )}
          {canManage && (
            <div className="mt-auto flex flex-wrap justify-end gap-2 pt-3">
              {onPay && supplier.due > 0 && (
                <Button size="sm" tone="primary" icon={IndianRupee} onClick={() => onPay(supplier)}>
                  I paid them
                </Button>
              )}
              <Button size="sm" onClick={() => onOpen(supplier)}>
                Edit
              </Button>
            </div>
          )}
        </li>
      ))}
    </ul>
  );
}

export function SupplierModal({ supplier, url, onClose }: { supplier: Supplier | null; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [form, setForm] = useState({
    name: supplier?.name ?? '',
    contact_name: supplier?.contact_name ?? '',
    phone: supplier?.phone ?? '',
    email: supplier?.email ?? '',
    gst_number: supplier?.gst_number ?? '',
    address: supplier?.address ?? '',
    notes: supplier?.notes ?? '',
  });
  const [active, setActive] = useState(supplier?.is_active ?? true);
  const set = (field: keyof typeof form) => (value: string) => setForm({ ...form, [field]: value });

  return (
    <FormModal title={supplier ? 'Edit supplier' : 'Add supplier'} url={url} method={supplier ? 'put' : 'post'} data={supplier ? { ...form, is_active: active } : form} onClose={onClose} submitLabel={supplier ? 'Save' : 'Add supplier'} size="lg">
      <Field label="Shop or company name" htmlFor="sup-name" required error={errors.name} className="sm:col-span-2">
        <Input id="sup-name" value={form.name} onChange={(event) => set('name')(event.target.value)} maxLength={120} required autoFocus />
      </Field>
      <Field label="Person to ask for" htmlFor="sup-contact" error={errors.contact_name}>
        <Input id="sup-contact" value={form.contact_name} onChange={(event) => set('contact_name')(event.target.value)} maxLength={120} />
      </Field>
      <Field label="Phone" htmlFor="sup-phone" error={errors.phone} hint="Orders can be sent to this number on WhatsApp">
        <Input id="sup-phone" type="tel" value={form.phone} onChange={(event) => set('phone')(event.target.value)} maxLength={20} />
      </Field>
      <Field label="Email" htmlFor="sup-email" error={errors.email}>
        <Input id="sup-email" type="email" value={form.email} onChange={(event) => set('email')(event.target.value)} maxLength={160} />
      </Field>
      <Field label="GST number" htmlFor="sup-gst" error={errors.gst_number}>
        <Input id="sup-gst" value={form.gst_number} onChange={(event) => set('gst_number')(event.target.value)} maxLength={20} />
      </Field>
      <Field label="Address" htmlFor="sup-address" error={errors.address} className="sm:col-span-2">
        <Input id="sup-address" value={form.address} onChange={(event) => set('address')(event.target.value)} maxLength={255} />
      </Field>
      <Field label="Note" htmlFor="sup-notes" error={errors.notes} className="sm:col-span-2">
        <Textarea id="sup-notes" value={form.notes} onChange={(event) => set('notes')(event.target.value)} maxLength={500} />
      </Field>
      {supplier && (
        <label className="flex items-center gap-2 text-[13px] text-cx-nav-ink sm:col-span-2">
          <input type="checkbox" checked={active} onChange={(event) => setActive(event.target.checked)} className="h-4 w-4 rounded border-cx-line" />
          Still buying from them
        </label>
      )}
    </FormModal>
  );
}
