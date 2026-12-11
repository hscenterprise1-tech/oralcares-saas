import { useRef } from 'react';
import { Link } from '@inertiajs/react';
import * as Menu from '@radix-ui/react-dropdown-menu';
import { Plus } from 'lucide-react';
import type { ClinicContextProps } from '../types';
import { iconFor } from '../ui/visuals';
import { useIntake } from './IntakeContext';

/** The server's actions that open the intake in place rather than a page. */
const INTAKE: Record<string, 'new' | 'repeat'> = { new_case: 'new', repeat_case: 'repeat' };

/** The server's actions whose page is built. */
const PAGES = ['new_appointment', 'collect_payment', 'request_leave'];

const TILE: Record<string, string> = {
  brand: 'bg-[#CCFBF1] text-[#0F766E]',
  blue: 'bg-[#DBEAFE] text-[#1E40AF]',
  amber: 'bg-[#FEF3C7] text-[#92400E]',
  violet: 'bg-[#EDE9FE] text-[#6D28D9]',
};

const ITEM = 'flex cursor-pointer select-none items-center gap-3 rounded-xl px-2.5 py-2 outline-none data-[highlighted]:bg-[#F0F9FA]';

/**
 * "New": whatever this person may start from any page (a patient, a visit, an
 * appointment, a payment), as the server resolved it. Every route checks again.
 */
export function NewMenu({ clinic }: { clinic: ClinicContextProps }) {
  const intake = useIntake();
  // The intake opens once the menu has closed, so the dialog keeps focus.
  const pending = useRef<'new' | 'repeat' | null>(null);

  const actions = clinic.actions.filter((action) => {
    const mode = INTAKE[action.key];
    if (mode) {
      return mode === 'new' ? intake.canRegister : intake.available;
    }

    return PAGES.includes(action.key);
  });

  if (actions.length === 0) {
    return null;
  }

  return (
    <Menu.Root>
      <Menu.Trigger
        aria-label="Add new"
        className="inline-flex h-11 w-11 shrink-0 items-center justify-center gap-1.5 rounded-full bg-white text-[13.5px] font-bold text-[#0E5F68] shadow-[0_10px_20px_-10px_rgba(0,0,0,0.55)] hover:bg-[#ECFEFF] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#5EEAD4] sm:w-auto sm:pl-3 sm:pr-4"
      >
        <Plus className="h-5 w-5" strokeWidth={2.5} aria-hidden="true" />
        <span className="hidden sm:inline">New</span>
      </Menu.Trigger>
      <Menu.Portal>
        <Menu.Content
          align="end"
          sideOffset={10}
          collisionPadding={16}
          onCloseAutoFocus={(event) => {
            const mode = pending.current;
            if (mode) {
              pending.current = null;
              event.preventDefault();
              intake.open(mode);
            }
          }}
          className="z-50 w-[min(300px,calc(100vw-32px))] rounded-2xl border border-cx-nav-line bg-white p-1.5 shadow-cx-raised"
        >
          {actions.map((action) => {
            const Icon = iconFor(action.icon);
            const mode = INTAKE[action.key];
            const body = (
              <>
                <span aria-hidden="true" className={`grid h-10 w-10 shrink-0 place-items-center rounded-xl ${TILE[action.tone] ?? TILE.brand}`}>
                  <Icon className="h-5 w-5" strokeWidth={1.9} />
                </span>
                <span className="min-w-0">
                  <span className="block text-[13.5px] font-semibold text-cx-nav-ink">{action.label}</span>
                  <span className="block text-[12px] text-cx-text-3">{action.description}</span>
                </span>
              </>
            );

            return mode ? (
              <Menu.Item key={action.key} onSelect={() => (pending.current = mode)} className={ITEM}>
                {body}
              </Menu.Item>
            ) : (
              <Menu.Item key={action.key} asChild className={ITEM}>
                <Link href={action.href ?? ''}>{body}</Link>
              </Menu.Item>
            );
          })}
        </Menu.Content>
      </Menu.Portal>
    </Menu.Root>
  );
}
