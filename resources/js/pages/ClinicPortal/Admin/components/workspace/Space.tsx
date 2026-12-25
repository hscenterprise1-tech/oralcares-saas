import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Armchair, DoorOpen, Layers, Plus, Stethoscope, Trash2 } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Checkbox, Field, Input, Select, Switch } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { EmptyState } from '@/clinic/ui/states';
import { floorLabel } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { keyOf } from '../InfraTabs';
import { Panel, Pill, send, stay, TINTS, Tile, type Colour, type DoctorPlace, type Room, type Workspace } from './kit';

const TYPES: Record<string, { label: string; colour: Colour }> = {
  chair: { label: 'Dental chair', colour: 'teal' },
  consultation: { label: 'Consultation room', colour: 'green' },
  treatment_bed: { label: 'Treatment bed', colour: 'blue' },
  procedure: { label: 'Procedure room', colour: 'rose' },
  xray: { label: 'X-ray room', colour: 'violet' },
  other: { label: 'Other', colour: 'slate' },
};
const typeOf = (type: string) => TYPES[type] ?? { label: type, colour: 'slate' as Colour };

type Draft = { id: number | null; name: string; type: string; floor: string; parent_id: string; is_active: boolean };
const draft = (partial: Partial<Draft> = {}): Draft => ({ id: null, name: '', type: 'consultation', floor: '', parent_id: '', is_active: true, ...partial });
const fromRoom = (r: Room): Draft => draft({ id: r.id, name: r.name, type: r.type, floor: r.floor ?? '', parent_id: r.parent_id ? String(r.parent_id) : '', is_active: r.is_active });

/** Add or change one room or chair, or remove it. */
function RoomDialog({ value, onClose, workspace }: { value: Draft; onClose: () => void; workspace: Workspace }) {
  const { errors, flash } = usePage<{ errors: Record<string, string>; flash?: { error?: string } }>().props;
  const { branch, rooms, floors, links, nesting, floorsOffered } = workspace;
  const [f, setF] = useState(value);
  const [busy, setBusy] = useState(false);
  const [removing, setRemoving] = useState(false);
  const chair = f.type === 'chair';
  const holders = rooms.filter((r) => r.type !== 'chair' && r.id !== f.id);
  const current = rooms.find((r) => r.id === f.id);

  const save = () => {
    const data = {
      branch_id: branch.id,
      name: f.name.trim(),
      key: current?.key ?? `${keyOf(f.name)}-${Date.now().toString(36)}`,
      type: f.type,
      floor: f.floor || null,
      is_active: f.is_active,
      ...(nesting ? { parent_id: chair && f.parent_id ? Number(f.parent_id) : null } : {}),
    };
    send(f.id ? 'put' : 'post', f.id ? `${links.rooms_store}/${f.id}` : links.rooms_store, data, { ...stay(setBusy), onSuccess: onClose });
  };

  if (removing) {
    return (
      <Modal
        open
        onOpenChange={(o) => !o && onClose()}
        size="sm"
        title={`Remove ${current?.name}?`}
        description={`It is removed for good.${current?.doctors.length ? ' Its doctors are left without a room.' : ''}${rooms.some((r) => r.parent_id === f.id) ? ' Chairs inside it stay, outside any room.' : ''} If it has appointments it cannot be removed; switch it off instead.`}
        footer={<><Button onClick={() => setRemoving(false)} disabled={busy}>Keep it</Button><Button tone="primary" loading={busy} onClick={() => router.delete(`${links.rooms_store}/${f.id}`, { ...stay(setBusy), onSuccess: (page) => !(page.props as { flash?: { error?: string } }).flash?.error && onClose() })}>Remove</Button></>}
      >
        {flash?.error && <Notice tone="danger">{flash.error}</Notice>}
      </Modal>
    );
  }

  return (
    <Modal
      open
      onOpenChange={(o) => !o && onClose()}
      size="sm"
      title={f.id ? `Edit ${current?.name}` : chair ? 'Add chair' : 'Add room'}
      footer={
        <>
          {f.id && <Button onClick={() => setRemoving(true)} disabled={busy}><Trash2 className="h-4 w-4" aria-hidden="true" /> Remove</Button>}
          <Button onClick={onClose} disabled={busy}>Cancel</Button>
          <Button tone="primary" loading={busy} disabled={f.name.trim() === ''} onClick={save}>Save</Button>
        </>
      }
    >
      <div className="space-y-4">
        {Object.keys(errors).length > 0 && <Notice tone="danger">{Object.values(errors)[0]}</Notice>}
        <Field label="Name" htmlFor="rm-name" required error={errors.name}><Input id="rm-name" value={f.name} maxLength={255} onChange={(e) => setF({ ...f, name: e.target.value })} placeholder={chair ? 'e.g. Chair 1' : 'e.g. Operatory 1'} /></Field>
        <Field label="Type" htmlFor="rm-type"><Select id="rm-type" value={f.type} onChange={(e) => setF({ ...f, type: e.target.value })} options={Object.entries(TYPES).map(([value, t]) => ({ value, label: t.label }))} /></Field>
        {nesting && chair && holders.length > 0 && (
          <Field label="Inside room" htmlFor="rm-parent" hint="Optional. The chair takes the room's floor." error={errors.parent_id}>
            <Select id="rm-parent" value={f.parent_id} onChange={(e) => setF({ ...f, parent_id: e.target.value })} options={[{ value: '', label: 'Not in a room' }, ...holders.map((r) => ({ value: String(r.id), label: r.name }))]} />
          </Field>
        )}
        {floorsOffered && !(chair && f.parent_id) && (
          <Field label="Floor" htmlFor="rm-floor" hint="Optional." error={errors.floor}>
            <Select id="rm-floor" value={f.floor} onChange={(e) => setF({ ...f, floor: e.target.value })} options={[{ value: '', label: 'No floor' }, ...floors.filter((x) => x.active || x.name === f.floor).map((x) => ({ value: x.name, label: floorLabel(x.name) ?? x.name }))]} />
          </Field>
        )}
        <Checkbox checked={f.is_active} onCheckedChange={(is_active) => setF({ ...f, is_active })} label="In use" description="Switched off, it is not offered for new work." />
      </div>
    </Modal>
  );
}

