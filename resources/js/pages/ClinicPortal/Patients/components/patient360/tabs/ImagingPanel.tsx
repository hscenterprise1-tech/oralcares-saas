import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Columns2, Eye, Image as ImageIcon, MessageSquarePlus, Upload } from 'lucide-react';
import { BTN_SM, Chip, EmptyBlock, ErrorBlock, FOCUS, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { day } from '@/clinic/patients/records';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { Viewer } from './DocumentsTab';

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
 * The patient's X-rays and photos as a gallery, newest taken first, filtered by type or tooth. Two open side by side
 * to see what changed. Nothing is loaded until an image is opened (each opening is audited).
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
  const add = tools?.upload ? (
    <PButton variant="primary" icon={Upload} onClick={() => setUploading(true)}>
      Add image
    </PButton>
  ) : null;

  return (
    <SectionCard
      title="X-rays and photos"
      icon={ImageIcon}
      tone="blue"
      count={images.length || null}
      actions={
        <>
          {comparable.length >= 2 && (
            <PButton icon={Columns2} onClick={() => setComparing(true)}>
              Compare
            </PButton>
          )}
          {add}
        </>
      }
    >
      {(types.length > 1 || teeth.length > 1) && (
        <div className="mb-3 flex flex-wrap gap-2">
          {types.length > 1 && (
            <Select aria-label="Filter by type" value={type} onChange={(event) => setType(event.target.value)} options={[{ value: 'all', label: `All types (${images.length})` }, ...types.map((option) => ({ ...option, label: `${option.label} (${images.filter((image) => image.type === option.value).length})` }))]} />
          )}
          {teeth.length > 1 && <Select aria-label="Filter by tooth" value={tooth} onChange={(event) => setTooth(event.target.value)} options={[{ value: 'all', label: 'Any tooth' }, ...teeth.map((number) => ({ value: String(number), label: `Tooth ${number}` }))]} />}
        </div>
      )}
      {images.length === 0 ? (
        <EmptyBlock icon={ImageIcon} tone="blue" title="No X-ray or photo yet" action={add} />
      ) : shown.length === 0 ? (
        <EmptyBlock icon={ImageIcon} tone="slate" title="Nothing matches this filter" />
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {shown.map((image) => (
            <li key={image.id} className="flex min-w-0 flex-col overflow-hidden rounded-[18px] border border-[#E6EFED]">
              <button
                type="button"
                disabled={!image.ready || !image.preview_url}
                onClick={() => setViewing(image)}
                aria-label={`Open ${label(image)}, ${teethOf(image)}`}
                className={cn('relative grid h-28 place-items-center bg-gradient-to-br from-[#0F172A] to-[#1E293B] text-[#94A3B8] disabled:cursor-default', FOCUS)}
              >
                <ImageIcon className="h-9 w-9" aria-hidden="true" />
                <span className="absolute bottom-2 left-3 text-[12px] font-bold text-white">{day(image.taken_on) ?? 'Date not said'}</span>
                {!image.ready && <span className="absolute right-2 top-2 rounded-full bg-white px-2 py-0.5 text-[12px] font-bold text-[#334155]">Being checked</span>}
              </button>
              <div className="flex flex-1 flex-col gap-2 p-3">
                <p className="text-[14px] font-bold">{label(image)}</p>
                <div className="flex flex-wrap gap-1">
                  <Chip tone="teal">{teethOf(image)}</Chip>
                  {image.type === 'xray' && <Chip tone={image.seen ? 'green' : 'amber'}>{image.seen ? `Seen${image.seen.by ? ` by ${image.seen.by}` : ''}` : 'Not seen yet'}</Chip>}
                </div>
                <p className="text-[12px] text-[#6E6E73]">
                  {image.visit && (image.visit.url ? <a href={image.visit.url} className="font-bold text-[#0F766E] underline">Visit {image.visit.number}</a> : `Visit ${image.visit.number}`)}
                  {image.added_by ? `${image.visit ? ' · ' : ''}filed by ${image.added_by}` : ''}
                </p>
                {image.remarks.length > 0 && (
                  <ul className="space-y-1.5 rounded-2xl bg-[#F6F9F9] p-2.5">
                    {image.remarks.map((remark, index) => (
                      <li key={index} className="text-[12.5px]">
                        {remark.text}
                        <span className="block text-[12px] text-[#6E6E73]">{[remark.by, day(remark.at)].filter(Boolean).join(' · ')}</span>
                      </li>
                    ))}
                  </ul>
                )}
                <div className="mt-auto flex flex-wrap gap-1.5">
                  {image.ready && image.preview_url && (
                    <button type="button" onClick={() => setViewing(image)} className={BTN_SM}>
                      <Eye className="h-3.5 w-3.5" aria-hidden="true" /> Open
                    </button>
                  )}
                  {image.remark_url && (
                    <button type="button" onClick={() => setRemarking(image)} className={BTN_SM}>
                      <MessageSquarePlus className="h-3.5 w-3.5" aria-hidden="true" /> Remarks
                    </button>
                  )}
                </div>
              </div>
            </li>
          ))}
        </ul>
      )}
      {viewing && <Viewer title={`${label(viewing)} · ${teethOf(viewing)}`} description={`Taken ${day(viewing.taken_on) ?? '—'}`} src={viewing.preview_url ?? ''} download={viewing.download_url} onClose={() => setViewing(null)} />}
      {remarking && (
        <RemarkDialog
          image={remarking}
          onClose={() => setRemarking(null)}
          onDone={() => {
            setRemarking(null);
            onChanged();
          }}
        />
      )}
      {comparing && <Compare images={comparable} onClose={() => setComparing(false)} />}
      {uploading && tools?.upload && (
        <ImageUpload
          upload={tools.upload}
          onClose={() => setUploading(false)}
          onDone={() => {
            setUploading(false);
            onChanged();
          }}
        />
      )}
    </SectionCard>
  );
}

