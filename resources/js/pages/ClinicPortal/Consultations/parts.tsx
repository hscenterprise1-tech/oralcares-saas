import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { Stethoscope, type LucideIcon } from 'lucide-react';
import { PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';

/*
 * The consultation screens' buttons, dialogs and cards, drawn by the patient design kit. They keep the props the
 * consultation forms already pass, so the forms and what they send stay as they are.
 */

type ButtonTone = 'primary' | 'secondary' | 'ghost' | 'danger';

export function Button({
  tone = 'secondary',
  size,
  icon,
  loading,
  ...rest
}: ButtonHTMLAttributes<HTMLButtonElement> & { tone?: ButtonTone; size?: 'sm' | 'md'; icon?: LucideIcon; loading?: boolean }) {
  const variant = tone !== 'secondary' ? tone : size === 'sm' ? 'small' : 'secondary';

  return <PButton variant={variant} icon={icon} loading={loading} {...rest} />;
}

export function Modal({
  open,
  onOpenChange,
  title,
  description,
  size = 'md',
  footer,
  icon = Stethoscope,
  children,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description?: ReactNode;
  size?: 'sm' | 'md' | 'lg' | 'xl' | 'wide';
  footer?: ReactNode;
  icon?: LucideIcon;
  children: ReactNode;
}) {
  return open ? (
    <PatientDialog title={title} description={description} icon={icon} size={size === 'xl' ? 'wide' : size} footer={footer} onClose={() => onOpenChange(false)}>
      {children}
    </PatientDialog>
  ) : null;
}

/** One section of a visit: its tile, title, an optional action and the content. */
export function Block({ title, icon, tone = 'teal', aside, children }: { title: string; icon: LucideIcon; tone?: Tone; aside?: ReactNode; children: ReactNode }) {
  return (
    <SectionCard title={title} icon={icon} tone={tone} actions={aside}>
      {children}
    </SectionCard>
  );
}
