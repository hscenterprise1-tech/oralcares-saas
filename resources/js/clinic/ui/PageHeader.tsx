import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * A portal page's title row: standard clean typography, or the Front Desk's hero card
 * with a soft blue-lavender wash, an optional icon, and title/description/actions.
 */
export function PageHeader({
  title,
  description,
  actions,
  eyebrow,
  icon: Icon,
  variant = 'default',
  className,
}: {
  title: ReactNode;
  description?: ReactNode;
  actions?: ReactNode;
  eyebrow?: ReactNode;
  icon?: LucideIcon;
  variant?: 'default' | 'hero';
  className?: string;
}) {
  if (variant === 'hero') {
    return (
      <section
        aria-label={typeof title === 'string' ? title : 'Page header'}
        className={cn(
          'mb-5 rounded-3xl border border-[#E2E4F6] bg-gradient-to-br from-[#EEF0FF] via-[#F5F1FF] to-[#E6F6F2] px-4 py-5 shadow-[0_1px_2px_rgba(15,23,42,0.04),0_18px_40px_-28px_rgba(23,59,96,0.45)] sm:px-6',
          className,
        )}
      >
        <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
          <div className="flex min-w-0 items-center gap-3">
            {Icon && (
              <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#E3F6F2] to-[#E6F0FB] text-[#0F7C6E] ring-1 ring-inset ring-white/70">
                <Icon className="h-5 w-5" strokeWidth={2} aria-hidden="true" />
              </span>
            )}
            <div className="min-w-0">
              {eyebrow && <div className="mb-1">{eyebrow}</div>}
              <h1 className="text-[22px] font-bold leading-8 tracking-tight text-[#1E1B4B] sm:text-[24px]">
                {title}
              </h1>
              {description && <p className="text-[14px] leading-[22px] text-[#475569]">{description}</p>}
            </div>
          </div>
          {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
        </div>
      </section>
    );
  }

  return (
    <header
      className={cn(
        'relative mb-5 flex flex-col gap-3 overflow-hidden rounded-[28px] border border-white/80 bg-gradient-to-br from-white via-[#F3F2FF] to-[#F1F4FF] px-5 py-5 shadow-[0_1px_2px_rgba(16,24,40,0.04),0_22px_48px_-30px_rgba(23,59,96,0.4)] sm:flex-row sm:items-center sm:justify-between sm:px-7',
        className,
      )}
    >
      <div className="flex min-w-0 items-center gap-3.5">
        {Icon && (
          <span aria-hidden="true" className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-gradient-to-br from-[#2E62D8] to-[#6236B4] text-white shadow-[0_14px_26px_-12px_rgba(67,79,200,0.7)]">
            <Icon className="h-5 w-5" strokeWidth={1.9} />
          </span>
        )}
        <div className="min-w-0">
          {eyebrow && <div className="mb-1">{eyebrow}</div>}
          <h1 className="break-words text-[24px] font-semibold leading-8 tracking-[-0.03em] text-cx-nav-ink sm:text-[26px]">{title}</h1>
          {description && <p className="text-[13px] leading-5 text-cx-text-2">{description}</p>}
        </div>
      </div>
      {actions && <div className="relative flex shrink-0 flex-wrap items-center gap-2.5">{actions}</div>}
      <span aria-hidden="true" className="pointer-events-none absolute -right-12 -top-16 h-44 w-44 rounded-full border-[20px] border-[#2E62D8]/[0.06]" />
    </header>
  );
}
