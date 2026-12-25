import React from "react";
import { Link, router } from "@inertiajs/react";
import { BellRing, CheckCheck, FileWarning, Users } from "lucide-react";
import { CrmDataState, CrmNotice, CrmStatCard } from "@/pages/Company/design";
import { NAVY, Panel, Pill, Quiet, Section, TONE, Worklist } from "@/pages/Company/CommandCenter/parts";
import { count } from "@/pages/Company/CommandCenter/format";
import { useCanReach } from "@/pages/Company/design/useCanReach";
import { notificationApi } from "@/pages/Company/Account/notificationApi";
import { cn } from "@/lib/utils";
import { ICONS, HUES } from "./icons";
import type { Envelope, HomeNotificationItem, HomeNotificationsData, RoleHomePanel, RoleHomeStat, StatSection, TeamSection } from "./types";

/** Reload just one deferred section, for the Try again button of a section that could not be read. */
export const retry = (key: string) => router.reload({ only: [key] });

/** One section's envelope: an error with a retry, nothing at all when this person has none of it, or the content. */
function Guarded<T>({ envelope, name, reload, children }: { envelope: Envelope<T> | undefined; name: string; reload: string; children: (data: NonNullable<T>) => React.ReactNode }) {
    if (envelope === undefined) {
        return null;
    }

    if (envelope.status === "error") {
        return (
            <div className="rounded-[22px] bg-white shadow-ovs-crmCard ring-1 ring-ovs-crm-ink/10">
                <CrmDataState kind="error" compact title={`${name} could not be read`} description={envelope.message ?? "Try again in a moment."} onRetry={() => retry(reload)} />
            </div>
        );
    }

    return envelope.data === null || envelope.data === undefined ? null : <>{children(envelope.data as NonNullable<T>)}</>;
}

function StatGrid({ stats, label }: { stats: RoleHomeStat[]; label: string }) {
    return (
        <div aria-label={label} role="group" className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 xl:grid-cols-4">
            {stats.map((stat) => (
                <CrmStatCard
                    key={stat.key}
                    icon={ICONS[stat.key] ?? ICONS.default}
                    hue={HUES[stat.tone]}
                    label={stat.label}
                    value={typeof stat.value === "number" ? count(stat.value) : stat.value}
                    hint={stat.hint ?? ""}
                    href={stat.href ?? undefined}
                    alert={stat.tone === "bad"}
                />
            ))}
        </div>
    );
}

function StatBlock({ id, data, periodLabel }: { id: string; data: StatSection; periodLabel?: string }) {
    return (
        <Section id={id} title={data.title} description={periodLabel ? `${data.intro} · ${periodLabel}` : data.intro}>
            {data.stats.length > 0 ? <StatGrid stats={data.stats} label={data.title} /> : <Quiet>Nothing in your role can be counted here.</Quiet>}
            {data.notes.length > 0 && (
                <div className="mt-3 space-y-2">
                    {data.notes.map((note) => (
                        <CrmNotice key={note.key} tone="info" title={`${note.label}: not shown`}>
                            {note.reason}
                        </CrmNotice>
                    ))}
                </div>
            )}
        </Section>
    );
}

export function FlowSection({ envelope, periodLabel }: { envelope?: Envelope<StatSection | null>; periodLabel: string }) {
    return (
        <Guarded envelope={envelope} name="In the period" reload="flow">
            {(data) => <StatBlock id="flow" data={data} periodLabel={periodLabel} />}
        </Guarded>
    );
}

export function PersonalSection({ envelope, periodLabel }: { envelope?: Envelope<StatSection | null>; periodLabel: string }) {
    return (
        <Guarded envelope={envelope} name="Your work" reload="personal">
            {(data) => <StatBlock id="personal" data={data} periodLabel={periodLabel} />}
        </Guarded>
    );
}

