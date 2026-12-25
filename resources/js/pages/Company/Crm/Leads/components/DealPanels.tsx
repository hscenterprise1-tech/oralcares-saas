import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Check, Mail, MessageCircle, Package, Phone, Plus, Route, Trophy, UserCog, Users, XCircle } from 'lucide-react';
import {
  CrmAvatar,
  CrmBadge,
  CrmButton,
  CrmFormField,
  CrmModal,
  CrmSection,
  CrmSelect,
  CrmStatusPill,
  inr,
  toneHex,
  washStyle,
} from '@/pages/Company/design';
import type { Deal, DealCan, DealOutcome, DealPackage, DealPathStep, DealPerson, DealTask } from '../deal';

/*
 * The two panels the deal page was missing, shown at every stage:
 *
 *  - Tasks: they only appeared while the deal was in its first stage, so once a
 *    demo was booked every follow-up on the deal vanished from the page.
 *  - About this deal: who owns it, which package it is for, who to talk to and
 *    what is known about the clinic. None of it was on the page; it lived behind
 *    Actions → Profile.
 */

const waLink = (value: string | null): string | null => {
  const digits = (value ?? '').replace(/\D/g, '');
  if (digits.length < 10) return null;
  return `https://wa.me/${digits.length === 10 ? `91${digits}` : digits}`;
};

const when = (iso: string | null): string | null =>
  iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : null;

/** Every task on the deal: what is open and due, then what is done. */
export function DealTasksPanel({
  tasks,
  dealId,
  can,
  onAdd,
}: {
  tasks: DealTask[];
  dealId: number;
  can: DealCan;
  onAdd: () => void;
}) {
  const [showDone, setShowDone] = useState(false);
  const open = tasks.filter((task) => !task.is_completed);
  const done = tasks.filter((task) => task.is_completed);
  const overdue = open.filter((task) => task.is_overdue).length;

  return (
    <CrmSection
      title="Tasks"
      icon={Check}
      hue={toneHex('blue')}
      description={
        open.length === 0
          ? 'Nothing open on this deal.'
          : `${open.length} open${overdue > 0 ? ` · ${overdue} overdue` : ''}`
      }
      actions={
        can.update ? (
          <CrmButton size="sm" icon={Plus} onClick={onAdd}>
            Add task
          </CrmButton>
        ) : undefined
      }
    >
      {open.length === 0 && done.length === 0 ? (
        <p className="text-[13px] text-ovs-crm-text-secondary">
          A task keeps the next move on the calendar. Add one after every call so the deal is never left waiting.
        </p>
      ) : (
        <ul className="space-y-2">
          {open.map((task) => (
            <li key={task.id} className="flex min-w-0 items-center gap-3 rounded-[18px] bg-ovs-crm-surface-inset px-3 py-2.5">
              {can.update ? (
                <button
                  type="button"
                  aria-label={`Mark "${task.title}" done`}
                  title="Mark done"
                  onClick={() =>
                    router.post(route('company.crm.leads.tasks.complete', [dealId, task.id]), {}, { preserveScroll: true })
                  }
                  className="group grid h-6 w-6 shrink-0 place-items-center rounded-full border-2 border-[#235496] bg-white transition hover:bg-[#235496]"
                >
                  <Check className="h-3.5 w-3.5 text-white opacity-0 transition group-hover:opacity-100" aria-hidden="true" />
                </button>
              ) : (
                <span className="h-6 w-6 shrink-0 rounded-full border-2 border-ovs-crm-border" />
              )}
              <span className="min-w-0 flex-1">
                <span className="block break-words text-[13px] font-semibold text-ovs-crm-text-primary">{task.title}</span>
                <span className="block text-[11.5px] text-ovs-crm-text-secondary">
                  {task.due_at ?? 'No due date'}
                  {task.assigned_to ? ` · ${task.assigned_to}` : ''}
                </span>
              </span>
              {task.is_overdue && <CrmStatusPill tone="bad">Overdue</CrmStatusPill>}
            </li>
          ))}

          {done.length > 0 && (
            <li>
              <button
                type="button"
                onClick={() => setShowDone((v) => !v)}
                className="text-[12px] font-semibold text-ovs-crm-text-secondary underline-offset-2 hover:underline"
              >
                {showDone ? 'Hide' : 'Show'} {done.length} done
              </button>
              {showDone && (
                <ul className="mt-2 space-y-1.5">
                  {done.map((task) => (
                    <li key={task.id} className="flex items-center gap-2 text-[12.5px] text-ovs-crm-text-muted">
                      <Check className="h-3.5 w-3.5 text-[#1F9D66]" aria-hidden="true" />
                      <span className="line-through">{task.title}</span>
                    </li>
                  ))}
                </ul>
              )}
            </li>
          )}
        </ul>
      )}
    </CrmSection>
  );
}

