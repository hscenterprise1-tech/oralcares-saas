import React from "react";
import { router } from "@inertiajs/react";
import { CrmButton, CrmDatePicker } from "@/pages/Company/design";
import { PillTabs } from "@/pages/Company/CommandCenter/parts";
import type { HomePeriodData, PeriodPreset } from "./types";

/** The deferred sections that depend on the chosen dates; the first row ("right now") never does. */
export const PERIOD_SECTIONS = ["period", "flow", "personal", "team"];

const ORDER: PeriodPreset[] = ["today", "yesterday", "week", "month", "quarter", "custom"];

/**
 * The period choice for the sections that depend on it: one preset at a time, or a custom range.
 *
 * The choice lives in the address (`period`, `from`, `to`), so it survives a reload, can be shared and is validated by the
 * server, which falls back to today and says why when the dates are wrong. Picking one reloads only the sections that
 * depend on it.
 */
export function PeriodBar({ period, busy, onBusy }: { period: HomePeriodData; busy: boolean; onBusy: (busy: boolean) => void }) {
    const [customOpen, setCustomOpen] = React.useState(period.preset === "custom");
    const [from, setFrom] = React.useState(period.from);
    const [to, setTo] = React.useState(period.to);
    const invalid = from === "" || to === "" || from > to || to > period.today;

    const go = (query: Record<string, string>) => {
        router.get(window.location.pathname, query, {
            only: PERIOD_SECTIONS,
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onStart: () => onBusy(true),
            onFinish: () => onBusy(false),
        });
    };

    const choose = (preset: PeriodPreset) => {
        if (preset === "custom") {
            setCustomOpen(true);

            return;
        }

        setCustomOpen(false);
        go(preset === "today" ? {} : { period: preset });
    };

    return (
        <section aria-label="Period" className="space-y-2">
            <div className="flex flex-wrap items-center gap-3">
                <PillTabs<PeriodPreset>
                    label="Period"
                    options={ORDER.map((value) => ({ value, label: period.presets[value] }))}
                    value={customOpen ? "custom" : period.preset}
                    onChange={choose}
                />
                <p className="text-[12.5px] font-medium text-ovs-crm-text-secondary" role="status" aria-live="polite">
                    {busy ? "Updating…" : period.label}
                </p>
            </div>

            {customOpen && (
                <form
                    className="flex flex-wrap items-end gap-3 rounded-[18px] bg-white p-3 shadow-ovs-crmCard"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (!invalid) {
                            go({ period: "custom", from, to });
                        }
                    }}
                >
                    <label className="grid gap-1 text-[12px] font-semibold text-ovs-crm-text-secondary">
                        From
                        <CrmDatePicker value={from} max={period.today} onChange={(event) => setFrom(event.target.value)} aria-label="From date" clearable={false} />
                    </label>
                    <label className="grid gap-1 text-[12px] font-semibold text-ovs-crm-text-secondary">
                        To
                        <CrmDatePicker value={to} max={period.today} onChange={(event) => setTo(event.target.value)} aria-label="To date" clearable={false} />
                    </label>
                    <CrmButton type="submit" tone="primary" disabled={invalid || busy}>
                        Show this range
                    </CrmButton>
                    {invalid && (
                        <p className="basis-full text-[12px] text-ovs-crm-text-secondary" role="alert">
                            {from > to ? "The first date is after the last." : to > period.today ? "A range cannot end after today." : "Choose both dates."}
                        </p>
                    )}
                </form>
            )}

            {period.notice && (
                <p className="text-[12.5px] font-medium text-ovs-crm-text-secondary" role="alert">
                    {period.notice}
                </p>
            )}
        </section>
    );
}
