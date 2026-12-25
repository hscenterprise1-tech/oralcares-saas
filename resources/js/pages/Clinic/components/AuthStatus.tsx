import React from 'react';
import { type LucideIcon } from 'lucide-react';

/**
 * What a sign-in page says when there is no form to fill in, such as a dead
 * link: the same heading and body type as the forms, under one icon.
 */
export function AuthStatus({ icon: Icon, title, children, action }: { icon: LucideIcon; title: string; children: React.ReactNode; action?: React.ReactNode }) {
  return (
    <div className="flex flex-col items-center text-center">
      <div className="mb-5 grid h-16 w-16 place-items-center rounded-[20px] bg-[#ECFDF9] text-[#0F766E]">
        <Icon className="h-7 w-7" aria-hidden="true" />
      </div>
      <h2 className="text-[26px] font-bold leading-tight tracking-[-0.035em] [text-wrap:balance]">{title}</h2>
      <p className="mt-2 text-[14px] leading-relaxed text-[#515154] [text-wrap:balance]">{children}</p>
      {action}
    </div>
  );
}
