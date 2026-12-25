import React from "react";
import { Activity, Gauge, HeartPulse, Hourglass, PauseCircle, Rocket, ScrollText, ShieldAlert } from "lucide-react";
import { CrmNotice } from "@/pages/Company/design";
import { BarRows, Empty, Figure, NAVY, Panel, Pill, Quiet, Section, StackedBar, TEAL, TONE, Worklist } from "./parts";
import { ago, count, percent, sentence, when } from "./format";
import type { OperationsData } from "./types";

const GRID = "grid grid-cols-[repeat(auto-fit,minmax(min(100%,320px),1fr))] gap-4";

/**
 * How the SaaS itself is running: customer health, contracts, entitlements,
 * trials, provisioning, onboarding and suspensions. Each list is a short
 * worklist of real rows that open the record; the number above it is the true
 * total, not the length of the list.
 */
export default function OperationsSection({ operations }: { operations: OperationsData }) {
    const { customer_health: health, contracts, entitlements, trials, provisioning, onboarding, suspended } = operations;

    if (!health && !contracts && !entitlements && !trials && !provisioning && !onboarding && !suspended) {
        return (
            <Section id="operations" title="SaaS operations">
                <Empty icon={Activity} title="No operations figures are open to your role" description="This section covers customer health, contracts, trials, provisioning and onboarding." />
            </Section>
        );
    }

    return (
        <Section id="operations" title="SaaS operations" description="Customer and contract health, entitlements, trials, provisioning, onboarding and suspensions.">
            <div className={GRID}>
                {health && (
                    <Panel title="Customer health" description="Churn risk across paying customers" icon={HeartPulse} hue={TONE.bad}>
                        {health.snapshot_is_stale && (
                            <CrmNotice tone="warn" title="Health figures are out of date" className="mb-3">
                                {health.snapshot_latest ? `Last computed ${ago(health.snapshot_latest)}.` : "They have never been computed."} Risk and renewal counts may be behind.
                            </CrmNotice>
                        )}
                        <StackedBar
                            caption="Paying customers by churn risk"
                            segments={[
                                { label: "High risk", value: health.high_risk, hue: TONE.bad },
                                { label: "Medium", value: health.medium_risk, hue: TONE.watch },
                                { label: "Low", value: health.low_risk, hue: TONE.good },
                            ]}
                        />
                        <p className="mt-3 text-[12.5px] text-ovs-crm-text-secondary">{health.average_score !== null ? `Average health score ${health.average_score} out of 100 across ${count(health.accounts)} customers.` : "No health score has been computed yet."}</p>
                        <h3 className="mb-2 mt-4 text-[13px] font-semibold text-ovs-crm-text-primary">Highest risk first</h3>
                        <Worklist
                            hue={TONE.bad}
                            rows={health.worklist}
                            empty="No customer is rated high risk."
                            render={(row) => (
                                <>
                                    <span className="min-w-0 truncate font-semibold text-ovs-crm-text-primary">{row.name}</span>
                                    <span className="shrink-0 text-ovs-crm-text-secondary">{row.health_score !== null ? `Score ${row.health_score}` : "No score"}</span>
                                </>
                            )}
                        />
                    </Panel>
                )}

                {contracts && (
                    <Panel title="Contract health" description="Every contract held by a customer" icon={ScrollText} hue={TEAL} href={route("company.customer-success.subscriptions.index")}>
                        <StackedBar
                            caption="Contracts by status"
                            segments={[
                                { label: "Active", value: contracts.by_status.active ?? 0, hue: TONE.good },
                                { label: "Suspended", value: contracts.by_status.suspended ?? 0, hue: TONE.bad },
                                { label: "Expired", value: contracts.by_status.expired ?? 0, hue: TONE.mute },
                                { label: "Cancelled", value: contracts.by_status.cancelled ?? 0, hue: "#B8C0CC" },
                                { label: "Pending", value: (contracts.by_status.pending ?? 0) + (contracts.by_status.draft ?? 0), hue: TONE.watch },
                            ]}
                        />
                        <h3 className="mb-2 mt-4 flex items-center gap-2 text-[13px] font-semibold text-ovs-crm-text-primary">
                            Active but past their end date <Pill hue={contracts.active_past_end_date > 0 ? TONE.watch : TONE.mute}>{count(contracts.active_past_end_date)}</Pill>
                        </h3>
                        <Worklist
                            hue={TONE.watch}
                            rows={contracts.worklist}
                            empty="No active contract has run past its end date."
                            render={(row) => (
                                <>
                                    <span className="min-w-0 truncate font-semibold text-ovs-crm-text-primary">{row.name}</span>
                                    <span className="shrink-0 text-ovs-crm-text-secondary">Ended {row.ended}</span>
                                </>
                            )}
                        />
                    </Panel>
                )}

                {entitlements && (
                    <Panel title="Entitlements" description="Customers against what they bought" icon={Gauge} hue={TONE.watch} href={route("company.customer-success.accounts.index")}>
                        <div className="grid grid-cols-2 gap-2.5">
                            <Figure label="Over their seats" value={count(entitlements.seats_over)} tone={entitlements.seats_over > 0 ? "watch" : undefined} hint={`${count(entitlements.seats_near)} within 10% of the limit`} hue={NAVY} />
                            <Figure label="Over their branches" value={count(entitlements.branches_over)} tone={entitlements.branches_over > 0 ? "watch" : undefined} hint={`${count(entitlements.branches_near)} within 10% of the limit`} hue={NAVY} />
                        </div>
                        <p className="mt-3 text-[12.5px] text-ovs-crm-text-secondary">Read from the Customer Success snapshot, which is the one place usage is compared with the plan.</p>
                    </Panel>
                )}

                {trials && (
                    <Panel title="Trials" description="Evaluations running and ending soon" icon={Hourglass} hue={NAVY} href={route("company.crm.trials.index")}>
                        <div className="grid grid-cols-3 gap-2.5">
                            <Figure compact label="Running" value={count(trials.running)} hue={NAVY} />
                            <Figure compact label="End this week" value={count(trials.ending_soon)} tone={trials.ending_soon > 0 ? "watch" : undefined} hue={TONE.watch} />
                            <Figure compact label="In grace" value={count(trials.in_grace)} hue={TEAL} />
                        </div>
                        <h3 className="mb-2 mt-4 text-[13px] font-semibold text-ovs-crm-text-primary">Ending first</h3>
                        <Worklist
                            rows={trials.worklist}
                            empty="No trial ends in the next week."
                            render={(row) => (
                                <>
                                    <span className="min-w-0 truncate font-semibold text-ovs-crm-text-primary">{row.name}</span>
                                    <span className="shrink-0 text-ovs-crm-text-secondary">Ends {row.ends}</span>
                                </>
                            )}
                        />
                    </Panel>
                )}

                {provisioning && (
                    <Panel title="Provisioning" description="Setting up a customer's clinic after a win, last 30 days" icon={Rocket} hue={provisioning.failed_open > 0 ? TONE.bad : TEAL}>
                        <BarRows hue={NAVY} rows={Object.entries(provisioning.last_30_days).map(([status, value]) => ({ label: sentence(status), value, display: count(value) }))} />
                        <h3 className="mb-2 mt-4 flex items-center gap-2 text-[13px] font-semibold text-ovs-crm-text-primary">
                            Failures still open <Pill hue={provisioning.failed_open > 0 ? TONE.bad : TONE.mute}>{count(provisioning.failed_open)}</Pill>
                        </h3>
                        <Worklist
                            hue={TONE.bad}
                            rows={provisioning.worklist}
                            empty="No provisioning run is in a failed state."
                            render={(row) => (
                                <>
                                    <span className="min-w-0">
                                        <span className="block truncate font-semibold text-ovs-crm-text-primary">{row.organization ?? "A new customer"}</span>
                                        <span className="block truncate text-[12px] text-ovs-crm-text-secondary">{row.error ?? `Failed at ${row.stage ?? "an unknown stage"}`}</span>
                                    </span>
                                    <span className="shrink-0 text-right text-[12px] text-ovs-crm-text-secondary">
                                        {row.attempts} tr{row.attempts === 1 ? "y" : "ies"}
                                        <br />
                                        {when(row.failed_at)}
                                    </span>
                                </>
                            )}
                        />
                    </Panel>
                )}

                {onboarding && (
                    <Panel title="Onboarding" description="Customers with a contract that have finished setting up" icon={ShieldAlert} hue={TONE.good} href={route("company.customer-success.setup.index")}>
                        <Figure label="Completed" value={percent(onboarding.completion_rate)} hint={`${count(onboarding.completed)} of ${count(onboarding.subscribed)} customers`} hue={TONE.good} />
                        <p className="mt-3 text-[12.5px] text-ovs-crm-text-secondary">{count(onboarding.in_progress)} still being set up.</p>
                    </Panel>
                )}

                {suspended && (
                    <Panel title="Suspended" description="Customers whose access is switched off" icon={PauseCircle} hue={TONE.bad}>
                        <div className="grid grid-cols-2 gap-2.5">
                            <Figure label="Suspended clinics" value={count(suspended.clinics)} tone={suspended.clinics > 0 ? "bad" : undefined} hue={TONE.mute} />
                            <Figure label="Suspended contracts" value={count(suspended.contracts)} tone={suspended.contracts > 0 ? "bad" : undefined} hue={TONE.mute} />
                        </div>
                        <div className="mt-3">
                            <Worklist
                                hue={TONE.bad}
                                rows={suspended.worklist}
                                empty="Nothing is suspended."
                                render={(row) => (
                                    <>
                                        <span className="min-w-0 truncate font-semibold text-ovs-crm-text-primary">{row.organization}</span>
                                        <span className="shrink-0 truncate text-ovs-crm-text-secondary">{row.clinic}</span>
                                    </>
                                )}
                            />
                        </div>
                    </Panel>
                )}
            </div>
            <div className="mt-4">
                <Quiet>Payment failure and recovery is shown under Owed to the company: the ledger records money received, not payments that failed.</Quiet>
            </div>
        </Section>
    );
}
