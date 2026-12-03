import React from 'react';
import { type LucideIcon } from 'lucide-react';
import { WelcomeCard } from '@/components/auth/WelcomeCard';
import { COMPANY_MODULES } from '@/ovs/layouts/sidebar-configs';
import { MODULE_ACCENTS, type CompanyModuleKey } from '@/pages/Company/design/crmAccent';

/** The product's modules, read from the one navigation registry so a new one appears here too. */
const MODULES = COMPANY_MODULES.filter(module => module.id !== 'home').map(module => ({
  id: module.id,
  label: module.label,
  icon: module.icon,
  href: module.items[0].href,
  accent: MODULE_ACCENTS[module.id as CompanyModuleKey] ?? MODULE_ACCENTS.home,
}));

const gradient = ([from, to]: readonly [string, string]) => `linear-gradient(135deg, ${from}, ${to})`;

/**
 * The error side: the welcome card's colours, with the status number or the
 * page's icon in the middle. `progress` (0–1) draws a countdown ring around it.
 */
export function StatusArt({
  code,
  codeSuffix,
  icon: Icon,
  progress,
}: {
  code?: string;
  codeSuffix?: string;
  icon?: LucideIcon;
  progress?: number;
}) {
  return (
    <WelcomeCard className="h-full min-h-[200px] items-center justify-center lg:min-h-[520px]">
      <div
        aria-hidden="true"
        className="relative flex h-[160px] w-[160px] items-center justify-center rounded-full bg-white/95 text-ovs-crm-text-primary shadow-[0_36px_80px_-20px_rgba(15,23,60,0.55)] ring-8 ring-white/30 lg:h-[290px] lg:w-[290px] lg:ring-[14px]"
      >
        {progress !== undefined && (
          <svg viewBox="0 0 100 100" className="absolute inset-2 -rotate-90">
            <circle cx="50" cy="50" r="48" fill="none" strokeWidth="1.5" className="stroke-ovs-crm-border-soft" />
            <circle
              cx="50"
              cy="50"
              r="48"
              fill="none"
              strokeWidth="2.5"
              strokeLinecap="round"
              pathLength={1}
              strokeDasharray={`${Math.max(0, Math.min(1, progress))} 1`}
              style={{ stroke: 'var(--crm-accent)', transition: 'stroke-dasharray 1s linear' }}
            />
          </svg>
        )}

        {code ? (
          <p
            className="bg-clip-text text-[64px] font-light leading-none tracking-[-0.06em] text-transparent lg:text-[120px]"
            style={{ backgroundImage: 'linear-gradient(135deg, #4162C9, #7C58CA 55%, #B961BA)' }}
          >
            {code}
            {codeSuffix && <span className="ml-1 text-[22px] tracking-normal lg:text-[34px]">{codeSuffix}</span>}
          </p>
        ) : (
          Icon && (
            <span
              className="flex h-[84px] w-[84px] items-center justify-center rounded-[28px] text-white lg:h-[136px] lg:w-[136px] lg:rounded-[40px]"
              style={{ background: 'linear-gradient(125deg, #4162C9, #7C58CA 55%, #B961BA)' }}
            >
              <Icon className="h-10 w-10 lg:h-16 lg:w-16" strokeWidth={1.5} />
            </span>
          )
        )}
      </div>
    </WelcomeCard>
  );
}

/** Where someone who landed in the wrong place most likely wanted to be. */
export function ModuleLinks() {
  return (
    <nav aria-label="Jump to a module" className="mt-7 border-t border-ovs-crm-border-soft pt-5">
      <p className="text-[12.5px] font-medium text-ovs-crm-text-secondary">Or jump to</p>
      <ul className="mt-3 grid grid-cols-3 gap-2">
        {MODULES.map(module => (
          <li key={module.id}>
            <a
              href={module.href}
              className="crm-lift flex flex-col items-center gap-2 rounded-[18px] border border-ovs-crm-border-soft bg-white px-1 py-3 text-[12px] font-semibold hover:border-ovs-crm-border-strong focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25"
            >
              <span className="flex h-9 w-9 items-center justify-center rounded-[12px] text-white" style={{ backgroundImage: gradient(module.accent) }}>
                <module.icon className="h-4 w-4" aria-hidden="true" />
              </span>
              {module.label}
            </a>
          </li>
        ))}
      </ul>
    </nav>
  );
}
