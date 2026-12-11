import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { Camera, ChevronLeft, ChevronRight, Download, FileText, RotateCw, ScanLine, Search, ZoomIn, ZoomOut } from 'lucide-react';
import { clean, day, Pager, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button, IconButton } from '@/clinic/ui/Button';
import { SearchPill } from '@/clinic/ui/colourful';
import { Input } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { PillTabs } from '@/clinic/ui/Tabs';
import { cn } from '@/lib/utils';

type Kind = 'all' | 'xray' | 'intraoral_photo' | 'before_photo' | 'after_photo';

interface Scan {
  id: number;
  name: string;
  type: Exclude<Kind, 'all'>;
  type_label: string;
  patient: { name: string; url: string };
  teeth: number[];
  added_on: string | null;
  added_by: string | null;
  ready: boolean;
  is_image: boolean;
  view_url: string | null;
  download_url: string | null;
}

/** `ImagingController::index`: the server is the contract. */
interface Props {
  files: PagedList<Scan>;
  counts: Record<Kind, number>;
  filters: { type: Exclude<Kind, 'all'> | null; q: string; tooth: number | null };
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';

export default function ImagingIndex(props: Props) {
  return (
    <ClinicPortalShell title="X-rays">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ files, counts, filters }: Props) {
  const [q, setQ] = useState(filters.q);
  const [tooth, setTooth] = useState(filters.tooth ? String(filters.tooth) : '');
  const [open, setOpen] = useState<number | null>(null);
  const query = { type: filters.type, q: filters.q, tooth: filters.tooth };
  const go = (next: Record<string, string | number | null>) => router.get(window.location.pathname, clean({ ...query, ...next }), { preserveState: true, preserveScroll: true });
  const find = (event: FormEvent) => {
    event.preventDefault();
    go({ q: q.trim(), tooth: tooth.trim() });
  };
  // Only pictures open in the viewer; a PDF opens in its own tab.
  const pictures = files.data.filter((scan) => scan.is_image && scan.view_url);

  return (
    <div className="w-full space-y-4 pb-10">
      <PageHeader className="mb-0" icon={ScanLine} title="X-rays & photos" description="Every X-ray and tooth photo in the clinic. Add new ones from the patient’s record, under Documents." />

      <div className="flex flex-wrap items-center justify-between gap-3">
        <PillTabs<Kind>
          label="Kind of picture"
          value={filters.type ?? 'all'}
          onChange={(key) => go({ type: key === 'all' ? null : key })}
          options={[
            { key: 'all', label: 'All', count: counts.all },
            { key: 'xray', label: 'X-rays', count: counts.xray },
            { key: 'intraoral_photo', label: 'Tooth photos', count: counts.intraoral_photo },
            { key: 'before_photo', label: 'Before', count: counts.before_photo },
            { key: 'after_photo', label: 'After', count: counts.after_photo },
          ]}
        />
        <form role="search" onSubmit={find} className="flex w-full flex-wrap gap-2 sm:w-auto">
          <SearchPill label="Find a patient" placeholder="Patient name or mobile" value={q} onChange={setQ} className="min-w-0 sm:w-64" />
          <Input aria-label="Tooth number" inputMode="numeric" placeholder="Tooth no." value={tooth} onChange={(event) => setTooth(event.target.value.replace(/\D/g, '').slice(0, 2))} className="!h-11 w-28 !rounded-full" />
          <Button type="submit" tone="primary" icon={Search} className="!h-11 shrink-0">
            Find
          </Button>
        </form>
      </div>

      {files.data.length === 0 ? (
        <section className={cn(SURFACE, 'p-6')}>
          <EmptyState title={filters.q || filters.tooth ? 'Nothing matches' : 'No X-rays yet'} description="Open a patient, go to Documents and upload the X-ray. It then shows up on this page." />
        </section>
      ) : (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,250px),1fr))] gap-3">
          {files.data.map((scan) => {
            const Icon = scan.type === 'xray' ? ScanLine : scan.is_image ? Camera : FileText;

            return (
              <li key={scan.id} className={cn(SURFACE, 'flex flex-col overflow-hidden')}>
                <div className={cn('flex items-center gap-3 p-4 text-white', scan.type === 'xray' ? 'bg-[linear-gradient(135deg,#1E3A8A,#0B84A5)]' : 'bg-[linear-gradient(135deg,#0F766E,#10B981)]')}>
                  <span className="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white/20">
                    <Icon className="h-5 w-5" aria-hidden="true" />
                  </span>
                  <div className="min-w-0">
                    <p className="text-[14px] font-bold">{scan.type_label}</p>
                    <p className="text-[12px] text-white/90">{scan.teeth.length ? `Tooth ${scan.teeth.join(', ')}` : 'No tooth marked'}</p>
                  </div>
                </div>
                <div className="flex flex-1 flex-col gap-1 p-4">
                  <Link href={scan.patient.url} className="break-words text-[14.5px] font-bold text-cx-nav-ink hover:underline">
                    {scan.patient.name}
                  </Link>
                  <p className="break-all text-[12.5px] text-cx-text-2">{scan.name}</p>
                  <p className="text-[12.5px] text-cx-text-2">{[scan.added_on ? day(scan.added_on) : null, scan.added_by].filter(Boolean).join(' · ')}</p>
                  <div className="mt-auto flex flex-wrap gap-2 pt-3">
                    {!scan.ready && <span className="rounded-full bg-cx-amber-bg px-2.5 py-1 text-[12px] font-semibold text-cx-amber-ink">Safety check pending</span>}
                    {scan.is_image && scan.view_url && (
                      <Button tone="primary" size="sm" className="flex-1 whitespace-nowrap" onClick={() => setOpen(pictures.findIndex((picture) => picture.id === scan.id))}>
                        View
                      </Button>
                    )}
                    {!scan.is_image && scan.view_url && (
                      <a href={scan.view_url} target="_blank" rel="noopener" className="inline-flex min-h-9 flex-1 items-center justify-center rounded-full bg-[#0F766E] px-3.5 text-[13px] font-semibold text-white">
                        Open PDF
                      </a>
                    )}
                    {scan.download_url && (
                      <a href={scan.download_url} aria-label={`Download ${scan.name}`} className="inline-flex min-h-9 min-w-9 items-center justify-center rounded-full border border-[#D6E7EC] text-cx-nav-ink hover:bg-[#E6F6F5]">
                        <Download className="h-4 w-4" aria-hidden="true" />
                      </a>
                    )}
                  </div>
                </div>
              </li>
            );
          })}
        </ul>
      )}
      <Pager page={files} query={query} />
      {open !== null && pictures[open] && <Viewer scans={pictures} index={open} onMove={setOpen} onClose={() => setOpen(null)} />}
    </div>
  );
}

