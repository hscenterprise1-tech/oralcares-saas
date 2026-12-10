import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Search, SlidersHorizontal, Users } from 'lucide-react';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Checkbox, Input, Select } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { cn } from '@/lib/utils';

interface Person {
  id: number;
  name: string | null;
  email: string | null;
  standard_roles: string[];
  custom_role_ids: number[];
  overrides: Record<string, boolean>;
}

/** `CustomAccessController::people`: the server is the contract. */
interface Props {
  people: Person[];
  custom_roles: { id: number; name: string }[];
  areas: { key: string; label: string; items: { permission: string; label: string; description: string }[] }[];
  links: { base: string; roles: string };
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';

export default function AccessPeople(props: Props) {
  return (
    <ClinicPortalShell title="People's access">
      <AccessPage {...props} />
    </ClinicPortalShell>
  );
}

/** Who holds which roles, and what the owner has allowed or denied one person on top of them. */
function AccessPage({ people, custom_roles, areas, links }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const stepUp = useOwnerModeStepUp();
  const [tuning, setTuning] = useState<number | null>(null);
  const tuned = people.find((p) => p.id === tuning) ?? null;

  const setRoles = (person: Person, roleId: number, on: boolean) =>
    stepUp.submit({
      method: 'put',
      url: `${links.base}/${person.id}/roles`,
      data: { roles: on ? [...person.custom_role_ids, roleId] : person.custom_role_ids.filter((id) => id !== roleId) },
    });

  return (
    <div className="w-full pb-12">
      <Link href={links.roles} className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-cx-text-2 hover:text-cx-nav-ink">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Roles & permissions
      </Link>
      <PageHeader icon={Users} title="People's access" description="Give a person one or more of your roles, or allow or deny a single permission for them." />
      <Notice tone="info" className="mb-4">
        A person's standard roles are set when you edit them in Staff. Roles you made add to those. A choice for one person wins over every role, and may ask for your password.
      </Notice>
      {errors.access && <Notice tone="danger" className="mb-4">{errors.access}</Notice>}

      {people.length === 0 ? (
        <EmptyState title="No one else signs in yet" description="Invite staff from Staff, then come back to shape what each person may do." />
      ) : (
        <ul className="space-y-3">
          {people.map((person) => {
            const choices = Object.keys(person.overrides).length;

            return (
              <li key={person.id} className={cn(SURFACE, 'p-4')}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="truncate text-[14px] font-semibold text-cx-nav-ink">{person.name ?? 'Unnamed'}</p>
                    {person.email && <p className="truncate text-[12.5px] text-cx-text-3">{person.email}</p>}
                    <p className="mt-1 flex flex-wrap gap-1.5">
                      {person.standard_roles.length === 0 ? (
                        <span className="text-[12px] text-cx-text-3">No standard role</span>
                      ) : (
                        person.standard_roles.map((role) => (
                          <span key={role} className="rounded-full bg-cx-slate-bg px-2 py-0.5 text-[11.5px] font-semibold text-cx-slate-ink">{role}</span>
                        ))
                      )}
                    </p>
                  </div>
                  <Button size="sm" icon={SlidersHorizontal} onClick={() => setTuning(person.id)}>
                    {choices > 0 ? `Own choices (${choices})` : 'Own choices'}
                  </Button>
                </div>
                {custom_roles.length > 0 ? (
                  <div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    {custom_roles.map((role) => (
                      <Checkbox
                        key={role.id}
                        id={`p${person.id}-r${role.id}`}
                        label={role.name}
                        checked={person.custom_role_ids.includes(role.id)}
                        disabled={stepUp.busy}
                        onCheckedChange={(on) => setRoles(person, role.id, on)}
                      />
                    ))}
                  </div>
                ) : (
                  <p className="mt-3 text-[12.5px] text-cx-text-3">You have not made a role yet. Make one from Roles & permissions.</p>
                )}
              </li>
            );
          })}
        </ul>
      )}

      {tuned && <ChoicesDialog person={tuned} areas={areas} base={links.base} onClose={() => setTuning(null)} />}
      {stepUp.dialog}
    </div>
  );
}

/** One person's own allow/deny choices. Each change is saved when made. */
function ChoicesDialog({ person, areas, base, onClose }: { person: Person; areas: Props['areas']; base: string; onClose: () => void }) {
  const stepUp = useOwnerModeStepUp();
  const [search, setSearch] = useState('');
  const shown = useMemo(
    () =>
      areas
        .map((area) => ({ ...area, items: area.items.filter((i) => search.trim() === '' || `${i.label} ${i.description}`.toLowerCase().includes(search.trim().toLowerCase())) }))
        .filter((area) => area.items.length > 0),
    [areas, search],
  );
  const valueOf = (permission: string) => (permission in person.overrides ? (person.overrides[permission] ? 'allow' : 'deny') : 'follow');

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="lg"
      title={`${person.name ?? 'This person'} · own choices`}
      description="Follow their roles, or allow or deny one thing for this person only."
      footer={<Button onClick={onClose} disabled={stepUp.busy}>Done</Button>}
    >
      <div className="relative mb-4 max-w-sm">
        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-cx-text-3" aria-hidden="true" />
        <Input aria-label="Search permissions" placeholder="Search what a person may do" value={search} onChange={(e) => setSearch(e.target.value)} className="pl-9" />
      </div>
      <div className="max-h-[55vh] space-y-5 overflow-y-auto pr-1">
        {shown.map((area) => (
          <section key={area.key}>
            <h3 className="mb-2 text-[12px] font-bold uppercase tracking-[0.06em] text-cx-nav-teal-strong">{area.label}</h3>
            <ul className="divide-y divide-cx-line/60">
              {area.items.map((item) => (
                <li key={item.permission} className="flex flex-wrap items-center justify-between gap-3 py-2.5">
                  <div className="min-w-[200px] flex-1">
                    <p className="text-[13px] font-semibold text-cx-nav-ink">{item.label}</p>
                    <p className="text-[12px] text-cx-text-3">{item.description}</p>
                  </div>
                  <Select
                    aria-label={`${item.label} for ${person.name ?? 'this person'}`}
                    className="w-40"
                    value={valueOf(item.permission)}
                    disabled={stepUp.busy}
                    onChange={(e) =>
                      stepUp.submit({
                        method: 'put',
                        url: `${base}/${person.id}/permissions`,
                        data: { permission: item.permission, granted: e.target.value === 'follow' ? null : e.target.value === 'allow' },
                      })
                    }
                    options={[
                      { value: 'follow', label: 'Follow roles' },
                      { value: 'allow', label: 'Always allow' },
                      { value: 'deny', label: 'Always deny' },
                    ]}
                  />
                </li>
              ))}
            </ul>
          </section>
        ))}
      </div>
      {stepUp.dialog}
    </Modal>
  );
}
