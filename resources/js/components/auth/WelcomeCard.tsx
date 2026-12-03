import React from 'react';
import { cn } from '@/lib/utils';

const greeting = (): string => {
  const hour = new Date().getHours();

  return hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
};

/**
 * The dashboard's welcome card, standing beside the form: the same colours, so
 * the page before the sign-in and the page after it look like one product.
 * Given children, it carries those in place of the greeting.
 */
export function WelcomeCard({ className, children }: { className?: string; children?: React.ReactNode }) {
  return (
    <div className={cn('crm-hero flex flex-col rounded-[28px] p-5 lg:p-12', className)}>
      {/* Thin rings leaving the corner, to give the large card some depth. */}
      <div aria-hidden="true" className="pointer-events-none absolute -bottom-56 -right-44 hidden h-[520px] w-[520px] rounded-full border border-white/20 lg:block" />
      <div aria-hidden="true" className="pointer-events-none absolute -bottom-80 -right-64 hidden h-[760px] w-[760px] rounded-full border border-white/10 lg:block" />

      {children ?? (
        <>
          <p className="relative self-start rounded-full bg-black/20 px-3 py-1.5 text-[11.5px] font-semibold backdrop-blur">
            {new Date().toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' })}
          </p>

          <div className="relative [text-shadow:0_1px_10px_rgba(25,12,60,.3)] lg:my-auto">
            {/* Below the two-column width the form must stay in view, so the card is kept short. */}
            <p className="mt-2.5 text-[24px] font-light leading-[1.15] tracking-[-0.035em] sm:text-[30px] lg:mt-0 lg:text-[52px] xl:text-[64px] lg:leading-[1.08]">
              {greeting()}
              <span className="block lg:mt-2">
                All your work, <span className="lg:block">in one place.</span>
              </span>
            </p>
            <p className="mt-5 hidden max-w-[34ch] text-[16px] leading-relaxed lg:block">
              Sign in to see your calls, demos, messages and payments.
            </p>
          </div>
        </>
      )}
    </div>
  );
}