/** One picture, large: zoom, turn, and step to the next one without closing. */
function Viewer({ scans, index, onMove, onClose }: { scans: Scan[]; index: number; onMove: (index: number) => void; onClose: () => void }) {
  const [zoom, setZoom] = useState(1);
  const [turn, setTurn] = useState(0);
  const scan = scans[index];
  const move = (to: number) => {
    setZoom(1);
    setTurn(0);
    onMove(to);
  };

  return (
    <Modal
      open
      onOpenChange={(next) => !next && onClose()}
      size="wide"
      title={`${scan.patient.name} · ${scan.type_label}`}
      description={[scan.teeth.length ? `Tooth ${scan.teeth.join(', ')}` : null, scan.added_on ? day(scan.added_on) : null].filter(Boolean).join(' · ')}
      footer={
        <div className="flex w-full flex-wrap items-center justify-between gap-2">
          <span className="flex items-center gap-1">
            <IconButton icon={ChevronLeft} label="Previous picture" disabled={index <= 0} onClick={() => move(index - 1)} />
            <span className="text-[13px] tabular-nums text-cx-text-2">
              {index + 1} of {scans.length}
            </span>
            <IconButton icon={ChevronRight} label="Next picture" disabled={index >= scans.length - 1} onClick={() => move(index + 1)} />
          </span>
          <span className="flex items-center gap-1">
            <IconButton icon={ZoomOut} label="Zoom out" disabled={zoom <= 1} onClick={() => setZoom((value) => Math.max(1, value - 0.5))} />
            <IconButton icon={ZoomIn} label="Zoom in" disabled={zoom >= 4} onClick={() => setZoom((value) => Math.min(4, value + 0.5))} />
            <IconButton icon={RotateCw} label="Turn" onClick={() => setTurn((value) => (value + 90) % 360)} />
          </span>
        </div>
      }
    >
      <div className="h-[62vh] overflow-auto rounded-2xl bg-[#0B1220]">
        <img
          src={scan.view_url as string}
          alt={`${scan.type_label} of ${scan.patient.name}`}
          className="mx-auto object-contain"
          style={{ width: `${zoom * 100}%`, height: `${zoom * 100}%`, maxWidth: 'none', transform: `rotate(${turn}deg)` }}
        />
      </div>
    </Modal>
  );
}
