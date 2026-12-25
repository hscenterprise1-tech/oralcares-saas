import React from "react";
import { Link, router } from "@inertiajs/react";
import { useCanReach } from "@/pages/Company/design/useCanReach";
import {
    ArrowUpRight,
    CheckCircle2,
    Gauge,
    Headset,
    IndianRupee,
    PiggyBank,
    Repeat,
    Target,
    TrendingDown,
    TrendingUp,
    Users,
    Wallet,
} from "lucide-react";
import type { LucideIcon } from "lucide-react";
import {
    CompanyShell,
    CrmButton,
    CrmDatePicker,
    CrmCard,
    CrmEmpty,
    CrmStatCard,
    CrmFactTile,
    CrmMiniTile,
    CrmTitledCard,
    CrmDelta,
    inkOf,
    washStyle,
} from "@/pages/Company/design";

/**
 * The dashboard of the person who runs the company.
 *
 * Read top to bottom, it answers four questions in the order they are asked:
 * how is the company, what needs me, what is the money doing, and are customers,
 * sales and the team on track. Day-to-day lists — a rep's agenda, the funnel
 * stage by stage, message counts — live on their own pages and are not repeated
 * here. A block the reader may not open is not sent, so it is never drawn.
 *
 * Colour is spent on meaning. The hero and the revenue panel carry the page's
 * two gradients; "Needs you" takes its colour from how urgent each item is;
 * green, amber and red appear only where something is well, watched or wrong.
 * Every other surface is white, so the eye lands on the few things that matter.
 */

interface Kpi {
    key: string;
    label: string;
    value: number;
    format: "money" | "number";
    change: number | null;
    caption: string;
    href: string;
}

interface QueueItem {
    key: string;
    title: string;
    count: number;
    value: number;
    severity: "high" | "medium" | "low";
    description: string;
    href: string | null;
}

interface DashboardData {
    user: { name: string };
    period: {
        key: string;
        label: string;
        options: Array<{ value: string; label: string }>;
        /** The first and last day of the period every figure follows, as YYYY-MM-DD. */
        from: string;
        to: string;
        /** Today, the last day a custom range may end on. */
        today: string;
        /** Why a range that was asked for is not the one shown; null when nothing was wrong. */
        notice: string | null;
    };
    kpis: Kpi[];
    queue: QueueItem[];
    finance: {
        months: Array<{ label: string; value: number }>;
        collected: number;
        spent: number;
        net: number;
        burn: number;
    } | null;
    growth: {
        mrr: number;
        arr: number;
        mrr_change: number | null;
        joined: number;
        left: number;
        renewed: number;
    } | null;
    collections: {
        count: number;
        amount: number;
        late: number;
        late_amount: number;
    } | null;
    sales: {
        new_leads: number;
        won: number;
        won_value: number;
        marketing_leads: number;
    };
    customers: {
        accounts: number;
        renewals_due_30: number;
        renewals_due_value: number;
        may_leave: number;
        in_onboarding: number;
    } | null;
    operations: {
        support?: {
            open: number;
            opened: number;
            resolved: number;
            href: string;
        };
        people?: {
            active: number;
            on_leave_today: number;
            leave_pending: number | null;
            href: string;
        };
    } | null;
    pulse: {
        verdict: string;
        tone: "good" | "watch" | "bad";
        departments: Array<{
            key: string;
            name: string;
            figure: string;
            caption: string;
            tone: "good" | "watch" | "bad";
            note: string;
            href: string;
        }>;
    };
    targets: {
        month: string;
        has_targets: boolean;
        target_revenue: number;
        won_revenue: number;
        reps_on_track: number;
        reps_with_target: number;
        top: Array<{ name: string; won: number }>;
        behind: Array<{ name: string; percent: number }>;
    } | null;
    funnel: Array<{ stage: string; count: number }>;
    previous: {
        new_leads: number;
        won: number;
        won_value: number;
        collected?: number;
        spent?: number;
        net?: number;
        joined?: number;
    };
}

/** Well, watched, wrong: the only three statuses, and the only places green, amber and red are used. */
const TONE = { good: "#2FA96B", watch: "#E8912D", bad: "#E8593C" } as const;

/** The page's one accent, used for every icon chip and link button that is not a status. */
const ACCENT = "#235496";

/** Urgent items are coral, worth-a-look items amber, the rest blue: colour says how soon. */
const SEVERITY_HUE: Record<QueueItem["severity"], string> = {
    high: "#E8593C",
    medium: "#E8912D",
    low: "#235496",
};

const greeting = (): string => {
    const hour = new Date().getHours();

    return hour < 12
        ? "Good morning"
        : hour < 17
          ? "Good afternoon"
          : "Good evening";
};

/**
 * Compact rupees that do not round a figure into something else: ₹20.7K, not ₹21K,
 * and ₹7.5K a year, not ₹7K. Lakhs and crores keep their usual single decimal.
 */
