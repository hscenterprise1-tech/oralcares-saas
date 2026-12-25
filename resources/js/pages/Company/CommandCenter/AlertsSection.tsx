import React from "react";
import { router } from "@inertiajs/react";
import { BellRing, CheckCircle2, ChevronDown, OctagonAlert, TriangleAlert, Info } from "lucide-react";
import type { LucideIcon } from "lucide-react";
import { CrmButton, CrmCard, CrmFormField, CrmModal, CrmNotice, CrmSelect, CrmTextarea, CrmTile, inkOf, washStyle } from "@/pages/Company/design";
import { cn } from "@/lib/utils";
import { Empty, NAVY, Pill, Section, TONE } from "./parts";
import { ago, count, sentence, when } from "./format";
import type { AlertItem, AlertsData } from "./types";

const SEVERITY: Record<AlertItem["severity"], { hue: string; word: string; icon: LucideIcon }> = {
    critical: { hue: TONE.bad, word: "Critical", icon: OctagonAlert },
    warning: { hue: TONE.watch, word: "Warning", icon: TriangleAlert },
    info: { hue: NAVY, word: "Notice", icon: Info },
};

const CATEGORY: Record<string, string> = {
    business: "Business",
    payments: "Payments and renewals",
    provisioning: "Provisioning",
    integrations: "Integrations",
    security: "Security",
    approvals: "Approvals",
    operations: "Operations",
};

const EVENT_WORD: Record<string, string> = {
    acknowledged: "Acknowledged",
    assigned: "Assigned",
    resolved: "Resolved",
    reopened: "Reopened",
};

type Dialogue = { kind: "assign" | "resolve"; alert: AlertItem } | null;

/**
 * Alerts: what is wrong or about to be, and what people did about it.
 *
 * An alert exists only while its cause does. Acknowledging, assigning,
 * resolving and reopening are each posted to the server, validated there and
 * written to the append-only audit trail; the history under each alert is that
 * trail, in order.
 */
export default function AlertsSection({ alerts }: { alerts: AlertsData }) {
    const [dialogue, setDialogue] = React.useState<Dialogue>(null);
    const [error, setError] = React.useState<string | null>(null);
    const [busy, setBusy] = React.useState<string | null>(null);

    const post = (name: "acknowledge" | "reopen", alert: AlertItem) => {
        setBusy(`${name}:${alert.ref}`);
        setError(null);
        router.post(route(`company.command-center.alerts.${name}`), { ref: alert.ref }, {
            preserveScroll: true,
            onError: (errors) => setError(Object.values(errors)[0] ?? "That could not be saved."),
            onFinish: () => setBusy(null),
        });
    };

    return (
        <Section
            id="alerts"
            title="Alerts"
            description="Conditions that need somebody, raised from the same figures this page shows. Each one lasts only as long as its cause."
            actions={
                <>
                    <Pill hue={alerts.counts.critical > 0 ? TONE.bad : TONE.mute}>{count(alerts.counts.critical)} critical</Pill>
                    <Pill hue={NAVY}>{count(alerts.counts.open)} open</Pill>
                    <Pill hue={TONE.good}>{count(alerts.counts.acknowledged)} acknowledged</Pill>
                </>
            }
        >
            {error && (
                <CrmNotice tone="bad" title="That did not work" className="mb-3">
                    {error}
                </CrmNotice>
            )}

            {alerts.active.length === 0 ? (
                <Empty icon={CheckCircle2} hue={TONE.good} title="Nothing needs attention" description="No alert is active for the figures your role can see." />
            ) : (
                <ul className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,380px),1fr))] gap-3" aria-label="Active alerts">
                    {alerts.active.map((alert) => (
                        <AlertCard key={alert.ref} alert={alert} busy={busy} onAcknowledge={() => post("acknowledge", alert)} onAssign={() => setDialogue({ kind: "assign", alert })} onResolve={() => setDialogue({ kind: "resolve", alert })} />
                    ))}
                </ul>
            )}

            {alerts.silenced.length > 0 && (
                <details className="mt-4 rounded-[18px] bg-white px-4 py-3 shadow-ovs-crmCard">
                    <summary className="flex min-h-8 cursor-pointer items-center text-[13px] font-semibold text-ovs-crm-text-primary">Resolved and holding ({count(alerts.silenced.length)})</summary>
                    <p className="mt-2 text-[12.5px] text-ovs-crm-text-secondary">Still true, but resolved by a person. They come back if the cause happens again, or after a week if the condition has no start time.</p>
                    <ul className="mt-3 space-y-2">
                        {alerts.silenced.map((alert) => (
                            <li key={alert.ref} className="flex flex-wrap items-center justify-between gap-3 rounded-[14px] px-3 py-2.5 text-[13px]" style={washStyle(TONE.good, 8)}>
                                <div className="min-w-0">
                                    <p className="font-semibold text-ovs-crm-text-primary">{alert.title}</p>
                                    <p className="text-ovs-crm-text-secondary">
                                        Resolved by {alert.resolution?.by} {ago(alert.resolution?.at)}: {alert.resolution?.note}
                                    </p>
                                </div>
                                <CrmButton size="sm" tone="secondary" onClick={() => post("reopen", alert)} loading={busy === `reopen:${alert.ref}`}>
                                    Reopen
                                </CrmButton>
                            </li>
                        ))}
                    </ul>
                </details>
            )}

            {alerts.history.length > 0 && (
                <details className="mt-3 rounded-[18px] bg-white px-4 py-3 shadow-ovs-crmCard">
                    <summary className="flex min-h-8 cursor-pointer items-center text-[13px] font-semibold text-ovs-crm-text-primary">Recent alert activity</summary>
                    <ol className="mt-3 space-y-1.5 text-[13px] text-ovs-crm-text-secondary">
                        {alerts.history.map((event, index) => (
                            <li key={index}>
                                <span className="font-medium text-ovs-crm-text-primary">{EVENT_WORD[event.action] ?? sentence(event.action)}</span> “{event.title}” · {event.actor}
                                {event.assignee ? ` → ${event.assignee}` : ""} · {when(event.at)}
                            </li>
                        ))}
                    </ol>
                </details>
            )}

            {dialogue && <AlertDialog dialogue={dialogue} assignees={alerts.assignees} onClose={() => setDialogue(null)} />}
        </Section>
    );
}

