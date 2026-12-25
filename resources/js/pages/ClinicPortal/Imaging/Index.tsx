import { useRef, useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { Camera, Check, ChevronLeft, ChevronRight, Columns2, Download, FileText, Maximize2, MessageSquarePlus, RotateCw, ScanLine, Search, ZoomIn, ZoomOut } from 'lucide-react';
import { clean, type PagedList } from '@/clinic/billing/BillingFrame';
import { BTN_PRIMARY, BTN_SM, Chip, EmptyBlock, FOCUS, Hero, PatientDialog, PButton, Tile } from '@/clinic/patients/kit';
import { Pages, Segments, day } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Field, Input, Textarea } from '@/clinic/ui/controls';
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
const toothText = (teeth: number[]) => (teeth.length ? `Tooth ${teeth.join(', ')}` : null);
const ICON_BUTTON = cn('grid h-11 w-11 shrink-0 place-items-center rounded-full border border-[#D6E7E4] bg-white disabled:opacity-40', FOCUS);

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
  const chosen: Kind | 'waiting' = filters.waiting ? 'waiting' : (filters.type ?? 'all');

  return (
    <div className="space-y-4 pb-10">
      <Hero eyebrow="Clinical" title="X-rays and photos" description="Every X-ray and tooth photo you may open. Add new ones from the patient’s record, under Documents." />

      <Segments<Kind | 'waiting'>
        label="Kind of picture"
        value={chosen}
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

      <form role="search" onSubmit={find} className="apple-card flex flex-wrap items-center gap-2 rounded-[22px] p-4">
        <Input aria-label="Find a patient" placeholder="Patient name or mobile" value={q} onChange={(event) => setQ(event.target.value)} className="min-w-0 max-w-[360px] flex-1" />
        <Input aria-label="Tooth number" inputMode="numeric" placeholder="Tooth no." value={tooth} onChange={(event) => setTooth(event.target.value.replace(/\D/g, '').slice(0, 2))} className="!w-28" />
        <PButton type="submit" variant="primary" icon={Search}>
          Find
        </PButton>
      </form>

      {picked.length > 0 && (
        <div className="apple-card flex flex-wrap items-center justify-between gap-3 rounded-[22px] px-4 py-3">
          <p className="text-[13.5px] font-bold">{picked.length === 1 ? `${picked[0].patient.name} picked. Pick one more to compare.` : `${picked[0].patient.name} and ${picked[1].patient.name} picked.`}</p>
          <span className="flex gap-2">
            <PButton variant="small" onClick={() => setPicked([])}>
              Clear
            </PButton>
            <PButton variant="primary" icon={Columns2} disabled={picked.length < 2} onClick={() => setComparing(true)}>
              Compare side by side
            </PButton>
          </span>
        </div>
      )}

      {files.data.length === 0 ? (
        <div className="apple-card rounded-[22px]">
          <EmptyBlock icon={ScanLine} title={filters.waiting ? 'Nothing is waiting' : filters.q || filters.tooth ? 'Nothing matches' : 'No X-rays yet'}>
            {filters.waiting ? 'A doctor has seen every X-ray.' : 'Open a patient, go to Documents and upload the X-ray. It then shows up here.'}
          </EmptyBlock>
        </div>
      ) : (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,270px),1fr))] gap-3">
          {files.data.map((scan) => (
            <li key={scan.id} className="apple-card flex flex-col gap-2 rounded-[22px] p-4">
              <div className="flex items-center gap-3">
                <Tile icon={scan.type === 'xray' ? ScanLine : scan.is_image ? Camera : FileText} tone={scan.type === 'xray' ? 'blue' : 'teal'} />
                <div className="min-w-0">
                  <p className="text-[14.5px] font-bold">{scan.kind_label ?? scan.type_label}</p>
                  <p className="text-[12.5px] text-[#6E6E73]">{toothText(scan.teeth) ?? 'No tooth marked'}</p>
                </div>
              </div>
              <Link href={scan.patient.url} className={cn('break-words rounded text-[14.5px] font-bold hover:text-[#0F766E] hover:underline', FOCUS)}>
                {scan.patient.name}
              </Link>
              <p className="break-all text-[12.5px] text-[#6E6E73]">{scan.name}</p>
              <p className="text-[12.5px] text-[#6E6E73]">{[scan.taken_on ? `Taken ${day(scan.taken_on)}` : null, scan.added_by ? `filed by ${scan.added_by}` : null].filter(Boolean).join(' · ')}</p>
              {scan.remarks.length > 0 && (
                <p className="rounded-2xl bg-[#EFF6FF] px-3 py-2 text-[12.5px] font-semibold text-[#1D4ED8]">
                  “{scan.remarks[0].text}”
                  <span className="block text-[12px] font-normal">{[scan.remarks[0].by, scan.remarks[0].at ? day(scan.remarks[0].at) : null].filter(Boolean).join(' · ')}{scan.remarks.length > 1 ? ` · ${scan.remarks.length - 1} earlier` : ''}</span>
                </p>
              )}
              <div className="flex flex-wrap gap-1.5">
                {scan.seen && <Chip tone="green">Seen by {scan.seen.by ?? 'a doctor'} · {day(scan.seen.on)}</Chip>}
                {scan.type === 'xray' && !scan.seen && <Chip tone="amber">Not seen by a doctor yet</Chip>}
                {!scan.ready && <Chip tone="amber">Safety check pending</Chip>}
              </div>
              <div className="mt-auto flex flex-wrap gap-1.5 pt-1">
                {scan.is_image && scan.view_url && (
                  <PButton variant="primary" onClick={() => setOpen(pictures.findIndex((picture) => picture.id === scan.id))}>
                    View
                  </PButton>
                )}
                {!scan.is_image && scan.view_url && (
                  <a href={scan.view_url} target="_blank" rel="noopener" className={BTN_PRIMARY}>
                    Open PDF
                  </a>
                )}
                {scan.review_url && (
                  <PButton variant="small" icon={Check} onClick={() => markSeen(scan.review_url as string)}>
                    I have seen it
                  </PButton>
                )}
                {scan.remark_url && (
                  <PButton variant="small" icon={MessageSquarePlus} onClick={() => setRemarking(scan)}>
                    Add remarks
                  </PButton>
                )}
                {scan.is_image && scan.view_url && (
                  <PButton variant="small" aria-pressed={isPicked(scan)} onClick={() => pick(scan)}>
                    {isPicked(scan) ? 'Picked ✓' : 'Compare'}
                  </PButton>
                )}
                {scan.download_url && (
                  <a href={scan.download_url} aria-label={`Download ${scan.name}`} className={BTN_SM}>
                    <Download className="h-4 w-4" aria-hidden="true" />
                  </a>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
      <Pages page={files.current_page} last={files.last_page} onPage={(page) => go({ page: page > 1 ? page : null })} />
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
    <PatientDialog
      title="Add remarks"
      description={[scan.patient.name, scan.kind_label ?? scan.type_label, toothText(scan.teeth)].filter(Boolean).join(' · ') + '. Earlier remarks stay as they are.'}
      icon={MessageSquarePlus}
      tone="blue"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} onClick={submit}>
            Save remarks
          </PButton>
        </>
      }
    >
      <Field label="What you see" htmlFor="scan-remark" error={problem}>
        <Textarea id="scan-remark" rows={4} maxLength={1000} value={text} onChange={(event) => setText(event.target.value)} />
      </Field>
    </PatientDialog>
  );
}

/** Shows one part of the page over the whole screen; Esc brings the page back. */
const fullScreen = (element: HTMLElement | null) => void element?.requestFullscreen?.();

/** Two pictures next to each other, the older one on the left. */
function Compare({ scans, onClose }: { scans: Scan[]; onClose: () => void }) {
  const frame = useRef<HTMLDivElement>(null);
  const ordered = [...scans].sort((a, b) => (a.taken_on ?? a.added_on ?? '').localeCompare(b.taken_on ?? b.added_on ?? ''));

  return (
    <PatientDialog
      title="Compare"
      description="Older picture on the left."
      icon={Columns2}
      tone="blue"
      size="wide"
      onClose={onClose}
      footer={
        <PButton icon={Maximize2} onClick={() => fullScreen(frame.current)}>
          Full screen
        </PButton>
      }
    >
      <div ref={frame} className="grid h-[62vh] grid-cols-2 gap-2 rounded-2xl bg-[#0B1220] p-2">
        {ordered.map((scan) => (
          <figure key={scan.id} className="flex min-h-0 flex-col gap-1">
            <img src={scan.view_url as string} alt={`${scan.type_label} of ${scan.patient.name}`} className="min-h-0 w-full flex-1 object-contain" />
            <figcaption className="text-center text-[12.5px] font-semibold text-white">
              {[scan.patient.name, scan.taken_on ? day(scan.taken_on) : null, toothText(scan.teeth)].filter(Boolean).join(' · ')}
              {scan.remarks[0] && <span className="block text-[12px] font-normal">“{scan.remarks[0].text}”</span>}
            </figcaption>
          </figure>
        ))}
      </div>
    </PatientDialog>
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
    <PatientDialog
      title={`${scan.patient.name} · ${scan.type_label}`}
      description={[toothText(scan.teeth), scan.added_on ? day(scan.added_on) : null].filter(Boolean).join(' · ')}
      icon={ScanLine}
      tone="blue"
      size="wide"
      onClose={onClose}
      footer={
        <div className="flex w-full flex-wrap items-center justify-between gap-2">
          <span className="flex items-center gap-1.5">
            <button type="button" className={ICON_BUTTON} aria-label="Previous picture" disabled={index <= 0} onClick={() => move(index - 1)}>
              <ChevronLeft className="h-4 w-4" aria-hidden="true" />
            </button>
            <span className="text-[13px] tabular-nums text-[#6E6E73]">
              {index + 1} of {scans.length}
            </span>
            <button type="button" className={ICON_BUTTON} aria-label="Next picture" disabled={index >= scans.length - 1} onClick={() => move(index + 1)}>
              <ChevronRight className="h-4 w-4" aria-hidden="true" />
            </button>
          </span>
          <span className="flex flex-wrap items-center gap-1.5">
            <button type="button" className={ICON_BUTTON} aria-label="Zoom out" disabled={zoom <= 1} onClick={() => setZoom((value) => Math.max(1, value - 0.5))}>
              <ZoomOut className="h-4 w-4" aria-hidden="true" />
            </button>
            <button type="button" className={ICON_BUTTON} aria-label="Zoom in" disabled={zoom >= 4} onClick={() => setZoom((value) => Math.min(4, value + 0.5))}>
              <ZoomIn className="h-4 w-4" aria-hidden="true" />
            </button>
            <button type="button" className={ICON_BUTTON} aria-label="Turn" onClick={() => setTurn((value) => (value + 90) % 360)}>
              <RotateCw className="h-4 w-4" aria-hidden="true" />
            </button>
            <button type="button" className={ICON_BUTTON} aria-label="Full screen" onClick={() => fullScreen(frame.current)}>
              <Maximize2 className="h-4 w-4" aria-hidden="true" />
            </button>
            {scan.review_url && (
              <PButton variant="primary" icon={Check} onClick={() => markSeen(scan.review_url as string)}>
                I have seen it
              </PButton>
            )}
          </span>
        </div>
      }
    >
      <div ref={frame} className="h-[62vh] overflow-auto rounded-2xl bg-[#0B1220]">
        <img src={scan.view_url as string} alt={`${scan.type_label} of ${scan.patient.name}`} className="mx-auto object-contain" style={{ width: `${zoom * 100}%`, height: `${zoom * 100}%`, maxWidth: 'none', transform: `rotate(${turn}deg)` }} />
      </div>
    </PatientDialog>
  );
}
