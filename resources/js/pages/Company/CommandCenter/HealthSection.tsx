import React from "react";
import { Activity, Database, HardDrive, Mail, MessageCircle, ServerCog, ShieldCheck, Timer, Layers } from "lucide-react";
import type { LucideIcon } from "lucide-react";
import { CrmCard, CrmNotice, CrmTile } from "@/pages/Company/design";
import { Empty, HEALTH_HUE, HEALTH_WORD, NAVY, Section, StatusBadge, TONE } from "./parts";
import { count, when } from "./format";
import type { HealthData, HealthState } from "./types";

const ORDER: HealthState[] = ["critical", "warning", "healthy", "unavailable"];

const ICON: Record<string, LucideIcon> = {
    application: ServerCog,
    database: Database,
    queue: Layers,
    failed_jobs: ShieldCheck,
    scheduler: Timer,
    storage: HardDrive,
    backups: HardDrive,
    whatsapp: MessageCircle,
    email: Mail,
};

/**
 * System health, with one rule it never breaks: a check that cannot read its
 * subject says "unavailable" and why. It is never drawn green. The overall
 * state is the worst of the checks that could be read, and the unavailable ones
 * are counted beside it so a quiet page cannot pass for a healthy platform.
 */
export default function HealthSection({ health }: { health: HealthData }) {
    if (health.checks.length === 0) {
        return (
            <Section id="health" title="System health">
                <Empty icon={Activity} title="System health is not open to your role" description="It needs the platform and integrations permissions." />
            </Section>
        );
    }

    const unavailable = health.counts.unavailable ?? 0;

    return (
        <Section id="health" title="System health" description={`Read when this page loaded, ${when(health.checked_at)}. Nothing here is a live monitor.`} actions={health.overall ? <StatusBadge state={health.overall} /> : undefined}>
            <ul className="mb-4 flex flex-wrap gap-x-5 gap-y-1 text-[13px] text-ovs-crm-text-secondary" aria-label="Summary of checks">
                {ORDER.map((state) => (
                    <li key={state} className="flex items-center gap-2">
                        <span className="h-2.5 w-2.5 rounded-full" style={{ background: HEALTH_HUE[state] }} aria-hidden="true" />
                        <span className="font-semibold tabular-nums text-ovs-crm-text-primary">{count(health.counts[state] ?? 0)}</span> {HEALTH_WORD[state].toLowerCase()}
                    </li>
                ))}
            </ul>

            {unavailable > 0 && (
                <CrmNotice tone="info" className="mb-4" title={`${count(unavailable)} check${unavailable === 1 ? " cannot" : "s cannot"} be read from here`}>
                    “Unavailable” means this page has no way to see that subject, not that it is fine. Each card says why.
                </CrmNotice>
            )}

            <ul className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,320px),1fr))] gap-3" aria-label="Checks">
                {health.checks.map((check) => (
                    <li key={check.key} className="flex min-w-0">
                        <CrmCard plain className="flex w-full min-w-0 flex-col !p-4">
                            <div className="flex items-start gap-3">
                                <CrmTile icon={ICON[check.key] ?? Activity} hue={HEALTH_HUE[check.status]} size="lg" />
                                <h3 className="min-w-0 flex-1 text-[15px] font-semibold leading-[20px] text-ovs-crm-text-primary">{check.label}</h3>
                                <StatusBadge state={check.status} />
                            </div>
                            <p className="mt-2.5 text-[13px] leading-[18px] text-ovs-crm-text-primary">{check.summary}</p>
                            {check.facts.length > 0 && (
                                <dl className="mt-3 space-y-1 border-t border-ovs-crm-border/60 pt-3 text-[13px]">
                                    {check.facts.map((fact) => (
                                        <div key={fact.label} className="flex items-baseline justify-between gap-3">
                                            <dt className="shrink-0 text-ovs-crm-text-secondary">{fact.label}</dt>
                                            <dd className="min-w-0 break-words text-right font-medium text-ovs-crm-text-primary">{fact.value}</dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </CrmCard>
                    </li>
                ))}
            </ul>

            {health.incidents && (
                <CrmCard plain className="mt-4 !p-4">
                    <h3 className="text-[15px] font-semibold text-ovs-crm-text-primary">Failures in the last 24 hours</h3>
                    <dl className="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                        <Incident label="Failed jobs" value={health.incidents.failed_jobs} />
                        <Incident label="Provisioning failures" value={health.incidents.provisioning_failures} />
                        <Incident label="Failed deliveries" value={health.incidents.failed_deliveries} />
                        <Incident label="Refused actions" value={health.incidents.refused_actions} />
                    </dl>
                    <p className="mt-3 text-[12.5px] text-ovs-crm-text-secondary">{health.incidents.not_provided}</p>
                </CrmCard>
            )}
        </Section>
    );
}

function Incident({ label, value }: { label: string; value: number | null }) {
    const bad = Boolean(value);

    return (
        <div className="rounded-[16px] p-3" style={{ background: `color-mix(in srgb, ${bad ? TONE.watch : NAVY} 10%, #FFFFFF)` }}>
            <dt className="text-[12px] font-medium text-ovs-crm-text-secondary">{label}</dt>
            <dd className="mt-1 text-[22px] font-semibold leading-[1.1] tabular-nums text-ovs-crm-text-primary">{value === null ? "Unavailable" : count(value)}</dd>
        </div>
    );
}
