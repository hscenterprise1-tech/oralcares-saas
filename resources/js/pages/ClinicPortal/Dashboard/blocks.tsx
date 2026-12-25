import { useCallback, useMemo, useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, ChevronDown, ChevronRight, TriangleAlert } from 'lucide-react';
import { useIntake } from '@/clinic/shell/IntakeContext';
import { AppleStat } from '@/clinic/ui/AppleStat';
import { BALANCED_GRID, balancedCells } from '@/clinic/ui/balanced';
import { formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { MonthTarget } from '@/pages/ClinicPortal/CommandCenter/month';
import { NumbersCard, type Numbers } from '@/pages/ClinicPortal/CommandCenter/numbers';
import { CallList } from '@/pages/ClinicPortal/CommandCenter/owner';
import { iconFor } from './icons';
import type { ActionItem, Kpi, ListRow, PopupName, RowPopup, Tone, WidgetData, WidgetMeta } from './types';

export const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4] focus-visible:ring-offset-2';

/** The gradient of an icon tile. */
export const TILE: Record<Tone, string> = {
    blue: 'from-[#2563EB] to-[#4F46E5]',
    green: 'from-[#059669] to-[#047857]',
    amber: 'from-[#D97706] to-[#B45309]',
    violet: 'from-[#7C3AED] to-[#5B21B6]',
    rose: 'from-[#E11D48] to-[#BE185D]',
    slate: 'from-[#475569] to-[#334155]',
    teal: 'from-[#0F766E] to-[#0891B2]',
};

const CHIP: Record<Tone, string> = {
    blue: 'bg-[#EFF6FF] text-[#1D4ED8]',
    green: 'bg-[#ECFDF5] text-[#047857]',
    amber: 'bg-[#FFFBEB] text-[#B45309]',
    violet: 'bg-[#F5F3FF] text-[#6D28D9]',
    rose: 'bg-[#FFF1F2] text-[#BE123C]',
    slate: 'bg-[#F1F5F9] text-[#334155]',
    teal: 'bg-[#F0FDFA] text-[#0F766E]',
};

/** A chart series: violet, teal and amber stay apart for colour-blind readers. */
const SERIES: Record<Tone, string> = {
    violet: '#7C3AED',
    teal: '#0891B2',
    amber: '#D97706',
    blue: '#2563EB',
    green: '#059669',
    rose: '#E11D48',
    slate: '#475569',
};

export interface BlockHandlers {
    currency: string;
    onPopup: (popup: PopupName) => void;
    onRow: (popup: RowPopup) => void;
}

function Tile({ icon, tone, className }: { icon: string; tone: Tone; className?: string }) {
    const Icon = iconFor(icon);

    return (
        <span aria-hidden="true" className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-[13px] bg-gradient-to-br text-white', TILE[tone], className)}>
            <Icon className="h-[18px] w-[18px]" strokeWidth={1.9} />
        </span>
    );
}

export function Chip({ tone, children }: { tone: Tone; children: ReactNode }) {
    return <span className={cn('inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-[11.5px] font-bold', CHIP[tone])}>{children}</span>;
}

/*
 * Figures and buttons: two to a row on a phone or small tablet, three on a laptop, four on a wide desktop. A last row
 * with fewer cards stretches to fill it.
 */
const ACTION_CELL = '';

/** Buttons shown before "More": two rows of them, whatever the screen. */
const FIRST = 4;
const FIRST_LG = 6;
const FIRST_XL = 8;

/** Rows of a list a phone shows before "Show all". */
const PHONE_ROWS = 4;

/** Key figures, each opening its list. A widget still on its way holds its place. */
export function Kpis({ widgets, data, currency }: { widgets: WidgetMeta[]; data: Record<string, WidgetData> | undefined; currency: string }) {
    // While the figures are on their way each holds its place; after, only those with something to draw, in even rows.
    const shown = data ? widgets.filter((widget) => data[widget.id]) : widgets;
    const cells = balancedCells(shown.length);

    return (
        <ul aria-label="Key figures" className={BALANCED_GRID}>
            {shown.map((widget, index) => {
                const item = data?.[widget.id];

                return (
                    <li key={widget.id} data-widget={data ? widget.id : undefined} className={cn('min-w-0', cells[index])}>
                        {!data ? <div aria-label={`Loading ${widget.name}`} className="h-full min-h-[118px] animate-pulse rounded-[22px] bg-white motion-reduce:animate-none sm:min-h-[128px] md:min-h-[84px]" /> : item?.type === 'kpi' ? <Figure item={item} currency={currency} /> : <Failed title={widget.name} />}
                    </li>
                );
            })}
        </ul>
    );
}