function ChairTile({ room, where, onClick }: { room: Room; where?: string; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} className="flex h-full w-full min-w-0 items-start gap-2.5 rounded-2xl border border-[#E3EFEC] bg-white p-3 text-left transition hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4]">
      <Tile icon={Armchair} colour={room.is_active ? 'teal' : 'slate'} size="sm" />
      <span className="min-w-0 flex-1">
        <span className="block truncate text-[14px] font-bold text-[#1D1D1F]">{room.name}</span>
        <span className="block truncate text-[12.5px] text-[#55555C]">{room.doctors.join(', ') || 'No doctor'}</span>
        {where && <span className="block truncate text-[12.5px] text-[#55555C]">{where}</span>}
        <span className="mt-1 block"><Pill tone={room.is_active ? 'green' : 'slate'}>{room.is_active ? 'In use' : 'Off'}</Pill></span>
      </span>
    </button>
  );
}

function DoctorPlaceRow({ doctor, workspace }: { doctor: DoctorPlace; workspace: Workspace }) {
  const { branch, rooms, floors, roomsEnabled } = workspace;
  const [floor, setFloor] = useState(doctor.floor ?? '');
  const [roomId, setRoomId] = useState(String(doctor.room_id ?? ''));
  const [busy, setBusy] = useState(false);
  const open = rooms.filter((r) => r.is_active);
  const offerRooms = roomsEnabled && open.length > 0;
  const dirty = floor !== (doctor.floor ?? '') || roomId !== String(doctor.room_id ?? '');
  const save = () =>
    router.put(doctor.url, { branch_id: branch.id, floor: floor || null, ...(offerRooms ? { room_id: roomId ? Number(roomId) : null } : {}) }, stay(setBusy));

  return (
    <li className="grid items-center gap-2.5 py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,11rem)_minmax(0,13rem)_auto]">
      <p className="truncate text-[14px] font-bold text-[#1D1D1F]">{doctor.name}</p>
      <Select aria-label={`Floor for ${doctor.name}`} value={floor} onChange={(e) => setFloor(e.target.value)} options={[{ value: '', label: 'No floor' }, ...floors.filter((f) => f.active || f.name === doctor.floor).map((f) => ({ value: f.name, label: floorLabel(f.name) ?? f.name }))]} />
      {offerRooms ? <Select aria-label={`Room for ${doctor.name}`} value={roomId} onChange={(e) => setRoomId(e.target.value)} options={[{ value: '', label: 'No room' }, ...open.map((r) => ({ value: String(r.id), label: r.name }))]} /> : <span className="hidden sm:block" />}
      <Button size="sm" loading={busy} disabled={!dirty} onClick={save}>Save</Button>
    </li>
  );
}

