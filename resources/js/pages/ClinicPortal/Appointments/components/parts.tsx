import { Chip } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { initials, providerTone, statusStyle, statusTone } from '../lib/status';

/* The small pieces every appointment screen draws the same way. */

export function StatusChip({ status }: { status: string }) {
  return (
    <Chip tone={statusTone(status)}>
      <span className={cn('h-2 w-2 rounded-full', statusStyle(status).dot)} aria-hidden="true" />
      {statusStyle(status).label}
    </Chip>
  );
}

export function ProviderAvatar({ id, name, size = 'md' }: { id: number | null; name: string | null; size?: 'sm' | 'md' | 'lg' }) {
  return (
    <span
      aria-hidden="true"
      className={cn('grid shrink-0 place-items-center rounded-full font-bold', providerTone(id), size === 'sm' ? 'h-6 w-6 text-[12px]' : size === 'lg' ? 'h-12 w-12 text-[15px]' : 'h-9 w-9 text-[12px]')}
    >
      {initials(name)}
    </span>
  );
}
