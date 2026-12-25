import React from 'react';
import { createPortal } from 'react-dom';
import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { useFocusTrap } from '../hooks/useFocusTrap';
import { useEscape, useOutsideClick } from '../hooks/useEscape';
import { useSubmitOnce } from '../hooks/useSubmitOnce';
import { Button } from './Button';
import { focusRing } from './styles';

/* ───────────── Scroll lock shared by every modal layer ───────────── */

let locks = 0;

function useScrollLock(active: boolean) {
  React.useEffect(() => {
    if (!active) {
      return;
    }

    locks += 1;
    document.body.style.overflow = 'hidden';

    return () => {
      locks -= 1;

      if (locks === 0) {
        document.body.style.overflow = '';
      }
    };
  }, [active]);
}

/* ───────────── Dialog ───────────── */

const DIALOG_SIZE = { sm: 'max-w-md', md: 'max-w-xl', lg: 'max-w-3xl' } as const;

export interface DialogProps {
  open: boolean;
  onClose: () => void;
  title: string;
  description?: string;
  size?: keyof typeof DIALOG_SIZE;
  /** Action row; rendered in a footer that is always visible. */
  footer?: React.ReactNode;
  /** When false, Escape and a click outside do not close it (a save in progress). */
  dismissible?: boolean;
  children?: React.ReactNode;
}

/**
 * A centred modal dialog.
 *
 * Labelled by its title, traps focus, closes on Escape and on a click outside
 * (unless `dismissible` is false), locks page scrolling, and always fits the
 * viewport: the body scrolls, the header and footer do not.
 */
export function Dialog({ open, onClose, title, description, size = 'md', footer, dismissible = true, children }: DialogProps) {
  const panel = React.useRef<HTMLDivElement>(null);
  const titleId = React.useId();
  const descriptionId = React.useId();

  useScrollLock(open);
  useFocusTrap(open, panel);
  useEscape(open && dismissible, onClose);

  if (!open) {
    return null;
  }

  return createPortal(
    <div className="fixed inset-0 z-co-modal flex items-end justify-center sm:items-center sm:p-4">
      <div className="absolute inset-0 bg-co-overlay" aria-hidden onClick={dismissible ? onClose : undefined} />
      <div
        ref={panel}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={description ? descriptionId : undefined}
        tabIndex={-1}
        className={cn(
          'relative flex max-h-[calc(100dvh-1rem)] w-full flex-col rounded-t-co-xl bg-co-surface shadow-co-lg sm:max-h-[calc(100dvh-2rem)] sm:rounded-co-xl',
          DIALOG_SIZE[size]
        )}
      >
        <header className="flex items-start justify-between gap-4 border-b border-co-line px-5 py-4">
          <div className="min-w-0">
            <h2 id={titleId} className="text-co-lg font-semibold text-co-ink">
              {title}
            </h2>
            {description && (
              <p id={descriptionId} className="mt-1 text-co-sm text-co-text-muted">
                {description}
              </p>
            )}
          </div>
          <button type="button" onClick={onClose} disabled={!dismissible} aria-label="Close dialog" className={cn('-mr-1 rounded-co-md p-2 text-co-text-muted hover:bg-co-slate-100 hover:text-co-ink disabled:opacity-40', focusRing)}>
            <X className="h-5 w-5" aria-hidden />
          </button>
        </header>
        <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4">{children}</div>
        {footer && <footer className="flex flex-col-reverse gap-2 border-t border-co-line bg-co-surface-subtle px-5 py-3 sm:flex-row sm:justify-end sm:rounded-b-co-xl">{footer}</footer>}
      </div>
    </div>,
    document.body
  );
}

/* ───────────── Confirmation before a consequential action ───────────── */

export interface ConfirmDialogProps {
  open: boolean;
  onClose: () => void;
  /** Runs once, however many times the button is pressed; the dialog stays busy until it settles. */
  onConfirm: () => Promise<unknown> | unknown;
  title: string;
  description: React.ReactNode;
  confirmLabel?: string;
  cancelLabel?: string;
  /** Destructive turns the button red and focuses Cancel first. */
  destructive?: boolean;
}

/**
 * Asks before something that cannot be undone, or that spends money, sends a
 * message or removes access. The confirm button is guarded against a second
 * press while the first is running, and the dialog cannot be dismissed
 * mid-action.
 */
