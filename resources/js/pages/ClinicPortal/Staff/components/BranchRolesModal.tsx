import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/clinic/ui/Button';
import { Checkbox } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { humanize } from '@/clinic/ui/visuals';

export interface BranchRolesPayload {
  branches: { id: number; name: string; roles: string[]; editable: boolean }[];
  roles: string[];
  blocked: string | null;
}

/**
 * Roles are held branch by branch: tick what this person does at each branch they work at.
 * The server re-checks every branch, role and seat; this only shows what it will accept.
 */
export function BranchRolesModal({ name, data, url, onClose }: { name: string; data: BranchRolesPayload; url: string; onClose: () => void }) {
  const [picked, setPicked] = useState<Record<number, string[]>>(() => Object.fromEntries(data.branches.map((branch) => [branch.id, branch.roles])));
  const [busy, setBusy] = useState(false);
  const editable = data.branches.filter((branch) => branch.editable);
  const changed = editable.some((branch) => [...(picked[branch.id] ?? [])].sort().join('|') !== [...branch.roles].sort().join('|'));

  const toggle = (branchId: number, role: string, on: boolean) =>
    setPicked((current) => ({ ...current, [branchId]: on ? [...(current[branchId] ?? []), role] : (current[branchId] ?? []).filter((r) => r !== role) }));

  const save = () =>
    router.put(
      url,
      { branches: editable.map((branch) => ({ branch_id: branch.id, roles: picked[branch.id] ?? [] })) },
      { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose },
    );

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="md"
      title={`Access by branch: ${name}`}
      description="What they can do at each branch they work at. A branch with no tick is not changed to nothing: keep at least one role overall."
      footer={
        <>
          <Button onClick={onClose} disabled={busy}>Cancel</Button>
          <Button tone="primary" loading={busy} disabled={!changed || data.blocked !== null} onClick={save}>Save roles</Button>
        </>
      }
    >
      {data.blocked && <Notice tone="info" className="mb-3">{data.blocked}</Notice>}
      {data.branches.length === 0 ? (
        <p className="text-[13px] text-cx-text-2">They are not placed at any branch yet. Place them from Edit first.</p>
      ) : (
        <div className="space-y-4">
          {data.branches.map((branch) => (
            <fieldset key={branch.id} className="rounded-xl border border-cx-line/80 p-3.5" disabled={!branch.editable}>
              <legend className="px-1 text-[13px] font-semibold text-cx-nav-ink">
                {branch.name}
                {!branch.editable && data.blocked === null && <span className="ml-2 text-[12px] font-normal text-cx-text-3">Not a branch you manage</span>}
              </legend>
              <div className="grid gap-2.5 sm:grid-cols-2">
                {data.roles.map((role) => (
                  <Checkbox
                    key={role}
                    id={`role-${branch.id}-${role}`}
                    label={humanize(role)}
                    checked={(picked[branch.id] ?? []).includes(role)}
                    disabled={!branch.editable || data.blocked !== null}
                    onCheckedChange={(on) => toggle(branch.id, role, on)}
                  />
                ))}
              </div>
            </fieldset>
          ))}
        </div>
      )}
    </Modal>
  );
}
