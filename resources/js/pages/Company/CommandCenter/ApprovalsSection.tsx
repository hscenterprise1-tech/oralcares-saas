import React from "react";
import { router } from "@inertiajs/react";
import { BadgeCheck, Check, ChevronDown, Headset, Percent, Receipt, TimerReset, Umbrella, Wallet, X } from "lucide-react";
import type { LucideIcon } from "lucide-react";
import { CrmButton, CrmCard, CrmFormField, CrmModal, CrmNotice, CrmTextarea, CrmTile, inkOf, washStyle } from "@/pages/Company/design";
import { cn } from "@/lib/utils";
import { Empty, NAVY, PillTabs, Pill, Section, TEAL, TONE } from "./parts";
import { count, money, waited, when } from "./format";
import type { ApprovalAction, ApprovalItem, ApprovalsData } from "./types";

/** What each kind of request looks like: its icon and its colour. */
const KIND: Record<string, { icon: LucideIcon; hue: string }> = {
    expense: { icon: Receipt, hue: TONE.watch },
    payroll: { icon: Wallet, hue: NAVY },
    leave: { icon: Umbrella, hue: TEAL },
    discount: { icon: Percent, hue: NAVY },
    trial_extension: { icon: TimerReset, hue: TEAL },
    escalation: { icon: Headset, hue: TONE.bad },
};

/**
 * The approvals inbox.
 *
 * It lists what each module says is waiting and sends each decision to that
 * module's own route, so the module still checks the permission, applies its
 * separation-of-duties rule and writes its own audit. A request the viewer
 * cannot decide is shown without buttons and with the reason, never hidden.
 */
export default function ApprovalsSection({ approvals }: { approvals: ApprovalsData }) {
    const [filter, setFilter] = React.useState<string>("all");
    const [deciding, setDeciding] = React.useState<{ item: ApprovalItem; action: ApprovalAction } | null>(null);
    const typeKeys = Object.keys(approvals.types);
    const visible = filter === "all" ? approvals.items : approvals.items.filter((item) => item.type === filter);
    const options = [{ value: "all", label: `All (${count(approvals.attention)})` }, ...typeKeys.map((key) => ({ value: key, label: `${approvals.types[key].label} (${count(approvals.types[key].count)})` }))];
    const cutOff = typeKeys.filter((key) => approvals.types[key].count > approvals.items.filter((item) => item.type === key).length);

    return (
        <Section
            id="approvals"
            title="Approvals inbox"
            description="Everything waiting for a decision, longest wait first. A decision is made by the module that owns the request."
            actions={approvals.attention > 0 ? <Pill hue={NAVY}>{count(approvals.decidable)} you can decide now</Pill> : undefined}
        >
            {typeKeys.length === 0 ? (
                <Empty icon={BadgeCheck} title="No approvals are open to your role" description="Requests appear here for the approvals you hold: expenses, payroll, leave, quotation discounts, trial extensions and support escalations." />
            ) : (
                <div className="space-y-4">
                    <PillTabs label="Filter requests by type" options={options} value={filter} onChange={setFilter} />

                    {visible.length === 0 ? (
                        <Empty icon={BadgeCheck} hue={TONE.good} title="Nothing is waiting" description={filter === "all" ? "No request is waiting for a decision." : "No request of this type is waiting."} />
                    ) : (
                        <ul className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,380px),1fr))] gap-3" aria-label="Requests waiting">
                            {visible.map((item) => (
                                <ApprovalCard key={item.id} item={item} typeLabel={approvals.types[item.type]?.label ?? item.type} onDecide={(action) => setDeciding({ item, action })} />
                            ))}
                        </ul>
                    )}

                    {cutOff.length > 0 && <p className="text-[12.5px] text-ovs-crm-text-secondary">Showing the {approvals.limit} longest-waiting of each type. The counts above are the true totals; the rest are on their own pages.</p>}

                    <details className="rounded-[18px] bg-white px-4 py-3 text-[13px] shadow-ovs-crmCard">
                        <summary className="flex min-h-8 cursor-pointer items-center font-semibold text-ovs-crm-text-primary">Approvals this application does not have</summary>
                        <ul className="mt-3 space-y-2">
                            {approvals.unavailable.map((row) => (
                                <li key={row.key}>
                                    <span className="font-semibold text-ovs-crm-text-primary">{row.label}.</span> <span className="text-ovs-crm-text-secondary">{row.reason}</span>
                                </li>
                            ))}
                        </ul>
                    </details>
                </div>
            )}

            {deciding && <DecisionDialog item={deciding.item} action={deciding.action} onClose={() => setDeciding(null)} />}
        </Section>
    );
}

