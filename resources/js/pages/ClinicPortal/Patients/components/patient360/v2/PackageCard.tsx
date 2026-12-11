import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Gift } from 'lucide-react';
import { CARD_COLOURS } from '@/clinic/ui/colourful';
import type { Patient360Overview } from '../types';
import { Card, money } from './ui';

type Packages = NonNullable<Patient360Overview['packages']>;

/** The clinic's packages, billed to this patient in one press. */
export function PackageCard({ packages }: { packages: Packages }) {
  const [busy, setBusy] = useState<number | null>(null);

  if (packages.items.length === 0) {
    return null;
  }

  const bill = (id: number, name: string, price: number) => {
    if (window.confirm(`Make a bill of ${money(price)} for “${name}”?`)) {
      router.post(packages.bill_url, { package_id: id }, { preserveScroll: true, onStart: () => setBusy(id), onFinish: () => setBusy(null) });
    }
  };

  return (
    <Card title="Packages" caption="Press one to make its bill" icon={Gift} tone="violet">
      <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        {packages.items.map((pack, index) => (
          <li key={pack.id}>
            <button
              type="button"
              disabled={busy !== null}
              onClick={() => bill(pack.id, pack.name, pack.price)}
              className={`flex h-full w-full flex-col rounded-2xl bg-gradient-to-br p-4 text-left text-white transition hover:brightness-110 disabled:opacity-60 ${CARD_COLOURS[index % CARD_COLOURS.length]}`}
            >
              <span className="break-words text-[14.5px] font-bold">{pack.name}</span>
              <span className="text-[22px] font-bold tabular-nums">{money(pack.price)}</span>
              <span className="mt-1 text-[12.5px] text-white/90">{pack.includes.join(', ')}</span>
            </button>
          </li>
        ))}
      </ul>
    </Card>
  );
}
