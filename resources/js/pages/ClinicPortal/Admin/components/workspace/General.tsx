import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Armchair, Building2, CalendarOff, Check, Clock, DoorOpen, IdCard, Layers, ListOrdered, MapPin, Pencil, Phone, Plus, ShieldCheck, SlidersHorizontal, Stethoscope, Users } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Checkbox, Field, Input, Switch } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { EmptyState } from '@/clinic/ui/states';
import { humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { keyOf } from '../InfraTabs';
import { Figure, longDate, Panel, Pill, send, stay, TINTS, Tile, type Person, type Workspace } from './kit';

export function Overview({ branch, holidayRows, rooms, queueSettings, open }: Workspace & { open: (section: string) => void }) {
  const steps = [
    { section: 'profile', icon: IdCard, colour: 'teal', title: 'Profile and address', done: Boolean(branch.address_line1 && branch.phone) },
    { section: 'hours', icon: Clock, colour: 'green', title: 'Working hours', done: branch.operating_hours.length > 0 },
    { section: 'team', icon: Stethoscope, colour: 'pink', title: 'Doctors and staff', done: branch.doctors_count > 0 },
    { section: 'rooms', icon: DoorOpen, colour: 'amber', title: 'Rooms and chairs (optional)', done: rooms.length > 0 },
    { section: 'holidays', icon: CalendarOff, colour: 'rose', title: 'Holidays', done: holidayRows.length > 0 },
  ] as const;
  const done = steps.filter((s) => s.done).length;

  return (
    <>
      <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Figure icon={Stethoscope} colour="pink" label="Doctors" value={branch.doctors_count} />
        <Figure icon={Users} colour="blue" label="Staff" value={branch.staff_count} />
        <Figure icon={DoorOpen} colour="violet" label="Rooms" value={branch.rooms_count} />
        <Figure icon={Armchair} colour="amber" label="Chairs" value={branch.chairs_count} />
      </div>
      <div className="grid gap-3.5 xl:grid-cols-[1.2fr_1fr]">
        <Panel icon={ShieldCheck} colour="teal" title="Branch setup" note={`${done} of ${steps.length} done`}>
          <div className="mb-2 h-2.5 rounded-full bg-[#E4EFEC]"><div className="h-2.5 rounded-full bg-gradient-to-r from-[#0F766E] to-[#2DD4BF]" style={{ width: `${(done / steps.length) * 100}%` }} /></div>
          <ul className="divide-y divide-[#E3EFEC]">
            {steps.map((step) => (
              <li key={step.section} className="flex items-center gap-3 py-2.5">
                <Tile icon={step.icon} colour={step.colour} size="sm" />
                <span className="min-w-0 flex-1 text-[14px] font-semibold text-[#1D1D1F]">{step.title}</span>
                <span className="flex w-16 shrink-0 justify-center"><Pill tone={step.done ? 'green' : 'amber'}>{step.done ? 'Done' : 'To do'}</Pill></span>
                <span className="grid w-[84px] shrink-0"><Button size="sm" tone={step.done ? undefined : 'primary'} onClick={() => open(step.section)}>{step.done ? 'View' : 'Set up'}</Button></span>
              </li>
            ))}
          </ul>
        </Panel>
        <div className="flex flex-col gap-3.5">
          <section aria-label="Today" className="rounded-[22px] bg-gradient-to-br from-[#047857] to-[#0891B2] p-5 text-white">
            <p className="flex items-center gap-2 text-[14px] font-bold"><Clock className="h-4 w-4" aria-hidden="true" /> Today</p>
            <p className="mt-2 text-[26px] font-bold tracking-[-0.02em]">{branch.today_hours_label}</p>
            <p className="mt-1 text-[13.5px]">{branch.manager_name ? `Manager: ${branch.manager_name}` : 'No manager set'} · {queueSettings.own ? 'Own queue choices' : 'Clinic queue choices'}</p>
          </section>
          <Panel icon={CalendarOff} colour="rose" title="Upcoming closures" className="flex-1" action={<Button size="sm" onClick={() => open('holidays')}>Open</Button>}>
            {holidayRows.length === 0 ? <p className="text-[13px] text-[#55555C]">No holidays coming up.</p> : (
              <ul className="space-y-2">
                {holidayRows.slice(0, 4).map((h) => (
                  <li key={h.id} className="flex items-center justify-between gap-3 text-[13.5px]"><span className="min-w-0 truncate font-semibold text-[#1D1D1F]">{h.name}</span><span className="shrink-0 text-[#55555C]">{longDate(h.date)}</span></li>
                ))}
              </ul>
            )}
          </Panel>
        </div>
      </div>
    </>
  );
}

function Rows({ rows }: { rows: [string, string | null][] }) {
  return (
    <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
      {rows.map(([label, value]) => (
        <div key={label} className="min-w-0">
          <dt className="text-[12px] font-semibold text-[#55555C]">{label}</dt>
          <dd className="mt-0.5 break-words text-[14.5px] font-semibold text-[#1D1D1F]">{value || '—'}</dd>
        </div>
      ))}
    </dl>
  );
}

export function Profile({ branch, edit }: Workspace & { edit: () => void }) {
  const change = <Button size="sm" tone="primary" onClick={edit}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</Button>;

  return (
    <div className="grid gap-3.5 xl:grid-cols-2">
      <Panel icon={Building2} colour="teal" title="Identity" action={change}>
        <Rows rows={[['Branch name', branch.name], ['Branch code', branch.slug], ['Status', humanize(branch.status)], ['Main branch', branch.is_main ? 'Yes' : 'No'], ['Branch manager', branch.manager_name]]} />
      </Panel>
      <Panel icon={Phone} colour="blue" title="Contact">
        <Rows rows={[['Phone', branch.phone], ['WhatsApp', branch.whatsapp_number], ['Email', branch.email]]} />
      </Panel>
      <Panel icon={MapPin} colour="rose" title="Address">
        <Rows rows={[['Address', [branch.address_line1, branch.address_line2].filter(Boolean).join(', ')], ['City', branch.city], ['State', branch.state], ['PIN code', branch.pincode]]} />
      </Panel>
      <Panel icon={ShieldCheck} colour="violet" title="Registration">
        <Rows rows={[['GSTIN', branch.gstin], ['Clinical establishment no.', branch.clinical_establishment_registration_number]]} />
      </Panel>
    </div>
  );
}

export function Preferences({ branch, edit }: Workspace & { edit: () => void }) {
  return (
    <Panel icon={SlidersHorizontal} colour="slate" title="What patients see" note="Used while this branch is the one in use." action={<Button size="sm" tone="primary" onClick={edit}><Pencil className="h-4 w-4" aria-hidden="true" /> Change</Button>}>
      <div className="flex flex-wrap items-center gap-4">
        {branch.logo_url ? <img src={branch.logo_url} alt="Branch logo" className="h-16 w-16 rounded-[18px] border border-[#E3EFEC] object-contain" /> : <Tile icon={Building2} colour="teal" />}
        <Rows rows={[['Name shown to patients', branch.display_name || 'Clinic name'], ['Logo', branch.logo_url ? 'This branch has its own' : 'Clinic logo']]} />
      </div>
    </Panel>
  );
}

export function Departments({ departments, links, canManageAll }: Workspace) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [name, setName] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const add = () => send('post', links.departments_store, { name: name!.trim(), key: keyOf(name!), is_active: true }, { ...stay(setBusy), onSuccess: () => setName(null) });

  return (
    <Panel
      icon={Layers}
      colour="violet"
      title="Departments"
      note="The list is shared by every branch; the people shown work here."
      action={canManageAll ? <><Link href={links.departments} className="inline-flex min-h-9 items-center px-2 text-[13px] font-semibold text-[#0F766E] hover:underline">Edit list</Link><Button size="sm" tone="primary" onClick={() => setName('')}><Plus className="h-4 w-4" aria-hidden="true" /> Add</Button></> : undefined}
    >
      {departments.length === 0 ? <EmptyState title="No departments yet" description="A small clinic does not need any." /> : (
        <ul className="grid gap-2.5 sm:grid-cols-2">
          {departments.map((d, i) => (
            <li key={d.id} className={cn('min-w-0 rounded-2xl p-3.5', TINTS[(['violet', 'blue', 'teal', 'amber', 'pink', 'green'] as const)[i % 6]])}>
              <p className="flex items-center justify-between gap-2 text-[14px] font-bold text-[#1D1D1F]"><span className="truncate">{d.name}</span>{!d.is_active && <Pill tone="slate">Off</Pill>}</p>
              <p className="mt-1 break-words text-[13px] text-[#55555C]">{d.people.length ? d.people.join(', ') : 'No one from this branch'}</p>
            </li>
          ))}
        </ul>
      )}
      {name !== null && (
        <Modal open onOpenChange={(o) => !o && setName(null)} size="sm" title="Add department" footer={<><Button onClick={() => setName(null)} disabled={busy}>Cancel</Button><Button tone="primary" loading={busy} disabled={name.trim() === ''} onClick={add}>Add</Button></>}>
          <Field label="Department name" htmlFor="dp-name" error={errors.name ?? errors.key}><Input id="dp-name" value={name} maxLength={100} onChange={(e) => setName(e.target.value)} placeholder="e.g. Orthodontics" /></Field>
        </Modal>
      )}
    </Panel>
  );
}

