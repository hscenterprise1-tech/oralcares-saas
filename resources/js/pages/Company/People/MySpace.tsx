import React, { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus, ChevronDown, FileText, Laptop, ListChecks, LogIn, LogOut, Megaphone, Paperclip, Pin, Receipt, Wallet, type LucideIcon } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmSelect,
  CrmStatusPill,
  CrmTextarea,
  humanize,
  inr,
  useCrmConfirm,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';
import { ChecklistCard, DocumentsCard, FieldError, type ChecklistRow, type StaffDocumentRow } from './components/RecordSections';
import { employeeDate } from './employeeStatus';

interface Props {
  person: {
    name: string;
    designation: string | null;
    employee_code: string | null;
    department: string | null;
    manager: string | null;
    joined: string | null;
  };
  hasRecord: boolean;
  today: { checked_in: string | null; checked_out: string | null } | null;
  leave: Array<{ id: number; name: string; available: number; used: number; allows_half_day: boolean }>;
  leaveRequests: Array<{ id: number; type: string; start_date: string; end_date: string; days: number; status: string; status_label: string; can_cancel: boolean }>;
  payslips: Array<{ id: number; label: string; net: number; status_label: string }>;
  assets: Array<{ id: number; code: string; name: string; category: string; assigned_on: string | null }>;
  documents: StaffDocumentRow[];
  claims: Array<{ id: number; number: string; description: string; amount: number; date: string | null; status: string; status_label: string; has_receipt: boolean }>;
  unpaidClaimTotal: number;
  checklist: ChecklistRow[];
  announcements: Array<{ id: number; title: string; body: string; pinned: boolean; by: string | null; published: string | null }>;
}

const CLAIM_CATEGORIES = ['travel', 'office', 'software', 'infrastructure', 'marketing', 'miscellaneous'];

/** One closed line that opens when needed: these are looked at now and then, not daily. */
function Section({ icon: Icon, title, summary, children }: { icon: LucideIcon; title: string; summary: string; children: React.ReactNode }) {
  return (
    <details className="group border-b border-black/5 last:border-b-0">
      <summary className="flex min-h-[48px] cursor-pointer list-none items-center gap-3 px-4 py-2 [&::-webkit-details-marker]:hidden">
        <Icon className="h-4 w-4 shrink-0 text-ovs-crm-text-secondary" aria-hidden="true" />
        <span className="text-[13.5px] font-semibold text-ovs-crm-text-primary">{title}</span>
        <span className="ml-auto truncate text-[12.5px] text-ovs-crm-text-secondary">{summary}</span>
        <ChevronDown className="h-4 w-4 shrink-0 text-ovs-crm-text-muted transition-transform group-open:rotate-180" aria-hidden="true" />
      </summary>
      <div className="px-4 pb-3">{children}</div>
    </details>
  );
}

const nothing = (text: string) => <p className="text-[13px] text-ovs-crm-text-secondary">{text}</p>;

const count = (n: number, one: string) => (n === 0 ? 'None' : `${n} ${one}${n === 1 ? '' : 's'}`);