const money = (value: number): string => {
    const amount = Number(value ?? 0);
    const sign = amount < 0 ? "-" : "";
    const size = Math.abs(amount);
    /* Halves round up (20.65 is 20.7, not 20.6), and a trailing .0 or .00 is dropped. */
    const trim = (figure: number, places: number) => {
        const scale = 10 ** places;

        return (Math.round(figure * scale + 1e-9) / scale)
            .toFixed(places)
            .replace(/\.?0+$/, "");
    };

    if (size >= 10000000) return `${sign}₹${trim(size / 10000000, 2)}Cr`;
    if (size >= 100000) return `${sign}₹${trim(size / 100000, 1)}L`;
    if (size >= 10000) return `${sign}₹${trim(size / 1000, 1)}K`;
    if (size >= 1000) return `${sign}₹${trim(size / 1000, 2)}K`;

    return `${sign}₹${new Intl.NumberFormat("en-IN", { maximumFractionDigits: 0 }).format(size)}`;
};

/** Whole-number percent change against the period before; nothing to say when there was nothing before. */
const changeOf = (now: number, before: number | undefined): number | null =>
    before !== undefined && before > 0
        ? Math.round(((now - before) / before) * 100)
        : null;

const count = (value: number): string =>
    new Intl.NumberFormat("en-IN").format(value);

/** A box that is a link when the reader can open where it goes, and the same box without a link when they cannot. */
function ReachLink({
    href,
    children,
    ...rest
}: {
    href: string;
    children: React.ReactNode;
    className?: string;
    style?: React.CSSProperties;
    "aria-label"?: string;
}) {
    const canReach = useCanReach();

    if (canReach(href)) {
        return (
            <Link href={href} {...rest}>
                {children}
            </Link>
        );
    }

    const { "aria-label": label, ...box } = rest;

    return (
        <div role="group" aria-label={label} {...box}>
            {children}
        </div>
    );
}

/** The address if the reader can open it, otherwise nothing, so the card is drawn without a link. */
function useReach() {
    const canReach = useCanReach();

    return (href: string): string | undefined => (canReach(href) ? href : undefined);
}

/** Stages a deal is still being worked in; what the "Open pipeline" figure counts. */
const OPEN_DEAL_STAGES = "new,contacted,demo_scheduled,demo_completed,trial_active,negotiation,quotation_sent,quotation_approved,payment_received";

