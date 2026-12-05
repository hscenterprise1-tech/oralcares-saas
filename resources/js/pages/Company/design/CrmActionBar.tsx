import React from 'react';
import { cn } from '@/lib/utils';

/** The floating pill itself, shared with the popup footer so every Save looks the same. */
export const CRM_ACTION_BAR =
  'rounded-[24px] border border-ovs-crm-border/70 bg-white/95 p-2.5 shadow-[0_-2px_12px_-6px_rgba(20,18,51,0.12),0_18px_40px_-14px_rgba(20,18,51,0.35)] backdrop-blur';

/**
 * A form's Save and Cancel, floating just above the foot of the screen (or of a
 * popup), so they are in reach from anywhere without scrolling.
 *
 * Put it as the last child of the form: it floats for as long as the form is on
 * screen and settles in place at the end of it.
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
  /** Inside a popup the bar sits on the popup's own edge. */
  inPopup?: boolean;
  className?: string;
}) {
  return (
    <div
      className={cn(
        CRM_ACTION_BAR,
        'sticky z-20 mt-4 flex flex-wrap items-center gap-x-3 gap-y-2',
        inPopup ? 'bottom-0' : 'bottom-3',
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
