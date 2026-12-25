import React from "react";
import { Deferred, router } from "@inertiajs/react";
import { FileWarning } from "lucide-react";
import { CompanyShell, CrmDataState, CrmNotice, CrmStatCard } from "@/pages/Company/design";
import { NAVY, Panel, Quiet, Section, Worklist } from "@/pages/Company/CommandCenter/parts";
import { count } from "@/pages/Company/CommandCenter/format";
import { ICONS, HUES } from "./icons";
import { PeriodBar, PERIOD_SECTIONS } from "./PeriodBar";
import { FlowSection, NotificationsSection, PersonalSection, QueuesSection, TeamSectionView } from "./Sections";
import type { HomePeriodData, HomeSections, RoleHomeData } from "./types";

const DEFERRED = ["flow", "personal", "team", "queues", "notifications"];

/** What the page is while its second request is out: the same shapes the sections will take, so nothing jumps when they arrive. */
function Loading() {
    return (
        <div className="space-y-8" role="status" aria-busy="true">
            <span className="sr-only">Loading the rest of your page</span>
            <CrmDataState kind="loading" shape="cards" rows={4} />
            <CrmDataState kind="loading" shape="cards" rows={4} />
            <CrmDataState kind="loading" shape="list" rows={3} />
        </div>
    );
}

/**
 * A role's home page. The server decides which figures, worklists and sections exist for this person; the page only draws
 * what it is given, so a block the person may not see is not here at all, not hidden.
 *
 * "Right now" and the worklists arrive with the page. The period figures, the person's own work, the queues waiting on
 * them, the team they manage and their notifications arrive in a second request; each can fail on its own and offers its
 * own retry, and a whole second request that fails offers one for the lot.
 */
export default function Index({ home, period, ...sections }: { home: RoleHomeData; period: HomePeriodData } & HomeSections) {
    const today = new Date().toLocaleDateString("en-IN", { weekday: "long", day: "numeric", month: "long" });
    const [busy, setBusy] = React.useState(false);
    const [failed, setFailed] = React.useState(false);

    React.useEffect(() => {
        const offs = [router.on("httpException", () => setFailed(true)), router.on("networkError", () => setFailed(true))];

        return () => offs.forEach((off) => off());
    }, []);

    const retryAll = () => {
        setFailed(false);
        router.reload({ only: [...PERIOD_SECTIONS, ...DEFERRED], onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };

    return (
        <CompanyShell title={home.title} rail={[]}>
            <header className="crm-hero crm-rise mb-5 rounded-[28px] px-5 py-5 sm:px-8 sm:py-7" aria-label={home.title}>
                <div className="min-w-0 [text-shadow:0_1px_10px_rgba(25,12,60,.3)]">
                    <h1 className="break-words text-[28px] font-light leading-[1.1] tracking-[-0.04em] sm:text-[38px]">
                        <span className="font-semibold">{home.title}</span>
                    </h1>
                    <p className="mt-1.5 text-[13px] font-medium text-white/85">
                        {today} · {home.intro}
                    </p>
                </div>
            </header>

            <div className="space-y-8 pb-12">
                <PeriodBar period={period} busy={busy} onBusy={setBusy} />

                {home.stats.length > 0 ? (
                    <Section id="now" title="Right now" description="What stands today, whatever period is chosen.">
                        <div aria-label="Right now" role="group" className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 xl:grid-cols-4">
                            {home.stats.map((stat) => (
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
                    </Section>
                ) : (
                    <CrmNotice tone="info" title="Nothing to show here yet">
                        Your role does not include any of the figures this page is made of. The menu above lists the pages your role can open.
                    </CrmNotice>
                )}

                {home.panels.length > 0 && (
                    <section aria-label="Worklists" className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,340px),1fr))] gap-4">
                        {home.panels.map((panel) => (
                            <Panel key={panel.key} title={panel.title} description={`${panel.count > 0 ? `${count(panel.count)} in all. ` : ""}${panel.description}`} icon={FileWarning} hue={NAVY} href={panel.href}>
                                {panel.rows.length === 0 ? (
                                    <Quiet>{panel.empty}</Quiet>
                                ) : (
                                    <Worklist
                                        rows={panel.rows.map((row) => ({ ...row, href: row.href ?? "" }))}
                                        empty={panel.empty}
                                        render={(row: RoleHomeData["panels"][number]["rows"][number]) => (
                                            <>
                                                <span className="min-w-0">
                                                    <span className="block truncate font-semibold text-ovs-crm-text-primary">{row.title}</span>
                                                    {row.detail && <span className="block truncate text-[12px] text-ovs-crm-text-secondary">{row.detail}</span>}
                                                </span>
                                                {row.meta && <span className="shrink-0 text-[12px] text-ovs-crm-text-secondary">{row.meta}</span>}
                                            </>
                                        )}
                                    />
                                )}
                            </Panel>
                        ))}
                    </section>
                )}

                {failed ? (
                    <div className="rounded-[22px] bg-white shadow-ovs-crmCard ring-1 ring-ovs-crm-ink/10">
                        <CrmDataState kind="error" title="The rest of this page could not be loaded" description="Your connection may have dropped. Nothing was changed." onRetry={retryAll} />
                    </div>
                ) : (
                    <Deferred data={DEFERRED} fallback={<Loading />}>
                        <div className={busy ? "space-y-8 opacity-60 transition-opacity motion-reduce:transition-none" : "space-y-8 transition-opacity motion-reduce:transition-none"} aria-busy={busy}>
                            <FlowSection envelope={sections.flow} periodLabel={period.label} />
                            <PersonalSection envelope={sections.personal} periodLabel={period.label} />
                            <div className="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                                <NotificationsSection envelope={sections.notifications} />
                                <div className="min-w-0 xl:col-span-1">
                                    <QueuesSection envelope={sections.queues} />
                                </div>
                            </div>
                            <TeamSectionView envelope={sections.team} periodLabel={period.label} />
                        </div>
                    </Deferred>
                )}

                {home.notes.length > 0 && (
                    <section aria-label="Not available" className="space-y-2">
                        {home.notes.map((note) => (
                            <CrmNotice key={note.key} tone="info" title={`${note.label}: not shown`}>
                                {note.reason}
                            </CrmNotice>
                        ))}
                    </section>
                )}
            </div>
        </CompanyShell>
    );
}