export default function Dashboard({ dashboard }: { dashboard: DashboardData }) {
    const reach = useReach();
    const {
        period,
        kpis,
        queue,
        finance,
        growth,
        collections,
        sales,
        customers,
        operations,
        targets,
        pulse,
        funnel,
        previous,
    } = dashboard;
    /* The tab the reader pressed lights up at once; the figures dim until the new period arrives. */
    const [pendingPeriod, setPendingPeriod] = React.useState<string | null>(
        null,
    );
    /* The date fields of the custom range stay open while the range is being chosen or is the one shown. */
    const [customOpen, setCustomOpen] = React.useState(period.key === "custom");
    const [rangeFrom, setRangeFrom] = React.useState(period.from);
    const [rangeTo, setRangeTo] = React.useState(period.to);
    const rangeInvalid = rangeFrom === "" || rangeTo === "" || rangeFrom > rangeTo || rangeTo > period.today;
    /* "This month" reads as a phrase in lower case; a range such as "1 – 24 Dec 2026" keeps its capitals. */
    const periodText = period.key === "custom" ? period.label : period.label.toLowerCase();
    const choosePeriod = (query: Record<string, string>, pending: string) =>
        router.get(route("company.dashboard"), query, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setPendingPeriod(pending),
            onFinish: () => setPendingPeriod(null),
        });
    const displayName = dashboard.user.name.trim();
    const pipeline = kpis.find((kpi) => kpi.key === "pipeline");
    const trials = kpis.find((kpi) => kpi.key === "trials");
    const collected = kpis.find((kpi) => kpi.key === "collected");
    const change = collected?.change ?? null;
    const watching = pulse.departments.filter(
        (department) => department.tone !== "good",
    ).length;
    /*
     * Present only when the shared navigation guard lets this reader in. The
     * registry names the page's permission (`company.command-center`, which the
     * server grants only to whoever the Gate admits), so this shortcut, the Admin
     * menu entry and the palette cannot disagree. The route enforces the Gate.
     */
    const commandCenter = reach(route("company.command-center.index"));

    return (
        <CompanyShell title="Dashboard" rail={[]}>
            {/* Header: who, how the company is, and the period every figure below follows. */}
            <header
                className={`crm-hero crm-rise mb-4 flex flex-col gap-5 rounded-[28px] px-5 py-5 sm:px-8 sm:py-7 ${commandCenter ? "sm:flex-row sm:items-end sm:justify-between" : ""}`}
                aria-label="Welcome"
            >
                <div className="min-w-0 [text-shadow:0_1px_10px_rgba(25,12,60,.3)]">
                    <h1 className="break-words text-[28px] font-light leading-[1.1] tracking-[-0.04em] sm:text-[38px]">
                        {greeting()},{" "}
                        <span className="font-semibold">{displayName}</span>
                    </h1>
                    <p className="mt-1.5 text-[13px] font-medium text-white/85">
                        {new Date().toLocaleDateString("en-IN", {
                            weekday: "long",
                            day: "numeric",
                            month: "long",
                        })}
                    </p>
                </div>
                {commandCenter && (
                    <Link
                        href={commandCenter}
                        className="inline-flex w-full shrink-0 items-center justify-center gap-2 rounded-full bg-white px-5 py-3 text-[13.5px] font-semibold text-ovs-crm-ink shadow-ovs-crmCard transition-transform hover:-translate-y-0.5 sm:w-auto"
                    >
                        <Gauge className="h-4 w-4" aria-hidden="true" />
                        Open Command Center
                        <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
                    </Link>
                )}
            </header>

            <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div className="min-w-0">
                    <h2 className="text-[20px] font-semibold tracking-[-0.03em] text-ovs-crm-text-primary">
                        Overview
                    </h2>
                    <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-secondary">
                        Money in, sales and customer movement follow the period
                        you pick. The rest shows today.
                    </p>
                </div>
                <div
                    role="tablist"
                    aria-label="Period"
                    className="grid w-full shrink-0 grid-cols-2 gap-1 rounded-[24px] bg-white p-1 shadow-ovs-crmCard sm:inline-grid sm:w-fit sm:grid-cols-4 sm:rounded-full"
                >
                    {period.options.map((option) => {
                        const active = option.value === "custom"
                            ? customOpen || (pendingPeriod ?? period.key) === "custom"
                            : !customOpen && (pendingPeriod ?? period.key) === option.value;

                        return (
                            <button
                                key={option.value}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => {
                                    if (option.value === "custom") {
                                        setCustomOpen(true);

                                        return;
                                    }

                                    setCustomOpen(false);
                                    choosePeriod({ period: option.value }, option.value);
                                }}
                                className={`whitespace-nowrap rounded-full px-3 py-2 text-[13px] font-semibold transition-colors sm:px-5 ${active ? "bg-[#08162B] text-white" : "text-ovs-crm-text-secondary hover:bg-[#EEF0FB]"}`}
                            >
                                {option.label}
                            </button>
                        );
                    })}
                </div>
            </div>

            {customOpen && (
                <form
                    aria-label="Custom range"
                    className="mb-4 flex flex-wrap items-end gap-3 rounded-[18px] bg-white p-3 shadow-ovs-crmCard"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (!rangeInvalid) {
                            choosePeriod({ period: "custom", from: rangeFrom, to: rangeTo }, "custom");
                        }
                    }}
                >
                    <label className="grid gap-1 text-[12px] font-semibold text-ovs-crm-text-secondary">
                        From
                        <CrmDatePicker value={rangeFrom} max={period.today} onChange={(event) => setRangeFrom(event.target.value)} aria-label="From date" clearable={false} />
                    </label>
                    <label className="grid gap-1 text-[12px] font-semibold text-ovs-crm-text-secondary">
                        To
                        <CrmDatePicker value={rangeTo} max={period.today} onChange={(event) => setRangeTo(event.target.value)} aria-label="To date" clearable={false} />
                    </label>
                    <CrmButton type="submit" tone="primary" disabled={rangeInvalid || pendingPeriod !== null}>
                        Show this range
                    </CrmButton>
                    {rangeInvalid && (
                        <p className="basis-full text-[12px] text-ovs-crm-text-secondary" role="alert">
                            {rangeFrom > rangeTo ? "The first date is after the last." : rangeTo > period.today ? "A range cannot end after today." : "Choose both dates."}
                        </p>
                    )}
                </form>
            )}
            {period.notice && (
                <p className="mb-4 text-[12.5px] font-medium text-ovs-crm-text-secondary" role="alert">
                    {period.notice}
                </p>
            )}

            <div
                className={`space-y-4 pb-12 transition-opacity duration-150 ${pendingPeriod ? "pointer-events-none opacity-60" : ""}`}
                aria-busy={pendingPeriod !== null}
            >
                {/* Row 2: the rest of the money, four equal cards. */}
                <section
                    aria-label="Money"
                    className="grid grid-cols-2 gap-3 lg:grid-cols-4"
                >
                    {finance && (
                        <CrmStatCard
                            icon={IndianRupee}
                            hue="#2FA96B"
                            label={`Collected ${periodText}`}
                            value={money(finance.collected)}
                            hint={
                                change === null
                                    ? "No earlier period to compare"
                                    : `${change >= 0 ? "Up" : "Down"} ${Math.abs(change)}% on the period before`
                            }
                            delta={change}
                            href={reach(`/company/finance/payments?view=received&from=${period.from}&to=${period.to}`)}
                        />
                    )}
                    {growth && (
                        <CrmStatCard
                            icon={Repeat}
                            hue="#235496"
                            label="Monthly revenue"
                            value={money(growth.mrr)}
                            hint={
                                growth.mrr_change !== null
                                    ? `${growth.mrr_change >= 0 ? "+" : "−"}${money(Math.abs(growth.mrr_change))} since last month`
                                    : `${money(growth.arr)} a year`
                            }
                            href={reach("/company/finance/revenue")}
                        />
                    )}
                    {collections && (
                        <CrmStatCard
                            icon={Wallet}
                            hue={collections.late > 0 ? TONE.bad : "#E8912D"}
                            label="Still to collect"
                            value={money(collections.amount)}
                            hint={
                                collections.late > 0
                                    ? `${money(collections.late_amount)} is past its date`
                                    : `${collections.count} ${collections.count === 1 ? "bill" : "bills"}, none late`
                            }
                            alert={collections.late > 0}
                            href={reach("/company/finance/payments?view=due")}
                        />
                    )}
                    {finance && (
                        <CrmStatCard
                            icon={PiggyBank}
                            hue={finance.net < 0 ? TONE.bad : "#235496"}
                            label={`Profit ${periodText}`}
                            value={money(finance.net)}
                            hint={`After ${money(finance.spent)} paid out`}
                            alert={finance.net < 0}
                            delta={changeOf(finance.net, previous.net)}
                            href={reach("/company/finance")}
                        />
                    )}
                </section>

                {/* What needs the reader first, then where the money came from month by month. */}
                <div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
                    <section
                        aria-label="Needs you"
                        className={`min-w-0 ${finance ? "xl:col-span-5" : "xl:col-span-12"}`}
                    >
                        <NeedsYou queue={queue} />
                    </section>
                    {finance && (
                        <div className="min-w-0 xl:col-span-7">
                            <RevenuePanel
                                months={finance.months}
                                burn={finance.burn}
                            />
                        </div>
                    )}
                </div>

                {/* Row 3: the month's target and the deals behind it, beside the people closing them. */}
                <section
                    aria-label="Sales"
                    className="grid grid-cols-1 gap-4 xl:grid-cols-12"
                >
                    <div
                        className={`min-w-0 ${targets ? "xl:col-span-8" : "xl:col-span-12"}`}
                    >
                        <PipelinePanel funnel={funnel} targets={targets}>
                            <div className="mt-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                                <CrmFactTile
                                    icon={Target}
                                    hue="#235496"
                                    label="New leads"
                                    value={count(sales.new_leads)}
                                    delta={changeOf(
                                        sales.new_leads,
                                        previous.new_leads,
                                    )}
                                    hint={
                                        sales.marketing_leads > 0
                                            ? `${sales.marketing_leads} from marketing`
                                            : periodText
                                    }
                                    href={reach(`/company/crm/deals?queue=all&created_from=${period.from}&created_to=${period.to}`)}
                                />
                                <CrmFactTile
                                    icon={CheckCircle2}
                                    hue="#2FA96B"
                                    label="Deals won"
                                    value={count(sales.won)}
                                    delta={changeOf(sales.won, previous.won)}
                                    hint={
                                        sales.won_value > 0
                                            ? `${money(sales.won_value)} a year`
                                            : periodText
                                    }
                                    href={reach(`/company/crm/deals?queue=all&stage=won&stage_entered_from=${period.from}&stage_entered_to=${period.to}`)}
                                />
                                <CrmFactTile
                                    icon={TrendingUp}
                                    hue="#235496"
                                    label="Open pipeline"
                                    value={money(pipeline?.value ?? 0)}
                                    hint="weighted by stage"
                                    href={reach(`/company/crm/deals?queue=all&stage=${OPEN_DEAL_STAGES}`)}
                                />
                                <CrmFactTile
                                    icon={Users}
                                    hue="#E8912D"
                                    label="Trials running"
                                    value={count(trials?.value ?? 0)}
                                    hint="clinics evaluating"
                                    href={reach("/company/crm/trials")}
                                />
                            </div>
                        </PipelinePanel>
                    </div>
                    {targets && (
                        <div className="min-w-0 xl:col-span-4">
                            <SalesPeoplePanel targets={targets} periodLabel={periodText} />
                        </div>
                    )}
                </section>

                {/* Row 4: customers, sales, team and every department, as equal cards that wrap by width. */}
                <section
                    aria-label="Customers, sales and team"
                    className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,320px),1fr))] gap-4"
                >
                    {customers && (
                        <CustomersPanel
                            customers={customers}
                            joined={growth?.joined ?? 0}
                            left={growth?.left ?? 0}
                            renewed={growth?.renewed ?? 0}
                            periodLabel={periodText}
                        />
                    )}

                    {operations && (
                        <CrmTitledCard
                            title="Team and support"
                            icon={Headset}
                            hue="#0E8793"
                            href={
                                operations.people?.href ??
                                operations.support?.href ??
                                "/company/support"
                            }
                        >
                            <div className="mt-3 grid auto-rows-fr grid-cols-2 gap-2.5">
                                {operations.people && (
                                    <>
                                        <CrmFactTile
                                            icon={Users}
                                            label="People working"
                                            hue="#0E8793"
                                            value={count(
                                                operations.people.active,
                                            )}
                                            hint="active employees"
                                            href={reach("/company/people/employees")}
                                        />
                                        <CrmFactTile
                                            icon={Users}
                                            label="On leave today"
                                            hue="#E8912D"
                                            value={count(
                                                operations.people
                                                    .on_leave_today,
                                            )}
                                            hint="away from work"
                                            href={reach("/company/people/leave")}
                                        />
                                    </>
                                )}

                                {operations.support && (
                                    <>
                                        <CrmFactTile
                                            icon={Headset}
                                            label="Open tickets"
                                            hue="#E8593C"
                                            value={count(
                                                operations.support.open,
                                            )}
                                            hint={`${operations.support.opened} new ${periodText}`}
                                            href={reach("/company/support")}
                                        />
                                        <CrmFactTile
                                            icon={CheckCircle2}
                                            label="Tickets solved"
                                            hue="#2FA96B"
                                            value={count(
                                                operations.support.resolved,
                                            )}
                                            hint={periodText}
                                            href={reach("/company/support")}
                                        />
                                    </>
                                )}
                            </div>
                        </CrmTitledCard>
                    )}
                    <CrmTitledCard
                        title="Every department"
                        icon={CheckCircle2}
                        hue="#235496"
                    >
                        <Departments
                            departments={pulse.departments}
                            watching={watching}
                        />
                    </CrmTitledCard>
                </section>
            </div>
        </CompanyShell>
    );
}

