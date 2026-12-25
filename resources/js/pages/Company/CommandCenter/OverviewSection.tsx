import React from "react";
import { Boxes, Building2, IndianRupee, Layers, PiggyBank, Repeat, Target, Users, Wallet } from "lucide-react";
import { CrmNotice, CrmStatCard } from "@/pages/Company/design";
import { useCanReach } from "@/pages/Company/design/useCanReach";
import { BarRows, Empty, Figure, MiniColumns, NAVY, Panel, Quiet, Section, Sparkline, StackedBar, TEAL, TONE } from "./parts";
import { count, money, moneyExact, percent } from "./format";
import type { OverviewData } from "./types";

/** Equal cards that wrap by width, as the Dashboard lays its own rows out. */
const GRID = "grid grid-cols-[repeat(auto-fit,minmax(min(100%,320px),1fr))] gap-4";

/**
 * Executive overview. Every figure is read by the server from the service the
 * page behind it uses; the browser only draws it, so a card here can never
 * disagree with the page it links to.
 */
export default function OverviewSection({ overview }: { overview: OverviewData }) {
    const canReach = useCanReach();
    const reach = (href: string): string | undefined => (canReach(href) ? href : undefined);
    const { organizations, footprint, pipeline, subscriptions, revenue, receivables, products, unavailable, period } = overview;
    const lowerPeriod = period.label.toLowerCase();

    if (!organizations && !footprint && !pipeline && !subscriptions && !revenue && !receivables) {
        return (
            <Section id="overview" title="Executive overview">
                <Empty icon={Building2} title="No figures are open to your role" description="This section shows customers, contracts, money and sales. Your role does not include the pages those figures come from." />
            </Section>
        );
    }

    const late = receivables?.late ?? 0;

    return (
        <Section id="overview" title="Executive overview" description={`Customers and contracts show today. Registrations, sales and money in follow the period: ${lowerPeriod}.`}>
            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                {organizations && (
                    <CrmStatCard
                        icon={Building2}
                        hue={NAVY}
                        label="Customer organizations"
                        value={count(organizations.total)}
                        hint={`${count(organizations.registered_in_period)} registered ${lowerPeriod}`}
                        href={reach(route("company.customer-success.accounts.index"))}
                    />
                )}
                {subscriptions && (
                    <CrmStatCard
                        icon={Repeat}
                        hue={TEAL}
                        label="Active subscriptions"
                        value={count(subscriptions.active)}
                        hint={`${count(subscriptions.active_clinics)} paying organization${subscriptions.active_clinics === 1 ? "" : "s"}`}
                        href={reach(route("company.customer-success.subscriptions.index"))}
                    />
                )}
                {subscriptions && subscriptions.mrr !== null && (
                    <CrmStatCard
                        icon={IndianRupee}
                        hue={TONE.good}
                        label="Monthly recurring revenue"
                        value={money(subscriptions.mrr)}
                        hint={subscriptions.mrr_change === null ? `${money(subscriptions.arr)} a year` : `${subscriptions.mrr_change >= 0 ? "+" : "−"}${money(Math.abs(subscriptions.mrr_change))} since last month`}
                    />
                )}
                {revenue && (
                    <CrmStatCard
                        icon={Wallet}
                        hue={late > 0 ? TONE.bad : TONE.watch}
                        label={`Collected ${lowerPeriod}`}
                        value={money(revenue.collected)}
                        hint={receivables ? (late > 0 ? `${money(receivables.late_amount)} owed is past its date` : `${money(receivables.outstanding)} still owed`) : `${count(revenue.refund_count)} refunded`}
                        alert={late > 0}
                        href={reach(route("company.finance.payments.index"))}
                    />
                )}
            </div>

            <div className={GRID}>
                {organizations && (
                    <Panel title="Customer organizations" description="By the state of each one's latest contract" icon={Building2} hue={NAVY} href={route("company.customer-success.accounts.index")}>
                        <StackedBar
                            caption="Customer organizations by contract state"
                            segments={[
                                { label: "Active", value: organizations.states.active, hue: TONE.good },
                                { label: "On trial", value: organizations.states.trial, hue: NAVY },
                                { label: "Suspended", value: organizations.states.suspended, hue: TONE.bad },
                                { label: "Inactive", value: organizations.inactive, hue: TONE.mute },
                                { label: "Pending", value: organizations.states.pending + organizations.states.other, hue: TONE.watch },
                                { label: "No contract", value: organizations.states.none, hue: "#B8C0CC" },
                            ]}
                        />
                        <p className="mt-3 text-[12.5px] text-ovs-crm-text-secondary">
                            Inactive means the contract expired ({count(organizations.states.expired)}) or was cancelled ({count(organizations.states.cancelled)}).
                        </p>
                    </Panel>
                )}

                {footprint && (
                    <Panel title="Clinics and people" description="Clinics, branches, doctors and staff across customer organizations" icon={Layers} hue={TEAL}>
                        <div className="grid grid-cols-2 gap-2.5">
                            <Figure label="Active clinics" value={count(footprint.clinics.active)} hint={`of ${count(footprint.clinics.total)}${footprint.clinics.suspended > 0 ? ` · ${count(footprint.clinics.suspended)} suspended` : footprint.clinics.inactive > 0 ? ` · ${count(footprint.clinics.inactive)} inactive` : ""}`} hue={TEAL} tone={footprint.clinics.suspended > 0 ? "watch" : undefined} />
                            <Figure label="Active branches" value={count(footprint.branches.active)} hint={`${count(footprint.branches.total)} in total`} hue={NAVY} />
                            {footprint.doctors !== null && <Figure label="Active doctors" value={count(footprint.doctors)} hue={TONE.good} />}
                            {footprint.staff !== null && <Figure label="Active staff" value={count(footprint.staff)} hue={TONE.watch} />}
                        </div>
                        <h3 className="mb-2 mt-4 text-[13px] font-semibold text-ovs-crm-text-primary">Clinics by specialty</h3>
                        {footprint.specialties.length === 0 ? (
                            <Quiet>No clinic has an active specialty yet.</Quiet>
                        ) : (
                            <BarRows rows={footprint.specialties.map((row) => ({ label: row.label, value: row.clinics, display: `${count(row.clinics)} clinic${row.clinics === 1 ? "" : "s"}` }))} hue={TEAL} />
                        )}
                    </Panel>
                )}

                {subscriptions && (
                    <Panel title="Subscriptions" description="Contracts, renewals and how the book moved" icon={Repeat} hue={TEAL} href={route("company.customer-success.subscriptions.index")}>
                        <div className="grid grid-cols-3 gap-2.5">
                            <Figure compact label="Renew ≤ 30 days" value={count(subscriptions.renewals_due.d30)} hue={TONE.watch} />
                            <Figure compact label="Renew ≤ 60 days" value={count(subscriptions.renewals_due.d60)} hue={NAVY} />
                            <Figure compact label="Renew ≤ 90 days" value={count(subscriptions.renewals_due.d90)} hue={NAVY} />
                        </div>
                        <dl className="mt-4 space-y-2 text-[13px]">
                            <Row term="Expired" detail={count(subscriptions.expired)} />
                            <Row term="Cancelled" detail={count(subscriptions.cancelled)} />
                            <Row term="Active but past end date" detail={count(subscriptions.past_end_date)} warn={subscriptions.past_end_date > 0} />
                            <Row term="High risk of leaving" detail={count(subscriptions.may_leave)} warn={subscriptions.may_leave > 0} />
                            <Row term={`Joined ${lowerPeriod}`} detail={count(subscriptions.joined)} />
                            <Row term={`Renewed ${lowerPeriod}`} detail={count(subscriptions.renewed)} />
                            <Row term={`Left ${lowerPeriod}`} detail={count(subscriptions.left)} />
                            <Row term="Renewal rate" detail={percent(subscriptions.renewal_rate)} />
                        </dl>
                    </Panel>
                )}

                {subscriptions && subscriptions.mrr !== null && (
                    <Panel title="Recurring revenue" description="What active contracts bill each month" icon={IndianRupee} hue={TONE.good} href={route("company.finance.overview")}>
                        <div className="grid grid-cols-3 gap-2.5">
                            <Figure compact label="MRR" value={money(subscriptions.mrr)} hue={TONE.good} />
                            <Figure compact label="ARR" value={money(subscriptions.arr)} hue={NAVY} />
                            <Figure compact label="Per customer" value={money(subscriptions.arpu)} hue={TEAL} />
                        </div>
                        <div className="mt-4">
                            <Sparkline points={(subscriptions.mrr_history ?? []).map((point) => point.value)} label="Monthly recurring revenue over recent months" hue={TONE.good} />
                        </div>
                        {subscriptions.mrr_unrecorded > 0 && (
                            <p className="mt-2 text-[12.5px] text-ovs-crm-text-secondary">
                                {count(subscriptions.mrr_unrecorded)} active contract{subscriptions.mrr_unrecorded === 1 ? " carries" : "s carry"} no recurring amount, so MRR is understated by their value.
                            </p>
                        )}
                    </Panel>
                )}

                {revenue && (
                    <Panel title="Money in" description={`Collected ${lowerPeriod}, and the six months before`} icon={PiggyBank} hue={TONE.good} href={route("company.finance.payments.index")}>
                        <div className="grid grid-cols-2 gap-2.5">
                            <Figure label={`Collected ${lowerPeriod}`} value={<span title={moneyExact(revenue.collected)}>{money(revenue.collected)}</span>} hue={TONE.good} />
                            <Figure label="Refunded" value={money(revenue.refunded)} hint={`${count(revenue.refund_count)} refund${revenue.refund_count === 1 ? "" : "s"}, ${count(revenue.voided_count)} voided`} hue={TONE.watch} />
                        </div>
                        <div className="mt-4">
                            <MiniColumns rows={revenue.months} format={money} hue={TONE.good} />
                        </div>
                    </Panel>
                )}

                {receivables && (
                    <Panel title="Owed to the company" description="Bills and invoices not yet paid" icon={Wallet} hue={late > 0 ? TONE.bad : TONE.watch} href={route("company.finance.payments.index")}>
                        <div className="grid grid-cols-2 gap-2.5">
                            <Figure label="Outstanding" value={money(receivables.outstanding)} hint={`${count(receivables.bills)} open`} hue={TONE.watch} />
                            <Figure label="Past due date" value={money(receivables.late_amount)} hint={`${count(receivables.late)} bill${receivables.late === 1 ? "" : "s"}`} hue={TONE.bad} tone={receivables.late > 0 ? "bad" : undefined} />
                        </div>
                        <h3 className="mb-2 mt-4 text-[13px] font-semibold text-ovs-crm-text-primary">How long it has been owed</h3>
                        <BarRows hue={TONE.watch} rows={receivables.ageing.map((row) => ({ label: row.label, value: row.value, display: money(row.value) }))} />
                    </Panel>
                )}

                {pipeline && (
                    <Panel title="Sales" description={`New leads and deals decided ${lowerPeriod}`} icon={Target} hue={NAVY} href={route("company.crm.deals.index")}>
                        <div className="grid grid-cols-2 gap-2.5">
                            <Figure label="New leads" value={count(pipeline.new_leads)} hint={`${count(pipeline.marketing_leads)} from marketing`} hue={NAVY} />
                            <Figure label="Won" value={count(pipeline.won)} hue={TONE.good} />
                            <Figure label="Lost" value={count(pipeline.lost)} hue={TONE.mute} />
                            <Figure label="Win rate" value={percent(pipeline.win_rate)} hint="Won out of won plus lost" hue={TEAL} />
                        </div>
                    </Panel>
                )}

                {products && (
                    <Panel title="Revenue by plan" description="Monthly recurring revenue by product" icon={Boxes} hue={NAVY}>
                        {products.length === 0 ? <Quiet>No active contract carries a plan yet.</Quiet> : <BarRows rows={products.map((row) => ({ label: `${row.plan} · ${count(row.subscriptions)}`, value: row.mrr, display: money(row.mrr) }))} hue={NAVY} />}
                    </Panel>
                )}
            </div>

            {unavailable.length > 0 && (
                <div className="mt-4 space-y-2.5">
                    {unavailable.map((item) => (
                        <CrmNotice key={item.key} tone="info" icon={Users} title={`${item.label}: not shown`}>
                            {item.reason}
                        </CrmNotice>
                    ))}
                </div>
            )}
        </Section>
    );
}

function Row({ term, detail, warn = false }: { term: string; detail: string; warn?: boolean }) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="min-w-0 text-ovs-crm-text-secondary">{term}</dt>
            <dd className="shrink-0 font-semibold tabular-nums" style={warn ? { color: "#B3331C" } : undefined}>
                <span className={warn ? undefined : "text-ovs-crm-text-primary"}>{detail}</span>
            </dd>
        </div>
    );
}
