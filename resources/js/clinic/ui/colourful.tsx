import { Check, Search, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { useDentalLook } from './dental';

/**
 * The look of the Stock page, for any page that chooses and lists things:
 * big coloured cards to choose with, round chips to narrow down, one wide
 * search box.
 */
export const CARD_COLOURS = [
  'from-[#0F766E] to-[#0891B2]',
  'from-[#E11D48] to-[#F97316]',
  'from-[#7C3AED] to-[#4F46E5]',
  'from-[#2563EB] to-[#0EA5E9]',
  'from-[#B45309] to-[#EA580C]',
  'from-[#047857] to-[#16A34A]',
  'from-[#BE185D] to-[#DB2777]',
  'from-[#334155] to-[#0F766E]',
];

/** One big button that chooses what the page shows. */
export function ChoiceCard({ active, onClick, icon: Icon, title, note, colour }: { active: boolean; onClick: () => void; icon: LucideIcon; title: string; note: string; colour: string }) {
  const dental = useDentalLook();

  if (dental) {
    return (
      <button
        type="button"
        aria-pressed={active}
        onClick={onClick}
        className={cn(
          'apple-card relative flex min-w-0 items-center gap-2 rounded-[18px] p-2.5 text-left md:gap-3 md:rounded-[22px] md:p-4 text-[#1D1D1F] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4]',
          active && 'apple-card-on',
        )}
      >
        <span className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-[11px] bg-gradient-to-br text-white md:h-11 md:w-11 md:rounded-[14px]', colour)}>
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
        <span className="min-w-0 flex-1">
          <span className="block text-[13px] font-bold leading-[17px] md:text-[15px] md:leading-5 tracking-[-0.01em]">{title}</span>
          <span className="mt-0.5 hidden text-[13px] leading-4 text-[#6E6E73] md:block">{note}</span>
        </span>
        {active && <Check className="hidden h-5 w-5 shrink-0 text-[#0F766E] md:block" aria-hidden="true" />}
      </button>
    );
  }

  return (
    <button
      type="button"
      aria-pressed={active}
      onClick={onClick}
      className={cn(
        // Slim on a phone (picture beside the name), a full card from tablet up.
        'relative flex min-w-0 items-center gap-2.5 rounded-[20px] bg-gradient-to-br p-3 text-left text-white transition hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#0F172A]/30 sm:flex-col sm:items-start sm:rounded-[24px] sm:p-4',
        colour,
        active ? 'shadow-[0_18px_30px_-16px_rgba(15,60,90,0.75)] ring-4 ring-[#0F172A]/15' : 'opacity-85 hover:opacity-100',
      )}
    >
      <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl bg-white/20 sm:h-11 sm:w-11">
        <Icon className="h-5 w-5" aria-hidden="true" />
      </span>
      <span className={cn('absolute right-3 top-3 hidden h-6 w-6 items-center justify-center rounded-full sm:flex', active ? 'bg-white text-[#0F766E]' : 'border-2 border-white/60')}>
        {active && <Check className="h-4 w-4" aria-hidden="true" />}
      </span>
      <span className="min-w-0">
        <span className="block break-words text-[13.5px] font-bold leading-[18px] sm:text-[15px] sm:leading-5">{title}</span>
        <span className="mt-0.5 hidden text-[12px] leading-4 text-white/90 sm:block">{note}</span>
      </span>
    </button>
  );
}

/** One headline figure in a coloured card. */
export function FigureCard({ icon: Icon, title, value, colour }: { icon: LucideIcon; title: string; value: string; colour: string }) {
  const dental = useDentalLook();

  if (dental) {
    return (
      <div className="apple-card flex items-center gap-4 rounded-[22px] p-4 text-[#1D1D1F]">
        <span className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-[11px] bg-gradient-to-br text-white sm:h-11 sm:w-11 sm:rounded-[14px]', colour)}>
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
        <span className="min-w-0">
          <span className="block text-[13px] font-semibold text-[#6E6E73]">{title}</span>
          <span className="block break-words text-[28px] font-bold leading-8 tracking-[-0.03em] tabular-nums">{value}</span>
        </span>
      </div>
    );
  }

  return (
    <div className={cn('flex items-center gap-4 rounded-[24px] bg-gradient-to-br p-5 text-white shadow-[0_14px_26px_-18px_rgba(15,60,90,0.7)]', colour)}>
      <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/20">
        <Icon className="h-6 w-6" aria-hidden="true" />
      </span>
      <span className="min-w-0">
        <span className="block text-[13.5px] font-semibold text-white/95">{title}</span>
        <span className="block break-words text-[30px] font-extrabold leading-9 tabular-nums">{value}</span>
      </span>
    </div>
  );
}

/** A row of round buttons, one of them chosen. */
export function Chips({ label, value, options, onChange }: { label: string; value: string; options: { value: string; label: string }[]; onChange: (value: string) => void }) {
  return (
    <div role="group" aria-label={label} className="flex flex-wrap gap-2">
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          aria-pressed={value === option.value}
          onClick={() => value !== option.value && onChange(option.value)}
          className={cn(
            'min-h-9 rounded-full border px-4 text-[13px] font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E]/40',
            value === option.value ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7EC] bg-white text-cx-nav-ink hover:bg-[#F0FDFA]',
          )}
        >
          {option.label}
        </button>
      ))}
    </div>
  );
}

export function SearchPill({ label, placeholder, value, onChange, className }: { label: string; placeholder: string; value: string; onChange: (value: string) => void; className?: string }) {
  return (
    <label className={cn('relative block min-w-[220px] flex-1 sm:max-w-sm', className)}>
      <span className="sr-only">{label}</span>
      <Search className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-[#0F766E]" aria-hidden="true" />
      <input
        type="search"
        value={value}
        onChange={(event) => onChange(event.target.value)}
        placeholder={placeholder}
        className="h-11 w-full rounded-full border border-[#D6E7EC] bg-white pl-11 pr-4 text-[14px] text-cx-nav-ink outline-none focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20"
      />
    </label>
  );
}
