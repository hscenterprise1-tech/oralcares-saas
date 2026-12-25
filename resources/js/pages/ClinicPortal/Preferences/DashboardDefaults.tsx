import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { LayoutDashboard } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { cn } from '@/lib/utils';
import { SettingsTabs, type SettingsLinks } from '@/pages/ClinicPortal/Settings/SettingsTabs';
import { LayoutEditor, type EditableWidget, type LayoutChoice } from './LayoutEditor';

interface Props {
    settings_links: SettingsLinks;
    targets: { key: string; label: string; href: string }[];
    target: { key: string; label: string };
    widgets: EditableWidget[];
    section_labels: Record<string, string>;
    period: string;
    own: boolean;
    save_url: string;
}

/** The owner's starting Dashboard for everyone, or for one role. It arranges what a role may see; it gives nothing. */
export default function DashboardDefaults({ settings_links, targets, target, widgets, section_labels, period, own, save_url }: Props) {
    const [saving, setSaving] = useState(false);
    const send = (data: LayoutChoice | { reset: true }) => router.put(save_url, { ...data, for: target.key }, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });

    return (
        <ClinicPortalShell title="Default dashboards">
            <div className="mx-auto w-full max-w-3xl space-y-4 pb-6">
                <PageHeader title="Default dashboards" icon={LayoutDashboard} description="What each role starts with. Nobody gets anything their permissions do not allow, and each person can still arrange their own." />
                <SettingsTabs active="dashboard" links={settings_links} />
                <nav aria-label="Default for" className="flex flex-wrap gap-2">
                    {targets.map((item) => (
                        <Link
                            key={item.key}
                            href={item.href}
                            aria-current={item.key === target.key ? 'page' : undefined}
                            className={cn('inline-flex min-h-11 items-center rounded-full px-4 text-[13px] font-bold', item.key === target.key ? 'bg-[#0F766E] text-white' : 'bg-white text-[#334155] shadow-[0_1px_2px_rgba(16,24,40,0.08)]')}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>
                <LayoutEditor
                    key={target.key + JSON.stringify(widgets.map((widget) => [widget.id, widget.hidden, widget.full]))}
                    widgets={widgets}
                    labels={section_labels}
                    period={period}
                    saving={saving}
                    canReset={own}
                    resetLabel="Remove this default"
                    saveLabel={`Save for ${target.label}`}
                    onSave={send}
                    onReset={() => send({ reset: true })}
                />
            </div>
        </ClinicPortalShell>
    );
}
