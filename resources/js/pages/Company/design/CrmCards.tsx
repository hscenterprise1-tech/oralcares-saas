import React from "react";
import { Link } from "@inertiajs/react";
import { ArrowUpRight, TrendingDown, TrendingUp } from "lucide-react";
import type { LucideIcon } from "lucide-react";
import { CrmCard } from "./CrmSurface";
import { CRM_ACCENT, inkOf, washStyle } from "./CrmInner";
import { brandHue } from "./crmBrandHue";
import { cn } from "@/lib/utils";

/**
 * The figure cards every Company overview is made of.
 *
 * Four sizes, one language: a big tinted card for a headline figure, a quiet
 * tile for a figure inside a card, a small tile for a dense grid, and a titled
 * card that holds them and opens its module. Pages compose these; they never
 * restyle them, so a figure looks the same in CRM, Finance and the Dashboard.
 */

/** Up or down against the period before, in one small pill; nothing when there was nothing before. */
export function CrmDelta({ value }: { value?: number | null }) {
    if (value === undefined || value === null) {
        return null;
    }

    return (
        <span
            className={`inline-flex shrink-0 items-center gap-0.5 rounded-full px-1.5 py-0.5 text-[11px] font-bold tabular-nums ${value >= 0 ? "bg-[#E6F6EE] text-[#0B6B47]" : "bg-[#FDECE8] text-[#B3331C]"}`}
            aria-label={`${value >= 0 ? "up" : "down"} ${Math.abs(value)} percent on the period before`}
        >
            {value >= 0 ? "▲" : "▼"} {Math.abs(value)}%
        </span>
    );
}

/** A headline figure: a tinted card with a faded watermark icon, the number in light type, and what it means. */
export function CrmStatCard({
    icon: Icon,
    hue,
    label,
    value,
    hint,
    delta,
    alert = false,
    href,
    onClick,
}: {
    icon: LucideIcon;
    hue: string;
    label: string;
    value: string;
    hint: string;
    delta?: number | null;
    alert?: boolean;
    /** Where it goes; a figure that opens something on the same page passes `onClick` instead. */
    href?: string;
    onClick?: () => void;
}) {
    /* A figure that goes nowhere is a figure, not a button: it must not be offered to a keyboard or a screen reader as one. */
    const Wrapper = (href ? Link : onClick ? "button" : "div") as React.ElementType;
    const target = href ? { href } : onClick ? { type: "button", onClick } : { role: "group" };

    return (
        <Wrapper
            {...target}
            aria-label={`${label}: ${value}. ${hint}`}
            className="crm-lift relative isolate text-left flex min-w-0 flex-col justify-between gap-4 overflow-hidden rounded-[22px] p-4 shadow-[0_1px_0_rgba(31,41,90,.04),0_16px_34px_-24px_rgba(31,41,90,.4)] sm:p-[18px]"
            style={washStyle(hue, 14)}
        >
            <Icon
                className="pointer-events-none absolute -bottom-3 -right-2 -z-10 h-16 w-16 opacity-[0.1] sm:-bottom-4 sm:-right-3 sm:h-28 sm:w-28"
                style={{ color: brandHue(hue) }}
                aria-hidden="true"
            />
            <span className="flex items-center justify-between gap-2">
                <span
                    className="grid h-10 w-10 place-items-center rounded-[13px] text-white"
                    style={{
                        background: `linear-gradient(145deg, ${brandHue(hue)}, color-mix(in srgb, ${brandHue(hue)} 65%, #0B2545))`,
                    }}
                >
                    <Icon className="h-5 w-5" aria-hidden="true" />
                </span>
                {delta !== undefined && delta !== null && (
                    <span
                        className={`inline-flex items-center gap-1 rounded-full px-2 py-1 text-[11.5px] font-bold tabular-nums ${delta >= 0 ? "bg-[#E6F6EE] text-[#0B6B47]" : "bg-[#FDECE8] text-[#B3331C]"}`}
                    >
                        {delta >= 0 ? (
                            <TrendingUp
                                className="h-3 w-3"
                                aria-hidden="true"
                            />
                        ) : (
                            <TrendingDown
                                className="h-3 w-3"
                                aria-hidden="true"
                            />
                        )}
                        {delta >= 0 ? "+" : ""}
                        {delta}%
                    </span>
                )}
            </span>
            <span className="block min-w-0">
                <span className="block truncate text-[12.5px] font-semibold text-ovs-crm-text-secondary">
                    {label}
                </span>
                <span
                    className={`mt-1 block truncate text-[28px] font-light leading-none tracking-[-0.045em] tabular-nums sm:text-[40px] ${alert ? "text-[#B3331C]" : "text-ovs-crm-text-primary"}`}
                >
                    {value}
                </span>
                <span
                    className={`mt-1.5 line-clamp-2 min-h-[30px] text-[12px] leading-[15px] sm:min-h-0 ${alert ? "font-medium text-[#B3331C]" : "text-ovs-crm-text-secondary"}`}
                >
                    {hint}
                </span>
            </span>
        </Wrapper>
    );
}