export function ConfirmDialog({ open, onClose, onConfirm, title, description, confirmLabel = 'Confirm', cancelLabel = 'Cancel', destructive = false }: ConfirmDialogProps) {
  const { run, pending } = useSubmitOnce();

  const confirm = async () => {
    await run(async () => {
      await onConfirm();
      onClose();
    });
  };

  return (
    <Dialog
      open={open}
      onClose={onClose}
      title={title}
      size="sm"
      dismissible={!pending}
      footer={
        <>
          <Button variant="tertiary" onClick={onClose} disabled={pending} data-autofocus={destructive ? true : undefined}>
            {cancelLabel}
          </Button>
          <Button variant={destructive ? 'destructive' : 'primary'} onClick={confirm} loading={pending} data-autofocus={destructive ? undefined : true}>
            {confirmLabel}
          </Button>
        </>
      }
    >
      <div className="text-co-base text-co-text-secondary">{description}</div>
    </Dialog>
  );
}

/* ───────────── Dropdown menu ───────────── */

export interface MenuItem {
  key: string;
  label: string;
  icon?: React.ComponentType<{ className?: string; 'aria-hidden'?: boolean }>;
  href?: string;
  onSelect?: () => void;
  destructive?: boolean;
  disabled?: boolean;
  /** Draws a divider above this item. */
  separated?: boolean;
  /** A small heading drawn above the first item of each group. */
  group?: string;
}

/**
 * A button that opens a menu. Arrow keys, Home and End move between items,
 * Enter or Space selects, Escape closes and returns focus to the button, and a
 * press outside closes it.
 */
export function DropdownMenu({
  trigger,
  items,
  align = 'right',
  header,
  className,
}: {
  trigger: (props: { open: boolean; props: React.ButtonHTMLAttributes<HTMLButtonElement> & { ref: React.Ref<HTMLButtonElement> } }) => React.ReactNode;
  items: MenuItem[];
  align?: 'left' | 'right';
  header?: React.ReactNode;
  className?: string;
}) {
  const [open, setOpen] = React.useState(false);
  const button = React.useRef<HTMLButtonElement>(null);
  const root = React.useRef<HTMLDivElement>(null);
  const menu = React.useRef<HTMLDivElement>(null);
  const id = React.useId();

  const close = React.useCallback(() => setOpen(false), []);
  useEscape(open, () => {
    close();
    button.current?.focus();
  });
  useOutsideClick(open, [root], close);

  React.useEffect(() => {
    if (open) {
      menu.current?.querySelector<HTMLElement>('[role="menuitem"]:not([aria-disabled="true"])')?.focus();
    }
  }, [open]);

  const onMenuKeyDown = (event: React.KeyboardEvent) => {
    const entries = Array.from(menu.current?.querySelectorAll<HTMLElement>('[role="menuitem"]:not([aria-disabled="true"])') ?? []);
    const index = entries.indexOf(document.activeElement as HTMLElement);
    const move = (target: number) => {
      event.preventDefault();
      entries[(target + entries.length) % entries.length]?.focus();
    };

    if (event.key === 'ArrowDown') move(index + 1);
    else if (event.key === 'ArrowUp') move(index - 1);
    else if (event.key === 'Home') move(0);
    else if (event.key === 'End') move(entries.length - 1);
    else if (event.key === 'Tab') close();
  };

  const select = (item: MenuItem) => {
    if (item.disabled) {
      return;
    }

    close();
    item.onSelect?.();
  };

  const itemClass = (item: MenuItem) =>
    cn(
      'flex w-full items-center gap-3 rounded-co-md px-3 py-2 text-left text-co-base outline-none transition-colors duration-co-fast',
      'focus-visible:bg-co-slate-100 hover:bg-co-slate-100',
      item.destructive ? 'text-co-danger-fg' : 'text-co-ink',
      item.disabled && 'cursor-not-allowed opacity-50'
    );

  return (
    <div ref={root} className={cn('relative', className)}>
      {trigger({
        open,
        props: {
          ref: button,
          'aria-haspopup': 'menu',
          'aria-expanded': open,
          'aria-controls': open ? id : undefined,
          onClick: () => setOpen((value) => !value),
        },
      })}
      {open && (
        <div
          ref={menu}
          id={id}
          role="menu"
          onKeyDown={onMenuKeyDown}
          className={cn(
            'absolute top-full z-co-dropdown mt-2 max-h-[70vh] w-64 overflow-y-auto rounded-co-lg border border-co-line bg-co-surface p-1.5 shadow-co-lg',
            align === 'right' ? 'right-0' : 'left-0'
          )}
        >
          {header && <div className="mb-1 border-b border-co-line px-3 pb-2 pt-1.5">{header}</div>}
          {items.map((item, index) => (
            <React.Fragment key={item.key}>
              {item.separated && !item.group && <div role="separator" className="my-1 h-px bg-co-line" />}
              {item.group && item.group !== items[index - 1]?.group && (
                <p role="presentation" className="px-3 pb-1 pt-2 text-co-xs font-semibold uppercase tracking-co-label text-co-text-muted">
                  {item.group}
                </p>
              )}
              {item.href && !item.disabled ? (
                <Link role="menuitem" href={item.href} className={itemClass(item)} onClick={() => select(item)}>
                  {item.icon && <item.icon className="h-4 w-4 shrink-0 text-co-text-muted" aria-hidden />}
                  {item.label}
                </Link>
              ) : (
                <button role="menuitem" type="button" aria-disabled={item.disabled || undefined} className={itemClass(item)} onClick={() => select(item)}>
                  {item.icon && <item.icon className={cn('h-4 w-4 shrink-0', item.destructive ? '' : 'text-co-text-muted')} aria-hidden />}
                  {item.label}
                </button>
              )}
            </React.Fragment>
          ))}
        </div>
      )}
    </div>
  );
}

