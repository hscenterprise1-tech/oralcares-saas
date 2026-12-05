import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Check, Download, FileText, ListChecks, Plus, Trash2 } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmSelect,
  CrmStatusPill,
  humanize,
  useCrmConfirm,
} from '@/pages/Company/design';
import { employeeDate } from '../employeeStatus';

/** The parts of a person's record shared between their own page and HR's view of them. */

export interface StaffDocumentRow {
  id: number;
  title: string;
  category: string;
  file_name: string;
  expires_on: string | null;
  expired: boolean;
  added: string | null;
}

export interface ChecklistRow {
  id: number;
  kind: 'joining' | 'exit';
  title: string;
  done: boolean;
}

const CATEGORIES = ['offer_letter', 'contract', 'identity', 'bank', 'education', 'policy', 'other'];

export function FieldError({ message }: { message?: string }) {
  return message ? <p className="mt-1 text-[12px] font-medium text-[#C0362C]">{message}</p> : null;
}

export function DocumentsCard({
  documents,
  uploadUrl,
  canRemove = false,
}: {
  documents: StaffDocumentRow[];
  uploadUrl: string;
  canRemove?: boolean;
}) {
  const [open, setOpen] = useState(false);
  const { confirm, dialog } = useCrmConfirm();
  const form = useForm<{ title: string; category: string; expires_on: string; file: File | null }>({
    title: '',
    category: 'offer_letter',
    expires_on: '',
    file: null,
  });

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    form.post(uploadUrl, {
      preserveScroll: true,
      forceFormData: true,
      onSuccess: () => {
        form.reset();
        setOpen(false);
      },
    });
  };

  const remove = (row: StaffDocumentRow) =>
    confirm({
      title: 'Remove this document?',
      description: `${row.title} will be deleted for good.`,
      confirmLabel: 'Remove',
      destructive: true,
      onConfirm: () => router.delete(`/company/people/documents/${row.id}`, { preserveScroll: true }),
    });

  return (
    <CrmCard className="p-5">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-[15px] font-semibold text-ovs-crm-text-primary">Documents</h2>
        <CrmButton size="sm" icon={Plus} onClick={() => setOpen(true)}>
          Add document
        </CrmButton>
      </div>

      {documents.length === 0 ? (
        <CrmEmpty compact icon={FileText} title="No documents yet" description="Offer letter, ID and bank proof are kept here." />
      ) : (
        <ul className="space-y-2">
          {documents.map((row) => (
            <li key={row.id} className="crm-row flex flex-wrap items-center gap-x-3 gap-y-1 rounded-[16px] px-3.5 py-3">
              <span className="min-w-0 flex-1 basis-[180px]">
                <span className="block break-words text-[13.5px] font-medium text-ovs-crm-text-primary">{row.title}</span>
                <span className="block text-[12px] text-ovs-crm-text-secondary">
                  {humanize(row.category)} · added {employeeDate(row.added)}
                </span>
              </span>
              {row.expires_on && (
                <CrmStatusPill tone={row.expired ? 'warn' : 'neutral'}>
                  {row.expired ? 'Expired' : 'Expires'} {employeeDate(row.expires_on)}
                </CrmStatusPill>
              )}
              <a
                href={`/company/people/documents/${row.id}`}
                className="inline-flex h-9 w-9 items-center justify-center rounded-full bg-white text-ovs-crm-text-primary shadow-ovs-crmCard"
                aria-label={`Download ${row.title}`}
              >
                <Download className="h-4 w-4" aria-hidden="true" />
              </a>
              {canRemove && (
                <button
                  type="button"
                  onClick={() => remove(row)}
                  className="inline-flex h-9 w-9 items-center justify-center rounded-full bg-white text-[#C0362C] shadow-ovs-crmCard"
                  aria-label={`Remove ${row.title}`}
                >
                  <Trash2 className="h-4 w-4" aria-hidden="true" />
                </button>
              )}
            </li>
          ))}
        </ul>
      )}

      <CrmModal
        open={open}
        onClose={() => setOpen(false)}
        title="Add a document"
        description="PDF, image or Word file, up to 10 MB."
        footer={
          <>
            <CrmButton onClick={() => setOpen(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="staff-document" disabled={form.processing}>
              Upload
            </CrmButton>
          </>
        }
      >
        <form id="staff-document" onSubmit={submit} className="flex flex-col gap-3.5">
          <CrmFormField label="Title" required>
            <CrmInput required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
            <FieldError message={form.errors.title} />
          </CrmFormField>
          <CrmFormField label="Kind" required>
            <CrmSelect value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
              {CATEGORIES.map((category) => (
                <option key={category} value={category}>
                  {humanize(category)}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
          <CrmFormField label="Expires on" hint="Only for papers that run out.">
            <CrmInput type="date" value={form.data.expires_on} onChange={(e) => form.setData('expires_on', e.target.value)} />
          </CrmFormField>
          <CrmFormField label="File" required>
            <CrmInput
              type="file"
              required
              accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
              onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
            />
            <FieldError message={form.errors.file} />
          </CrmFormField>
        </form>
      </CrmModal>

      {dialog}
    </CrmCard>
  );
}

export function ChecklistCard({
  items,
  kind,
  employeeId,
}: {
  items: ChecklistRow[];
  kind: 'joining' | 'exit';
  /** Given only to those who may change it; without it the list is read-only. */
  employeeId?: number;
}) {
  const [title, setTitle] = useState('');
  const rows = items.filter((item) => item.kind === kind);
  const done = rows.filter((item) => item.done).length;
  const heading = kind === 'joining' ? 'Joining checklist' : 'Exit checklist';

  const add = (event: React.FormEvent) => {
    event.preventDefault();
    router.post(`/company/people/employees/${employeeId}/checklist`, { kind, title }, { preserveScroll: true, onSuccess: () => setTitle('') });
  };

  return (
    <CrmCard className="p-5">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-[15px] font-semibold text-ovs-crm-text-primary">{heading}</h2>
        {rows.length > 0 && (
          <CrmStatusPill tone={done === rows.length ? 'good' : 'neutral'}>
            {done} of {rows.length} done
          </CrmStatusPill>
        )}
      </div>

      {rows.length === 0 ? (
        <CrmEmpty
          compact
          icon={ListChecks}
          title="Not started"
          description={kind === 'joining' ? 'The steps from offer letter to first week.' : 'The steps from resignation to relieving letter.'}
          action={
            employeeId ? (
              <CrmButton size="sm" onClick={() => router.post(`/company/people/employees/${employeeId}/checklist/start`, { kind }, { preserveScroll: true })}>
                Start {kind} checklist
              </CrmButton>
            ) : undefined
          }
        />
      ) : (
        <>
          <ul className="space-y-1.5">
            {rows.map((item) => (
              <li key={item.id}>
                <button
                  type="button"
                  disabled={!employeeId}
                  aria-pressed={item.done}
                  onClick={() => router.post(`/company/people/checklist/${item.id}/toggle`, {}, { preserveScroll: true })}
                  className="crm-row flex w-full items-center gap-3 rounded-[14px] px-3 py-2.5 text-left"
                >
                  <span
                    className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full ${item.done ? 'bg-[#2FA96B] text-white' : 'border-2 border-[#B9BFD0]'}`}
                  >
                    {item.done && <Check className="h-3 w-3" aria-hidden="true" />}
                  </span>
                  <span className={`text-[13px] ${item.done ? 'text-ovs-crm-text-muted line-through' : 'text-ovs-crm-text-primary'}`}>{item.title}</span>
                </button>
              </li>
            ))}
          </ul>
          {employeeId && (
            <form onSubmit={add} className="mt-3 flex gap-2">
              <CrmInput required placeholder="Add a step" aria-label={`Add a ${kind} step`} value={title} onChange={(e) => setTitle(e.target.value)} />
              <CrmButton type="submit" icon={Plus}>
                Add
              </CrmButton>
            </form>
          )}
        </>
      )}
    </CrmCard>
  );
}
