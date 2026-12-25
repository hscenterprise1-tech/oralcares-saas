import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { CalendarOff, Check, ChevronLeft, ChevronRight, Clock, Plus, Sun, Trash2 } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Checkbox, Field, Input, Switch } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { cn } from '@/lib/utils';
import { DAYS, DAY_NAMES } from '../BranchDialog';
import { COLOURS, longDate, Panel, Pill, stay, type HolidayRow, type SpecialDay, type Workspace } from './kit';

const DAY_COLOURS = [COLOURS.slate, COLOURS.blue, COLOURS.violet, COLOURS.green, COLOURS.amber, COLOURS.pink, COLOURS.teal];
const firstError = (errors: Record<string, string>) => Object.values(errors)[0];

const HOURS_ROW = 'items-center gap-x-4 gap-y-2 xl:grid-cols-[186px_minmax(0,1fr)_minmax(0,1fr)]';

/** Two times side by side, equal in width. The label shows only where the column headings are hidden. */
function TimeRange({ day, what, label, from, to, onFrom, onTo }: { day: string; what: [string, string]; label?: string; from: string; to: string; onFrom: (value: string) => void; onTo: (value: string) => void }) {
  return (
    <div className="grid min-w-0 grid-cols-[3rem_minmax(0,1fr)_minmax(0,1fr)] items-center gap-1.5 xl:grid-cols-2">
      <span className="text-[13px] font-semibold text-[#55555C] xl:hidden">{label ?? 'Open'}</span>
      <Input aria-label={`${day} ${what[0]}`} type="time" value={from} onChange={(e) => onFrom(e.target.value)} className="w-full min-w-0" />
      <Input aria-label={`${day} ${what[1]}`} type="time" value={to} onChange={(e) => onTo(e.target.value)} className="w-full min-w-0" />
    </div>
  );
}

