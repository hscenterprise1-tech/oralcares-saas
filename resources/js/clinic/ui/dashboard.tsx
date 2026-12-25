import { useDentalLook } from './dental';
import { AppleStat } from './AppleStat';
import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowRight, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * The cards of every Clinic dashboard, one family: the same radius, icon tile, label and big figure. What differs is
 * the fill, and it says what the card is about:
 * pastel = the state of clinical work (blue information, amber waiting, violet in progress, green done, rose late or
 * missed); saturated = money and other headline figures.
 */

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4] focus-visible:ring-offset-2';
const LIFT = 'transition-[transform,box-shadow] duration-200 hover:-translate-y-0.5 motion-reduce:transition-none motion-reduce:hover:translate-y-0';

/** The white container the pastel cards and lists sit in. */
export const DASH_SURFACE = 'rounded-[24px] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]';

export type StatusTone = 'info' | 'warning' | 'progress' | 'done' | 'critical' | 'neutral';

const STATUS: Record<StatusTone, string> = {
    info: 'bg-[#DBEAFE] text-[#1E40AF]',
    warning: 'bg-[#FEF3C7] text-[#92400E]',
    progress: 'bg-[#EDE9FE] text-[#5B21B6]',
    done: 'bg-[#DCFCE7] text-[#166534]',
    critical: 'bg-[#FFE4E6] text-[#9F1239]',
    neutral: 'bg-[#EEF2F7] text-[#334155]',
};

export type SolidTone = 'money' | 'spent' | 'left' | 'owed';

const SOLID: Record<SolidTone, [string, string]> = {
    money: ['#059669', '#047857'],
    spent: ['#E11D48', '#BE185D'],
    left: ['#2563EB', '#4F46E5'],
    owed: ['#C2610C', '#B45309'],
};

function Tile({ icon: Icon, className }: { icon: LucideIcon; className: string }) {
    return (
        <span className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-2xl', className)}>
            <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
    );
}

/** A pastel card: the state of something clinical. `onClick` makes it a filter (`active` while picked), `href` a link. */
export function StatusCard({ tone, icon, label, value, note, href, onClick, active }: { tone: StatusTone; icon?: LucideIcon; label: string; value: string | number; note?: ReactNode; href?: string | null; onClick?: () => void; active?: boolean }) {
    if (useDentalLook()) {
        const tones = { info: 'blue', warning: 'amber', progress: 'violet', done: 'green', critical: 'rose', neutral: 'slate' } as const;

        return <AppleStat tone={tones[tone]} icon={icon} label={label} value={value} note={note} href={href} onClick={onClick} active={active} />;
    }

    const body = (
        <>
            <span className="flex items-center gap-2.5">
                {icon && <Tile icon={icon} className="bg-white/70" />}
                <span className="min-w-0 text-[14px] font-semibold leading-[18px]">{label}</span>
            </span>
            <span className="mt-3 block break-words text-[32px] font-bold leading-none tracking-[-0.02em] tabular-nums">{value}</span>
            {note && <span className="mt-2 block text-[12.5px] leading-4 text-[#334155]">{note}</span>}
        </>
    );
    const classes = cn('flex min-w-0 flex-col rounded-[20px] p-4 text-left', STATUS[tone]);

    if (onClick) {
        return (
            <button type="button" onClick={onClick} aria-pressed={active} className={cn(classes, LIFT, 'hover:shadow-md', FOCUS, active && 'ring-2 ring-[#0F766E] ring-offset-2')}>
                {body}
            </button>
        );
    }

    return href ? (
        <Link href={href} className={cn(classes, LIFT, 'hover:shadow-md', FOCUS)}>
            {body}
        </Link>
    ) : (
        <div className={classes}>{body}</div>
    );
}

/** A saturated card: money. Its lines of detail sit under a rule, "See details" at the foot when it opens a list. */
export function SolidCard({ tone, icon, label, value, href, children }: { tone: SolidTone; icon: LucideIcon; label: string; value: string; href?: string | null; children: ReactNode }) {
    const dental = useDentalLook();
    const [from, to] = SOLID[tone];

    if (dental) {
        const tones = { money: 'green', spent: 'rose', left: 'blue', owed: 'amber' } as const;

        return (
            <AppleStat tone={tones[tone]} icon={icon} label={label} value={value} href={href}>
                {children}
            </AppleStat>
        );
    }

    const body = (
        <>
            <span className="flex items-center gap-2.5">
                <Tile icon={icon} className="bg-white/25" />
                <span className="min-w-0 text-[14px] font-semibold leading-[18px]">{label}</span>
            </span>
            <span className="mt-3 block whitespace-nowrap text-[30px] font-bold leading-none tracking-[-0.03em] tabular-nums sm:text-[32px]">{value}</span>
            <span className="mt-3 flex flex-1 flex-col gap-1 border-t border-white/30 pt-3 text-[13px] leading-5">{children}</span>
            {href && (
                <span className="mt-3 flex items-center gap-1.5 text-[13px] font-semibold">
                    See details <ArrowRight className="h-4 w-4" aria-hidden="true" />
                </span>
            )}
        </>
    );
    const classes = 'flex min-w-0 flex-col rounded-[24px] p-4 text-white';
    const style = { background: `linear-gradient(140deg, ${from}, ${to})`, boxShadow: `0 18px 28px -22px ${to}` };

    return href ? (
        <Link href={href} className={cn(classes, LIFT, FOCUS)} style={style}>
            {body}
        </Link>
    ) : (
        <div className={classes} style={style}>
            {body}
        </div>
    );
}