function Row({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="flex min-w-0 items-start justify-between gap-4 py-2.5">
      <dt className="shrink-0 pt-0.5 text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">{label}</dt>
      <dd className="min-w-0 flex-1 text-right text-[13px] text-ovs-crm-text-primary">{children}</dd>
    </div>
  );
}

/** Who owns the deal, what it is for, who to talk to, and what is known about the clinic. */
export function DealAboutPanel({
  deal,
  people,
  can,
  packages,
  onReassign,
  onAddress,
}: {
  deal: Deal;
  people: DealPerson[];
  can: DealCan;
  packages: DealPackage[];
  onReassign: () => void;
  onAddress: () => void;
}) {
  const [choosingPackage, setChoosingPackage] = useState(false);
  const plan = deal.selected_plan;
  const needs = deal.needs;
  const known = [
    needs.expected_users ? `${needs.expected_users} ${needs.expected_users === 1 ? 'user' : 'users'}` : null,
    needs.current_software ? `uses ${needs.current_software}` : null,
    needs.deployment_preference ? needs.deployment_preference.replace(/_/g, ' ') : null,
  ].filter(Boolean) as string[];

  return (
    <CrmSection title="About this deal" icon={UserCog} hue={toneHex('violet')} description="Owner, package and the people to talk to.">
      <dl className="divide-y divide-ovs-crm-border">
        <Row label="Owner">
          <span className="inline-flex flex-wrap items-center justify-end gap-2">
            {deal.assigned_user ? (
              <>
                <CrmAvatar name={deal.assigned_user.name} size="xs" />
                <span className="font-semibold">{deal.assigned_user.name}</span>
                {deal.assigned_team && <span className="text-ovs-crm-text-secondary">· {deal.assigned_team.name}</span>}
              </>
            ) : (
              <span className="text-ovs-crm-text-secondary">Nobody yet</span>
            )}
            {can.update && (
              <CrmButton size="sm" onClick={onReassign}>
                {deal.assigned_user ? 'Change' : 'Assign'}
              </CrmButton>
            )}
          </span>
        </Row>

        <Row label="Package">
          <span className="inline-flex flex-wrap items-center justify-end gap-2">
            {plan ? (
              <>
                <span className="font-semibold">{plan.name}</span>
                <span className="text-ovs-crm-text-secondary">
                  {inr(plan.price)} · billed {plan.billing_period}
                </span>
              </>
            ) : (
              <span className="text-ovs-crm-text-secondary">Not chosen — the deal has no value until it is</span>
            )}
            {can.update && (
              <CrmButton size="sm" tone={plan ? undefined : 'primary'} icon={Package} onClick={() => setChoosingPackage(true)}>
                {plan ? 'Change' : 'Choose'}
              </CrmButton>
            )}
          </span>
        </Row>

        <Row label="Deal value">
          {deal.expected_arr > 0 ? (
            <span>
              <span className="font-semibold tabular-nums">{inr(deal.expected_arr)}</span> a year
            </span>
          ) : (
            <span className="text-ovs-crm-text-secondary">Follows the package</span>
          )}
        </Row>

        {known.length > 0 && <Row label="Clinic">{known.join(' · ')}</Row>}

        {needs.required_modules.length > 0 && (
          <Row label="Wants">
            <span className="inline-flex flex-wrap justify-end gap-1.5">
              {needs.required_modules.map((module) => (
                <CrmBadge key={module} tone="slate">
                  {module}
                </CrmBadge>
              ))}
            </span>
          </Row>
        )}

        <Row label="Address">
          <span className="inline-flex flex-wrap items-center justify-end gap-2">
            {deal.has_complete_address ? (
              <span className="break-words">
                {[deal.address, deal.area, deal.city, deal.state, deal.postal_code].filter(Boolean).join(', ')}
              </span>
            ) : (
              <span className="text-ovs-crm-text-secondary">
                {[deal.city, deal.state].filter(Boolean).join(', ') || 'Not on file'} — needed for a demo or trial
              </span>
            )}
            {can.update && (
              <CrmButton size="sm" tone={deal.has_complete_address ? undefined : 'primary'} onClick={onAddress}>
                {deal.has_complete_address ? 'Edit' : 'Add'}
              </CrmButton>
            )}
          </span>
        </Row>

        <Row label="Source">{deal.source_label ?? '—'}</Row>
        {deal.email && <Row label="Email">{deal.email}</Row>}
        <Row label="In this stage">{deal.days_in_stage != null ? `${deal.days_in_stage} ${deal.days_in_stage === 1 ? 'day' : 'days'}` : '—'}</Row>
        {deal.next_followup_at && <Row label="Follow-up">{when(deal.next_followup_at)}</Row>}
        <Row label="Opened">{when(deal.created_at) ?? '—'}</Row>
      </dl>

      <div className="mt-4 border-t border-ovs-crm-border pt-3">
        <div className="mb-2 flex items-center justify-between">
          <p className="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">
            <Users className="h-3.5 w-3.5" aria-hidden="true" /> People
          </p>
          {can.update && (
            <CrmButton size="sm" onClick={() => router.visit(route('company.crm.leads.profile', deal.id))}>
              Manage
            </CrmButton>
          )}
        </div>

        {people.length === 0 ? (
          <p className="text-[13px] text-ovs-crm-text-secondary">No contact person recorded.</p>
        ) : (
          <ul className="space-y-2">
            {people.map((person) => {
              const wa = waLink(person.whatsapp ?? person.phone);
              return (
                <li key={person.id} className="flex min-w-0 items-center gap-3 rounded-[18px] bg-ovs-crm-surface-inset px-3 py-2.5">
                  <CrmAvatar name={person.name} size="sm" />
                  <span className="min-w-0 flex-1">
                    <span className="flex flex-wrap items-center gap-x-2">
                      <span className="break-words text-[13px] font-semibold text-ovs-crm-text-primary">{person.name}</span>
                      {person.is_primary && <CrmBadge tone="teal">Main</CrmBadge>}
                    </span>
                    <span className="block break-words text-[11.5px] text-ovs-crm-text-secondary">
                      {[person.job_title, person.decision_role?.replace(/_/g, ' ')].filter(Boolean).join(' · ') || person.phone || person.email}
                    </span>
                  </span>
                  <span className="flex shrink-0 items-center gap-1.5">
                    {person.phone && (
                      <a href={`tel:${person.phone.replace(/\s/g, '')}`} aria-label={`Call ${person.name}`} className="grid h-8 w-8 place-items-center rounded-full bg-white text-ovs-crm-text-primary shadow-sm hover:bg-ovs-crm-surface">
                        <Phone className="h-3.5 w-3.5" aria-hidden="true" />
                      </a>
                    )}
                    {wa && (
                      <a href={wa} target="_blank" rel="noreferrer" aria-label={`WhatsApp ${person.name}`} className="grid h-8 w-8 place-items-center rounded-full bg-white text-ovs-crm-text-primary shadow-sm hover:bg-ovs-crm-surface">
                        <MessageCircle className="h-3.5 w-3.5" aria-hidden="true" />
                      </a>
                    )}
                    {person.email && (
                      <a href={`mailto:${person.email}`} aria-label={`Email ${person.name}`} className="grid h-8 w-8 place-items-center rounded-full bg-white text-ovs-crm-text-primary shadow-sm hover:bg-ovs-crm-surface">
                        <Mail className="h-3.5 w-3.5" aria-hidden="true" />
                      </a>
                    )}
                  </span>
                </li>
              );
            })}
          </ul>
        )}
      </div>

      <ChangePackageModal
        open={choosingPackage}
        onClose={() => setChoosingPackage(false)}
        dealId={deal.id}
        packages={packages}
        currentId={plan?.id ?? null}
      />
    </CrmSection>
  );
}