export function Hours({ branch, breaks, specialHours, links, today }: Workspace) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [days, setDays] = useState(() =>
    DAYS.map((d) => {
      const hour = branch.operating_hours.find((h) => h.day_of_week === d);
      const pause = breaks[String(d)];

      return { day_of_week: d, open_time: hour?.open_time ?? '09:00', close_time: hour?.close_time ?? '18:00', is_closed: hour?.is_closed ?? d === 0, break_start: pause?.[0] ?? '', break_end: pause?.[1] ?? '' };
    }),
  );
  const [busy, setBusy] = useState(false);
  const [adding, setAdding] = useState<SpecialDay | null>(null);
  const set = (day: number, patch: Partial<(typeof days)[number]>) => setDays((c) => c.map((d) => (d.day_of_week === day ? { ...d, ...patch } : d)));
  const save = () => router.put(links.hours, { days: days.map((d) => ({ ...d, break_start: d.break_start || null, break_end: d.break_end || null })) }, stay(setBusy));
  const saveSpecial = (list: SpecialDay[]) => router.put(links.special_hours, { days: list } as never, { ...stay(setBusy), onSuccess: () => setAdding(null) });
  const copyMonday = () => {
    const monday = days.find((d) => d.day_of_week === 1)!;
    setDays((c) => c.map((d) => (d.day_of_week >= 2 && d.day_of_week <= 5 ? { ...monday, day_of_week: d.day_of_week } : d)));
  };
  const invalid = adding !== null && (adding.date === '' || (!adding.is_closed && (adding.close_time ?? '') <= (adding.open_time ?? '')));

  return (
    <>
      <Panel
        icon={Clock}
        colour="green"
        title="Weekly schedule"
        note={`Open ${days.filter((d) => !d.is_closed).length} days a week. Times are India Standard Time.`}
        action={<><Button size="sm" onClick={copyMonday}>Copy Monday to weekdays</Button><Button size="sm" tone="primary" loading={busy} onClick={save}><Check className="h-4 w-4" aria-hidden="true" /> Save hours</Button></>}
      >
        {Object.keys(errors).length > 0 && !adding && <Notice tone="danger">{firstError(errors)}</Notice>}
        <div aria-hidden="true" className={cn(HOURS_ROW, 'hidden pb-1 text-[12px] font-bold text-[#55555C] xl:grid')}>
          <span>Day</span>
          <span>Opens – closes</span>
          <span>Break (optional)</span>
        </div>
        <ul className="divide-y divide-[#E3EFEC]">
          {days.map((d) => (
            <li key={d.day_of_week} className={cn(HOURS_ROW, 'grid py-3')}>
              <div className="flex min-w-0 items-center gap-2.5">
                <span aria-hidden="true" className={cn('grid h-9 w-9 shrink-0 place-items-center rounded-full bg-gradient-to-br text-[11px] font-bold uppercase text-white', DAY_COLOURS[d.day_of_week])}>{DAY_NAMES[d.day_of_week].slice(0, 2)}</span>
                <span className="min-w-0 flex-1 truncate text-[14px] font-bold text-[#1D1D1F]">{DAY_NAMES[d.day_of_week]}</span>
                <Switch checked={!d.is_closed} onCheckedChange={(open) => set(d.day_of_week, { is_closed: !open })} aria-label={`${DAY_NAMES[d.day_of_week]} open`} />
              </div>
              {d.is_closed ? <p className="text-[13px] font-semibold text-[#55555C] xl:col-span-2">Closed</p> : (
                <>
                  <TimeRange day={DAY_NAMES[d.day_of_week]} what={['opens', 'closes']} from={d.open_time} to={d.close_time} onFrom={(open_time) => set(d.day_of_week, { open_time })} onTo={(close_time) => set(d.day_of_week, { close_time })} />
                  <TimeRange day={DAY_NAMES[d.day_of_week]} what={['break starts', 'break ends']} label="Break" from={d.break_start} to={d.break_end} onFrom={(break_start) => set(d.day_of_week, { break_start })} onTo={(break_end) => set(d.day_of_week, { break_end })} />
                </>
              )}
            </li>
          ))}
        </ul>
      </Panel>

      <Panel icon={Sun} colour="amber" title="One-off changes" note="A different time on one date." action={<Button size="sm" onClick={() => setAdding({ date: '', is_closed: false, open_time: '10:00', close_time: '14:00', note: null })}><Plus className="h-4 w-4" aria-hidden="true" /> Add special hours</Button>}>
        {specialHours.length === 0 ? <p className="text-[13px] text-[#55555C]">None coming up.</p> : (
          <ul className="space-y-2">
            {specialHours.map((day) => (
              <li key={day.date} className="flex items-center gap-3">
                <Pill tone="amber">{longDate(day.date)}</Pill>
                <span className="min-w-0 flex-1 text-[13.5px] text-[#1D1D1F]">{day.is_closed ? 'Closed' : `${day.open_time} – ${day.close_time}`}{day.note ? ` · ${day.note}` : ''}</span>
                <button type="button" aria-label={`Remove ${longDate(day.date)}`} disabled={busy} onClick={() => saveSpecial(specialHours.filter((x) => x.date !== day.date))} className="grid h-10 w-10 shrink-0 place-items-center rounded-full text-[#55555C] hover:bg-[#FFF0EE] hover:text-[#C01048]"><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
              </li>
            ))}
          </ul>
        )}
      </Panel>

      {adding && (
        <Modal open onOpenChange={(o) => !o && setAdding(null)} size="sm" title="Different hours on a date" footer={<><Button onClick={() => setAdding(null)} disabled={busy}>Cancel</Button><Button tone="primary" loading={busy} disabled={invalid} onClick={() => saveSpecial([...specialHours.filter((x) => x.date !== adding.date), adding])}>Save</Button></>}>
          <div className="space-y-4">
            {Object.keys(errors).length > 0 && <Notice tone="danger">{firstError(errors)}</Notice>}
            <Field label="Date" htmlFor="sp-date" required><Input id="sp-date" type="date" min={today} value={adding.date} onChange={(e) => setAdding({ ...adding, date: e.target.value })} /></Field>
            <Checkbox checked={!adding.is_closed} onCheckedChange={(open) => setAdding({ ...adding, is_closed: !open })} label="Open on this date" />
            {!adding.is_closed && (
              <div className="grid grid-cols-2 gap-3">
                <Field label="Opens" htmlFor="sp-open"><Input id="sp-open" type="time" value={adding.open_time ?? ''} onChange={(e) => setAdding({ ...adding, open_time: e.target.value })} /></Field>
                <Field label="Closes" htmlFor="sp-close"><Input id="sp-close" type="time" value={adding.close_time ?? ''} onChange={(e) => setAdding({ ...adding, close_time: e.target.value })} /></Field>
              </div>
            )}
            <Field label="Note" htmlFor="sp-note"><Input id="sp-note" value={adding.note ?? ''} maxLength={80} onChange={(e) => setAdding({ ...adding, note: e.target.value || null })} /></Field>
          </div>
        </Modal>
      )}
    </>
  );
}

