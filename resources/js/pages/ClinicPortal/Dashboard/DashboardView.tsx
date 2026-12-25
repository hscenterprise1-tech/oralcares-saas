import { useEffect, useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { CalendarRange, ChevronDown } from 'lucide-react';
import { BillDetailDialog } from '@/clinic/billing/BillDetailDialog';
import { clinicDisplayName, useClinicShared } from '@/clinic/context';
import { useLiveProps } from '@/clinic/live';
import { BranchSwitcher } from '@/clinic/shell/BranchSwitcher';
import { useDentalLook } from '@/clinic/ui/dental';
import { EmptyState, PermissionState } from '@/clinic/ui/states';
import { cn } from '@/lib/utils';
import { HospitalArt } from '@/pages/ClinicPortal/CommandCenter/hospital';
import { SetupChecklist } from '@/pages/ClinicPortal/CommandCenter/setup';
import { DayClosingDialog } from '@/pages/ClinicPortal/FrontDesk/components/DayClosingDialog';
import { Actions, EmptyWidget, FOCUS, isEmpty, Kpis, Skeleton, WidgetView } from './blocks';
import { DoctorsDialog, ExpenseDialog, PatientSearchDialog, QueueDialog, RangeDialog, UploadDialog } from './popups';
import type { ActionItem, DashboardProps, PopupName, Range, RowPopup, WidgetData, WidgetMeta } from './types';

/** How often the figures are re-read while the page is visible (one request at a time, paused when hidden). */
const LIVE_EVERY_MS = 30_000;

type Open = { name: PopupName } | { section: string; range: Range } | { row: RowPopup } | null;

/** The greeting, the clinic and the branch, in as little height as reads well. Dates and arranging live elsewhere. */
export function Header({ name, where, extra }: { name: string | null; where: string; extra?: ReactNode }) {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 60_000);

        return () => window.clearInterval(timer);
    }, []);
    const hour = now.getHours();
    const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
    const dental = useDentalLook();

    return (
        <header className={cn('relative isolate overflow-hidden rounded-[22px] px-4 py-3 sm:px-6 sm:py-4', dental ? 'apple-hero apple-greeting' : 'bg-[linear-gradient(115deg,#0F766E_0%,#0891B2_52%,#3B82F6_100%)] text-white')}>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2.5">
                <div className="min-w-0 flex-1 basis-[240px]">
                    <p className="text-[12px] font-semibold opacity-80">{now.toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' })}</p>
                    <h1 className="break-words text-[19px] font-bold leading-6 tracking-[-0.02em] sm:text-[24px] sm:leading-8">
                        {greeting}, {name?.trim() || 'there'}
                    </h1>
                    <p className="text-[12.5px] leading-4 opacity-90 sm:text-[13.5px] sm:leading-5">{where}</p>
                </div>
                <HospitalArt className="relative bottom-auto right-auto z-0 hidden h-[78px] w-[125px] shrink-0 lg:hidden xl:block" />
            </div>
            {/* The setup steps of a new clinic, close under the greeting. */}
            {extra && <div className="[&>button]:mt-2">{extra}</div>}
        </header>
    );
}

/** Which cards take the whole row: the wide ones, and a half card left without a neighbour. */
function spans(widgets: WidgetMeta[]): boolean[] {
    const full = widgets.map((widget) => widget.full);
    let alone: number | null = null;
    widgets.forEach((_, index) => {
        if (full[index]) {
            if (alone !== null) {
                full[alone] = true;
                alone = null;
            }

            return;
        }
        alone = alone === null ? index : null;
    });
    if (alone !== null) {
        full[alone] = true;
    }

    return full;
}

/**
 * The one Dashboard: the greeting, then each section with the widgets this member has. The server decides which
 * widgets those are and in what order; the page only draws them, and leaves out a section with nothing in it.
 */
