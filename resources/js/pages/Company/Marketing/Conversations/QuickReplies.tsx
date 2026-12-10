import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { xsrfToken } from '@/lib/xsrf';
import { CrmButton, CrmInput, CrmModal, CrmFormField, CrmTextarea, CrmEmpty, CrmTile, useCrmConfirm } from '@/pages/Company/design';
import { Pencil, Plus, Search, Trash2, Users, Zap } from 'lucide-react';

export interface QuickReply {
  id: number;
  title: string;
  body: string;
  uses: number;
  shared: boolean;
  mine: boolean;
}

/** Fills the variables a saved reply may carry: {{name}} is the contact's first name, {{rep}} is whoever is replying. */
export function fillQuickReply(body: string, contactName: string | null | undefined, repName: string | null | undefined): string {
  const first = (contactName ?? '').replace(/^(dr\.?|mr\.?|mrs\.?|ms\.?)\s+/i, '').trim().split(/\s+/)[0] || 'there';

  return body.replace(/\{\{\s*name\s*\}\}/gi, first).replace(/\{\{\s*rep\s*\}\}/gi, (repName ?? '').split(/\s+/)[0] || 'the team');
}

/**
 * Saved replies for the composer.
 *
 * A button opens the list, searchable and sorted by what people actually use; typing
 * "/" at the start of an empty message opens it too, filtered by what follows, the
 * way every chat tool trains people to expect. Picking one drops its text into the
 * message — filled in for this contact — so it can be changed before it is sent.
 */