/** What needs the reader, most urgent first: one row each, the count in a block coloured by urgency. */
function NeedsYou({ queue }: { queue: QueueItem[] }) {
    return (
        <CrmCard plain className="flex h-full min-w-0 flex-col !p-4 sm:!p-5">
            <h2 className="text-[17px] font-semibold tracking-[-0.02em] text-ovs-crm-text-primary">
                Needs you
            </h2>
            {queue.length === 0 ? (
                <CrmEmpty
                    icon={CheckCircle2}
                    hue={TONE.good}
                    title="All clear"
                    description="Nothing is waiting on you."
                />
            ) : (
                <ul className="mt-3 flex flex-1 flex-col gap-2">
                    {queue.map((item) => {
                        const hue = SEVERITY_HUE[item.severity];

                        return (
                            <li
                                key={item.key}
                                className="flex flex-1 [&>a]:w-full"
                            >
                                <ReachLink
                                    href={
                                        item.href ?? route("company.dashboard")
                                    }
                                    aria-label={`${item.title}: ${item.count}. ${item.description}`}
                                    className="crm-lift flex items-center gap-3 rounded-[18px] p-2.5"
                                    style={washStyle(hue, 8)}
                                >
                                    <span
                                        className="grid h-12 min-w-12 shrink-0 place-items-center rounded-[14px] px-2 text-[22px] font-semibold tabular-nums text-white"
                                        style={{ background: hue }}
                                    >
                                        {count(item.count)}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-[13.5px] font-semibold text-ovs-crm-text-primary">
                                            {item.title}
                                        </span>
                                        <span className="block text-[12px] leading-[16px] text-ovs-crm-text-secondary">
                                            {item.value > 0
                                                ? `${money(item.value)} · ${item.description}`
                                                : item.description}
                                        </span>
                                    </span>
                                    <ArrowUpRight
                                        className="h-4 w-4 shrink-0 text-ovs-crm-text-secondary"
                                        aria-hidden="true"
                                    />
                                </ReachLink>
                            </li>
                        );
                    })}
                </ul>
            )}
        </CrmCard>
    );
}