/** Two images side by side, earlier on the left: what changed, with each one's day and latest remark. */
function Compare({ images, onClose }: { images: ImageEntry[]; onClose: () => void }) {
  // Oldest taken first, so "earlier" and "later" default to the two newest images of the same tooth when there are any.
  const chronological = [...images].sort((a, b) => (a.taken_on ?? '').localeCompare(b.taken_on ?? '') || a.id - b.id);
  const newest = chronological[chronological.length - 1];
  const sameTooth = chronological.filter((image) => image.id !== newest.id && image.teeth.some((n) => newest.teeth.includes(n)));
  const [leftId, setLeftId] = useState(String((sameTooth[sameTooth.length - 1] ?? chronological[chronological.length - 2]).id));
  const [rightId, setRightId] = useState(String(newest.id));
  const options = chronological.map((image) => ({ value: String(image.id), label: `${day(image.taken_on)} · ${label(image)} · ${teethOf(image)}` }));

  return (
    <PatientDialog
      title="Compare two images"
      description="Earlier on the left, later on the right. Each opens only when this window does."
      icon={Columns2}
      tone="blue"
      size="wide"
      onClose={onClose}
      footer={
        <PButton variant="primary" onClick={onClose}>
          Close
        </PButton>
      }
    >
      <div className="grid gap-3 md:grid-cols-2">
        {[
          { id: 'earlier', title: 'Earlier', value: leftId, set: setLeftId },
          { id: 'later', title: 'Later', value: rightId, set: setRightId },
        ].map((side) => {
          const image = images.find((entry) => String(entry.id) === side.value);

          return (
            <div key={side.id} className="min-w-0 space-y-2">
              <Field label={side.title} htmlFor={`cmp-${side.id}`}>
                <Select id={`cmp-${side.id}`} value={side.value} onChange={(event) => side.set(event.target.value)} options={options} />
              </Field>
              {image && (
                <>
                  <div className="max-h-[50vh] overflow-auto rounded-[18px] bg-[#0F172A] p-2">
                    <img src={image.preview_url ?? ''} alt={`${side.title}: ${label(image)}, ${teethOf(image)}`} className="mx-auto block h-auto w-full" />
                  </div>
                  <p className="text-[12.5px] text-[#6E6E73]">
                    {day(image.taken_on)} · {label(image)} · {teethOf(image)}
                    {image.remarks[0] && <span className="mt-0.5 block text-[#1D1D1F]">“{image.remarks[0].text}”</span>}
                  </p>
                </>
              )}
            </div>
          );
        })}
      </div>
    </PatientDialog>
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
    <PatientDialog
      title="Add remarks"
      description={`${label(image)} · ${teethOf(image)} · taken ${day(image.taken_on) ?? '—'}. Earlier remarks stay as they are.`}
      icon={MessageSquarePlus}
      tone="teal"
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
      <Field label="What you see" htmlFor="img-remark" error={problem}>
        <Textarea id="img-remark" rows={4} maxLength={1000} value={text} onChange={(event) => setText(event.target.value)} placeholder="e.g. Radiolucency at the apex of 36" />
      </Field>
    </PatientDialog>
  );
}