function AlertCard({ alert, busy, onAcknowledge, onAssign, onResolve }: { alert: AlertItem; busy: string | null; onAcknowledge: () => void; onAssign: () => void; onResolve: () => void }) {
    const [open, setOpen] = React.useState(false);
    const panelId = React.useId();
    const severity = SEVERITY[alert.severity];

    return (
        <li className="flex min-w-0">
            <CrmCard plain className="flex w-full min-w-0 flex-col !p-4">
                <div className="flex items-start gap-3">
                    <CrmTile icon={severity.icon} hue={severity.hue} size="lg" />
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <Pill hue={severity.hue}>{severity.word}</Pill>
                            <span className="text-[12px] font-semibold uppercase tracking-[0.04em] text-ovs-crm-text-secondary">{CATEGORY[alert.category] ?? sentence(alert.category)}</span>
                        </div>
                        <h3 className="mt-1 break-words text-[15px] font-semibold leading-[20px] text-ovs-crm-text-primary">{alert.title}</h3>
                    </div>
                </div>

                {(alert.returned || alert.state === "acknowledged") && (
                    <div className="mt-2 flex flex-wrap gap-1.5">
                        {alert.returned && <Pill hue={TONE.watch}>Came back after being resolved</Pill>}
                        {alert.state === "acknowledged" && <Pill hue={TONE.good}>Acknowledged{alert.acknowledged ? ` by ${alert.acknowledged.by}` : ""}</Pill>}
                    </div>
                )}

                {alert.detail && <p className="mt-2 text-[13px] leading-[18px] text-ovs-crm-text-primary">{alert.detail}</p>}
                <p className="mt-2 text-[12.5px] text-ovs-crm-text-secondary">
                    {alert.since ? `Since ${when(alert.since)}` : "Standing condition"}
                    {alert.owner ? ` · Owner: ${alert.owner.name}` : " · No owner yet"}
                </p>

                <div className="mt-3 flex flex-wrap items-center gap-2">
                    {alert.state === "open" && (
                        <CrmButton size="sm" tone="secondary" icon={BellRing} onClick={onAcknowledge} loading={busy === `acknowledge:${alert.ref}`}>
                            Acknowledge
                        </CrmButton>
                    )}
                    <CrmButton size="sm" tone="ghost" onClick={onAssign}>
                        {alert.owner ? "Reassign" : "Assign owner"}
                    </CrmButton>
                    <CrmButton size="sm" tone="primary" icon={CheckCircle2} onClick={onResolve}>
                        Resolve
                    </CrmButton>
                    {alert.href && (
                        <CrmButton size="sm" tone="ghost" href={alert.href}>
                            Investigate
                        </CrmButton>
                    )}
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-controls={panelId}
                        onClick={() => setOpen((value) => !value)}
                        className="ml-auto inline-flex min-h-8 items-center gap-1 rounded-full px-2.5 text-[12.5px] font-semibold text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25"
                    >
                        History <ChevronDown className={cn("h-4 w-4 transition-transform", open && "rotate-180")} aria-hidden="true" />
                    </button>
                </div>

                {open && (
                    <div id={panelId} className="mt-3 rounded-[14px] p-3 text-[13px]" style={washStyle(severity.hue, 8)}>
                        {alert.history.length === 0 ? (
                            <p className="text-ovs-crm-text-secondary">Nobody has acted on this alert yet.</p>
                        ) : (
                            <ol className="space-y-1.5 border-l-2 border-white pl-3">
                                {alert.history.map((event, index) => (
                                    <li key={index} className="text-ovs-crm-text-secondary">
                                        <span className="font-medium" style={{ color: inkOf(severity.hue) }}>
                                            {EVENT_WORD[event.action] ?? sentence(event.action)}
                                        </span>{" "}
                                        · {event.actor} · {when(event.at)}
                                        {event.assignee ? ` → ${event.assignee}` : ""}
                                        {event.note ? <span className="block text-ovs-crm-text-primary">“{event.note}”</span> : null}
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

function AlertDialog({ dialogue, assignees, onClose }: { dialogue: NonNullable<Dialogue>; assignees: AlertsData["assignees"]; onClose: () => void }) {
    const { alert, kind } = dialogue;
    const [note, setNote] = React.useState("");
    const [assignee, setAssignee] = React.useState<string>(alert.owner ? String(alert.owner.id) : "");
    const [error, setError] = React.useState<string | null>(null);
    const [busy, setBusy] = React.useState(false);
    const resolving = kind === "resolve";
    const noteId = React.useId();
    const personId = React.useId();

    const submit = () => {
        if (resolving && note.trim().length < 3) {
            setError("Say what was done, so the next person can see it.");

            return;
        }

        if (!resolving && assignee === "") {
            setError("Choose who should look into it.");

            return;
        }

        setBusy(true);
        setError(null);
        router.post(
            route(`company.command-center.alerts.${resolving ? "resolve" : "assign"}`),
            { ref: alert.ref, note: note.trim(), ...(resolving ? {} : { assignee_id: Number(assignee) }) },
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
            title={resolving ? "Resolve this alert" : alert.owner ? "Reassign this alert" : "Assign this alert"}
            description={alert.title}
            size="sm"
            footer={
                <>
                    <CrmButton tone="ghost" onClick={onClose} disabled={busy}>
                        Cancel
                    </CrmButton>
                    <CrmButton onClick={submit} loading={busy}>
                        {resolving ? "Resolve" : "Assign"}
                    </CrmButton>
                </>
            }
        >
            <div className="space-y-4 pt-2">
                {!resolving && (
                    <CrmFormField label="Who should look into it" required htmlFor={personId} error={error && assignee === "" ? error : undefined}>
                        <CrmSelect id={personId} value={assignee} onChange={(event) => setAssignee(event.target.value)}>
                            <option value="">Choose a person</option>
                            {assignees.map((person) => (
                                <option key={person.id} value={String(person.id)}>
                                    {person.name}
                                </option>
                            ))}
                        </CrmSelect>
                    </CrmFormField>
                )}
                <CrmFormField
                    label={resolving ? "What was done" : "Note for them (optional)"}
                    required={resolving}
                    htmlFor={noteId}
                    hint={resolving ? "Kept in the audit trail beside your name." : "They are notified, and it is kept in the audit trail."}
                    error={error && (resolving || assignee !== "") ? error : undefined}
                >
                    <CrmTextarea id={noteId} value={note} onChange={(event) => setNote(event.target.value)} rows={3} maxLength={1000} />
                </CrmFormField>
            </div>
        </CrmModal>
    );
}
