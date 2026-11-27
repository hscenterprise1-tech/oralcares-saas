import React, { useEffect, useRef, useState } from 'react';
import { CrmButton, CrmInput } from '@/pages/Company/design';
import type { PickableLead } from '../commercial';

/**
 * Choose the deal a quotation is for, by typing part of its name.
 *
 * It was a dropdown of the first 200 deals by name, so on a real book most
 * deals could not be picked at all. The list here opens with the most recently
 * worked deals and searches every open one as you type.
 */
export function DealPicker({
  deals,
  value,
  onChange,
  ...inputProps
}: {
  /** What the picker shows before anything is typed. */
  deals: PickableLead[];
  value: PickableLead | null;
  onChange: (deal: PickableLead | null) => void;
  id?: string;
  'aria-labelledby'?: string;
  'aria-describedby'?: string;
}) {
  const [term, setTerm] = useState('');
  const [found, setFound] = useState<PickableLead[] | null>(null);
  const [searching, setSearching] = useState(false);
  const [failed, setFailed] = useState(false);
  const [open, setOpen] = useState(false);
  const latest = useRef(0);

  useEffect(() => {
    const query = term.trim();

    if (query === '') {
      setFound(null);
      setSearching(false);
      setFailed(false);

      return;
    }

    /* Only the newest request may write: a slow earlier one must not replace it. */
    const ticket = ++latest.current;
    setSearching(true);

    const timer = window.setTimeout(async () => {
      try {
        const res = await fetch(`${route('company.crm.quotations.deal-options')}?q=${encodeURIComponent(query)}`, {
          headers: { Accept: 'application/json' },
        });
        if (! res.ok) throw new Error(String(res.status));
        const data: { deals: PickableLead[] } = await res.json();
        if (ticket !== latest.current) return;
        setFound(data.deals);
        setFailed(false);
      } catch {
        if (ticket !== latest.current) return;
        setFound([]);
        setFailed(true);
      } finally {
        if (ticket === latest.current) setSearching(false);
      }
    }, 250);

    return () => window.clearTimeout(timer);
  }, [term]);

  const choose = (deal: PickableLead) => {
    onChange(deal);
    setTerm('');
    setOpen(false);
  };

  if (value) {
    return (
      <div className="flex items-center justify-between gap-3 rounded-2xl border border-ovs-crm-border bg-white px-4 py-2.5">
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold text-ovs-crm-text-primary">{value.company}</p>
          {value.detail && <p className="truncate text-xs text-ovs-crm-text-secondary">{value.detail}</p>}
        </div>
        <CrmButton type="button" size="sm" tone="ghost" {...inputProps} onClick={() => { onChange(null); setOpen(true); }}>
          Change
        </CrmButton>
      </div>
    );
  }

  const shown = found ?? deals;

  return (
    <div
      onBlur={(e) => {
        if (! e.currentTarget.contains(e.relatedTarget as Node | null)) setOpen(false);
      }}
    >
      <CrmInput
        {...inputProps}
        type="search"
        autoComplete="off"
        placeholder="Search by clinic or contact name"
        value={term}
        onFocus={() => setOpen(true)}
        onChange={(e) => { setTerm(e.target.value); setOpen(true); }}
        onKeyDown={(e) => {
          /* Enter picks the top match; it must not send the half-built quotation. */
          if (e.key === 'Enter') {
            e.preventDefault();
            if (open && ! searching && shown[0]) choose(shown[0]);
          }
        }}
      />

      {open && (
        <div className="mt-2 max-h-56 overflow-y-auto rounded-2xl border border-ovs-crm-border bg-white p-1">
          {searching ? (
            <p className="px-3 py-2 text-xs text-ovs-crm-text-secondary">Searching…</p>
          ) : shown.length === 0 ? (
            <p className="px-3 py-2 text-xs text-ovs-crm-text-secondary">
              {failed ? 'The search could not be completed. Try again.' : 'No open deal matches that name.'}
            </p>
          ) : (
            <>
              {found === null && (
                <p className="px-3 pb-1 pt-1.5 text-[11px] font-medium uppercase tracking-wide text-ovs-crm-text-muted">
                  Recently worked
                </p>
              )}
              {shown.map((deal) => (
                <button
                  key={deal.id}
                  type="button"
                  /* Keeps focus on the input, so the list is still there when the click lands. */
                  onMouseDown={(e) => e.preventDefault()}
                  onClick={() => choose(deal)}
                  className="block w-full rounded-xl px-3 py-2 text-left hover:bg-ovs-crm-surface-inset focus-visible:bg-ovs-crm-surface-inset focus-visible:outline-none"
                >
                  <span className="block truncate text-sm font-medium text-ovs-crm-text-primary">{deal.company}</span>
                  {deal.detail && <span className="block truncate text-xs text-ovs-crm-text-secondary">{deal.detail}</span>}
                </button>
              ))}
            </>
          )}
        </div>
      )}
    </div>
  );
}