/** One line per department, so "to keep an eye on" says which ones and why. */
function Departments({
    departments,
    watching,
}: {
    departments: DashboardData["pulse"]["departments"];
    watching: number;
}) {
    return (
        <div className="mt-3">
            <ul className="space-y-1.5">
                {departments.map((department) => (
                    <li key={department.key} className="min-w-0">
                        <ReachLink
                            href={department.href}
                            className="crm-lift flex items-center gap-3 rounded-[14px] px-2 py-1.5"
                        >
                            <span
                                className="h-3 w-3 shrink-0 rounded-full"
                                style={{
                                    background: TONE[department.tone],
                                    boxShadow: `0 0 0 4px color-mix(in srgb, ${TONE[department.tone]} 20%, transparent)`,
                                }}
                                aria-hidden="true"
                            />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-[13px] font-semibold text-ovs-crm-text-primary">
                                    {department.name}
                                </span>
                                <span
                                    className="block truncate text-[12px] font-medium"
                                    style={{
                                        color: inkOf(TONE[department.tone]),
                                    }}
                                >
                                    {department.note}
                                </span>
                            </span>
                            <span className="shrink-0 text-right">
                                <span className="block text-[16px] font-semibold leading-none tabular-nums text-ovs-crm-text-primary">
                                    {department.figure}
                                </span>
                                <span className="mt-0.5 block max-w-[96px] truncate text-[11px] text-ovs-crm-text-secondary">
                                    {department.caption}
                                </span>
                            </span>
                        </ReachLink>
                    </li>
                ))}
            </ul>
            <p className="sr-only">
                {watching === 0
                    ? "Every department is on track."
                    : `${watching} departments to keep an eye on.`}
            </p>
        </div>
    );
}

