import React from 'react';
import { cn } from '@/lib/utils';

/**
 * The company's name, in type alone — there is no logo. Set exactly as the app's
 * top bar sets it, only large, and centred on the column it heads.
 */
export function AuthBrand({ className }: { className?: string }) {
  return (
    <a
      href="/company/dashboard"
      aria-label="OralCares home"
      className={cn('block rounded-[16px] text-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25', className)}
    >
      <span className="text-[40px] font-bold leading-none tracking-[-0.03em] text-ovs-crm-text-primary lg:text-[48px]">OralCares</span>
    </a>
  );
}
