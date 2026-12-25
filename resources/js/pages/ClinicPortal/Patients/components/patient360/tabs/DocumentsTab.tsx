import { useState } from 'react';
import { router } from '@inertiajs/react';
import { AlertTriangle, ChevronRight, Download, Eye, FileImage, FileSignature, FileText, FlaskConical, History, Paperclip, Pill, Printer, Trash2, Upload, Wrench, ZoomIn, ZoomOut, type LucideIcon } from 'lucide-react';
import { ClinicHttpError, requestJson } from '@/clinic/http';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { BTN_SM, Chip, EmptyBlock, ErrorBlock, FOCUS, Notice, PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { day, humanize, Loading, Pages, Records, Segments, type Column } from '@/clinic/patients/records';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';
import type { DentalPayload } from './dentalTypes';
import type { ConsentRow, ConsentsPayload, DocumentRow } from './documentTypes';
import { ImagingPanel } from './ImagingPanel';

type Paged<T> = { data: T[]; meta: { page: number; last_page: number; total: number } };
type Upload = { url: string; types: { value: string; label: string }[]; max_mb: number; accept: string };
type DocumentsPage = Paged<DocumentRow> & { upload: Upload | null };
type InvestigationRow = {
  id: number;
  name: string;
  category: string;
  status: string;
  order_number: string | null;
  date: string | null;
  practitioner?: string | null;
  result?: { summary: string | null; values: { name: string; value: string; unit?: string; flag?: string }[]; is_abnormal: boolean; final: boolean; review_note: string | null } | null;
  attachments?: { name: string; url: string }[];
};
type Governance = { request: string; direct: string } | null;

const ORDER: Record<string, [string, Tone]> = {
  ordered: ['Ordered', 'slate'],
  collected: ['Sample collected', 'blue'],
  resulted: ['Result in, not reviewed', 'amber'],
  reviewed: ['Reviewed', 'green'],
  result_in: ['Result in', 'teal'],
  cancelled: ['Cancelled', 'slate'],
};

function sizeOf(bytes: number | null): string | null {
  if (!bytes) {
    return null;
  }

  return bytes > 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

const isImage = (document: DocumentRow) => /image|jpg|jpeg|png|webp/i.test(document.file_type);

type Part = 'all' | 'documents' | 'imaging' | 'investigations' | 'consents';
const PARTS: Record<Part, string> = { all: 'All reports', documents: 'Files', imaging: 'X-rays and photos', investigations: 'Reports', consents: 'Consents' };

/**
 * The patient's reports and files in one list, then the same things by kind: the files, the reports of what was
 * ordered, and what they agreed to. A dentist also gets the X-rays and photos here (`imagingEndpoint`, the dental record).
 */
export function DocumentsTab({ props, sections, imagingEndpoint }: { props: Patient360Props; sections: string[]; imagingEndpoint: string | null }) {
  const { endpoints } = props;
  const parts = (Object.keys(PARTS) as Part[]).filter((part) => (part === 'imaging' ? Boolean(imagingEndpoint) : part === 'all' ? sections.includes('documents') && Boolean(endpoints.documents) : sections.includes(part) && Boolean(endpoints[part])));
  const [part, setPart] = useState<Part>(parts[0] ?? 'documents');
  const governance = endpoints.governance_request && endpoints.governance_direct ? { request: endpoints.governance_request, direct: endpoints.governance_direct } : null;

  return (
    <div className="space-y-4">
      <Segments label="Show" value={part} onChange={setPart} options={parts.map((key) => ({ key, label: PARTS[key] }))} />
      {part === 'all' && endpoints.documents && <Everything endpoint={endpoints.documents} />}
      {part === 'imaging' && imagingEndpoint && <Imaging endpoint={imagingEndpoint} />}
      {part === 'documents' && endpoints.documents && <Files endpoint={endpoints.documents} governance={governance} />}
      {part === 'investigations' && endpoints.investigations && <Reports endpoint={endpoints.investigations} />}
      {part === 'consents' && endpoints.consents && <Consents endpoint={endpoints.consents} />}
    </div>
  );
}

type FeedFile = { id: number; name: string; type: string; size: number | null; status: string; preview_url: string | null; download_url: string | null };
type FeedEntry = {
  key: string;
  source: string;
  kind: 'report' | 'file' | 'prescription' | 'lab_case';
  title: string;
  subtitle: string;
  date: string | null;
  status: { label: string; tone: Tone };
  visit: { number: string | null; url: string | null } | null;
  teeth: number[];
  summary: string | null;
  values: { name: string; value: string; unit?: string; flag?: string }[];
  abnormal: boolean;
  review_note: string | null;
  files: FeedFile[];
  versions: { label: string; at: string | null; summary?: string | null; abnormal?: boolean }[];
  url: string | null;
};
type FeedPage = Paged<FeedEntry> & { counts: Record<string, number>; sources: { key: string; label: string; count: number }[]; upload: Upload | null };

const SOURCE_LOOK: Record<string, { icon: LucideIcon; tone: Tone }> = {
  xray: { icon: FileImage, tone: 'violet' },
  lab: { icon: FlaskConical, tone: 'teal' },
  dental_lab: { icon: Wrench, tone: 'amber' },
  prescription: { icon: Pill, tone: 'rose' },
  clinical: { icon: FileText, tone: 'blue' },
  other: { icon: Paperclip, tone: 'slate' },
};

const isImageFile = (file: FeedFile) => /^(jpe?g|png|webp)$/i.test(file.type);

/**
 * Everything on file that reads like a report or a document, newest first: X-rays and their reports, lab reports, the
 * dental lab's cases, prescriptions, clinical files and other papers. Each entry says what it is, where it came from, its
 * date and state, the visit and teeth it belongs to, opens its files and shows its earlier versions. The list is the
 * server's (`PatientReportsFeed`): a kind this member may not read is not in it.
 */
function Everything({ endpoint }: { endpoint: string }) {
  const [page, setPage] = useState(1);
  const [source, setSource] = useState('all');
  const [uploading, setUploading] = useState(false);
  const [viewing, setViewing] = useState<{ file: FeedFile; entry: FeedEntry } | null>(null);
  const state = useEndpoint<FeedPage>(endpoint, { feed: 1, ...(source !== 'all' ? { source } : {}), ...(page > 1 ? { page } : {}) });
  const data = state.data;
  const total = data ? Object.values(data.counts).reduce((sum, count) => sum + count, 0) : undefined;
  const upload = data?.upload ? (
    <PButton variant="primary" icon={Upload} onClick={() => setUploading(true)}>
      Upload file
    </PButton>
  ) : null;

  return (
    <SectionCard title="Reports and documents" icon={FileText} tone="blue" count={total} caption="Every report and file, with where it came from" actions={upload ?? undefined}>
      {data && data.sources.some((item) => item.count > 0) && (
        <div className="mb-3">
          <Segments
            label="Kind"
            value={source}
            onChange={(next) => {
              setSource(next);
              setPage(1);
            }}
            options={[{ key: 'all', label: 'All', count: total }, ...data.sources.filter((item) => item.count > 0).map((item) => ({ key: item.key, label: item.label, count: item.count }))]}
          />
        </div>
      )}
      {!data ? (
        <Loading error={state.error} onRetry={state.reload} />
      ) : data.data.length === 0 ? (
        <EmptyBlock icon={FileText} tone="blue" title={source === 'all' ? 'Nothing on file yet' : 'Nothing of this kind'} action={upload}>
          X-rays, lab reports, prescriptions and uploaded files appear here as they are made.
        </EmptyBlock>
      ) : (
        <ul className={cn('space-y-3', state.loading && 'opacity-60')}>
          {data.data.map((entry) => (
            <FeedCard key={entry.key} entry={entry} onView={(file) => setViewing({ file, entry })} />
          ))}
        </ul>
      )}
      {data && <Pages page={data.meta.page} last={data.meta.last_page} onPage={setPage} busy={state.loading} />}
      {viewing && viewing.file.preview_url && (
        <Viewer
          title={viewing.file.name}
          description={[viewing.entry.subtitle, day(viewing.entry.date), viewing.entry.teeth.length ? `Teeth ${viewing.entry.teeth.join(', ')}` : null].filter(Boolean).join(' · ')}
          src={viewing.file.preview_url}
          download={viewing.file.download_url}
          onClose={() => setViewing(null)}
        />
      )}
      {uploading && data?.upload && (
        <UploadDialog
          upload={data.upload}
          onClose={() => setUploading(false)}
          onDone={() => {
            setUploading(false);
            void state.reload();
          }}
        />
      )}
    </SectionCard>
  );
}

function FeedCard({ entry, onView }: { entry: FeedEntry; onView: (file: FeedFile) => void }) {
  const look = SOURCE_LOOK[entry.source] ?? SOURCE_LOOK.other;
  const Icon = look.icon;
  const [open, setOpen] = useState(false);
  const hasMore = entry.values.length > 0 || entry.versions.length > 0 || Boolean(entry.review_note);

  return (
    <li className="min-w-0 rounded-[20px] border border-[#E6EFED] bg-white p-3.5">
      <div className="flex items-start gap-3">
        <span aria-hidden="true" className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-[13px] bg-gradient-to-br text-white', TILE_OF[look.tone])}>
          <Icon className="h-5 w-5" />
        </span>
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
            <p className="min-w-0 break-words text-[14.5px] font-bold leading-5">{entry.title}</p>
            <Chip tone={entry.status.tone}>{entry.status.label}</Chip>
          </div>
          {entry.subtitle && <p className="mt-0.5 break-words text-[12.5px] leading-4 text-[#6E6E73]">{entry.subtitle}</p>}
          <div className="mt-2 flex flex-wrap items-center gap-1.5">
            <Chip tone={look.tone}>{SOURCE_NAME[entry.source] ?? 'Other'}</Chip>
            {day(entry.date) && <span className="text-[12px] font-semibold text-[#475569]">{day(entry.date)}</span>}
            {entry.visit &&
              (entry.visit.url ? (
                <a href={entry.visit.url} className={cn('inline-flex min-h-8 items-center gap-0.5 rounded-full px-2 text-[12px] font-bold text-[#0F766E] underline-offset-2 hover:underline', FOCUS)}>
                  {entry.visit.number ? `Visit ${entry.visit.number}` : 'Visit'}
                  <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
                </a>
              ) : (
                entry.visit.number && <span className="text-[12px] text-[#6E6E73]">Visit {entry.visit.number}</span>
              ))}
            {entry.teeth.length > 0 && <Chip tone="teal">Teeth {entry.teeth.join(', ')}</Chip>}
            {entry.abnormal && (
              <Chip tone="rose">
                <AlertTriangle className="h-3 w-3" aria-hidden="true" /> Abnormal
              </Chip>
            )}
          </div>
        </div>
      </div>

      {entry.summary && <p className="mt-2.5 whitespace-pre-line break-words text-[13.5px] leading-5 text-[#1D1D1F]">{entry.summary}</p>}

      {entry.files.length > 0 && (
        <ul className="mt-2.5 space-y-1.5">
          {entry.files.map((file) => (
            <li key={`${file.id}-${file.name}`} className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1.5 rounded-[14px] bg-[#F5F8F7] px-3 py-2">
              <FileText className="h-4 w-4 shrink-0 text-[#475569]" aria-hidden="true" />
              <span className="min-w-0 flex-1 basis-40 break-all text-[13px] font-semibold">{file.name}</span>
              <span className="text-[12px] text-[#6E6E73]">{[file.type, sizeOf(file.size)].filter(Boolean).join(' · ')}</span>
              {file.preview_url ? (
                <button type="button" className={cn(BTN_SM, 'min-h-10')} onClick={() => (isImageFile(file) ? onView(file) : window.open(file.preview_url!, '_blank', 'noopener'))}>
                  <Eye className="h-3.5 w-3.5" aria-hidden="true" /> View
                </button>
              ) : (
                file.status !== 'clean' && <Chip tone="amber">Being scanned</Chip>
              )}
              {file.download_url && (
                <a href={file.download_url} className={cn(BTN_SM, 'min-h-10 w-10 px-0')} aria-label={`Download ${file.name}`}>
                  <Download className="h-3.5 w-3.5" aria-hidden="true" />
                </a>
              )}
            </li>
          ))}
        </ul>
      )}

      {(hasMore || entry.url) && (
        <div className="mt-2.5 flex flex-wrap items-center gap-2">
          {hasMore && (
            <button type="button" aria-expanded={open} onClick={() => setOpen((value) => !value)} className={cn(BTN_SM, 'min-h-10')}>
              <History className="h-3.5 w-3.5" aria-hidden="true" />
              {entry.kind === 'lab_case' ? `Steps (${entry.versions.length})` : entry.versions.length > 0 ? `Details and earlier versions (${entry.versions.length})` : 'Details'}
            </button>
          )}
          {entry.url && (
            <a href={entry.url} className={cn(BTN_SM, 'min-h-10')}>
              Open the order
            </a>
          )}
        </div>
      )}
      {open && (
        <div className="mt-2 space-y-2 rounded-[14px] bg-[#F8FAFC] p-3 text-[13px]">
          {entry.values.length > 0 && (
            <ul className="space-y-0.5">
              {entry.values.map((value, index) => (
                <li key={`${value.name}-${index}`} className="flex flex-wrap justify-between gap-2">
                  <span className="font-semibold">{value.name}</span>
                  <span>{[value.value, value.unit, value.flag].filter(Boolean).join(' ')}</span>
                </li>
              ))}
            </ul>
          )}
          {entry.review_note && <p className="text-[#475569]">Doctor&apos;s note: {entry.review_note}</p>}
          {entry.versions.length > 0 && (
            <ol className="space-y-1.5 border-l-2 border-[#CBD5E1] pl-3">
              {entry.versions.map((version, index) => (
                <li key={`${version.label}-${index}`}>
                  <p className="font-semibold">
                    {version.label}
                    {day(version.at) ? ` · ${day(version.at)}` : ''}
                  </p>
                  {version.summary && <p className="whitespace-pre-line break-words text-[#475569]">{version.summary}</p>}
                </li>
              ))}
            </ol>
          )}
        </div>
      )}
    </li>
  );
}

const SOURCE_NAME: Record<string, string> = { xray: 'X-ray', lab: 'Lab report', dental_lab: 'Dental lab', prescription: 'Prescription', clinical: 'Clinical file', other: 'Other' };
const TILE_OF: Record<Tone, string> = {
  teal: 'from-[#0F766E] to-[#0891B2]',
  blue: 'from-[#2563EB] to-[#4F46E5]',
  violet: 'from-[#7C3AED] to-[#5B21B6]',
  amber: 'from-[#D97706] to-[#B45309]',
  rose: 'from-[#E11D48] to-[#BE185D]',
  green: 'from-[#059669] to-[#047857]',
  slate: 'from-[#475569] to-[#334155]',
};

function Imaging({ endpoint }: { endpoint: string }) {
  const state = useEndpoint<DentalPayload>(endpoint);

  if (!state.data) {
    return (
      <SectionCard title="X-rays and photos" icon={FileImage} tone="blue">
        <Loading error={state.error} onRetry={state.reload} />
      </SectionCard>
    );
  }

  return <ImagingPanel images={state.data.images ?? []} tools={state.data.imaging_tools ?? null} onChanged={() => void state.reload()} />;
}

function Files({ endpoint, governance }: { endpoint: string; governance: Governance }) {
  const [page, setPage] = useState(1);
  const [category, setCategory] = useState('all');
  const [uploading, setUploading] = useState(false);
  const [removing, setRemoving] = useState<DocumentRow | null>(null);
  const [viewing, setViewing] = useState<DocumentRow | null>(null);
  const state = useEndpoint<DocumentsPage>(endpoint, page > 1 ? { page } : undefined);
  const all = state.data?.data ?? [];
  const rows = all.filter((document) => category === 'all' || document.category === category);
  const categories = Array.from(new Set(all.map((document) => document.category)));
  const upload = state.data?.upload ? (
    <PButton variant="primary" icon={Upload} onClick={() => setUploading(true)}>
      Upload file
    </PButton>
  ) : null;

  return (
    <SectionCard title="Files" icon={FileText} tone="blue" count={state.data?.meta.total} caption="Each file is scanned for malware before anyone can open it" actions={upload ?? undefined}>
      {categories.length > 1 && (
        <div role="group" aria-label="Category" className="mb-3 flex flex-wrap gap-1.5">
          {['all', ...categories].map((value) => (
            <button
              key={value}
              type="button"
              aria-pressed={category === value}
              onClick={() => setCategory(value)}
              className={cn('inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 text-[13px] font-bold', FOCUS, category === value ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7E4] text-[#1D1D1F] hover:bg-[#F0FDFA]')}
            >
              {value === 'all' ? 'All' : value}
              <span className={category === value ? 'text-white/80' : 'text-[#6E6E73]'}>{value === 'all' ? all.length : all.filter((document) => document.category === value).length}</span>
            </button>
          ))}
        </div>
      )}
      {!state.data ? (
        <Loading error={state.error} onRetry={state.reload} />
      ) : rows.length === 0 ? (
        <EmptyBlock icon={FileText} tone="blue" title={category === 'all' ? 'No files yet' : 'No files in this category'} action={upload}>
          Reports, X-rays, ID proofs and signed forms are kept here.
        </EmptyBlock>
      ) : (
        <ul className={cn('grid gap-3 sm:grid-cols-2 xl:grid-cols-4', state.loading && 'opacity-60')}>
          {rows.map((document) => (
            <li key={document.id} className="flex min-w-0 flex-col overflow-hidden rounded-[18px] border border-[#E6EFED]">
              <button
                type="button"
                disabled={!document.preview_url}
                onClick={() => (isImage(document) ? setViewing(document) : window.open(document.preview_url!, '_blank', 'noopener'))}
                aria-label={`Open ${document.name}`}
                className={cn('relative grid h-28 place-items-center disabled:cursor-default', FOCUS, isImage(document) ? 'bg-gradient-to-br from-[#F5F3FF] to-[#EDE9FE] text-[#6D28D9]' : 'bg-gradient-to-br from-[#EFF6FF] to-[#DBEAFE] text-[#1D4ED8]')}
              >
                {isImage(document) ? <FileImage className="h-9 w-9" aria-hidden="true" /> : <FileText className="h-9 w-9" aria-hidden="true" />}
                <span className="absolute bottom-2 right-2 rounded-full bg-white px-2 py-0.5 text-[12px] font-bold uppercase">{document.file_type.split('/').pop()?.slice(0, 4)}</span>
                {document.status !== 'clean' && document.status !== 'cleared' && <span className="absolute left-2 top-2 rounded-full bg-[#FFFBEB] px-2 py-0.5 text-[12px] font-bold text-[#B45309]">{humanize(document.status)}</span>}
              </button>
              <div className="flex flex-1 flex-col gap-2 p-3">
                <p className="line-clamp-2 break-words text-[13.5px] font-bold">{document.name}</p>
                <p className="text-[12px] text-[#6E6E73]">{[day(document.date), sizeOf(document.size)].filter(Boolean).join(' · ')}</p>
                <p className="text-[12px] text-[#6E6E73]">{[document.uploaded_by, document.source].filter(Boolean).join(' · ')}</p>
                <div className="flex flex-wrap gap-1">
                  <Chip tone={isImage(document) ? 'violet' : 'blue'}>{document.category}</Chip>
                  {(document.teeth ?? []).length > 0 && <Chip tone="teal">Teeth {document.teeth!.join(', ')}</Chip>}
                </div>
                <div className="mt-auto flex flex-wrap gap-1.5 pt-1">
                  {document.preview_url && (
                    <button type="button" className={BTN_SM} onClick={() => (isImage(document) ? setViewing(document) : window.open(document.preview_url!, '_blank', 'noopener'))}>
                      <Eye className="h-3.5 w-3.5" aria-hidden="true" /> View
                    </button>
                  )}
                  {document.download_url && (
                    <a href={document.download_url} className={cn(BTN_SM, 'w-9 px-0')} aria-label={`Download ${document.name}`}>
                      <Download className="h-3.5 w-3.5" aria-hidden="true" />
                    </a>
                  )}
                  {document.remove_mode && governance && (
                    <button type="button" className={cn(BTN_SM, 'text-[#BE123C]')} onClick={() => setRemoving(document)}>
                      <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                      {document.remove_mode === 'direct' ? 'Remove' : 'Ask to remove'}
                    </button>
                  )}
                </div>
              </div>
            </li>
          ))}
        </ul>
      )}
      {state.data && <Pages page={state.data.meta.page} last={state.data.meta.last_page} onPage={setPage} busy={state.loading} />}
      {viewing && <Viewer title={viewing.name} description={[viewing.category, day(viewing.date), (viewing.teeth ?? []).length ? `Teeth ${viewing.teeth!.join(', ')}` : null, viewing.source].filter(Boolean).join(' · ')} src={viewing.preview_url ?? ''} download={viewing.download_url} onClose={() => setViewing(null)} />}
      {uploading && state.data?.upload && (
        <UploadDialog
          upload={state.data.upload}
          onClose={() => setUploading(false)}
          onDone={() => {
            setUploading(false);
            void state.reload();
          }}
        />
      )}
      {removing && governance && removing.remove_mode && (
        <RemoveDialog
          document={removing}
          mode={removing.remove_mode}
          governance={governance}
          onClose={() => setRemoving(null)}
          onDone={() => {
            setRemoving(null);
            void state.reload();
          }}
        />
      )}
    </SectionCard>
  );
}

/** A picture opened in the page with zoom. It loads through the authenticated route, never a public link. */
export function Viewer({ title, description, src, download, onClose }: { title: string; description?: string; src: string; download: string | null; onClose: () => void }) {
  const [zoom, setZoom] = useState(1);
  const [failed, setFailed] = useState(false);

  return (
    <PatientDialog
      title={title}
      description={description}
      icon={FileImage}
      tone="violet"
      size="wide"
      onClose={onClose}
      footer={
        <>
          <PButton variant="small" icon={ZoomOut} className="mr-1" onClick={() => setZoom((value) => Math.max(0.5, value - 0.25))}>
            Smaller
          </PButton>
          <PButton variant="small" onClick={() => setZoom(1)}>
            Fit
          </PButton>
          <PButton variant="small" icon={ZoomIn} className="mr-auto" onClick={() => setZoom((value) => Math.min(4, value + 0.25))}>
            Larger
          </PButton>
          {download && (
            <a href={download} className={BTN_SM}>
              <Download className="h-3.5 w-3.5" aria-hidden="true" /> Download
            </a>
          )}
          <PButton variant="primary" onClick={onClose}>
            Close
          </PButton>
        </>
      }
    >
      <div className="max-h-[68vh] overflow-auto rounded-[18px] bg-[#0F172A] p-2">
        {failed ? (
          <p role="alert" className="p-8 text-center text-[13.5px] font-semibold text-white">
            This image could not be opened.
          </p>
        ) : (
          <img src={src} alt={title} onError={() => setFailed(true)} style={{ width: `${zoom * 100}%`, maxWidth: 'none' }} className="mx-auto block h-auto" />
        )}
      </div>
    </PatientDialog>
  );
}

function UploadDialog({ upload, onClose, onDone }: { upload: Upload; onClose: () => void; onDone: () => void }) {
  const [file, setFile] = useState<File | null>(null);
  const [type, setType] = useState(upload.types[0]?.value ?? 'other');
  const [title, setTitle] = useState('');
  const [teeth, setTeeth] = useState('');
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
    router.post(upload.url, { document: file, document_type: type, title: title.trim() || null, tooth_numbers: toothNumbers.length ? toothNumbers : undefined } as never, {
      preserveScroll: true,
      preserveState: true,
      forceFormData: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'The file was not uploaded.'),
      onSuccess: onDone,
    });
  };

  return (
    <PatientDialog
      title="Upload a file"
      description={`PDF or image, up to ${upload.max_mb} MB. It opens once the malware check passes.`}
      icon={Upload}
      tone="blue"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} disabled={!file} onClick={submit}>
            Upload
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      <label className="flex cursor-pointer flex-col items-center gap-1.5 rounded-[18px] border-2 border-dashed border-[#BFDBFE] bg-[#EFF6FF] px-4 py-7 text-center focus-within:ring-2 focus-within:ring-[#0EA5A4]">
        <Upload className="h-7 w-7 text-[#1D4ED8]" aria-hidden="true" />
        <span className="break-all text-[14px] font-bold">{file ? file.name : 'Choose a file'}</span>
        <span className="text-[12px] text-[#6E6E73]">{file ? sizeOf(file.size) : upload.accept}</span>
        <input type="file" accept={upload.accept} className="sr-only" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
      </label>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Type" htmlFor="up-type">
          <Select id="up-type" value={type} onChange={(event) => setType(event.target.value)} options={upload.types} />
        </Field>
        <Field label="Title (optional)" htmlFor="up-title">
          <Input id="up-title" value={title} maxLength={255} onChange={(event) => setTitle(event.target.value)} />
        </Field>
      </div>
      {['xray', 'intraoral_photo', 'before_photo', 'after_photo'].includes(type) && (
        <Field label="Teeth shown (optional)" htmlFor="up-teeth" hint="FDI numbers, e.g. 16, 46">
          <Input id="up-teeth" value={teeth} maxLength={120} onChange={(event) => setTeeth(event.target.value)} />
        </Field>
      )}
    </PatientDialog>
  );
}

/** Removing a document is governed: the owner removes it (the file is kept for audit), anyone else asks. */
function RemoveDialog({ document, mode, governance, onClose, onDone }: { document: DocumentRow; mode: 'direct' | 'request'; governance: { request: string; direct: string }; onClose: () => void; onDone: () => void }) {
  const stepUp = useOwnerModeStepUp();
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);

  return (
    <>
      <PatientDialog
        title={mode === 'direct' ? 'Remove document' : 'Ask to remove document'}
        description={`${document.name}. It leaves the patient’s record; the removal and its reason are kept.`}
        icon={Trash2}
        tone="rose"
        size="sm"
        busy={stepUp.busy}
        onClose={onClose}
        footer={
          <>
            <PButton variant="ghost" onClick={onClose} disabled={stepUp.busy}>
              Cancel
            </PButton>
            <PButton
              variant="danger"
              disabled={reason.trim().length < 10}
              loading={stepUp.busy}
              onClick={() =>
                stepUp.submit({
                  method: 'post',
                  url: mode === 'direct' ? governance.direct : governance.request,
                  data: { action: 'document.remove', target_id: document.id, reason: reason.trim(), payload: {} },
                  onSuccess: onDone,
                  onError: (errors) => setError(Object.values(errors as Record<string, string>)[0] ?? 'Not done.'),
                })
              }
            >
              {mode === 'direct' ? 'Remove' : 'Send to the owner'}
            </PButton>
          </>
        }
      >
        {error && <ErrorBlock>{error}</ErrorBlock>}
        <Field label="Reason" htmlFor="doc-remove-reason" required hint="At least 10 characters.">
          <Input id="doc-remove-reason" value={reason} maxLength={500} onChange={(event) => setReason(event.target.value)} />
        </Field>
      </PatientDialog>
      {stepUp.dialog}
    </>
  );
}

function Reports({ endpoint }: { endpoint: string }) {
  const [pending, setPending] = useState(false);
  const state = useEndpoint<Paged<InvestigationRow>>(endpoint, pending ? { status: 'pending' } : undefined);

  const columns: Column<InvestigationRow>[] = [
    { key: 'name', label: 'Investigation', head: true, cell: (row) => row.name },
    { key: 'ordered', label: 'Ordered', cell: (row) => [day(row.date), row.practitioner, row.category].filter(Boolean).join(' · ') || '—' },
    {
      key: 'result',
      label: 'Result',
      optional: (row) => !row.result,
      cell: (row) =>
        row.result ? (
          <span className="text-[13px]">
            {row.result.summary && <span className="block">{row.result.summary}</span>}
            {row.result.values.length > 0 && (
              <span className="block text-[#6E6E73]">{row.result.values.map((value) => `${value.name}: ${value.value}${value.unit ? ` ${value.unit}` : ''}${value.flag ? ` (${value.flag})` : ''}`).join(' · ')}</span>
            )}
          </span>
        ) : (
          '—'
        ),
    },
    {
      key: 'status',
      label: 'Status',
      cell: (row) => {
        const [label, tone] = ORDER[row.status] ?? [humanize(row.status), 'slate' as Tone];

        return (
          <span className="flex flex-wrap gap-1">
            <Chip tone={tone}>{label}</Chip>
            {row.result?.is_abnormal && <Chip tone="rose">Abnormal</Chip>}
          </span>
        );
      },
    },
  ];

  return (
    <SectionCard
      title="Reports and investigations"
      icon={FlaskConical}
      tone="violet"
      actions={
        <button type="button" aria-pressed={pending} onClick={() => setPending((value) => !value)} className={cn(BTN_SM, pending && 'border-transparent bg-[#F5F3FF] text-[#6D28D9]')}>
          Awaited only
        </button>
      }
    >
      {!state.data ? (
        <Loading error={state.error} onRetry={state.reload} />
      ) : state.data.data.length === 0 ? (
        <EmptyBlock icon={FlaskConical} tone="violet" title={pending ? 'Nothing is awaited' : 'No investigations'} />
      ) : (
        <Records
          label="Investigations"
          rows={state.data.data}
          columns={columns}
          rowKey={(row) => row.id}
          busy={state.loading}
          actions={(row) =>
            (row.attachments ?? []).map((file) => (
              <a key={file.url} href={file.url} target="_blank" rel="noopener" className={BTN_SM}>
                <FileText className="h-3.5 w-3.5" aria-hidden="true" /> {file.name}
              </a>
            ))
          }
        />
      )}
    </SectionCard>
  );
}

function failureMessage(failure: unknown): string {
  const body = failure instanceof ClinicHttpError ? (failure.body as { message?: string; errors?: Record<string, string[]> } | null) : null;

  return Object.values(body?.errors ?? {})[0]?.[0] ?? body?.message ?? 'Not saved.';
}

function Consents({ endpoint }: { endpoint: string }) {
  const state = useEndpoint<ConsentsPayload>(endpoint);
  const [recording, setRecording] = useState(false);
  const [revoking, setRevoking] = useState<ConsentRow | null>(null);
  const label = (key: string) => state.data?.options.find((option) => option.key === key)?.label ?? humanize(key);
  const data = state.data;
  const done = () => {
    setRecording(false);
    setRevoking(null);
    void state.reload();
  };

  return (
    <SectionCard
      title="Consents"
      icon={FileSignature}
      tone="amber"
      caption="Each purpose is agreed to, and withdrawn, on its own"
      actions={
        data?.can_manage ? (
          <>
            <a href={`${endpoint}/print`} target="_blank" rel="noopener" className={BTN_SM}>
              <Printer className="h-3.5 w-3.5" aria-hidden="true" /> Print form
            </a>
            <PButton variant="primary" onClick={() => setRecording(true)}>
              Record consent
            </PButton>
          </>
        ) : undefined
      }
    >
      {!data ? (
        <Loading error={state.error} onRetry={state.reload} />
      ) : data.data.length === 0 ? (
        <EmptyBlock icon={FileSignature} tone="amber" title="No consent recorded">
          Record treatment, message and data consent separately.
        </EmptyBlock>
      ) : (
        <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
          {data.data.map((row) => (
            <li key={row.id} className="flex min-w-0 flex-col gap-2 rounded-[18px] border border-[#E6EFED] p-3.5">
              <div className="flex items-start justify-between gap-2">
                <p className="text-[14.5px] font-bold">{label(row.type)}</p>
                <Chip tone={row.status === 'revoked' ? 'slate' : row.status === 'granted' ? 'green' : 'amber'}>{row.status === 'revoked' ? 'Withdrawn' : humanize(row.status)}</Chip>
              </div>
              <p className="text-[12.5px] text-[#6E6E73]">{[row.method ? humanize(row.method) : null, row.captured_by, day(row.captured_at), row.version ? `version ${row.version}` : null].filter(Boolean).join(' · ')}</p>
              {row.revoked_at && <p className="text-[12.5px] font-semibold text-[#BE123C]">Withdrawn {day(row.revoked_at)}{row.revocation_reason ? `: ${row.revocation_reason}` : ''}</p>}
              {data.can_manage && row.status !== 'revoked' && (
                <div className="mt-auto">
                  <PButton variant="small" onClick={() => setRevoking(row)}>
                    Withdraw
                  </PButton>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      {recording && data && <RecordConsentDialog payload={data} endpoint={endpoint} onClose={() => setRecording(false)} onDone={done} />}
      {revoking && <RevokeDialog row={revoking} label={label(revoking.type)} endpoint={endpoint} onClose={() => setRevoking(null)} onDone={done} />}
    </SectionCard>
  );
}

function RecordConsentDialog({ payload, endpoint, onClose, onDone }: { payload: ConsentsPayload; endpoint: string; onClose: () => void; onDone: () => void }) {
  const [type, setType] = useState(payload.options[0]?.key ?? '');
  const [method, setMethod] = useState(payload.methods.includes('written') ? 'written' : (payload.methods[0] ?? ''));
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const option = payload.options.find((item) => item.key === type);

  const save = () => {
    setBusy(true);
    requestJson('POST', endpoint, { body: { type, method, version: option?.version ?? null, text: option?.text ?? null } })
      .then(onDone)
      .catch((failure) => setError(failureMessage(failure)))
      .finally(() => setBusy(false));
  };

  return (
    <PatientDialog
      title="Record consent"
      description="For this purpose only, with the text the patient agreed to."
      icon={FileSignature}
      tone="amber"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} disabled={!type || !method} onClick={save}>
            Record
          </PButton>
        </>
      }
    >
      {error && <ErrorBlock>{error}</ErrorBlock>}
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Purpose" htmlFor="consent-type">
          <Select id="consent-type" value={type} onChange={(event) => setType(event.target.value)} options={payload.options.map((item) => ({ value: item.key, label: item.label }))} />
        </Field>
        <Field label="How it was given" htmlFor="consent-method">
          <Select id="consent-method" value={method} onChange={(event) => setMethod(event.target.value)} options={payload.methods.map((value) => ({ value, label: humanize(value) }))} />
        </Field>
      </div>
      {option?.text && <p className="max-h-52 overflow-y-auto whitespace-pre-line rounded-2xl bg-[#F6F9F9] px-3.5 py-3 text-[13px]">{option.text}</p>}
    </PatientDialog>
  );
}

function RevokeDialog({ row, label, endpoint, onClose, onDone }: { row: ConsentRow; label: string; endpoint: string; onClose: () => void; onDone: () => void }) {
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const save = () => {
    setBusy(true);
    requestJson('POST', `${endpoint}/${row.id}/revoke`, { body: { reason: reason.trim() } })
      .then(onDone)
      .catch((failure) => setError(failureMessage(failure)))
      .finally(() => setBusy(false));
  };

  return (
    <PatientDialog
      title={`Withdraw: ${label}`}
      description="The consent stays on record, marked withdrawn with the reason."
      icon={FileSignature}
      tone="rose"
      size="sm"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Back
          </PButton>
          <PButton variant="danger" loading={busy} disabled={reason.trim().length < 3} onClick={save}>
            Withdraw
          </PButton>
        </>
      }
    >
      {error && <ErrorBlock>{error}</ErrorBlock>}
      <Notice tone="amber">Messages or treatment that need this consent stop relying on it from now.</Notice>
      <Field label="Reason" htmlFor="consent-reason" required>
        <Input id="consent-reason" value={reason} maxLength={500} onChange={(event) => setReason(event.target.value)} />
      </Field>
    </PatientDialog>
  );
}
