import { useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Hero, PButton, SectionCard } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { SettingsTabs, type SettingsLinks } from './SettingsTabs';

interface Department {
  key: string;
  label: string;
  mode: string;
  provider: string | null;
}

const EXPLAIN: Record<string, string> = {
  internal: 'Orders go to a work list for staff whose role includes this department.',
  doctor: 'The doctor does the work and files the result from the order.',
  external: 'The order is a referral; the report is uploaded when it arrives.',
  none: 'Doctors cannot order this.',
};

export default function Departments({ departments, modes, links, update_url }: { departments: Department[]; modes: Record<string, string>; links: SettingsLinks; update_url: string }) {
  return (
    <ClinicPortalShell title="Departments">
      <div className="mx-auto max-w-4xl space-y-4">
        <SettingsTabs active="departments" links={links} />
        <Hero eyebrow="Settings" title="Departments" description="Say who does X-ray and lab work. A one-doctor clinic can leave everything with the doctor." />
        {departments.map((department) => (
          <DepartmentCard key={department.key} department={department} modes={modes} url={update_url} />
        ))}
      </div>
    </ClinicPortalShell>
  );
}

function DepartmentCard({ department, modes, url }: { department: Department; modes: Record<string, string>; url: string }) {
  const form = useForm({ department: department.key, mode: department.mode, provider: department.provider ?? '' });

  return (
    <SectionCard title={department.label} icon={Building2} tone="teal">
      <form onSubmit={(e) => { e.preventDefault(); form.put(url, { preserveScroll: true }); }} className="space-y-3">
        <div role="radiogroup" aria-label={department.label} className="grid gap-2 sm:grid-cols-2">
          {Object.entries(modes).map(([key, label]) => (
            <label key={key} className={cn('flex min-h-11 cursor-pointer items-start gap-2.5 rounded-2xl border p-3', form.data.mode === key ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#E2E8E7]')}>
              <input type="radio" name={department.key} checked={form.data.mode === key} onChange={() => form.setData('mode', key)} className="mt-0.5 h-5 w-5 shrink-0 accent-[#0F766E]" />
              <span className="min-w-0">
                <span className="block text-[14px] font-bold text-[#1D1D1F]">{label}</span>
                <span className="block text-[12px] leading-4 text-[#6E6E73]">{EXPLAIN[key]}</span>
              </span>
            </label>
          ))}
        </div>
        {form.data.mode === 'external' && (
          <label className="block text-[13px] font-semibold">
            Provider name
            <input value={form.data.provider} maxLength={150} onChange={(e) => form.setData('provider', e.target.value)} className="mt-1 h-11 w-full rounded-2xl border border-[#D2DCDA] bg-white px-3 text-[16px] font-normal" />
          </label>
        )}
        <PButton type="submit" variant="primary" loading={form.processing} disabled={form.processing || !form.isDirty}>Save</PButton>
      </form>
    </SectionCard>
  );
}
