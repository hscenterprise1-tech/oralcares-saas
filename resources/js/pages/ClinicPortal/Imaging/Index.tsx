import { useRef, useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { Camera, Check, ChevronLeft, ChevronRight, Columns2, Download, FileText, Maximize2, MessageSquarePlus, RotateCw, ScanLine, Search, ZoomIn, ZoomOut } from 'lucide-react';
import { clean, day, Pager, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button, IconButton } from '@/clinic/ui/Button';
import { SearchPill } from '@/clinic/ui/colourful';
import { Field, Input, Textarea } from '@/clinic/ui/controls';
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
  /** Which kind of X-ray (bitewing, OPG, ...), when it was said. */
  kind_label: string | null;
  /** The day the picture was taken, which is not always the day it was filed. */
  taken_on: string | null;
  /** What doctors wrote about it, newest first. */
  remarks: { text: string; by: string | null; at: string | null }[];
  /** Present when this person may write remarks. */
  remark_url: string | null;
  patient: { name: string; url: string };
  teeth: number[];
  added_on: string | null;
  added_by: string | null;
  ready: boolean;
  is_image: boolean;
  view_url: string | null;
  download_url: string | null;
  /** Set once a doctor has marked an X-ray as seen. */
  seen: { by: string | null; on: string } | null;
  /** Present when this person may mark it. */
  review_url: string | null;
}

/** `ImagingController::index`: the server is the contract. */
interface Props {
  files: PagedList<Scan>;
  counts: Record<Kind, number>;
  waiting_count: number;
  filters: { type: Exclude<Kind, 'all'> | null; q: string; tooth: number | null; waiting: boolean };
}

const markSeen = (url: string) => router.post(url, {}, { preserveScroll: true, preserveState: true });

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';

