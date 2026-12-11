import { useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { AlarmClock, Download, FileText, FolderOpen, Pencil, Plus, Search, Trash2, Users } from 'lucide-react';
import { clean, day, Pager, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button, buttonClasses, IconButton } from '@/clinic/ui/Button';
import { SearchPill } from '@/clinic/ui/colourful';
import { Checkbox, Field, Input, Select } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { PillTabs } from '@/clinic/ui/Tabs';
import { cn } from '@/lib/utils';

interface Doc {
  id: number;
  title: string;
  category: string;
  category_label: string;
  file_name: string;
  size_kb: number;
  expires_on: string | null;
  expired: boolean;
  expiring: boolean;
  staff_visible: boolean;
  added_by: string | null;
  download_url: string;
}

/** `DocumentLibraryController::index`: the server is the contract. */
interface Props {
  documents: PagedList<Doc>;
  categories: { key: string; label: string }[];
  expiring_count: number;
  filters: { category: string | null; q: string; expiring: boolean };
  can_manage: boolean;
  max_mb: number;
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const TONE: Record<string, string> = {
  licence: 'bg-cx-green-bg text-cx-green-ink',
  agreement: 'bg-cx-violet-bg text-cx-violet-ink',
  insurance: 'bg-[#E0EEFF] text-[#1D4ED8]',
  equipment: 'bg-cx-amber-bg text-cx-amber-ink',
  form: 'bg-[#E6F6F5] text-[#0F766E]',
  other: 'bg-[#EEF2F6] text-cx-text-2',
};

export default function DocumentsIndex(props: Props) {
  return (
    <ClinicPortalShell title="Documents">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ documents, categories, expiring_count, filters, can_manage, max_mb }: Props) {
  const [q, setQ] = useState(filters.q);
  const [editing, setEditing] = useState<Doc | 'new' | null>(null);
  const [removing, setRemoving] = useState<Doc | null>(null);
  const query = { category: filters.category, q: filters.q, expiring: filters.expiring ? 1 : null };
  const go = (next: Partial<typeof query>) => router.get(window.location.pathname, clean({ ...query, ...next }), { preserveState: true, preserveScroll: true });
  const find = (event: FormEvent) => {
    event.preventDefault();
    go({ q: q.trim() });
  };
  const filtered = Boolean(filters.category || filters.q || filters.expiring);

  return (
    <div className="w-full space-y-4 pb-10">
      <PageHeader
        className="mb-0"
        icon={FolderOpen}
        title="Documents"
        description={can_manage ? 'Your clinic’s licences, agreements and forms in one safe place.' : 'Papers the clinic has shared with its staff.'}
        actions={
          can_manage ? (
            <Button tone="primary" icon={Plus} onClick={() => setEditing('new')}>
              Add document
            </Button>
          ) : undefined
        }
      />

      {expiring_count > 0 && (
        <button
          type="button"
          onClick={() => go({ expiring: filters.expiring ? null : 1 })}
          aria-pressed={filters.expiring}
          className="flex w-full items-center gap-3 rounded-2xl border border-[#F4D7A1] bg-cx-amber-bg p-4 text-left text-cx-amber-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0B7A75]"
        >
          <AlarmClock className="h-5 w-5 shrink-0" aria-hidden="true" />
          <span className="min-w-0 flex-1 text-[13.5px] font-bold">
            {expiring_count} {expiring_count === 1 ? 'document has run out or runs' : 'documents have run out or run'} out within 30 days
          </span>
          <span className="shrink-0 text-[12.5px] font-semibold underline">{filters.expiring ? 'Show all' : 'Show'}</span>
        </button>
      )}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <PillTabs label="Kind" value={filters.category ?? 'all'} onChange={(key) => go({ category: key === 'all' ? null : key })} options={[{ key: 'all', label: 'All' }, ...categories]} />
        <form onSubmit={find} className="flex w-full gap-2 sm:w-auto">
          <SearchPill label="Document name" placeholder="Search a document…" value={q} onChange={setQ} className="min-w-0 sm:w-72" />
          <Button type="submit" tone="primary" icon={Search} className="!h-11 shrink-0">
            Find
          </Button>
        </form>
      </div>

      {documents.data.length === 0 ? (
        <section className={cn(SURFACE, 'p-6')}>
          <EmptyState title="No documents" description={filtered ? 'Nothing matches. Try another kind or name.' : can_manage ? 'Press “Add document” to upload your registration, licence or a blank form.' : 'Nothing has been shared with staff yet.'} />
        </section>
      ) : (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,270px),1fr))] gap-3">
          {documents.data.map((document) => (
            <li key={document.id} className={cn(SURFACE, 'flex flex-col gap-3 p-4')}>
              <div className="flex items-start gap-3">
                <span className={cn('grid h-11 w-11 shrink-0 place-items-center rounded-xl', TONE[document.category] ?? TONE.other)}>
                  <FileText className="h-5 w-5" aria-hidden="true" />
                </span>
                <div className="min-w-0 flex-1">
                  <h3 className="break-words text-[14.5px] font-bold text-cx-nav-ink">{document.title}</h3>
                  <p className="text-[12px] text-cx-text-2">
                    {document.category_label} · {document.size_kb} KB
                  </p>
                </div>
              </div>
              <div className="flex flex-wrap gap-1.5 text-[11.5px] font-semibold">
                {document.expires_on && (
                  <span className={cn('rounded-full px-2.5 py-0.5', document.expired ? 'bg-cx-rose-bg text-cx-rose-ink' : document.expiring ? 'bg-cx-amber-bg text-cx-amber-ink' : 'bg-[#EEF2F6] text-cx-text-2')}>
                    {document.expired ? 'Ran out ' : 'Valid till '}
                    {day(document.expires_on)}
                  </span>
                )}
                {can_manage && document.staff_visible && (
                  <span className="inline-flex items-center gap-1 rounded-full bg-[#E0EEFF] px-2.5 py-0.5 text-[#1D4ED8]">
                    <Users className="h-3 w-3" aria-hidden="true" />
                    Staff can see
                  </span>
                )}
              </div>
              <div className="mt-auto flex items-center gap-2">
                <a href={document.download_url} className={buttonClasses('secondary', 'sm')}>
                  <Download className="h-4 w-4" aria-hidden="true" />
                  Download
                </a>
                {can_manage && (
                  <span className="ml-auto flex gap-1">
                    <IconButton icon={Pencil} label={`Change ${document.title}`} onClick={() => setEditing(document)} />
                    <IconButton icon={Trash2} label={`Remove ${document.title}`} onClick={() => setRemoving(document)} />
                  </span>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
      <Pager page={documents} query={query} />

      {editing && <DocumentForm document={editing === 'new' ? null : editing} categories={categories} maxMb={max_mb} onClose={() => setEditing(null)} />}
      {removing && (
        <Modal
          open
          onOpenChange={(open) => !open && setRemoving(null)}
          title="Remove this document?"
          description={`“${removing.title}” will no longer show in the list.`}
          size="sm"
          footer={
            <>
              <Button tone="ghost" onClick={() => setRemoving(null)}>
                Keep it
              </Button>
              <Button tone="danger" onClick={() => router.delete(`${window.location.pathname}/${removing.id}`, { preserveScroll: true, onFinish: () => setRemoving(null) })}>
                Remove
              </Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">{removing.file_name}</p>
        </Modal>
      )}
    </div>
  );
}

function DocumentForm({ document, categories, maxMb, onClose }: { document: Doc | null; categories: Props['categories']; maxMb: number; onClose: () => void }) {
  const form = useForm<{ title: string; category: string; expires_on: string; staff_visible: boolean; file: File | null }>({
    title: document?.title ?? '',
    category: document?.category ?? 'licence',
    expires_on: document?.expires_on ?? '',
    staff_visible: document?.staff_visible ?? false,
    file: null,
  });
  const save = (event: FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, preserveState: true, onSuccess: onClose };
    if (document) {
      form.put(`${window.location.pathname}/${document.id}`, options);
    } else {
      form.post(window.location.pathname, { ...options, forceFormData: true });
    }
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title={document ? 'Change document' : 'Add document'}
      size="md"
      footer={
        <>
          <Button tone="ghost" onClick={onClose}>
            Cancel
          </Button>
          <Button tone="primary" type="submit" form="document-form" loading={form.processing}>
            Save
          </Button>
        </>
      }
    >
      <form id="document-form" onSubmit={save} className="grid gap-4 sm:grid-cols-2">
        {!document && (
          <Field label="File" htmlFor="document-file" required error={form.errors.file} hint={`PDF, photo, Word or Excel, up to ${maxMb} MB`} className="sm:col-span-2">
            <input
              id="document-file"
              type="file"
              required
              accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx"
              onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)}
              className="block w-full text-[13px] text-cx-nav-ink file:mr-3 file:h-10 file:rounded-full file:border-0 file:bg-[#E6F6F5] file:px-4 file:text-[13px] file:font-semibold file:text-[#0F766E]"
            />
          </Field>
        )}
        <Field label="Name" htmlFor="document-title" required error={form.errors.title} className="sm:col-span-2">
          <Input id="document-title" required maxLength={160} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} placeholder="For example: Clinic registration certificate" />
        </Field>
        <Field label="Kind" htmlFor="document-category" error={form.errors.category}>
          <Select id="document-category" value={form.data.category} onChange={(event) => form.setData('category', event.target.value)} options={categories.map((category) => ({ value: category.key, label: category.label }))} />
        </Field>
        <Field label="Valid till" htmlFor="document-expiry" error={form.errors.expires_on} hint="Leave empty if it never runs out">
          <Input id="document-expiry" type="date" value={form.data.expires_on} onChange={(event) => form.setData('expires_on', event.target.value)} />
        </Field>
        <div className="sm:col-span-2">
          <Checkbox checked={form.data.staff_visible} onCheckedChange={(checked) => form.setData('staff_visible', checked)} label="Staff can see this" description="Leave off for anything only you should open." />
        </div>
      </form>
    </Modal>
  );
}