/** What is waiting on this person: one panel each, drawn like the worklists beside the figures. */
export function QueuesSection({ envelope }: { envelope?: Envelope<RoleHomePanel[] | null> }) {
    return (
        <Guarded envelope={envelope} name="Queues" reload="queues">
            {(panels) =>
                panels.length === 0 ? null : (
                    <Section id="queues" title="Waiting on you" description="Your own pending work and the queues you can act on.">
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,340px),1fr))] gap-4">
                            {panels.map((panel) => (
                                <Panel key={panel.key} title={panel.title} description={`${panel.count > 0 ? `${count(panel.count)} in all. ` : ""}${panel.description}`} icon={FileWarning} hue={NAVY} href={panel.href}>
                                    <Worklist
                                        rows={panel.rows.map((row) => ({ ...row, href: row.href ?? "" }))}
                                        empty={panel.empty}
                                        render={(row: RoleHomePanel["rows"][number]) => (
                                            <>
                                                <span className="min-w-0">
                                                    <span className="block truncate font-semibold text-ovs-crm-text-primary">{row.title}</span>
                                                    {row.detail && <span className="block truncate text-[12px] text-ovs-crm-text-secondary">{row.detail}</span>}
                                                </span>
                                                {row.meta && <span className="shrink-0 text-[12px] text-ovs-crm-text-secondary">{row.meta}</span>}
                                            </>
                                        )}
                                    />
                                </Panel>
                            ))}
                        </div>
                    </Section>
                )
            }
        </Guarded>
    );
}