/** Files an image through the same scanned, private upload the documents use. */
function ImageUpload({ upload, onClose, onDone }: { upload: NonNullable<NonNullable<ImagingTools>['upload']>; onClose: () => void; onDone: () => void }) {
  const [file, setFile] = useState<File | null>(null);
  const [type, setType] = useState(upload.types[0]?.value ?? 'intraoral_photo');
  const [kind, setKind] = useState('');
  const [taken, setTaken] = useState('');
  const [teeth, setTeeth] = useState('');
  const [remarks, setRemarks] = useState('');
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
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
    <PatientDialog
      title="Add an X-ray or photo"
      description={`A picture up to ${upload.max_mb} MB. It opens once the malware check passes.`}
      icon={Upload}
      tone="blue"
      size="lg"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} disabled={!file} onClick={submit}>
            File image
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      <label className="flex cursor-pointer flex-col items-center gap-1.5 rounded-[18px] border-2 border-dashed border-[#BFDBFE] bg-[#EFF6FF] px-4 py-6 text-center focus-within:ring-2 focus-within:ring-[#0EA5A4]">
        <Upload className="h-7 w-7 text-[#1D4ED8]" aria-hidden="true" />
        <span className="break-all text-[14px] font-bold">{file ? file.name : 'Choose a picture'}</span>
        <span className="text-[12px] text-[#6E6E73]">{upload.accept}</span>
        <input type="file" accept={upload.accept} className="sr-only" aria-label="Picture to file" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
      </label>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="What it is" htmlFor="img-type">
          <Select id="img-type" value={type} onChange={(event) => setType(event.target.value)} options={upload.types} />
        </Field>
        {type === 'xray' && (
          <Field label="Kind of X-ray" htmlFor="img-kind">
            <Select id="img-kind" value={kind} onChange={(event) => setKind(event.target.value)} options={[{ value: '', label: 'Not said' }, ...upload.kinds]} />
          </Field>
        )}
        <Field label="Taken on" htmlFor="img-taken" hint="Leave empty for today">
          <Input id="img-taken" type="date" value={taken} onChange={(event) => setTaken(event.target.value)} />
        </Field>
        <Field label="Teeth shown" htmlFor="img-teeth" hint="FDI numbers, e.g. 16, 46">
          <Input id="img-teeth" value={teeth} maxLength={120} onChange={(event) => setTeeth(event.target.value)} />
        </Field>
      </div>
      {upload.can_remark && (
        <Field label="Remarks (optional)" htmlFor="img-remarks">
          <Textarea id="img-remarks" rows={3} maxLength={1000} value={remarks} onChange={(event) => setRemarks(event.target.value)} />
        </Field>
      )}
    </PatientDialog>
  );
}
