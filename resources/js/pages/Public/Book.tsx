import { useState, type FormEvent, type ReactNode } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { CalendarCheck, CalendarDays, CheckCircle2, MapPin, Phone, Stethoscope, UserRound, type LucideIcon } from 'lucide-react';
import { ErrorBlock, FOCUS, Notice, PButton, Tile, type Tone } from '@/clinic/patients/kit';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';

/** `OnlineBookingController::show`: the server is the contract. */
interface Props {
  clinic: { name: string; logo_url: string | null; phone: string | null };
  branches: { id: number; name: string; address: string | null }[];
  branch_id: number;
  doctors: { id: number; name: string; specialty: string | null }[];
  doctor_id: number | null;
  days: { date: string; open: boolean }[];
  date: string;
  slots: { start: string; provider_id: number }[];
  booked: { start: string; doctor: string | null; branch: string; address: string | null } | null;
  url: string;
}

const CHOICE = cn('rounded-2xl border px-3.5 py-2.5 text-left text-[14px] font-bold', FOCUS);
const ON = 'border-transparent bg-[#0F766E] text-white';
const OFF = 'border-[#D6E7E4] bg-white text-[#1D1D1F] hover:border-[#0F766E]';

const asDate = (value: string) => new Date(value.length === 10 ? `${value}T00:00:00` : value);
const time = (start: string) => asDate(start).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' });
const longDate = (value: string) => asDate(value).toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });
const PERIODS: [string, (hour: number) => boolean][] = [
  ['Morning', (hour) => hour < 12],
  ['Afternoon', (hour) => hour >= 12 && hour < 17],
  ['Evening', (hour) => hour >= 17],
];

function Step({ icon, tone, title, children }: { icon: LucideIcon; tone: Tone; title: string; children: ReactNode }) {
  return (
    <section aria-label={title} className="apple-card rounded-[22px] p-4 sm:p-5">
      <div className="mb-3 flex items-center gap-3">
        <Tile icon={icon} tone={tone} />
        <h2 className="text-[16px] font-bold">{title}</h2>
      </div>
      {children}
    </section>
  );
}

