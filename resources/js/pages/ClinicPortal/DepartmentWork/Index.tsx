import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Camera, FlaskConical, Inbox, Paperclip, Send } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Chip, EmptyBlock, Hero, PButton, SectionCard } from '@/clinic/patients/kit';
import { Segments, day } from '@/clinic/patients/records';

interface Item {
  id: number;
  kind: 'order' | 'dental';
  title: string;
  status: string;
  status_label: string;
  patient: { name: string; uhid: string | null; age: number | null; gender: string | null } | null;
  doctor: string | null;
  urgent: boolean;
  site: string | null;
  instructions: string | null;
  due?: string | null;
  number?: string | null;
  files: string[];
  ordered_at: string | null;
  actions: { label: string; url: string }[];
  complete_url: string | null;
  call_url?: string | null;
  called?: { count: number; at: string; by: string | null } | null;
  started_by?: string | null;
}

interface Props {
  tabs: { key: string; label: string; count: number }[];
  tab: string | null;
  items: Item[];
  url: string;
}

export default function DepartmentWork({ tabs, tab, items, url }: Props) {
  const current = tabs.find((t) => t.key === tab);

  return (
    <ClinicPortalShell title="Department work">
      <div className="mx-auto max-w-5xl space-y-4">
        <Hero eyebrow="Our own departments" title="Department work" description="Orders from the doctors, oldest first. Finished work goes back to the doctor who asked for it." />
        {tab && <Segments label="Department" value={tab} options={tabs.map((t) => ({ key: t.key, label: t.label, count: t.count }))} onChange={(key) => router.get(url, { tab: key }, { preserveScroll: true })} />}
        {!tab ? (
          <SectionCard title="Nothing to work here" icon={FlaskConical} tone="slate">
            <EmptyBlock icon={Inbox} title="No department of yours is switched on">
              The owner chooses under Settings, Departments whether this work is done by your own department, by the doctor or outside.
            </EmptyBlock>
          </SectionCard>
        ) : items.length === 0 ? (
          <SectionCard title={current?.label ?? ''} icon={FlaskConical} tone="teal">
            <EmptyBlock icon={Inbox} title="Nothing waiting">New orders appear here as the doctors place them.</EmptyBlock>
          </SectionCard>
        ) : (
          <ul className="grid gap-3 lg:grid-cols-2">
            {items.map((item) => (
              <li key={`${item.kind}-${item.id}`} className="min-w-0">
                <WorkCard item={item} camera={tab === 'imaging'} />
              </li>
            ))}
          </ul>
        )}
      </div>
    </ClinicPortalShell>
  );
}

