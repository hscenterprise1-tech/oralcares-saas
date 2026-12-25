import { Link } from '@inertiajs/react';
import { AlertTriangle, ClipboardCheck, FileWarning, History, KeyRound, MailCheck, MapPinOff, Plus, ShieldAlert, Stethoscope, UserCog, Users } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { ButtonLink } from '@/clinic/ui/Button';
import { CARD_COLOURS, FigureCard } from '@/clinic/ui/colourful';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { cn } from '@/lib/utils';
import { Panel, SURFACE, TINTS, type Colour } from '@/pages/ClinicPortal/Admin/components/workspace/kit';
import { ago, eventLabel } from './components/format';
import { TeamTabs, type TeamLinks } from './components/TeamTabs';

type Seat = { used: number; allowed: number | null };

/** `TeamOverviewController::dashboard`: the server is the contract. */
interface Props {
  counts: { total: number; tabs: Record<string, number>; with_login: number; profile_only: number; pending_invitations: number; no_branch: number };
  by_type: { type: string; label: string; total: number }[];
  seats: { doctors: Seat; staff: Seat; users: Seat } | null;
  attention: { registrations_expired: number; registrations_expiring: number; documents_awaiting_review: number; documents_expired: number };
  recent: { event: string; at: string | null; actor: string | null }[];
  links: TeamLinks & { create: string; documents: string };
}

export default function TeamOverview(props: Props) {
  return (
    <ClinicPortalShell title="Team">
      <OverviewPage {...props} />
    </ClinicPortalShell>
  );
}

