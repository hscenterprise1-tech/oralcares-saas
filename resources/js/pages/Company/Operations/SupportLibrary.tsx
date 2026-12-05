import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { BookOpen, Copy, MessageSquare, Plus } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmPageHead,
  CrmSelect,
  CrmTextarea,
  useCrmConfirm,
} from '@/pages/Company/design';
import { CustomerSuccessShell } from '@/pages/Company/CustomerSuccess/components/CustomerSuccessShell';
import { FieldError } from '@/pages/Company/People/components/RecordSections';

interface Item {
  id: number;
  kind: 'reply' | 'article';
  title: string;
  category: string | null;
  body: string;
}

const blank = { kind: 'reply', title: '', category: '', body: '' };

export default function SupportLibrary({ items, can }: { items: Item[]; can: { manage: boolean } }) {
  const [editing, setEditing] = useState<Item | 'new' | null>(null);
  const [search, setSearch] = useState('');
  const { confirm, dialog } = useCrmConfirm();
  const form = useForm(blank);

  const shown = items.filter((item) => `${item.title} ${item.category ?? ''} ${item.body}`.toLowerCase().includes(search.toLowerCase()));

  const open = (item: Item | 'new') => {
    form.clearErrors();
    form.setData(item === 'new' ? blank : { kind: item.kind, title: item.title, category: item.category ?? '', body: item.body });
    setEditing(item);
  };

  const save = (event: React.FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: () => setEditing(null) };

    if (editing && editing !== 'new') {
      form.put(`/company/support/library/${editing.id}`, options);
    } else {
      form.post('/company/support/library', options);
    }
  };

  const remove = (item: Item) =>
    confirm({
      title: 'Remove this entry?',
      description: `${item.title} will be deleted for good.`,
      confirmLabel: 'Remove',
      destructive: true,
      onConfirm: () => router.delete(`/company/support/library/${item.id}`, { preserveScroll: true }),
    });

  const column = (kind: Item['kind'], heading: string, empty: string) => {
    const rows = shown.filter((item) => item.kind === kind);
    const Icon = kind === 'reply' ? MessageSquare : BookOpen;

    return (
      <CrmCard className="p-5">
        <h2 className="mb-3 text-[15px] font-semibold text-ovs-crm-text-primary">{heading}</h2>
        {rows.length === 0 ? (
          <CrmEmpty compact icon={Icon} title={search ? 'Nothing matches' : empty} />
        ) : (
          <ul className="space-y-2">
            {rows.map((item) => (
              <li key={item.id} className="crm-row rounded-[16px] px-4 py-3">
                <p className="break-words text-[13.5px] font-semibold text-ovs-crm-text-primary">{item.title}</p>
                {item.category && <p className="text-[12px] text-ovs-crm-text-muted">{item.category}</p>}
                <p className="mt-1 whitespace-pre-line break-words text-[13px] text-ovs-crm-text-secondary">{item.body}</p>
                <div className="mt-2 flex flex-wrap gap-2">
                  <CrmButton size="sm" icon={Copy} onClick={() => navigator.clipboard?.writeText(item.body)}>
                    Copy
                  </CrmButton>
                  {can.manage && (
                    <>
                      <CrmButton size="sm" onClick={() => open(item)}>
                        Edit
                      </CrmButton>
                      <CrmButton size="sm" onClick={() => remove(item)}>
                        Remove
                      </CrmButton>
                    </>
                  )}
                </div>
              </li>
            ))}
          </ul>
        )}
      </CrmCard>
    );
  };

  return (
    <CustomerSuccessShell title="Support library">
      <CrmPageHead
        eyebrow="Support"
        title="Replies and help articles"
        back={{ href: '/company/support', label: 'All tickets' }}
        actions={
          <>
            <CrmInput type="search" aria-label="Search the library" placeholder="Search" value={search} onChange={(e) => setSearch(e.target.value)} className="w-52" />
            {can.manage && (
              <CrmButton tone="primary" icon={Plus} onClick={() => open('new')}>
                Add entry
              </CrmButton>
            )}
          </>
        }
      />

      <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
        {column('reply', 'Ready replies', 'No ready replies yet')}
        {column('article', 'Help articles', 'No articles yet')}
      </div>

      <CrmModal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title={editing === 'new' ? 'Add entry' : 'Edit entry'}
        footer={
          <>
            <CrmButton onClick={() => setEditing(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="library-form" disabled={form.processing}>
              Save
            </CrmButton>
          </>
        }
      >
        <form id="library-form" onSubmit={save} className="flex flex-col gap-3.5">
          <CrmFormField label="Kind" required>
            <CrmSelect value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
              <option value="reply">Ready reply</option>
              <option value="article">Help article</option>
            </CrmSelect>
          </CrmFormField>
          <CrmFormField label="Title" required>
            <CrmInput required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
            <FieldError message={form.errors.title} />
          </CrmFormField>
          <CrmFormField label="Topic">
            <CrmInput value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
          </CrmFormField>
          <CrmFormField label="Text" required>
            <CrmTextarea rows={8} required value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
            <FieldError message={form.errors.body} />
          </CrmFormField>
        </form>
      </CrmModal>
      {dialog}
    </CustomerSuccessShell>
  );
}