const iso = (year: number, month: number, day: number) => `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;

export function Holidays({ holidays, holidayRows, specialHours, calendarDays, branch, branchOptions, canManageAll, links, today }: Workspace) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [month, setMonth] = useState(() => ({ year: Number(today.slice(0, 4)), month: Number(today.slice(5, 7)) - 1 }));
  const blank = { name: '', holiday_date: '', end_date: '', repeats_yearly: false };
  const [f, setF] = useState(blank);
  const [scope, setScope] = useState<'this' | 'some' | 'all'>('this');
  const [picked, setPicked] = useState<number[]>([branch.id]);
  const [busy, setBusy] = useState(false);
  const [removing, setRemoving] = useState<HolidayRow | null>(null);

  const offset = (new Date(month.year, month.month, 1).getDay() + 6) % 7;
  const length = new Date(month.year, month.month + 1, 0).getDate();
  const move = (by: number) => {
    const next = new Date(month.year, month.month + by, 1);
    setMonth({ year: next.getFullYear(), month: next.getMonth() });
  };

  const add = () => {
    const where = scope === 'all' ? {} : scope === 'this' ? { branch_id: branch.id } : { branch_ids: picked };
    router.post(links.holiday_store, { ...f, end_date: f.end_date || null, ...where }, { ...stay(setBusy), onSuccess: () => setF(blank) });
  };

  const scopes = [
    { value: 'this', title: 'This branch', note: `${branch.name} only`, show: true },
    { value: 'some', title: 'Selected branches', note: `${picked.length} chosen`, show: branchOptions.length > 1 },
    { value: 'all', title: 'All branches', note: 'New branches too', show: canManageAll },
  ] as const;

  return (
    <>
      {calendarDays.length > 0 && (
        <Notice tone="info">
          {calendarDays.length} closed day(s) were typed into the calendar settings earlier.{' '}
          {canManageAll && <button type="button" className="font-bold underline" onClick={() => router.post(links.holiday_calendar, {}, stay(setBusy))}>Move them here</button>}
        </Notice>
      )}
      <div className="grid gap-3.5 xl:grid-cols-[minmax(0,1fr)_320px]">
        <div className="flex min-w-0 flex-col gap-3.5">
        <Panel
          icon={CalendarOff}
          colour="rose"
          title={new Date(month.year, month.month, 1).toLocaleDateString('en-IN', { month: 'long', year: 'numeric' })}
          action={<><Button size="sm" aria-label="Previous month" onClick={() => move(-1)}><ChevronLeft className="h-4 w-4" aria-hidden="true" /></Button><Button size="sm" aria-label="Next month" onClick={() => move(1)}><ChevronRight className="h-4 w-4" aria-hidden="true" /></Button></>}
        >
          <div className="grid grid-cols-7 gap-1 sm:gap-1.5">
            {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => <span key={d} className="text-center text-[12px] font-bold text-[#55555C]">{d}</span>)}
            {Array.from({ length: offset }, (_, i) => <span key={`x${i}`} />)}
            {Array.from({ length }, (_, i) => {
              const date = iso(month.year, month.month, i + 1);
              const closed = holidays.find((h) => h.date === date);
              const special = specialHours.find((s) => s.date === date);
              const sunday = (offset + i) % 7 === 6;

              return (
                <button
                  key={date}
                  type="button"
                  aria-label={`${longDate(date)}${closed ? `, ${closed.name}` : ''}`}
                  disabled={date < today}
                  onClick={() => setF({ ...f, holiday_date: date, end_date: '' })}
                  className={cn(
                    'flex h-12 min-w-0 flex-col overflow-hidden rounded-xl p-1 text-left text-[13px] font-bold disabled:opacity-60 sm:h-[68px] sm:rounded-2xl sm:p-2',
                    closed ? 'bg-gradient-to-br from-[#E11D48] to-[#F97316] text-white' : special ? 'bg-gradient-to-br from-[#B45309] to-[#EA580C] text-white' : sunday ? 'bg-[#FFF0EE] text-[#C01048]' : 'bg-[#F5F9F9] text-[#1D1D1F]',
                    f.holiday_date === date && 'ring-4 ring-[#99F6E4]',
                  )}
                >
                  {i + 1}
                  <span className="hidden truncate text-[11px] min-[1700px]:block">{closed?.name ?? (special ? 'Special hours' : '')}</span>
                </button>
              );
            })}
          </div>
          <p className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[12px] font-semibold text-[#55555C]">
            <span className="flex items-center gap-1.5"><span aria-hidden="true" className="h-3 w-3 rounded-full bg-gradient-to-br from-[#E11D48] to-[#F97316]" />Holiday</span>
            <span className="flex items-center gap-1.5"><span aria-hidden="true" className="h-3 w-3 rounded-full bg-gradient-to-br from-[#B45309] to-[#EA580C]" />Special hours</span>
          </p>
        </Panel>
        <Panel icon={CalendarOff} colour="violet" title="Coming holidays" className="flex-1">
          {holidayRows.length === 0 ? <p className="text-[13px] text-[#55555C]">No holidays coming up.</p> : (
            <ul className="divide-y divide-[#E3EFEC]">
              {holidayRows.map((h) => (
                <li key={h.id} className="flex flex-wrap items-center gap-3 py-2.5">
                  <span className="min-w-0 flex-1 basis-40"><span className="block truncate text-[14px] font-bold text-[#1D1D1F]">{h.name}</span><span className="block text-[12.5px] text-[#55555C]">{longDate(h.date)}{h.repeats_yearly ? ' · every year' : ''}</span></span>
                  <Pill tone={h.all_branches ? 'violet' : 'green'}>{h.all_branches ? 'All branches' : 'This branch'}</Pill>
                  {h.editable && <button type="button" aria-label={`Remove ${h.name}`} onClick={() => setRemoving(h)} className="grid h-10 w-10 shrink-0 place-items-center rounded-full text-[#55555C] hover:bg-[#FFF0EE] hover:text-[#C01048]"><Trash2 className="h-4 w-4" aria-hidden="true" /></button>}
                </li>
              ))}
            </ul>
          )}
        </Panel>
        </div>

        <Panel icon={Sun} colour="amber" title="Add a holiday">
          <div className="space-y-3">
            {Object.keys(errors).length > 0 && <Notice tone="danger">{firstError(errors)}</Notice>}
            <Field label="Reason" htmlFor="hd-name" required><Input id="hd-name" value={f.name} maxLength={80} onChange={(e) => setF({ ...f, name: e.target.value })} placeholder="e.g. Republic Day" /></Field>
            <div className="grid grid-cols-2 gap-2">
              <Field label="From" htmlFor="hd-from" required><Input id="hd-from" type="date" min={today} value={f.holiday_date} onChange={(e) => setF({ ...f, holiday_date: e.target.value })} /></Field>
              <Field label="To" htmlFor="hd-to"><Input id="hd-to" type="date" min={f.holiday_date || today} value={f.end_date} onChange={(e) => setF({ ...f, end_date: e.target.value })} /></Field>
            </div>
            <Checkbox checked={f.repeats_yearly} onCheckedChange={(repeats_yearly) => setF({ ...f, repeats_yearly })} label="Every year" />
            <fieldset className="space-y-2">
              <legend className="mb-1.5 text-[13px] font-bold text-[#1D1D1F]">Applies to</legend>
              {scopes.filter((s) => s.show).map((s) => (
                <label key={s.value} className={cn('flex cursor-pointer items-center gap-3 rounded-2xl border-[1.5px] px-3 py-2', scope === s.value ? 'border-[#0F766E] bg-[#F2FDFA]' : 'border-[#E3EFEC]')}>
                  <input type="radio" name="scope" checked={scope === s.value} onChange={() => setScope(s.value)} className="h-4 w-4 accent-[#0F766E]" />
                  <span><span className="block text-[14px] font-bold text-[#1D1D1F]">{s.title}</span><span className="block text-[12px] text-[#55555C]">{s.note}</span></span>
                </label>
              ))}
              {scope === 'some' && (
                <div className="flex flex-wrap gap-x-4 gap-y-2 px-1">
                  {branchOptions.map((b) => <Checkbox key={b.id} label={b.name} checked={picked.includes(b.id)} onCheckedChange={(on) => setPicked(on ? [...picked, b.id] : picked.filter((id) => id !== b.id))} />)}
                </div>
              )}
            </fieldset>
            <p className="text-[12.5px] text-[#55555C]">Appointments already booked are not changed.</p>
            <Button tone="primary" loading={busy} disabled={!f.name.trim() || !f.holiday_date || (scope === 'some' && picked.length === 0)} onClick={add}><Check className="h-4 w-4" aria-hidden="true" /> Add holiday</Button>
          </div>
        </Panel>
      </div>

      {removing && (
        <Modal open onOpenChange={(o) => !o && setRemoving(null)} size="sm" title={`Remove ${removing.name}?`} description={removing.all_branches ? 'It applies to all branches, so every branch opens on that day again.' : 'The branch opens on that day again.'} footer={<><Button onClick={() => setRemoving(null)} disabled={busy}>Keep it</Button><Button tone="primary" loading={busy} onClick={() => router.delete(links.holiday_delete.replace('__ID__', String(removing.id)), { ...stay(setBusy), onSuccess: () => setRemoving(null) })}><Plus className="h-4 w-4 rotate-45" aria-hidden="true" /> Remove holiday</Button></>}>
          <p className="text-[13px] text-[#55555C]">Appointments already booked are not changed.</p>
        </Modal>
      )}
    </>
  );
}