function People({ people }: { people: Person[] }) {
  return (
    <ul className="divide-y divide-[#E3EFEC]">
      {people.map((person, i) => (
        <li key={person.id} className="flex flex-wrap items-center gap-3 py-2.5">
          <span aria-hidden="true" className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-full bg-gradient-to-b text-[13px] font-bold text-white', ['from-[#2F7BEF] to-[#1E4FA8]', 'from-[#7C4DEB] to-[#4C1D95]', 'from-[#0F766E] to-[#115E59]', 'from-[#BE185D] to-[#831843]'][i % 4])}>{person.name.replace(/^Dr\.?\s*/i, '').slice(0, 2).toUpperCase()}</span>
          <div className="min-w-0 flex-1">
            <p className="truncate text-[14px] font-bold text-[#1D1D1F]">{person.name}</p>
            {person.role && <p className="text-[12.5px] text-[#55555C]">{humanize(person.role)}</p>}
          </div>
          {person.is_primary && <Pill tone="violet">Primary branch</Pill>}
          <Pill tone={person.has_login ? 'green' : 'slate'}>{person.has_login ? 'Has a login' : 'No login'}</Pill>
        </li>
      ))}
    </ul>
  );
}

export function Team({ people, links }: Workspace) {
  const manage = links.staff ? <Link href={links.staff} className="inline-flex min-h-9 items-center px-2 text-[13px] font-semibold text-[#0F766E] hover:underline">Change under Staff</Link> : undefined;
  const doctors = people.filter((p) => p.is_doctor);
  const staff = people.filter((p) => !p.is_doctor);

  return (
    <>
      <Panel icon={Stethoscope} colour="pink" title="Doctors" note={`${doctors.length} at this branch`} action={manage}>
        {doctors.length ? <People people={doctors} /> : <p className="text-[13px] text-[#55555C]">No doctors at this branch.</p>}
      </Panel>
      <Panel icon={Users} colour="blue" title="Staff" note={`${staff.length} at this branch`}>
        {staff.length ? <People people={staff} /> : <p className="text-[13px] text-[#55555C]">No staff at this branch.</p>}
      </Panel>
    </>
  );
}

export function Queue({ queueSettings, links }: Workspace) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [own, setOwn] = useState(queueSettings.own);
  const [f, setF] = useState(queueSettings.effective);
  const [busy, setBusy] = useState(false);
  const shown = own ? f : queueSettings.clinic;
  const save = () => router.put(links.queue, { own, priority: f.priority, priorities: f.priorities, queue: f.queue, show_fee: f.show_fee }, stay(setBusy));

  return (
    <Panel icon={ListOrdered} colour="violet" title="Queue at this branch" note="Follow the clinic's choices, or set this branch's own." action={<Button size="sm" tone="primary" loading={busy} onClick={save}><Check className="h-4 w-4" aria-hidden="true" /> Save</Button>}>
      {Object.keys(errors).length > 0 && <Notice tone="danger">{Object.values(errors)[0]}</Notice>}
      <div className="space-y-4">
        <Switch checked={own} onCheckedChange={setOwn} label="This branch has its own choices" description={own ? undefined : 'Following the clinic. Its choices are in Settings.'} />
        <div className="space-y-4 rounded-2xl bg-[#F1EEFF] p-4">
          <Switch checked={shown.queue} disabled={!own} onCheckedChange={(queue) => setF({ ...f, queue })} label="Show queue position to the desk" />
          <Switch checked={shown.show_fee} disabled={!own} onCheckedChange={(show_fee) => setF({ ...f, show_fee })} label="Show the doctor's fee at the desk" />
          <Switch checked={shown.priority} disabled={!own} onCheckedChange={(priority) => setF({ ...f, priority })} label="Let the desk mark a patient's priority" />
          {shown.priority && (
            <div className="flex flex-wrap gap-x-5 gap-y-2 pl-1">
              {queueSettings.priorities.map((p) => (
                <Checkbox
                  key={p.value}
                  label={p.label}
                  checked={shown.priorities.includes(p.value)}
                  disabled={!own || p.value === 'normal'}
                  onCheckedChange={(on) => setF({ ...f, priorities: on ? [...f.priorities, p.value] : f.priorities.filter((v) => v !== p.value) })}
                />
              ))}
            </div>
          )}
        </div>
      </div>
    </Panel>
  );
}