function WorkCard({ item, camera }: { item: Item; camera: boolean }) {
  const [busy, setBusy] = useState(false);
  const [open, setOpen] = useState(false);
  const form = useForm<{ summary: string; is_abnormal: boolean; files: File[] }>({ summary: '', is_abnormal: false, files: [] });
  const run = (action: string) => router.post(action, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
  const send = (event: React.FormEvent) => {
    event.preventDefault();
    if (item.complete_url && !form.processing) {
      form.post(item.complete_url, { preserveScroll: true, forceFormData: true, onSuccess: () => { form.reset(); setOpen(false); } });
    }
  };
  const failed = Object.values(form.errors)[0];

  return (
    <article className="apple-card h-full space-y-3 rounded-[22px] p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <h2 className="text-[16px] font-bold leading-5 text-[#1D1D1F]">
            {item.title}
            {item.site && <span className="font-semibold text-[#475569]"> · {item.kind === 'dental' ? 'teeth' : 'tooth / site'} {item.site}</span>}
          </h2>
          {item.patient && (
            <p className="mt-0.5 break-words text-[13px] font-semibold text-[#1D1D1F]">
              {item.patient.name} <span className="font-normal text-[#6E6E73]">{[item.patient.uhid, item.patient.age ? `${item.patient.age} y` : null, item.patient.gender].filter(Boolean).join(' · ')}</span>
            </p>
          )}
          <p className="text-[12px] text-[#6E6E73]">
            {[item.number, item.doctor, item.ordered_at ? `ordered ${day(item.ordered_at)}` : null, item.due ? `due ${day(item.due)}` : null].filter(Boolean).join(' · ')}
          </p>
        </div>
        <div className="flex flex-wrap justify-end gap-1.5">
          {item.urgent && <Chip tone="rose">{item.kind === 'dental' ? 'Due' : 'Urgent'}</Chip>}
          <Chip tone={item.status === 'resulted' ? 'green' : 'blue'}>{item.status_label}</Chip>
          {item.called && (
            <Chip tone="amber">
              Called {new Date(item.called.at).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' })}
              {item.called.count > 1 ? ` · ${item.called.count}×` : ''}
            </Chip>
          )}
        </div>
      </div>
      {item.instructions && <p className="whitespace-pre-line rounded-2xl bg-[#F6F8F8] px-3 py-2 text-[13px] leading-5 text-[#1D1D1F]">{item.instructions}</p>}
      {item.files.length > 0 && (
        <p className="flex items-start gap-1.5 text-[12px] text-[#475569]">
          <Paperclip className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
          <span className="break-all">{item.files.join(', ')}</span>
        </p>
      )}
      {item.started_by && <p className="text-[12px] text-[#475569]">Started by {item.started_by}</p>}
      <div className="flex flex-wrap gap-2">
        {item.call_url && (
          <PButton variant="secondary" loading={busy} disabled={busy} onClick={() => run(item.call_url!)}>
            {item.called ? 'Call again' : 'Call patient'}
          </PButton>
        )}
        {item.actions.map((action) => (
          <PButton key={action.url} variant="secondary" loading={busy} disabled={busy} onClick={() => run(action.url)}>
            {action.label}
          </PButton>
        ))}
        {item.complete_url && !open && (
          <PButton variant="primary" icon={camera ? Camera : Send} onClick={() => setOpen(true)}>
            {item.status === 'resulted' ? 'Add or correct' : camera ? 'Add images and send' : 'Enter result and send'}
          </PButton>
        )}
      </div>
      {open && (
        <form onSubmit={send} className="space-y-3 border-t border-[#EEF4F3] pt-3">
          <label className="block text-[13px] font-semibold text-[#1D1D1F]">
            {camera ? 'Take a photo or choose files' : 'Report files (PDF or photo)'}
            <input type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf" capture={camera ? 'environment' : undefined} onChange={(e) => form.setData('files', Array.from(e.target.files ?? []))} className="mt-1 block w-full text-[13px] file:mr-3 file:min-h-11 file:rounded-full file:border-0 file:bg-[#E6F0EE] file:px-4 file:font-bold file:text-[#0F766E]" />
          </label>
          <label className="block text-[13px] font-semibold text-[#1D1D1F]">
            {camera ? 'Note for the doctor (optional with images)' : 'Result'}
            <textarea rows={3} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} className="mt-1 w-full rounded-2xl border border-[#D2DCDA] bg-white px-3 py-2 text-[16px] font-normal" />
          </label>
          <label className="flex min-h-11 items-center gap-2 text-[13px] font-semibold">
            <input type="checkbox" checked={form.data.is_abnormal} onChange={(e) => form.setData('is_abnormal', e.target.checked)} className="h-5 w-5 accent-[#0F766E]" />
            Needs the doctor's attention
          </label>
          {failed && <p role="alert" className="text-[13px] font-semibold text-[#BE123C]">{failed}</p>}
          {form.progress && <p className="text-[12px] text-[#475569]">Uploading {form.progress.percentage}%</p>}
          <div className="flex flex-wrap gap-2">
            <PButton type="submit" variant="primary" icon={Send} loading={form.processing} disabled={form.processing}>Send to doctor</PButton>
            <PButton type="button" variant="ghost" onClick={() => setOpen(false)}>Cancel</PButton>
          </div>
        </form>
      )}
    </article>
  );
}