function Figure({ item, currency }: { item: Kpi; currency: string }) {
    return (
        <AppleStat
            tone={item.tone}
            icon={iconFor(item.icon)}
            label={item.label}
            value={item.format === 'money' ? formatMoney(item.value, currency) : formatNumber(item.value)}
            note={item.note}
            href={item.href}
            description={item.label}
            className="h-full min-h-[118px] sm:min-h-[128px] md:min-h-0"
        />
    );
}

export function Actions({ items, onPopup }: { items: (ActionItem & { id: string })[]; onPopup: BlockHandlers['onPopup'] }) {
    const intake = useIntake();
    const [all, setAll] = useState(false);
    const shown = items.filter((item) => !item.intake || (intake.available && (item.intake !== 'new' || intake.canRegister)));
    const classes = cn('apple-card flex min-h-[56px] min-w-0 items-center gap-2 rounded-[18px] px-2.5 py-2 text-left text-[13px] font-bold leading-4 text-[#1D1D1F] hover:-translate-y-0.5 sm:min-h-[60px] sm:gap-3 sm:px-3 sm:text-[13.5px]', FOCUS);

    if (shown.length === 0) {
        return null;
    }

    return (
        <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-3 xl:grid-cols-4">
            {shown.map((item, index) => {
                const body = (
                    <>
                        <Tile icon={item.icon} tone={item.tone} className="h-8 w-8 rounded-[11px] sm:h-10 sm:w-10 sm:rounded-[13px]" />
                        <span className="min-w-0 flex-1 break-words">{item.label}</span>
                    </>
                );
                // Past the first two rows of each screen size a button waits behind "More".
                const later = index >= FIRST_XL ? 'hidden' : index >= FIRST_LG ? 'hidden xl:flex' : index >= FIRST ? 'hidden lg:flex' : null;
                const cell = cn(classes, ACTION_CELL, !all && later);

                return item.href && !item.popup && !item.intake ? (
                    <Link key={item.id} href={item.href} data-widget={item.id} className={cell}>
                        {body}
                    </Link>
                ) : (
                    <button
                        key={item.id}
                        type="button"
                        data-widget={item.id}
                        className={cell}
                        onClick={() => {
                            if (item.intake) {
                                intake.open(item.intake);
                            } else if (item.popup) {
                                onPopup(item.popup);
                            }
                        }}
                    >
                        {body}
                    </button>
                );
            })}
            {shown.length > FIRST && (
                <button type="button" aria-expanded={all} onClick={() => setAll(!all)} className={cn('col-span-full flex min-h-11 items-center justify-center gap-1.5 rounded-full text-[13px] font-bold text-[#0F4C5C] hover:bg-white', shown.length <= FIRST_LG && 'lg:hidden', shown.length > FIRST_LG && shown.length <= FIRST_XL && 'xl:hidden', FOCUS)}>
                    {all ? 'Fewer actions' : 'More actions'}
                    <ChevronDown className={cn('h-4 w-4', all && 'rotate-180')} aria-hidden="true" />
                </button>
            )}
        </div>
    );
}

/** A dashboard card, as tall as what it holds. From a tablet up a long list scrolls inside it. */
function Card({ title, icon, tone, href, count, children, fit }: { title: string; icon: string; tone: Tone; href?: string | null; count?: number | null; children: ReactNode; fit?: boolean }) {
    return (
        <section aria-label={title} className={cn('apple-card flex min-w-0 flex-col rounded-[22px] p-3.5 text-[#1D1D1F] sm:p-4', fit ? 'md:max-h-[440px]' : 'md:max-h-[360px]')}>
            <header className="flex items-center gap-3 pb-3">
                <Tile icon={icon} tone={tone} />
                <h2 className="min-w-0 flex-1 text-[15px] font-bold leading-5 tracking-[-0.01em]">{title}</h2>
                {count !== undefined && count !== null && <Chip tone={tone}>{formatNumber(count)}</Chip>}
                {href && (
                    <Link href={href} aria-label={`Open ${title}`} className={cn('grid h-11 w-11 shrink-0 place-items-center rounded-full text-[#6E6E73] hover:bg-[#F1F5F9]', FOCUS)}>
                        <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
                    </Link>
                )}
            </header>
            {children}
        </section>
    );
}

