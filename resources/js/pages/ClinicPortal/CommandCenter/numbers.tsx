import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { BarChart3 } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Input, Select } from '@/clinic/ui/controls';
import { formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';

interface Figure {
  key: string;
  label: string;
  value: number;
  money: boolean;
  href: string | null;
}

export interface Numbers {
  period: string;
  from: string;
  to: string;
  doctor: number | null;
  periods: { key: string; label: string }[];
  doctors: { id: number; name: string }[];
  currency: string;
  groups: { key: string; title: string; figures: Figure[] }[];
}

const TINT: Record<string, string> = {
  visits: 'bg-[#DBEAFE] text-[#1E3A8A]',
  money: 'bg-[#DCFCE7] text-[#14532D]',
  work: 'bg-[#EDE9FE] text-[#4C1D95]',
};

const dayName = (iso: string) => new Intl.DateTimeFormat('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(`${iso}T00:00:00`));

/** Any dates, any doctor: visits, money and treatment work. The server counts; this only asks. */
export function NumbersCard({ numbers }: { numbers: Numbers }) {
  const [busy, setBusy] = useState(false);
  const [picking, setPicking] = useState(numbers.period === 'custom');
  const [from, setFrom] = useState(numbers.from);
  const [to, setTo] = useState(numbers.to);

  const ask = (next: { period?: string; doctor?: number | null; from?: string; to?: string }) => {
    const period = next.period ?? numbers.period;
    const doctor = next.doctor === undefined ? numbers.doctor : next.doctor;
    router.get(
      window.location.pathname,
      {
        period,
        ...(doctor ? { doctor } : {}),
        ...(period === 'custom' ? { from: next.from ?? from, to: next.to ?? to } : {}),
      },
      { only: ['numbers'], preserveState: true, preserveScroll: true, replace: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
    );
  };

  const shown = picking ? 'custom' : numbers.period;

  return (
    <section aria-labelledby="numbers-title" aria-busy={busy} className="rounded-[24px] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]">
      <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <h2 id="numbers-title" className="flex items-center gap-2.5 text-[17px] font-semibold text-[#10132B]">
          <BarChart3 className="h-5 w-5 text-[#0F766E]" aria-hidden="true" />
          Clinic numbers
          <span className="text-[13px] font-medium text-[#475569]">
            {numbers.from === numbers.to ? dayName(numbers.from) : `${dayName(numbers.from)} to ${dayName(numbers.to)}`}
          </span>
        </h2>
        {numbers.doctors.length > 0 && (
          <label className="flex items-center gap-2 text-[13.5px] font-semibold text-[#334155]">
            Doctor
            <Select
              value={String(numbers.doctor ?? '')}
              onChange={(event) => ask({ doctor: Number(event.target.value) || null })}
              options={[{ value: '', label: 'All doctors' }, ...numbers.doctors.map((doctor) => ({ value: String(doctor.id), label: doctor.name }))]}
              className="min-w-48"
            />
          </label>
        )}
      </div>

      <div role="group" aria-label="Which dates" className="mt-3 flex flex-wrap gap-2">
        {numbers.periods.map((period) => (
          <button
            key={period.key}
            type="button"
            aria-pressed={shown === period.key}
            onClick={() => {
              setPicking(period.key === 'custom');
              if (period.key !== 'custom') {
                ask({ period: period.key });
              }
            }}
            className={cn(
              'min-h-10 rounded-full px-4 text-[13.5px] font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4]',
              shown === period.key ? 'bg-[#0F766E] text-white' : 'bg-[#F1F5F9] text-[#334155] hover:bg-[#E2E8F0]',
            )}
          >
            {period.label}
          </button>
        ))}
      </div>

      {picking && (
        <form
          className="mt-3 flex flex-wrap items-end gap-3"
          onSubmit={(event) => {
            event.preventDefault();
            ask({ period: 'custom', from, to });
          }}
        >
          <label className="text-[13px] font-semibold text-[#334155]">
            From
            <Input type="date" value={from} onChange={(event) => setFrom(event.target.value)} className="mt-1 block" required />
          </label>
          <label className="text-[13px] font-semibold text-[#334155]">
            To
            <Input type="date" value={to} onChange={(event) => setTo(event.target.value)} className="mt-1 block" required />
          </label>
          <Button type="submit" tone="primary" loading={busy}>
            Show
          </Button>
        </form>
      )}

      <div className={cn('mt-4 space-y-4 transition-opacity', busy && 'opacity-60')}>
        {numbers.groups.map((group) => (
          <div key={group.key}>
            <h3 className="mb-2 text-[13.5px] font-semibold text-[#334155]">{group.title}</h3>
            <div className="grid grid-cols-[repeat(auto-fit,minmax(130px,1fr))] gap-2.5">
              {group.figures.map((figure) => {
                const body = (
                  <>
                    <span className="block text-[13px] font-semibold leading-4">{figure.label}</span>
                    <span className="mt-2 block break-words text-[24px] font-bold leading-none tabular-nums">
                      {figure.money ? formatMoney(figure.value, numbers.currency) : formatNumber(figure.value)}
                    </span>
                  </>
                );
                const look = cn('flex min-w-0 flex-col justify-between rounded-[18px] p-3.5', TINT[group.key]);

                return figure.href ? (
                  <Link key={figure.key} href={figure.href} className={cn(look, 'hover:brightness-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4]')}>
                    {body}
                  </Link>
                ) : (
                  <div key={figure.key} className={look}>
                    {body}
                  </div>
                );
              })}
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}
