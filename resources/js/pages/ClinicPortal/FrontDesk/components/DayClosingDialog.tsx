import { useCallback, useEffect, useState } from 'react';
import { CircleCheck, TriangleAlert } from 'lucide-react';
import { ClinicHttpError, ERROR_COPY, requestJson } from '@/clinic/http';
import { DsButton, DsDialog, InlineNotice } from '@/clinic/ds';
import { formatMoney } from '@/clinic/ui/visuals';

/** `DayClosing::summary`: the ledger's day by method, and its closing if it has one. */
type Closing = { id: number; date: string; opening_cash: number; expected_cash: number; counted_cash: number; difference: number; notes: string | null; by: string | null; by_id: number | null; closed_at: string | null; status: 'closed' | 'approved' | 'reopened'; reviewed_by: string | null };
type Step = { event: string; by: string | null; at: string | null; reason: string | null; counted: number | null; difference: number | null };
/** What a reviewer asked to do: each needs a reason. */
type Review = 'correct' | 'reopen';
type Summary = {
  date: string;
  methods: { method: string; label: string; collected: number; returned: number; net: number; count: number }[];
  totals: { collected: number; returned: number; net: number; payments: number };
  expected_cash: number;
  closing: Closing | null;
  after_closing: number;
  recent: Closing[];
  history: Step[];
  can: { perform: boolean };
  /** Null unless this member reviews closings and this one stands. */
  review: { approve: string | null; correct: string; reopen: string } | null;
};

const isoDay = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const when = (iso: string) => new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
const INPUT = 'mt-1 block h-11 w-full rounded-xl border border-[#D5DDE7] bg-white px-3 text-[15px] normal-case tracking-normal text-[#07364F]';
const LABEL = 'block text-[12px] font-semibold uppercase tracking-wide text-[#64748B]';
const dayName = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' });
/** The last week, today first: a day missed can still be closed. */
const DAYS = Array.from({ length: 7 }, (_, i) => isoDay(new Date(Date.now() - i * 86_400_000)));

/**
 * Close the business day at the desk: what the ledger says came in by each method, the cash counted against what it expects,
 * and the reason when they differ. A reviewer approves, corrects or reopens it. It records the count; it moves no money and
 * changes no bill. The server says what this member may do (`can`, `review`).
 */