function ChangePackageModal({
  open,
  onClose,
  dealId,
  packages,
  currentId,
}: {
  open: boolean;
  onClose: () => void;
  dealId: number;
  packages: DealPackage[];
  currentId: number | null;
}) {
  const form = useForm({ selected_plan_id: currentId ? String(currentId) : '' });
  const chosen = packages.find((p) => String(p.id) === form.data.selected_plan_id);

  return (
    <CrmModal
      open={open}
      onClose={onClose}
      size="sm"
      title="Package for this deal"
      description="The deal is worth its package: choose it and the value follows."
      footer={
        <>
          <CrmButton onClick={onClose}>Cancel</CrmButton>
          <CrmButton
            tone="primary"
            loading={form.processing}
            disabled={!form.data.selected_plan_id}
            onClick={() =>
              form.put(route('company.crm.leads.package', dealId), {
                preserveScroll: true,
                onSuccess: onClose,
              })
            }
          >
            Save package
          </CrmButton>
        </>
      }
    >
      <CrmFormField label="Package" error={form.errors.selected_plan_id}>
        <CrmSelect value={form.data.selected_plan_id} onChange={(e) => form.setData('selected_plan_id', e.target.value)}>
          <option value="">Choose a package</option>
          {packages.map((p) => (
            <option key={p.id} value={String(p.id)}>
              {p.name} — {inr(p.price)} ({p.billing_period})
            </option>
          ))}
        </CrmSelect>
      </CrmFormField>
      {chosen && (
        <p className="text-[12.5px] text-ovs-crm-text-secondary">
          Up to {chosen.max_doctors} doctors, {chosen.max_branches} {chosen.max_branches === 1 ? 'branch' : 'branches'}, {chosen.max_users} users.
        </p>
      )}
    </CrmModal>
  );
}

