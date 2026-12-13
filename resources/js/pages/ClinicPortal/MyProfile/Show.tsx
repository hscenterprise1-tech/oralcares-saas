import { Link } from '@inertiajs/react';
import { Building2, CalendarClock, GraduationCap, IdCard, Mail, Phone, Stethoscope } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Canvas, Widget } from '@/pages/ClinicPortal/CommandCenter/ios';
import { Face } from '@/pages/ClinicPortal/CommandCenter/owner';

/*
 * My profile: the signed-in member's own staff record, read-only. Built from the same parts as the dashboard so it
 * reads as one product. Changing these details is the clinic admin's job, and the page says so.
 */

type Registration = { number: string | null; authority: string | null; state: string | null; type: string | null; date: string | null; expires_at: string | null; expiry_state: 'valid' | 'expiring_soon' | 'expired' | null };
type Qualification = { id: number; label: string; institution: string | null; year: number | null; verification_status: string | null };
interface MyProfileProps {
  employee: { name: string; email: string | null; phone: string | null; staff_type_label: string | null; joining_date: string | null; primary_branch: string | null; branches: string[] };
  practitioner: {
    profession: string | null;
    headline: string | null;
    credentials: string | null;
    practice: { key: string; label: string; module: string }[];
    primary_specialty: { name: string } | null;
    additional_specialties: { id: number; name: string }[];
    experience_years: number | null;
    bio: string | null;
    registration: Registration;
    qualifications: Qualification[];
  } | null;
  services: { name: string; category: string | null }[];
  schedule: { branch: string; days: { day: string; shifts: string[] }[] }[];
  links: { leave: string | null; attendance: string | null };
}

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0B7A75]/35 focus-visible:ring-offset-1';
const EMPTY = 'rounded-2xl bg-[#F5F9FB] px-4 py-6 text-center text-[13.5px] text-[#5B6478]';
const DT = 'text-[12px] font-semibold uppercase tracking-wide text-cx-text-2';
const DD = 'mt-0.5 text-[14px] font-medium text-cx-nav-ink [overflow-wrap:anywhere]';