export default function ImagingIndex(props: Props) {
  return (
    <ClinicPortalShell title="X-rays">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ files, counts, filters, waiting_count }: Props) {
  const [q, setQ] = useState(filters.q);
  const [tooth, setTooth] = useState(filters.tooth ? String(filters.tooth) : '');
  const [open, setOpen] = useState<number | null>(null);
  const [remarking, setRemarking] = useState<Scan | null>(null);
  // Two pictures picked to look at side by side.
  const [picked, setPicked] = useState<Scan[]>([]);
  const [comparing, setComparing] = useState(false);
  const isPicked = (scan: Scan) => picked.some((row) => row.id === scan.id);
  const pick = (scan: Scan) => setPicked((now) => (now.some((row) => row.id === scan.id) ? now.filter((row) => row.id !== scan.id) : [...now.slice(-1), scan]));
  const query = { type: filters.type, q: filters.q, tooth: filters.tooth, waiting: filters.waiting ? 1 : null };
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
        <PillTabs<Kind | 'waiting'>
          label="Kind of picture"
          value={filters.waiting ? 'waiting' : (filters.type ?? 'all')}
          onChange={(key) => go({ type: key === 'all' || key === 'waiting' ? null : key, waiting: key === 'waiting' ? 1 : null })}
          options={[
            { key: 'all', label: 'All', count: counts.all },
            { key: 'waiting', label: 'Doctor has not seen', count: waiting_count },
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

      {picked.length > 0 && (
        <div className={cn(SURFACE, 'flex flex-wrap items-center justify-between gap-3 bg-[#EEF2FF] px-4 py-3')}>
          <p className="text-[13.5px] font-semibold text-[#312E81]">
            {picked.length === 1 ? `${picked[0].patient.name} picked. Pick one more to compare.` : `${picked[0].patient.name} and ${picked[1].patient.name} picked.`}
          </p>
          <span className="flex gap-2">
            <Button size="sm" onClick={() => setPicked([])}>
              Clear
            </Button>
            <Button size="sm" tone="primary" icon={Columns2} disabled={picked.length < 2} onClick={() => setComparing(true)}>
              Compare side by side
            </Button>
          </span>
        </div>
      )}

      {files.data.length === 0 ? (
        <section className={cn(SURFACE, 'p-6')}>
          {filters.waiting ? (
            <EmptyState title="Nothing is waiting" description="A doctor has seen every X-ray." />
          ) : (
            <EmptyState title={filters.q || filters.tooth ? 'Nothing matches' : 'No X-rays yet'} description="Open a patient, go to Documents and upload the X-ray. It then shows up on this page." />
          )}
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
                    <p className="text-[14px] font-bold">{scan.kind_label ?? scan.type_label}</p>
                    <p className="text-[12px] text-white/90">{scan.teeth.length ? `Tooth ${scan.teeth.join(', ')}` : 'No tooth marked'}</p>
                  </div>
                </div>
                <div className="flex flex-1 flex-col gap-1 p-4">
                  <Link href={scan.patient.url} className="break-words text-[14.5px] font-bold text-cx-nav-ink hover:underline">
                    {scan.patient.name}
                  </Link>
                  <p className="break-all text-[12.5px] text-cx-text-2">{scan.name}</p>
                  <p className="text-[12.5px] text-cx-text-2">{[scan.taken_on ? `Taken ${day(scan.taken_on)}` : null, scan.added_by ? `filed by ${scan.added_by}` : null].filter(Boolean).join(' · ')}</p>
                  {scan.remarks.length > 0 && (
                    <p className="mt-1 rounded-xl bg-cx-blue-bg px-3 py-1.5 text-[12.5px] text-cx-blue-ink">
                      “{scan.remarks[0].text}”
                      <span className="block text-[11.5px] opacity-80">{[scan.remarks[0].by, scan.remarks[0].at ? day(scan.remarks[0].at) : null].filter(Boolean).join(' · ')}{scan.remarks.length > 1 ? ` · ${scan.remarks.length - 1} earlier` : ''}</span>
                    </p>
                  )}
                  {scan.seen && <p className="mt-1 rounded-xl bg-cx-green-bg px-3 py-1.5 text-[12.5px] font-semibold text-cx-green-ink">Seen by {scan.seen.by ?? 'a doctor'} · {day(scan.seen.on)}</p>}
                  {scan.type === 'xray' && !scan.seen && <p className="mt-1 rounded-xl bg-cx-amber-bg px-3 py-1.5 text-[12.5px] font-semibold text-cx-amber-ink">Doctor has not seen this yet</p>}
                  <div className="mt-auto flex flex-wrap gap-2 pt-3">
                    {scan.review_url && (
                      <Button size="sm" icon={Check} className="w-full" onClick={() => markSeen(scan.review_url as string)}>
                        I have seen it
                      </Button>
                    )}
                    {scan.remark_url && (
                      <Button size="sm" icon={MessageSquarePlus} className="w-full" onClick={() => setRemarking(scan)}>
                        Add remarks
                      </Button>
                    )}
                    {!scan.ready &&<span className="rounded-full bg-cx-amber-bg px-2.5 py-1 text-[12px] font-semibold text-cx-amber-ink">Safety check pending</span>}
                    {scan.is_image && scan.view_url && (
                      <Button tone="primary" size="sm" className="flex-1 whitespace-nowrap" onClick={() => setOpen(pictures.findIndex((picture) => picture.id === scan.id))}>
                        View
                      </Button>
                    )}
                    {scan.is_image && scan.view_url && (
                      <Button size="sm" aria-pressed={isPicked(scan)} onClick={() => pick(scan)}>
                        {isPicked(scan) ? 'Picked ✓' : 'Compare'}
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
      {comparing && picked.length === 2 && <Compare scans={picked} onClose={() => setComparing(false)} />}
      {remarking && <RemarkDialog scan={remarking} onClose={() => setRemarking(null)} />}
    </div>
  );
}

/** A doctor's remark is added to what is already written; the first one on an X-ray also marks it seen. */
function RemarkDialog({ scan, onClose }: { scan: Scan; onClose: () => void }) {
  const [text, setText] = useState('');
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const submit = () => {
    if (text.trim().length < 3) {
      setProblem('Write what you see on this image.');

      return;
    }
    router.post(scan.remark_url as string, { remarks: text.trim() } as never, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'The remark was not saved.'),
      onSuccess: onClose,
    });
  };

  return (
    <Modal
      open
      onOpenChange={(next) => !next && onClose()}
      size="md"
      title="Add remarks"
      description={`${scan.patient.name} · ${scan.kind_label ?? scan.type_label}${scan.teeth.length ? ` · tooth ${scan.teeth.join(', ')}` : ''}. Earlier remarks stay as they are.`}
      footer={
        <>
          <Button onClick={onClose}>Cancel</Button>
          <Button tone="primary" loading={busy} onClick={submit}>
            Save remarks
          </Button>
        </>
      }
    >
      <Field label="What you see" htmlFor="scan-remark" error={problem}>
        <Textarea id="scan-remark" rows={4} maxLength={1000} value={text} onChange={(event) => setText(event.target.value)} />
      </Field>
    </Modal>
  );
}

/** Shows one part of the page over the whole screen; Esc brings the page back. */
const fullScreen = (element: HTMLElement | null) => void element?.requestFullscreen?.();

/** Two pictures next to each other, the older one on the left. */
function Compare({ scans, onClose }: { scans: Scan[]; onClose: () => void }) {
  const frame = useRef<HTMLDivElement>(null);
  const ordered = [...scans].sort((a, b) => (a.taken_on ?? a.added_on ?? '').localeCompare(b.taken_on ?? b.added_on ?? ''));

  return (
    <Modal
      open
      onOpenChange={(next) => !next && onClose()}
      size="wide"
      title="Compare"
      description="Older picture on the left."
      footer={
        <Button icon={Maximize2} onClick={() => fullScreen(frame.current)}>
          Full screen
        </Button>
      }
    >
      <div ref={frame} className="grid h-[62vh] grid-cols-2 gap-2 rounded-2xl bg-[#0B1220] p-2">
        {ordered.map((scan) => (
          <figure key={scan.id} className="flex min-h-0 flex-col gap-1">
            <img src={scan.view_url as string} alt={`${scan.type_label} of ${scan.patient.name}`} className="min-h-0 w-full flex-1 object-contain" />
            <figcaption className="text-center text-[12.5px] font-semibold text-white">
              {[scan.patient.name, scan.taken_on ? day(scan.taken_on) : null, scan.teeth.length ? `tooth ${scan.teeth.join(', ')}` : null].filter(Boolean).join(' · ')}
              {scan.remarks[0] && <span className="block text-[11.5px] font-normal opacity-80">“{scan.remarks[0].text}”</span>}
            </figcaption>
          </figure>
        ))}
      </div>
    </Modal>
  );
}

/** One picture, large: zoom, turn, and step to the next one without closing. */
function Viewer({ scans, index, onMove, onClose }: { scans: Scan[]; index: number; onMove: (index: number) => void; onClose: () => void }) {
  const [zoom, setZoom] = useState(1);
  const [turn, setTurn] = useState(0);
  const frame = useRef<HTMLDivElement>(null);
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
            <IconButton icon={Maximize2} label="Full screen" onClick={() => fullScreen(frame.current)} />
            {scan.review_url && (
              <Button size="sm" tone="primary" icon={Check} onClick={() => markSeen(scan.review_url as string)}>
                I have seen it
              </Button>
            )}
          </span>
        </div>
      }
    >
      <div ref={frame} className="h-[62vh] overflow-auto rounded-2xl bg-[#0B1220]">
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
