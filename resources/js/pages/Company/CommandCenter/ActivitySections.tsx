import React from "react";
import { Link } from "@inertiajs/react";
import { ArrowUpRight, Building2, CircleDollarSign, Headset, Rocket, ServerCog, ScrollText, Target } from "lucide-react";
import type { LucideIcon } from "lucide-react";
import { CrmCard, CrmTile, inkOf, washStyle } from "@/pages/Company/design";
import { Empty, NAVY, Section, TEAL, TONE } from "./parts";
import { when } from "./format";
import type { ActivityEntry, QuickAction } from "./types";

const GROUP: Record<string, { icon: LucideIcon; hue: string }> = {
    Customers: { icon: Building2, hue: NAVY },
    Money: { icon: CircleDollarSign, hue: TONE.good },
    Support: { icon: Headset, hue: TONE.bad },
    Sales: { icon: Target, hue: TEAL },
    System: { icon: ServerCog, hue: TONE.mute },
};

/**
 * Quick actions are shortcuts to pages that already exist, each offered only to
 * a viewer who could open it. None changes anything: acting on an alert or an
 * approval happens in its own card, with a confirmation, on the server.
 */
export function QuickActionsSection({ actions }: { actions: QuickAction[] }) {
    const groups = Array.from(new Set(actions.map((action) => action.group)));

    return (
        <Section id="quick-actions" title="Quick actions" description="Open the page where the work is done.">
            {actions.length === 0 ? (
                <Empty icon={Rocket} title="No shortcuts for your role" description="Shortcuts appear for the pages your role can open." />
            ) : (
                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,300px),1fr))] gap-4">
                    {groups.map((group) => {
                        const look = GROUP[group] ?? { icon: ScrollText, hue: NAVY };

                        return (
                            <CrmCard plain key={group} className="!p-4">
                                <div className="flex items-center gap-2.5">
                                    <CrmTile icon={look.icon} hue={look.hue} size="sm" />
                                    <h3 className="text-[15px] font-semibold text-ovs-crm-text-primary">{group}</h3>
                                </div>
                                <ul className="mt-3 space-y-1.5">
                                    {actions
                                        .filter((action) => action.group === group)
                                        .map((action) => (
                                            <li key={action.key}>
                                                <Link
                                                    href={action.href}
                                                    className="crm-lift flex min-h-11 items-center justify-between gap-3 rounded-[14px] px-3 py-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25"
                                                    style={washStyle(look.hue, 8)}
                                                >
                                                    <span className="min-w-0">
                                                        <span className="block text-[13.5px] font-semibold text-ovs-crm-text-primary">{action.label}</span>
                                                        <span className="block text-[12px] text-ovs-crm-text-secondary">{action.hint}</span>
                                                    </span>
                                                    <ArrowUpRight className="h-4 w-4 shrink-0" style={{ color: inkOf(look.hue) }} aria-hidden="true" />
                                                </Link>
                                            </li>
                                        ))}
                                </ul>
                            </CrmCard>
                        );
                    })}
                </div>
            )}
        </Section>
    );
}

/** Who did what, to what, and when: read from the records the work itself wrote. */
export function ActivitySection({ activity }: { activity: { entries: ActivityEntry[]; href: string; limit: number } }) {
    return (
        <Section
            id="activity"
            title="Recent activity"
            description="The latest Company actions from the audit trail. Clinic activity is never shown here."
            actions={
                <Link href={activity.href} className="inline-flex min-h-8 items-center gap-1 rounded-full px-3 text-[13px] font-semibold text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25" style={{ background: NAVY }}>
                    Open the full audit trail <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                </Link>
            }
        >
            {activity.entries.length === 0 ? (
                <Empty icon={ScrollText} title="No activity yet" description="Actions appear here as people work." />
            ) : (
                <CrmCard plain className="overflow-hidden !p-0">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[560px] text-left text-[13px]">
                            <caption className="sr-only">Recent Company activity</caption>
                            <thead className="text-[12px] font-semibold uppercase tracking-[0.04em] text-ovs-crm-text-secondary" style={washStyle(NAVY, 8)}>
                                <tr>
                                    <th scope="col" className="px-4 py-3">When</th>
                                    <th scope="col" className="px-4 py-3">Who</th>
                                    <th scope="col" className="px-4 py-3">What</th>
                                    <th scope="col" className="px-4 py-3">About</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-ovs-crm-border/50">
                                {activity.entries.map((entry) => (
                                    <tr key={entry.id}>
                                        <td className="whitespace-nowrap px-4 py-2.5 text-ovs-crm-text-secondary">{when(entry.at)}</td>
                                        <td className="px-4 py-2.5 font-medium text-ovs-crm-text-primary">{entry.actor}</td>
                                        <td className="px-4 py-2.5 text-ovs-crm-text-primary">
                                            {entry.action}
                                            {entry.detail && <span className="block text-[12px] text-ovs-crm-text-secondary">{entry.detail}</span>}
                                        </td>
                                        <td className="px-4 py-2.5 text-ovs-crm-text-secondary">
                                            {entry.entity ? (
                                                entry.entity.href ? (
                                                    <Link href={entry.entity.href} className="font-semibold hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25" style={{ color: inkOf(NAVY) }}>
                                                        {entry.entity.label} #{entry.entity.id}
                                                    </Link>
                                                ) : (
                                                    <>
                                                        {entry.entity.label}
                                                        {entry.entity.id !== null ? ` #${entry.entity.id}` : ""}
                                                    </>
                                                )
                                            ) : (
                                                "—"
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </CrmCard>
            )}
        </Section>
    );
}