export function DayClosingDialog({ url, currency, initialDate, onClose }: { url: string; currency: string; initialDate?: string | null; onClose: () => void }) {
  const money = (value: number) => formatMoney(value, currency);
  const [date, setDate] = useState(initialDate && DAYS.includes(initialDate) ? initialDate : DAYS[0]);
  const [summary, setSummary] = useState<Summary | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const [counted, setCounted] = useState('');
  const [opening, setOpening] = useState('');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const [review, setReview] = useState<Review | null>(null);
  const [reason, setReason] = useState('');

  const load = useCallback(() => {
    setSummary(null);
    setFailure(null);
    requestJson<Summary>('GET', url, { query: { date } })
      .then((data) => {
        setSummary(data);
        setCounted('');
        setOpening('');
        setNotes('');
        setProblem(null);
        setReview(null);
      })
      .catch((error) => setFailure(error instanceof ClinicHttpError ? ERROR_COPY[error.kind] : ERROR_COPY.server));
  }, [url, date]);
  useEffect(load, [load]);

  const value = counted.trim() === '' ? null : Number(counted);
  const started = Number(opening) || 0;
  const expected = (summary?.expected_cash ?? 0) + started;
  const difference = summary && value !== null && !Number.isNaN(value) ? Math.round((value - expected) * 100) / 100 : null;
  const reasonMissing = difference !== null && difference !== 0 && notes.trim() === '';

  const close = () => {
    if (!summary || value === null || Number.isNaN(value) || value < 0) {
      setProblem('Enter the cash counted.');

      return;
    }
    if (reasonMissing) {
      setProblem('Say why the cash counted does not match.');

      return;
    }
    send('POST', url, { date, counted_cash: value, opening_cash: started, notes: notes.trim() || null });
  };

  const send = (method: 'POST' | 'PATCH', to: string, body: Record<string, unknown>) => {
    setBusy(true);
    setProblem(null);
    requestJson<{ summary: Summary }>(method, to, { body })
      .then((data) => {
        setSummary(data.summary);
        setReview(null);
        setReason('');
      })
      .catch((error) => {
        const answer = error instanceof ClinicHttpError ? (error.body as { message?: string } | null) : null;
        setProblem(answer?.message ?? (error instanceof ClinicHttpError ? ERROR_COPY[error.kind] : ERROR_COPY.server));
      })
      .finally(() => setBusy(false));
  };

  const begin = (kind: Review) => {
    const closing = summary?.closing;
    setProblem(null);
    setReason('');
    setCounted(closing ? String(closing.counted_cash) : '');
    setOpening(closing && closing.opening_cash > 0 ? String(closing.opening_cash) : '');
    setNotes(closing?.notes ?? '');
    setReview(kind);
  };

  const saveReview = () => {
    if (!summary?.review) {
      return;
    }
    if (reason.trim() === '') {
      setProblem('Give a reason.');

      return;
    }
    if (review === 'reopen') {
      send('POST', summary.review.reopen, { reason: reason.trim() });
      // The day is open again: whatever was typed for the correction does not carry into the new count.
      setCounted('');
      setOpening('');
      setNotes('');

      return;
    }
    send('PATCH', summary.review.correct, { counted_cash: Number(counted), opening_cash: started, notes: notes.trim() || null, reason: reason.trim() });
  };

  const stands = summary?.closing && summary.closing.status !== 'reopened' ? summary.closing : null;
  const mayClose = Boolean(summary && !stands && summary.can.perform);

  return (
    <DsDialog
      open
      onOpenChange={(open) => !open && !busy && onClose()}
      title={summary && !summary.can.perform ? 'Day closing' : 'Close the day'}
      description="The ledger’s figures for the day, and the cash counted."
      footer={
        <>
          <DsButton variant="secondary" onClick={onClose} disabled={busy}>
            {mayClose || review ? 'Cancel' : 'Done'}
          </DsButton>
          {review && (
            <DsButton variant={review === 'reopen' ? 'danger' : 'primary'} onClick={saveReview} loading={busy}>
              {review === 'reopen' ? 'Reopen the day' : 'Save correction'}
            </DsButton>
          )}
          {mayClose && (
            <DsButton variant="primary" onClick={close} loading={busy}>
              Close the day
            </DsButton>
          )}
        </>
      }
    >
      <div className="space-y-4 text-[13.5px] text-[#07364F]">
        <label className="block text-[12px] font-semibold uppercase tracking-wide text-[#64748B]">
          Day
          <select value={date} onChange={(event) => setDate(event.target.value)} disabled={busy} className="mt-1 block h-10 w-full rounded-xl border border-[#D5DDE7] bg-white px-3 text-[14px] normal-case tracking-normal text-[#07364F]">
            {DAYS.map((day, index) => (
              <option key={day} value={day}>{index === 0 ? `Today · ${dayName(day)}` : dayName(day)}</option>
            ))}
          </select>
        </label>

        {failure && <InlineNotice tone="rose">{failure}</InlineNotice>}
        {!failure && summary === null && <p className="text-[#64748B]">Loading the day…</p>}

        {summary && (
          <>
            {summary.methods.length === 0 ? (
              <p className="rounded-xl bg-[#F6F8FC] px-3.5 py-3 text-[#64748B]">Nothing was collected on this day.</p>
            ) : (
              <table className="w-full text-left">
                <thead>
                  <tr className="text-[11.5px] uppercase tracking-wide text-[#64748B]">
                    <th className="py-1.5 font-semibold">Method</th>
                    <th className="py-1.5 text-right font-semibold">In</th>
                    <th className="py-1.5 text-right font-semibold">Returned</th>
                    <th className="py-1.5 text-right font-semibold">Net</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#EEF2F7]">
                  {summary.methods.map((row) => (
                    <tr key={row.method}>
                      <td className="py-2 font-semibold">{row.label} <span className="font-normal text-[#64748B]">· {row.count}</span></td>
                      <td className="py-2 text-right tabular-nums">{money(row.collected)}</td>
                      <td className="py-2 text-right tabular-nums">{row.returned > 0 ? money(row.returned) : '—'}</td>
                      <td className="py-2 text-right font-semibold tabular-nums">{money(row.net)}</td>
                    </tr>
                  ))}
                  <tr>
                    <td className="py-2 font-bold">Day’s total</td>
                    <td className="py-2 text-right font-bold tabular-nums">{money(summary.totals.collected)}</td>
                    <td className="py-2 text-right font-bold tabular-nums">{summary.totals.returned > 0 ? money(summary.totals.returned) : '—'}</td>
                    <td className="py-2 text-right font-bold tabular-nums">{money(summary.totals.net)}</td>
                  </tr>
                </tbody>
              </table>
            )}

            {stands ? (
              <div className="space-y-2">
                <div className="flex items-start gap-2 rounded-xl bg-[#E2F5EC] px-3.5 py-3 text-[#1E6F51]">
                  <CircleCheck className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                  <p>
                    Closed{stands.by ? ` by ${stands.by}` : ''}. {stands.opening_cash > 0 ? `Started with ${money(stands.opening_cash)}. ` : ''}Cash expected {money(stands.expected_cash)}, counted {money(stands.counted_cash)}
                    {stands.difference !== 0 ? `, ${stands.difference > 0 ? 'over' : 'short'} by ${money(Math.abs(stands.difference))}` : ', no difference'}.
                    {stands.notes ? ` “${stands.notes}”` : ''}
                    {stands.status === 'approved' ? ` Approved${stands.reviewed_by ? ` by ${stands.reviewed_by}` : ''}.` : ''}
                  </p>
                </div>
                {summary.after_closing > 0 && (
                  <div className="flex items-start gap-2 rounded-xl bg-[#FFF3DC] px-3.5 py-3 text-[#9A4A06]">
                    <TriangleAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                    <p>{summary.after_closing} {summary.after_closing === 1 ? 'payment was' : 'payments were'} recorded for this day after it was closed, so this closing does not cover {summary.after_closing === 1 ? 'it' : 'them'}.</p>
                  </div>
                )}
                {summary.review && !review && (
                  <div className="flex flex-wrap gap-2">
                    {summary.review.approve && (
                      <DsButton size="sm" variant="primary" disabled={busy} onClick={() => summary.review?.approve && send('POST', summary.review.approve, {})}>
                        Approve
                      </DsButton>
                    )}
                    <DsButton size="sm" disabled={busy} onClick={() => begin('correct')}>Correct</DsButton>
                    <DsButton size="sm" disabled={busy} onClick={() => begin('reopen')}>Reopen</DsButton>
                  </div>
                )}
                {review === 'correct' && (
                  <div className="space-y-3">
                    <label className={LABEL}>
                      Cash in the drawer when the day started
                      <input inputMode="decimal" value={opening} onChange={(event) => setOpening(event.target.value)} disabled={busy} placeholder="0" className={INPUT} />
                    </label>
                    <label className={LABEL}>
                      Cash counted
                      <input inputMode="decimal" value={counted} onChange={(event) => setCounted(event.target.value)} disabled={busy} className={INPUT} />
                    </label>
                    <label className={LABEL}>
                      Note on a difference
                      <input maxLength={500} value={notes} onChange={(event) => setNotes(event.target.value)} disabled={busy} className={INPUT} />
                    </label>
                  </div>
                )}
                {review && (
                  <label className={LABEL}>
                    {review === 'reopen' ? 'Why is the day being reopened?' : 'Why is it being corrected?'}
                    <input maxLength={255} value={reason} onChange={(event) => setReason(event.target.value)} disabled={busy} className={INPUT} />
                  </label>
                )}
                {problem && <InlineNotice tone="rose">{problem}</InlineNotice>}
              </div>
            ) : !summary.can.perform ? (
              <p className="rounded-xl bg-[#F6F8FC] px-3.5 py-3 text-[#64748B]">{summary.closing ? 'This day was reopened and has not been closed again.' : 'This day has not been closed.'}</p>
            ) : (
              <div className="space-y-3">
                {summary.closing?.status === 'reopened' && <InlineNotice tone="amber">This day was reopened. Count the cash and close it again.</InlineNotice>}
                <label className="block text-[12px] font-semibold uppercase tracking-wide text-[#64748B]">
                  Cash in the drawer when the day started
                  <input inputMode="decimal" value={opening} onChange={(event) => setOpening(event.target.value)} disabled={busy} placeholder="0" className="mt-1 block h-11 w-full rounded-xl border border-[#D5DDE7] bg-white px-3 text-[15px] normal-case tracking-normal text-[#07364F]" />
                </label>
                <p className="rounded-xl bg-[#F6F8FC] px-3.5 py-3">
                  Cash that should be in the drawer now: <strong className="tabular-nums">{money(expected)}</strong>
                </p>
                <label className="block text-[12px] font-semibold uppercase tracking-wide text-[#64748B]">
                  Cash counted
                  <input inputMode="decimal" value={counted} onChange={(event) => setCounted(event.target.value)} disabled={busy} className="mt-1 block h-11 w-full rounded-xl border border-[#D5DDE7] bg-white px-3 text-[15px] normal-case tracking-normal text-[#07364F]" />
                </label>
                {difference !== null && (
                  <p className={difference === 0 ? 'font-semibold text-[#1E6F51]' : 'font-semibold text-[#B42318]'}>
                    {difference === 0 ? 'The cash matches.' : `${difference > 0 ? 'Over' : 'Short'} by ${money(Math.abs(difference))}`}
                  </p>
                )}
                {difference !== null && difference !== 0 && (
                  <label className="block text-[12px] font-semibold uppercase tracking-wide text-[#64748B]">
                    Why does it differ?
                    <textarea rows={2} maxLength={500} value={notes} onChange={(event) => setNotes(event.target.value)} disabled={busy} className="mt-1 block w-full rounded-xl border border-[#D5DDE7] bg-white px-3 py-2 text-[14px] normal-case tracking-normal text-[#07364F]" />
                  </label>
                )}
                {problem && <InlineNotice tone="rose">{problem}</InlineNotice>}
              </div>
            )}

            {summary.history.length > 0 && (
              <div>
                <p className={LABEL}>History</p>
                <ul className="mt-1 divide-y divide-[#EEF2F7] text-[12.5px]">
                  {summary.history.map((step, index) => (
                    <li key={index} className="py-1.5">
                      <span className="font-semibold">{step.event}</span>
                      {step.by ? ` by ${step.by}` : ''}
                      {step.at ? ` · ${when(step.at)}` : ''}
                      {step.counted !== null ? ` · counted ${money(step.counted)}` : ''}
                      {step.reason ? ` · “${step.reason}”` : ''}
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </>
        )}
      </div>
    </DsDialog>
  );
}