export default function Book(props: Props) {
  const { clinic, branches, branch_id: branchId, doctors, doctor_id: doctorId, days, date, slots, booked, url } = props;
  const [picked, setPicked] = useState('');
  const [loading, setLoading] = useState(false);
  // A time picked earlier is dropped when the day or doctor changes and it is no longer offered.
  const start = slots.some((slot) => slot.start === picked) ? picked : '';
  const form = useForm({ name: '', phone: '', reason: '', website_url: '' });
  const errors = form.errors as Record<string, string | undefined>;

  const show = (next: { branch?: number; doctor?: number | null; date?: string }) => {
    const doctor = next.doctor === undefined ? doctorId : next.doctor;
    router.get(url, { branch: next.branch ?? branchId, ...(doctor ? { doctor } : {}), date: next.date ?? date }, { preserveState: true, preserveScroll: true, replace: true, onStart: () => setLoading(true), onFinish: () => setLoading(false) });
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.transform((data) => ({ ...data, branch_id: branchId, doctor_id: doctorId, start }));
    form.post(url, { preserveScroll: false });
  };

  const branch = branches.find((row) => row.id === branchId);
  const timeError = errors.start ?? errors.scheduled_at;

  return (
    <div className="min-h-screen bg-[#F4F9F8] px-3 py-4 text-[#1D1D1F] sm:py-8">
      <Head title={`Book an appointment · ${clinic.name}`} />
      <main className="mx-auto w-full max-w-[600px] space-y-3">
        <header className="apple-hero rounded-[22px] p-5">
          <div className="flex items-center gap-3">
            {clinic.logo_url ? <img src={clinic.logo_url} alt="" className="h-12 w-12 shrink-0 rounded-2xl bg-white object-contain p-1" /> : <Tile icon={CalendarCheck} size="lg" />}
            <div className="min-w-0">
              <h1 className="break-words text-[21px] font-bold leading-7 text-[#063F3B]">{clinic.name}</h1>
              <p className="text-[13px] text-[#3F5E5A]">Book an appointment</p>
            </div>
          </div>
          {(branch?.address || clinic.phone) && (
            <div className="mt-3 space-y-1.5 text-[13px] text-[#3F5E5A]">
              {branch?.address && (
                <p className="flex items-start gap-1.5">
                  <MapPin className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                  {branch.address}
                </p>
              )}
              {clinic.phone && (
                <a href={`tel:${clinic.phone}`} className={cn('flex w-fit items-center gap-1.5 font-bold text-[#0F766E] underline-offset-2 hover:underline', FOCUS)}>
                  <Phone className="h-4 w-4 shrink-0" aria-hidden="true" />
                  {clinic.phone}
                </a>
              )}
            </div>
          )}
        </header>

        {booked ? (
          <section className="apple-card rounded-[22px] p-6 text-center" role="status">
            <CheckCircle2 className="mx-auto h-14 w-14 text-[#047857]" aria-hidden="true" />
            <h2 className="mt-3 text-[21px] font-bold">Your appointment is booked</h2>
            <p className="mt-3 rounded-[18px] bg-[#ECFDF5] px-4 py-3 text-[17px] font-bold text-[#047857]">
              {longDate(booked.start)}, {time(booked.start)}
            </p>
            <p className="mt-3 text-[14px] font-bold">{[booked.doctor, booked.branch].filter(Boolean).join(' · ')}</p>
            {booked.address && <p className="mt-1 text-[13px] text-[#6E6E73]">{booked.address}</p>}
            <p className="mt-4 text-[13.5px] text-[#475569]">Please keep a note of this time. To change or cancel it, call the clinic{clinic.phone ? ` on ${clinic.phone}` : ''}.</p>
          </section>
        ) : (
          <form onSubmit={submit} className="space-y-3">
            {branches.length > 1 && (
              <Step icon={MapPin} tone="violet" title="Which branch">
                <Field label="Branch" htmlFor="bk-branch">
                  <Select id="bk-branch" value={String(branchId)} onChange={(event) => show({ branch: Number(event.target.value), doctor: null })} options={branches.map((row) => ({ value: String(row.id), label: row.name }))} />
                </Field>
              </Step>
            )}

            {doctors.length > 1 && (
              <Step icon={Stethoscope} tone="blue" title="Doctor">
                <div className="grid gap-2 sm:grid-cols-2">
                  <button type="button" aria-pressed={doctorId === null} onClick={() => show({ doctor: null })} className={cn(CHOICE, doctorId === null ? ON : OFF)}>
                    Any doctor
                    <span className="block text-[12px] font-medium opacity-80">The first one free</span>
                  </button>
                  {doctors.map((doctor) => (
                    <button key={doctor.id} type="button" aria-pressed={doctorId === doctor.id} onClick={() => show({ doctor: doctor.id })} className={cn(CHOICE, doctorId === doctor.id ? ON : OFF)}>
                      {doctor.name}
                      {doctor.specialty && <span className="block text-[12px] font-medium opacity-80">{doctor.specialty}</span>}
                    </button>
                  ))}
                </div>
              </Step>
            )}

            <Step icon={CalendarDays} tone="teal" title="Day and time">
              <div className="grid grid-cols-4 gap-1.5 sm:grid-cols-7">
                {days.map((day) => (
                  <button
                    key={day.date}
                    type="button"
                    disabled={!day.open}
                    aria-pressed={day.date === date}
                    aria-label={`${longDate(day.date)}${day.open ? '' : ', closed'}`}
                    onClick={() => show({ date: day.date })}
                    className={cn(CHOICE, 'px-1 text-center', day.date === date ? ON : OFF, !day.open && 'cursor-not-allowed border-dashed opacity-45')}
                  >
                    <span className="block text-[12px] font-semibold">{asDate(day.date).toLocaleDateString('en-IN', { weekday: 'short' })}</span>
                    <span className="block text-[18px] leading-6">{asDate(day.date).getDate()}</span>
                    <span className="block text-[12px] font-semibold">{day.open ? asDate(day.date).toLocaleDateString('en-IN', { month: 'short' }) : 'Closed'}</span>
                  </button>
                ))}
              </div>

              <h3 className="mb-2 mt-4 text-[14px] font-bold">Free times on {longDate(date)}</h3>
              <div aria-busy={loading} className={cn(loading && 'opacity-50')}>
                {slots.length === 0 ? (
                  <Notice tone="amber">No free time on this day. Please choose another day{clinic.phone ? `, or call us on ${clinic.phone}` : ''}.</Notice>
                ) : (
                  <div className="space-y-3">
                    {PERIODS.map(([label, within]) => {
                      const times = slots.filter((slot) => within(asDate(slot.start).getHours()));

                      return times.length === 0 ? null : (
                        <div key={label}>
                          <p className="mb-1.5 text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569]">{label}</p>
                          <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                            {times.map((slot) => (
                              <button key={slot.start} type="button" aria-pressed={start === slot.start} onClick={() => setPicked(slot.start)} className={cn(CHOICE, 'min-h-11 px-2 text-center tabular-nums', start === slot.start ? ON : OFF)}>
                                {time(slot.start)}
                              </button>
                            ))}
                          </div>
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
              {timeError && (
                <div className="mt-3">
                  <ErrorBlock>{timeError}</ErrorBlock>
                </div>
              )}
            </Step>

            <Step icon={UserRound} tone="green" title="Your details">
              <div className="space-y-3">
                <Field label="Name" htmlFor="bk-name" error={errors.name} required>
                  <Input id="bk-name" value={form.data.name} maxLength={80} autoComplete="name" required onChange={(event) => form.setData('name', event.target.value)} />
                </Field>
                <Field label="Mobile number" htmlFor="bk-phone" error={errors.phone} required>
                  <Input id="bk-phone" type="tel" inputMode="tel" value={form.data.phone} maxLength={16} autoComplete="tel" required onChange={(event) => form.setData('phone', event.target.value)} />
                </Field>
                <Field label="What is it about? (optional)" htmlFor="bk-reason" error={errors.reason}>
                  <Input id="bk-reason" value={form.data.reason} maxLength={150} onChange={(event) => form.setData('reason', event.target.value)} placeholder="e.g. Tooth pain, check-up" />
                </Field>
                <input type="text" name="website_url" value={form.data.website_url} onChange={(event) => form.setData('website_url', event.target.value)} tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" />
                <PButton type="submit" variant="primary" className="min-h-12 w-full" disabled={!start} loading={form.processing}>
                  {start ? `Book ${asDate(start).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' })}, ${time(start)}` : 'Choose a time above'}
                </PButton>
                <p className="text-center text-[12px] text-[#6E6E73]">Your name and number go only to {clinic.name}.</p>
              </div>
            </Step>
          </form>
        )}
      </main>
    </div>
  );
}
