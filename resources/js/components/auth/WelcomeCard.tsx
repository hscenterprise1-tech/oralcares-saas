import React from 'react';
import { cn } from '@/lib/utils';
import { CrmHalftone } from '@/pages/Company/design/CrmSurface';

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
    <div
      className={cn('relative flex flex-col overflow-hidden rounded-[28px] p-5 text-white lg:p-12', className)}
      style={{ background: 'linear-gradient(125deg, #1E3A8A 0%, #2563EB 36%, #4A9DAB 70%, #6FCB9B 100%)' }}
    >
      <div aria-hidden="true" className="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-white/10 blur-2xl lg:h-96 lg:w-96" />
      <div aria-hidden="true" className="pointer-events-none absolute -bottom-24 left-1/4 h-56 w-56 rounded-full bg-[#F5C64B]/20 blur-3xl lg:h-96 lg:w-96" />
      {/* Thin rings leaving the corner, to give the large card some depth. */}
      <div aria-hidden="true" className="pointer-events-none absolute -bottom-56 -right-44 hidden h-[520px] w-[520px] rounded-full border border-white/20 lg:block" />
      <div aria-hidden="true" className="pointer-events-none absolute -bottom-80 -right-64 hidden h-[760px] w-[760px] rounded-full border border-white/10 lg:block" />
      <CrmHalftone className="opacity-40 lg:!h-56" />

      {children ?? (
        <>
          <p className="relative text-[12px] font-medium uppercase tracking-[0.14em] text-white/75">
            {new Date().toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' })}
          </p>

          <div className="relative lg:my-auto">
            {/* Below the two-column width the form must stay in view, so the card is kept short. */}
            <p className="mt-1.5 text-[22px] font-light leading-[1.2] tracking-[-0.02em] sm:text-[26px] lg:mt-0 lg:text-[44px] xl:text-[54px] lg:leading-[1.12]">
              {greeting()} <span aria-hidden="true">👋</span>
              <span className="block font-semibold lg:mt-2">
                All your work, <span className="lg:block">in one place.</span>
              </span>
            </p>
            <p className="mt-5 hidden max-w-[34ch] text-[16px] leading-relaxed text-white/85 lg:block">
              Sign in to see your calls, demos, messages and payments.
            </p>
          </div>
        </>
      )}
    </div>
  );
}
