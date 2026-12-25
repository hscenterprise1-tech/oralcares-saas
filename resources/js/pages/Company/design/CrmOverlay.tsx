import React from 'react';
import { X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { CrmButton } from './CrmControls';
import { CRM_POPUP_FOOTER } from './CrmActionBar';
import { describeOpener, focusTargetAfterClose } from './overlayFocus';

/**
 * Modals.
 *
 * There is deliberately no drawer here, and there should not be one anywhere in
 * the CRM. A slide-over is the default an interface reaches for when nobody
 * decided what a screen should be, and it reads that way. Anything worth
 * opening is either small enough to be a centred modal or substantial enough to
 * deserve its own page with its own URL.
 *
 * The behaviour contract is the reason this exists as a primitive: Escape
 * closes, a click on the scrim closes, focus moves into the panel on open and
 * returns to whatever opened it on close, and the page behind cannot scroll
 * while one is up. Every hand-rolled overlay in the CRM got some part of that
 * wrong — usually the focus return — and each got it wrong differently.
 */

/*
 * Safari and Firefox on a Mac do not focus a button when it is clicked, so when a dialog opens from a click
 * `document.activeElement` is the body and there is nothing to hand focus back to. Remember what was last
 * pressed so the dialog still knows what opened it.
 */
let lastPressed: HTMLElement | null = null;
let lastPressedAt = 0;

if (typeof document !== 'undefined') {
  const remember = (event: Event) => {
    lastPressed = (event.target as HTMLElement | null)?.closest?.('button, a[href], [role="button"], [role="menuitem"], summary') ?? null;
    lastPressedAt = Date.now();
  };

  document.addEventListener('pointerdown', remember, true);
  document.addEventListener('keydown', (event) => (event.key === 'Enter' || event.key === ' ') && remember(event), true);
}

let linkedLabelCounter = 0;

/**
 * Link each hand-written <label> in a dialog to the field that follows it.
 *
 * Most forms here put a label beside a control in the same block without giving the pair an id, so a screen
 * reader announces the field with no name at all. Inside one block the controls and labels are read in order
 * and each label that names nothing is tied to the next control that has no name; a label that already wraps
 * its control, has `for`, or whose control is named some other way is left exactly as written.
 */
function linkLabels(panel: HTMLElement) {
  panel.querySelectorAll<HTMLElement>('label, input:not([type=hidden]), select, textarea').forEach((element, index, all) => {
    if (!(element instanceof HTMLLabelElement) || element.htmlFor || element.querySelector('input, select, textarea')) return;

    const block = element.parentElement;
    if (!block) return;

    for (let next = index + 1; next < all.length; next++) {
      const candidate = all[next];
      if (!block.contains(candidate)) return;
      if (candidate instanceof HTMLLabelElement) return;

      const named = (candidate as HTMLInputElement).labels?.length || candidate.getAttribute('aria-label') || candidate.getAttribute('aria-labelledby');
      if (named) return;

      if (!candidate.id) candidate.id = `crm-field-${++linkedLabelCounter}`;
      element.htmlFor = candidate.id;
      return;
    }
  });
}

function useLinkedLabels(panelRef: React.RefObject<HTMLElement | null>, open: boolean) {
  React.useEffect(() => {
    const panel = panelRef.current;
    if (!open || !panel) return;

    linkLabels(panel);
    const observer = new MutationObserver(() => linkLabels(panel));
    observer.observe(panel, { childList: true, subtree: true });

    return () => observer.disconnect();
  }, [open, panelRef]);
}

function useOverlayBehaviour(open: boolean, onClose: () => void) {
  const panelRef = React.useRef<HTMLDivElement>(null);

  /*
   * The latest `onClose`, read when a key is pressed. It used to be an effect dependency, and almost every
   * caller hands in a new arrow function on each render, so any render of the page behind the dialog re-ran
   * the effect: focus was thrown back to the opener and then to the panel, out of whatever field the reader
   * was typing in, and the element remembered as "the opener" could be the panel's own last focus.
   */
  const onCloseRef = React.useRef(onClose);
  onCloseRef.current = onClose;

  React.useEffect(() => {
    if (!open) return;

    /*
     * What opened the dialog. A field with `autoFocus` inside the panel has already taken focus by the time
     * this runs, so `activeElement` would be that field — which is gone when the dialog closes. Focus that is
     * inside the panel is therefore not the opener; the control that was just pressed is. Only a press from
     * the last moment counts: an older one is some other control.
     */
    const active = document.activeElement as HTMLElement | null;
    const insidePanel = !!(active && panelRef.current?.contains(active));
    const opener = active && active !== document.body && !insidePanel ? active : Date.now() - lastPressedAt < 1000 ? lastPressed : null;
    const description = describeOpener(opener);

    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        onCloseRef.current();
        return;
      }

      // aria-modal promises that the page behind is out of reach. Keep Tab and
      // Shift+Tab cycling inside the panel, and pull stray focus back in.
      if (event.key === 'Tab' && panelRef.current) {
        const focusable = Array.from(
          panelRef.current.querySelectorAll<HTMLElement>(
            'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
          )
        ).filter((element) => element.getClientRects().length > 0);

        if (focusable.length === 0) {
          event.preventDefault();
          panelRef.current.focus();
          return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        const active = document.activeElement;
        const outside = !panelRef.current.contains(active);

        if (event.shiftKey && (active === first || active === panelRef.current || outside)) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && (active === last || outside)) {
          event.preventDefault();
          first.focus();
        }
      }
    };

    const { overflow } = document.body.style;
    document.body.style.overflow = 'hidden';
    window.addEventListener('keydown', onKey);

    // Focus the panel itself rather than guessing at a first field: a text
    // input taking focus on open pops the keyboard on a phone before the
    // reader has seen what opened.
    panelRef.current?.focus();

    return () => {
      window.removeEventListener('keydown', onKey);
      document.body.style.overflow = overflow;

      /* The opener if it is still there; its twin if the page re-rendered it; else the page's content. */
      focusTargetAfterClose(
        opener,
        description,
        { getElementById: (id) => document.getElementById(id), querySelectorAll: (selector) => document.querySelectorAll<HTMLElement>(selector) },
        document.getElementById('company-main')
      )?.focus({ preventScroll: true });
    };
  }, [open]);

  return panelRef;
}

