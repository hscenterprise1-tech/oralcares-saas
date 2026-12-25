/**
 * Display helpers for the Command Center. A figure is formatted here and
 * nowhere else on the page, so the same amount never reads two ways.
 */

const indian = new Intl.NumberFormat("en-IN", { maximumFractionDigits: 0 });

export const count = (value: number | null | undefined): string => indian.format(value ?? 0);

/** Rupees, shortened the way the Dashboard shortens them: ₹20.7K, ₹4.2L, ₹1.5Cr. */
export const money = (value: number | null | undefined): string => {
    const amount = Number(value ?? 0);
    const sign = amount < 0 ? "-" : "";
    const size = Math.abs(amount);
    const trim = (figure: number, places: number) => {
        const scale = 10 ** places;

        return (Math.round(figure * scale + 1e-9) / scale).toFixed(places).replace(/\.?0+$/, "");
    };

    if (size >= 10000000) return `${sign}₹${trim(size / 10000000, 2)}Cr`;
    if (size >= 100000) return `${sign}₹${trim(size / 100000, 1)}L`;
    if (size >= 10000) return `${sign}₹${trim(size / 1000, 1)}K`;
    if (size >= 1000) return `${sign}₹${trim(size / 1000, 2)}K`;

    return `${sign}₹${indian.format(size)}`;
};

/** The exact amount, for a title attribute or a figure that must not be shortened. */
export const moneyExact = (value: number | null | undefined): string =>
    `₹${new Intl.NumberFormat("en-IN", { maximumFractionDigits: 2 }).format(Number(value ?? 0))}`;

export const percent = (value: number | null | undefined): string =>
    value === null || value === undefined ? "Not enough yet" : `${value}%`;

/** "12 Mar, 4:30 pm" — the same moment in the reader's zone. */
export const when = (iso: string | null | undefined): string => {
    if (!iso) return "";

    return new Date(iso).toLocaleString("en-IN", {
        day: "numeric",
        month: "short",
        hour: "numeric",
        minute: "2-digit",
    });
};

/** "3 days ago", "in 2 hours": how far a moment is from now. */
export const ago = (iso: string | null | undefined): string => {
    if (!iso) return "";

    const seconds = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
    const units: Array<[Intl.RelativeTimeFormatUnit, number]> = [
        ["day", 86400],
        ["hour", 3600],
        ["minute", 60],
    ];
    const formatter = new Intl.RelativeTimeFormat("en", { numeric: "auto" });

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return formatter.format(Math.round(seconds / size), unit);
        }
    }

    return "just now";
};

/** How long since a moment, as a length of time: "6 days", "2 hours", "less than a minute". */
export const waited = (iso: string | null | undefined): string => {
    if (!iso) return "";

    const seconds = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
    const units: Array<[string, number]> = [
        ["day", 86400],
        ["hour", 3600],
        ["minute", 60],
    ];

    for (const [unit, size] of units) {
        if (seconds >= size) {
            const amount = Math.floor(seconds / size);

            return `${amount} ${unit}${amount === 1 ? "" : "s"}`;
        }
    }

    return "less than a minute";
};

/** "provisioning_failed" → "Provisioning failed". */
export const sentence = (text: string): string => {
    const spaced = text.replace(/[_-]+/g, " ").trim();

    return spaced.charAt(0).toUpperCase() + spaced.slice(1);
};

/** Whole-number share of a whole, never NaN and never over 100. */
export const share = (part: number, whole: number): number =>
    whole > 0 ? Math.min(100, Math.round((part / whole) * 100)) : 0;