export function Rooms(workspace: Workspace) {
  const { rooms, floors, floorsOffered, roomsEnabled, floorsEnabled, links, canManageAll, nesting } = workspace;
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [editing, setEditing] = useState<Draft | null>(null);
  const [naming, setNaming] = useState<{ from: string | null; name: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const [dropping, setDropping] = useState<string | null>(null);

  const names = floorsOffered ? floors.filter((f) => f.active).map((f) => f.name) : [];
  const groups: (string | null)[] = [...names, ...(rooms.some((r) => !r.floor || !names.includes(r.floor)) || names.length === 0 ? [null] : [])];
  const inGroup = (floor: string | null) => rooms.filter((r) => (floor === null ? !r.floor || !names.includes(r.floor) : r.floor === floor));
  const switches = (patch: { floors_enabled?: boolean; rooms_enabled?: boolean }) =>
    router.put(links.layout, { floors_enabled: floorsEnabled, rooms_enabled: roomsEnabled, ...patch }, stay(setBusy));
  const dropFloor = () =>
    router.delete(links.floors, { data: { name: dropping! }, ...stay(setBusy), onSuccess: () => { setDropping(null); setNaming(null); } });
  const saveFloor = () => {
    const done = { ...stay(setBusy), onSuccess: () => setNaming(null) };
    if (naming!.from) {
      router.put(links.floors, { from: naming!.from, to: naming!.name.trim() }, done);
    } else {
      router.post(links.floors, { name: naming!.name.trim() }, done);
    }
  };

  return (
    <>
      {errors.floor && !naming && !dropping && <Notice tone="danger">{errors.floor}</Notice>}
      <Panel icon={DoorOpen} colour="amber" title="Layout" note="Floors, rooms and chairs are all optional. Reception is never made to pick one." action={
        <>
          <Button size="sm" onClick={() => setEditing(draft())}><Plus className="h-4 w-4" aria-hidden="true" /> Room</Button>
          <Button size="sm" onClick={() => setEditing(draft({ type: 'chair' }))}><Plus className="h-4 w-4" aria-hidden="true" /> Chair</Button>
          {floorsOffered && <Button size="sm" tone="primary" onClick={() => setNaming({ from: null, name: '' })}><Plus className="h-4 w-4" aria-hidden="true" /> Floor</Button>}
        </>
      }>
        {canManageAll && (
          <div className="grid gap-2.5 sm:grid-cols-2">
            <div className="rounded-2xl bg-[#F5F9F9] px-4 py-3"><Switch checked={floorsEnabled} disabled={busy} onCheckedChange={(floors_enabled) => switches({ floors_enabled })} label="Use floors (all branches)" /></div>
            <div className="rounded-2xl bg-[#F5F9F9] px-4 py-3"><Switch checked={roomsEnabled} disabled={busy} onCheckedChange={(rooms_enabled) => switches({ rooms_enabled })} label="Use rooms in patient flow (all branches)" /></div>
          </div>
        )}
      </Panel>

      {rooms.length === 0 && names.length === 0 && <div className="rounded-[22px] bg-white p-4"><EmptyState title="No rooms or chairs yet" description="That is fine. Booking works without them." /></div>}

      {groups.map((floor, i) => {
        const here = inGroup(floor);
        if (floor === null && here.length === 0) {
          return null;
        }
        const holders = here.filter((r) => r.type !== 'chair');
        const loose = here.filter((r) => r.type === 'chair' && !(nesting && r.parent_id && holders.some((h) => h.id === r.parent_id)));

        return (
          <Panel
            key={floor ?? 'none'}
            icon={Layers}
            colour={(['blue', 'violet', 'teal', 'pink'] as const)[i % 4]}
            title={floor === null ? (names.length ? 'Not on a floor' : 'Rooms and chairs') : (floorLabel(floor) ?? floor)}
            note={`${holders.length} ${holders.length === 1 ? 'room' : 'rooms'} · ${here.length - holders.length} ${here.length - holders.length === 1 ? 'chair' : 'chairs'}`}
            actionClassName="grid w-full grid-cols-2 sm:flex sm:w-auto"
            action={floor ? (
              <>
                <Button size="sm" onClick={() => setNaming({ from: floor, name: floor })}>Edit</Button>
                <Button size="sm" loading={busy} onClick={() => router.put(`${links.floors}/status`, { name: floor, active: false }, stay(setBusy))}>Archive</Button>
                <Button size="sm" onClick={() => setEditing(draft({ floor }))}><Plus className="h-4 w-4" aria-hidden="true" /> Room</Button>
                <Button size="sm" onClick={() => setEditing(draft({ floor, type: 'chair' }))}><Plus className="h-4 w-4" aria-hidden="true" /> Chair</Button>
              </>
            ) : undefined}
          >
            {here.length === 0 ? <p className="text-[13px] text-[#55555C]">Nothing on this floor yet.</p> : (
              <div className="grid gap-2.5 sm:grid-cols-2 2xl:grid-cols-3">
                {holders.map((room) => {
                  const type = typeOf(room.type);
                  const inside = nesting ? here.filter((r) => r.parent_id === room.id) : [];

                  return (
                    <div key={room.id} className={cn('min-w-0 rounded-[18px] p-3', TINTS[type.colour])}>
                      <button type="button" onClick={() => setEditing(fromRoom(room))} className="flex w-full min-w-0 items-center gap-2.5 rounded-xl text-left focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4]">
                        <Tile icon={DoorOpen} colour={type.colour} size="sm" />
                        <span className="min-w-0 flex-1">
                          <span className="block truncate text-[14px] font-bold text-[#1D1D1F]">{room.name}</span>
                          <span className="block truncate text-[12px] text-[#55555C]">{type.label}{room.is_active ? '' : ' · off'}</span>
                        </span>
                      </button>
                      {inside.length > 0 && <div className="mt-2.5 space-y-2">{inside.map((c) => <ChairTile key={c.id} room={c} onClick={() => setEditing(fromRoom(c))} />)}</div>}
                    </div>
                  );
                })}
                {loose.map((c) => <ChairTile key={c.id} room={c} onClick={() => setEditing(fromRoom(c))} />)}
              </div>
            )}
          </Panel>
        );
      })}

      {floorsOffered && floors.some((f) => !f.active) && (
        <Panel icon={Layers} colour="slate" title="Archived floors">
          <ul className="flex flex-wrap gap-2">
            {floors.filter((f) => !f.active).map((f) => (
              <li key={f.name} className="flex gap-1.5">
                <Button size="sm" loading={busy} onClick={() => router.put(`${links.floors}/status`, { name: f.name, active: true }, stay(setBusy))}>Restore {floorLabel(f.name)}</Button>
                <Button size="sm" aria-label={`Delete ${floorLabel(f.name)}`} onClick={() => setDropping(f.name)}><Trash2 className="h-4 w-4" aria-hidden="true" /></Button>
              </li>
            ))}
          </ul>
        </Panel>
      )}

      {workspace.doctorPlaces.length > 0 && (
        <Panel icon={Stethoscope} colour="pink" title="Where doctors sit" note="Optional. Patients are shown the room's floor, or the doctor's floor when there is no room.">
          <ul className="divide-y divide-[#E3EFEC]">
            {workspace.doctorPlaces.map((doctor) => <DoctorPlaceRow key={`${doctor.id}:${doctor.floor}:${doctor.room_id}`} doctor={doctor} workspace={workspace} />)}
          </ul>
        </Panel>
      )}

      {editing && <RoomDialog value={editing} workspace={workspace} onClose={() => setEditing(null)} />}
      {naming && !dropping && (
        <Modal open onOpenChange={(o) => !o && setNaming(null)} size="sm" title={naming.from ? 'Rename floor' : 'Add floor'} description={naming.from ? 'Rooms and doctors on this floor move to the new name.' : undefined} footer={<>{naming.from && <Button onClick={() => setDropping(naming.from)} disabled={busy}><Trash2 className="h-4 w-4" aria-hidden="true" /> Delete</Button>}<Button onClick={() => setNaming(null)} disabled={busy}>Cancel</Button><Button tone="primary" loading={busy} disabled={naming.name.trim() === ''} onClick={saveFloor}>Save</Button></>}>
          <Field label="Floor name" htmlFor="fl-name" error={errors.floor ?? errors.name}><Input id="fl-name" value={naming.name} maxLength={50} onChange={(e) => setNaming({ ...naming, name: e.target.value })} placeholder="e.g. Ground floor" /></Field>
        </Modal>
      )}
      {dropping && (
        <Modal open onOpenChange={(o) => !o && setDropping(null)} size="sm" title={`Delete ${floorLabel(dropping)}?`} description="Only an empty floor can be deleted. Move its rooms, chairs and doctors first, or archive it instead." footer={<><Button onClick={() => setDropping(null)} disabled={busy}>Keep it</Button><Button tone="primary" loading={busy} onClick={dropFloor}>Delete</Button></>}>
          {errors.floor && <Notice tone="danger">{errors.floor}</Notice>}
        </Modal>
      )}
    </>
  );
}

export function Chairs(workspace: Workspace) {
  const { rooms } = workspace;
  const [editing, setEditing] = useState<Draft | null>(null);
  // In the order of the floors, then by name.
  const rank = (room: Room) => workspace.floors.findIndex((f) => f.name === room.floor) + 1 || workspace.floors.length + 1;
  const chairs = rooms.filter((r) => r.type === 'chair').sort((a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name, undefined, { numeric: true }));
  const where = (chair: Room) => [rooms.find((r) => r.id === chair.parent_id)?.name, chair.floor ? floorLabel(chair.floor) : null].filter(Boolean).join(' · ');

  return (
    <Panel icon={Armchair} colour="teal" title="Dental chairs" note={`${chairs.filter((c) => c.is_active).length} in use of ${chairs.length}`} action={<Button size="sm" tone="primary" onClick={() => setEditing(draft({ type: 'chair' }))}><Plus className="h-4 w-4" aria-hidden="true" /> Add chair</Button>}>
      {chairs.length === 0 ? <EmptyState title="No chairs yet" description="Booking works without them." /> : (
        <ul className="grid gap-2.5 sm:grid-cols-2 2xl:grid-cols-3">
          {chairs.map((chair) => (
            <li key={chair.id} className="min-w-0">
              <ChairTile room={chair} where={where(chair) || 'No floor or room'} onClick={() => setEditing(fromRoom(chair))} />
            </li>
          ))}
        </ul>
      )}
      {editing && <RoomDialog value={editing} workspace={workspace} onClose={() => setEditing(null)} />}
    </Panel>
  );
}
