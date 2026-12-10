import React from 'react';
import { router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Info, X } from 'lucide-react';
import { cn } from '@/lib/utils';

type Tone = 'success' | 'error' | 'warning';

interface Message {
  tone: Tone;
  text: string;
  id: number;
  /** A validation reason: it fades by itself and goes the moment the form is sent again. */
  transient?: boolean;
}

const LOOK: Record<Tone, { icon: React.ElementType; badge: string; label: string }> = {
  success: { icon: CheckCircle2, badge: 'bg-[#1F9D66]', label: 'Done' },
  warning: { icon: Info, badge: 'bg-[#D97706]', label: 'Check this' },
  error: { icon: AlertTriangle, badge: 'bg-[#DC3A40]', label: 'That did not work' },
};

/**
 * What the server said about the last action.
 *
 * Every save, send and refusal flashes a sentence; this is where it is read. A
 * success leaves on its own, a problem stays until it is closed.
 */
export function CrmFlash() {
  const flash = (usePage().props as { flash?: Partial<Record<Tone, string | null>> }).flash;
  const [messages, setMessages] = React.useState<Message[]>([]);
  const counter = React.useRef(0);

  React.useEffect(() => {
    const next = (['error', 'warning', 'success'] as Tone[])
      .filter((tone) => Boolean(flash?.[tone]))
      .map((tone) => ({ tone, text: flash?.[tone] as string, id: ++counter.current }));

    if (next.length > 0) setMessages(next);
  }, [flash]);

  /*
   * A refused form says why, wherever it was sent from.
   *
   * Many popups post and never read the validation errors back, so a refusal — an end date before
   * the start, a clash with an existing run — looked like a dead button. The first reason is shown
   * here; a form that also prints it beside its field simply says it twice.
   */
  React.useEffect(() => {
    const offError = router.on('error', (event) => {
      const errors = (event.detail?.errors ?? {}) as Record<string, string>;
      const first = Object.values(errors).find((text) => typeof text === 'string' && text !== '');

      if (first) setMessages([{ tone: 'error', text: first, id: ++counter.current, transient: true }]);
    });

    /* Sending again retires the last refusal, so it never sits over the button being pressed. */
    const offStart = router.on('start', () => setMessages((current) => current.filter((message) => !message.transient)));

    return () => {
      offError();
      offStart();
    };
  }, []);

  React.useEffect(() => {
    if (messages.length === 0 || messages.some((message) => message.tone !== 'success' && !message.transient)) return;

    const timer = window.setTimeout(() => setMessages([]), messages.some((message) => message.transient) ? 9000 : 6000);

    return () => window.clearTimeout(timer);
  }, [messages]);

  return (
    /* Announced even when it arrives with the page, so the region is always there. */
    <div aria-live="polite" className="pointer-events-none fixed inset-x-3 bottom-3 z-[90] flex flex-col items-center gap-2 sm:inset-x-auto sm:bottom-5 sm:right-5 sm:items-end">
      {messages.map((message) => {
        const look = LOOK[message.tone];

        return (
          <div
            key={message.id}
            role={message.tone === 'error' ? 'alert' : 'status'}
            className="crm-pop pointer-events-auto flex w-full max-w-[420px] items-start gap-3 rounded-[22px] bg-white p-3.5 shadow-[0_24px_48px_-20px_rgba(25,20,70,.45)] ring-1 ring-black/5"
          >
            <span className={cn('grid h-9 w-9 shrink-0 place-items-center rounded-full text-white', look.badge)}>
              <look.icon className="h-[18px] w-[18px]" aria-hidden="true" />
            </span>
            <div className="min-w-0 flex-1">
              <p className="text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">{look.label}</p>
              <p className="mt-0.5 break-words text-[13px] leading-[18px] text-ovs-crm-text-primary">{message.text}</p>
            </div>
            <button
              type="button"
              onClick={() => setMessages((current) => current.filter((item) => item.id !== message.id))}
              aria-label="Dismiss"
              className="grid h-8 w-8 shrink-0 place-items-center rounded-full text-ovs-crm-text-secondary hover:bg-ovs-crm-surface-inset"
            >
              <X className="h-4 w-4" aria-hidden="true" />
            </button>
          </div>
        );
      })}
    </div>
  );
}
