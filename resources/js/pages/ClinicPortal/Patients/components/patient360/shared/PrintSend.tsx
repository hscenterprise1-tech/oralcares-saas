import { useCallback, useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { BellRing, CalendarClock, FileSignature, FileText, FolderHeart, Pill, Printer, Receipt, Send, Smartphone, Stethoscope, UserRound, Wallet, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ERROR_COPY, errorKind, requestJson, type ClinicHttpErrorKind } from '@/clinic/http';
import { Button } from '@/clinic/ui/Button';
import { Modal } from '@/clinic/ui/Modal';

/*
 * Print & Send: everything this member may hand the patient, on paper or on
 * WhatsApp, in one place and the same for every role. The server decides what
 * is listed (`Patient360Printables`).
 */

type PrintRow = { key: string; group: string; label: string; detail: string; url: string };
type SendRow = { kind: string; id: number; label: string; detail: string; preview: string; blocked: string | null; phone_url: string | null; needs_consent?: boolean };
type Payload = { print: PrintRow[]; send: SendRow[]; send_url: string };

export type PrintSendTab = 'print' | 'send';

const LOOK: Record<string, [LucideIcon, string]> = {
  summary: [UserRound, 'bg-[#E3ECFE] text-[#1D4ED8]'],
  appointment: [CalendarClock, 'bg-[#DAF4FA] text-[#0E7490]'],
  consent: [FileSignature, 'bg-[#EEE8FE] text-[#6D28D9]'],
  prescription: [Pill, 'bg-[#E0F6E8] text-[#15803D]'],
  bill: [Receipt, 'bg-[#FFEFD3] text-[#B45309]'],
  receipt: [Wallet, 'bg-[#E0F6E8] text-[#15803D]'],
  payment_request: [Wallet, 'bg-[#FFE6EA] text-[#BE123C]'],
  estimate: [FolderHeart, 'bg-[#DCF4EF] text-[#0F766E]'],
  visit: [Stethoscope, 'bg-[#E3ECFE] text-[#1D4ED8]'],
  report: [FileText, 'bg-[#EEE8FE] text-[#6D28D9]'],
  follow_up: [BellRing, 'bg-[#FFEFD3] text-[#B45309]'],
};

function Tile({ kind }: { kind: string }) {
  const [Icon, tone] = LOOK[kind] ?? [FileText, 'bg-[#EDF2F8] text-[#475569]'];

  return (
    <span aria-hidden="true" className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-2xl', tone)}>
      <Icon className="h-5 w-5" strokeWidth={1.9} />
    </span>
  );
}

const ACTION = 'inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-full px-3.5 text-[12.5px] font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0891B2]/45';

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
    <Modal open onOpenChange={(open) => !open && !busy && onClose()} title="Print & Send" description={`For ${patientName}`} size="lg" footer={<Button tone="ghost" onClick={onClose}>Close</Button>}>
      <div role="tablist" aria-label="Print or send" className="mb-4 grid grid-cols-2 gap-1 rounded-2xl bg-[#E9F0F6] p-1">
        {(
          [
            ['print', 'Print', Printer],
            ['send', 'WhatsApp', Send],
          ] as const
        ).map(([key, label, Icon]) => (
          <button key={key} type="button" role="tab" aria-selected={tab === key} onClick={() => setTab(key)} className={cn('flex h-10 items-center justify-center gap-2 rounded-xl text-[13px] font-bold', tab === key ? 'bg-white text-[#0B2545] shadow' : 'text-[#5B6B82]')}>
            <Icon className="h-4 w-4" aria-hidden="true" /> {label}
            {data && <span className="rounded-full bg-[#E6F1F7] px-1.5 text-[11px] text-[#0E7490]">{data[key].length}</span>}
          </button>
        ))}
      </div>

      {note && <p role="status" className={cn('mb-3 rounded-2xl px-3.5 py-2.5 text-[13px] font-semibold', note.ok ? 'bg-[#E3F7EA] text-[#166534]' : 'bg-[#FFE7EB] text-[#AE1E3A]')}>{note.text}</p>}

      {failed ? (
        <div className="rounded-2xl bg-[#FFF5F6] px-4 py-6 text-center">
          <p className="text-[13px] font-semibold text-[#AE1E3A]">{ERROR_COPY[failed]}</p>
          <button type="button" className={cn(ACTION, 'mt-2 bg-white ring-1 ring-[#E3EBF2]')} onClick={load}>Try again</button>
        </div>
      ) : !data ? (
        <div role="status" aria-label="Loading" className="space-y-2">
          {[0, 1, 2].map((index) => <span key={index} className="block h-14 rounded-2xl bg-[#E6EDF4] motion-safe:animate-pulse" />)}
        </div>
      ) : tab === 'print' ? (
        data.print.length === 0 ? (
          <p className="rounded-2xl bg-[#F6F9FC] px-4 py-6 text-center text-[13px] text-[#5B6B82]">There is nothing you can print for this patient.</p>
        ) : (
          <div className="space-y-4">
            {groups.map((group) => (
              <section key={group}>
                <h3 className="mb-1.5 text-[11px] font-bold uppercase tracking-[0.09em] text-[#7B8CA3]">{group}</h3>
                <ul className="grid gap-2 sm:grid-cols-2">
                  {data.print.filter((row) => row.group === group).map((row) => (
                    <li key={row.url} className="flex items-center gap-3 rounded-2xl border border-[#E7EEF6] px-3 py-2.5">
                      <Tile kind={row.key} />
                      <span className="min-w-0 flex-1 [overflow-wrap:anywhere]">
                        <span className="block text-[13px] font-bold leading-[18px] text-[#0B2545]">{row.label}</span>
                        <span className="block text-[12px] text-[#5B6B82]">{row.detail}</span>
                      </span>
                      <a href={row.url} target="_blank" rel="noopener" className={cn(ACTION, 'bg-[#0B2545] text-white')} aria-label={`Print ${row.label}`}>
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
        <p className="rounded-2xl bg-[#F6F9FC] px-4 py-6 text-center text-[13px] text-[#5B6B82]">Nothing to send yet. A prescription, bill, receipt, appointment or follow-up appears here once there is one.</p>
      ) : (
        <ul className="space-y-2">
          {data.send.map((row) => (
            <li key={`${row.kind}-${row.id}`} className="rounded-2xl border border-[#E7EEF6] px-3 py-2.5">
              <div className="flex flex-wrap items-center gap-3">
                <Tile kind={row.kind} />
                <span className="min-w-[150px] flex-1 [overflow-wrap:anywhere]">
                  <span className="block text-[13px] font-bold leading-[18px] text-[#0B2545]">{row.label}</span>
                  <span className="block text-[12px] text-[#5B6B82]">{row.detail}</span>
                  {row.blocked && <span className="block text-[12px] font-semibold text-[#92500A]">{row.blocked}</span>}
                  {row.needs_consent && <span className="block text-[12px] text-[#5B6B82]">To send it from this phone, first record the patient’s WhatsApp consent (Documents → Consents).</span>}
                </span>
                {row.blocked === null ? (
                  <button type="button" disabled={busy} onClick={() => { setNote(null); setConfirming(row); }} className={cn(ACTION, 'bg-[#15803D] text-white disabled:opacity-60')}>
                    <Send className="h-3.5 w-3.5" aria-hidden="true" /> Send
                  </button>
                ) : (
                  row.phone_url && (
                    <a href={row.phone_url} target="_blank" rel="noopener noreferrer" className={cn(ACTION, 'bg-[#E0F6E8] text-[#15803D]')}>
                      <Smartphone className="h-3.5 w-3.5" aria-hidden="true" /> From this phone
                    </a>
                  )
                )}
              </div>
              {confirming?.kind === row.kind && confirming.id === row.id && (
                <div className="mt-2.5 rounded-2xl bg-[#F0FAF4] p-3">
                  <p className="whitespace-pre-line text-[12.5px] text-[#0B2545] [overflow-wrap:anywhere]">{row.preview}</p>
                  <div className="mt-2.5 flex justify-end gap-2">
                    <Button size="sm" tone="ghost" onClick={() => setConfirming(null)} disabled={busy}>Cancel</Button>
                    <Button size="sm" tone="primary" loading={busy} onClick={() => send(row)}>Send on WhatsApp</Button>
                  </div>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
    </Modal>
  );
}