export function DashboardView({ section_labels, layout, ranges, actions, widgets, popups, scope, numbers }: DashboardProps) {
    const { auth, clinic, portalLinks } = useClinicShared();
    const [open, setOpen] = useState<Open>(null);
    const live = numbers === undefined ? ['widgets', 'actions'] : ['widgets', 'actions', 'numbers'];
    useLiveProps(live, { pollMs: LIVE_EVERY_MS });

    const currency = 'INR';
    const where = scope.all_branches ? 'All branches' : scope.branch?.name;
    const kept = layout.filter((widget) => !widget.hidden);
    const setup = widgets?.setup_steps;
    const buttons = kept
        .map((widget) => actions[widget.id])
        .filter((item): item is Extract<WidgetData, { type: 'action' }> => item?.type === 'action');

    const close = () => {
        // A popup that may have changed something (a payment, an expense, an upload) re-reads the figures.
        const changed = open !== null && ('row' in open ? open.row.kind !== 'queue' : 'name' in open && ['expense', 'upload', 'closing'].includes(open.name));
        setOpen(null);
        if (changed) {
            router.reload({ only: live });
        }
    };
    const onPopup = (name: PopupName) => setOpen({ name });
    const onRow = (row: RowPopup) => setOpen({ row });
    const named = open && 'name' in open ? open.name : null;
    const row = open && 'row' in open ? open.row : null;

    /** The section's widgets that are shown: while loading, every one; after, those with something to draw. */
    const inSection = (section: string) => kept.filter((widget) => widget.section === section && widget.type !== 'setup' && (!widgets || widgets[widget.id]));

    return (
        <div className="space-y-4 pb-6 sm:space-y-5">
            <Header name={auth.user?.name ?? null} where={[clinic ? clinicDisplayName(clinic) : null, where].filter(Boolean).join(' · ')} extra={setup?.type === 'setup' ? <SetupChecklist steps={setup.steps} /> : null} />

            {scope.needs_branch && clinic && portalLinks && (
                <div className="apple-card flex flex-col gap-3 rounded-[24px] px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-[14px] text-[#6E6E73]">You work at several branches. Choose one to see its day.</p>
                    <BranchSwitcher clinic={clinic} links={portalLinks} variant="block" />
                </div>
            )}

            {layout.length === 0 ? (
                scope.needs_branch ? null : (
                    <PermissionState title="Nothing here yet" description="The Dashboard shows what your access allows. Ask the clinic owner if you need more." />
                )
            ) : (
                <>
                    {kept.length === 0 && <EmptyState title="Everything is hidden" description="Use Customize to bring your cards back." />}

                    {Object.entries(section_labels).map(([section, label]) => {
                        const items = section === 'quick_actions' ? [] : inSection(section);
                        if (section === 'quick_actions' ? buttons.length === 0 : items.length === 0) {
                            return null;
                        }
                        // Widgets with nothing in them follow the ones with something, a line each.
                        const bare = section === 'quick_actions' || section === 'kpi' || !widgets ? [] : items.filter((widget) => isEmpty(widgets[widget.id]));
                        const filled = items.filter((widget) => !bare.includes(widget));
                        const full = spans(filled);

                        return (
                            <section key={section} aria-label={label} data-section={section} className="space-y-2 sm:space-y-2.5">
                                <div className="flex min-h-9 flex-wrap items-center justify-between gap-2 px-1">
                                    <h2 className="text-[13px] font-bold uppercase tracking-[0.06em] text-[#475569]">{label}</h2>
                                    {/* The dates belong to the analyses of this section only. */}
                                    {ranges?.[section] && (
                                        <button type="button" onClick={() => setOpen({ section, range: ranges[section] })} aria-haspopup="dialog" aria-label={`Dates for ${label}: ${ranges[section].label}`} className={cn('inline-flex min-h-9 items-center gap-1.5 rounded-full bg-white px-3 text-[12.5px] font-bold text-[#0F4C5C] shadow-[0_1px_2px_rgba(16,24,40,0.08)] hover:bg-[#F0F9FA]', FOCUS)}>
                                            <CalendarRange className="h-3.5 w-3.5" aria-hidden="true" />
                                            {ranges[section].label}
                                            <ChevronDown className="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                    )}
                                </div>
                                {section === 'quick_actions' ? (
                                    <Actions items={buttons as (ActionItem & { id: string })[]} onPopup={onPopup} />
                                ) : section === 'kpi' ? (
                                    <Kpis widgets={items} data={widgets} currency={currency} />
                                ) : (
                                    <div className="grid grid-cols-1 items-stretch gap-3 sm:gap-4 md:grid-cols-2">
                                        {filled.map((widget, index) => {
                                            const data = widgets?.[widget.id];

                                            return (
                                                <div key={widget.id} data-widget={widget.id} id={widget.id === 'needs_attention' ? 'attention-title' : undefined} className={cn('min-w-0 [&>*]:h-full', full[index] && 'md:col-span-2')}>
                                                    {data ? <WidgetView widget={data} numbers={numbers} currency={currency} onRow={onRow} /> : <Skeleton widget={widget} />}
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                                {bare.length > 0 && (
                                    <ul className={cn('grid items-stretch gap-3 sm:gap-4', bare.length === 2 ? 'md:grid-cols-2' : bare.length === 3 ? 'md:grid-cols-3' : bare.length > 3 ? 'md:grid-cols-2 [&>:last-child:nth-child(odd)]:md:col-span-2' : '')}>
                                        {bare.map((widget) => (
                                            <li key={widget.id} data-widget={widget.id} data-empty="true" className="min-w-0 [&>*]:h-full">
                                                <EmptyWidget widget={widgets![widget.id]} />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        );
                    })}
                </>
            )}

            {named === 'search' && popups.patients && <PatientSearchDialog url={popups.patients} onClose={close} />}
            {named === 'doctors' && popups.doctors && <DoctorsDialog doctors={popups.doctors} onClose={close} />}
            {named === 'expense' && popups.expense && <ExpenseDialog expense={popups.expense} onClose={close} />}
            {named === 'closing' && popups.closing_url && <DayClosingDialog url={popups.closing_url} currency={currency} onClose={close} />}
            {named === 'upload' && popups.upload && <UploadDialog request={null} searchUrl={popups.patients} options={popups.upload} onClose={close} />}
            {open && 'section' in open && <RangeDialog section={open.section} range={open.range} onClose={() => setOpen(null)} />}
            {row?.kind === 'queue' && <QueueDialog queue={row} rowId={0} onClose={close} />}
            {row?.kind === 'bill' && popups.bill_url && <BillDetailDialog billId={row.id} url={popups.bill_url} onClose={close} />}
            {row?.kind === 'upload' && popups.upload && <UploadDialog request={row} searchUrl={popups.patients} options={popups.upload} onClose={close} />}
        </div>
    );
}
