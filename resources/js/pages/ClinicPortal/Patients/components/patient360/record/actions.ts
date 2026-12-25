import { router } from '@inertiajs/react';
import { CalendarPlus, ClipboardList, ClipboardPlus, FlaskConical, FolderHeart, MessageSquareText, Pencil, Pill as PillIcon, Play, Printer, Receipt, ShieldCheck, Upload, UserRoundCog, Wallet, BellRing, type LucideIcon } from 'lucide-react';
import { useIntake } from '@/clinic/shell/IntakeContext';
import type { Patient360Action, Patient360Props } from '../types';
import type { TabKey } from './tabs';

/*
 * The server's actions (`Patient360SectionPolicy::actions`) as buttons: what
 * each does on this page. An action the server did not offer is not here.
 */

export type RecordButton = { key: string; label: string; icon: LucideIcon; href?: string; run?: () => void };

const LOOK: Record<string, [string, LucideIcon]> = {
  continue_consultation: ['Continue consultation', Play],
  start_consultation: ['Start consultation', Play],
  check_in: ['Check in', ClipboardPlus],
  book: ['Book appointment', CalendarPlus],
  collect_payment: ['Collect payment', Wallet],
  checkout: ['Bill consultation', Receipt],
  follow_up: ['Add follow-up', BellRing],
  communication: ['Messages', MessageSquareText],
  upload_document: ['Upload document', Upload],
  print: ['Print summary', Printer],
  prescribe: ['Write prescription', PillIcon],
  order_investigation: ['Order investigation', FlaskConical],
  treatment_plan: ['Treatment plan', FolderHeart],
  edit: ['Edit details', Pencil],
  transfer: ['Assign doctor', UserRoundCog],
  approvals: ['Approvals', ShieldCheck],
};

export const FALLBACK_ICON = ClipboardList;

export function useRecordButtons(
  props: Patient360Props,
  go: (tab: TabKey) => void,
  has: (tab: TabKey) => boolean,
  onAssign: () => void,
): { button: (key: string) => RecordButton | null; buttons: (RecordButton & { kind: Patient360Action['kind'] })[] } {
  const { patient, actions, links, overview } = props;
  const intake = useIntake();
  const merged = patient.status === 'merged';

  const build = (action: Patient360Action): RecordButton | null => {
    const look = LOOK[action.key];
    if (!look || !action.available) {
      return null;
    }
    const base = { key: action.key, label: action.key === 'start_consultation' ? action.label : look[0], icon: look[1] };
    switch (action.key) {
      case 'check_in':
        return intake.available && !merged ? { ...base, run: () => intake.open('repeat', { id: patient.id, uhid: patient.uhid, name: patient.name }) } : null;
      case 'start_consultation':
        return action.url ? { ...base, run: () => router.post(action.url as string) } : null;
      case 'book':
        return links.calendar && !merged
          ? {
              ...base,
              run: () => {
                window.sessionStorage.setItem('oralcares:book-patient', JSON.stringify({ id: patient.id, name: patient.name, uhid: patient.uhid, phone: patient.phone }));
                router.visit(`${links.calendar}?book=1`);
              },
            }
          : null;
      // Money is taken on the Billing page, opened on this patient; offered only while something is owed.
      case 'collect_payment':
        return (overview?.summary.finance?.outstanding ?? 0) > 0 && links.bills ? { ...base, href: links.bills } : null;
      case 'follow_up':
        return has('followups') ? { ...base, run: () => go('followups') } : null;
      case 'communication':
        return has('activity') ? { ...base, run: () => go('activity') } : null;
      case 'upload_document':
        return has('documents') ? { ...base, run: () => go('documents') } : null;
      case 'transfer':
        return action.url && !merged ? { ...base, run: onAssign } : null;
      default:
        return action.url ? { ...base, href: action.url } : null;
    }
  };

  const buttons = actions.flatMap((action) => {
    const built = build(action);

    return built ? [{ ...built, kind: action.kind }] : [];
  });

  return { button: (key: string) => buttons.find((item) => item.key === key) ?? null, buttons };
}
