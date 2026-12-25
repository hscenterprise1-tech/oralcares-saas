import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Gift, Pencil, Plus } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { CARD_COLOURS, SearchPill } from '@/clinic/ui/colourful';
import { Checkbox, Field, Input, Switch } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { EmptyState } from '@/clinic/ui/states';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';

export interface Package {
  id: number;
  name: string;
  price: number;
  procedure_ids: number[];
  includes: string[];
  active: boolean;
  update_url: string;
}

interface PackageService {
  id: number;
  name: string;
  price: number | null;
  active: boolean;
}

/** Several services sold together at one price. */
export function PackagesTab({ packages, services, storeUrl, canManage }: { packages: Package[]; services: PackageService[]; storeUrl: string; canManage: boolean }) {
  const [editing, setEditing] = useState<Package | 'new' | null>(null);
  const separately = (ids: number[]) => ids.reduce((sum, id) => sum + (services.find((service) => service.id === id)?.price ?? 0), 0);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-[13.5px] text-cx-text-2">Make a bundle, for example cleaning and whitening at one price. Bill it from the patient’s page.</p>
        {canManage && (
        <Button tone="primary" icon={Plus} onClick={() => setEditing('new')}>
          New package
        </Button>
        )}
      </div>

      {packages.length === 0 ? (
        <EmptyState title="No packages yet" description="Press “New package”, pick the services and set one price for all of them." />
      ) : (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,270px),1fr))] gap-3">
          {packages.map((pack, index) => {
            const normal = separately(pack.procedure_ids);

            return (
              <li key={pack.id} className={cn('flex flex-col overflow-hidden rounded-2xl border border-cx-line/80 bg-white shadow-cx-card', !pack.active && 'opacity-65')}>
                <div className={cn('flex items-center gap-3 bg-gradient-to-br p-4 text-white', CARD_COLOURS[index % CARD_COLOURS.length])}>
                  <span className="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white/20">
                    <Gift className="h-5 w-5" aria-hidden="true" />
                  </span>
                  <div className="min-w-0">
                    <p className="break-words text-[15px] font-bold">{pack.name}</p>
                    <p className="text-[20px] font-bold tabular-nums">{formatMoney(pack.price)}</p>
                  </div>
                </div>
                <div className="flex flex-1 flex-col gap-2 p-4">
                  <ul className="space-y-1 text-[13px] text-cx-nav-ink">
                    {pack.includes.map((name) => (
                      <li key={name}>✓ {name}</li>
                    ))}
                  </ul>
                  {normal > pack.price && <p className="text-[12.5px] font-semibold text-cx-green-ink">Patient saves {formatMoney(normal - pack.price)}</p>}
                  <div className="mt-auto flex items-center justify-between gap-2 pt-2">
                    <span className="text-[12.5px] text-cx-text-2">{pack.active ? 'On sale' : 'Switched off'}</span>
                    {canManage && (<Button size="sm" icon={Pencil} onClick={() => setEditing(pack)}>
                      Change
                    </Button>)}
                  </div>
                </div>
              </li>
            );
          })}
        </ul>
      )}

      {editing && <PackageDialog pack={editing === 'new' ? null : editing} services={services} storeUrl={storeUrl} separately={separately} onClose={() => setEditing(null)} />}
    </div>
  );
}

function PackageDialog({ pack, services, storeUrl, separately, onClose }: { pack: Package | null; services: PackageService[]; storeUrl: string; separately: (ids: number[]) => number; onClose: () => void }) {
  const [name, setName] = useState(pack?.name ?? '');
  const [price, setPrice] = useState(pack ? String(pack.price) : '');
  const [picked, setPicked] = useState<number[]>(pack?.procedure_ids ?? []);
  const [active, setActive] = useState(pack?.active ?? true);
  const [search, setSearch] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const shown = services.filter((service) => (service.active || picked.includes(service.id)) && service.name.toLowerCase().includes(search.trim().toLowerCase()));
  const normal = separately(picked);

  const save = () =>
    router.visit(pack?.update_url ?? storeUrl, {
      method: pack ? 'put' : 'post',
      data: { name: name.trim(), price: Number(price), procedure_ids: picked, is_active: active },
      preserveScroll: true,
      preserveState: true,
      onStart: () => setSaving(true),
      onFinish: () => setSaving(false),
      onSuccess: onClose,
      onError: (errors) => setError(Object.values(errors as Record<string, string>)[0] ?? 'Could not save.'),
    });

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title={pack ? 'Change package' : 'New package'}
      footer={
        <>
          <Button onClick={onClose} disabled={saving}>
            Cancel
          </Button>
          <Button tone="primary" onClick={save} loading={saving} disabled={name.trim() === '' || !(Number(price) > 0) || picked.length === 0}>
            Save package
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {error && <Notice tone="danger">{error}</Notice>}
        <Field label="Package name" htmlFor="pack-name" required>
          <Input id="pack-name" value={name} maxLength={120} onChange={(event) => setName(event.target.value)} placeholder="e.g. Smile package" />
        </Field>
        <div>
          <p className="mb-2 text-[13px] font-bold text-cx-nav-ink">What is included ({picked.length} picked)</p>
          <SearchPill label="Find a service" placeholder="Find a service" value={search} onChange={setSearch} className="sm:max-w-none" />
          <ul className="mt-2 max-h-52 divide-y divide-cx-line/60 overflow-y-auto rounded-xl border border-cx-line/80">
            {shown.map((service) => (
              <li key={service.id} className="flex items-center gap-3 px-3 py-2.5">
                <Checkbox checked={picked.includes(service.id)} onCheckedChange={(on) => setPicked((current) => (on ? [...current, service.id] : current.filter((id) => id !== service.id)))} label={service.name} />
                <span className="ml-auto whitespace-nowrap text-[12.5px] tabular-nums text-cx-text-2">{service.price === null ? 'No price' : formatMoney(service.price)}</span>
              </li>
            ))}
          </ul>
        </div>
        <Field label="Package price (₹)" htmlFor="pack-price" required hint={normal > 0 ? `Bought one by one: ${formatMoney(normal)}` : undefined}>
          <Input id="pack-price" type="number" min={1} step={50} value={price} onChange={(event) => setPrice(event.target.value)} />
        </Field>
        {pack && <Switch checked={active} onCheckedChange={setActive} label="On sale" />}
      </div>
    </Modal>
  );
}
