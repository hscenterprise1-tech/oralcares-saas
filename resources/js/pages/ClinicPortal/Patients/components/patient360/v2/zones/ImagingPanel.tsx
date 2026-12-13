import { useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Columns2, Eye, Image as ImageIcon, MessageSquarePlus, Upload } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { cn } from '@/lib/utils';
import { BTN_SM, Card, Chips, Empty, FOCUS, Pill, day } from '../ui';

/** One X-ray or photo as the record keeps it (`ImageRecord::row`, plus `remark_url` where this reader may write remarks). */
export type ImageEntry = {
  id: number;
  name: string;
  type: string;
  type_label: string;
  kind: string | null;
  kind_label: string | null;
  taken_on: string | null;
  teeth: number[];
  remarks: { text: string; by: string | null; at: string | null }[];
  seen: { by: string | null; on: string } | null;
  visit: { number: string; url: string | null } | null;
  added_by: string | null;
  ready: boolean;
  is_image: boolean;
  preview_url: string | null;
  download_url: string | null;
  remark_url?: string | null;
};
export type ImagingTools = {
  upload: { url: string; types: { value: string; label: string }[]; kinds: { value: string; label: string }[]; max_mb: number; accept: string; can_remark: boolean } | null;
  can_remark: boolean;
} | null;

const label = (image: ImageEntry) => image.kind_label ?? image.type_label;
const teethOf = (image: ImageEntry) => (image.teeth.length > 0 ? `Tooth ${image.teeth.join(', ')}` : 'No tooth chosen');

/**
 * The patient's X-rays and photos as a history: newest taken first, filtered by tooth or type, each with the day it was taken,
 * the visit it belongs to and what the doctors said. Two images open side by side to see what changed. Nothing is loaded until
 * an image is opened (each opening is audited), so a long history costs nothing to scroll.
 */
