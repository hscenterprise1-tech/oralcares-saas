import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { useDentalLook } from './dental';

/**
 * A portal page's title, as the Home banner's smaller sibling: the same
 * teal-to-blue, the page's icon, its title and one line about it. The page's
 * buttons sit together on a white tray, so each keeps the look it has anywhere
 * else.
 */
export function PageHeader({
  title,
  description,
  actions,
  eyebrow,
  icon: Icon,
  className,
  actionsClassName,
}: {
  title: ReactNode;
  description?: ReactNode;
  actions?: ReactNode;
  eyebrow?: ReactNode;
  icon?: LucideIcon;
  className?: string;
  /** For the tray itself, e.g. to leave it out on a phone that has its own save bar. */
  actionsClassName?: string;
}) {
  const dental = useDentalLook();

  if (dental) {
    return (
      <header className={cn('apple-hero mb-5 flex flex-col gap-4 rounded-[28px] px-5 py-5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-7 sm:py-6', className)}>
        <div className="flex min-w-0 items-center gap-4 sm:flex-[1_1_300px]">
          {Icon && (
            <span aria-hidden="true" className="apple-tile grid h-[52px] w-[52px] shrink-0 place-items-center rounded-[16px]">
              <Icon className="h-6 w-6" strokeWidth={1.9} />
            </span>
          )}
          <div className="min-w-0">
            {eyebrow && <div className="mb-1">{eyebrow}</div>}
            <h1 className="break-words text-[26px] font-bold leading-8 tracking-[-0.035em] sm:text-[30px] sm:leading-9">{title}</h1>
            {description && <p className="mt-1 text-[14px] leading-5 text-[#3F6B67]">{description}</p>}
          </div>
        </div>
        {actions && <div className={cn('flex w-fit max-w-full shrink-0 flex-wrap items-center gap-2 empty:hidden', actionsClassName)}>{actions}</div>}
      </header>
    );
  }

  return (
    <header
      className={cn(
        'relative mb-5 flex flex-col gap-4 overflow-hidden rounded-[26px] bg-[linear-gradient(115deg,#0F766E_0%,#0B84A5_55%,#3B82F6_100%)] px-5 py-5 text-white shadow-[0_20px_36px_-24px_rgba(8,110,150,0.85)] sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-6',
        className,
      )}
    >
      <span aria-hidden="true" className="pointer-events-none absolute -right-10 -top-20 h-48 w-48 rounded-full bg-white/[0.09]" />
      <span aria-hidden="true" className="pointer-events-none absolute -bottom-24 right-32 h-40 w-40 rounded-full bg-white/[0.07]" />
      <div className="relative flex min-w-0 items-center gap-4 sm:flex-[1_1_300px]">
        {Icon && (
          <span aria-hidden="true" className="grid h-[52px] w-[52px] shrink-0 place-items-center rounded-2xl bg-white/[0.18] ring-1 ring-inset ring-white/30">
            <Icon className="h-6 w-6" strokeWidth={1.9} />
          </span>
        )}
        <div className="min-w-0">
          {eyebrow && <div className="mb-1 [&_*]:!text-white/90">{eyebrow}</div>}
          <h1 className="break-words text-[23px] font-bold leading-8 tracking-[-0.02em] sm:text-[26px]">{title}</h1>
          {description && <p className="mt-0.5 text-[13.5px] leading-5 text-white/90 [&_a]:!text-white">{description}</p>}
        </div>
      </div>
      {actions && (
        <div className={cn('relative flex w-fit max-w-full shrink-0 flex-wrap items-center gap-2 rounded-[26px] bg-white p-1.5 text-cx-nav-ink shadow-[0_14px_24px_-16px_rgba(2,44,62,0.7)] empty:hidden', actionsClassName)}>{actions}</div>
      )}
    </header>
  );
}
