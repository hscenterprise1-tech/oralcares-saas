import { useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { DoorOpen, Pencil, Plus, Trash2 } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Select, Switch } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { floorLabel, humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { InfraTabs, keyOf, type InfraLinks } from './components/InfraTabs';

interface Room {
  id: number;
  branch_id: number;
  branch_name: string | null;
  name: string;
  key: string;
  type: string;
  floor: string | null;
  is_active: boolean;
}

interface DoctorPlace {
  id: number;
  name: string;
  branch_id: number;
  floor: string | null;
  room_id: number | null;
  url: string;
}

/** `RoomController::index`: the server is the contract. */
interface Props {
  rooms: Room[];
  branches: { id: number; name: string }[];
  links: InfraLinks;
  floorsOffered: boolean;
  roomsEnabled: boolean;
  doctors: DoctorPlace[];
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const TYPES: [string, string][] = [
  ['chair', 'Dental chair'],
  ['consultation', 'Consultation room'],
  ['treatment_bed', 'Treatment bed'],
  ['procedure', 'Procedure room'],
  ['xray', 'X-ray room'],
  ['other', 'Other'],
];

export default function Rooms(props: Props) {
  return (
    <ClinicPortalShell title="Rooms & chairs">
      <RoomsPage {...props} />
    </ClinicPortalShell>
  );
}

/** The chairs, beds and rooms at each branch. Appointments are given a free one automatically. */
function RoomsPage({ rooms, branches, links, floorsOffered, roomsEnabled, doctors }: Props) {
  const [editing, setEditing] = useState<Room | 'new' | null>(null);
  const [removing, setRemoving] = useState<Room | null>(null);
  const [branch, setBranch] = useState('');
  const [busy, setBusy] = useState(false);
  const shown = useMemo(() => rooms.filter((room) => branch === '' || String(room.branch_id) === branch), [rooms, branch]);
  const typeLabel = (type: string) => TYPES.find(([key]) => key === type)?.[1] ?? humanize(type);

  return (
    <div className="w-full pb-12">
      <PageHeader
        icon={DoorOpen}
        title="Rooms & chairs"
        description={`${rooms.filter((r) => r.is_active).length} in use across ${branches.length} ${branches.length === 1 ? 'branch' : 'branches'}`}
        actions={<Button tone="primary" onClick={() => setEditing('new')} disabled={branches.length === 0}><Plus className="h-4 w-4" aria-hidden="true" /> New room or chair</Button>}
      />
      <InfraTabs active="rooms" links={links} />

      {rooms.length > 0 && !roomsEnabled && (
        <p className="mb-4 rounded-xl bg-cx-amber-bg px-4 py-3 text-[13px] text-cx-amber-ink">Rooms are hidden from patient flow. Switch on rooms in Settings to show them and their floors at check-in.</p>
      )}

      {branches.length > 1 && (
        <div className="mb-4 w-full sm:w-64">
          <Select aria-label="Branch" value={branch} onChange={(e) => setBranch(e.target.value)} options={[{ value: '', label: 'All branches' }, ...branches.map((b) => ({ value: String(b.id), label: b.name }))]} />
        </div>
      )}

      {shown.length === 0 ? (
        <EmptyState title="No rooms or chairs yet" description="Add the chairs and rooms you treat patients in, so appointments can be given one." action={<Button tone="primary" onClick={() => setEditing('new')}>New room or chair</Button>} />
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-cx-line/60')}>
          {shown.map((room) => (
            <li key={room.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5">
              <div className="min-w-0 flex-1 basis-48">
                <p className={cn('truncate text-[14px] font-semibold', room.is_active ? 'text-cx-nav-ink' : 'text-cx-text-3')}>{room.name}</p>
                <p className="text-[12px] text-cx-text-3">{typeLabel(room.type)}{room.floor ? ` · ${floorLabel(room.floor)}` : ''}{branches.length > 1 && room.branch_name ? ` · ${room.branch_name}` : ''}{room.is_active ? '' : ' · switched off'}</p>
              </div>
              <div className="flex items-center gap-1">
                <button type="button" aria-label={`Edit ${room.name}`} onClick={() => setEditing(room)} className="grid h-9 w-9 place-items-center rounded-lg text-cx-text-2 hover:bg-cx-slate-bg hover:text-cx-nav-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#4F46E5]/35">
                  <Pencil className="h-4 w-4" aria-hidden="true" />
                </button>
                <button type="button" aria-label={`Delete ${room.name}`} onClick={() => setRemoving(room)} className="grid h-9 w-9 place-items-center rounded-lg text-cx-text-2 hover:bg-cx-rose-bg hover:text-cx-rose-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#4F46E5]/35">
                  <Trash2 className="h-4 w-4" aria-hidden="true" />
                </button>
              </div>
            </li>
          ))}
        </ul>
      )}

      {floorsOffered && doctors.length > 0 && <DoctorPlaces doctors={doctors.filter((d) => branch === '' || String(d.branch_id) === branch)} rooms={rooms} branches={branches} />}

      {editing && <RoomDialog floorsOffered={floorsOffered} room={editing === 'new' ? null : editing} branches={branches} base={links.rooms} defaultBranch={branch} onClose={() => setEditing(null)} />}
      {removing && (
        <Modal
          open
          onOpenChange={(open) => !open && setRemoving(null)}
          size="sm"
          title={`Delete ${removing.name}?`}
          description="Switch it off instead if you only want to stop using it for now."
          footer={
            <>
              <Button onClick={() => setRemoving(null)} disabled={busy}>Cancel</Button>
              <Button tone="danger" loading={busy} onClick={() => router.delete(`${links.rooms}/${removing.id}`, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setRemoving(null); } })}>Delete</Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">This cannot be undone.</p>
        </Modal>
      )}
    </div>
  );
}

/** Where each doctor sits. Optional: a floor alone is enough for a clinic without rooms. */
function DoctorPlaces({ doctors, rooms, branches }: { doctors: DoctorPlace[]; rooms: Room[]; branches: Props['branches'] }) {
  const floors = [...new Set([...rooms.map((r) => r.floor), ...doctors.map((d) => d.floor)].filter(Boolean) as string[])].sort();

  return (
    <section aria-labelledby="doctor-places" className="mt-6">
      <h2 id="doctor-places" className="text-[15px] font-semibold text-cx-nav-ink">Where doctors sit</h2>
      <p className="mb-3 text-[12.5px] text-cx-text-3">Optional. Patients are shown the room's floor, or the doctor's floor when there is no room.</p>
      <datalist id="floor-names">{floors.map((name) => <option key={name} value={name} />)}</datalist>
      <ul className={cn(SURFACE, 'divide-y divide-cx-line/60')}>
        {doctors.map((doctor) => (
          <DoctorPlaceRow key={`${doctor.id}:${doctor.branch_id}:${doctor.floor}:${doctor.room_id}`} doctor={doctor} rooms={rooms.filter((r) => r.is_active && r.branch_id === doctor.branch_id)} branch={branches.length > 1 ? branches.find((b) => b.id === doctor.branch_id)?.name : undefined} />
        ))}
      </ul>
    </section>
  );
}

function DoctorPlaceRow({ doctor, rooms, branch }: { doctor: DoctorPlace; rooms: Room[]; branch?: string }) {
  const [floor, setFloor] = useState(doctor.floor ?? '');
  const [roomId, setRoomId] = useState(String(doctor.room_id ?? ''));
  const [busy, setBusy] = useState(false);
  const dirty = floor.trim() !== (doctor.floor ?? '') || roomId !== String(doctor.room_id ?? '');
  const id = `${doctor.id}-${doctor.branch_id}`;

  const save = () =>
    router.put(doctor.url, { branch_id: doctor.branch_id, floor: floor.trim() || null, ...(rooms.length ? { room_id: roomId ? Number(roomId) : null } : {}) }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

  return (
    <li className="flex flex-wrap items-center gap-3 px-5 py-3">
      <p className="min-w-0 flex-1 basis-40 truncate text-[14px] font-semibold text-cx-nav-ink">
        {doctor.name}
        {branch && <span className="ml-2 text-[12px] font-medium text-cx-text-3">{branch}</span>}
      </p>
      <div className="w-full sm:w-44">
        <Input id={`floor-${id}`} aria-label={`Floor for ${doctor.name}`} list="floor-names" value={floor} maxLength={50} onChange={(e) => setFloor(e.target.value)} placeholder="Floor (optional)" />
      </div>
      {rooms.length > 0 && (
        <div className="w-full sm:w-48">
          <Select aria-label={`Room for ${doctor.name}`} value={roomId} onChange={(e) => setRoomId(e.target.value)} options={[{ value: '', label: 'No room' }, ...rooms.map((r) => ({ value: String(r.id), label: r.floor ? `${r.name} · ${floorLabel(r.floor)}` : r.name }))]} />
        </div>
      )}
      <Button loading={busy} disabled={!dirty} onClick={save}>Save</Button>
    </li>
  );
}

function RoomDialog({ floorsOffered, room, branches, base, defaultBranch, onClose }: { floorsOffered: boolean; room: Room | null; branches: Props['branches']; base: string; defaultBranch: string; onClose: () => void }) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [name, setName] = useState(room?.name ?? '');
  const [key, setKey] = useState(room?.key ?? '');
  const [type, setType] = useState(room?.type ?? 'chair');
  const [floor, setFloor] = useState(room?.floor ?? '');
  const [branchId, setBranchId] = useState(String(room?.branch_id ?? (defaultBranch || branches[0]?.id || '')));
  const [active, setActive] = useState(room?.is_active ?? true);
  const [busy, setBusy] = useState(false);
  const types = TYPES.some(([k]) => k === type) ? TYPES : [...TYPES, [type, humanize(type)] as [string, string]];

  const submit = () => {
    const data = { branch_id: Number(branchId), name: name.trim(), key: key.trim() || keyOf(name), type, floor: floor.trim() || null, is_active: active };
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose };
    if (room) router.put(`${base}/${room.id}`, data, options);
    else router.post(base, data, options);
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="sm"
      title={room ? 'Edit room or chair' : 'New room or chair'}
      footer={
        <>
          <Button onClick={onClose} disabled={busy}>Cancel</Button>
          <Button tone="primary" loading={busy} disabled={name.trim() === '' || branchId === ''} onClick={submit}>{room ? 'Save changes' : 'Add'}</Button>
        </>
      }
    >
      <div className="space-y-4">
        <Field label="Name" htmlFor="rm-name" required error={errors.name}><Input id="rm-name" value={name} maxLength={255} onChange={(e) => setName(e.target.value)} placeholder="e.g. Chair 1" /></Field>
        <Field label="Kind" htmlFor="rm-type" error={errors.type}><Select id="rm-type" value={type} onChange={(e) => setType(e.target.value)} options={types.map(([value, label]) => ({ value, label }))} /></Field>
        {floorsOffered && (
          <Field label="Floor" htmlFor="rm-floor" error={errors.floor} hint="Optional, e.g. Ground floor or 2."><Input id="rm-floor" value={floor} maxLength={50} onChange={(e) => setFloor(e.target.value)} /></Field>
        )}
        {branches.length > 1 && (
          <Field label="Branch" htmlFor="rm-branch" error={errors.branch_id}><Select id="rm-branch" value={branchId} onChange={(e) => setBranchId(e.target.value)} options={branches.map((b) => ({ value: String(b.id), label: b.name }))} /></Field>
        )}
        <Field label="Short key" htmlFor="rm-key" error={errors.key} hint="Unique at the branch. Leave empty to make one from the name."><Input id="rm-key" value={key} maxLength={50} onChange={(e) => setKey(e.target.value)} /></Field>
        <Switch checked={active} onCheckedChange={setActive} label="In use" />
      </div>
    </Modal>
  );
}