/** Whether a widget has nothing to show, so it is drawn as one line. */
export function isEmpty(widget: WidgetData): boolean {
    switch (widget.type) {
        case 'list':
        case 'table':
        case 'bars':
            return widget.rows.length === 0;
        case 'chart':
            return widget.points.every((point) => widget.series.every((series) => Number(point[series.key] ?? 0) === 0));
        default:
            return false;
    }
}

/** A widget with nothing in it: its name, why, and the way to its page. */
export function EmptyWidget({ widget }: { widget: WidgetData }) {
    if (widget.type !== 'list' && widget.type !== 'table' && widget.type !== 'bars' && widget.type !== 'chart') {
        return null;
    }
    const href = widget.type === 'chart' ? null : widget.href;
    const body = (
        <>
            <Tile icon={widget.icon} tone={widget.tone} className="h-8 w-8 rounded-[11px] opacity-90" />
            <span className="min-w-0 flex-1">
                <span className="block text-[13.5px] font-bold leading-[18px]">{widget.title}</span>
                <span className="block text-[12px] leading-4 text-[#5B6470]">{widget.type === 'chart' ? 'Nothing was recorded in these dates.' : widget.empty}</span>
            </span>
            {href && <ArrowUpRight className="h-4 w-4 shrink-0 text-[#6E6E73]" aria-hidden="true" />}
        </>
    );
    const classes = 'apple-card flex h-full min-h-[60px] items-center gap-3 rounded-[18px] px-3 py-2.5 text-[#1D1D1F]';

    return href ? (
        <Link href={href} aria-label={`${widget.title}: ${widget.type === 'chart' ? '' : widget.empty}`} className={cn(classes, FOCUS)}>
            {body}
        </Link>
    ) : (
        <div className={classes}>{body}</div>
    );
}

/** On a phone a long list shows its first rows, and the rest on asking. */
function ShowAll({ total, shown, onToggle }: { total: number; shown: boolean; onToggle: () => void }) {
    return total > PHONE_ROWS ? (
        <button type="button" aria-expanded={shown} onClick={onToggle} className={cn('flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full text-[13px] font-bold text-[#0F766E] hover:bg-[#F0F9FA] md:hidden', FOCUS)}>
            {shown ? 'Show less' : `Show all ${total}`}
            <ChevronDown className={cn('h-4 w-4', shown && 'rotate-180')} aria-hidden="true" />
        </button>
    ) : null;
}

/** A row that opens its page or popup; plain text when it does neither. */
function RowFrame({ href, popup, onRow, className, children }: { href?: string | null; popup?: RowPopup | null; onRow: BlockHandlers['onRow']; className: string; children: ReactNode }) {
    const active = cn(className, 'hover:bg-[#F0F9FA]', FOCUS);

    if (popup) {
        return (
            <button type="button" onClick={() => onRow(popup)} className={cn(active, 'w-full text-left')}>
                {children}
            </button>
        );
    }

    return href ? (
        <Link href={href} className={active}>
            {children}
        </Link>
    ) : (
        <div className={className}>{children}</div>
    );
}

