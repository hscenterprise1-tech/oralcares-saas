import { useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { CalendarCheck, CheckCircle2, MapPin, Phone } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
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

const CARD = 'rounded-3xl border border-[#D6E7EC] bg-white p-4 shadow-[0_14px_28px_-22px_rgba(15,60,90,0.45)] sm:p-5';
const CHIP = 'rounded-2xl border px-3.5 py-2 text-left text-[13.5px] font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0891B2]';
const ON = 'border-transparent bg-gradient-to-r from-[#0F766E] to-[#0E7C93] text-white';
const OFF = 'border-[#D6E7EC] bg-white text-cx-nav-ink hover:bg-[#E6F6F5]';

const asDate = (value: string) => new Date(value.length === 10 ? `${value}T00:00:00` : value);
const time = (start: string) => asDate(start).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' });
const longDate = (value: string) => asDate(value).toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });
const PERIODS: [string, (hour: number) => boolean][] = [
  ['Morning', (hour) => hour < 12],
  ['Afternoon', (hour) => hour >= 12 && hour < 17],
  ['Evening', (hour) => hour >= 17],
];

export default function Book(props: Props) {
  const { clinic, branches, branch_id: branchId, doctors, doctor_id: doctorId, days, date, slots, booked, url } = props;
  const [picked, setPicked] = useState('');
  // A time picked earlier is dropped when the day or doctor changes and it is no longer offered.
  const start = slots.some((slot) => slot.start === picked) ? picked : '';
  const form = useForm({ name: '', phone: '', reason: '', website_url: '' });
  const errors = form.errors as Record<string, string | undefined>;

  const show = (next: { branch?: number; doctor?: number | null; date?: string }) => {
    const doctor = next.doctor === undefined ? doctorId : next.doctor;
    router.get(url, { branch: next.branch ?? branchId, ...(doctor ? { doctor } : {}), date: next.date ?? date }, { preserveState: true, preserveScroll: true, replace: true });
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.transform((data) => ({ ...data, branch_id: branchId, doctor_id: doctorId, start }));
    form.post(url, { preserveScroll: false });
  };

  const branch = branches.find((row) => row.id === branchId);

  return (
    <div className="min-h-screen bg-[#F4F8FB] px-3 py-4 sm:py-8">
      <Head title={`Book an appointment · ${clinic.name}`} />
      <main className="mx-auto w-full max-w-[560px] space-y-3">
        <header className="rounded-3xl bg-gradient-to-br from-[#0F766E] via-[#0E7C93] to-[#3B82F6] p-5 text-white">
          <div className="flex items-center gap-3">
            {clinic.logo_url ? (
              <img src={clinic.logo_url} alt="" className="h-12 w-12 shrink-0 rounded-2xl bg-white object-contain p-1" />
            ) : (
              <span aria-hidden="true" className="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-white/20">
                <CalendarCheck className="h-6 w-6" />
              </span>
            )}
            <div className="min-w-0">
              <h1 className="text-[20px] font-bold leading-6">{clinic.name}</h1>
              <p className="text-[13px] text-white/90">Book an appointment</p>
            </div>
          </div>
          {(branch?.address || clinic.phone) && (
            <div className="mt-3 space-y-1 text-[12.5px] text-white/90">
              {branch?.address && (
                <p className="flex items-start gap-1.5">
                  <MapPin className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                  {branch.address}
                </p>
              )}
              {clinic.phone && (
                <a href={`tel:${clinic.phone}`} className="flex items-center gap-1.5 underline-offset-2 hover:underline">
                  <Phone className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                  {clinic.phone}
                </a>
              )}
            </div>
          )}
        </header>

        {booked ? (
          <section className={cn(CARD, 'text-center')} role="status">
            <CheckCircle2 className="mx-auto h-12 w-12 text-[#047857]" aria-hidden="true" />
            <h2 className="mt-3 text-[19px] font-bold text-cx-nav-ink">Your appointment is booked</h2>
            <p className="mt-2 text-[16px] font-bold text-cx-nav-ink">
              {longDate(booked.start)}, {time(booked.start)}
            </p>
            <p className="mt-1 text-[13.5px] text-cx-text-2">{[booked.doctor, booked.branch].filter(Boolean).join(' · ')}</p>
            {booked.address && <p className="mt-1 text-[13px] text-cx-text-2">{booked.address}</p>}
            <p className="mt-4 text-[13px] text-cx-text-2">
              Please keep a note of this time. To change or cancel it, call the clinic{clinic.phone ? ` on ${clinic.phone}` : ''}.
            </p>
          </section>
        ) : (
          <form onSubmit={submit} className="space-y-3">
            {branches.length > 1 && (
              <section className={CARD}>
                <Field label="Which branch" htmlFor="bk-branch">
                  <Select id="bk-branch" value={String(branchId)} onChange={(event) => show({ branch: Number(event.target.value), doctor: null })} options={branches.map((row) => ({ value: String(row.id), label: row.name }))} />
                </Field>
              </section>
            )}

            {doctors.length > 1 && (
              <section className={CARD}>
                <h2 className="mb-2.5 text-[14px] font-bold text-cx-nav-ink">Doctor</h2>
                <div className="flex flex-wrap gap-2">
                  <button type="button" aria-pressed={doctorId === null} onClick={() => show({ doctor: null })} className={cn(CHIP, doctorId === null ? ON : OFF)}>
                    Any doctor
                  </button>
                  {doctors.map((doctor) => (
                    <button key={doctor.id} type="button" aria-pressed={doctorId === doctor.id} onClick={() => show({ doctor: doctor.id })} className={cn(CHIP, doctorId === doctor.id ? ON : OFF)}>
                      <span className="block">{doctor.name}</span>
                      {doctor.specialty && <span className="block text-[11.5px] font-medium opacity-80">{doctor.specialty}</span>}
                    </button>
                  ))}
                </div>
              </section>
            )}

            <section className={CARD}>
              <h2 className="mb-2.5 text-[14px] font-bold text-cx-nav-ink">Day</h2>
              <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                {days.map((day) => (
                  <button key={day.date} type="button" disabled={!day.open} aria-pressed={day.date === date} aria-label={`${longDate(day.date)}${day.open ? '' : ', closed'}`} onClick={() => show({ date: day.date })} className={cn(CHIP, 'w-[62px] shrink-0 px-0 text-center', day.date === date ? ON : OFF, !day.open && 'cursor-not-allowed border-dashed opacity-45')}>
                    <span className="block text-[11px] font-medium">{asDate(day.date).toLocaleDateString('en-IN', { weekday: 'short' })}</span>
                    <span className="block text-[17px] leading-6">{asDate(day.date).getDate()}</span>
                    <span className="block text-[11px] font-medium">{day.open ? asDate(day.date).toLocaleDateString('en-IN', { month: 'short' }) : 'Closed'}</span>
                  </button>
                ))}
              </div>

              <h2 className="mb-2 mt-4 text-[14px] font-bold text-cx-nav-ink">Time on {longDate(date)}</h2>
              {slots.length === 0 ? (
                <p className="rounded-2xl bg-[#F4F8FB] p-3 text-[13px] text-cx-text-2">No free time on this day. Please choose another day{clinic.phone ? `, or call us on ${clinic.phone}` : ''}.</p>
              ) : (
                <div className="space-y-3">
                  {PERIODS.map(([label, within]) => {
                    const times = slots.filter((slot) => within(asDate(slot.start).getHours()));

                    return times.length === 0 ? null : (
                      <div key={label}>
                        <p className="mb-1.5 text-[12px] font-semibold text-cx-text-2">{label}</p>
                        <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                          {times.map((slot) => (
                            <button key={slot.start} type="button" aria-pressed={start === slot.start} onClick={() => setPicked(slot.start)} className={cn(CHIP, 'px-2 text-center tabular-nums', start === slot.start ? ON : OFF)}>
                              {time(slot.start)}
                            </button>
                          ))}
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
              {(errors.start || errors.scheduled_at) && (
                <p role="alert" className="mt-2 text-[12.5px] font-medium text-[#B42318]">
                  {errors.start ?? errors.scheduled_at}
                </p>
              )}
            </section>

            <section className={cn(CARD, 'space-y-3')}>
              <h2 className="text-[14px] font-bold text-cx-nav-ink">Your details</h2>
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
              <Button type="submit" tone="primary" size="lg" className="w-full" disabled={!start} loading={form.processing}>
                {start ? `Book ${asDate(start).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' })}, ${time(start)}` : 'Choose a time above'}
              </Button>
              <p className="text-center text-[11.5px] text-cx-text-2">Your name and number go only to {clinic.name}.</p>
            </section>
          </form>
        )}
      </main>
    </div>
  );
}