export function QuickReplies({
  contactName,
  repName,
  message,
  canShare,
  disabled,
  onPick,
}: {
  contactName: string | null | undefined;
  repName: string | null | undefined;
  /** The composer's current text; a leading "/" opens the list. */
  message: string;
  /** May this person create replies for the whole team? */
  canShare: boolean;
  disabled?: boolean;
  onPick: (text: string) => void;
}) {
  const [replies, setReplies] = useState<QuickReply[] | null>(null);
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [managing, setManaging] = useState(false);
  const [editing, setEditing] = useState<QuickReply | null>(null);
  const [draft, setDraft] = useState({ title: '', body: '', shared: false });
  const root = useRef<HTMLDivElement>(null);
  const { confirm, dialog } = useCrmConfirm();

  const load = useCallback(async () => {
    try {
      const res = await fetch('/company/marketing/canned-replies', { headers: { Accept: 'application/json' } });
      setReplies(res.ok ? await res.json() : []);
    } catch {
      setReplies([]);
    }
  }, []);

  useEffect(() => {
    if (open && replies === null) {
      void load();
    }
  }, [open, replies, load]);

  /* "/" at the start of the message opens the list, and what follows filters it. */
  const slash = message.startsWith('/');

  useEffect(() => {
    if (slash) {
      setOpen(true);
      setQuery(message.slice(1));
    }
  }, [slash, message]);

  useEffect(() => {
    if (!open) return;

    const away = (e: MouseEvent) => {
      if (root.current && !root.current.contains(e.target as Node)) setOpen(false);
    };
    const esc = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);

    document.addEventListener('mousedown', away);
    document.addEventListener('keydown', esc);

    return () => {
      document.removeEventListener('mousedown', away);
      document.removeEventListener('keydown', esc);
    };
  }, [open]);

  /*
   * A name works as a shortcut: titles that start with what was typed come first,
   * then titles containing it, then replies that only mention it in their text.
   * Within each group the most used stay on top, as the server sent them.
   */
  const shown = useMemo(() => {
    const term = query.trim().toLowerCase();

    if (!term) return replies ?? [];

    const rank = (r: QuickReply) => {
      const title = r.title.toLowerCase();
      if (title.startsWith(term)) return 0;
      if (title.includes(term)) return 1;

      return r.body.toLowerCase().includes(term) ? 2 : 3;
    };

    return (replies ?? []).filter((r) => rank(r) < 3).sort((a, b) => rank(a) - rank(b));
  }, [replies, query]);

  const pick = (reply: QuickReply) => {
    onPick(fillQuickReply(reply.body, contactName, repName));
    setOpen(false);
    setQuery('');

    void fetch(`/company/marketing/canned-replies/${reply.id}/used`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
    }).then(() => setReplies(null));
  };

  /*
   * Enter in the message box while a "/shortcut" is being typed picks the top
   * reply. Without this it sent the shortcut itself — "/demo" — to the customer.
   * Escape closes the list, after which Enter sends the text as typed.
   */
  useEffect(() => {
    if (!open || !slash) return;

    const enter = (e: KeyboardEvent) => {
      if (e.key !== 'Enter' || e.shiftKey || e.isComposing) return;
      e.preventDefault();
      e.stopPropagation();
      if (shown[0]) pick(shown[0]);
    };

    document.addEventListener('keydown', enter, true);

    return () => document.removeEventListener('keydown', enter, true);
  });

  const startAdd = () => {
    setEditing(null);
    setDraft({ title: '', body: '', shared: false });
  };

  const startEdit = (reply: QuickReply) => {
    setEditing(reply);
    setDraft({ title: reply.title, body: reply.body, shared: reply.shared });
  };

  const afterChange = () => {
    setReplies(null);
    void load();
    setEditing(null);
    setDraft({ title: '', body: '', shared: false });
  };

  const save = (e: React.SyntheticEvent) => {
    /*
     * This component sits inside the composer's <form>, and a React submit event
     * bubbles through a portal to the form that rendered it — so saving a quick
     * reply would also have submitted the chat message. Stop it here.
     */
    e.preventDefault();
    e.stopPropagation();
    const options = { preserveScroll: true, preserveState: true, onSuccess: afterChange };

    if (editing) {
      router.put(`/company/marketing/canned-replies/${editing.id}`, { title: draft.title, body: draft.body }, options);
    } else {
      router.post('/company/marketing/canned-replies', draft, options);
    }
  };

  const remove = (reply: QuickReply) =>
    confirm({
      title: 'Remove this quick reply?',
      description: reply.shared ? `“${reply.title}” is removed for the whole team.` : `“${reply.title}” will be deleted.`,
      confirmLabel: 'Remove',
      destructive: true,
      onConfirm: () => router.delete(`/company/marketing/canned-replies/${reply.id}`, { preserveScroll: true, preserveState: true, onSuccess: afterChange }),
    });

  return (
    <div ref={root} className="relative">
      <CrmButton
        type="button"
        icon={Zap}
        className="!w-[42px] !px-0"
        aria-label="Quick replies"
        title="Quick replies (or type / in the message)"
        disabled={disabled}
        onClick={() => setOpen((o) => !o)}
      />

      {open && (
        <div
          role="dialog"
          aria-label="Quick replies"
          className="absolute bottom-full -left-12 z-30 mb-2 w-[min(88vw,380px)] rounded-[24px] bg-white p-3 shadow-ovs-crmLift ring-1 ring-ovs-crm-border/60 sm:left-0"
        >
          <div className="relative mb-2">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ovs-crm-text-muted" aria-hidden="true" />
            <CrmInput
              autoFocus={!slash}
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              onKeyDown={(e) => {
                /* Enter in this box belongs to the list, not to the message form around it. */
                if (e.key === 'Enter') {
                  e.preventDefault();
                  if (shown.length === 1) pick(shown[0]);
                }
              }}
              placeholder="Search quick replies"
              aria-label="Search quick replies"
              className="pl-9"
            />
          </div>

          <ul className="max-h-[260px] space-y-1.5 overflow-y-auto">
            {replies === null && <li className="px-3 py-6 text-center text-[12.5px] text-ovs-crm-text-muted">Loading…</li>}

            {replies !== null && shown.length === 0 && (
              <li>
                <CrmEmpty
                  compact
                  icon={Zap}
                  title={replies.length === 0 ? 'No quick replies yet' : 'Nothing matches'}
                  description={
                    replies.length === 0
                      ? 'Save the answers you give most often.'
                      : slash
                        ? 'Press Esc to send the text as typed.'
                        : undefined
                  }
                />
              </li>
            )}

            {shown.map((reply) => (
              <li key={reply.id}>
                <button
                  type="button"
                  onClick={() => pick(reply)}
                  className="crm-row w-full rounded-[16px] px-3 py-2.5 text-left transition-shadow hover:shadow-ovs-crmCard focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/20"
                >
                  <span className="flex items-center gap-2">
                    <span className="truncate text-[13px] font-semibold text-ovs-crm-text-primary">{reply.title}</span>
                    {reply.shared && (
                      <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-[#E7F0FF] px-1.5 py-0.5 text-[10px] font-semibold text-[#2F6BE4]">
                        <Users className="h-2.5 w-2.5" aria-hidden="true" /> Team
                      </span>
                    )}
                  </span>
                  <span className="mt-0.5 line-clamp-2 block text-[12px] leading-snug text-ovs-crm-text-muted">{reply.body}</span>
                </button>
              </li>
            ))}
          </ul>

          <div className="mt-2 flex items-center justify-between gap-2">
            <span className="px-1 text-[11px] text-ovs-crm-text-muted">
              {slash && shown[0] ? `Enter picks “${shown[0].title}”` : <>Use {'{{name}}'} and {'{{rep}}'} to personalise</>}
            </span>
            <CrmButton
              type="button"
              size="sm"
              icon={Pencil}
              onClick={() => {
                setOpen(false);
                startAdd();
                setManaging(true);
              }}
            >
              Manage
            </CrmButton>
          </div>
        </div>
      )}

      <CrmModal
        open={managing}
        onClose={() => setManaging(false)}
        size="md"
        title="Quick replies"
        description="Answers you give often, ready to drop into a chat."
        footer={<CrmButton type="button" onClick={() => setManaging(false)}>Done</CrmButton>}
      >
        <div role="group" aria-label="Quick reply" className="crm-soft mb-4 space-y-3 rounded-[22px] p-4">
          <p className="text-[14px] font-semibold text-ovs-crm-text-primary">{editing ? 'Edit this reply' : 'Add a reply'}</p>
          <CrmFormField label="Title">
            <CrmInput value={draft.title} onChange={(e) => setDraft({ ...draft, title: e.target.value })} placeholder="Demo link" maxLength={80} />
          </CrmFormField>
          <CrmFormField label="Message" hint="{{name}} becomes the contact's first name, {{rep}} becomes yours.">
            <CrmTextarea
              rows={3}
              value={draft.body}
              onChange={(e) => setDraft({ ...draft, body: e.target.value })}
              placeholder="Hi {{name}}, here is the link to book a demo…"
              maxLength={1000}
            />
          </CrmFormField>

          {canShare && !editing && (
            <label className="flex cursor-pointer items-center gap-2 text-[12.5px] text-ovs-crm-text-secondary">
              <input
                type="checkbox"
                checked={draft.shared}
                onChange={(e) => setDraft({ ...draft, shared: e.target.checked })}
                className="h-4 w-4 accent-ovs-crm-ink"
              />
              Share with the whole team
            </label>
          )}

          <div className="flex gap-2">
            <CrmButton type="button" onClick={save} tone="primary" icon={editing ? Pencil : Plus} disabled={!draft.title.trim() || !draft.body.trim()}>
              {editing ? 'Save changes' : 'Add reply'}
            </CrmButton>
            {editing && <CrmButton type="button" onClick={startAdd}>Cancel</CrmButton>}
          </div>
        </div>

        <ul className="space-y-2">
          {(replies ?? []).map((reply) => {
            const canChange = reply.mine || (reply.shared && canShare);

            return (
              <li key={reply.id} className="crm-row flex items-start gap-3 rounded-[18px] p-3">
                <CrmTile icon={Zap} size="sm" />
                <div className="min-w-0 flex-1">
                  <p className="flex items-center gap-2 text-[13px] font-semibold text-ovs-crm-text-primary">
                    {reply.title}
                    {reply.shared && <span className="rounded-full bg-[#E7F0FF] px-1.5 py-0.5 text-[10px] font-semibold text-[#2F6BE4]">Team</span>}
                  </p>
                  <p className="line-clamp-2 text-[12px] leading-snug text-ovs-crm-text-muted">{reply.body}</p>
                  {reply.uses > 0 && <p className="mt-0.5 text-[11px] text-ovs-crm-text-muted">Used {reply.uses} time{reply.uses === 1 ? '' : 's'}</p>}
                </div>
                {canChange && (
                  <div className="flex shrink-0 gap-1">
                    <button
                      type="button"
                      onClick={() => startEdit(reply)}
                      aria-label={`Edit ${reply.title}`}
                      className="flex h-8 w-8 items-center justify-center rounded-full text-ovs-crm-text-muted hover:bg-white hover:text-ovs-crm-text-primary"
                    >
                      <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                    <button
                      type="button"
                      onClick={() => remove(reply)}
                      aria-label={`Remove ${reply.title}`}
                      className={cn('flex h-8 w-8 items-center justify-center rounded-full text-ovs-crm-text-muted hover:bg-white hover:text-ovs-crm-danger-text')}
                    >
                      <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                  </div>
                )}
              </li>
            );
          })}
          {replies !== null && replies.length === 0 && (
            <li>
              <CrmEmpty compact icon={Zap} title="Nothing saved yet" />
            </li>
          )}
        </ul>
      </CrmModal>
      {dialog}
    </div>
  );
}