function ListBody({ rows, currency, onRow }: { rows: ListRow[]; currency: string; onRow: BlockHandlers['onRow'] }) {
    const [all, setAll] = useState(false);

    return (
        <ul className="-mx-1 min-h-0 flex-1 overflow-y-auto overscroll-contain px-1">
            {rows.map((row, index) => (
                <li key={row.id} className={cn('border-b border-[#EEF2F6] last:border-0', !all && index >= PHONE_ROWS && 'hidden md:list-item')}>
                    <RowFrame href={row.href} popup={row.popup} onRow={onRow} className="flex min-h-[52px] items-center gap-3 rounded-xl px-2 py-2">
                        <span className="min-w-0 flex-1 break-words">
                            <span className="block text-[13.5px] font-semibold leading-[18px]">{row.primary}</span>
                            {row.secondary && <span className="block text-[12px] leading-4 text-[#6E6E73]">{row.secondary}</span>}
                        </span>
                        <span className="flex shrink-0 flex-col items-end gap-1 sm:flex-row sm:items-center sm:gap-3">
                            {row.value !== undefined && row.value !== null && (
                                <span className="text-[13.5px] font-bold tabular-nums">{row.money ? formatMoney(Number(row.value), currency) : row.value}</span>
                            )}
                            {row.badge && <Chip tone={row.tone ?? 'slate'}>{row.badge}</Chip>}
                        </span>
                        {(row.href || row.popup) && <ChevronRight className="h-4 w-4 shrink-0 text-[#94A3B8]" aria-hidden="true" />}
                    </RowFrame>
                </li>
            ))}
            <li className="md:hidden">
                <ShowAll total={rows.length} shown={all} onToggle={() => setAll(!all)} />
            </li>
        </ul>
    );
}

