import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowLeft, SlidersHorizontal } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { LayoutEditor, type EditableWidget, type LayoutChoice } from './LayoutEditor';

interface Props {
    widgets: EditableWidget[];
    section_labels: Record<string, string>;
    period: string;
    own: boolean;
    save_url: string;
    dashboard_url: string;
}

/** The member's own Dashboard: opened from the profile menu. */
export default function DashboardPreferences({ widgets, section_labels, period, own, save_url, dashboard_url }: Props) {
    const [saving, setSaving] = useState(false);
    const send = (data: LayoutChoice | { reset: true }) => router.put(save_url, { ...data }, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });

    return (
        <ClinicPortalShell title="Dashboard preferences">
            <div className="mx-auto w-full max-w-3xl space-y-4 pb-6">
                <PageHeader title="Dashboard preferences" icon={SlidersHorizontal} description="Choose what your Dashboard shows. Saved to your account." />
                <Link href={dashboard_url} className="inline-flex min-h-11 items-center gap-2 rounded-full px-2 text-[13.5px] font-bold text-[#0F766E]">
                    <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Back to Dashboard
                </Link>
                <LayoutEditor
                    key={JSON.stringify(widgets.map((widget) => [widget.id, widget.hidden, widget.full]))}
                    widgets={widgets}
                    labels={section_labels}
                    period={period}
                    saving={saving}
                    canReset={own}
                    resetLabel="Reset to default"
                    saveLabel="Save"
                    onSave={send}
                    onReset={() => send({ reset: true })}
                />
            </div>
        </ClinicPortalShell>
    );
}
