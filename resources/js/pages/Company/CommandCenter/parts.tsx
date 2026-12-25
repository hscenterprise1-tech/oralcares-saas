import React from "react";
import { Link } from "@inertiajs/react";
import type { LucideIcon } from "lucide-react";
import { CrmEmpty, CrmProgress, CrmTitledCard, inkOf, washStyle } from "@/pages/Company/design";
import { useCanReach } from "@/pages/Company/design/useCanReach";
import { cn } from "@/lib/utils";
import { count, share } from "./format";
import type { HealthState } from "./types";

/**
 * The Command Center speaks the Dashboard's language: washed tiles, gradient
 * icon chips and coloured bars. Colour is spent on meaning. Green, amber and
 * coral appear only where something is well, watched or wrong; navy and teal
 * are the page's own accents; every bar and dot sits beside its words, so no
 * colour is ever the only signal.
 */
export const TONE = { good: "#2FA96B", watch: "#E8912D", bad: "#E8593C", mute: "#64748B" } as const;
export const NAVY = "#235496";
export const TEAL = "#0E8793";

export function Section({
    id,
    title,
    description,
    actions,
    children,
}: {
    id: string;
    title: string;
    description?: React.ReactNode;
    actions?: React.ReactNode;
    children: React.ReactNode;
}) {
    const headingId = `${id}-heading`;

    return (
        <section id={id} aria-labelledby={headingId} className="scroll-mt-24">
            <div className="mb-3 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div className="min-w-0">
                    <h2 id={headingId} className="text-[20px] font-semibold tracking-[-0.03em] text-ovs-crm-text-primary">
                        {title}
                    </h2>
                    {description && <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-secondary">{description}</p>}
                </div>
                {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
            </div>
            {children}
        </section>
    );
}

/** A titled card with a coloured icon, linking to the page its figures come from when the viewer can open it. */
export function Panel({
    title,
    description,
    icon,
    hue = NAVY,
    href,
    children,
    className,
}: {
    title: string;
    description?: string;
    icon?: LucideIcon;
    hue?: string;
    href?: string | null;
    children: React.ReactNode;
    className?: string;
}) {
    const canReach = useCanReach();
    const link = href && canReach(href) ? href : undefined;

    return (
        <div className={cn("min-w-0", className)}>
            <CrmTitledCard title={title} icon={icon} hue={hue} href={link}>
                {description && <p className="mt-2 text-[12.5px] leading-[17px] text-ovs-crm-text-secondary">{description}</p>}
                <div className="mt-3 min-w-0 flex-1">{children}</div>
            </CrmTitledCard>
        </div>
    );
}

/** One figure on a washed tile, with its label and, when it helps, one line saying what it is. */
export function Figure({
    label,
    value,
    hint,
    hue = NAVY,
    tone,
    compact = false,
}: {
    label: string;
    value: React.ReactNode;
    hint?: React.ReactNode;
    hue?: string;
    tone?: "bad" | "watch" | "good";
    /** For three tiles side by side in a narrow card, where a long figure must still fit whole. */
    compact?: boolean;
}) {
    const colour = tone ? TONE[tone] : hue;

    return (
        <div className="min-w-0 rounded-[16px] p-3" style={washStyle(colour, 12)}>
            <p className="text-[12px] font-medium leading-[16px] text-ovs-crm-text-secondary">{label}</p>
            <p className={cn("mt-1 break-words font-semibold leading-[1.15] tracking-[-0.03em] tabular-nums", compact ? "text-[17px]" : "text-[22px]")} style={{ color: tone ? inkOf(colour) : undefined }}>
                <span className={tone ? undefined : "text-ovs-crm-text-primary"}>{value}</span>
            </p>
            {hint && <p className="mt-1 text-[12px] leading-[16px] text-ovs-crm-text-secondary">{hint}</p>}
        </div>
    );
}

export interface Segment {
    label: string;
    value: number;
    hue: string;
}

/** One bar split into coloured parts, with a legend that carries every number. */
export function StackedBar({ segments, caption }: { segments: Segment[]; caption: string }) {
    const total = segments.reduce((sum, segment) => sum + segment.value, 0);
    const summary = segments.filter((s) => s.value > 0).map((s) => `${s.label} ${count(s.value)}`).join(", ");

    return (
        <div>
            <div role="img" aria-label={`${caption}: ${summary || "none"}`} className="flex h-3.5 w-full overflow-hidden rounded-full bg-white shadow-[inset_0_0_0_1px_rgba(16,24,40,0.07)]">
                {total > 0 &&
                    segments
                        .filter((segment) => segment.value > 0)
                        .map((segment) => (
                            <span
                                key={segment.label}
                                style={{ width: `${(segment.value / total) * 100}%`, background: `linear-gradient(180deg, ${segment.hue}, color-mix(in srgb, ${segment.hue} 78%, #08162B))` }}
                            />
                        ))}
            </div>
            <ul className="mt-3 grid grid-cols-2 gap-x-4 gap-y-1.5">
                {segments.map((segment) => (
                    <li key={segment.label} className="flex min-w-0 items-center gap-2 text-[12.5px] text-ovs-crm-text-secondary">
                        <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: segment.hue }} aria-hidden="true" />
                        <span className="truncate">{segment.label}</span>
                        <span className="ml-auto font-semibold tabular-nums text-ovs-crm-text-primary">{count(segment.value)}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** A short list of coloured bars, each with its figure written out beside it. */
export function BarRows({ rows, hue = TEAL }: { rows: Array<{ label: string; value: number; display: string }>; hue?: string }) {
    const max = Math.max(...rows.map((row) => row.value), 0);

    return (
        <ul className="space-y-1.5">
            {rows.map((row) => (
                <li key={row.label}>
                    <CrmProgress label={row.label} value={row.value} max={max} display={row.display} hue={hue} />
                </li>
            ))}
        </ul>
    );
}

/** A line over time. Drawn in the current text colour so the hue is set in one place. */
export function Sparkline({ points, label, hue = TEAL }: { points: number[]; label: string; hue?: string }) {
    if (points.length < 2) {
        return <p className="text-[12.5px] text-ovs-crm-text-secondary">Not enough history to draw a trend yet.</p>;
    }

    const width = 240;
    const height = 56;
    const max = Math.max(...points);
    const min = Math.min(...points);
    const span = max - min || 1;
    const step = width / (points.length - 1);
    const coordinates = points.map((point, index) => `${(index * step).toFixed(1)},${(height - 6 - ((point - min) / span) * (height - 12)).toFixed(1)}`);

    return (
        <svg viewBox={`0 0 ${width} ${height}`} role="img" aria-label={label} className="h-14 w-full" style={{ color: hue }} preserveAspectRatio="none">
            <polyline points={coordinates.join(" ")} fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
        </svg>
    );
}

/** Columns for a short series. The value is written above each, so the bar is decoration and the number is the data. */
export function MiniColumns({ rows, format, hue = NAVY }: { rows: Array<{ label: string; value: number }>; format: (value: number) => string; hue?: string }) {
    const top = Math.max(1, ...rows.map((row) => row.value));

    return (
        <ul className="flex items-end justify-between gap-2" aria-label="Last six months">
            {rows.map((row) => (
                <li key={row.label} className="flex min-w-0 flex-1 flex-col items-center gap-1" title={`${row.label}: ${format(row.value)}`}>
                    <span className="max-w-full truncate text-[12px] font-semibold tabular-nums text-ovs-crm-text-primary">{format(row.value)}</span>
                    <span className="flex h-[72px] w-full items-end justify-center">
                        <span
                            className="w-full max-w-[38px] rounded-[12px]"
                            style={{
                                height: row.value === 0 ? 8 : `${Math.max(12, (row.value / top) * 100)}%`,
                                background: row.value === 0 ? "#ECEEF4" : row.value === top ? `linear-gradient(180deg, ${hue}, color-mix(in srgb, ${hue} 68%, #08162B))` : `linear-gradient(180deg, color-mix(in srgb, ${hue} 32%, #FFFFFF), color-mix(in srgb, ${hue} 60%, #FFFFFF))`,
                            }}
                        />
                    </span>
                    <span className="max-w-full truncate text-[12px] text-ovs-crm-text-secondary">{row.label}</span>
                </li>
            ))}
        </ul>
    );
}

export const HEALTH_HUE: Record<HealthState, string> = {
    healthy: TONE.good,
    warning: TONE.watch,
    critical: TONE.bad,
    unavailable: TONE.mute,
};

export const HEALTH_WORD: Record<HealthState, string> = {
    healthy: "Healthy",
    warning: "Needs a look",
    critical: "Needs attention",
    unavailable: "Unavailable",
};

/** A small coloured pill: a dot and a word, at a size that stays readable. */
export function Pill({ hue, children, className }: { hue: string; children: React.ReactNode; className?: string }) {
    return (
        <span className={cn("inline-flex items-center gap-1.5 rounded-full px-2.5 py-[3px] text-[12px] font-semibold leading-[16px]", className)} style={{ ...washStyle(hue, 16), color: inkOf(hue) }}>
            <span className="h-1.5 w-1.5 shrink-0 rounded-full" style={{ background: hue }} aria-hidden="true" />
            {children}
        </span>
    );
}

export function StatusBadge({ state }: { state: HealthState }) {
    return <Pill hue={HEALTH_HUE[state]}>{HEALTH_WORD[state]}</Pill>;
}

/** What to say where a figure does not exist, so an empty list reads as empty and not as broken. */
export function Quiet({ children }: { children: React.ReactNode }) {
    return (
        <p className="rounded-[14px] px-3 py-2.5 text-[12.5px] leading-[17px] text-ovs-crm-text-secondary" style={washStyle(TONE.mute, 9)}>
            {children}
        </p>
    );
}

/** A short list of rows that each open a record. */
export function Worklist({ rows, empty, render, hue = NAVY }: { rows: Array<{ href: string }>; empty: string; render: (row: any) => React.ReactNode; hue?: string }) {
    const canReach = useCanReach();

    if (rows.length === 0) {
        return <Quiet>{empty}</Quiet>;
    }

    return (
        <ul className="space-y-1.5">
            {rows.map((row, index) => {
                const inner = "flex min-h-10 items-center justify-between gap-3 rounded-[14px] px-3 py-2 text-[13px]";

                return (
                    <li key={`${row.href}-${index}`}>
                        {canReach(row.href) ? (
                            <Link href={row.href} className={cn(inner, "crm-lift focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25")} style={washStyle(hue, 8)}>
                                {render(row)}
                            </Link>
                        ) : (
                            <div className={inner} style={washStyle(hue, 8)}>
                                {render(row)}
                            </div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

/** Shown where a whole block is withheld or empty. */
export function Empty({ title, description, icon, hue = NAVY }: { title: string; description?: string; icon?: React.ElementType; hue?: string }) {
    return <CrmEmpty title={title} description={description} icon={icon} hue={hue} />;
}

export { share };

/** The Dashboard's own pill group: one choice lights up, the rest stay quiet. */
export function PillTabs<T extends string>({
    label,
    options,
    value,
    onChange,
    className,
}: {
    label: string;
    options: Array<{ value: T; label: string }>;
    value: T;
    onChange: (value: T) => void;
    className?: string;
}) {
    return (
        <div role="group" aria-label={label} className={cn("inline-flex max-w-full gap-1 overflow-x-auto rounded-full bg-white p-1 shadow-ovs-crmCard", className)}>
            {options.map((option) => {
                const active = option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={active}
                        onClick={() => onChange(option.value)}
                        className={`whitespace-nowrap rounded-full px-3 py-2 text-[13px] font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25 sm:px-4 ${active ? "bg-[#08162B] text-white" : "text-ovs-crm-text-secondary hover:bg-[#EEF0FB]"}`}
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}
