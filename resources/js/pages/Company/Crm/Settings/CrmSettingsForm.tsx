import React from 'react';
import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { CrmActionBar, CrmButton, CrmFormField, CrmInput } from '@/pages/Company/design';

export interface CrmSettingsPayload {
  stale_lead_days: number | null;
  discount_approval_enabled: boolean;
  discount_approval_percent: number | null;
  trial_default_days: number | null;
  trial_max_days: number | null;
  remind_clients_of_demos: boolean;
  send_rep_daily_agenda: boolean;
  ask_demo_feedback: boolean;
  welcome_new_leads: boolean;
  chase_uncontacted_leads: boolean;
  nudge_quotations: boolean;
  send_manager_digest: boolean;
  archive_cold_leads: boolean;
  read_whatsapp_addresses: boolean;
  defaults: {
    stale_lead_days: number;
    discount_approval_percent: number;
    trial_default_days: number;
    trial_max_days: number;
  };
}

/** A labelled on/off switch row, in the same shape the Marketing settings use. */
function Toggle({
  checked,
  onChange,
  title,
  children,
}: {
  checked: boolean;
  onChange: (next: boolean) => void;
  title: string;
  children: React.ReactNode;
}) {
  return (
    <label className="flex cursor-pointer items-start gap-3 rounded-[18px] bg-ovs-crm-surface-inset px-4 py-3">
      <input
        type="checkbox"
        checked={checked}
        onChange={(event) => onChange(event.target.checked)}
        className="mt-0.5 h-4 w-4 shrink-0 rounded-[4px] accent-ovs-crm-ink"
      />
      <span className="min-w-0">
        <span className="block text-[13px] font-medium text-ovs-crm-text-primary">{title}</span>
        <span className="mt-0.5 block text-[11.5px] leading-relaxed text-ovs-crm-text-muted">{children}</span>
      </span>
    </label>
  );
}

/**
 * How the sales side behaves: when a deal counts as quiet, when a discount needs
 * a manager, how long a trial runs, and which automatic WhatsApp messages go to
 * clients and reps. A blank figure falls back to the built-in default, shown in
 * the field, so nothing can be left half-set.
 */
