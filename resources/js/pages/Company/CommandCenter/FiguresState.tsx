import React from "react";
import { AlertTriangle, CheckCircle2, Hourglass, Loader2, RefreshCw } from "lucide-react";
import { CrmButton, CrmNotice } from "@/pages/Company/design";
import { Section } from "./parts";
import { ago, when } from "./format";
import type { FiguresMeta } from "./types";

/** The one line under the page title that says how current the whole-book figures are. */
export function figuresLine(figures: FiguresMeta): string {
    const counted = figures.computed_at ? when(figures.computed_at) : "";

    switch (figures.state) {
        case "preparing":
            return "figures are being prepared";
        case "refreshing":
            return `figures counted ${counted} · refreshing`;
        case "waiting":
            return counted ? `figures counted ${counted} · waiting for a worker` : "waiting for a background worker";
        case "failed":
            return counted ? `figures counted ${counted} · last refresh failed` : "figures could not be prepared";
        default:
            return `figures counted ${counted}`;
    }
}

const ISSUES = ["preparing", "refreshing", "waiting", "failed"];

/**
 * What the whole-book figures are doing, said in words, with the one action that helps.
 *
 * It sits above the sections and is a live region, so a screen reader hears "Figures are being prepared" and,
 * later, "Figures updated". Nothing is shown while the figures are simply current.
 */
export function FiguresNotice({ figures, retry, retrying, updated }: { figures: FiguresMeta; retry: () => void; retrying: boolean; updated: boolean }) {
    const counted = figures.computed_at ? `${when(figures.computed_at)} (${ago(figures.computed_at)})` : null;
    const spinner = <Loader2 aria-hidden="true" className="h-5 w-5 animate-spin text-ovs-crm-ink motion-reduce:animate-none" />;
    const again = (
        <CrmButton tone="secondary" icon={RefreshCw} onClick={retry} loading={retrying}>
            Try again
        </CrmButton>
    );

    return (
        <div role="status" aria-live="polite" className="empty:hidden">
            {updated && !ISSUES.includes(figures.state) && (
                <CrmNotice tone="good" icon={CheckCircle2} title="Figures updated">
                    The page now shows the latest count{counted ? `, taken ${counted}` : ""}.
                </CrmNotice>
            )}
            {figures.state === "preparing" && (
                <CrmNotice tone="info" leading={spinner} title="Figures are being prepared">
                    Customers, contracts, money and operations are counted across the whole customer book by a background worker. This page fills in by itself; there is no need to reload it.
                </CrmNotice>
            )}
            {figures.state === "refreshing" && (
                <CrmNotice tone="info" leading={spinner} title="Updating the figures">
                    You are looking at the count from {counted}. A new count is running and will replace these figures when it is ready.
                </CrmNotice>
            )}
            {figures.state === "waiting" && (
                <CrmNotice tone="warn" icon={Hourglass} title="Waiting for a background worker" actions={again}>
                    A count was requested {ago(figures.refresh?.requested_at)} but no worker has started it.{counted ? ` The figures shown were counted ${counted}.` : ""} If this stays, the queue worker is not running.
                </CrmNotice>
            )}
            {figures.state === "failed" && (
                <CrmNotice tone="bad" icon={AlertTriangle} title="The figures could not be refreshed" actions={again}>
                    {figures.refresh?.message ?? "The count did not finish."}{" "}
                    {counted ? `You are looking at the count from ${counted}.` : "There are no figures to show yet."}
                    {figures.refresh?.failed_at ? ` It failed ${ago(figures.refresh.failed_at)}.` : ""}
                </CrmNotice>
            )}
        </div>
    );
}

/** A section's place while its figures have never been counted: quiet blocks the shape of the real ones, not zeros. */
export function FiguresPlaceholder({ id, title, description, figures }: { id: string; title: string; description: string; figures: FiguresMeta }) {
    const working = figures.state === "preparing" || figures.state === "refreshing";

    return (
        <Section id={id} title={title} description={description}>
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-busy={working}>
                {[0, 1, 2, 3].map((n) => (
                    <div key={n} aria-hidden="true" className={`h-[104px] rounded-[22px] bg-white shadow-ovs-crmCard ring-1 ring-ovs-crm-ink/10 ${working ? "animate-pulse motion-reduce:animate-none" : ""}`} />
                ))}
            </div>
            <p className="mt-3 text-[12.5px] text-ovs-crm-text-secondary">
                {working ? "These figures appear as soon as the count finishes." : "These figures are not available until a count has finished."}
            </p>
        </Section>
    );
}