/** The clinic's people at a glance: how many, who can sign in, what the plan allows, and what needs attention. */
function OverviewPage({ counts, by_type, seats, attention, recent, links }: Props) {
  const candidates: { key: string; count: number; text: string; href: string; colour: Colour; icon: typeof AlertTriangle }[] = [
    { key: 'reg-expired', count: attention.registrations_expired, text: `${attention.registrations_expired} doctor ${attention.registrations_expired === 1 ? 'registration has' : 'registrations have'} expired`, href: links.doctors, colour: 'rose', icon: ShieldAlert },
    { key: 'reg-soon', count: attention.registrations_expiring, text: `${attention.registrations_expiring} ${attention.registrations_expiring === 1 ? 'registration expires' : 'registrations expire'} soon`, href: links.doctors, colour: 'amber', icon: AlertTriangle },
    { key: 'docs-review', count: attention.documents_awaiting_review, text: `${attention.documents_awaiting_review} ${attention.documents_awaiting_review === 1 ? 'document is' : 'documents are'} waiting to be checked`, href: links.staff, colour: 'blue', icon: ClipboardCheck },
    { key: 'docs-expired', count: attention.documents_expired, text: `${attention.documents_expired} ${attention.documents_expired === 1 ? 'document has' : 'documents have'} expired`, href: links.staff, colour: 'rose', icon: FileWarning },
    { key: 'no-branch', count: counts.no_branch, text: `${counts.no_branch} active ${counts.no_branch === 1 ? 'person is' : 'people are'} not placed at a branch`, href: links.staff, colour: 'violet', icon: MapPinOff },
  ];
  const issues = candidates.filter((issue) => issue.count > 0);

  return (
    <div className="w-full pb-12">
      <PageHeader
        icon={UserCog}
        title="Team"
        description="Everyone who works at the clinic, who can sign in, and what needs attention."
        actions={
          <ButtonLink href={links.create} tone="primary">
            <Plus className="h-4 w-4" aria-hidden="true" /> Add staff
          </ButtonLink>
        }
      />
      <TeamTabs active="overview" links={links} />

      <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <FigureCard icon={Users} title="Active team" value={String(counts.tabs.active ?? 0)} colour={CARD_COLOURS[0]} />
        <FigureCard icon={KeyRound} title="Can sign in" value={String(counts.with_login)} colour={CARD_COLOURS[3]} />
        <FigureCard icon={MailCheck} title="Invitations out" value={String(counts.pending_invitations)} colour={CARD_COLOURS[4]} />
        <FigureCard icon={Stethoscope} title="Profile only" value={String(counts.profile_only)} colour={CARD_COLOURS[2]} />
      </div>

      <div className="grid gap-4 xl:grid-cols-3">
        <div className="space-y-4 xl:col-span-2">
          <Panel icon={KeyRound} colour="teal" title="Logins in your plan" note="A person with no login does not use a seat.">
            {seats === null ? (
              <p className="rounded-2xl bg-[#EEF2F6] p-3 text-[13px] text-[#475569]">No plan is attached to this clinic yet, so there are no seat limits to show.</p>
            ) : (
              <div className="grid gap-3 sm:grid-cols-3">
                <SeatMeter label="Doctor logins" seat={seats.doctors} colour="blue" />
                <SeatMeter label="Staff logins" seat={seats.staff} colour="violet" />
                <SeatMeter label="All logins" seat={seats.users} colour="teal" />
              </div>
            )}
          </Panel>

          <Panel icon={Users} colour="violet" title="Who is on the team" note="Active people by role.">
            {by_type.length === 0 ? (
              <p className="text-[13px] text-[#55555C]">Nobody is active yet. Add your first person.</p>
            ) : (
              <ul className="grid gap-2 sm:grid-cols-2">
                {by_type.map((row) => (
                  <li key={row.type} className="flex items-center justify-between rounded-2xl bg-[#F6F8FA] px-4 py-2.5">
                    <span className="text-[14px] font-semibold text-[#1D1D1F]">{row.label}</span>
                    <span className="text-[18px] font-bold tabular-nums text-[#1D1D1F]">{row.total}</span>
                  </li>
                ))}
              </ul>
            )}
          </Panel>
        </div>

        <div className="space-y-4">
          <Panel icon={AlertTriangle} colour="amber" title="Needs attention">
            {issues.length === 0 ? (
              <p className="rounded-2xl bg-[#E9F9EF] p-3 text-[13px] font-semibold text-[#05603A]">Nothing needs attention.</p>
            ) : (
              <ul className="space-y-2">
                {issues.map((issue) => (
                  <li key={issue.key}>
                    <Link href={issue.href} className={cn('flex items-center gap-3 rounded-2xl px-3.5 py-3 text-[13.5px] font-semibold text-[#1D1D1F] hover:brightness-95 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4]', TINTS[issue.colour])}>
                      <issue.icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                      {issue.text}
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </Panel>

          <Panel icon={History} colour="slate" title="Recent changes">
            {recent.length === 0 ? (
              <p className="text-[13px] text-[#55555C]">No changes to people or access yet.</p>
            ) : (
              <ul className="divide-y divide-[#EEF2F6]">
                {recent.map((entry, index) => (
                  <li key={index} className="py-2.5">
                    <p className="text-[13.5px] font-semibold text-[#1D1D1F]">{eventLabel(entry.event)}</p>
                    <p className="text-[12.5px] text-[#55555C]">
                      {entry.actor ?? 'The system'} · {ago(entry.at)}
                    </p>
                  </li>
                ))}
              </ul>
            )}
          </Panel>
        </div>
      </div>
      <div className={cn(SURFACE, 'mt-4 flex flex-wrap items-center justify-between gap-3 p-4 text-[13px] text-[#55555C]')}>
        <span>Each person can be asked for a set of documents. Change what is asked for in the checklist.</span>
        <ButtonLink href={links.documents}>
          <ClipboardCheck className="h-4 w-4" aria-hidden="true" /> Document checklist
        </ButtonLink>
      </div>
    </div>
  );
}

/** Used seats of the plan's allowance, as a bar. Full is shown, not hidden. */
function SeatMeter({ label, seat, colour }: { label: string; seat: Seat; colour: Colour }) {
  const full = seat.allowed !== null && seat.used >= seat.allowed;
  const share = seat.allowed ? Math.min(100, Math.round((seat.used / seat.allowed) * 100)) : 0;

  return (
    <div className={cn('rounded-2xl p-4', TINTS[colour])}>
      <p className="text-[13px] font-semibold text-[#55555C]">{label}</p>
      <p className="mt-1 text-[24px] font-bold leading-7 tabular-nums text-[#1D1D1F]">
        {seat.used}
        <span className="text-[15px] font-semibold text-[#55555C]"> of {seat.allowed ?? 'any'}</span>
      </p>
      {seat.allowed !== null && (
        <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={seat.allowed} aria-valuenow={seat.used} className="mt-2.5 h-2 overflow-hidden rounded-full bg-white/80">
          <div className={cn('h-full rounded-full', full ? 'bg-[#C01048]' : 'bg-[#0F766E]')} style={{ width: `${share}%` }} />
        </div>
      )}
      {full && <p className="mt-2 text-[12px] font-bold text-[#C01048]">Full. Ask OralCares for more seats.</p>}
    </div>
  );
}
