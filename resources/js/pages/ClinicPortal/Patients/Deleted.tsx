import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, RotateCcw, Trash2 } from 'lucide-react';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { EmptyBlock, ErrorBlock, Facts, Hero, PatientDialog, PButton } from '@/clinic/patients/kit';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Field, Textarea } from '@/clinic/ui/controls';
import { shortDate } from './components/format';
import { PatientAvatar } from './components/patientVisuals';

type Deleted = { id: number; name: string; uhid: string | null; deleted_at: string | null; deleted_by: string | null; asked_by: string | null; reason: string | null };

interface Props {
  patients: { data: Deleted[]; current_page: number; last_page: number; total: number };
  links: { index: string; restore: string; self: string };
}

/**
 * The owner's deleted patients: who was removed, by whom, when and why, each
 * restorable (the governed `patient.restore`, in Owner Mode, with a reason).
 */
export default function DeletedPatients(props: Props) {
  return (
    <ClinicPortalShell title="Deleted patients">
      <List {...props} />
    </ClinicPortalShell>
  );
}

function List({ patients, links }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const stepUp = useOwnerModeStepUp();
  const [restoring, setRestoring] = useState<Deleted | null>(null);
  const [reason, setReason] = useState('');
  const problem = errors.reason ?? errors.governance;
  const page = (number: number) => router.get(links.self, { page: number }, { preserveScroll: true });

  const restore = () => {
    if (!restoring) {
      return;
    }
    stepUp.submit({
      method: 'post',
      url: links.restore,
      data: { action: 'patient.restore', target_id: restoring.id, reason: reason.trim(), payload: {} },
      onSuccess: () => setRestoring(null),
    });
  };

  return (
    <div className="mx-auto w-full max-w-[1080px] space-y-4 pb-8">
      <Hero eyebrow="Patient management" title="Deleted patients" description="Removed from every list and search. Their visits, bills and documents are kept." back={{ href: links.index, label: 'Patients' }} />

      {patients.data.length === 0 ? (
        <div className="apple-card rounded-[22px]">
          <EmptyBlock icon={Trash2} tone="slate" title="No deleted patients">
            A patient you delete is kept here, with who deleted them and why.
          </EmptyBlock>
        </div>
      ) : (
        <ul className="space-y-3" aria-label="Deleted patients">
          {patients.data.map((patient) => (
            <li key={patient.id} className="apple-card rounded-[22px] p-4">
              <div className="flex flex-wrap items-center gap-3">
                <PatientAvatar name={patient.name} quiet />
                <div className="min-w-0 flex-1 basis-[180px]">
                  <p className="break-words text-[15px] font-bold">{patient.name}</p>
                  <p className="text-[12.5px] text-[#6E6E73]">{patient.uhid}</p>
                </div>
                <PButton
                  icon={RotateCcw}
                  disabled={stepUp.busy}
                  onClick={() => {
                    setReason('');
                    setRestoring(patient);
                  }}
                >
                  Restore
                </PButton>
              </div>
              <Facts className="mt-3" items={[['Deleted on', shortDate(patient.deleted_at?.slice(0, 10))], ['Deleted by', patient.deleted_by], ['Asked by', patient.asked_by], ['Reason', patient.reason]]} />
            </li>
          ))}
        </ul>
      )}

      {patients.last_page > 1 && (
        <nav aria-label="Pages" className="flex items-center justify-between gap-3">
          <p className="text-[13px] font-semibold text-[#6E6E73]">
            Page {patients.current_page} of {patients.last_page} · {patients.total} deleted
          </p>
          <div className="flex gap-2">
            <PButton variant="small" icon={ChevronLeft} disabled={patients.current_page <= 1} onClick={() => page(patients.current_page - 1)}>
              Previous
            </PButton>
            <PButton variant="small" disabled={patients.current_page >= patients.last_page} onClick={() => page(patients.current_page + 1)}>
              Next <ChevronRight className="h-4 w-4" aria-hidden="true" />
            </PButton>
          </div>
        </nav>
      )}

      {restoring && (
        <PatientDialog
          title="Restore patient"
          description={`${restoring.name} returns to the patient list and search.`}
          icon={RotateCcw}
          busy={stepUp.busy}
          onClose={() => setRestoring(null)}
          footer={
            <>
              <PButton variant="ghost" onClick={() => setRestoring(null)} disabled={stepUp.busy}>
                Cancel
              </PButton>
              <PButton variant="primary" loading={stepUp.busy} disabled={reason.trim().length < 10} onClick={restore}>
                Restore patient
              </PButton>
            </>
          }
        >
          <p className="rounded-2xl bg-[#FFFBEB] px-4 py-3 text-[13px] font-semibold text-[#B45309]">Bookings that were cancelled, follow-ups that were closed and messages that were skipped are not brought back.</p>
          {problem && <ErrorBlock>{problem}</ErrorBlock>}
          <Field label="Reason" htmlFor="restore-reason" required hint="At least 10 characters.">
            <Textarea id="restore-reason" rows={3} maxLength={2000} value={reason} onChange={(event) => setReason(event.target.value)} autoFocus />
          </Field>
        </PatientDialog>
      )}
      {stepUp.dialog}
    </div>
  );
}
