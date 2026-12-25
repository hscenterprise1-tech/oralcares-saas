import { useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import type { RequestPayload } from '@inertiajs/core';
import { CalendarCheck, CalendarClock, CheckCircle2, FileText, History, Link2, LogIn, Pencil, Phone,Repeat, Stethoscope, UserPlus, UserRound, UserX, XCircle } from 'lucide-react';
import { PatientPicker } from '@/clinic';
import { BTN, BTN_PRIMARY, BTN_SM, Chip, ErrorBlock, Facts, GroupLabel, Notice, PatientDialog, PButton, SkeletonRows } from '@/clinic/patients/kit';
import { floorLabel } from '@/clinic/ui/visuals';
import { longDate, timeOf } from '../lib/dates';
import { patientUrl } from '../lib/navigation';
import { humanize } from '../lib/status';
import { personName, type AppointmentBrief, type AppointmentItem, type CalendarProps, type PatientRef, type StatusValue } from '../lib/types';
import { ProviderAvatar, StatusChip } from './parts';

/**
 * One appointment: its facts, and only the actions this member may take on it
 * in its current status. Every action is checked again on the server.
 */
export function DetailDialog({
  appointment,
  onOpenChange,
  props,
  onEdit,
  onReschedule,
  onCancel,
  onCheckIn,
}: {
  appointment: AppointmentItem | null;
  onOpenChange: (open: boolean) => void;
  props: CalendarProps;
  onEdit: (appointment: AppointmentItem) => void;
  onReschedule: (appointment: AppointmentItem) => void;
  onCancel: (appointment: AppointmentItem) => void;
  /** Check-in is the Front Desk's intake (reason, quick care, payment), opened for this booking. */
  onCheckIn: (appointment: AppointmentItem) => void;
}) {
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [linkTo, setLinkTo] = useState<PatientRef | null>(null);
  const { can, links, today } = props;
  const [brief, setBrief] = useState<AppointmentBrief | null>(null);
  const [briefFailed, setBriefFailed] = useState(false);

  useEffect(() => {
    setError(null);
    setLinkTo(null);
  }, [appointment?.id]);

  // A doctor's booking opens with its brief: read fresh from the server each time, never kept in the calendar's props.
  useEffect(() => {
    setBrief(null);
    setBriefFailed(false);
    if (!appointment || !can.brief) {
      return;
    }
    const controller = new AbortController();
    fetch(links.brief.replace('__ID__', String(appointment.id)), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: controller.signal })
      .then((response) => (response.ok ? (response.json() as Promise<AppointmentBrief>) : Promise.reject(new Error(String(response.status)))))
      .then(setBrief)
      .catch((reason: unknown) => !(reason instanceof DOMException && reason.name === 'AbortError') && setBriefFailed(true));

    return () => controller.abort();
  }, [appointment?.id, can.brief, links.brief]);

  if (!appointment) {
    return null;
  }

  const isToday = appointment.start.slice(0, 10) === today;
  const allowed = (status: StatusValue) => appointment.allowed_statuses.includes(status);
  const request = (key: string, method: 'patch' | 'post', url: string, data: RequestPayload, fallback: string) => {
    setBusy(key);
    setError(null);
    router[method](url, data, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => key !== 'link' && onOpenChange(false),
      onError: (errors) => setError(Object.values(errors)[0] ?? fallback),
      onFinish: () => setBusy(null),
    });
  };
  const setStatus = (status: StatusValue) => request(status, 'patch', `${links.index}/${appointment.id}/status`, { status }, 'This could not be changed.');

  const phone = appointment.patient?.phone ?? appointment.new_case?.phone;
  const canCheckIn = can.check_in && isToday && ['scheduled', 'confirmed', 'arrived'].includes(appointment.status) && (appointment.patient !== null || (appointment.new_case !== null && can.register_patient));
  const resource = appointment.resource ? [appointment.resource.name, appointment.resource.type ? humanize(appointment.resource.type) : null, appointment.resource.floor ? floorLabel(appointment.resource.floor) : null].filter(Boolean).join(' · ') : null;

  return (
    <PatientDialog
      title={personName(appointment)}
      description={appointment.patient ? [appointment.patient.uhid, appointment.patient.phone].filter(Boolean).join(' · ') || undefined : `New case${appointment.new_case?.phone ? ` · ${appointment.new_case.phone}` : ''} · not registered yet`}
      icon={CalendarCheck}
      size="lg"
      busy={busy !== null}
      onClose={() => onOpenChange(false)}
      footer={
        <>
          {can.manage && appointment.upcoming && (
            <PButton variant="ghost" icon={XCircle} className="mr-auto text-[#BE123C]" onClick={() => onCancel(appointment)}>
              Cancel appointment
            </PButton>
          )}
          <PButton onClick={() => onOpenChange(false)}>Close</PButton>
        </>
      }
    >
      <div className="flex flex-wrap items-center gap-1.5">
        <StatusChip status={appointment.display_status} />
        {appointment.new_case && <Chip tone="blue">New case</Chip>}
        {appointment.series_id && (
          <Chip tone="violet">
            <Repeat className="h-3 w-3" aria-hidden="true" /> Recurring
          </Chip>
        )}
        {appointment.rescheduled && <Chip tone="amber">Rescheduled</Chip>}
      </div>

      {appointment.provider_on_leave && appointment.upcoming && <Notice tone="amber">{appointment.provider_name} is on approved leave that day. Reschedule or cancel this appointment.</Notice>}
      {error && <ErrorBlock>{error}</ErrorBlock>}

      <div className="apple-hero flex flex-wrap items-center gap-3 rounded-[18px] p-3.5">
        <ProviderAvatar id={appointment.provider_id} name={appointment.provider_name} size="lg" />
        <div className="min-w-0 flex-1">
          <p className="text-[16px] font-bold text-[#063F3B]">
            {longDate(appointment.start.slice(0, 10))}, {timeOf(appointment.start)} – {timeOf(appointment.end)}
          </p>
          <p className="text-[13px] font-semibold text-[#3F5E5A]">
            {appointment.provider_name ?? 'No doctor assigned'} · {appointment.duration_minutes} min
          </p>
        </div>
      </div>

      <div className="flex flex-wrap gap-2">
        {brief && <ConsultationAction brief={brief} busy={busy === 'consult'} onStart={(url) => request('consult', 'post', url, {}, 'The consultation could not be started.')} />}
        {canCheckIn && (
          <PButton variant="primary" icon={LogIn} onClick={() => onCheckIn(appointment)}>
            {appointment.patient ? 'Check in' : 'Register and check in'}
          </PButton>
        )}
        {can.manage && allowed('arrived') && isToday && (
          <PButton icon={UserRound} loading={busy === 'arrived'} onClick={() => setStatus('arrived')}>
            Mark arrived
          </PButton>
        )}
        {can.manage && allowed('confirmed') && (
          <PButton icon={CheckCircle2} loading={busy === 'confirmed'} onClick={() => setStatus('confirmed')}>
            Confirm
          </PButton>
        )}
        {can.manage && appointment.upcoming && (
          <PButton icon={Pencil} onClick={() => onEdit(appointment)}>
            Edit
          </PButton>
        )}
        <Link href={links.history} data={{ appointment: appointment.id }} className={BTN}>
          <History className="h-4 w-4" aria-hidden="true" /> History
        </Link>
        {can.manage && appointment.upcoming && (
          <PButton icon={CalendarClock} onClick={() => onReschedule(appointment)}>
            Reschedule
          </PButton>
        )}
        {can.manage && allowed('no_show') && appointment.start <= props.now && (
          <PButton icon={UserX} loading={busy === 'no_show'} onClick={() => setStatus('no_show')}>
            Mark no-show
          </PButton>
        )}
        {can.manage && appointment.status === 'no_show' && allowed('scheduled') && isToday && (
          <PButton loading={busy === 'scheduled'} onClick={() => setStatus('scheduled')}>
            Undo no-show
          </PButton>
        )}
        {can.view_patient && appointment.patient && (
          <Link href={patientUrl(links.patient, appointment.patient.id)} className={BTN}>
            <UserRound className="h-4 w-4" aria-hidden="true" /> Open patient
          </Link>
        )}
        {phone && (
          <a href={`tel:${phone}`} className={BTN}>
            <Phone className="h-4 w-4" aria-hidden="true" /> Call
          </a>
        )}
      </div>

      <Facts
        items={[
          ['Service', appointment.service?.name ?? 'General appointment'],
          ['Type', brief?.type ?? null],
          ['Reason', brief?.reason ?? null],
          ['Branch', props.branch.name],
          ['Chair or room', resource],
          ['Booked by', appointment.source],
          ['Reference', appointment.reference],
          ['Notes', appointment.notes],
          ['Cancellation reason', appointment.cancellation_reason],
        ]}
      />

      {appointment.new_case && can.manage && appointment.upcoming && (
        <section aria-label="When they arrive" className="space-y-2.5 rounded-[18px] border border-[#BFDBFE] bg-[#F8FBFF] p-3.5">
          <GroupLabel>When they arrive</GroupLabel>
          <p className="text-[13px] text-[#475569]">Register them, then link the record here to check them in. Registering never charges a fee.</p>
          {can.register_patient && (
            <Link href={links.registerPatient} className={BTN_SM}>
              <UserPlus className="h-3.5 w-3.5" aria-hidden="true" /> Register patient
            </Link>
          )}
          <PatientPicker searchUrl={links.patientSearch} value={linkTo} onChange={setLinkTo} />
          {linkTo && (
            <PButton variant="primary" icon={Link2} loading={busy === 'link'} onClick={() => request('link', 'patch', `${links.index}/${appointment.id}/patient`, { patient_id: linkTo.id }, 'This could not be linked.')}>
              Link to {linkTo.name}
            </PButton>
          )}
        </section>
      )}

      {can.brief && (
        <section aria-label="Last visit" aria-live="polite" className="space-y-1.5 rounded-[18px] bg-[#F6F9F9] p-3.5">
          <p className="flex items-center gap-1.5 text-[13px] font-bold">
            <History className="h-4 w-4 text-[#0F766E]" aria-hidden="true" /> Last visit
          </p>
          {brief === null && !briefFailed ? (
            <SkeletonRows rows={1} />
          ) : briefFailed ? (
            <p className="text-[13px] text-[#6E6E73]">The last visit could not be loaded. Close this and open it again.</p>
          ) : brief?.previous_visit ? (
            <div className="space-y-1 text-[13px]">
              <p className="font-bold">
                {longDate(brief.previous_visit.date)}
                {brief.previous_visit.doctor && <span className="font-semibold text-[#6E6E73]"> · {brief.previous_visit.doctor}</span>}
              </p>
              {brief.previous_visit.complaint && <p>{brief.previous_visit.complaint}</p>}
              {brief.previous_visit.diagnoses.length > 0 && <p className="text-[#475569]">Diagnosis: {brief.previous_visit.diagnoses.join(', ')}</p>}
              {brief.previous_visit.url && (
                <Link href={brief.previous_visit.url} className="inline-flex items-center gap-1 font-bold text-[#0F766E] hover:underline">
                  <FileText className="h-3.5 w-3.5" aria-hidden="true" /> Open that consultation
                </Link>
              )}
            </div>
          ) : (
            <p className="text-[13px] text-[#6E6E73]">{appointment.patient ? 'No earlier visit on record.' : 'A new case: no earlier visit.'}</p>
          )}
        </section>
      )}
    </PatientDialog>
  );
}

/**
 * The doctor's one action on a booking: start the consultation once the front desk has checked the patient in,
 * continue one under way, or read a finished one. Before check-in it says why it waits.
 */
function ConsultationAction({ brief, busy, onStart }: { brief: AppointmentBrief; busy: boolean; onStart: (url: string) => void }) {
  const { state, label, hint, url } = brief.consultation;

  if (state === 'wait') {
    return (
      <div className="w-full">
        <PButton icon={Stethoscope} disabled className="w-full">
          {label}
        </PButton>
        {hint && <p className="mt-1.5 text-[12.5px] text-[#6E6E73]">{hint}</p>}
      </div>
    );
  }
  if (state === 'start' && url) {
    return (
      <PButton variant="primary" icon={Stethoscope} loading={busy} onClick={() => onStart(url)}>
        {label}
      </PButton>
    );
  }

  return url ? (
    <Link href={url} className={state === 'continue' ? BTN_PRIMARY : BTN}>
      <Stethoscope className="h-4 w-4" aria-hidden="true" /> {label}
    </Link>
  ) : null;
}
