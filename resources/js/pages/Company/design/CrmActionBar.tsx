import React from 'react';
import { cn } from '@/lib/utils';

/** The floating pill a page's Save sits in. */
const CRM_ACTION_BAR =
  'bottom-3 mt-4 rounded-[24px] border border-ovs-crm-border/70 bg-white/95 p-2.5 shadow-[0_-2px_12px_-6px_rgba(20,18,51,0.12),0_18px_40px_-14px_rgba(20,18,51,0.35)] backdrop-blur';

/** A popup's buttons: a plain strip along its bottom edge, not a second card floating inside the first. */
export const CRM_POPUP_FOOTER = 'border-t border-ovs-crm-border/60 bg-white px-5 py-3.5 sm:px-6';

/**
 * A form's Save and Cancel, kept in reach from anywhere without scrolling: a
 * floating pill on a page, a flat footer in a popup.
 *
 * Put it as the last child of the form: it holds the bottom for as long as the
 * form is on screen and settles in place at the end of it.
 */
export function CrmActionBar({
  children,
  back,
  note,
  inPopup = false,
  className,
}: {
  children: React.ReactNode;
  /** A step-back button, held at the left end. */
  back?: React.ReactNode;
  /** A line on the left: what is still missing, or that something is unsaved. */
  note?: React.ReactNode;
  /** Inside a popup the bar is the popup's footer. */
  inPopup?: boolean;
  className?: string;
}) {
  const bar = React.useRef<HTMLDivElement>(null);

  /*
   * Tabbing to a field near the bottom scrolls it to the very edge of the
   * screen, which is exactly where the floating pill sits. Telling the page how
   * tall the pill is keeps a focused field clear of it.
   */
  React.useEffect(() => {
    const element = bar.current;

    if (inPopup || !element) {
      return;
    }

    const root = document.documentElement;
    const keepClear = () => root.style.setProperty('scroll-padding-bottom', `${element.offsetHeight + 36}px`);

    keepClear();

    const observer = new ResizeObserver(keepClear);
    observer.observe(element);

    return () => {
      observer.disconnect();
      root.style.removeProperty('scroll-padding-bottom');
    };
  }, [inPopup]);

  return (
    <div
      ref={bar}
      className={cn(
        'sticky z-20 flex flex-wrap items-center gap-x-3 gap-y-2',
        // The negative offsets undo the popup body's padding, so the strip reaches all three edges.
        inPopup ? [CRM_POPUP_FOOTER, '-bottom-5 -mx-5 -mb-5 mt-5 sm:-mx-6'] : CRM_ACTION_BAR,
        className
      )}
    >
      {back}
      {note && <div className="min-w-0 flex-1 basis-[150px] px-1.5 text-[12px] text-ovs-crm-text-muted">{note}</div>}

      {/* Grouped, so a long note takes its own line and the buttons stay together. */}
      <div className="ml-auto flex flex-wrap items-center justify-end gap-2">{children}</div>
    </div>
  );
}
