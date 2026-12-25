import { Link } from '@inertiajs/react';
import { CalendarClock, ChevronRight, ClipboardPlus, Pencil, TriangleAlert } from 'lucide-react';
import { BTN_SM, Chip, FOCUS } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { ageSex, bookingWhen, lastSeen, shortDate } from '../format';
import { MaskedMobile, PatientAvatar } from '../patientVisuals';
import type { DirectoryPatient } from '../types';

export type RowActions = {
  profileHref: (patient: DirectoryPatient) => string | null;
  editHref: (patient: DirectoryPatient) => string | null;
  checkIn: ((patient: DirectoryPatient) => void) | null;
};

export type ListOptions = {
  /** A doctor's list: their next booking and open work, not billing. */
  doctorColumns: boolean;
  billing: boolean;
  today: string;
  specialtyLabel: (key: string) => string;
};

const rupees = (value: number) => `₹${value.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;

/** The name, linking to the record; the whole card or row is not a link, so its buttons stay buttons. */
function Name({ patient, href }: { patient: DirectoryPatient; href: string | null }) {
  const look = 'break-words text-[14.5px] font-bold leading-5 text-[#1D1D1F]';

  return href ? (
    <Link href={href} className={cn(look, 'inline-block rounded hover:text-[#0F766E] [@media(pointer:coarse)]:-my-3 [@media(pointer:coarse)]:py-3', FOCUS)}>
      {patient.name}
    </Link>
  ) : (
    <span className={look}>{patient.name}</span>
  );
}

function Identity({ patient, href, specialtyLabel }: { patient: DirectoryPatient; href: string | null; specialtyLabel: ListOptions['specialtyLabel'] }) {
  return (
    <div className="flex min-w-0 items-start gap-3">
      <PatientAvatar name={patient.name} quiet={patient.status === 'merged'} />
      <div className="min-w-0">
        <Name patient={patient} href={href} />
        <p className="mt-0.5 text-[12.5px] leading-4 text-[#6E6E73]">{[patient.uhid, ageSex(patient.age, patient.gender)].filter(Boolean).join(' · ')}</p>
        <div className="mt-1.5 flex flex-wrap gap-1">
          {patient.case_type && <Chip tone={patient.case_type === 'new' ? 'blue' : 'slate'}>{patient.case_type === 'new' ? 'New' : 'Repeat'}</Chip>}
          {patient.specialties.map((key) => (
            <Chip key={key} tone="teal">
              {specialtyLabel(key)}
            </Chip>
          ))}
          {patient.treatment_progress && <Chip tone={patient.treatment_progress === 'ongoing' ? 'violet' : 'green'}>{patient.treatment_progress === 'ongoing' ? 'In treatment' : 'Treatment done'}</Chip>}
          {patient.critical_alerts > 0 && (
            <Chip tone="rose">
              <TriangleAlert className="h-3 w-3" aria-hidden="true" />
              {patient.critical_alerts} {patient.critical_alerts === 1 ? 'alert' : 'alerts'}
            </Chip>
          )}
        </div>
      </div>
    </div>
  );
}

function Doctor({ patient }: { patient: DirectoryPatient }) {
  const branch = patient.today_visit?.branch ?? patient.last_branch;

  return (
    <div className="min-w-0 text-[13px] leading-[18px]">
      <p className={cn('font-bold', !patient.assigned_doctor && 'font-semibold text-[#6E6E73]')}>
        {patient.assigned_doctor ? patient.assigned_doctor.name : 'No doctor assigned'}
        {patient.assigned_doctor && !patient.assigned_doctor.at_clinic && <span className="ml-1 font-semibold text-[#B45309]">(left)</span>}
      </p>
      {branch && (
        <p className="text-[#6E6E73]">
          {branch}
          {patient.other_branch_count > 0 && ` +${patient.other_branch_count}`}
        </p>
      )}
    </div>
  );
}

function Visit({ patient, today }: { patient: DirectoryPatient; today: string }) {
  const next = patient.next_appointment ? bookingWhen(patient.next_appointment.at, today) : null;

  return (
    <div className="min-w-0 text-[13px] leading-[18px]">
      <p className="font-bold">{patient.today_visit ? 'Here today' : (lastSeen(patient.last_visit_on) ?? 'No visit yet')}</p>
      {next ? (
        <p className="flex items-center gap-1 text-[#0F766E]">
          <CalendarClock className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
          Next {next.day}, {next.time}
        </p>
      ) : patient.next_follow_up ? (
        <p className="text-[#B45309]">Follow-up {shortDate(patient.next_follow_up)}</p>
      ) : (
        <p className="text-[#6E6E73]">Registered {shortDate(patient.registered_on) ?? '—'}</p>
      )}
    </div>
  );
}

function Work({ patient }: { patient: DirectoryPatient }) {
  const tasks = patient.clinical_tasks;
  const items = [
    tasks?.follow_ups_due ? `${tasks.follow_ups_due} follow-up due` : null,
    tasks?.draft_notes ? `${tasks.draft_notes} note to sign` : null,
    tasks?.lab_open ? `${tasks.lab_open} at the lab` : null,
  ].filter(Boolean) as string[];

  if (items.length === 0) {
    return <span className="text-[13px] text-[#6E6E73]">Nothing waiting</span>;
  }

  return (
    <div className="flex flex-wrap gap-1">
      {items.map((item) => (
        <Chip key={item} tone="amber">
          {item}
        </Chip>
      ))}
    </div>
  );
}

function Money({ patient }: { patient: DirectoryPatient }) {
  if (patient.balance === null) {
    return <span className="text-[13px] text-[#6E6E73]">—</span>;
  }

  return Number(patient.balance) > 0 ? <Chip tone="amber">{rupees(Number(patient.balance))} due</Chip> : <span className="text-[13px] font-semibold text-[#6E6E73]">Nothing due</span>;
}

function Actions({ patient, actions }: { patient: DirectoryPatient; actions: RowActions }) {
  const edit = actions.editHref(patient);
  const open = actions.profileHref(patient);

  return (
    <div className="flex items-center justify-end gap-1.5">
      {actions.checkIn && !patient.today_visit && patient.status !== 'merged' && (
        <button type="button" onClick={() => actions.checkIn?.(patient)} className={BTN_SM} aria-label={`Check in ${patient.name}`}>
          <ClipboardPlus className="h-3.5 w-3.5" aria-hidden="true" />
          Check in
        </button>
      )}
      {edit && (
        <Link href={edit} aria-label={`Edit ${patient.name}`} className={cn(BTN_SM, 'w-9 px-0 [@media(pointer:coarse)]:w-11')}>
          <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
        </Link>
      )}
      {open && (
        <Link href={open} aria-label={`Open ${patient.name}`} className={cn(BTN_SM, 'w-9 px-0 [@media(pointer:coarse)]:w-11')}>
          <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </Link>
      )}
    </div>
  );
}

/** A table from a wide screen; one card per patient below it. Never a sideways scroll. */
export function PatientTable({ patients, actions, options }: { patients: DirectoryPatient[]; actions: RowActions; options: ListOptions }) {
  const { doctorColumns, billing, today, specialtyLabel } = options;
  const last = doctorColumns ? 'Waiting on you' : billing ? 'Balance' : null;
  const lastCell = (patient: DirectoryPatient) => (doctorColumns ? <Work patient={patient} /> : <Money patient={patient} />);

  return (
    <>
      <table className="hidden w-full table-fixed text-left xl:table">
        <thead>
          <tr className="border-y border-[#E6EFED] bg-[#F8FCFB] text-[12px] font-bold uppercase tracking-wide text-[#475569]">
            <th scope="col" className="w-[30%] px-5 py-2.5">Patient</th>
            <th scope="col" className="w-[13%] px-2 py-2.5">Mobile</th>
            <th scope="col" className="w-[17%] px-2 py-2.5">Doctor · branch</th>
            <th scope="col" className="w-[16%] px-2 py-2.5">Visits</th>
            {last && <th scope="col" className="w-[11%] px-2 py-2.5">{last}</th>}
            <th scope="col" className="px-5 py-2.5 text-right">
              <span className="sr-only">Actions</span>
            </th>
          </tr>
        </thead>
        <tbody>
          {patients.map((patient) => (
            <tr key={patient.id} className="border-b border-[#EEF4F3] align-middle last:border-0 hover:bg-[#FAFDFC]">
              <td className="px-5 py-3">
                <Identity patient={patient} href={actions.profileHref(patient)} specialtyLabel={specialtyLabel} />
              </td>
              <td className="px-2 py-3">
                <MaskedMobile name={patient.name} phone={patient.phone} lastDigits={patient.phone_last_digits ?? null} />
              </td>
              <td className="px-2 py-3">
                <Doctor patient={patient} />
              </td>
              <td className="px-2 py-3">
                <Visit patient={patient} today={today} />
              </td>
              {last && <td className="px-2 py-3">{lastCell(patient)}</td>}
              <td className="px-5 py-3">
                <Actions patient={patient} actions={actions} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>

      <ul className="grid gap-3 px-3 pb-3 md:grid-cols-2 xl:hidden">
        {patients.map((patient) => (
          <li key={patient.id} className="flex min-w-0 flex-col gap-3 rounded-[18px] border border-[#E6EFED] bg-white p-3.5">
            <Identity patient={patient} href={actions.profileHref(patient)} specialtyLabel={specialtyLabel} />
            <div className="grid grid-cols-2 gap-2 rounded-2xl bg-[#F6F9F9] p-3">
              <Doctor patient={patient} />
              <Visit patient={patient} today={today} />
            </div>
            <div className="mt-auto flex flex-wrap items-center justify-between gap-2">
              <MaskedMobile name={patient.name} phone={patient.phone} lastDigits={patient.phone_last_digits ?? null} />
              {last && lastCell(patient)}
              <div className="ml-auto">
                <Actions patient={patient} actions={actions} />
              </div>
            </div>
          </li>
        ))}
      </ul>
    </>
  );
}
