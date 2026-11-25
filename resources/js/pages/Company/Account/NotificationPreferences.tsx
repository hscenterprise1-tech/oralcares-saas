import React from 'react';
import { Link } from '@inertiajs/react';
import { ArrowLeft, BellRing, CheckCircle2, Mail, MessageCircle, MoonStar } from 'lucide-react';
import {
  CompanyShell,
  CrmButton,
  CrmFormField,
  CrmInput,
  CrmPageHead,
  CrmSection,
  CrmSelect,
} from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { moduleRail, moduleSettingsHref } from '@/ovs/layouts/sidebar-configs';
import { notificationApi } from './notificationApi';

/**
 * How the reader wants to be told: which channels, which kinds of event, and
 * when to stay quiet. Same API and same fields as the Blade page it replaces.
 */

interface Preferences {
  disabled_channels: string[];
  disabled_categories: string[];
  quiet_hours_start: string;
  quiet_hours_end: string;
  timezone: string;
}

interface ServerPreferences {
  id?: number;
  disabled_channels?: string[] | null;
  disabled_categories?: string[] | null;
  quiet_hours_start?: string | null;
  quiet_hours_end?: string | null;
  timezone?: string | null;
}

const CHANNELS = [
  { id: 'email', name: 'Email', description: 'Receive an email for notifications.', icon: Mail, hue: '#2F6BE4' },
  { id: 'whatsapp', name: 'WhatsApp', description: 'Receive messages on WhatsApp.', icon: MessageCircle, hue: '#2FA96B' },
];

const CATEGORIES = [
  { id: 'system', name: 'System alerts', hue: '#565F73' },
  { id: 'patient', name: 'Patient events', hue: '#2F6BE4' },
  { id: 'billing', name: 'Billing & invoices', hue: '#2AA79B' },
  { id: 'workflow', name: 'Workflow approvals', hue: '#7C6FE0' },
  { id: 'appointment', name: 'Appointments', hue: '#F59245' },
];

const TIMEZONES = [
  { value: 'Asia/Kolkata', label: 'India (IST)' },
  { value: 'UTC', label: 'UTC' },
  { value: 'America/New_York', label: 'Eastern Time' },
  { value: 'America/Los_Angeles', label: 'Pacific Time' },
];

const EMPTY: Preferences = {
  disabled_channels: [],
  disabled_categories: [],
  quiet_hours_start: '',
  quiet_hours_end: '',
  timezone: 'UTC',
};

function Toggle({ on, onChange, label }: { on: boolean; onChange: () => void; label: string }) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={on}
      aria-label={label}
      onClick={onChange}
      className={cn('relative h-6 w-11 shrink-0 rounded-full transition-colors', on ? 'bg-[#2FA96B]' : 'bg-ovs-crm-border')}
    >
      <span
        className={cn('absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all', on ? 'left-[22px]' : 'left-0.5')}
      />
    </button>
  );
}

