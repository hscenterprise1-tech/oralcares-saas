import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Gift, Receipt } from 'lucide-react';
import { FOCUS, SectionCard, Tile } from '@/clinic/patients/kit';
import { money } from '@/clinic/patients/records';
import { cn } from '@/lib/utils';
import type { Patient360Overview } from '../types';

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
    <SectionCard title="Packages" caption="Press one to make its bill" icon={Gift} tone="violet">
      <ul className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
        {packages.items.map((pack) => (
          <li key={pack.id}>
            <button type="button" disabled={busy !== null} onClick={() => bill(pack.id, pack.name, pack.price)} className={cn('flex h-full w-full items-start gap-3 rounded-[18px] border border-[#E6EFED] p-3 text-left hover:border-[#C4B5FD] hover:bg-[#F5F3FF] disabled:opacity-60', FOCUS)}>
              <Tile icon={Receipt} tone="violet" size="sm" />
              <span className="min-w-0 flex-1">
                <span className="block break-words text-[14px] font-bold">{pack.name}</span>
                <span className="block text-[18px] font-bold tabular-nums text-[#6D28D9]">{money(pack.price)}</span>
                <span className="block text-[12.5px] text-[#6E6E73]">{pack.includes.join(', ')}</span>
              </span>
            </button>
          </li>
        ))}
      </ul>
    </SectionCard>
  );
}
