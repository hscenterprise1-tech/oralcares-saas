import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { History, Lock, Plus, RotateCcw, Search, ShieldCheck, Trash2, Users } from 'lucide-react';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Select, Switch } from '@/clinic/ui/controls';
import { useDentalLook } from '@/clinic/ui/dental';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { toast } from '@/clinic/ui/Toast';
import { cn } from '@/lib/utils';

interface Cell {
  granted: boolean;
  default: boolean;
  changed: boolean;
}

interface Item {
  permission: string;
  label: string;
  description: string;
  sensitive: boolean;
  locked: boolean;
  roles: Record<string, Cell>;
}

/** `RolePermissionController::index`: the server is the contract. */
interface Props {
  roles: { name: string; changes: number; seat: 'doctor' | 'staff' }[];
  areas: { key: string; label: string; items: Item[] }[];
  custom_roles: { id: number; name: string; template: string | null; holders: number; permissions: string[] }[];
  templates: { template: string; description: string; permissions: string[] }[];
  links: { base: string; custom: string; people: string; history: string; preview: string };
}

/** A switch the owner flipped, waiting while they see who it touches. */
interface PendingChange {
  title: string;
  url: string;
  data: { permission: string; granted: boolean };
  affected: string[];
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';

export default function Roles(props: Props) {
  return (
    <ClinicPortalShell title="Roles & permissions">
      <RolesPage {...props} />
    </ClinicPortalShell>
  );
}

/** What each role may do at this clinic. The owner decides; the standard is the starting point, and every change is recorded. */
function RolesPage({ roles, areas, custom_roles, templates, links }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const stepUp = useOwnerModeStepUp();
  const [search, setSearch] = useState('');
  const dental = useDentalLook();
  const [picked, setPicked] = useState('Doctor');
  const [resetting, setResetting] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  const [deleting, setDeleting] = useState<Props['custom_roles'][number] | null>(null);
  const [draft, setDraft] = useState({ name: '', template: '' });
  const url = (role: string, tail: string) => `${links.base}/${encodeURIComponent(role)}/${tail}`;
  const totalChanges = roles.reduce((n, r) => n + r.changes, 0);

  const shown = useMemo(
    () =>
      areas
        .map((area) => ({ ...area, items: area.items.filter((i) => search.trim() === '' || `${i.label} ${i.description}`.toLowerCase().includes(search.trim().toLowerCase())) }))
        .filter((area) => area.items.length > 0),
    [areas, search],
  );

  const [pending, setPending] = useState<PendingChange | null>(null);
  const [checking, setChecking] = useState(false);

  /** Ask who would notice first. Nobody: save at once. Somebody: show their names and wait for a yes. */
  const change = async (who: Record<string, string>, roleName: string, saveUrl: string, item: Item, granted: boolean) => {
    const data = { permission: item.permission, granted };
    setChecking(true);
    try {
      const response = await fetch(`${links.preview}?${new URLSearchParams({ ...who, permission: item.permission, granted: granted ? '1' : '0' })}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (!response.ok) {
        throw new Error(String(response.status));
      }
      const { affected } = (await response.json()) as { affected: string[] };
      if (affected.length === 0) {
        stepUp.submit({ method: 'put', url: saveUrl, data });
      } else {
        setPending({ title: `${granted ? 'Give' : 'Take away'} "${item.label}" ${granted ? 'to' : 'from'} ${roleName}?`, url: saveUrl, data, affected });
      }
    } catch {
      toast.error('Could not check who this affects', 'Nothing was changed. Reload the page and try again.');
    } finally {
      setChecking(false);
    }
  };

  const toggle = (role: string, item: Item, granted: boolean) => change({ role }, role, url(role, 'permissions'), item, granted);
  const toggleCustom = (role: Props['custom_roles'][number], item: Item, granted: boolean) =>
    change({ custom_role: String(role.id) }, role.name, `${links.base}/custom/${role.id}/permissions`, item, granted);
  const busy = stepUp.busy || checking;
  const columnCount = roles.length + custom_roles.length + 1;
  const chosenTemplate = templates.find((t) => t.template === draft.template);

  // One role at a time: the standard roles, then the clinic's own.
  const people = [
    ...roles.map((role) => ({ key: role.name, name: role.name, note: role.changes > 0 ? `${role.changes} changed by you` : role.seat === 'doctor' ? 'Doctor seat' : 'Staff seat', standard: role, custom: null })),
    ...custom_roles.map((role) => ({ key: `custom-${role.id}`, name: role.name, note: `Your role · ${role.holders} ${role.holders === 1 ? 'person' : 'people'}`, standard: null, custom: role })),
  ];
  const current = people.find((p) => p.key === picked) ?? people[0];
  const granted = (item: Item) => (current.custom ? current.custom.permissions.includes(item.permission) : item.roles[current.name].granted);

  return (
    <div className="w-full pb-12">
      <PageHeader
        icon={ShieldCheck}
        title="Roles & permissions"
        actions={
          <>
            <Link href={links.history} className="inline-flex h-10 items-center gap-2 rounded-xl px-4 text-[13.5px] font-semibold text-cx-text-2 hover:text-cx-nav-ink">
              <History className="h-4 w-4" aria-hidden="true" /> History
            </Link>
            <Link href={links.people}className="inline-flex h-10 items-center gap-2 rounded-xl px-4 text-[13.5px] font-semibold text-cx-text-2 hover:text-cx-nav-ink">
              <Users className="h-4 w-4" aria-hidden="true" /> People's access
            </Link>
            <Button tone="primary" icon={Plus} onClick={() => setCreating(true)}>New role</Button>
          </>
        }
        description={totalChanges > 0 ? `${totalChanges} ${totalChanges === 1 ? 'change' : 'changes'} from the standard roles at this clinic` : 'Every role follows the standard'}
      />
      <Notice tone="info" className="mb-4">
        You always have every permission as the owner. A change here applies to this clinic only, is recorded, and takes effect the next time the person opens a page. Giving
        or taking away a permission may ask for your password.
      </Notice>
      {errors.permission && <Notice tone="danger" className="mb-4">{errors.permission}</Notice>}
      {errors.access && <Notice tone="danger" className="mb-4">{errors.access}</Notice>}

      <div className={cn(SURFACE, 'mb-4 p-4')}>
        <div className="relative max-w-sm">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-cx-text-3" aria-hidden="true" />
          <Input aria-label="Search permissions" placeholder="Search what a role may do" value={search} onChange={(e) => setSearch(e.target.value)} className="pl-9" />
        </div>
      </div>

      {dental && current ? (
        <div className="grid items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)]">
          <nav aria-label="Choose a role" className="flex gap-2 overflow-x-auto pb-1 lg:sticky lg:top-24 lg:flex-col lg:overflow-visible lg:pb-0">
            {people.map((person) => {
              const on = person.key === current.key;

              return (
                <button key={person.key} type="button" aria-pressed={on} onClick={() => setPicked(person.key)} className={cn('apple-card flex min-h-14 shrink-0 items-center gap-3 rounded-[18px] px-3 py-2 text-left lg:w-full', on && 'apple-card-on')}>
                  <span aria-hidden="true" className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-[13px] text-[14px] font-bold', on ? 'bg-[#0F766E] text-white' : 'bg-[#E6F4F2] text-[#0F766E]')}>
                    {person.name.slice(0, 1)}
                  </span>
                  <span className="min-w-0">
                    <span className="block whitespace-nowrap text-[14px] font-bold tracking-[-0.01em] text-[#1D1D1F]">{person.name}</span>
                    <span className="block whitespace-nowrap text-[12px] text-[#6E6E73]">{person.note}</span>
                  </span>
                </button>
              );
            })}
          </nav>

          <div className="min-w-0 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2 px-1">
              <h2 className="text-[20px] font-bold tracking-[-0.03em] text-[#063f3b]">What {current.name} can do</h2>
              {current.standard && current.standard.changes > 0 && (
                <Button size="sm" icon={RotateCcw} onClick={() => setResetting(current.name)}>Reset to standard</Button>
              )}
              {current.custom && (
                <Button size="sm" tone="danger" icon={Trash2} onClick={() => setDeleting(current.custom)}>Delete role</Button>
              )}
            </div>
            {shown.map((area) => (
              <section key={area.key} aria-label={area.label} className="apple-card rounded-[22px] px-4 py-1 sm:px-5">
                <h3 className="flex items-baseline justify-between gap-2 border-b border-[#E5E5EA] py-3 text-[15px] font-bold tracking-[-0.01em] text-[#1D1D1F]">
                  {area.label}
                  <span className="text-[12px] font-semibold text-[#6E6E73]">{area.items.filter(granted).length} of {area.items.length} on</span>
                </h3>
                <ul className="divide-y divide-[#F0F0F3]">
                  {area.items.map((item) => {
                    const cell = current.custom ? null : item.roles[current.name];

                    return (
                      <li key={item.permission} className="flex items-center justify-between gap-4 py-3">
                        <div className="min-w-0">
                          <p className="flex flex-wrap items-center gap-2 text-[14px] font-semibold text-[#1D1D1F]">
                            {item.label}
                            {item.sensitive && <span className="rounded-full bg-cx-amber-bg px-2 py-0.5 text-[10.5px] font-semibold text-cx-amber-ink">Sensitive</span>}
                            {item.locked && <span className="inline-flex items-center gap-1 rounded-full bg-cx-slate-bg px-2 py-0.5 text-[10.5px] font-semibold text-cx-slate-ink"><Lock className="h-3 w-3" aria-hidden="true" /> Owner only</span>}
                          </p>
                          <p className="mt-0.5 text-[12.5px] leading-snug text-[#6E6E73]">{item.description}</p>
                          {cell?.changed && <p className="mt-0.5 text-[12px] font-semibold text-[#B54708]">Changed by you. Standard: {cell.default ? 'on' : 'off'}</p>}
                        </div>
                        <span className="shrink-0">
                          <Switch
                            aria-label={`${item.label} for ${current.name}`}
                            checked={granted(item)}
                            disabled={item.locked || busy}
                            onCheckedChange={(on) => (current.custom ? toggleCustom(current.custom, item, on) : toggle(current.name, item, on))}
                          />
                        </span>
                      </li>
                    );
                  })}
                </ul>
              </section>
            ))}
            {shown.length === 0 && <p className="apple-card rounded-[22px] px-5 py-8 text-center text-[13px] text-cx-text-2">Nothing matches your search.</p>}
          </div>
        </div>
      ) : (
      <div className={cn(SURFACE, 'max-h-[calc(100vh-9rem)] overflow-auto')}>
        <table className="w-full min-w-[820px] text-left text-[13px]">
          <caption className="sr-only">What each role may do</caption>
          <thead>
            <tr className="border-b border-cx-line/70 align-bottom">
              <th scope="col" className="sticky left-0 top-0 z-30 bg-white px-5 py-3 text-[11.5px] font-semibold uppercase tracking-[0.05em] text-cx-text-3">Permission</th>
              {roles.map((role) => (
                <th key={role.name} scope="col" className="sticky top-0 z-20 bg-white px-3 py-3 text-center">
                  <p className="text-[13px] font-semibold normal-case tracking-normal text-cx-nav-ink">{role.name}</p>
                  <p className="text-[11px] font-normal normal-case tracking-normal text-cx-text-3">{role.seat === 'doctor' ? 'Doctor seat' : 'Staff seat'}</p>
                  {role.changes > 0 && (
                    <button type="button" onClick={() => setResetting(role.name)} className="mt-1 inline-flex items-center gap-1 text-[11.5px] font-semibold normal-case tracking-normal text-[#0B7A75] hover:underline">
                      <RotateCcw className="h-3 w-3" aria-hidden="true" /> Reset ({role.changes})
                    </button>
                  )}
                </th>
              ))}
              {custom_roles.map((role) => (
                <th key={`custom-${role.id}`} scope="col" className="sticky top-0 z-20 bg-white px-3 py-3 text-center">
                  <p className="text-[13px] font-semibold normal-case tracking-normal text-cx-nav-ink">{role.name}</p>
                  <p className="text-[11px] font-normal normal-case tracking-normal text-cx-text-3">Your role · {role.holders} {role.holders === 1 ? 'person' : 'people'}</p>
                  <button type="button" onClick={() => setDeleting(role)} className="mt-1 inline-flex items-center gap-1 text-[11.5px] font-semibold normal-case tracking-normal text-[#B42318] hover:underline">
                    <Trash2 className="h-3 w-3" aria-hidden="true" /> Delete
                  </button>
                </th>
              ))}
            </tr>
          </thead>
          {shown.map((area) => (
            <tbody key={area.key} className="divide-y divide-cx-line/60">
              <tr className="bg-cx-slate-bg/60">
                <th colSpan={columnCount} scope="colgroup" className="sticky left-0 px-5 py-2 text-[12px] font-bold uppercase tracking-[0.06em] text-cx-nav-teal-strong">{area.label}</th>
              </tr>
              {area.items.map((item) => (
                <tr key={item.permission}>
                  <th scope="row" className="sticky left-0 z-10 min-w-[260px] bg-white px-5 py-3 align-top font-normal">
                    <p className="flex flex-wrap items-center gap-2 font-semibold text-cx-nav-ink">
                      {item.label}
                      {item.sensitive && <span className="rounded-full bg-cx-amber-bg px-2 py-0.5 text-[10.5px] font-semibold text-cx-amber-ink">Sensitive</span>}
                      {item.locked && <span className="inline-flex items-center gap-1 rounded-full bg-cx-slate-bg px-2 py-0.5 text-[10.5px] font-semibold text-cx-slate-ink"><Lock className="h-3 w-3" aria-hidden="true" /> Owner only</span>}
                    </p>
                    <p className="text-[12px] text-cx-text-3">{item.description}</p>
                  </th>
                  {roles.map((role) => {
                    const cell = item.roles[role.name];

                    return (
                      <td key={role.name} className="px-3 py-3 text-center align-top">
                        <div className="flex flex-col items-center gap-1">
                          <Switch
                            aria-label={`${item.label} for ${role.name}`}
                            checked={cell.granted}
                            disabled={item.locked || busy}
                            onCheckedChange={(on) => toggle(role.name, item, on)}
                          />
                          {cell.changed && <span className="text-[10.5px] font-semibold text-[#B54708]">Standard: {cell.default ? 'on' : 'off'}</span>}
                        </div>
                      </td>
                    );
                  })}
                  {custom_roles.map((role) => (
                    <td key={`custom-${role.id}`} className="px-3 py-3 text-center align-top">
                      <Switch
                        aria-label={`${item.label} for ${role.name}`}
                        checked={role.permissions.includes(item.permission)}
                        disabled={item.locked || busy}
                        onCheckedChange={(on) => toggleCustom(role, item, on)}
                      />
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          ))}
        </table>
        {shown.length === 0 && <p className="px-5 py-8 text-center text-[13px] text-cx-text-2">Nothing matches your search.</p>}
      </div>
      )}

      {resetting && (
        <Modal
          open
          onOpenChange={(open) => !open && setResetting(null)}
          size="sm"
          title={`Put ${resetting} back to the standard?`}
          description="Every change you made to this role at your clinic is undone."
          footer={
            <>
              <Button onClick={() => setResetting(null)} disabled={stepUp.busy}>Cancel</Button>
              <Button tone="danger" disabled={stepUp.busy} onClick={() => stepUp.submit({ method: 'post', url: url(resetting, 'reset'), onSuccess: () => setResetting(null) })}>Reset</Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">People with this role may lose permissions you gave them, or regain ones you took away.</p>
        </Modal>
      )}
      {creating && (
        <Modal
          open
          onOpenChange={(open) => !open && setCreating(false)}
          size="sm"
          title="New role"
          description="Start from a template, then switch permissions on or off. Give the role to people from People's access."
          footer={
            <>
              <Button onClick={() => setCreating(false)} disabled={stepUp.busy}>Cancel</Button>
              <Button tone="primary" disabled={stepUp.busy || draft.name.trim() === ''} onClick={() => stepUp.submit({ method: 'post', url: links.custom, data: { name: draft.name.trim(), template: draft.template || null }, onSuccess: () => { setCreating(false); setDraft({ name: '', template: '' }); } })}>Create role</Button>
            </>
          }
        >
          <div className="space-y-4">
            <Field label="Role name" htmlFor="role-name" error={errors.name}><Input id="role-name" value={draft.name} maxLength={60} placeholder="e.g. Front desk nurse" onChange={(e) => setDraft({ ...draft, name: e.target.value })} /></Field>
            <Field label="Start from" htmlFor="role-template" hint={chosenTemplate?.description ?? 'An empty role with no permissions.'}>
              <Select id="role-template" value={draft.template} onChange={(e) => setDraft({ ...draft, template: e.target.value })} options={[{ value: '', label: 'Empty role' }, ...templates.map((t) => ({ value: t.template, label: t.template }))]} />
            </Field>
          </div>
        </Modal>
      )}
      {deleting && (
        <Modal
          open
          onOpenChange={(open) => !open && setDeleting(null)}
          size="sm"
          title={`Delete ${deleting.name}?`}
          description={deleting.holders > 0 ? `${deleting.holders} ${deleting.holders === 1 ? 'person holds' : 'people hold'} this role and will lose what it gives them.` : 'Nobody holds this role.'}
          footer={
            <>
              <Button onClick={() => setDeleting(null)} disabled={stepUp.busy}>Cancel</Button>
              <Button tone="danger" disabled={stepUp.busy} onClick={() => stepUp.submit({ method: 'delete', url: `${links.base}/custom/${deleting.id}`, onSuccess: () => setDeleting(null) })}>Delete role</Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">This cannot be undone. You can make the role again, but you will have to give it to people again.</p>
        </Modal>
      )}
      {pending && (
        <Modal
          open
          onOpenChange={(open) => !open && setPending(null)}
          size="sm"
          title={pending.title}
          description={`${pending.affected.length} ${pending.affected.length === 1 ? 'person' : 'people'} will notice this from their next page.`}
          footer={
            <>
              <Button onClick={() => setPending(null)} disabled={stepUp.busy}>Cancel</Button>
              <Button tone="primary" disabled={stepUp.busy} onClick={() => stepUp.submit({ method: 'put', url: pending.url, data: pending.data, onSuccess: () => setPending(null), onError: () => setPending(null) })}>
                {pending.data.granted ? 'Give it' : 'Take it away'}
              </Button>
            </>
          }
        >
          <ul className="max-h-[40vh] space-y-1 overflow-y-auto text-[13px] font-semibold text-cx-nav-ink">
            {pending.affected.map((name, index) => (
              <li key={`${name}-${index}`}>{name}</li>
            ))}
          </ul>
        </Modal>
      )}
      {stepUp.dialog}
    </div>
  );
}
