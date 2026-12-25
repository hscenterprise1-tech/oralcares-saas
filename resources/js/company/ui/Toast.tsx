import React from 'react';
import { router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Info, X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { focusRing } from './styles';

export type ToastTone = 'success' | 'warning' | 'error';

export interface ToastMessage {
  id: number;
  tone: ToastTone;
  text: string;
  /** A validation reason: it fades by itself and goes the moment a form is sent again. */
  transient?: boolean;
}

const LOOK: Record<ToastTone, { icon: React.ComponentType<{ className?: string; 'aria-hidden'?: boolean }>; tone: string; label: string }> = {
  success: { icon: CheckCircle2, tone: 'bg-co-success-bg text-co-success-fg', label: 'Done' },
  warning: { icon: Info, tone: 'bg-co-warning-bg text-co-warning-fg', label: 'Check this' },
  error: { icon: AlertTriangle, tone: 'bg-co-danger-bg text-co-danger-fg', label: 'That did not work' },
};

interface ToastContextValue {
  show: (tone: ToastTone, text: string) => void;
}

const ToastContext = React.createContext<ToastContextValue>({ show: () => undefined });

/** Show a message from any component: `const toast = useToast(); toast.show('success', 'Saved')`. */
export function useToast() {
  return React.useContext(ToastContext);
}

/**
 * The portal's one place for messages.
 *
 * It shows what the server flashed after the last action (`flash.success`,
 * `flash.warning`, `flash.error`) and the first validation error of any refused
 * form, so a refusal never looks like a dead button. A success leaves on its
 * own; a problem stays until it is closed.
 */
export function ToastProvider({ children }: { children: React.ReactNode }) {
  const flash = (usePage().props as { flash?: Partial<Record<ToastTone, string | null>> }).flash;
  const [messages, setMessages] = React.useState<ToastMessage[]>([]);
  const counter = React.useRef(0);

  const show = React.useCallback((tone: ToastTone, text: string) => {
    setMessages((current) => [...current, { id: ++counter.current, tone, text }]);
  }, []);

  React.useEffect(() => {
    const next = (['error', 'warning', 'success'] as ToastTone[])
      .filter((tone) => Boolean(flash?.[tone]))
      .map((tone) => ({ tone, text: flash?.[tone] as string, id: ++counter.current }));

    if (next.length > 0) {
      setMessages(next);
    }
  }, [flash]);

  React.useEffect(() => {
    const offError = router.on('error', (event) => {
      const errors = (event.detail?.errors ?? {}) as Record<string, string>;
      const first = Object.values(errors).find((text) => typeof text === 'string' && text !== '');

      if (first) {
        setMessages([{ tone: 'error', text: first, id: ++counter.current, transient: true }]);
      }
    });
    const offStart = router.on('start', () => setMessages((current) => current.filter((message) => !message.transient)));

    return () => {
      offError();
      offStart();
    };
  }, []);

  React.useEffect(() => {
    if (messages.length === 0 || messages.some((message) => message.tone !== 'success' && !message.transient)) {
      return;
    }

    const timer = window.setTimeout(() => setMessages([]), messages.some((message) => message.transient) ? 9000 : 6000);

    return () => window.clearTimeout(timer);
  }, [messages]);

  const value = React.useMemo(() => ({ show }), [show]);

  return (
    <ToastContext.Provider value={value}>
      {children}
      {/* The live region exists even when empty, so a message that arrives with the page is still announced. */}
      <div aria-live="polite" className="pointer-events-none fixed inset-x-3 bottom-3 z-co-toast flex flex-col items-center gap-2 sm:inset-x-auto sm:bottom-5 sm:right-5 sm:items-end">
        {messages.map((message) => {
          const look = LOOK[message.tone];

          return (
            <div key={message.id} role={message.tone === 'error' ? 'alert' : 'status'} className="pointer-events-auto flex w-full max-w-[420px] items-start gap-3 rounded-co-lg border border-co-line bg-co-surface p-3.5 shadow-co-lg">
              <span className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-full', look.tone)}>
                <look.icon className="h-4 w-4" aria-hidden />
              </span>
              <div className="min-w-0 flex-1">
                <p className="text-co-xs font-bold uppercase tracking-co-label text-co-text-muted">{look.label}</p>
                <p className="mt-0.5 break-words text-co-sm text-co-ink">{message.text}</p>
              </div>
              <button
                type="button"
                onClick={() => setMessages((current) => current.filter((item) => item.id !== message.id))}
                aria-label="Dismiss message"
                className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-co-md text-co-text-muted hover:bg-co-slate-100', focusRing)}
              >
                <X className="h-4 w-4" aria-hidden />
              </button>
            </div>
          );
        })}
      </div>
    </ToastContext.Provider>
  );
}