const dateOf = (iso: string | null): string | null =>
  iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' }) : null;

/** The road so far: every step with where the deal stands and when each happened. */
export function DealPathPanel({ path }: { path: DealPathStep[] }) {
  return (
    <CrmSection title="Journey so far" icon={Route} hue={toneHex('teal')} description="Each step, and the day it happened.">
      <ol className="grid grid-cols-2 gap-2 sm:grid-cols-3 2xl:grid-cols-6">
        {path.map((step, index) => {
          const hue =
            step.state === 'done' ? '#1F9D66' : step.state === 'current' ? '#2F6BE4' : step.state === 'stopped' ? '#D9534F' : '#9AA3B5';
          return (
            <li
              key={step.key}
              className="min-w-0 rounded-[18px] px-3 py-3"
              style={washStyle(hue, step.state === 'upcoming' ? 6 : 14)}
              aria-current={step.state === 'current' ? 'step' : undefined}
            >
              <div className="flex items-center gap-2">
                <span
                  className="grid h-6 w-6 shrink-0 place-items-center rounded-full text-[11px] font-bold text-white"
                  style={{ background: hue }}
                >
                  {step.state === 'done' ? <Check className="h-3.5 w-3.5" aria-hidden="true" /> : index + 1}
                </span>
                <span className="truncate text-[12.5px] font-semibold text-ovs-crm-text-primary">{step.label}</span>
              </div>
              <p className="mt-1.5 text-[11.5px] text-ovs-crm-text-secondary">
                {step.state === 'upcoming'
                  ? 'Not yet'
                  : step.state === 'stopped'
                    ? 'Lost here'
                    : (dateOf(step.date) ?? (step.state === 'current' ? 'Now' : 'Done'))}
              </p>
              {step.detail && step.state !== 'upcoming' && (
                <p className="truncate text-[11.5px] text-ovs-crm-text-muted">{step.detail}</p>
              )}
            </li>
          );
        })}
      </ol>
    </CrmSection>
  );
}