export function ImagingPanel({ images, tools, onChanged }: { images: ImageEntry[]; tools: ImagingTools; onChanged: () => void }) {
  const [type, setType] = useState('all');
  const [tooth, setTooth] = useState('all');
  const [viewing, setViewing] = useState<ImageEntry | null>(null);
  const [remarking, setRemarking] = useState<ImageEntry | null>(null);
  const [comparing, setComparing] = useState(false);
  const [uploading, setUploading] = useState(false);

  const types = useMemo(() => Array.from(new Set(images.map((image) => image.type))).map((key) => ({ value: key, label: images.find((image) => image.type === key)!.type_label })), [images]);
  const teeth = useMemo(() => Array.from(new Set(images.flatMap((image) => image.teeth))).sort((a, b) => a - b), [images]);
  const shown = images.filter((image) => (type === 'all' || image.type === type) && (tooth === 'all' || image.teeth.includes(Number(tooth))));
  const comparable = images.filter((image) => image.ready && image.is_image);

  return (
    <Card
      title="X-rays and photos"
      caption={images.length > 0 ? `${images.length} on record, newest taken first` : 'Nothing filed yet'}
      icon={ImageIcon}
      tone="blue"
      action={
        <span className="flex items-center gap-1.5">
          {comparable.length >= 2 && <button type="button" onClick={() => setComparing(true)} className={BTN_SM}><Columns2 className="h-3.5 w-3.5" aria-hidden="true" />Compare</button>}
          {tools?.upload && <button type="button" onClick={() => setUploading(true)} className={BTN_SM}><Upload className="h-3.5 w-3.5" aria-hidden="true" />Add image</button>}
        </span>
      }
    >
      {images.length === 0 ? <Empty>No X-ray or photo is filed for this patient yet.</Empty> : (
        <div className="flex flex-col gap-3">
          <div className="flex flex-col gap-1.5">
            {types.length > 1 && <Chips label="Filter by type" value={type} onChange={setType} options={[{ value: 'all', label: 'All', count: images.length }, ...types.map((option) => ({ ...option, count: images.filter((image) => image.type === option.value).length }))]} />}
            {teeth.length > 1 && <Chips label="Filter by tooth" value={tooth} onChange={setTooth} options={[{ value: 'all', label: 'Any tooth' }, ...teeth.map((number) => ({ value: String(number), label: `Tooth ${number}` }))]} />}
          </div>
          {shown.length === 0 ? <Empty>Nothing matches this filter.</Empty> : (
            <ul className="flex flex-col gap-2">
              {shown.map((image) => (
                <li key={image.id} className="rounded-2xl border border-[#E6EDF7] bg-white p-3">
                  <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="text-[13.5px] font-bold text-cx-nav-ink">{label(image)} <span className="font-medium text-cx-text-2">· {teethOf(image)}</span></p>
                      <p className="text-[12px] text-cx-text-2">
                        Taken {day(image.taken_on) ?? '—'}
                        {image.visit && <> · {image.visit.url ? <a href={image.visit.url} className="font-semibold text-[#0B7A75] underline">Visit {image.visit.number}</a> : `Visit ${image.visit.number}`}</>}
                        {image.added_by ? ` · filed by ${image.added_by}` : ''}
                      </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-1.5">
                      {image.type === 'xray' && (image.seen ? <Pill tone="mint">Seen{image.seen.by ? ` by ${image.seen.by}` : ''}</Pill> : <Pill tone="amber">Not seen yet</Pill>)}
                      {!image.ready && <Pill tone="slate">Being checked</Pill>}
                      {image.ready && image.preview_url && <button type="button" onClick={() => setViewing(image)} className={BTN_SM}><Eye className="h-3.5 w-3.5" aria-hidden="true" />Open</button>}
                      {image.remark_url && <button type="button" onClick={() => setRemarking(image)} className={BTN_SM}><MessageSquarePlus className="h-3.5 w-3.5" aria-hidden="true" />Add remarks</button>}
                    </div>
                  </div>
                  {image.remarks.length > 0 && (
                    <ul className="mt-2 flex flex-col gap-1.5 border-t border-[#EEF2F7] pt-2">
                      {image.remarks.map((remark, index) => (
                        <li key={index} className="text-[12.5px]">
                          <span className="text-cx-nav-ink">{remark.text}</span>
                          <span className="block text-[11.5px] text-cx-text-3">{[remark.by, day(remark.at)].filter(Boolean).join(' · ')}</span>
                        </li>
                      ))}
                    </ul>
                  )}
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
      {viewing && <Viewer image={viewing} onClose={() => setViewing(null)} />}
      {remarking && <RemarkDialog image={remarking} onClose={() => setRemarking(null)} onDone={() => { setRemarking(null); onChanged(); }} />}
      {comparing && <Compare images={comparable} onClose={() => setComparing(false)} />}
      {uploading && tools?.upload && <UploadDialog upload={tools.upload} onClose={() => setUploading(false)} onDone={() => { setUploading(false); onChanged(); }} />}
    </Card>
  );
}

/** One image opened in the page with zoom. It loads through the authenticated route, never a public link. */
function Viewer({ image, onClose }: { image: ImageEntry; onClose: () => void }) {
  const [zoom, setZoom] = useState(1);
  const [failed, setFailed] = useState(false);

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title={`${label(image)} · ${teethOf(image)}`}
      description={`Taken ${day(image.taken_on) ?? '—'}`}
      size="xl"
      footer={
        <>
          <Button tone="ghost" onClick={() => setZoom((z) => Math.max(0.5, z - 0.25))}>Zoom out</Button>
          <Button tone="ghost" onClick={() => setZoom(1)}>Fit</Button>
          <Button tone="ghost" onClick={() => setZoom((z) => Math.min(4, z + 0.25))}>Zoom in</Button>
          {image.download_url && <a href={image.download_url} className={BTN_SM}>Download</a>}
          <Button tone="primary" onClick={onClose}>Close</Button>
        </>
      }
    >
      <div className="max-h-[70vh] overflow-auto rounded-2xl bg-slate-900 p-2">
        {failed ? <p role="alert" className="p-6 text-center text-[13px] text-white">This image could not be opened.</p> : (
          <img src={image.preview_url ?? ''} alt={`${label(image)}, ${teethOf(image)}`} onError={() => setFailed(true)} style={{ width: `${zoom * 100}%`, maxWidth: 'none' }} className="mx-auto block h-auto" />
        )}
      </div>
    </Modal>
  );
}

/** Two images side by side, earlier on the left: what changed between them, with each one's day and latest remark. */
function Compare({ images, onClose }: { images: ImageEntry[]; onClose: () => void }) {
  // Oldest taken first, so "earlier" and "later" default to the two newest images of the same tooth when there are any.
  const chronological = [...images].sort((a, b) => (a.taken_on ?? '').localeCompare(b.taken_on ?? '') || a.id - b.id);
  const newest = chronological[chronological.length - 1];
  const sameTooth = chronological.filter((image) => image.id !== newest.id && image.teeth.some((n) => newest.teeth.includes(n)));
  const [leftId, setLeftId] = useState(String((sameTooth[sameTooth.length - 1] ?? chronological[chronological.length - 2]).id));
  const [rightId, setRightId] = useState(String(newest.id));
  const options = chronological.map((image) => ({ value: String(image.id), label: `${day(image.taken_on)} · ${label(image)} · ${teethOf(image)}` }));
  const sides = [images.find((image) => String(image.id) === leftId), images.find((image) => String(image.id) === rightId)];

  return (
    <Modal open onOpenChange={(open) => !open && onClose()} title="Compare two images" description="Earlier on the left, later on the right. Each opens only when this window does." size="xl" footer={<Button tone="primary" onClick={onClose}>Close</Button>}>
      <div className="grid gap-3 md:grid-cols-2">
        {[
          { id: 'earlier', title: 'Earlier', value: leftId, set: setLeftId, image: sides[0] },
          { id: 'later', title: 'Later', value: rightId, set: setRightId, image: sides[1] },
        ].map((side) => (
          <div key={side.id} className="flex min-w-0 flex-col gap-2">
            <Field label={side.title} htmlFor={`cmp-${side.id}`}>
              <Select id={`cmp-${side.id}`} value={side.value} onChange={(event) => side.set(event.target.value)} options={options} />
            </Field>
            {side.image && (
              <>
                <div className="max-h-[52vh] overflow-auto rounded-2xl bg-slate-900 p-2">
                  <img src={side.image.preview_url ?? ''} alt={`${side.title}: ${label(side.image)}, ${teethOf(side.image)}`} className="mx-auto block h-auto w-full" />
                </div>
                <p className="text-[12px] text-cx-text-2">
                  {day(side.image.taken_on)} · {label(side.image)} · {teethOf(side.image)}
                  {side.image.remarks[0] ? <span className="mt-0.5 block text-cx-nav-ink">“{side.image.remarks[0].text}”</span> : null}
                </p>
              </>
            )}
          </div>
        ))}
      </div>
    </Modal>
  );
}

/** A doctor's remark is added to what is already written; an earlier remark is never edited or removed. */
function RemarkDialog({ image, onClose, onDone }: { image: ImageEntry; onClose: () => void; onDone: () => void }) {
  const [text, setText] = useState('');
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const submit = () => {
    if (text.trim().length < 3) {
      setProblem('Write what you see on this image.');

      return;
    }
    router.post(image.remark_url!, { remarks: text.trim() } as never, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'The remark was not saved.'),
      onSuccess: onDone,
    });
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title="Add remarks"
      description={`${label(image)} · ${teethOf(image)} · taken ${day(image.taken_on) ?? '—'}. Earlier remarks stay as they are.`}
      size="md"
      footer={<><Button tone="ghost" onClick={onClose}>Cancel</Button><Button tone="primary" loading={busy} onClick={submit}>Save remarks</Button></>}
    >
      <Field label="What you see" htmlFor="img-remark" error={problem}>
        <Textarea id="img-remark" rows={4} maxLength={1000} value={text} onChange={(event) => setText(event.target.value)} placeholder="e.g. Radiolucency at the apex of 36" />
      </Field>
    </Modal>
  );
}

/** Files an image against the patient through the same scanned, private upload the documents tab uses. */
function UploadDialog({ upload, onClose, onDone }: { upload: NonNullable<NonNullable<ImagingTools>['upload']>; onClose: () => void; onDone: () => void }) {
  const [file, setFile] = useState<File | null>(null);
  const [type, setType] = useState(upload.types[0]?.value ?? 'intraoral_photo');
  const [kind, setKind] = useState('');
  const [taken, setTaken] = useState('');
  const [teeth, setTeeth] = useState('');
  const [remarks, setRemarks] = useState('');
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const input = useRef<HTMLInputElement | null>(null);
  const submit = () => {
    if (!file) {
      return;
    }
    if (file.size > upload.max_mb * 1024 * 1024) {
      setProblem(`The file is larger than ${upload.max_mb} MB.`);

      return;
    }
    const toothNumbers = teeth.split(/[\s,]+/).filter(Boolean).map(Number);
    if (toothNumbers.some((n) => !Number.isInteger(n) || n < 11 || n > 85)) {
      setProblem('Tooth numbers must be FDI numbers such as 16 or 46, separated by commas.');

      return;
    }
    router.post(
      upload.url,
      {
        document: file,
        document_type: type,
        title: file.name,
        image_kind: type === 'xray' && kind ? kind : undefined,
        taken_on: taken || undefined,
        tooth_numbers: toothNumbers.length ? toothNumbers : undefined,
        remarks: upload.can_remark && remarks.trim() ? remarks.trim() : undefined,
      } as never,
      {
        preserveScroll: true,
        preserveState: true,
        forceFormData: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'The image was not filed.'),
        onSuccess: onDone,
      },
    );
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title="Add an X-ray or photo"
      description={`A picture up to ${upload.max_mb} MB. It opens once the malware check passes.`}
      size="md"
      footer={<><Button tone="ghost" onClick={onClose}>Cancel</Button><Button tone="primary" loading={busy} disabled={!file} onClick={submit}>File image</Button></>}
    >
      <div className="space-y-3">
        <button type="button" onClick={() => input.current?.click()} className={cn('flex w-full flex-col items-center gap-1 rounded-2xl border-2 border-dashed border-[#D9DCF7] bg-cx-blue-bg/40 px-4 py-6 text-[13px] text-cx-text-2', FOCUS)}>
          <Upload className="h-6 w-6 text-cx-blue-ink" aria-hidden="true" />
          <span className="font-semibold text-cx-nav-ink">{file ? file.name : 'Choose a picture'}</span>
          <span className="text-[12px]">{upload.accept}</span>
        </button>
        <input ref={input} type="file" accept={upload.accept} className="sr-only" aria-label="Picture to file" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="What it is" htmlFor="img-type"><Select id="img-type" value={type} onChange={(event) => setType(event.target.value)} options={upload.types} /></Field>
          {type === 'xray' && (
            <Field label="Kind of X-ray" htmlFor="img-kind"><Select id="img-kind" value={kind} onChange={(event) => setKind(event.target.value)} options={[{ value: '', label: 'Not said' }, ...upload.kinds]} /></Field>
          )}
          <Field label="Taken on" htmlFor="img-taken" hint="Leave empty for today"><Input id="img-taken" type="date" value={taken} onChange={(event) => setTaken(event.target.value)} /></Field>
          <Field label="Teeth shown" htmlFor="img-teeth" hint="FDI numbers, e.g. 16, 46"><Input id="img-teeth" value={teeth} maxLength={120} onChange={(event) => setTeeth(event.target.value)} /></Field>
        </div>
        {upload.can_remark && (
          <Field label="Remarks (optional)" htmlFor="img-remarks"><Textarea id="img-remarks" rows={3} maxLength={1000} value={remarks} onChange={(event) => setRemarks(event.target.value)} /></Field>
        )}
        {problem && <p role="alert" className="text-[12.5px] font-medium text-cx-rose-ink">{problem}</p>}
      </div>
    </Modal>
  );
}