/** Per-person figures for someone who manages those people: one row each, the figures labelled beside the name. */
export function TeamSectionView({ envelope, periodLabel }: { envelope?: Envelope<TeamSection | null>; periodLabel: string }) {
    const canReach = useCanReach();

    return (
        <Guarded envelope={envelope} name="Team" reload="team">
            {(team) => (
                <Section id="team" title={team.title} description={`${team.intro} · ${periodLabel}`} actions={<Pill hue={NAVY}>{team.scope}</Pill>}>
                    {team.rows.length === 0 ? (
                        <Quiet>{team.empty}</Quiet>
                    ) : (
                        <ul className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,300px),1fr))] gap-3">
                            {team.rows.map((row, index) => {
                                const body = (
                                    <>
                                        <span className="flex min-w-0 items-center gap-2">
                                            <Users className="h-4 w-4 shrink-0 text-ovs-crm-text-secondary" aria-hidden="true" />
                                            <span className="min-w-0">
                                                <span className="block truncate text-[14px] font-semibold text-ovs-crm-text-primary">{row.title}</span>
                                                {row.detail && <span className="block truncate text-[12px] text-ovs-crm-text-secondary">{row.detail}</span>}
                                            </span>
                                        </span>
                                        <dl className="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-[12px] min-[420px]:grid-cols-4">
                                            {team.columns.map((column, i) => (
                                                <div key={column} className="min-w-0">
                                                    <dt className="break-words leading-tight text-ovs-crm-text-secondary">{column}</dt>
                                                    <dd className="font-semibold tabular-nums text-ovs-crm-text-primary">{row.values[i]}</dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </>
                                );
                                const shell = "block rounded-[18px] bg-white p-3 shadow-ovs-crmCard ring-1 ring-ovs-crm-ink/10";

                                return (
                                    <li key={`${row.title}-${index}`}>
                                        {row.href && canReach(row.href) ? (
                                            <Link href={row.href} className={cn(shell, "crm-lift focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25")}>
                                                {body}
                                            </Link>
                                        ) : (
                                            <div className={shell}>{body}</div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Section>
            )}
        </Guarded>
    );
}

function ago(iso: string | null): string {
    if (!iso) {
        return "";
    }

    const minutes = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60_000));

    if (minutes < 1) return "now";
    if (minutes < 60) return `${minutes}m`;
    if (minutes < 1_440) return `${Math.round(minutes / 60)}h`;
    if (minutes < 43_200) return `${Math.round(minutes / 1_440)}d`;

    return new Date(iso).toLocaleDateString(undefined, { day: "numeric", month: "short" });
}

/**
 * The reader's own notifications, as the server allowed them: unread count, priority, read state and a destination the
 * person may open. Opening one marks it read through the shared notification API, then goes where it points.
 */
export function NotificationsSection({ envelope }: { envelope?: Envelope<HomeNotificationsData | null> }) {
    const [working, setWorking] = React.useState(false);
    const [failed, setFailed] = React.useState(false);

    const open = (item: HomeNotificationItem, inbox: string) => {
        const go = () => router.visit(item.href ?? inbox);

        if (item.read) {
            go();

            return;
        }

        notificationApi(`/api/notifications/${item.id}/read`, { method: "PATCH" })
            .then(() => window.dispatchEvent(new Event("notification-read")))
            .catch(() => undefined)
            .finally(go);
    };

    const markAll = () => {
        setWorking(true);
        setFailed(false);
        notificationApi("/api/notifications/mark-all-read", { method: "POST" })
            .then(() => {
                window.dispatchEvent(new Event("notification-read-all"));
                retry("notifications");
            })
            .catch(() => setFailed(true))
            .finally(() => setWorking(false));
    };

    return (
        <Guarded envelope={envelope} name="Notifications" reload="notifications">
            {(data) => (
                <Panel
                    title="Notifications"
                    description={data.unread > 0 ? `${count(data.unread)} unread${data.more ? " or more" : ""}. Unread and urgent first.` : "Nothing unread."}
                    icon={BellRing}
                    hue={data.unread > 0 ? TONE.watch : NAVY}
                    href={data.href}
                >
                    {data.items.length === 0 ? (
                        <Quiet>You have no notification.</Quiet>
                    ) : (
                        <ul className="space-y-1.5" aria-label="Your notifications">
                            {data.items.map((item) => (
                                <li key={item.id}>
                                    <button
                                        type="button"
                                        onClick={() => open(item, data.href)}
                                        className="crm-lift flex min-h-10 w-full items-start gap-3 rounded-[14px] bg-white/70 px-3 py-2 text-left text-[13px] ring-1 ring-ovs-crm-ink/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25"
                                    >
                                        <span className={cn("mt-1.5 h-2 w-2 shrink-0 rounded-full", item.read ? "bg-transparent ring-1 ring-ovs-crm-ink/20" : "")} style={item.read ? undefined : { background: item.urgent ? TONE.bad : NAVY }} aria-hidden="true" />
                                        <span className="min-w-0 flex-1">
                                            <span className={cn("block truncate", item.read ? "font-medium text-ovs-crm-text-secondary" : "font-semibold text-ovs-crm-text-primary")}>
                                                <span className="sr-only">{item.read ? "Read: " : "Unread: "}</span>
                                                {item.title}
                                            </span>
                                            {item.message && <span className="block truncate text-[12px] text-ovs-crm-text-secondary">{item.message}</span>}
                                        </span>
                                        <span className="flex shrink-0 flex-col items-end gap-1">
                                            {item.urgent && <Pill hue={TONE.bad}>{item.priority === "high" ? "High" : "Urgent"}</Pill>}
                                            <span className="text-[11.5px] text-ovs-crm-text-secondary">{ago(item.at)}</span>
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {data.unread > 0 && (
                        <div className="mt-3 flex flex-wrap items-center gap-3">
                            <button
                                type="button"
                                onClick={markAll}
                                disabled={working}
                                className="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-white px-3 text-[12.5px] font-semibold text-ovs-crm-text-primary shadow-ovs-crmCard focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25 disabled:opacity-60"
                            >
                                <CheckCheck className="h-4 w-4" aria-hidden="true" />
                                {working ? "Marking…" : "Mark all as read"}
                            </button>
                            {failed && (
                                <span className="text-[12.5px] text-ovs-crm-text-secondary" role="alert">
                                    Could not mark them as read. Try again.
                                </span>
                            )}
                        </div>
                    )}
                </Panel>
            )}
        </Guarded>
    );
}
