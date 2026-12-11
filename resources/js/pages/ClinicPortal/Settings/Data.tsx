import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Database, Download, FileSpreadsheet, History, ShieldAlert, ShieldCheck, ShieldQuestion } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { SettingsTabs, type SettingsLinks } from './SettingsTabs';

/** `ClinicDataController::index`: the server is the contract. */
interface Props {
  backup: { state: 'good' | 'late' | 'none'; last_at: string | null; tested_at: string | null };
  history: { backups: { at: string | null; ok: boolean; checked: boolean }[]; downloads: { at: string; by: string }[] };
  files: { key: string; label: string; rows: number }[];
  links: { confirm: string; download: string; restore: string };
  settings_links: SettingsLinks;
}

const BACKUP = {
  good: { icon: ShieldCheck, title: 'Your data is backed up', text: 'A copy of the system was saved in the last day.', colour: 'from-[#047857] to-[#16A34A]' },
  late: { icon: ShieldAlert, title: 'The last backup is old', text: 'No new copy was saved in the last day. Please tell OralCares support.', colour: 'from-[#B45309] to-[#EA580C]' },
  none: { icon: ShieldQuestion, title: 'No backup is recorded yet', text: 'The system has not saved a copy so far. Download your data below and tell OralCares support.', colour: 'from-[#BE123C] to-[#E11D48]' },
};

const SURFACE = 'rounded-[24px] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]';

const when = (iso: string) => new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });

export default function DataSettings(props: Props) {
  return (
    <ClinicPortalShell title="Data & backup">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ backup, history, files, links, settings_links }: Props) {
  const { submit, busy, dialog } = useOwnerModeStepUp();
  const [asking, setAsking] = useState(false);
  const look = BACKUP[backup.state];
  const Icon = look.icon;
  // Owner Mode is confirmed first; then the browser fetches the file.
  const download = () => submit({ method: 'post', url: links.confirm, onSuccess: () => window.location.assign(links.download) });

  return (
    <div className="w-full space-y-5 pb-12">
      <PageHeader className="mb-0" icon={Database} title="Data & backup" description="Check that your clinic's data is safe, and keep your own copy." />
      <SettingsTabs active="data" links={settings_links} />

      <section aria-label="Backup" className={cn('flex flex-wrap items-center gap-4 rounded-[24px] bg-gradient-to-br p-5 text-white', look.colour)}>
        <span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/20">
          <Icon className="h-7 w-7" aria-hidden="true" />
        </span>
        <div className="min-w-0 flex-1 basis-56">
          <h2 className="text-[19px] font-bold">{look.title}</h2>
          <p className="text-[13.5px] text-white/95">{look.text}</p>
        </div>
        {backup.last_at && (
          <dl className="text-[13px]">
            <dt className="text-white/85">Last backup</dt>
            <dd className="font-bold">{when(backup.last_at)}</dd>
            {backup.tested_at && (
              <>
                <dt className="mt-1 text-white/85">Last checked that it opens</dt>
                <dd className="font-bold">{when(backup.tested_at)}</dd>
              </>
            )}
          </dl>
        )}
      </section>

      <section aria-label="Your own copy" className={SURFACE}>
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="min-w-0 flex-1 basis-64">
            <h2 className="text-[18px] font-bold text-cx-nav-ink">Your own copy</h2>
            <p className="text-[13.5px] text-cx-text-2">One ZIP file with the lists below. Each opens in Excel. X-rays, photos and uploaded documents are not inside. It holds patient information, so keep it safe.</p>
          </div>
          <Button tone="primary" icon={Download} onClick={download} disabled={busy} className="!h-12 px-6">
            Download my data
          </Button>
        </div>
        <ul className="mt-5 grid grid-cols-[repeat(auto-fill,minmax(min(100%,210px),1fr))] gap-3">
          {files.map((file) => (
            <li key={file.key} className="flex items-center gap-3 rounded-2xl bg-gradient-to-b from-[#F0FDFA] to-white p-3 ring-1 ring-[#D6E7EC]">
              <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#D1FAE5] text-[#065F46]">
                <FileSpreadsheet className="h-5 w-5" aria-hidden="true" />
              </span>
              <span className="min-w-0">
                <span className="block break-words text-[13.5px] font-bold text-cx-nav-ink">{file.label}</span>
                <span className="block text-[12.5px] text-cx-text-2">
                  {formatNumber(file.rows)} {file.rows === 1 ? 'line' : 'lines'}
                </span>
              </span>
            </li>
          ))}
        </ul>
      </section>

      <div className="grid gap-5 lg:grid-cols-2">
        <section aria-label="Backup history" className={SURFACE}>
          <h2 className="text-[18px] font-bold text-cx-nav-ink">Backups so far</h2>
          <p className="text-[13.5px] text-cx-text-2">The last copies the system saved on its own.</p>
          {history.backups.length === 0 ? (
            <p className="mt-3 text-[13px] text-cx-text-2">Nothing saved yet.</p>
          ) : (
            <ul className="mt-3 space-y-2">
              {history.backups.map((run, index) => (
                <li key={index} className={cn('flex flex-wrap items-center gap-2 rounded-xl px-3 py-2 text-[13px]', run.ok ? 'bg-cx-green-bg text-cx-green-ink' : 'bg-cx-rose-bg text-cx-rose-ink')}>
                  <span className="font-semibold">{run.at ? when(run.at) : 'Date not known'}</span>
                  <span className="ml-auto font-semibold">{run.ok ? (run.checked ? 'Saved and checked' : 'Saved') : 'Did not work'}</span>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section aria-label="Copies you took" className={SURFACE}>
          <h2 className="text-[18px] font-bold text-cx-nav-ink">Copies you took</h2>
          <p className="text-[13.5px] text-cx-text-2">Each time someone downloaded the clinic's data.</p>
          {history.downloads.length === 0 ? (
            <p className="mt-3 text-[13px] text-cx-text-2">No one has downloaded a copy yet.</p>
          ) : (
            <ul className="mt-3 space-y-2">
              {history.downloads.map((item, index) => (
                <li key={index} className="flex flex-wrap items-center gap-2 rounded-xl bg-[#F1F5F9] px-3 py-2 text-[13px] text-cx-nav-ink">
                  <span className="font-semibold">{item.by}</span>
                  <span className="ml-auto tabular-nums text-cx-text-2">{when(item.at)}</span>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>

      <section aria-label="Bring back older data" className={SURFACE}>
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="min-w-0 flex-1 basis-64">
            <h2 className="text-[18px] font-bold text-cx-nav-ink">Need older data back?</h2>
            <p className="text-[13.5px] text-cx-text-2">Ask OralCares to bring back your data as it was on an earlier day. Nothing is changed until support has called you to confirm.</p>
          </div>
          <Button icon={History} onClick={() => setAsking(true)} className="!h-12 px-6">
            Ask for older data
          </Button>
        </div>
      </section>
      {asking && <RestoreDialog url={links.restore} onClose={() => setAsking(false)} />}
      {dialog}
    </div>
  );
}

function RestoreDialog({ url, onClose }: { url: string; onClose: () => void }) {
  const yesterday = new Date(Date.now() - 86_400_000);
  const max = `${yesterday.getFullYear()}-${String(yesterday.getMonth() + 1).padStart(2, '0')}-${String(yesterday.getDate()).padStart(2, '0')}`;
  const form = useForm({ from_date: '', note: '' });
  const send = () => form.post(url, { preserveScroll: true, onSuccess: onClose });

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="md"
      title="Ask for older data"
      description="Support will call you before anything is replaced."
      footer={
        <>
          <Button onClick={onClose} disabled={form.processing}>
            Cancel
          </Button>
          <Button tone="primary" onClick={send} loading={form.processing} disabled={form.data.from_date === ''}>
            Send request
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        <Field label="Data as it was on which day" htmlFor="restore-day" required error={form.errors.from_date}>
          <Input id="restore-day" type="date" max={max} value={form.data.from_date} onChange={(event) => form.setData('from_date', event.target.value)} />
        </Field>
        <Field label="What went wrong" htmlFor="restore-note" error={form.errors.note}>
          <Textarea id="restore-note" maxLength={1000} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
        </Field>
      </div>
    </Modal>
  );
}