export default function MySpace({ person, hasRecord, today, leave, leaveRequests, payslips, assets, documents, claims, unpaidClaimTotal, checklist, announcements }: Props) {
  const [claiming, setClaiming] = useState(false);
  const form = useForm<{ description: string; category: string; amount: string; expense_date: string; notes: string; receipt: File | null }>({
    description: '',
    category: 'travel',
    amount: '',
    expense_date: new Date().toLocaleDateString('en-CA'),
    notes: '',
    receipt: null,
  });

  const [asking, setAsking] = useState(false);
  const leaveForm = useForm({ leave_type_id: '', start_date: '', end_date: '', half_day: false, reason: '' });
  const chosen = leave.find((row) => String(row.id) === leaveForm.data.leave_type_id);
  const oneDay = leaveForm.data.start_date !== '' && leaveForm.data.start_date === leaveForm.data.end_date;
  const halfDay = oneDay && !!chosen?.allows_half_day && leaveForm.data.half_day;
  const days =
    leaveForm.data.start_date && leaveForm.data.end_date >= leaveForm.data.start_date
      ? halfDay
        ? 0.5
        : (Date.parse(leaveForm.data.end_date) - Date.parse(leaveForm.data.start_date)) / 86_400_000 + 1
      : 0;

  const askLeave = () => {
    leaveForm.clearErrors();
    leaveForm.setData('leave_type_id', leaveForm.data.leave_type_id || String(leave[0]?.id ?? ''));
    setAsking(true);
  };

  const submitLeave = (event: React.FormEvent) => {
    event.preventDefault();
    leaveForm.transform((data) => ({ ...data, half_day: halfDay }));
    leaveForm.post('/company/me/leave', {
      preserveScroll: true,
      onSuccess: () => {
        leaveForm.reset();
        setAsking(false);
      },
    });
  };

  const { confirm, dialog } = useCrmConfirm();

  const cancelLeave = (row: Props['leaveRequests'][number]) =>
    confirm({
      title: 'Cancel this leave?',
      description: `${row.type}, ${employeeDate(row.start_date)}. To take it later you will have to ask again.`,
      confirmLabel: 'Cancel leave',
      destructive: true,
      onConfirm: () => router.post(`/company/people/leave/${row.id}/cancel`, {}, { preserveScroll: true }),
    });

  const clock = (action: 'in' | 'out') => router.post('/company/people/attendance/clock', { action }, { preserveScroll: true });

  const submitClaim = (event: React.FormEvent) => {
    event.preventDefault();
    form.post('/company/me/claims', {
      preserveScroll: true,
      forceFormData: true,
      onSuccess: () => {
        form.reset();
        setClaiming(false);
      },
    });
  };

  const subtitle = [person.designation, person.department, person.manager && `reports to ${person.manager}`].filter(Boolean).join(' · ');
  const attendance = today?.checked_out
    ? `In ${today.checked_in} · out ${today.checked_out}`
    : today?.checked_in
      ? `In since ${today.checked_in}`
      : 'Not checked in today';
  const joining = checklist.filter((item) => item.kind === 'joining');

  return (
    <PeopleShell title="My Space">
      <div className="mx-auto flex w-full max-w-[880px] flex-col gap-3">
        <div className="flex flex-wrap items-end justify-between gap-3 px-1">
          <div className="min-w-0">
            <h1 className="text-[24px] font-semibold text-ovs-crm-text-primary">{person.name}</h1>
            <p className="text-[13px] text-ovs-crm-text-secondary">{[subtitle, hasRecord && attendance].filter(Boolean).join(' · ')}</p>
          </div>
          {hasRecord && !today?.checked_in && (
            <CrmButton icon={LogIn} onClick={() => clock('in')}>
              Check in
            </CrmButton>
          )}
          {hasRecord && today?.checked_in && !today.checked_out && (
            <CrmButton icon={LogOut} onClick={() => clock('out')}>
              Check out
            </CrmButton>
          )}
        </div>

        {!hasRecord && (
          <CrmCard className="p-5">
            <CrmEmpty
              icon={Wallet}
              title="You have no employee record"
              description="Attendance, leave, payslips and claims appear once an employee record is added for your login."
            />
          </CrmCard>
        )}

        {hasRecord && (
          <CrmCard className="p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <h2 className="text-[15px] font-semibold text-ovs-crm-text-primary">Leave</h2>
              {leave.length > 0 && (
                <CrmButton tone="primary" icon={CalendarPlus} onClick={askLeave}>
                  Apply for leave
                </CrmButton>
              )}
            </div>
            {leave.length === 0 ? (
              <p className="mt-2 text-[13px] text-ovs-crm-text-secondary">No leave types are set up yet. HR adds them.</p>
            ) : (
              <ul className="mt-2 flex flex-wrap gap-2">
                {leave.map((row) => (
                  <li key={row.id} className="crm-row rounded-[14px] px-3 py-2 text-[12.5px] text-ovs-crm-text-secondary">
                    <strong className="mr-1 text-[15px] tabular-nums text-ovs-crm-text-primary">{row.available}</strong>
                    {row.name} left
                  </li>
                ))}
              </ul>
            )}
            {leaveRequests.length > 0 && (
              <ul className="mt-3 divide-y divide-black/5">
                {leaveRequests.map((row) => (
                  <li key={row.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-[13px]">
                    <span className="min-w-0 flex-1 text-ovs-crm-text-primary">
                      {employeeDate(row.start_date)}
                      {row.end_date !== row.start_date && ` – ${employeeDate(row.end_date)}`}
                      <span className="text-ovs-crm-text-secondary">
                        {' '}
                        · {row.type} · {row.days} {row.days === 1 ? 'day' : 'days'}
                      </span>
                    </span>
                    <CrmStatusPill tone={row.status === 'approved' ? 'good' : row.status === 'rejected' ? 'bad' : row.status === 'pending' ? 'warn' : 'neutral'}>{row.status_label}</CrmStatusPill>
                    {row.can_cancel && (
                      <button type="button" onClick={() => cancelLeave(row)} className="text-[12.5px] font-semibold text-[#235496]">
                        Cancel
                      </button>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </CrmCard>
        )}

        <CrmCard className="overflow-hidden p-0">
          <Section icon={Megaphone} title="Announcements" summary={announcements[0]?.title ?? 'None'}>
            {announcements.length === 0 && nothing('Nothing to announce.')}
            <ul className="space-y-3">
              {announcements.map((notice) => (
                <li key={notice.id}>
                  <p className="flex items-center gap-1.5 text-[13.5px] font-semibold text-ovs-crm-text-primary">
                    {notice.pinned && <Pin className="h-3.5 w-3.5 text-[#0B6B76]" aria-label="Pinned" />}
                    {notice.title}
                  </p>
                  <p className="whitespace-pre-line break-words text-[13px] text-ovs-crm-text-secondary">{notice.body}</p>
                  <p className="text-[12px] text-ovs-crm-text-muted">{[notice.by, employeeDate(notice.published)].filter(Boolean).join(' · ')}</p>
                </li>
              ))}
            </ul>
            <Link href="/company/people/announcements" className="mt-2 inline-block text-[13px] font-semibold text-[#235496]">
              See all
            </Link>
          </Section>

          {hasRecord && (
            <>
              <Section icon={Wallet} title="Payslips" summary={payslips[0] ? `${payslips[0].label} · ${inr(payslips[0].net)}` : 'None yet'}>
                {payslips.length === 0 && nothing('They appear once a payroll run is approved.')}
                <ul className="divide-y divide-black/5">
                  {payslips.map((slip) => (
                    <li key={slip.id}>
                      <Link href={`/company/me/payslips/${slip.id}`} className="flex items-center justify-between gap-3 py-2 text-[13px]">
                        <span className="text-ovs-crm-text-primary">
                          {slip.label} <span className="text-ovs-crm-text-secondary">· {slip.status_label}</span>
                        </span>
                        <span className="font-semibold tabular-nums text-ovs-crm-text-primary">{inr(slip.net)}</span>
                      </Link>
                    </li>
                  ))}
                </ul>
              </Section>

              <Section icon={Receipt} title="Expense claims" summary={unpaidClaimTotal > 0 ? `${inr(unpaidClaimTotal)} not paid yet` : count(claims.length, 'claim')}>
                {claims.length === 0 && nothing('Paid something for work? Claim it here.')}
                <ul className="divide-y divide-black/5">
                  {claims.map((claim) => (
                    <li key={claim.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-[13px]">
                      <span className="min-w-0 flex-1 basis-[160px] break-words text-ovs-crm-text-primary">
                        {claim.description} <span className="text-ovs-crm-text-secondary">· {employeeDate(claim.date)}</span>
                      </span>
                      {claim.has_receipt && (
                        <a href={`/company/expense-receipts/${claim.id}`} aria-label={`Receipt for ${claim.number}`} className="text-[#235496]">
                          <Paperclip className="h-4 w-4" aria-hidden="true" />
                        </a>
                      )}
                      <CrmStatusPill tone={claim.status === 'paid' ? 'good' : claim.status === 'approved' ? 'info' : 'warn'}>{claim.status_label}</CrmStatusPill>
                      <span className="font-semibold tabular-nums text-ovs-crm-text-primary">{inr(claim.amount)}</span>
                    </li>
                  ))}
                </ul>
                <CrmButton icon={Receipt} className="mt-2" onClick={() => setClaiming(true)}>
                  Claim expense
                </CrmButton>
              </Section>

              <Section icon={FileText} title="Documents" summary={count(documents.length, 'document')}>
                <div className="[&>*]:!bg-transparent [&>*]:!p-0 [&>*]:!shadow-none [&_h2]:sr-only"><DocumentsCard documents={documents} uploadUrl="/company/me/documents" /></div>
              </Section>

              <Section icon={Laptop} title="Company equipment" summary={count(assets.length, 'item')}>
                {assets.length === 0 && nothing('Nothing issued to you.')}
                <ul className="divide-y divide-black/5">
                  {assets.map((asset) => (
                    <li key={asset.id} className="py-2 text-[13px] text-ovs-crm-text-primary">
                      {asset.name}{' '}
                      <span className="text-ovs-crm-text-secondary">
                        · {asset.code} · {humanize(asset.category)} · since {employeeDate(asset.assigned_on)}
                      </span>
                    </li>
                  ))}
                </ul>
              </Section>

              {joining.some((item) => !item.done) && (
                <Section icon={ListChecks} title="Joining checklist" summary={`${joining.filter((item) => item.done).length} of ${joining.length} done`}>
                  <div className="[&>*]:!bg-transparent [&>*]:!p-0 [&>*]:!shadow-none [&_h2]:sr-only"><ChecklistCard items={checklist} kind="joining" /></div>
                </Section>
              )}
            </>
          )}
        </CrmCard>
      </div>

      <CrmModal
        open={asking}
        onClose={() => setAsking(false)}
        title="Apply for leave"
        description={person.manager ? `${person.manager} decides on it.` : 'It goes to whoever approves leave.'}
        footer={
          <>
            <CrmButton onClick={() => setAsking(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="leave-apply" disabled={leaveForm.processing}>
              Send request
            </CrmButton>
          </>
        }
      >
        <form id="leave-apply" onSubmit={submitLeave} className="flex flex-col gap-3.5">
          <CrmFormField label="Kind of leave" required>
            <CrmSelect value={leaveForm.data.leave_type_id} onChange={(e) => leaveForm.setData('leave_type_id', e.target.value)}>
              {leave.map((row) => (
                <option key={row.id} value={row.id}>
                  {row.name} ({row.available} left)
                </option>
              ))}
            </CrmSelect>
            <FieldError message={leaveForm.errors.leave_type_id} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="From" required>
              <CrmInput
                type="date"
                required
                value={leaveForm.data.start_date}
                onChange={(e) => {
                  const start = e.target.value;
                  leaveForm.setData((data) => ({ ...data, start_date: start, end_date: data.end_date < start ? start : data.end_date }));
                }}
              />
              <FieldError message={leaveForm.errors.start_date} />
            </CrmFormField>
            <CrmFormField label="To" required>
              <CrmInput type="date" required min={leaveForm.data.start_date} value={leaveForm.data.end_date} onChange={(e) => leaveForm.setData('end_date', e.target.value)} />
              <FieldError message={leaveForm.errors.end_date} />
            </CrmFormField>
          </div>
          {oneDay && chosen?.allows_half_day && (
            <label className="flex items-center gap-2 text-[13px] text-ovs-crm-text-primary">
              <input type="checkbox" checked={leaveForm.data.half_day} onChange={(e) => leaveForm.setData('half_day', e.target.checked)} />
              Half day only
            </label>
          )}
          {days > 0 && (
            <p className="text-[13px] text-ovs-crm-text-secondary">
              {days} {days === 1 ? 'day' : 'days'}
              {chosen && days > chosen.available && ` — more than the ${chosen.available} left`}
            </p>
          )}
          <CrmFormField label="Reason">
            <CrmTextarea rows={2} value={leaveForm.data.reason} onChange={(e) => leaveForm.setData('reason', e.target.value)} />
          </CrmFormField>
        </form>
      </CrmModal>

      <CrmModal
        open={claiming}
        onClose={() => setClaiming(false)}
        title="Claim an expense"
        description="It goes to finance for approval."
        footer={
          <>
            <CrmButton onClick={() => setClaiming(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="expense-claim" disabled={form.processing}>
              Send claim
            </CrmButton>
          </>
        }
      >
        <form id="expense-claim" onSubmit={submitClaim} className="flex flex-col gap-3.5">
          <CrmFormField label="What for" required>
            <CrmInput required value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
            <FieldError message={form.errors.description} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Amount" required>
              <CrmInput type="number" min={1} step="0.01" required value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
              <FieldError message={form.errors.amount} />
            </CrmFormField>
            <CrmFormField label="Spent on" required>
              <CrmInput type="date" required value={form.data.expense_date} onChange={(e) => form.setData('expense_date', e.target.value)} />
              <FieldError message={form.errors.expense_date} />
            </CrmFormField>
          </div>
          <CrmFormField label="Category" required>
            <CrmSelect value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
              {CLAIM_CATEGORIES.map((category) => (
                <option key={category} value={category}>
                  {humanize(category)}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
          <CrmFormField label="Receipt" hint="PDF or photo, up to 5 MB.">
            <CrmInput type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => form.setData('receipt', e.target.files?.[0] ?? null)} />
            <FieldError message={form.errors.receipt} />
          </CrmFormField>
          <CrmFormField label="Note">
            <CrmTextarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
          </CrmFormField>
        </form>
      </CrmModal>
      {dialog}
    </PeopleShell>
  );
}
