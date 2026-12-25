import { useEffect, useState } from "react";
import { requestJson } from "@/clinic/http";

export type FeeQuote = {
    applies: boolean;
    total: number | null;
    kind: string | null;
    reason: string | null;
    lines: {
        fee_key: string;
        description: string;
        amount: number;
        free: boolean;
    }[];
    plans: { id: number; title: string; status: string }[];
};

/**
 * What the clinic's fee rules say this visit costs, asked of the server (the one place that classifies a visit
 * as new, repeat, follow-up or emergency). Null while loading, when the rules are off, or when nothing is charged
 * at check-in: the doctor's own fee then prices the visit, as before.
 */
export function useFeeQuote(params: {
    enabled: boolean;
    doctorId: string;
    patientId: number | null;
    priority: string;
    specialty: string;
    planId: string;
}): FeeQuote | null {
    const [quote, setQuote] = useState<FeeQuote | null>(null);
    const { enabled, doctorId, patientId, priority, specialty, planId } =
        params;

    useEffect(() => {
        if (!enabled || !doctorId) {
            setQuote(null);
            return;
        }
        let live = true;
        const query: Record<string, string | number> = {
            practitioner_id: doctorId,
            priority,
            visit_specialty: specialty,
        };
        if (patientId) query.patient_id = patientId;
        if (planId) query.treatment_plan_id = planId;
        requestJson<FeeQuote>("GET", route("clinic.reception.fee-quote", query))
            .then((result) => live && setQuote(result.applies ? result : null))
            .catch(() => live && setQuote(null));
        return () => {
            live = false;
        };
    }, [enabled, doctorId, patientId, priority, specialty, planId]);

    return quote;
}

const KIND_LABEL: Record<string, string> = {
    consultation_new: "New patient",
    consultation_repeat: "Repeat visit",
    consultation_follow_up: "Follow-up",
    consultation_emergency: "Emergency",
};

/** The itemised quote, and for a returning patient the choice of which open case this visit is about. */
export function FeeQuoteNote({
    quote,
    planId,
    onPlan,
    disabled,
}: {
    quote: FeeQuote | null;
    planId: string;
    onPlan: (id: string) => void;
    disabled?: boolean;
}) {
    if (!quote) return null;
    return (
        <div className="rounded-2xl border border-[#E4ECF3] bg-[#F7FAFD] p-4 text-[13px] text-cx-nav-ink">
            <p className="font-semibold">
                {KIND_LABEL[quote.kind ?? ""] ?? "Visit"}{" "}
                <span className="font-normal text-cx-text-2">
                    · {quote.reason}
                </span>
            </p>
            <ul className="mt-2 space-y-1">
                {quote.lines.map((line) => (
                    <li
                        key={line.fee_key}
                        className="flex justify-between gap-3"
                    >
                        <span>{line.description}</span>
                        <span className="tabular-nums">
                            {line.free
                                ? "Free"
                                : `₹${line.amount.toLocaleString("en-IN")}`}
                        </span>
                    </li>
                ))}
                {quote.lines.length === 0 ? (
                    <li className="text-cx-text-2">
                        No fee is set for this visit.
                    </li>
                ) : null}
            </ul>
            {quote.plans.length > 0 ? (
                <label className="mt-3 block text-[12px] font-semibold text-cx-text-2">
                    Is this visit about an open treatment?
                    <select
                        aria-label="Open treatment this visit continues"
                        className="mt-1 h-10 w-full rounded-xl border border-[#D8E2EC] bg-white px-3 text-[13.5px] font-normal text-cx-nav-ink"
                        value={planId}
                        disabled={disabled}
                        onChange={(event) => onPlan(event.target.value)}
                    >
                        <option value="">No, a new problem</option>
                        {quote.plans.map((plan) => (
                            <option key={plan.id} value={plan.id}>
                                Yes: {plan.title}
                            </option>
                        ))}
                    </select>
                </label>
            ) : null}
        </div>
    );
}
