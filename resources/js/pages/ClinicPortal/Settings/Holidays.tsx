import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { CalendarOff, Plus, Trash2 } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Select, Switch } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { cn } from '@/lib/utils';
import { SettingsTabs, type SettingsLinks } from './SettingsTabs';

interface Holiday {
  id: number;
  name: string;
  date: string;
  next: string | null;
  past: boolean;
  repeats_yearly: boolean;
  branch_id: number | null;
  branch: string | null;
  booked: number;
}

/** `HolidayController::index`: the server is the contract. */
interface Props {
  settings_links: SettingsLinks;
  holidays: Holiday[];
  legacy: string[];
  branches: { id: number; name: string }[];
  today: string;
  limit: number;
  links: { store: string; destroy: string; settings: string };
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';

function show(date: string): string {
  return new Date(`${date}T00:00:00`).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
}

export default function Holidays(props: Props) {
  return (
    <ClinicPortalShell title="Holidays">
      <HolidaysPage {...props} />
    </ClinicPortalShell>
  );
}

/** The days the clinic is closed. Booking is refused on them; appointments already booked are left for the desk to move. */
function HolidaysPage({ settings_links, holidays, legacy, branches, today, links }: Props) {
  const [adding, setAdding] = useState(false);
  const [removing, setRemoving] = useState<Holiday | null>(null);
  const [busy, setBusy] = useState(false);
  const upcoming = holidays.filter((holiday) => !holiday.past);
  const past = holidays.filter((holiday) => holiday.past);

  const remove = () => {
    if (!removing) {
      return;
    }
    router.delete(links.destroy.replace('__ID__', String(removing.id)), {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: () => setRemoving(null),
    });
  };

  const row = (holiday: Holiday) => (
    <li key={holiday.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
      <div className="min-w-0 flex-1 basis-56">
        <p className={cn('text-[14px] font-semibold', holiday.past ? 'text-cx-text-3' : 'text-cx-nav-ink')}>{holiday.name}</p>
        <p className="text-[12.5px] text-cx-text-2">
          {show(holiday.next ?? holiday.date)}
          {holiday.repeats_yearly ? ' · every year' : ''}
          {` · ${holiday.branch ?? 'All branches'}`}
        </p>
      </div>
      {holiday.booked > 0 && (
        <span className="rounded-full bg-cx-amber-bg px-2.5 py-1 text-[12px] font-semibold text-cx-amber-ink">
          {holiday.booked} appointment{holiday.booked === 1 ? '' : 's'} already booked
        </span>
      )}
      <button
        type="button"
        aria-label={`Remove ${holiday.name}`}
        onClick={() => setRemoving(holiday)}
        className="grid h-9 w-9 place-items-center rounded-lg text-cx-text-2 hover:bg-cx-slate-bg hover:text-cx-rose-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0B7A75]/35"
      >
        <Trash2 className="h-4 w-4" aria-hidden="true" />
      </button>
    </li>
  );

  return (
    <div className="mx-auto w-full max-w-[1100px] pb-12">
      <SettingsTabs active="holidays" links={settings_links} />
      <PageHeader
        icon={CalendarOff}
        title="Holidays"
        description="Days the clinic is closed. Nobody can book on them, at the branch they cover."
        actions={
          <Button tone="primary" icon={Plus} onClick={() => setAdding(true)}>
            Add holiday
          </Button>
        }
      />

      {holidays.length === 0 && legacy.length === 0 ? (
        <EmptyState title="No holidays yet" description="Add the days you are closed, such as Diwali or a branch's annual maintenance day." action={<Button tone="primary" onClick={() => setAdding(true)}>Add holiday</Button>} />
      ) : (
        <div className="space-y-5">
          {upcoming.length > 0 && <ul className={cn(SURFACE, 'divide-y divide-cx-line/60')}>{upcoming.map(row)}</ul>}
          {legacy.length > 0 && (
            <section className={cn(SURFACE, 'p-5')}>
              <h2 className="text-[14px] font-semibold text-cx-nav-ink">Set in appointment settings</h2>
              <p className="mt-0.5 text-[12.5px] text-cx-text-2">These dates close every branch. They are edited from the Calendar's settings.</p>
              <p className="mt-3 flex flex-wrap gap-2">
                {legacy.map((date) => (
                  <span key={date} className="rounded-full bg-cx-slate-bg px-3 py-1 text-[12.5px] font-medium text-cx-nav-ink">
                    {show(date)}
                  </span>
                ))}
              </p>
            </section>
          )}
          {past.length > 0 && (
            <section>
              <h2 className="mb-2 px-1 text-[12px] font-semibold uppercase tracking-wide text-cx-text-3">Past</h2>
              <ul className={cn(SURFACE, 'divide-y divide-cx-line/60')}>{past.map(row)}</ul>
            </section>
          )}
        </div>
      )}

      {adding && <AddDialog branches={branches} today={today} action={links.store} onClose={() => setAdding(false)} />}
      {removing && (
        <Modal
          open
          onOpenChange={(open) => !open && setRemoving(null)}
          size="sm"
          title="Remove this holiday?"
          description={`${removing.name} · ${show(removing.next ?? removing.date)}. Booking opens again on that day.`}
          footer={
            <>
              <Button onClick={() => setRemoving(null)} disabled={busy}>
                Keep it
              </Button>
              <Button tone="primary" loading={busy} onClick={remove}>
                Remove
              </Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">Appointments already booked are not affected.</p>
        </Modal>
      )}
    </div>
  );
}

function AddDialog({ branches, today, action, onClose }: { branches: Props['branches']; today: string; action: string; onClose: () => void }) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [name, setName] = useState('');
  const [date, setDate] = useState('');
  const [yearly, setYearly] = useState(false);
  const [branch, setBranch] = useState('');
  const [busy, setBusy] = useState(false);

  const save = () =>
    router.post(action, { name: name.trim(), holiday_date: date, repeats_yearly: yearly, branch_id: branch ? Number(branch) : null } as never, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: onClose,
    });

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="md"
      title="Add a holiday"
      footer={
        <>
          <Button onClick={onClose} disabled={busy}>
            Cancel
          </Button>
          <Button tone="primary" loading={busy} disabled={name.trim() === '' || date === ''} onClick={save}>
            Add holiday
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {(errors.holiday_date || errors.name || errors.branch_id) && <Notice tone="danger">{errors.holiday_date ?? errors.name ?? errors.branch_id}</Notice>}
        <Field label="Name" htmlFor="hd-name" required>
          <Input id="hd-name" value={name} maxLength={80} onChange={(e) => setName(e.target.value)} placeholder="e.g. Diwali" />
        </Field>
        <Field label="Date" htmlFor="hd-date" required>
          <Input id="hd-date" type="date" value={date} min={today} onChange={(e) => setDate(e.target.value)} />
        </Field>
        {branches.length > 1 && (
          <Field label="Closed at" htmlFor="hd-branch">
            <Select id="hd-branch" value={branch} onChange={(e) => setBranch(e.target.value)} options={[{ value: '', label: 'All branches' }, ...branches.map((b) => ({ value: String(b.id), label: b.name }))]} />
          </Field>
        )}
        <div className="flex items-center justify-between gap-3 rounded-xl bg-cx-slate-bg px-4 py-3">
          <div>
            <p className="text-[13px] font-semibold text-cx-nav-ink">Every year</p>
            <p className="text-[12px] text-cx-text-2">Closed on the same date each year.</p>
          </div>
          <Switch aria-label="Repeats every year" checked={yearly} onCheckedChange={setYearly} />
        </div>
      </div>
    </Modal>
  );
}