const EXPIRY: Record<string, { label: string; tone: string }> = {
  valid: { label: 'Valid', tone: 'bg-cx-green-bg text-cx-green-ink' },
  expiring_soon: { label: 'Expires soon', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  expired: { label: 'Expired', tone: 'bg-cx-rose-bg text-cx-rose-ink' },
};

function longDate(iso: string | null): string | null {
  if (!iso) {
    return null;
  }
  const date = new Date(`${iso.slice(0, 10)}T00:00:00`);

  return Number.isNaN(date.getTime()) ? null : date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
}

export default function MyProfileShow({ employee, practitioner, services, schedule, links }: MyProfileProps) {
  const registration = practitioner?.registration;
  const expiry = registration?.expiry_state ? EXPIRY[registration.expiry_state] : null;
  const specialties = [practitioner?.primary_specialty?.name, ...(practitioner?.additional_specialties.map((item) => item.name) ?? [])].filter(Boolean) as string[];

  return (
    <ClinicPortalShell title="My profile">
      <Canvas>
        <div className="mx-auto w-full max-w-[1100px] space-y-4 pb-6">
          <section aria-labelledby="my-profile-name" className="rounded-[24px] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)] sm:p-6">
            <div className="flex flex-wrap items-center gap-4">
              <Face name={employee.name} />
              <div className="min-w-0 flex-1 basis-[240px]">
                <h1 id="my-profile-name" className="text-[24px] font-bold leading-tight tracking-[-0.02em] text-[#10132B] [overflow-wrap:anywhere]">
                  {employee.name}
                </h1>
                <p className="mt-0.5 text-[14px] text-cx-text-2">{[employee.staff_type_label, practitioner?.headline].filter(Boolean).join(' · ')}</p>
                <p className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-[13.5px] text-cx-text">
                  {employee.email && (
                    <span className="inline-flex items-center gap-1.5">
                      <Mail className="h-4 w-4 text-[#0F766E]" aria-hidden="true" />
                      {employee.email}
                    </span>
                  )}
                  {employee.phone && (
                    <span className="inline-flex items-center gap-1.5">
                      <Phone className="h-4 w-4 text-[#0F766E]" aria-hidden="true" />
                      {employee.phone}
                    </span>
                  )}
                </p>
              </div>
              {specialties.length > 0 && (
                <ul className="flex flex-wrap gap-1.5" aria-label="Specialties">
                  {specialties.map((name) => (
                    <li key={name} className="rounded-full bg-[#EDE9FE] px-3 py-1 text-[12.5px] font-semibold text-[#5B21B6]">
                      {name}
                    </li>
                  ))}
                </ul>
              )}
            </div>
            {practitioner?.bio && <p className="mt-4 max-w-[75ch] text-[14px] leading-6 text-cx-text [overflow-wrap:anywhere]">{practitioner.bio}</p>}
          </section>

          <div className="grid items-start gap-4 lg:grid-cols-2">
            {practitioner && (
              <Widget id="registration" title="Registration" icon={IdCard} hue="teal" aside={expiry && <span className={cn('rounded-full px-2.5 py-1 text-[11.5px] font-semibold', expiry.tone)}>{expiry.label}</span>}>
                {registration?.number ? (
                  <dl className="grid grid-cols-2 gap-x-4 gap-y-3.5">
                    <div>
                      <dt className={DT}>Registration no.</dt>
                      <dd className={DD}>{registration.number}</dd>
                    </div>
                    <div>
                      <dt className={DT}>Council</dt>
                      <dd className={DD}>{[registration.authority, registration.state].filter(Boolean).join(', ') || 'Not recorded'}</dd>
                    </div>
                    <div>
                      <dt className={DT}>Registered on</dt>
                      <dd className={DD}>{longDate(registration.date) ?? 'Not recorded'}</dd>
                    </div>
                    <div>
                      <dt className={DT}>Valid until</dt>
                      <dd className={DD}>{longDate(registration.expires_at) ?? 'No expiry date'}</dd>
                    </div>
                    {practitioner.experience_years !== null && (
                      <div>
                        <dt className={DT}>Experience</dt>
                        <dd className={DD}>{practitioner.experience_years} years</dd>
                      </div>
                    )}
                  </dl>
                ) : (
                  <p className={EMPTY}>No registration number is recorded yet. Ask your clinic admin to add it.</p>
                )}
              </Widget>
            )}

            {practitioner && (
              <Widget id="qualifications" title="Qualifications" icon={GraduationCap} hue="purple">
                {practitioner.qualifications.length === 0 ? (
                  <p className={EMPTY}>No qualifications are recorded yet.</p>
                ) : (
                  <ul className="divide-y divide-black/[0.06]">
                    {practitioner.qualifications.map((item) => (
                      <li key={item.id} className="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                        <span className="min-w-0">
                          <span className="block text-[14px] font-semibold text-cx-nav-ink [overflow-wrap:anywhere]">{item.label}</span>
                          <span className="block text-[12.5px] text-cx-text-2">{[item.institution, item.year].filter(Boolean).join(' · ')}</span>
                        </span>
                        {item.verification_status === 'verified' && <span className="shrink-0 rounded-full bg-cx-green-bg px-2 py-0.5 text-[11.5px] font-semibold text-cx-green-ink">Verified</span>}
                      </li>
                    ))}
                  </ul>
                )}
              </Widget>
            )}

            {practitioner && (
              <Widget id="services" title="Services I offer" icon={Stethoscope} hue="blue">
                {services.length === 0 ? (
                  <p className={EMPTY}>No services are assigned to you yet.</p>
                ) : (
                  <ul className="flex flex-wrap gap-2">
                    {services.map((service) => (
                      <li key={service.name} className="rounded-full bg-[#EFF6FF] px-3 py-1.5 text-[13px] font-medium text-[#1D4ED8]">
                        {service.name}
                      </li>
                    ))}
                  </ul>
                )}
              </Widget>
            )}

            <Widget id="places" title="Where I work" icon={Building2} hue="green">
              <dl className="space-y-3.5">
                <div>
                  <dt className={DT}>Main branch</dt>
                  <dd className={DD}>{employee.primary_branch ?? 'Not set'}</dd>
                </div>
                {employee.branches.length > 1 && (
                  <div>
                    <dt className={DT}>All branches</dt>
                    <dd className={DD}>{employee.branches.join(', ')}</dd>
                  </div>
                )}
                {employee.joining_date && (
                  <div>
                    <dt className={DT}>Joined</dt>
                    <dd className={DD}>{longDate(employee.joining_date)}</dd>
                  </div>
                )}
              </dl>
            </Widget>

            {practitioner && (
              <Widget id="hours" title="My weekly hours" icon={CalendarClock} hue="orange" className="lg:col-span-2">
                {schedule.length === 0 ? (
                  <p className={EMPTY}>No weekly hours are set. Appointments cannot be booked with you until your clinic admin sets them.</p>
                ) : (
                  <div className="space-y-4">
                    {schedule.map((branch) => (
                      <div key={branch.branch}>
                        {schedule.length > 1 && <p className="mb-2 text-[13px] font-semibold text-cx-nav-ink">{branch.branch}</p>}
                        <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                          {branch.days.map((day) => (
                            <li key={day.day} className={cn('rounded-2xl px-3.5 py-2.5', day.shifts.length > 0 ? 'bg-[#FFF7ED]' : 'bg-[#F5F7FA]')}>
                              <span className="block text-[12.5px] font-semibold text-cx-nav-ink">{day.day}</span>
                              <span className={cn('block text-[13px]', day.shifts.length > 0 ? 'text-[#9A3412]' : 'text-cx-text-2')}>{day.shifts.length > 0 ? day.shifts.join(', ') : 'Off'}</span>
                            </li>
                          ))}
                        </ul>
                      </div>
                    ))}
                  </div>
                )}
              </Widget>
            )}
          </div>

          <p className="flex flex-wrap items-center gap-x-4 gap-y-1 px-1 text-[13px] text-cx-text-2">
            <span>These details are read-only. To change them, ask your clinic admin.</span>
            {links.leave && (
              <Link href={links.leave} className={cn('font-semibold text-cx-primary hover:text-cx-primary-strong', FOCUS)}>
                My leave
              </Link>
            )}
            {links.attendance && (
              <Link href={links.attendance} className={cn('font-semibold text-cx-primary hover:text-cx-primary-strong', FOCUS)}>
                My attendance
              </Link>
            )}
          </p>
        </div>
      </Canvas>
    </ClinicPortalShell>
  );
}
