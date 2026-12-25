import React from "react";
import { router } from "@inertiajs/react";
import { Activity, BellRing, ClipboardCheck, RefreshCw, ServerCog, Wrench } from "lucide-react";
import { CrmButton, CrmNotice, CrmStatCard, CompanyShell } from "@/pages/Company/design";
import AlertsSection from "./AlertsSection";
import ApprovalsSection from "./ApprovalsSection";
import HealthSection from "./HealthSection";
import OperationsSection from "./OperationsSection";
import OverviewSection from "./OverviewSection";
import { ActivitySection, QuickActionsSection } from "./ActivitySections";
import { FiguresNotice, FiguresPlaceholder, figuresLine } from "./FiguresState";
import { HEALTH_HUE, HEALTH_WORD, NAVY, PillTabs, TONE } from "./parts";
import { count } from "./format";
import type { CommandCenterData, PeriodKey } from "./types";

/** What each withheld block is called, so the page can say what it left out and why. */
const BLOCK_NAME: Record<string, string> = {
    organizations: "customers and clinics",
    usage: "usage",
    pipeline: "sales",
    subscriptions: "contracts and renewals",
    money: "revenue",
    receivables: "money owed",
    provisioning: "provisioning",
    onboarding: "onboarding",
    trials: "trials",
    support: "support",
    platform: "system health",
    integrations: "integrations",
    audit: "the audit trail",
};

const JUMPS = [
    { id: "overview", label: "Overview" },
    { id: "approvals", label: "Approvals" },
    { id: "alerts", label: "Alerts" },
    { id: "operations", label: "Operations" },
    { id: "health", label: "System health" },
    { id: "quick-actions", label: "Quick actions" },
    { id: "activity", label: "Activity" },
];

const jumpTo = (id: string) => document.getElementById(id)?.scrollIntoView({ behavior: "smooth", block: "start" });

/**
 * The Super Admin Command Center.
 *
 * One page for whoever runs the company and the platform: how the business is
 * doing, what is waiting for them, what is wrong, how the SaaS is running and
 * whether the platform is up. It sits beside the Dashboard, in the Dashboard's
 * own look, and replaces nothing. Everything on it is read by the server from
 * the same services the rest of the portal uses, and a block the viewer holds no
 * permission for is not sent.
 */
