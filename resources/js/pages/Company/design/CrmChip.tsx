import React from 'react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { hueFor } from './crmHues';
import { brandHue } from './crmBrandHue';

/**
 * The coloured square that leads a row.
 *
 * In the module's colours unless a hue is given, which is for a row whose colour
 * says something — a campaign's state, a lead source's channel.
 */
export function CrmIconTile({ icon: Icon, hue, className }: { icon: LucideIcon; hue?: string; className?: string }) {
  return (
    <span
      className={cn('flex h-9 w-9 shrink-0 items-center justify-center rounded-[13px] text-white', ! hue && 'crm-tile', className)}
      style={hue ? { background: `linear-gradient(140deg, ${brandHue(hue)}, ${brandHue(hue)}B3)` } : undefined}
    >
      <Icon className="h-4 w-4" aria-hidden="true" />
    </span>
  );
}

/**
 * A short value in a wash of colour: a count, a tag, a channel.
 *
 * The text stays near-black so it is readable on every hue; the colour is in the
 * wash and the dot. Without a hue the label picks its own, always the same one.
 */
export function CrmChip({
  children,
  hue,
  dot = false,
  className,
}: {
  children: React.ReactNode;
  hue?: string;
  dot?: boolean;
  className?: string;
}) {
  const colour = brandHue(hue ?? hueFor(typeof children === 'string' ? children : 'chip'));

  return (
    <span
      className={cn(
        'inline-flex max-w-full items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[12px] font-semibold tabular-nums text-ovs-crm-text-primary',
        className
      )}
      style={{ backgroundColor: `${colour}24` }}
    >
      {dot && <span className="h-1.5 w-1.5 shrink-0 rounded-full" style={{ backgroundColor: colour }} aria-hidden="true" />}
      <span className="truncate">{children}</span>
    </span>
  );
}
