import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Megaphone, Pin, Plus } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmDataState,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmPageHead,
  CrmStatusPill,
  CrmTextarea,
  useCrmConfirm,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';
import { FieldError } from './components/RecordSections';
import { employeeDate } from './employeeStatus';

interface Notice {
  id: number;
  title: string;
  body: string;
  pinned: boolean;
  by: string | null;
  published: string | null;
  expires_on: string | null;
  expired: boolean;
}

const blank = { title: '', body: '', pinned: false, expires_on: '' };

export default function Announcements({ announcements, can }: { announcements: Notice[]; can: { manage: boolean } }) {
  const [writing, setWriting] = useState<Notice | 'new' | null>(null);
  const { confirm, dialog } = useCrmConfirm();
  const form = useForm(blank);

  const open = (notice: Notice | 'new') => {
    form.clearErrors();
    form.setData(notice === 'new' ? blank : { title: notice.title, body: notice.body, pinned: notice.pinned, expires_on: notice.expires_on ?? '' });
    setWriting(notice);
  };

  const publish = (event: React.FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: () => setWriting(null) };

    if (writing && writing !== 'new') {
      form.put(`/company/people/announcements/${writing.id}`, options);
    } else {
      form.post('/company/people/announcements', options);
    }
  };

  const remove = (notice: Notice) =>
    confirm({
      title: 'Remove this announcement?',
      description: `"${notice.title}" disappears for everyone.`,
      confirmLabel: 'Remove',
      destructive: true,
      onConfirm: () => router.delete(`/company/people/announcements/${notice.id}`, { preserveScroll: true }),
    });

  return (
    <PeopleShell title="Announcements">
      <CrmPageHead
        eyebrow="People"
        title="Announcements"
        description="Notices everyone in the company reads on their own page."
        actions={
          can.manage ? (
            <CrmButton tone="primary" icon={Plus} onClick={() => open('new')}>
              New announcement
            </CrmButton>
          ) : undefined
        }
      />

      {announcements.length === 0 ? (
        <CrmDataState kind="empty" icon={Megaphone} title="Nothing announced yet" description="Holidays, policy changes and company news go here." />
      ) : (
        <div className="space-y-3">
          {announcements.map((notice) => (
            <CrmCard key={notice.id} className="p-5">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <h2 className="flex min-w-0 items-center gap-1.5 break-words text-[15px] font-semibold text-ovs-crm-text-primary">
                  {notice.pinned && <Pin className="h-4 w-4 shrink-0 text-[#C25A8A]" aria-label="Pinned" />}
                  {notice.title}
                </h2>
                {notice.expired && <CrmStatusPill tone="neutral">Expired</CrmStatusPill>}
              </div>
              <p className="mt-2 whitespace-pre-line break-words text-[13.5px] text-ovs-crm-text-secondary">{notice.body}</p>
              <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                <p className="text-[12px] text-ovs-crm-text-muted">
                  {[notice.by, employeeDate(notice.published), notice.expires_on && `until ${employeeDate(notice.expires_on)}`].filter(Boolean).join(' · ')}
                </p>
                {can.manage && (
                  <div className="flex gap-2">
                    <CrmButton size="sm" onClick={() => open(notice)}>
                      Edit
                    </CrmButton>
                    <CrmButton size="sm" onClick={() => remove(notice)}>
                      Remove
                    </CrmButton>
                  </div>
                )}
              </div>
            </CrmCard>
          ))}
        </div>
      )}

      <CrmModal
        open={writing !== null}
        onClose={() => setWriting(null)}
        title={writing === 'new' ? 'New announcement' : 'Edit announcement'}
        footer={
          <>
            <CrmButton onClick={() => setWriting(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="new-notice" disabled={form.processing}>
              {writing === 'new' ? 'Publish' : 'Save'}
            </CrmButton>
          </>
        }
      >
        <form id="new-notice" onSubmit={publish} className="flex flex-col gap-3.5">
          <CrmFormField label="Title" required>
            <CrmInput required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
            <FieldError message={form.errors.title} />
          </CrmFormField>
          <CrmFormField label="Message" required>
            <CrmTextarea required rows={5} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
            <FieldError message={form.errors.body} />
          </CrmFormField>
          <CrmFormField label="Show until" hint="Leave empty to keep it up.">
            <CrmInput type="date" value={form.data.expires_on} onChange={(e) => form.setData('expires_on', e.target.value)} />
            <FieldError message={form.errors.expires_on} />
          </CrmFormField>
          <label className="flex items-center gap-2 text-[13px] text-ovs-crm-text-primary">
            <input type="checkbox" checked={form.data.pinned} onChange={(e) => form.setData('pinned', e.target.checked)} />
            Keep at the top
          </label>
        </form>
      </CrmModal>

      {dialog}
    </PeopleShell>
  );
}
