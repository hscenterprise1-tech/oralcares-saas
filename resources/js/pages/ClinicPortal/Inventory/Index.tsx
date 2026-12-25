import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Boxes, Plus } from 'lucide-react';
import { clean, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { PillTabs } from '@/clinic/ui/Tabs';
import { History } from './History';
import { AdjustModal, ItemModal, ReceiveModal, SendModal, UseModal } from './ItemDialogs';
import { NewOrderModal, Orders, PaySupplierModal, SupplierModal, Suppliers, type Order, type Supplier } from './Purchasing';
import { Stock, type ItemAction } from './Stock';
import type { Batch, Item, Movement, Named, Option } from './types';

type TabKey = 'stock' | 'orders' | 'suppliers' | 'history';

/** `InventoryController::index`: the server is the contract. */
interface Props {
  branch: Named;
  other_branches: Named[];
  tab: TabKey;
  items: Item[];
  batches: Batch[];
  used_30_days: { item: string; unit: string; quantity: number }[];
  history: PagedList<Movement> | null;
  orders: Order[] | null;
  suppliers: Supplier[] | null;
  vendors: Named[];
  categories: Option[];
  reasons: Option[];
  filters: { status: string | null; type: string | null };
  can: { owner: boolean; use: boolean; manage: boolean; manageShared: boolean };
  links: { index: string; items: string; item: string; receive: string; use: string; send: string; adjust: string; suppliers: string; supplier: string; orders: string; order_receive: string; order_cancel: string; order_approve: string; supplier_pay: string };
}

type Dialog = { kind: ItemAction; item: Item } | { kind: 'new-item' } | { kind: 'supplier'; supplier: Supplier | null } | { kind: 'pay'; supplier: Supplier } | { kind: 'order' } | null;

export default function InventoryIndex(props: Props) {
  return (
    <ClinicPortalShell title="Stock">
      <InventoryPage {...props} />
    </ClinicPortalShell>
  );
}

function InventoryPage(props: Props) {
  const { branch, tab, items, filters, can, links, vendors } = props;
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [dialog, setDialog] = useState<Dialog>(null);
  const close = () => setDialog(null);
  const url = (template: string, id: number) => template.replace('__ID__', String(id));

  const main =
    tab === 'orders' && vendors.length > 0
      ? { label: 'New order', open: () => setDialog({ kind: 'order' }) }
      : tab === 'orders' || tab === 'suppliers'
        ? { label: 'Add supplier', open: () => setDialog({ kind: 'supplier', supplier: null }) }
        : { label: 'Add item', open: () => setDialog({ kind: 'new-item' }) };

  return (
    <div className="w-full pb-12">
      <PageHeader
        icon={Boxes}
        title="Stock"
        description={`Things kept at ${branch.name}: what you have and what to buy.`}
        actions={
          can.manage && (can.manageShared || main.label === 'New order') && (
            <Button tone="primary" icon={Plus} onClick={main.open}>
              {main.label}
            </Button>
          )
        }
      />

      {errors.inventory && !dialog && (
        <p role="alert" className="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-[13px] font-medium text-rose-700">
          {errors.inventory}
        </p>
      )}

      <PillTabs<TabKey>
        label="Stock sections"
        value={tab}
        onChange={(next) => router.get(links.index, clean({ tab: next }), { preserveScroll: true, preserveState: true })}
        options={[
          { key: 'stock', label: 'My items' },
          { key: 'orders', label: 'Orders' },
          { key: 'suppliers', label: 'Suppliers' },
          { key: 'history', label: 'History' },
        ]}
        className="mb-5"
      />

      {tab === 'stock' && (
        <Stock
          items={items}
          categories={props.categories}
          initialView={filters.status ? 'buy' : 'all'}
          can={can}
          hasOtherBranches={props.other_branches.length > 0}
          onAct={(kind, item) => setDialog({ kind, item })}
          onAdd={() => setDialog({ kind: 'new-item' })}
          onOrder={can.manage && (vendors.length > 0 || can.manageShared) ? () => setDialog(vendors.length ? { kind: 'order' } : { kind: 'supplier', supplier: null }) : null}
        />
      )}
      {tab === 'orders' && <Orders orders={props.orders ?? []} canManage={can.manage} canAddSupplier={can.manageShared} hasSuppliers={vendors.length > 0} receiveUrl={links.order_receive} cancelUrl={links.order_cancel} approveUrl={can.owner ? links.order_approve : null} onNew={() => setDialog({ kind: 'order' })} onAddSupplier={() => setDialog({ kind: 'supplier', supplier: null })} />}
      {tab === 'suppliers' && <Suppliers suppliers={props.suppliers ?? []} canManage={can.manageShared} onOpen={(supplier) => setDialog({ kind: 'supplier', supplier })} onPay={can.owner ? (supplier) => setDialog({ kind: 'pay', supplier }) : null} />}
      {dialog?.kind === 'pay' && <PaySupplierModal supplier={dialog.supplier} url={url(links.supplier_pay, dialog.supplier.id)} onClose={close} />}
      {tab === 'history' && <History history={props.history} type={filters.type} indexUrl={links.index} mostUsed={props.used_30_days} />}

      {dialog?.kind === 'order' && <NewOrderModal items={items} vendors={vendors} url={links.orders} onClose={close} />}
      {dialog?.kind === 'supplier' && <SupplierModal supplier={dialog.supplier} url={dialog.supplier ? url(links.supplier, dialog.supplier.id) : links.suppliers} onClose={close} />}
      {dialog?.kind === 'new-item' && <ItemModal item={null} categories={props.categories} url={links.items} onClose={close} />}
      {dialog?.kind === 'edit' && <ItemModal item={dialog.item} categories={props.categories} url={url(links.item, dialog.item.id)} onClose={close} />}
      {dialog?.kind === 'receive' && <ReceiveModal item={dialog.item} vendors={vendors} canAddSupplier={can.manageShared} url={url(links.receive, dialog.item.id)} onClose={close} />}
      {dialog?.kind === 'use' && <UseModal item={dialog.item} url={url(links.use, dialog.item.id)} onClose={close} />}
      {dialog?.kind === 'send' && <SendModal item={dialog.item} branches={props.other_branches} url={url(links.send, dialog.item.id)} onClose={close} />}
      {dialog?.kind === 'adjust' && <AdjustModal item={dialog.item} batches={props.batches.filter((b) => b.item_id === dialog.item.id)} reasons={props.reasons} url={links.adjust} onClose={close} />}
    </div>
  );
}