export function CrmSettingsForm({ settings }: { settings: CrmSettingsPayload }) {
  const { data, setData, setDefaults, put, processing, errors, isDirty, recentlySuccessful } = useForm({
    stale_lead_days: settings.stale_lead_days === null ? '' : String(settings.stale_lead_days),
    discount_approval_enabled: settings.discount_approval_enabled,
    discount_approval_percent: settings.discount_approval_percent === null ? '' : String(settings.discount_approval_percent),
    trial_default_days: settings.trial_default_days === null ? '' : String(settings.trial_default_days),
    trial_max_days: settings.trial_max_days === null ? '' : String(settings.trial_max_days),
    remind_clients_of_demos: settings.remind_clients_of_demos,
    send_rep_daily_agenda: settings.send_rep_daily_agenda,
    ask_demo_feedback: settings.ask_demo_feedback,
    welcome_new_leads: settings.welcome_new_leads,
    chase_uncontacted_leads: settings.chase_uncontacted_leads,
    nudge_quotations: settings.nudge_quotations,
    send_manager_digest: settings.send_manager_digest,
    archive_cold_leads: settings.archive_cold_leads,
    read_whatsapp_addresses: settings.read_whatsapp_addresses,
  });

  const { defaults } = settings;

  return (
    <form
      onSubmit={(event) => {
        event.preventDefault();
        put('/company/crm/settings', { preserveScroll: true, onSuccess: () => setDefaults() });
      }}
      className="space-y-8"
    >
      <div>
        <h3 className="mb-3 text-[14px] font-semibold text-ovs-crm-text-primary">Deals</h3>
        <div className="grid gap-4 sm:grid-cols-2">
          <CrmFormField
            label="A deal is quiet after (days)"
            hint={`No stage movement for this long and it shows as quiet and is flagged to its owner. Leave blank for ${defaults.stale_lead_days}.`}
            error={errors.stale_lead_days}
          >
            <CrmInput
              type="number"
              min={1}
              max={365}
              value={data.stale_lead_days}
              onChange={(event) => setData('stale_lead_days', event.target.value)}
              placeholder={String(defaults.stale_lead_days)}
            />
          </CrmFormField>
        </div>
      </div>

      <div>
        <h3 className="mb-3 text-[14px] font-semibold text-ovs-crm-text-primary">Quotations</h3>
        <div className="space-y-3">
          <Toggle
            checked={data.discount_approval_enabled}
            onChange={(next) => setData('discount_approval_enabled', next)}
            title="A big discount needs approval before it is sent"
          >
            A salesperson can give less than the figure below on their own. At or above it, a manager has to approve first.
            Switch off and anyone can discount without limit.
          </Toggle>
          {data.discount_approval_enabled && (
            <div className="grid gap-4 sm:grid-cols-2">
              <CrmFormField
                label="Approval needed from (% discount)"
                hint={`Leave blank for ${defaults.discount_approval_percent}%.`}
                error={errors.discount_approval_percent}
              >
                <CrmInput
                  type="number"
                  min={0.01}
                  max={100}
                  step="0.01"
                  value={data.discount_approval_percent}
                  onChange={(event) => setData('discount_approval_percent', event.target.value)}
                  placeholder={String(defaults.discount_approval_percent)}
                />
              </CrmFormField>
            </div>
          )}
        </div>
      </div>

      <div>
        <h3 className="mb-3 text-[14px] font-semibold text-ovs-crm-text-primary">Trials</h3>
        <div className="grid gap-4 sm:grid-cols-2">
          <CrmFormField
            label="Standard trial (days)"
            hint={`Used when the package does not set its own length. Leave blank for ${defaults.trial_default_days}.`}
            error={errors.trial_default_days}
          >
            <CrmInput
              type="number"
              min={1}
              max={90}
              value={data.trial_default_days}
              onChange={(event) => setData('trial_default_days', event.target.value)}
              placeholder={String(defaults.trial_default_days)}
            />
          </CrmFormField>
          <CrmFormField
            label="Longest a trial can run (days)"
            hint={`Extensions included — it stops a typo turning a trial into a free year. Leave blank for ${defaults.trial_max_days}.`}
            error={errors.trial_max_days}
          >
            <CrmInput
              type="number"
              min={1}
              max={365}
              value={data.trial_max_days}
              onChange={(event) => setData('trial_max_days', event.target.value)}
              placeholder={String(defaults.trial_max_days)}
            />
          </CrmFormField>
        </div>
      </div>

      <div>
        <h3 className="mb-3 text-[14px] font-semibold text-ovs-crm-text-primary">Automatic WhatsApp messages</h3>
        <div className="space-y-3">
          <Toggle
            checked={data.remind_clients_of_demos}
            onChange={(next) => setData('remind_clients_of_demos', next)}
            title="Remind the client about their demo"
          >
            A reminder on the morning of the demo, and again shortly before it starts.
          </Toggle>
          <Toggle
            checked={data.send_rep_daily_agenda}
            onChange={(next) => setData('send_rep_daily_agenda', next)}
            title="Send each presenter their day"
          >
            Every morning, a summary of the demos they are presenting that day.
          </Toggle>
          <Toggle
            checked={data.ask_demo_feedback}
            onChange={(next) => setData('ask_demo_feedback', next)}
            title="Ask the client how the demo went"
          >
            After a demo is marked complete, a short message asking them to rate it.
          </Toggle>
        </div>
      </div>

      <div>
        <h3 className="mb-3 text-[14px] font-semibold text-ovs-crm-text-primary">Runs by itself</h3>
        <div className="space-y-3">
          <Toggle
            checked={data.welcome_new_leads}
            onChange={(next) => setData('welcome_new_leads', next)}
            title="Welcome a new enquiry on WhatsApp"
          >
            Within a minute of a lead arriving from a form, ad or website, it gets a message saying who will call and asking for the
            clinic address. Leads typed in by hand or started from a chat are not messaged.
          </Toggle>
          <Toggle
            checked={data.read_whatsapp_addresses}
            onChange={(next) => setData('read_whatsapp_addresses', next)}
            title="Fill the address from a WhatsApp reply"
          >
            When a reply carries a pincode and a clinic address, the deal's empty address fields are filled. Typed details are never changed.
          </Toggle>
          <Toggle
            checked={data.chase_uncontacted_leads}
            onChange={(next) => setData('chase_uncontacted_leads', next)}
            title="Chase a lead nobody has contacted"
          >
            The owner is pushed after 30 minutes, managers are told after 2 hours, and the owner gets a follow-up task on days 1, 3 and 7.
          </Toggle>
          <Toggle
            checked={data.nudge_quotations}
            onChange={(next) => setData('nudge_quotations', next)}
            title="Follow up a quotation nobody has answered"
          >
            After 2 and 5 days the client is reminded on WhatsApp and the owner gets a task.
          </Toggle>
          <Toggle
            checked={data.send_manager_digest}
            onChange={(next) => setData('send_manager_digest', next)}
            title="Send managers a daily digest"
          >
            Every morning: new leads, leads waiting for a first call, quiet deals and quotations awaiting an answer. Mondays add last week's results.
          </Toggle>
          <Toggle
            checked={data.archive_cold_leads}
            onChange={(next) => setData('archive_cold_leads', next)}
            title="Close leads that have gone cold"
          >
            A New or Contacted lead with no activity for 90 days is closed as Unresponsive, with a win-back reminder. Off by default because it closes deals.
          </Toggle>
        </div>
      </div>

      <CrmActionBar
        note={
          recentlySuccessful ? (
            <span className="text-[13px] font-medium text-emerald-700" role="status">Saved</span>
          ) : isDirty ? (
            'Unsaved changes'
          ) : undefined
        }
      >
        <CrmButton tone="primary" type="submit" icon={Check} loading={processing} disabled={! isDirty}>
          Save CRM settings
        </CrmButton>
      </CrmActionBar>
    </form>
  );
}