const stageName = (stage: string): string =>
    stage
        .replace(/[_-]+/g, " ")
        .replace(/^./, (letter) => letter.toUpperCase());

/** The month's target as one bar, and the deals by how far they got. */
function PipelinePanel({
    funnel,
    targets,
    children,
}: {
    funnel: DashboardData["funnel"];
    targets: DashboardData["targets"];
    children?: React.ReactNode;
}) {
    const reach = useReach();
    const biggest = Math.max(1, ...funnel.map((stage) => stage.count));
    const percent =
        targets && targets.target_revenue > 0
            ? Math.round((targets.won_revenue / targets.target_revenue) * 100)
            : 0;

    return (
        <CrmTitledCard
            title="Sales"
            href={reach("/company/crm/pipeline")}
            icon={Target}
            hue="#235496"
        >
            {targets && (
                <div
                    className="mt-4 rounded-[18px] p-3.5"
                    style={washStyle("#235496", 10)}
                >
                    {targets.has_targets ? (
                        <>
                            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                <p className="text-[13px] font-semibold text-ovs-crm-text-primary">
                                    {targets.month} target
                                </p>
                                <p className="text-[12px] text-ovs-crm-text-secondary">
                                    {targets.reps_on_track} of{" "}
                                    {targets.reps_with_target} on track
                                </p>
                            </div>
                            <div className="mt-2 flex items-center gap-3">
                                <div
                                    className="h-3 min-w-0 flex-1 overflow-hidden rounded-full bg-white"
                                    role="progressbar"
                                    aria-valuemin={0}
                                    aria-valuemax={100}
                                    aria-valuenow={Math.min(percent, 100)}
                                    aria-label="Won so far against this month's target"
                                >
                                    <div
                                        className="h-full rounded-full"
                                        style={{
                                            width: `${Math.min(percent, 100)}%`,
                                            background:
                                                percent >= 100
                                                    ? TONE.good
                                                    : "linear-gradient(90deg, #235496, #0B6B76)",
                                        }}
                                    />
                                </div>
                                <span className="text-[20px] font-semibold tabular-nums text-ovs-crm-text-primary">
                                    {percent}%
                                </span>
                            </div>
                            <p className="mt-1.5 text-[12px] text-ovs-crm-text-secondary">
                                {money(targets.won_revenue)} won of{" "}
                                {money(targets.target_revenue)}
                            </p>
                        </>
                    ) : (
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-[13px] text-ovs-crm-text-secondary">
                                No target is set for {targets.month}, so there
                                is nothing to measure against.
                            </p>
                            <Link
                                href={reach("/company/crm/targets")}
                                className="rounded-full bg-white px-3 py-1.5 text-[12.5px] font-semibold text-ovs-crm-text-primary"
                            >
                                Set targets
                            </Link>
                        </div>
                    )}
                </div>
            )}
            <p className="mt-4 text-[12.5px] font-semibold text-ovs-crm-text-secondary">
                Deals by how far they got
            </p>
            <ul className="mt-2 grid grid-cols-3 lg:grid-cols-6 gap-2.5">
                {funnel.map((stage) => (
                    <li
                        key={stage.stage}
                        className="min-w-0 rounded-[16px] p-3"
                        style={washStyle("#235496", 8)}
                    >
                        <span className="block text-[24px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">
                            {count(stage.count)}
                        </span>
                        <span className="mt-1 block truncate text-[12px] font-semibold text-ovs-crm-text-secondary">
                            {stageName(stage.stage)}
                        </span>
                        <span className="mt-2 block h-1.5 overflow-hidden rounded-full bg-white">
                            <span
                                className="block h-full rounded-full bg-[#235496]"
                                style={{
                                    width: `${Math.max(4, (stage.count / biggest) * 100)}%`,
                                }}
                            />
                        </span>
                    </li>
                ))}
            </ul>
            {children}
        </CrmTitledCard>
    );
}