function TableBody({ block, currency, onRow }: { block: Extract<WidgetData, { type: 'table' }>; currency: string; onRow: BlockHandlers['onRow'] }) {
    const cell = (value: string | number | null | undefined, money?: boolean) => (money ? formatMoney(Number(value ?? 0), currency) : (value ?? '—'));
    const [first, ...rest] = block.columns;
    const [all, setAll] = useState(false);

    return (
        <div className="min-h-0 flex-1 overflow-auto overscroll-contain">
            <table className="hidden w-full text-left text-[13px] md:table">
                <thead className="sticky top-0 bg-white">
                    <tr className="border-b border-[#E2E8F0] text-[11.5px] uppercase tracking-wide text-[#64748B]">
                        {block.columns.map((column) => (
                            <th key={column.key} scope="col" className={cn('whitespace-nowrap px-2 py-2 font-bold', column.money && 'text-right')}>
                                {column.label}
                            </th>
                        ))}
                        <th scope="col" className="w-8">
                            <span className="sr-only">Open</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {block.rows.map((row) => (
                        <tr key={row.id} className={cn('border-b border-[#EEF2F6] last:border-0', (row.popup || row.href) && 'hover:bg-[#F0F9FA]')}>
                            {block.columns.map((column, index) => (
                                <td key={column.key} className={cn('px-2 py-2.5', column.money && 'text-right font-semibold tabular-nums', index === 0 && 'font-semibold')}>
                                    {cell(row.cells[column.key], column.money)}
                                </td>
                            ))}
                            <td className="pr-1 text-right">
                                {row.popup ? (
                                    <button type="button" onClick={() => row.popup && onRow(row.popup)} aria-label={`Open ${String(row.cells[first.key] ?? '')}`} className={cn('grid h-9 w-9 place-items-center rounded-full text-[#0F766E] hover:bg-[#CCFBF1]', FOCUS)}>
                                        <ChevronRight className="h-4 w-4" aria-hidden="true" />
                                    </button>
                                ) : row.href ? (
                                    <Link href={row.href} aria-label={`Open ${String(row.cells[first.key] ?? '')}`} className={cn('grid h-9 w-9 place-items-center rounded-full text-[#0F766E] hover:bg-[#CCFBF1]', FOCUS)}>
                                        <ChevronRight className="h-4 w-4" aria-hidden="true" />
                                    </Link>
                                ) : null}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {/* On a phone each row is a small card: the first column as its name, the rest beneath. */}
            <ul className="space-y-2 md:hidden">
                {block.rows.map((row, index) => (
                    <li key={row.id} className={cn(!all && index >= PHONE_ROWS - 1 && 'hidden')}>
                        <RowFrame href={row.href} popup={row.popup} onRow={onRow} className="block rounded-2xl border border-[#E2E8F0] px-3 py-2.5">
                            <span className="block text-[14px] font-bold">{cell(row.cells[first.key], first.money)}</span>
                            <span className="mt-1 grid grid-cols-3 gap-x-2.5 gap-y-1">
                                {rest.map((column) => (
                                    <span key={column.key} className="min-w-0 text-[12.5px]">
                                        <span className="block text-[11px] text-[#64748B]">{column.label}</span>
                                        <span className="block break-words font-semibold">{cell(row.cells[column.key], column.money)}</span>
                                    </span>
                                ))}
                            </span>
                        </RowFrame>
                    </li>
                ))}
                {block.rows.length >= PHONE_ROWS && (
                    <li>
                        <button type="button" aria-expanded={all} onClick={() => setAll(!all)} className={cn('flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full text-[13px] font-bold text-[#0F766E] hover:bg-[#F0F9FA]', FOCUS)}>
                            {all ? 'Show less' : `Show all ${block.rows.length}`}
                            <ChevronDown className={cn('h-4 w-4', all && 'rotate-180')} aria-hidden="true" />
                        </button>
                    </li>
                )}
            </ul>
        </div>
    );
}

function BarsBody({ block, currency }: { block: Extract<WidgetData, { type: 'bars' }>; currency: string }) {
    const top = Math.max(1, ...block.rows.map((row) => row.value));

    return (
        <ul className="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain">
            {block.rows.map((row) => {
                const body = (
                    <>
                        <span className="flex items-baseline justify-between gap-3 text-[13px]">
                            <span className="min-w-0 break-words font-semibold">{row.label}</span>
                            <span className="shrink-0 font-bold tabular-nums">{row.money ?? block.money ? formatMoney(row.value, currency) : formatNumber(row.value)}</span>
                        </span>
                        <span aria-hidden="true" className="mt-1 block h-1.5 overflow-hidden rounded-full bg-[#EEF2F6]">
                            <span className={cn('block h-full rounded-full bg-gradient-to-r', TILE[block.tone])} style={{ width: `${(Math.max(0, row.value) / top) * 100}%` }} />
                        </span>
                        {row.note && <span className="mt-1 block text-[11.5px] text-[#6E6E73]">{row.note}</span>}
                    </>
                );

                return (
                    <li key={row.label}>
                        {row.href ? (
                            <Link href={row.href} className={cn('block rounded-xl px-1 py-1 hover:bg-[#F0F9FA]', FOCUS)}>
                                {body}
                            </Link>
                        ) : (
                            <div className="px-1 py-0.5">{body}</div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

/** At most `limit` columns: neighbouring dates are added up, the newest group always whole. */
function grouped(block: Extract<WidgetData, { type: 'chart' }>, limit: number): Extract<WidgetData, { type: 'chart' }> {
    const size = Math.ceil(block.points.length / limit);
    if (size <= 1) {
        return block;
    }
    const points = [];
    for (let end = block.points.length; end > 0; end -= size) {
        const days = block.points.slice(Math.max(0, end - size), end);
        const point: { label: string } & Record<string, string | number> = {
            label: days.length > 1 ? `${days[0].label} – ${days[days.length - 1].label}` : days[0].label,
            short: days[0].label,
        };
        for (const series of block.series) {
            point[series.key] = days.reduce((total, day) => total + Number(day[series.key] ?? 0), 0);
        }
        points.unshift(point);
    }

    return { ...block, points };
}

/** Columns side by side for each day or month, with the figures of the pointed one and a table of them all. */
function Chart({ block: data, currency }: { block: Extract<WidgetData, { type: 'chart' }>; currency: string }) {
    const [table, setTable] = useState(false);
    const [picked, setPicked] = useState<number | null>(null);
    const [width, setWidth] = useState(0);
    const measure = useCallback((element: HTMLDivElement | null) => {
        if (!element) {
            return;
        }
        const observer = new ResizeObserver(([entry]) => setWidth(entry.contentRect.width));
        observer.observe(element);

        return () => observer.disconnect();
    }, []);
    // A column needs about this much room to be read and pointed at.
    const block = useMemo(() => grouped(data, width === 0 ? data.points.length : Math.max(1, Math.floor(width / (data.series.length * 5 + 6)))), [data, width]);
    const format = (value: number) => (block.money ? formatMoney(value, currency) : formatNumber(value));
    const value = (point: Record<string, string | number>, key: string) => Number(point[key] ?? 0);
    const top = Math.max(1, ...block.points.flatMap((point) => block.series.map((series) => value(point, series.key))));
    const every = Math.ceil(block.points.length / (width > 0 && width < 500 ? 4 : 8));
    const shown = picked !== null ? block.points[picked] : null;

    return (
        <section aria-label={block.title} className="apple-card rounded-[24px] p-4 text-[#1D1D1F]">
            <header className="flex flex-wrap items-center gap-3 pb-3">
                <Tile icon={block.icon} tone={block.tone} />
                <div className="min-w-0 flex-1">
                    <h2 className="text-[15px] font-bold leading-5">{block.title}</h2>
                    {block.note && <p className="text-[12px] text-[#6E6E73]">{block.note}</p>}
                </div>
                <button type="button" aria-pressed={table} onClick={() => setTable(!table)} className={cn('min-h-11 rounded-full border border-[#E2E8F0] px-3.5 text-[12.5px] font-bold hover:bg-[#F8FAFC]', FOCUS)}>
                    {table ? 'Show chart' : 'Show table'}
                </button>
            </header>
            {table ? (
                <div className="max-h-[280px] overflow-auto">
                    <table className="w-full text-left text-[13px]">
                        <thead className="sticky top-0 bg-white">
                            <tr className="border-b border-[#E2E8F0] text-[11.5px] uppercase text-[#64748B]">
                                <th scope="col" className="px-2 py-2">
                                    Date
                                </th>
                                {block.series.map((series) => (
                                    <th key={series.key} scope="col" className="px-2 py-2 text-right">
                                        {series.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {block.points.map((point) => (
                                <tr key={point.label} className="border-b border-[#EEF2F6] last:border-0">
                                    <th scope="row" className="px-2 py-1.5 font-semibold">
                                        {point.label}
                                    </th>
                                    {block.series.map((series) => (
                                        <td key={series.key} className="px-2 py-1.5 text-right tabular-nums">
                                            {format(value(point, series.key))}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <>
                    <div className="flex min-h-[22px] flex-wrap items-center gap-x-4 gap-y-1 text-[12.5px]">
                        <span className="font-bold">{shown ? shown.label : `Highest ${format(top)}`}</span>
                        {(shown || block.series.length > 1) &&
                            block.series.map((series) => (
                                <span key={series.key} className="inline-flex items-center gap-1.5 text-[#3A3A3C]">
                                    <span aria-hidden="true" className="h-2.5 w-2.5 rounded-[3px]" style={{ background: SERIES[series.tone] }} />
                                    {series.label}
                                    {shown && <b className="tabular-nums">{format(value(shown, series.key))}</b>}
                                </span>
                            ))}
                    </div>
                    <div ref={measure} className="mt-3" onMouseLeave={() => setPicked(null)}>
                        <div className="flex h-[150px] items-stretch gap-1 sm:h-[220px]">
                            {block.points.map((point, index) => (
                                <button
                                    key={point.label}
                                    type="button"
                                    onMouseEnter={() => setPicked(index)}
                                    onFocus={() => setPicked(index)}
                                    onClick={() => setPicked(index)}
                                    aria-label={`${point.label}: ${block.series.map((series) => `${series.label} ${format(value(point, series.key))}`).join(', ')}`}
                                    className={cn('flex min-w-0 flex-1 flex-col justify-end rounded-lg', picked === index && 'bg-[#F1F5F9]', FOCUS)}
                                >
                                    <span className="flex flex-1 items-end justify-center gap-[2px] border-b border-[#CBD5E1]">
                                        {block.series.map((series) => (
                                            <span
                                                key={series.key}
                                                className="w-full max-w-[18px] rounded-t-[4px]"
                                                style={{ height: `${(Math.max(0, value(point, series.key)) / top) * 100}%`, background: SERIES[series.tone] }}
                                            />
                                        ))}
                                    </span>
                                    <span aria-hidden="true" className="relative block h-5">
                                        {index % every === 0 && <span className={cn('absolute top-1 whitespace-nowrap text-[10.5px] text-[#64748B]', index === 0 ? 'left-0' : 'left-1/2 -translate-x-1/2')}>{String(point.short ?? point.label)}</span>}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </div>
                </>
            )}
        </section>
    );
}

function Failed({ title }: { title: string }) {
    return (
        <div role="alert" className="apple-card flex h-full min-h-[112px] items-center gap-3 rounded-[24px] p-4">
            <span aria-hidden="true" className="grid h-10 w-10 shrink-0 place-items-center rounded-[13px] bg-[#FFF1F2] text-[#BE123C]">
                <TriangleAlert className="h-5 w-5" />
            </span>
            <p className="text-[13.5px]">
                <b className="block">{title}</b>
                Could not be loaded. Reload the page to try again.
            </p>
        </div>
    );
}

/** A card holding its place while its data is on the way. */
export function Skeleton({ widget }: { widget: WidgetMeta }) {
    return (
        <div aria-label={`Loading ${widget.name}`} className="min-h-[200px] animate-pulse rounded-[22px] bg-white p-4 motion-reduce:animate-none">
            <div className="flex items-center gap-3">
                <span className="h-10 w-10 rounded-[13px] bg-[#EEF2F6]" />
                <span className="h-4 w-40 max-w-[50%] rounded-full bg-[#EEF2F6]" />
            </div>
            <div className="mt-5 space-y-3">
                {[0, 1, 2, 3].map((line) => (
                    <div key={line} className="h-10 rounded-xl bg-[#F4F6F8]" />
                ))}
            </div>
        </div>
    );
}

/** One widget below the figures. */
export function WidgetView({ widget, numbers, currency, onRow }: { widget: WidgetData; numbers?: Numbers | null; currency: string; onRow: BlockHandlers['onRow'] }) {
    switch (widget.type) {
        case 'chart':
            return <Chart block={widget} currency={currency} />;
        case 'error':
            return <Failed title={widget.title} />;
        case 'month_money':
            return <MonthTarget money={widget.money} />;
        case 'numbers':
            return numbers ? <NumbersCard numbers={numbers} /> : null;
        case 'callbacks':
            return (
                <Card title={widget.title} icon={widget.icon} tone={widget.tone}>
                    <div className="min-h-0 flex-1 overflow-y-auto">
                        <CallList callbacks={widget.callbacks} />
                    </div>
                </Card>
            );
        case 'dental':
            return (
                <Card title={widget.title} icon={widget.icon} tone={widget.tone} href={widget.href}>
                    <ul className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto">
                        {widget.cases.map((item, index) => (
                            <li key={item.key} className={cn('flex items-center justify-between gap-3 rounded-2xl bg-gradient-to-br px-4 py-4 text-white', [TILE.violet, TILE.teal, TILE.amber][index % 3])}>
                                <span className="text-[14px] font-semibold">{item.label}</span>
                                <span className="text-[26px] font-bold tabular-nums leading-none">{formatNumber(item.count)}</span>
                            </li>
                        ))}
                    </ul>
                </Card>
            );
        case 'stats':
            return (
                <Card title={widget.title} icon={widget.icon} tone={widget.tone} href={widget.href} fit>
                    <ul className="flex flex-wrap gap-2.5">
                        {widget.items.map((item) => (
                            <li key={item.key} className="min-w-0 grow basis-[calc(50%-5px)] rounded-2xl bg-[#F8FAFC] px-3 py-2.5 lg:basis-[calc(25%-8px)]">
                                <RowFrame href={item.href} onRow={onRow} className="block rounded-xl">
                                    <span className="block text-[12px] font-semibold text-[#6E6E73]">{item.label}</span>
                                    <span className="mt-1 block break-words text-[19px] font-bold leading-tight tabular-nums sm:text-[22px]">{item.format === 'money' ? formatMoney(item.value, currency) : formatNumber(item.value)}</span>
                                    {item.note && <span className="block text-[11.5px] text-[#6E6E73]">{item.note}</span>}
                                </RowFrame>
                            </li>
                        ))}
                    </ul>
                </Card>
            );
        case 'list':
            return (
                <Card title={widget.title} icon={widget.icon} tone={widget.tone} href={widget.href} count={widget.total}>
                    <ListBody rows={widget.rows} currency={currency} onRow={onRow} />
                </Card>
            );
        case 'table':
            return (
                <Card title={widget.title} icon={widget.icon} tone={widget.tone} href={widget.href} count={widget.rows.length || null} fit>
                    <TableBody block={widget} currency={currency} onRow={onRow} />
                </Card>
            );
        case 'bars':
            return (
                <Card title={widget.title} icon={widget.icon} tone={widget.tone} href={widget.href}>
                    <BarsBody block={widget} currency={currency} />
                </Card>
            );
        default:
            // Figures and buttons are drawn by `Kpis` and `Actions`; setup steps sit in the greeting.
            return null;
    }
}