function Scrim({ onClose }: { onClose: () => void }) {
  return (
    <div
      className="crm-fade fixed inset-0 bg-[#08162B]/35 backdrop-blur-[5px]"
      onClick={onClose}
      aria-hidden="true"
    />
  );
}

/** A document number is one word to the reader, so "INV-2627-00002" never breaks at a hyphen. */
function keepNumbersWhole(title: string): React.ReactNode {
  return title.split(/(\S*-\d\S*)/).map((part, index) =>
    index % 2 ? (
      <span key={index} className="whitespace-nowrap">{part}</span>
    ) : (
      part
    )
  );
}

function OverlayHead({
  title,
  description,
  onClose,
}: {
  title: string;
  description?: string;
  onClose: () => void;
}) {
  return (
    <div className="crm-pop-head flex items-start gap-3 px-5 pb-4 pt-5 sm:px-6 sm:pt-6">
      <div className="min-w-0 flex-1">
        <h2 className="break-words text-[22px] font-light leading-[1.2] tracking-[-0.03em] text-ovs-crm-text-primary sm:text-[26px]">{keepNumbersWhole(title)}</h2>
        {description && <p className="mt-1.5 text-[12.5px] leading-[18px] text-ovs-crm-text-secondary">{description}</p>}
      </div>

      <button
        type="button"
        onClick={onClose}
        aria-label="Close"
        className="crm-lift flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-ovs-crm-ink text-white shadow-[0_8px_18px_-8px_rgba(14,17,22,0.6)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30 focus-visible:ring-offset-2"
      >
        <X className="h-4 w-4" aria-hidden="true" />
      </button>
    </div>
  );
}

/* ─────────────────────────────────────────────────────────────────── modal */

export function CrmModal({
  open,
  onClose,
  title,
  description,
  children,
  footer,
  size = 'md',
}: {
  open: boolean;
  onClose: () => void;
  title: string;
  description?: string;
  children: React.ReactNode;
  footer?: React.ReactNode;
  size?: 'sm' | 'md' | 'lg';
}) {
  const panelRef = useOverlayBehaviour(open, onClose);
  useLinkedLabels(panelRef, open);

  if (!open) return null;

  const width = { sm: 'max-w-md', md: 'max-w-xl', lg: 'max-w-3xl' }[size];

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center p-0 sm:items-center sm:p-6" role="presentation">
      <Scrim onClose={onClose} />

      <div
        ref={panelRef}
        role="dialog"
        aria-modal="true"
        aria-label={title}
        tabIndex={-1}
        className={cn(
          'crm-pop relative flex max-h-[92vh] w-full flex-col overflow-hidden bg-white shadow-[0_40px_80px_-30px_rgba(20,18,51,0.55)] focus:outline-none',
          'rounded-t-[30px] sm:rounded-[30px]',
          width
        )}
      >
        <OverlayHead title={title} description={description} onClose={onClose} />

        {/*
          `relative` makes this the containing block for absolutely positioned children. Without it a
          select's hidden native twin sat outside the scroll area, stretched the dialog's own scroll
          height, and a validation error scrolled the whole popup — header gone, footer floating mid-way.
        */}
        <div className="relative min-h-0 flex-1 overflow-y-auto px-5 pb-5 pt-1 sm:px-6">{children}</div>

        {footer && <div className={cn(CRM_POPUP_FOOTER, 'flex flex-wrap items-center justify-end gap-2')}>{footer}</div>}
      </div>
    </div>
  );
}

/* ──────────────────────────────────────────────────────────────── confirm */

/**
 * Destructive confirmation. The action's own verb goes on the button — "Delete
 * lead", never "OK" — so the button still reads correctly to someone who
 * skipped the sentence above it.
 */
export function CrmConfirm({
  open,
  onClose,
  onConfirm,
  title,
  description,
  confirmLabel,
  tone = 'danger',
  loading = false,
}: {
  open: boolean;
  onClose: () => void;
  onConfirm: () => void;
  title: string;
  description?: string;
  confirmLabel: string;
  tone?: 'danger' | 'primary';
  loading?: boolean;
}) {
  return (
    <CrmModal
      open={open}
      onClose={onClose}
      title={title}
      description={description}
      size="sm"
      footer={
        <>
          <CrmButton tone="ghost" onClick={onClose}>Cancel</CrmButton>
          <CrmButton tone={tone} onClick={onConfirm} loading={loading}>{confirmLabel}</CrmButton>
        </>
      }
    >
      <span className="sr-only">{description}</span>
    </CrmModal>
  );
}
