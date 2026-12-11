import { Database, Download, FileSpreadsheet, ShieldAlert, ShieldCheck, ShieldQuestion } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { Button } from '@/clinic/ui/Button';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { SettingsTabs, type SettingsLinks } from './SettingsTabs';

/** `ClinicDataController::index`: the server is the contract. */
interface Props {
  backup: { state: 'good' | 'late' | 'none'; last_at: string | null; tested_at: string | null };
  files: { key: string; label: string; rows: number }[];
  links: { confirm: string; download: string };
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

function Page({ backup, files, links, settings_links }: Props) {
  const { submit, busy, dialog } = useOwnerModeStepUp();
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
      {dialog}
    </div>
  );
}
