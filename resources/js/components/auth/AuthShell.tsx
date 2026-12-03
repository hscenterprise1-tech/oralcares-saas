import React from 'react';
import { Head } from '@inertiajs/react';
import { type LucideIcon } from 'lucide-react';
import { ModuleLinks, StatusArt } from '@/components/auth/AuthArt';
import { AuthBrand } from '@/components/auth/AuthBrand';
import { WelcomeCard } from '@/components/auth/WelcomeCard';
import { MODULE_ACCENTS } from '@/pages/Company/design/crmAccent';

export interface AuthShellProps {
  /** The browser tab title. */
  pageTitle: string;
  formTitle: string;
  formSubtitle: React.ReactNode;
  /** The page's icon: the small tile on a sign-in page, the large mark on an error page. */
  icon?: LucideIcon;
  /** Which picture the coloured side carries. Pages with a `code` are error pages without saying so. */
  art?: 'welcome' | 'status';
  /** A status number such as 404, shown large on the coloured side. */
  code?: string;
  codeSuffix?: string;
  /** A countdown ring on the coloured side, from 1 down to 0. */
  progress?: number;
  /** Offer the product's modules under the buttons. */
  moduleLinks?: boolean;
  children?: React.ReactNode;
}

const [ACCENT, SECOND] = MODULE_ACCENTS.home;

/**
 * Every sign-in, recovery and error page, laid out as the app behind it is: the
 * same ground with cards standing on it — the dashboard's welcome card on one
 * side, the words and buttons in a card on the other. No box around the page.
 */
export function AuthShell({
  pageTitle,
  formTitle,
  formSubtitle,
  icon: Icon,
  code,
  art = code ? 'status' : 'welcome',
  codeSuffix,
  progress,
  moduleLinks = false,
  children,
}: AuthShellProps) {
  return (
    <div
      className="crm-ground flex min-h-screen w-full items-center justify-center bg-ovs-crm-canvas p-3 text-ovs-crm-text-primary sm:p-6"
      style={{ '--crm-accent': ACCENT, '--crm-accent-2': SECOND } as React.CSSProperties}
    >
      <Head title={`${pageTitle} — OralCares`} />

      <div className="grid w-full max-w-[560px] gap-4 lg:max-w-[1300px] lg:grid-cols-[1.25fr_1fr]">
        {/* A phone reads top to bottom, so the name leads there; beside the dashboard it heads the form. */}
        <AuthBrand className="py-3 lg:hidden" />

        <aside className="min-w-0">
          {art === 'welcome' ? <WelcomeCard className="h-full" /> : <StatusArt code={code} codeSuffix={codeSuffix} icon={Icon} progress={progress} />}
        </aside>

        <main className="crm-surface flex min-w-0 flex-col rounded-[28px] px-5 py-6 shadow-ovs-crmPanel sm:px-10 lg:min-h-[min(660px,calc(100vh-3rem))]">
          <div className="mx-auto my-auto w-full max-w-[400px] py-2 text-center">
            <AuthBrand className="mb-9 hidden lg:block" />

            {art === 'status' && code && !codeSuffix && (
              <p className="crm-soft mb-3 inline-flex rounded-full px-3 py-1 text-[12px] font-semibold">Error {code}</p>
            )}

            <h1 className="text-[32px] font-light leading-[1.15] tracking-[-0.04em] sm:text-[38px]">{formTitle}</h1>
            <p className="mt-2 break-words text-[14px] leading-relaxed text-ovs-crm-text-secondary">{formSubtitle}</p>

            {children && <div className="mt-6 space-y-4 text-left">{children}</div>}

            {moduleLinks && <ModuleLinks />}
          </div>

          <p className="pt-5 text-center text-[12px] text-ovs-crm-text-secondary">
            &copy; {new Date().getFullYear()}{' '}
            <a href="https://oralcares.in" target="_blank" rel="noopener noreferrer" className="font-semibold text-ovs-crm-text-primary hover:underline">
              OralCares.in
            </a>
          </p>
        </main>
      </div>
    </div>
  );
}