/** A quiet tile inside a card: pale ground, one accent icon, the number in dark type. Every tile is the same size. */
export function CrmFactTile({
    icon: Icon,
    label,
    value,
    hint,
    href,
    hue = CRM_ACCENT,
    delta,
}: {
    icon: LucideIcon;
    label: string;
    value: string;
    hint: string;
    /** Left out when the reader cannot open the destination: the tile is then drawn without a link. */
    href?: string;
    hue?: string;
    delta?: number | null;
}) {
    const Wrapper = (href ? Link : "div") as React.ElementType;

    return (
        <Wrapper
            {...(href ? { href } : { role: "group" })}
            aria-label={`${label}: ${value}. ${hint}`}
            className={cn("flex min-w-0 flex-col gap-2 rounded-[18px] p-3.5", href && "crm-lift")}
            style={washStyle(hue, 13)}
        >
            <span className="flex items-center gap-2">
                <span
                    className="grid h-7 w-7 shrink-0 place-items-center rounded-[10px] text-white"
                    style={{ background: brandHue(hue) }}
                >
                    <Icon className="h-[15px] w-[15px]" aria-hidden="true" />
                </span>
                <span className="line-clamp-2 min-h-[30px] min-w-0 text-[12.5px] font-semibold leading-[15px] text-ovs-crm-text-secondary">
                    {label}
                </span>
            </span>
            <span className="flex items-baseline justify-between gap-2">
                <span className="block min-w-0 truncate text-[28px] font-light leading-none tracking-[-0.045em] tabular-nums text-ovs-crm-text-primary">
                    {value}
                </span>
                <CrmDelta value={delta} />
            </span>
            <span className="block min-h-[16px] truncate text-[12px] text-ovs-crm-text-secondary">
                {hint}
            </span>
        </Wrapper>
    );
}

/** A small figure for a dense grid. Renders an `li`, so put it inside a `ul`. */
export function CrmMiniTile({
    label,
    value,
    hint,
    href,
    hue = CRM_ACCENT,
}: {
    label: string;
    value: string;
    hint: string;
    /** Left out when the reader cannot open the destination: the tile is then drawn without a link. */
    href?: string;
    hue?: string;
}) {
    const Wrapper = (href ? Link : "div") as React.ElementType;

    return (
        <li className="flex min-w-0">
            <Wrapper
                {...(href ? { href } : { role: "group" })}
                aria-label={`${label}: ${value}. ${hint}`}
                className={cn("flex w-full min-w-0 flex-col rounded-[16px] p-2.5", href && "crm-lift")}
                style={washStyle(hue, 13)}
            >
                <span className="line-clamp-2 text-[11.5px] font-semibold leading-[14px] text-ovs-crm-text-secondary">
                    {label}
                </span>
                <span className="mt-0.5 truncate text-[22px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">
                    {value}
                </span>
                <span className="mt-0.5 block truncate text-[11px] leading-[14px] text-ovs-crm-text-secondary">
                    {hint}
                </span>
            </Wrapper>
        </li>
    );
}

/** A white card with a title and an arrow that opens its module; the tiles above sit inside it. */
export function CrmTitledCard({
    title,
    href,
    icon: Icon,
    hue = CRM_ACCENT,
    aside,
    children,
}: {
    title: string;
    href?: string;
    icon?: LucideIcon;
    hue?: string;
    /** Sits where the arrow would, for a card with a count or a link of its own. */
    aside?: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <CrmCard plain className="flex h-full min-w-0 flex-col !p-4 sm:!p-5">
            <div className="flex items-center justify-between gap-3">
                <div className="flex min-w-0 items-center gap-2.5">
                    {Icon && (
                        <span
                            className="grid h-9 w-9 shrink-0 place-items-center rounded-[12px] text-white"
                            style={{
                                background: `linear-gradient(145deg, ${brandHue(hue)}, color-mix(in srgb, ${brandHue(hue)} 65%, #0B2545))`,
                            }}
                        >
                            <Icon
                                className="h-[18px] w-[18px]"
                                aria-hidden="true"
                            />
                        </span>
                    )}
                    <h2 className="min-w-0 truncate text-[17px] font-semibold tracking-[-0.02em] text-ovs-crm-text-primary">
                        {title}
                    </h2>
                </div>
                {aside}
                {href && (
                    <Link
                        href={href}
                        aria-label={`Open ${title.toLowerCase()}`}
                        className="grid h-8 w-8 shrink-0 place-items-center rounded-full text-white"
                        style={{ background: brandHue(hue) }}
                    >
                        <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
                    </Link>
                )}
            </div>
            {children}
        </CrmCard>
    );
}

/** A figure that opens nothing: pale ground, the label, the number, and an optional note. Use inside a `dl`-free grid. */
export function CrmStatTile({
    label,
    value,
    note,
    hue,
    alert = false,
}: {
    label: string;
    value: React.ReactNode;
    note?: string;
    hue: string;
    alert?: boolean;
}) {
    return (
        <div
            className="flex min-w-0 flex-col rounded-[18px] p-3.5"
            style={washStyle(hue, 13)}
        >
            <p className="text-[12px] font-medium leading-[16px] text-ovs-crm-text-secondary">
                {label}
            </p>
            <p
                className={`mt-auto break-words pt-2 text-[24px] font-light leading-[1.1] tracking-[-0.035em] tabular-nums sm:text-[30px] ${alert ? "text-[#B3331C]" : "text-ovs-crm-text-primary"}`}
            >
                {value}
            </p>
            {note && (
                <p className="text-[11.5px] leading-[15px] text-ovs-crm-text-secondary">
                    {note}
                </p>
            )}
        </div>
    );
}

/** A labelled detail on a pale tile: a small caps label over a short value. Goes inside a `dl`. */
export function CrmInfoTile({
    label,
    hue,
    children,
}: {
    label: string;
    hue: string;
    children: React.ReactNode;
}) {
    return (
        <div
            className="min-w-0 rounded-[18px] px-3.5 py-3"
            style={washStyle(hue, 13)}
        >
            <dt
                className="text-[10.5px] font-bold uppercase leading-[14px] tracking-[0.07em]"
                style={{ color: inkOf(hue) }}
            >
                {label}
            </dt>
            <dd className="mt-1 break-words text-[13px] font-semibold leading-[18px] text-ovs-crm-text-primary">
                {children}
            </dd>
        </div>
    );
}
