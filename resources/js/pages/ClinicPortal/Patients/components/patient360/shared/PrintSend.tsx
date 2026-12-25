import { useCallback, useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { BellRing, CalendarClock, FileSignature, FileText, FolderHeart, Pill, Printer, Receipt, Send, Smartphone, Stethoscope, UserRound, Wallet, type LucideIcon } from 'lucide-react';
import { ERROR_COPY, errorKind, requestJson, type ClinicHttpErrorKind } from '@/clinic/http';
import { BTN_SM, EmptyBlock, ErrorBlock, GroupLabel, Notice, PatientDialog, PButton, SkeletonRows, Tile, type Tone } from '@/clinic/patients/kit';
import { Segments } from '@/clinic/patients/records';
import { cn } from '@/lib/utils';

/*
 * Print & Send: everything this member may hand the patient, on paper or on
 * WhatsApp, in one place and the same for every role. The server decides what
 * is listed (`Patient360Printables`).
 */

type PrintRow = { key: string; group: string; label: string; detail: string; url: string };
type SendRow = { kind: string; id: number; label: string; detail: string; preview: string; blocked: string | null; phone_url: string | null; needs_consent?: boolean };
type Payload = { print: PrintRow[]; send: SendRow[]; send_url: string };

export type PrintSendTab = 'print' | 'send';

const LOOK: Record<string, [LucideIcon, Tone]> = {
  summary: [UserRound, 'blue'],
  appointment: [CalendarClock, 'teal'],
  consent: [FileSignature, 'violet'],
  prescription: [Pill, 'green'],
  bill: [Receipt, 'amber'],
  receipt: [Wallet, 'green'],
  payment_request: [Wallet, 'rose'],
  estimate: [FolderHeart, 'teal'],
  visit: [Stethoscope, 'blue'],
  report: [FileText, 'violet'],
  follow_up: [BellRing, 'amber'],
};
const look = (kind: string): [LucideIcon, Tone] => LOOK[kind] ?? [FileText, 'slate'];

export function PrintSendDialog({ url, patientName, first = 'print', onClose }: { url: string; patientName: string; first?: PrintSendTab; onClose: () => void }) {
  const [tab, setTab] = useState<PrintSendTab>(first);
  const [data, setData] = useState<Payload | null>(null);
  const [failed, setFailed] = useState<ClinicHttpErrorKind | null>(null);
  const [confirming, setConfirming] = useState<SendRow | null>(null);
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null);

  const load = useCallback(() => {
    setFailed(null);
    requestJson<Payload>('GET', url)
      .then(setData)
      .catch((error) => setFailed(errorKind(error)));
  }, [url]);
  useEffect(load, [load]);

  const groups = [...new Set((data?.print ?? []).map((row) => row.group))];

  const send = (row: SendRow) => {
    router.post(data!.send_url, { kind: row.kind, id: row.id }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onError: (errors) => setNote({ ok: false, text: Object.values(errors as Record<string, string>)[0] ?? 'Not sent.' }),
      onSuccess: () => {
        setConfirming(null);
        setNote({ ok: true, text: `${row.label} queued for WhatsApp.` });
      },
    });
  };

  return (
    <PatientDialog
      title="Print & Send"
      description={`For ${patientName}`}
      icon={Printer}
      size="lg"
      busy={busy}
      onClose={onClose}
      footer={
        <PButton variant="ghost" onClick={onClose}>
          Close
        </PButton>
      }
    >
      <Segments
        label="Print or send"
        value={tab}
        onChange={setTab}
        options={[
          { key: 'print', label: 'Print', count: data?.print.length },
          { key: 'send', label: 'WhatsApp', count: data?.send.length },
        ]}
      />

      {note && (
        <p role="status">
          <Notice tone={note.ok ? 'green' : 'rose'}>{note.text}</Notice>
        </p>
      )}

      {failed ? (
        <ErrorBlock onRetry={load}>{ERROR_COPY[failed]}</ErrorBlock>
      ) : !data ? (
        <SkeletonRows rows={3} />
      ) : tab === 'print' ? (
        data.print.length === 0 ? (
          <EmptyBlock icon={Printer} tone="slate" title="Nothing to print for this patient" />
        ) : (
          <div className="space-y-4">
            {groups.map((group) => (
              <section key={group} className="space-y-2">
                <GroupLabel>{group}</GroupLabel>
                <ul className="grid gap-2 sm:grid-cols-2">
                  {data.print
                    .filter((row) => row.group === group)
                    .map((row) => (
                      <li key={row.url} className="flex items-center gap-3 rounded-[18px] border border-[#E6EFED] px-3 py-2.5">
                        <Tile icon={look(row.key)[0]} tone={look(row.key)[1]} />
                        <span className="min-w-0 flex-1 break-words">
                          <span className="block text-[13.5px] font-bold leading-[18px]">{row.label}</span>
                          <span className="block text-[12px] text-[#6E6E73]">{row.detail}</span>
                        </span>
                        <a href={row.url} target="_blank" rel="noopener" className={BTN_SM} aria-label={`Print ${row.label}`}>
                          <Printer className="h-3.5 w-3.5" aria-hidden="true" /> Print
                        </a>
                      </li>
                    ))}
                </ul>
              </section>
            ))}
          </div>
        )
      ) : data.send.length === 0 ? (
        <EmptyBlock icon={Send} tone="slate" title="Nothing to send yet">
          A prescription, bill, receipt, appointment or follow-up appears here once there is one.
        </EmptyBlock>
      ) : (
        <ul className="space-y-2">
          {data.send.map((row) => (
            <li key={`${row.kind}-${row.id}`} className="rounded-[18px] border border-[#E6EFED] px-3 py-2.5">
              <div className="flex flex-wrap items-center gap-3">
                <Tile icon={look(row.kind)[0]} tone={look(row.kind)[1]} />
                <span className="min-w-[150px] flex-1 break-words">
                  <span className="block text-[13.5px] font-bold leading-[18px]">{row.label}</span>
                  <span className="block text-[12px] text-[#6E6E73]">{row.detail}</span>
                  {row.blocked && <span className="block text-[12px] font-semibold text-[#92500A]">{row.blocked}</span>}
                  {row.needs_consent && <span className="block text-[12px] text-[#6E6E73]">To send it from this phone, first record the patient’s WhatsApp consent (Documents → Consents).</span>}
                </span>
                {row.blocked === null ? (
                  <PButton
                    variant="small"
                    icon={Send}
                    disabled={busy}
                    onClick={() => {
                      setNote(null);
                      setConfirming(row);
                    }}
                  >
                    Send
                  </PButton>
                ) : (
                  row.phone_url && (
                    <a href={row.phone_url} target="_blank" rel="noopener noreferrer" className={cn(BTN_SM, 'border-transparent bg-[#ECFDF5] text-[#047857]')}>
                      <Smartphone className="h-3.5 w-3.5" aria-hidden="true" /> From this phone
                    </a>
                  )
                )}
              </div>
              {confirming?.kind === row.kind && confirming.id === row.id && (
                <div className="mt-2.5 rounded-2xl bg-[#F0FDF4] p-3">
                  <p className="whitespace-pre-line break-words text-[13px]">{row.preview}</p>
                  <div className="mt-2.5 flex justify-end gap-2">
                    <PButton variant="ghost" onClick={() => setConfirming(null)} disabled={busy}>
                      Cancel
                    </PButton>
                    <PButton variant="primary" loading={busy} onClick={() => send(row)}>
                      Send on WhatsApp
                    </PButton>
                  </div>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
    </PatientDialog>
  );
}