export default function Index({ commandCenter }: { commandCenter: CommandCenterData }) {
    const { overview, approvals, operations, health, alerts, quick_actions: quickActions, activity, visible, links, period, figures } = commandCenter;
    const [pendingPeriod, setPendingPeriod] = React.useState<PeriodKey | null>(null);
    const [requesting, setRequesting] = React.useState(false);
    const [updated, setUpdated] = React.useState(false);
    const previousState = React.useRef(figures.state);
    const counting = figures.state === "preparing" || figures.state === "refreshing";

    /* While figures are being counted the page asks again, quietly, and stops the moment they are there. */
    React.useEffect(() => {
        if (!figures.poll_seconds || pendingPeriod !== null) return;

        const timer = window.setInterval(() => router.reload({ only: ["commandCenter"], async: true }), figures.poll_seconds * 1000);

        return () => window.clearInterval(timer);
    }, [figures.poll_seconds, figures.state, pendingPeriod]);

    /* Say once, in a live region, that the count landed. */
    React.useEffect(() => {
        const was = previousState.current;
        previousState.current = figures.state;

        if (figures.state !== "ready" || was === "ready") return;

        setUpdated(true);
        const timer = window.setTimeout(() => setUpdated(false), 6000);

        return () => window.clearTimeout(timer);
    }, [figures.state]);

    const withheld = Object.entries(visible).filter(([, allowed]) => !allowed).map(([block]) => BLOCK_NAME[block]).filter(Boolean);
    const failedRuns = operations?.provisioning?.failed_open ?? null;
    const unreadable = health.counts.unavailable ?? 0;

    const choosePeriod = (period: PeriodKey) =>
        router.get(route("company.command-center.index"), { period }, {
            preserveScroll: true,
            preserveState: true,
            only: ["commandCenter"],
            onStart: () => setPendingPeriod(period),
            onFinish: () => setPendingPeriod(null),
        });

    /* Refresh asks a worker to count the whole book again and returns at once; the figures on the page stay until the new ones land. */
    const refresh = () =>
        router.post(route("company.command-center.refresh"), { period: period.key }, { preserveScroll: true, preserveState: true, only: ["commandCenter"], onStart: () => setRequesting(true), onFinish: () => setRequesting(false) });

    return (
        <CompanyShell title="Command Center" rail={[]}>
            {/* Header: what this page is, when it was read, and the period the money and sales follow. */}
            <header className="crm-hero crm-rise mb-4 flex flex-col gap-5 rounded-[28px] px-5 py-5 sm:px-8 sm:py-7" aria-label="Command Center">
                <div className="min-w-0 [text-shadow:0_1px_10px_rgba(25,12,60,.3)]">
                    <h1 className="break-words text-[28px] font-light leading-[1.1] tracking-[-0.04em] sm:text-[38px]">
                        Command <span className="font-semibold">Center</span>
                    </h1>
                    <p className="mt-1.5 text-[13px] font-medium text-white/85">
                        {new Date().toLocaleDateString("en-IN", { weekday: "long", day: "numeric", month: "long" })} · {figuresLine(figures)}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <CrmButton tone="secondary" icon={RefreshCw} onClick={refresh} loading={requesting || counting}>
                        Refresh
                    </CrmButton>
                    {links.dashboard && (
                        <CrmButton tone="secondary" href={links.dashboard}>
                            Back to Dashboard
                        </CrmButton>
                    )}
                </div>
            </header>

            <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div className="min-w-0">
                    <h2 className="text-[20px] font-semibold tracking-[-0.03em] text-ovs-crm-text-primary">Everything that needs you</h2>
                    <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-secondary">Money in, sales and customer movement follow the period you pick. The rest shows today.</p>
                </div>
                <PillTabs label="Period" options={period.options} value={pendingPeriod ?? period.key} onChange={choosePeriod} />
            </div>

            <div className="mb-5 empty:hidden">
                <FiguresNotice figures={figures} retry={refresh} retrying={requesting} updated={updated} />
            </div>

            <nav aria-label="On this page" className="mb-5 flex flex-wrap gap-2">
                {JUMPS.map((jump) => (
                    <button
                        key={jump.id}
                        type="button"
                        onClick={() => jumpTo(jump.id)}
                        className="crm-lift inline-flex min-h-8 items-center rounded-full bg-white px-3.5 text-[13px] font-semibold text-ovs-crm-text-primary shadow-ovs-crmCard focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25"
                    >
                        {jump.label}
                    </button>
                ))}
            </nav>

            <div className={`space-y-9 pb-12 transition-opacity duration-150 ${pendingPeriod ? "pointer-events-none opacity-60" : ""}`} aria-busy={pendingPeriod !== null}>
                <section aria-label="Needs you now" className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 xl:grid-cols-4">
                    <CrmStatCard
                        icon={BellRing}
                        hue={alerts.counts.critical > 0 ? TONE.bad : NAVY}
                        label="Critical alerts"
                        value={count(alerts.counts.critical)}
                        hint={`${count(alerts.counts.open)} open · ${count(alerts.counts.acknowledged)} acknowledged`}
                        alert={alerts.counts.critical > 0}
                        onClick={() => jumpTo("alerts")}
                    />
                    <CrmStatCard
                        icon={ClipboardCheck}
                        hue={approvals.total > 0 ? TONE.watch : TONE.good}
                        label="Waiting for a decision"
                        value={count(approvals.total)}
                        hint={`${count(approvals.decidable)} you can decide now${approvals.escalations > 0 ? ` · ${count(approvals.escalations)} tickets to escalate` : ""}`}
                        onClick={() => jumpTo("approvals")}
                    />
                    {failedRuns !== null && (
                        <CrmStatCard
                            icon={Wrench}
                            hue={failedRuns > 0 ? TONE.bad : TONE.good}
                            label="Provisioning failures"
                            value={count(failedRuns)}
                            hint="Customers whose setup did not finish"
                            alert={failedRuns > 0}
                            onClick={() => jumpTo("operations")}
                        />
                    )}
                    {health.overall && (
                        <CrmStatCard
                            icon={health.overall === "unavailable" ? ServerCog : Activity}
                            hue={HEALTH_HUE[health.overall]}
                            label="System health"
                            value={HEALTH_WORD[health.overall]}
                            hint={`${count(unreadable)} check${unreadable === 1 ? "" : "s"} cannot be read`}
                            alert={health.overall === "critical"}
                            onClick={() => jumpTo("health")}
                        />
                    )}
                </section>

                {withheld.length > 0 && (
                    <CrmNotice tone="info" title="Some sections are left out for your role">
                        Not shown because your role cannot open the pages they come from: {withheld.join(", ")}.
                    </CrmNotice>
                )}

                {overview ? (
                    <OverviewSection overview={overview} />
                ) : (
                    <FiguresPlaceholder id="overview" title="Executive overview" description="Customers, contracts, registrations, sales and money across the whole book." figures={figures} />
                )}
                <ApprovalsSection approvals={approvals} />
                <AlertsSection alerts={alerts} />
                {operations ? (
                    <OperationsSection operations={operations} />
                ) : (
                    <FiguresPlaceholder id="operations" title="SaaS operations" description="Customer and contract health, entitlements, trials, provisioning, onboarding and suspensions." figures={figures} />
                )}
                <HealthSection health={health} />
                <QuickActionsSection actions={quickActions} />
                {activity && <ActivitySection activity={activity} />}
            </div>
        </CompanyShell>
    );
}