function ApprovalCard({ item, onDecide, typeLabel }: { item: ApprovalItem; onDecide: (action: ApprovalAction) => void; typeLabel: string }) {
    const [open, setOpen] = React.useState(false);
    const panelId = React.useId();
    const kind = KIND[item.type] ?? { icon: Receipt, hue: NAVY };

    return (
        <li className="flex min-w-0">
            <CrmCard plain className="flex w-full min-w-0 flex-col !p-4">
                <div className="flex items-start gap-3">
                    <CrmTile icon={kind.icon} hue={kind.hue} size="lg" />
                    <div className="min-w-0 flex-1">
                        <p className="text-[12px] font-semibold uppercase tracking-[0.04em]" style={{ color: inkOf(kind.hue) }}>
                            {typeLabel}
                        </p>
                        <h3 className="mt-0.5 break-words text-[15px] font-semibold leading-[20px] text-ovs-crm-text-primary">{item.title}</h3>
                    </div>
                    {item.amount !== null && <p className="shrink-0 text-[20px] font-semibold tabular-nums tracking-[-0.02em] text-ovs-crm-text-primary">{money(item.amount)}</p>}
                </div>

                <p className="mt-2 text-[12.5px] text-ovs-crm-text-secondary">
                    {item.requester ? `${item.requester} · ` : ""}
                    {item.requested_at ? `waiting ${waited(item.requested_at)}` : item.requested_label ?? ""}
                </p>
                {item.impact && <p className="mt-1.5 text-[13px] leading-[18px] text-ovs-crm-text-primary">{item.impact}</p>}

                {item.blocked_reason && !item.can_decide && (
                    <p className="mt-2 rounded-[12px] px-3 py-2 text-[12.5px] leading-[17px] text-ovs-crm-text-secondary" style={washStyle(TONE.mute, 9)}>
                        {item.blocked_reason}
                    </p>
                )}

                <div className="mt-3 flex flex-wrap items-center gap-2">
                    {item.actions.map((action) => (
                        <CrmButton key={action.key} size="sm" tone={action.destructive ? "secondary" : "primary"} icon={action.destructive ? X : Check} onClick={() => onDecide(action)}>
                            {action.label}
                        </CrmButton>
                    ))}
                    {item.href && (
                        <CrmButton size="sm" tone="ghost" href={item.href}>
                            Open
                        </CrmButton>
                    )}
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-controls={panelId}
                        onClick={() => setOpen((value) => !value)}
                        className="ml-auto inline-flex min-h-8 items-center gap-1 rounded-full px-2.5 text-[12.5px] font-semibold text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25"
                    >
                        Details <ChevronDown className={cn("h-4 w-4 transition-transform", open && "rotate-180")} aria-hidden="true" />
                    </button>
                </div>

                {open && (
                    <div id={panelId} className="mt-3 space-y-3 rounded-[14px] p-3 text-[13px]" style={washStyle(kind.hue, 8)}>
                        {item.facts.filter((fact) => fact.value).length > 0 && (
                            <dl className="grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-2">
                                {item.facts.filter((fact) => fact.value).map((fact) => (
                                    <div key={fact.label} className="flex min-w-0 gap-2">
                                        <dt className="shrink-0 text-ovs-crm-text-secondary">{fact.label}</dt>
                                        <dd className="min-w-0 break-words font-medium text-ovs-crm-text-primary">{fact.value}</dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                        {item.permission && (
                            <p className="text-ovs-crm-text-secondary">
                                Needs the <span className="font-mono text-[12px] text-ovs-crm-text-primary">{item.permission}</span> permission to decide.
                            </p>
                        )}
                        {item.history.length > 0 && (
                            <ol className="space-y-1 border-l-2 border-white pl-3" aria-label="History">
                                {item.history.map((event, index) => (
                                    <li key={index} className="text-ovs-crm-text-secondary">
                                        <span className="font-medium text-ovs-crm-text-primary">{event.event}</span>
                                        {event.actor ? ` · ${event.actor}` : ""}
                                        {event.at ? ` · ${when(event.at)}` : ""}
                                    </li>
                                ))}
                            </ol>
                        )}
                    </div>
                )}
            </CrmCard>
        </li>
    );
}

/** Asks for the note the module wants (required to reject), then sends the decision to the module's own route. */
function DecisionDialog({ item, action, onClose }: { item: ApprovalItem; action: ApprovalAction; onClose: () => void }) {
    const [note, setNote] = React.useState("");
    const [error, setError] = React.useState<string | null>(null);
    const [busy, setBusy] = React.useState(false);
    const needsNote = action.note_field !== null;
    const reject = action.destructive;
    const fieldId = React.useId();

    const submit = () => {
        if (action.note_required && note.trim().length < 3) {
            setError("Say why, so the requester can see it.");

            return;
        }

        setBusy(true);
        setError(null);
        router.post(
            action.url,
            { ...action.payload, ...(action.note_field && note.trim() !== "" ? { [action.note_field]: note.trim() } : {}) },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onError: (errors) => setError(Object.values(errors)[0] ?? "That could not be saved."),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <CrmModal
            open
            onClose={busy ? () => undefined : onClose}
            title={`${action.label}: ${item.title}`}
            description={reject ? "The requester is told, and the decision is recorded against your name." : "The decision is recorded against your name and cannot be taken back from here."}
            size="sm"
            footer={
                <>
                    <CrmButton tone="ghost" onClick={onClose} disabled={busy}>
                        Cancel
                    </CrmButton>
                    <CrmButton tone={reject ? "danger" : "primary"} onClick={submit} loading={busy}>
                        {action.label}
                    </CrmButton>
                </>
            }
        >
            <div className="space-y-4 pt-2">
                <p className="text-[13.5px] leading-[19px] text-ovs-crm-text-secondary">
                    {item.requester ? `${item.requester} asked` : "Asked"}: {item.impact ?? item.title}
                    {item.amount !== null ? ` (${money(item.amount)})` : ""}
                </p>
                {needsNote && (
                    <CrmFormField label={reject ? "Reason" : "Note (optional)"} required={action.note_required} error={error ?? undefined} htmlFor={fieldId}>
                        <CrmTextarea id={fieldId} value={note} onChange={(event) => setNote(event.target.value)} rows={3} maxLength={1000} invalid={Boolean(error)} />
                    </CrmFormField>
                )}
                {!needsNote && error && (
                    <CrmNotice tone="bad" title="That could not be saved">
                        {error}
                    </CrmNotice>
                )}
            </div>
        </CrmModal>
    );
}