/* ───────────── Popover and tooltip ───────────── */

/** A small floating panel anchored under its trigger. Not a menu: it holds any content. */
export function Popover({
  trigger,
  children,
  label,
  align = 'left',
  onOpenChange,
  className,
}: {
  trigger: (props: { open: boolean; close: () => void; props: React.ButtonHTMLAttributes<HTMLButtonElement> }) => React.ReactNode;
  children: React.ReactNode | ((api: { close: () => void }) => React.ReactNode);
  label: string;
  align?: 'left' | 'right';
  onOpenChange?: (open: boolean) => void;
  className?: string;
}) {
  const [open, setOpen] = React.useState(false);
  const root = React.useRef<HTMLDivElement>(null);
  const id = React.useId();

  const change = React.useCallback(
    (next: boolean) => {
      setOpen(next);
      onOpenChange?.(next);
    },
    [onOpenChange]
  );
  const close = React.useCallback(() => change(false), [change]);

  useEscape(open, close);
  useOutsideClick(open, [root], close);

  return (
    <div ref={root} className="relative inline-block">
      {trigger({ open, close, props: { 'aria-haspopup': 'dialog', 'aria-expanded': open, 'aria-controls': open ? id : undefined, onClick: () => change(!open) } })}
      {open && (
        <div
          id={id}
          role="dialog"
          aria-label={label}
          className={cn(
            'absolute top-full z-co-popover mt-2 w-72 rounded-co-lg border border-co-line bg-co-surface p-4 shadow-co-lg',
            align === 'right' ? 'right-0' : 'left-0',
            className
          )}
        >
          {typeof children === 'function' ? children({ close }) : children}
        </div>
      )}
    </div>
  );
}

/**
 * A short explanation on hover and keyboard focus.
 *
 * For supplementary text only: never the sole place an essential instruction
 * lives, because touch screens do not hover.
 */
export function Tooltip({ text, children }: { text: string; children: React.ReactElement<React.HTMLAttributes<HTMLElement>> }) {
  const [open, setOpen] = React.useState(false);
  const id = React.useId();

  useEscape(open, () => setOpen(false));

  return (
    <span className="relative inline-flex" onMouseEnter={() => setOpen(true)} onMouseLeave={() => setOpen(false)} onFocus={() => setOpen(true)} onBlur={() => setOpen(false)}>
      {React.cloneElement(children, { 'aria-describedby': open ? id : undefined })}
      {open && (
        <span id={id} role="tooltip" className="pointer-events-none absolute bottom-full left-1/2 z-co-tooltip mb-2 w-max max-w-[16rem] -translate-x-1/2 rounded-co-md bg-co-navy-900 px-2.5 py-1.5 text-co-xs font-medium text-white shadow-co-md">
          {text}
        </span>
      )}
    </span>
  );
}