/** How a finished deal ended: the customer it became, or why it was lost. */
export function DealOutcomePanel({
  outcome,
  canUpdate,
  onReopen,
}: {
  outcome: DealOutcome;
  canUpdate: boolean;
  onReopen: () => void;
}) {
  if (outcome.kind === 'won') {
    return (
      <CrmSection
        title="Won — now a customer"
        icon={Trophy}
        hue={toneHex('emerald')}
        description={
          outcome.won_at
            ? `Closed on ${when(outcome.won_at)}${outcome.days_to_win != null ? ` · ${outcome.days_to_win} ${outcome.days_to_win === 1 ? 'day' : 'days'} from first contact` : ''}`
            : 'Closed'
        }
        actions={
          outcome.customer ? (
            <CrmButton size="sm" tone="primary" href={outcome.customer.url}>
              Open customer account
            </CrmButton>
          ) : undefined
        }
      >
        <dl className="divide-y divide-ovs-crm-border">
          <Row label="Customer">{outcome.customer?.name ?? 'Account is being set up'}</Row>
          <Row label="Plan">{outcome.subscription?.plan ?? '—'}</Row>
          <Row label="Subscription">
            {outcome.subscription ? `${outcome.subscription.status}${outcome.subscription.ends_at ? ` · renews ${when(outcome.subscription.ends_at)}` : ''}` : '—'}
          </Row>
          <Row label="Monthly revenue">
            {outcome.subscription?.mrr != null ? <span className="font-semibold tabular-nums">{inr(outcome.subscription.mrr)}</span> : '—'}
          </Row>
          <Row label="Onboarding">
            {outcome.onboarding ? `${outcome.onboarding.status} · ${outcome.onboarding.steps_done} steps done` : 'Starts when the owner signs in'}
          </Row>
        </dl>
        <p className="mt-3 text-[12px] text-ovs-crm-text-muted">
          From here the account is run in Customers — onboarding, renewals and support. This deal is closed.
        </p>
      </CrmSection>
    );
  }

  return (
    <CrmSection
      title="Lost"
      icon={XCircle}
      hue={toneHex('coral')}
      description={outcome.lost_at ? `Closed on ${when(outcome.lost_at)}` : undefined}
      actions={
        canUpdate ? (
          <CrmButton size="sm" tone="primary" onClick={onReopen}>
            Reopen this deal
          </CrmButton>
        ) : undefined
      }
    >
      <dl className="divide-y divide-ovs-crm-border">
        <Row label="Why">{outcome.reason_label ?? 'No reason recorded'}</Row>
        {outcome.competitor && <Row label="Went to">{outcome.competitor}</Row>}
        <Row label="Got as far as">{outcome.reached}</Row>
        {outcome.days_open != null && <Row label="Open for">{outcome.days_open} {outcome.days_open === 1 ? 'day' : 'days'}</Row>}
        <Row label="Win-back">{outcome.winback_at ? `Try again on ${when(outcome.winback_at)}` : 'No date set'}</Row>
      </dl>
    </CrmSection>
  );
}
