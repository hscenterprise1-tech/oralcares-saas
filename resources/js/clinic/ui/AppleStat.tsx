import type { CSSProperties, ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/** The colour of the icon tile; the card itself is always white. */
const TILE = {
    blue: 'from-[#2563EB] to-[#4F46E5]',
    green: 'from-[#059669] to-[#047857]',
    amber: 'from-[#D97706] to-[#B45309]',
    violet: 'from-[#7C3AED] to-[#5B21B6]',
    rose: 'from-[#E11D48] to-[#BE185D]',
    slate: 'from-[#475569] to-[#334155]',
    teal: 'from-[#0F766E] to-[#0891B2]',
} as const;

export type AppleTone = keyof typeof TILE;

/**
 * The one count card of the dental portal: icon tile, what it counts, the figure, one line of detail. A link when it
 * opens a list, a button when it filters the page. On a phone it stacks (icon and label over the figure) so two fit a
 * row; from a tablet up it is a short, wide card with the icon beside the label, figure and detail, so a desktop page
 * of them takes a row or two rather than a screen.
 */
export function AppleStat({ tone, icon: Icon, label, sub, value, note, href, onClick, active, description, className, style, children }: {
    tone: AppleTone;
    icon?: LucideIcon;
    label: ReactNode;
    sub?: ReactNode;
    value: ReactNode;
    note?: ReactNode;
    href?: string | null;
    onClick?: () => void;
    active?: boolean;
    description?: string;
    className?: string;
    style?: CSSProperties;
    children?: ReactNode;
}) {
    const long = typeof value === 'string' && value.length > 8;
    const column = Icon ? 'md:col-start-2' : 'md:col-start-1';
    const body = (
        <>
            <span className="flex items-center gap-2.5 sm:gap-3 md:contents">
                {Icon ? (
                    <span aria-hidden="true" className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-[11px] bg-gradient-to-br text-white sm:h-11 sm:w-11 sm:rounded-[14px] md:col-start-1 md:row-start-1 md:row-span-3 md:h-10 md:w-10 md:self-start md:rounded-[13px]', TILE[tone])}>
                        <Icon className="h-4 w-4 sm:h-5 sm:w-5" strokeWidth={1.9} />
                    </span>
                ) : (
                    <span aria-hidden="true" className={cn('h-2.5 w-2.5 shrink-0 rounded-full bg-gradient-to-br md:hidden', TILE[tone])} />
                )}
                <span className={cn('min-w-0 md:row-start-1', column)}>
                    <span className="block text-[13px] font-bold leading-[17px] tracking-[-0.01em] sm:text-[14px] sm:leading-5 md:pr-4 md:text-[13px] md:leading-[17px]">{label}</span>
                    {sub && <span className="block text-[12px] leading-4 text-[#6E6E73]">{sub}</span>}
                </span>
                {href && <ArrowUpRight className="ml-auto hidden h-4 w-4 shrink-0 text-[#6E6E73] sm:block md:absolute md:right-3 md:top-3 md:h-3.5 md:w-3.5" aria-hidden="true" />}
            </span>
            <span className={cn('mt-2 block whitespace-nowrap font-bold leading-tight tracking-[-0.03em] tabular-nums sm:mt-3 md:row-start-2 md:mt-0.5', column, long ? 'text-[19px] sm:text-[22px] md:text-[21px]' : 'text-[24px] sm:text-[30px] md:text-[26px]')}>{value}</span>
            {note ? <span className={cn('mt-0.5 block text-[12px] leading-4 text-[#6E6E73] sm:mt-1 sm:text-[13px] md:row-start-3 md:mt-0 md:text-[12px]', column)}>{note}</span> : null}
            {children && <span className="mt-2 hidden flex-col gap-1 border-t sm:flex border-[#E5E5EA] pt-2 text-[12.5px] leading-[18px] text-[#3A3A3C] md:col-span-2 md:col-start-1 md:row-start-4">{children}</span>}
        </>
    );
    const classes = cn('apple-card relative flex min-w-0 flex-col rounded-[20px] p-3 text-left text-[#1D1D1F] sm:rounded-[22px] sm:p-4 md:grid md:grid-cols-[auto_minmax(0,1fr)] md:content-start md:items-start md:gap-x-3 md:rounded-[20px] md:px-3.5 md:py-3', !Icon && 'md:grid-cols-1', active && 'apple-card-on', className);

    if (onClick) {
        return (
            <button type="button" onClick={onClick} aria-pressed={active} aria-label={description && `${description}: ${String(value)}`} className={classes} style={style}>
                {body}
            </button>
        );
    }

    return href ? (
        <Link href={href} aria-label={description && `${description}: ${String(value)}`} className={classes} style={style}>
            {body}
        </Link>
    ) : (
        <div className={classes} style={style}>
            {body}
        </div>
    );
}