/** Who closed the most in the period shown, and who is behind this month's target. */
function SalesPeoplePanel({
    targets,
    periodLabel,
}: {
    targets: NonNullable<DashboardData["targets"]>;
    periodLabel: string;
}) {
    const reach = useReach();
    const nobody = targets.top.length === 0 && targets.behind.length === 0;

    return (
        <CrmTitledCard
            title="Sales people"
            href={reach("/company/crm/targets")}
            icon={Users}
            hue="#2FA96B"
        >
            {nobody ? (
                <p className="mt-4 text-[13px] text-ovs-crm-text-secondary">
                    No deal has been won {periodLabel} yet.
                </p>
            ) : (
                <div className="mt-4 space-y-4">
                    {targets.top.length > 0 && (
                        <div>
                            <p className="text-[12.5px] font-semibold text-ovs-crm-text-secondary">
                                Closed the most {periodLabel}
                            </p>
                            <ol className="mt-2 space-y-1.5">
                                {targets.top.map((rep, index) => (
                                    <li
                                        key={rep.name}
                                        className="flex items-center gap-2.5 rounded-[14px] px-2.5 py-2"
                                        style={washStyle(TONE.good, 10)}
                                    >
                                        <span
                                            className="grid h-6 w-6 shrink-0 place-items-center rounded-full text-[12px] font-bold text-white"
                                            style={{ background: TONE.good }}
                                        >
                                            {index + 1}
                                        </span>
                                        <span className="min-w-0 flex-1 truncate text-[13px] font-semibold text-ovs-crm-text-primary">
                                            {rep.name}
                                        </span>
                                        <span className="text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">
                                            {money(rep.won)}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    )}
                    {targets.behind.length > 0 && (
                        <div>
                            <p className="text-[12.5px] font-semibold text-ovs-crm-text-secondary">
                                Behind this month's target
                            </p>
                            <ul className="mt-2 space-y-1.5">
                                {targets.behind.map((rep) => (
                                    <li
                                        key={rep.name}
                                        className="flex items-center gap-2.5 rounded-[14px] px-2.5 py-2"
                                        style={washStyle(TONE.bad, 10)}
                                    >
                                        <span className="min-w-0 flex-1 truncate text-[13px] font-semibold text-ovs-crm-text-primary">
                                            {rep.name}
                                        </span>
                                        <span className="text-[13px] font-semibold tabular-nums text-[#B3331C]">
                                            {rep.percent}% of target
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            )}
        </CrmTitledCard>
    );
}

/** Six months of collections as columns on the page's one dark panel; the latest month is the bright one. */
function RevenuePanel({
    months,
    burn,
}: {
    months: Array<{ label: string; value: number }>;
    burn?: number;
}) {
    const reach = useReach();
    const top = Math.max(1, ...months.map((month) => month.value));

    return (
        <div
            className="relative isolate flex h-full min-w-0 flex-col overflow-hidden rounded-[26px] p-5 text-white sm:p-6"
            style={{
                background:
                    "linear-gradient(145deg, #08162B, #0B2545 58%, #12335F)",
                boxShadow: "0 26px 44px -28px #0B2545",
            }}
        >
            <span
                aria-hidden="true"
                className="absolute -right-20 -top-20 -z-10 h-64 w-64 rounded-full border-[30px] border-white/[0.06]"
            />
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-[15px] font-semibold">
                        Money in, month by month
                    </p>
                    <p className="mt-0.5 text-[12.5px] text-white/80">
                        Collected in each of the last 6 months
                    </p>
                </div>
                <Link
                    href={reach("/company/finance/payments?view=received")}
                    aria-label="Open payments received"
                    className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-white text-ovs-crm-ink"
                >
                    <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
                </Link>
            </div>

            <ul
                className="mt-4 grid min-h-[130px] flex-1 items-end gap-1.5 sm:gap-3"
                style={{
                    gridTemplateColumns: `repeat(${months.length}, minmax(0, 1fr))`,
                }}
            >
                {months.map((month, index) => {
                    const latest = index === months.length - 1;

                    return (
                        <li
                            key={`${month.label}-${index}`}
                            className="flex min-w-0 flex-col items-center gap-1.5"
                        >
                            <span className="max-w-full truncate text-[11px] font-semibold tabular-nums text-white/90 sm:text-[11.5px]">
                                {month.value > 0 ? money(month.value) : "–"}
                            </span>
                            <span
                                className="w-full max-w-[64px] rounded-[14px]"
                                style={{
                                    height:
                                        10 +
                                        Math.round((month.value / top) * 90),
                                    background: latest
                                        ? "linear-gradient(180deg, #FFFFFF, #B7E6EA)"
                                        : "linear-gradient(180deg, #3BBCC7, #1A437A)",
                                    boxShadow: latest
                                        ? "0 0 26px -4px rgba(183,230,234,.7)"
                                        : undefined,
                                }}
                            />
                            <span className="text-[11.5px] text-white/85">
                                {month.label}
                            </span>
                        </li>
                    );
                })}
            </ul>

            <div className="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                <div className="min-w-0 rounded-[16px] bg-white/10 px-3 py-2">
                    <p className="truncate text-[11.5px] text-white/80">
                        6 months in total
                    </p>
                    <p className="truncate text-[18px] font-semibold tabular-nums">
                        {money(
                            months.reduce((sum, month) => sum + month.value, 0),
                        )}
                    </p>
                </div>
                <div className="min-w-0 rounded-[16px] bg-white/10 px-3 py-2">
                    <p className="truncate text-[11.5px] text-white/80">
                        Best month
                    </p>
                    <p className="truncate text-[18px] font-semibold tabular-nums">
                        {top > 1
                            ? `${months.find((month) => month.value === top)?.label} · ${money(top)}`
                            : "–"}
                    </p>
                </div>
                {burn !== undefined && (
                    <div className="col-span-2 min-w-0 rounded-[16px] bg-white/10 px-3 py-2 sm:col-span-1">
                        <p className="truncate text-[11.5px] text-white/80">
                            Usual spend a month
                        </p>
                        <p className="truncate text-[18px] font-semibold tabular-nums">
                            {burn > 0 ? money(burn) : "Nothing yet"}
                        </p>
                    </div>
                )}
            </div>
        </div>
    );
}

/** Customers as a ring: the part of the book with no flag on it, and what is moving. */
function CustomersPanel({
    customers,
    joined,
    left,
    renewed,
    periodLabel,
}: {
    customers: NonNullable<DashboardData["customers"]>;
    joined: number;
    left: number;
    renewed: number;
    periodLabel: string;
}) {
    const reach = useReach();
    const flagged = Math.min(
        customers.accounts,
        customers.may_leave + customers.renewals_due_30,
    );
    const safe =
        customers.accounts > 0
            ? Math.round(
                  ((customers.accounts - flagged) / customers.accounts) * 100,
              )
            : 0;

    return (
        <CrmTitledCard
            title="Customers"
            href={reach("/company/customer-success")}
            icon={Users}
            hue="#2FA96B"
        >
            <div className="mt-4 flex flex-col items-center gap-4">
                <span
                    className="grid h-[128px] w-[128px] shrink-0 place-items-center rounded-full"
                    style={{
                        background:
                            customers.accounts > 0
                                ? `conic-gradient(${TONE.good} ${safe}%, ${TONE.watch} 0)`
                                : "#EDEFF7",
                    }}
                    role="img"
                    aria-label={`${count(customers.accounts)} paying customers, ${safe}% with nothing flagged`}
                >
                    <span className="grid h-[100px] w-[100px] place-items-center rounded-full bg-white text-center">
                        <span>
                            <span className="block text-[30px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">
                                {count(customers.accounts)}
                            </span>
                            <span className="mt-1 block text-[11.5px] text-ovs-crm-text-secondary">
                                paying
                            </span>
                        </span>
                    </span>
                </span>
                <ul className="grid w-full min-w-0 flex-1 grid-cols-2 gap-2">
                    <CrmMiniTile
                        label="Joined"
                        hue={TONE.good}
                        value={count(joined)}
                        hint={periodLabel}
                        href={reach("/company/customer-success/customers")}
                    />
                    <CrmMiniTile
                        label="Left"
                        hue={TONE.bad}
                        value={count(left)}
                        hint={periodLabel}
                        href={reach("/company/customer-success/renewals")}
                    />
                    <CrmMiniTile
                        label="Renewed"
                        hue="#235496"
                        value={count(renewed)}
                        hint={periodLabel}
                        href={reach("/company/customer-success/renewals")}
                    />
                    <CrmMiniTile
                        label="Setting up"
                        hue={TONE.watch}
                        value={count(customers.in_onboarding)}
                        hint="not working yet"
                        href={reach("/company/customer-success/setup")}
                    />
                    <CrmMiniTile
                        label="Ending in 30 days"
                        hue={TONE.watch}
                        value={count(customers.renewals_due_30)}
                        hint={
                            customers.renewals_due_value > 0
                                ? `${money(customers.renewals_due_value)} a month`
                                : "none"
                        }
                        href={reach("/company/customer-success/renewals?horizon=0-30")}
                    />
                    <CrmMiniTile
                        label="May leave"
                        hue={TONE.bad}
                        value={count(customers.may_leave)}
                        hint="marked by the team"
                        href={reach("/company/customer-success/customers?view=lane_rescue")}
                    />
                </ul>
            </div>
        </CrmTitledCard>
    );
}