export default function NotificationPreferences() {
  const [prefs, setPrefs] = React.useState<Preferences>(EMPTY);
  const [loading, setLoading] = React.useState(true);
  const [saving, setSaving] = React.useState(false);
  const [saved, setSaved] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);

  React.useEffect(() => {
    notificationApi<ServerPreferences>('/api/notifications/preferences')
      .then((data) => {
        if (data && data.id) {
          setPrefs({
            disabled_channels: data.disabled_channels ?? [],
            disabled_categories: data.disabled_categories ?? [],
            quiet_hours_start: data.quiet_hours_start ? data.quiet_hours_start.substring(0, 5) : '',
            quiet_hours_end: data.quiet_hours_end ? data.quiet_hours_end.substring(0, 5) : '',
            timezone: data.timezone || 'UTC',
          });
        }
      })
      .catch(() => setError('Could not load your saved preferences.'))
      .finally(() => setLoading(false));
  }, []);

  const toggle = (key: 'disabled_channels' | 'disabled_categories', id: string) =>
    setPrefs((current) => ({
      ...current,
      [key]: current[key].includes(id) ? current[key].filter((entry) => entry !== id) : [...current[key], id],
    }));

  const save = async () => {
    setSaving(true);
    setError(null);

    try {
      await notificationApi('/api/notifications/preferences', { method: 'POST', body: prefs });
      setSaved(true);
      window.setTimeout(() => setSaved(false), 3000);
    } catch {
      setError('Could not save. Try again.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <CompanyShell
      title="Notification preferences"
      rail={moduleRail('home')}
      settingsHref={moduleSettingsHref('home')}
    >
      <CrmPageHead
        eyebrow="Account"
        title="Notification preferences"
        description="Choose how you are told, what you are told about, and when to stay quiet."
        actions={
          <Link
            href={route('notifications.index')}
            className="inline-flex h-10 items-center gap-2 rounded-full border border-ovs-crm-border bg-white px-4 text-[13px] font-semibold text-ovs-crm-text-primary hover:bg-ovs-crm-surface-inset"
          >
            <ArrowLeft className="h-4 w-4" aria-hidden />
            Notifications
          </Link>
        }
      />

      <div className={cn('grid gap-5 pb-4 lg:grid-cols-2', loading && 'opacity-60')} aria-busy={loading}>
        <CrmSection
          title="Channels"
          description="In-app notifications cannot be turned off."
          icon={BellRing}
          hue="#2F6BE4"
        >
          <ul className="space-y-3">
            {CHANNELS.map((channel) => (
              <li key={channel.id} className="flex items-center gap-3 rounded-2xl bg-ovs-crm-surface-inset px-4 py-3">
                <span
                  className="grid h-10 w-10 shrink-0 place-items-center rounded-xl"
                  style={{ backgroundColor: `${channel.hue}1A`, color: channel.hue }}
                >
                  <channel.icon className="h-[18px] w-[18px]" aria-hidden />
                </span>
                <div className="min-w-0 flex-1">
                  <p className="text-[14px] font-semibold text-ovs-crm-text-primary">{channel.name}</p>
                  <p className="text-[12.5px] text-ovs-crm-text-secondary">{channel.description}</p>
                </div>
                <Toggle
                  label={channel.name}
                  on={! prefs.disabled_channels.includes(channel.id)}
                  onChange={() => toggle('disabled_channels', channel.id)}
                />
              </li>
            ))}
          </ul>
        </CrmSection>

        <CrmSection
          title="Quiet hours"
          description="Notifications are muted in this window. Urgent ones still come through."
          icon={MoonStar}
          hue="#7C6FE0"
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <CrmFormField label="Start">
              <CrmInput
                type="time"
                value={prefs.quiet_hours_start}
                onChange={(e) => setPrefs({ ...prefs, quiet_hours_start: e.target.value })}
              />
            </CrmFormField>
            <CrmFormField label="End">
              <CrmInput
                type="time"
                value={prefs.quiet_hours_end}
                onChange={(e) => setPrefs({ ...prefs, quiet_hours_end: e.target.value })}
              />
            </CrmFormField>
          </div>
          <div className="mt-4">
            <CrmFormField label="Timezone">
              <CrmSelect value={prefs.timezone} onChange={(e) => setPrefs({ ...prefs, timezone: e.target.value })}>
                {TIMEZONES.map((zone) => (
                  <option key={zone.value} value={zone.value}>{zone.label}</option>
                ))}
              </CrmSelect>
            </CrmFormField>
          </div>
        </CrmSection>

        <CrmSection
          title="What you hear about"
          description="Select which kinds of event notify you."
          icon={BellRing}
          hue="#2AA79B"
          className="lg:col-span-2"
        >
          <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {CATEGORIES.map((category) => (
              <li key={category.id} className="flex items-center gap-3 rounded-2xl bg-ovs-crm-surface-inset px-4 py-3">
                <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: category.hue }} aria-hidden />
                <span className="min-w-0 flex-1 text-[13.5px] font-semibold text-ovs-crm-text-primary">{category.name}</span>
                <Toggle
                  label={category.name}
                  on={! prefs.disabled_categories.includes(category.id)}
                  onChange={() => toggle('disabled_categories', category.id)}
                />
              </li>
            ))}
          </ul>
        </CrmSection>
      </div>

      <div className="flex flex-wrap items-center gap-3 pb-12">
        <CrmButton tone="primary" onClick={() => void save()} loading={saving} disabled={loading}>
          Save preferences
        </CrmButton>
        {saved && (
          <span className="inline-flex items-center gap-1.5 text-[12.5px] font-semibold text-[#2FA96B]">
            <CheckCircle2 className="h-4 w-4" aria-hidden />
            Saved
          </span>
        )}
        {error && <span role="alert" className="text-[12.5px] font-semibold text-[#D6364B]">{error}</span>}
      </div>
    </CompanyShell>
  );
}
