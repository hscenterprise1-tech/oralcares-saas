import type { CrmStatusTone } from '@/pages/Company/design';

/**
 * `EmploymentStatus`, named once for every screen that shows or sets it.
 * Only `active` can sign in.
 */
export const EMPLOYMENT_STATUSES: { value: string; label: string; tone: CrmStatusTone; hue: string }[] = [
  { value: 'pending_invitation', label: 'Not invited', tone: 'warn', hue: '#E8912D' },
  { value: 'invited', label: 'Invited', tone: 'warn', hue: '#E8912D' },
  { value: 'verified', label: 'Verified', tone: 'good', hue: '#1F9D66' },
  { value: 'active', label: 'Active', tone: 'good', hue: '#1F9D66' },
  { value: 'inactive', label: 'Inactive', tone: 'neutral', hue: '#6B7488' },
  { value: 'suspended', label: 'Suspended', tone: 'bad', hue: '#E5484D' },
  { value: 'resigned', label: 'Resigned', tone: 'bad', hue: '#E5484D' },
];

export const employmentStatus = (value: string | null | undefined) =>
  EMPLOYMENT_STATUSES.find((status) => status.value === value) ?? {
    value: value ?? '',
    label: value ? value.replace(/_/g, ' ') : 'Unknown',
    tone: 'neutral' as CrmStatusTone,
    hue: '#6B7488',
  };

export const employeeDate = (value: string | null | undefined) => {
  if (! value) return '—';

  const date = new Date(value);

  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};
