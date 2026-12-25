import React, { useState } from 'react';
import { useForm, router } from '@inertiajs/react';
import { usePermissions } from '@/hooks/usePermissions';
import { MarketingShell } from '../components/MarketingShell';
import { SettingsWorkspaceHead } from './SettingsWorkspace';
import type { SettingsTabKey } from './SettingsTabs';
import {
  CrmActionBar,
  CrmSection,
  CrmButton,
  CrmNotice,
  CrmFacts,
  washStyle,
  CrmInput,
  CrmSelect,
  CrmTextarea,
  CrmFormField,
  CrmStatusPill,
  CrmConfirm,
} from '@/pages/Company/design';
import { MessageCircle, UserCheck, Ban, CheckCircle2, Gauge, IndianRupee, Moon, PhoneOff, PlayCircle, Send, Snowflake } from 'lucide-react';

interface SettingsPayload {
  id: number;
  organization_id: number;
  default_whatsapp_account_id: number | null;
  lead_owner_user_id: number | null;
  new_chat_owner_user_id: number | null;
  max_daily_messages: number;
  hourly_dispatch_rate: number;
  quiet_hours_enabled: boolean;
  quiet_hours_start: string;
  quiet_hours_end: string;
  emergency_freeze_enabled: boolean;
  opt_out_keywords: string[];
  auto_suppress_on_failures: boolean;
  max_consecutive_failures: number;
  away_reply_enabled: boolean;
  away_reply_message: string | null;
  business_hours_start: string;
  business_hours_end: string;
  business_days: number[] | null;
  interested_keywords: string[] | null;
  not_interested_keywords: string[] | null;
  opt_out_reply_enabled: boolean;
  opt_out_reply_message: string | null;
}

const WEEKDAYS: { value: number; label: string }[] = [
  { value: 1, label: 'Mon' },
  { value: 2, label: 'Tue' },
  { value: 3, label: 'Wed' },
  { value: 4, label: 'Thu' },
  { value: 5, label: 'Fri' },
  { value: 6, label: 'Sat' },
  { value: 0, label: 'Sun' },
];

interface AccountItem {
  id: number;
  verified_name: string | null;
  display_phone_number: string;
}

interface ConnectionsSummary {
  whatsapp_connected: number;
  whatsapp_total: number;
  templates_approved: number;
  suppressed_total: number;
}

interface IndexProps {
  settings: SettingsPayload;
  messageRates: Record<string, number>;
  defaultMessageRates: Record<string, number>;
  accounts: AccountItem[];
  staff: { id: number; name: string }[];
  connectionsSummary: ConnectionsSummary;
  /** Business timezone quiet hours are evaluated in — shown, never guessed at. */
  timezone?: string;
  tab?: SettingsTabKey;
}

/** Only the tabs this page owns; WhatsApp and Templates are their own routes. */
const LOCAL_TABS: SettingsTabKey[] = ['general', 'leads', 'sending', 'compliance', 'safety'];

export default function MarketingSettingsIndex({
  settings,
  messageRates,
  defaultMessageRates,
  accounts,
  staff = [],
  connectionsSummary,
  timezone,
  tab,
}: IndexProps) {
  const [activeTab, setActiveTab] = useState<SettingsTabKey>(
    tab && LOCAL_TABS.includes(tab) ? tab : 'general'
  );
  const [showFreezeModal, setShowFreezeModal] = useState(false);
  const { hasPermission } = usePermissions();
  const mayManage = hasPermission('manage-marketing-settings');
  const mayFreeze = hasPermission('emergency-marketing-killswitch');

  const { data, setData, setDefaults, put, processing, errors, isDirty, recentlySuccessful } = useForm({
    default_whatsapp_account_id: settings.default_whatsapp_account_id
      ? String(settings.default_whatsapp_account_id)
      : '',
    lead_owner_user_id: settings.lead_owner_user_id ? String(settings.lead_owner_user_id) : '',
    new_chat_owner_user_id: settings.new_chat_owner_user_id ? String(settings.new_chat_owner_user_id) : '',
    max_daily_messages: settings.max_daily_messages || 5000,
    hourly_dispatch_rate: settings.hourly_dispatch_rate || 500,
    quiet_hours_enabled: settings.quiet_hours_enabled || false,
    quiet_hours_start: settings.quiet_hours_start || '21:00',
    quiet_hours_end: settings.quiet_hours_end || '09:00',
    opt_out_keywords: (settings.opt_out_keywords || ['STOP', 'UNSUBSCRIBE', 'REMOVE', 'CANCEL']).join(', '),
    auto_suppress_on_failures: settings.auto_suppress_on_failures !== false,
    max_consecutive_failures: settings.max_consecutive_failures || 3,
    away_reply_enabled: settings.away_reply_enabled || false,
    away_reply_message: settings.away_reply_message ?? '',
    business_hours_start: settings.business_hours_start || '10:00',
    business_hours_end: settings.business_hours_end || '19:00',
    business_days: settings.business_days ?? [1, 2, 3, 4, 5, 6],
    interested_keywords: (settings.interested_keywords ?? []).join(', '),
    not_interested_keywords: (settings.not_interested_keywords ?? []).join(', '),
    opt_out_reply_enabled: settings.opt_out_reply_enabled || false,
    opt_out_reply_message: settings.opt_out_reply_message ?? '',
    /* What the organisation has typed, as text; a blank field means "use Meta's default". */
    message_rates: {
      MARKETING: String((settings as { message_rates?: Record<string, number> }).message_rates?.MARKETING ?? ''),
      UTILITY: String((settings as { message_rates?: Record<string, number> }).message_rates?.UTILITY ?? ''),
      AUTHENTICATION: String((settings as { message_rates?: Record<string, number> }).message_rates?.AUTHENTICATION ?? ''),
    } as Record<string, string>,
  });

  const handleFormSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    put('/company/marketing/settings', { preserveScroll: true, onSuccess: () => setDefaults() });
  };

  const handleToggleFreeze = () => {
    router.post(
      '/company/marketing/settings/emergency-freeze',
      { freeze: !settings.emergency_freeze_enabled },
      { onSuccess: () => setShowFreezeModal(false) }
    );
  };

  const frozen = settings.emergency_freeze_enabled;
  // Safety is a state to act on, not a form to save — it saves on its own.
  const showSaveButton = mayManage && activeTab !== 'safety';

  return (
    <MarketingShell title="Settings">
      {/*
        * When sending is frozen nothing else on this page has any effect, so
        * it is said first and in full, on every tab, rather than left as one
        * switch among eleven.
        */}
      {frozen && (
        <CrmNotice
          tone="bad"
          icon={Snowflake}
          className="crm-rise mb-3.5"
          title="Sending is frozen"
          actions={
            mayFreeze ? (
              <CrmButton tone="primary" icon={PlayCircle} onClick={() => setShowFreezeModal(true)}>
                Lift the freeze
              </CrmButton>
            ) : undefined
          }
        >
          Every campaign and automation is held. Nothing is lost — sends resume from where they
          stopped the moment you lift it.
        </CrmNotice>
      )}

      {connectionsSummary.whatsapp_connected === 0 && (
        <CrmNotice
          tone="bad"
          icon={Ban}
          className="crm-rise mb-3.5"
          title="No WhatsApp number is connected"
          actions={
            <CrmButton tone="primary" href="/company/marketing/whatsapp">
              Connect a number
            </CrmButton>
          }
        >
          Nothing can be sent or received until one is.
        </CrmNotice>
      )}

      <SettingsWorkspaceHead title="Settings" active={activeTab} onSelectLocal={setActiveTab} />

      {! mayManage && activeTab !== 'safety' && (
        <CrmNotice tone="info" className="mb-3.5" title="You can read these settings">
          Changing them needs the Marketing settings permission.
        </CrmNotice>
      )}

      <form id="marketing-settings" onSubmit={handleFormSubmit}>
        <fieldset disabled={! mayManage} className="contents">
        {/* ═══ General ═══════════════════════════════════════════════════ */}
        {activeTab === 'general' && (
          <CrmSection
            step={0}
            title="Default sender"
            description="Which connected number a new campaign starts out set to."
            icon={Send}
            hue="#235496"
          >
            <CrmFormField
              label="Default WhatsApp number"
              hint="Preselected in the campaign builder. Every campaign can still pick a different number, and a campaign already created keeps the number it was built with. If this number is later disconnected, new campaigns simply open with nothing selected rather than being set up to send through it."
              error={errors.default_whatsapp_account_id}
            >
              <CrmSelect
                value={data.default_whatsapp_account_id}
                onChange={(e) => setData('default_whatsapp_account_id', e.target.value)}
              >
                <option value="">No default — pick per campaign</option>
                {accounts.map((account) => (
                  <option key={account.id} value={String(account.id)}>
                    {account.verified_name ?? account.display_phone_number}
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>

            <CrmFacts
              className="mt-5 !grid-cols-1 sm:!grid-cols-3"
              items={[
                { label: 'Numbers connected', hue: '#235496', icon: Send, value: <span className="text-[30px] font-light tracking-[-0.04em]">{connectionsSummary.whatsapp_connected} of {connectionsSummary.whatsapp_total}</span> },
                { label: 'Approved templates', hue: '#1F9D66', icon: CheckCircle2, value: connectionsSummary.templates_approved },
                { label: 'On the suppression register', hue: '#EF5B39', icon: Ban, value: connectionsSummary.suppressed_total },
              ]}
            />
          </CrmSection>
        )}

        {/* ═══ Leads & replies ═══════════════════════════════════════════ */}
        {activeTab === 'leads' && (
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <CrmSection
              step={0}
              title="Who gets a new lead"
              description="When someone taps Interested and no team member has that chat yet."
              className="lg:col-span-6"
              icon={UserCheck}
              hue="#1F9D66"
            >
              <CrmFormField
                label="Marketing leads go to"
                hint="Pick your sales person and every lead from marketing lands with them. Until someone is chosen, all of them go straight to the CEO. If a team member already has that chat, the lead stays with them."
                error={errors.lead_owner_user_id}
              >
                <CrmSelect value={data.lead_owner_user_id} onChange={(e) => setData('lead_owner_user_id', e.target.value)}>
                  <option value="">The CEO — until you choose someone</option>
                  {staff.map((person) => (
                    <option key={person.id} value={String(person.id)}>{person.name}</option>
                  ))}
                </CrmSelect>
              </CrmFormField>
            </CrmSection>

            <CrmSection
              step={1}
              title="Who answers new chats"
              description="When someone writes to your number for the first time."
              className="lg:col-span-6"
              icon={MessageCircle}
              hue="#235496"
            >
              <CrmFormField
                label="Give the chat to"
                hint="Only the person chosen (and head office) will see it in Conversations. Leave empty and it waits, unclaimed, until someone picks it up."
                error={errors.new_chat_owner_user_id}
              >
                <CrmSelect value={data.new_chat_owner_user_id} onChange={(e) => setData('new_chat_owner_user_id', e.target.value)}>
                  <option value="">Nobody — wait for someone to pick it up</option>
                  {staff.map((person) => (
                    <option key={person.id} value={String(person.id)}>{person.name}</option>
                  ))}
                </CrmSelect>
              </CrmFormField>
            </CrmSection>

            <CrmSection
              step={2}
              title="Reading a reply as Interested"
              description="Plain yes and no replies move a contact on their own. Add your own words to what is already understood."
              className="lg:col-span-12"
              icon={UserCheck}
              hue="#235496"
            >
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <CrmFormField
                  label="Extra words that mean interested"
                  hint="Comma separated, e.g. chalega, bhejo, rate batao. Already understood: yes, haan, ok, demo, interested, details."
                  error={errors.interested_keywords}
                >
                  <CrmTextarea
                    rows={2}
                    value={data.interested_keywords}
                    onChange={(e) => setData('interested_keywords', e.target.value)}
                    placeholder="chalega, bhejo, rate batao"
                  />
                </CrmFormField>
                <CrmFormField
                  label="Extra words that mean not interested"
                  hint="Comma separated, e.g. mat bhejo, band karo. Already understood: no, nahi, not interested, not now."
                  error={errors.not_interested_keywords}
                >
                  <CrmTextarea
                    rows={2}
                    value={data.not_interested_keywords}
                    onChange={(e) => setData('not_interested_keywords', e.target.value)}
                    placeholder="mat bhejo, band karo"
                  />
                </CrmFormField>
              </div>
              <p className="mt-3 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                Only short replies are read this way. A long message is left for a person, so a
                prospect is never marked as not interested by a guess.
              </p>
            </CrmSection>

            <CrmSection
              step={3}
              title="When your team is away"
              description="An automatic note for chats that arrive outside business hours."
              className="lg:col-span-12"
              icon={Moon}
              hue="#E0932E"
            >
              <div className="rounded-[22px] p-4" style={washStyle('#E0932E', 10)}>
                <label className="flex cursor-pointer items-start gap-3">
                  <input
                    type="checkbox"
                    checked={data.away_reply_enabled}
                    onChange={(e) => setData('away_reply_enabled', e.target.checked)}
                    className="mt-0.5 h-4 w-4 shrink-0 rounded-[4px] accent-ovs-crm-ink"
                  />
                  <span className="min-w-0">
                    <span className="block text-[12px] font-medium text-ovs-crm-text-primary">
                      Reply automatically when we are away
                    </span>
                    <span className="mt-0.5 block text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                      Sent once per chat every 12 hours, so a customer who keeps writing is not
                      answered again and again.
                    </span>
                  </span>
                </label>

                {data.away_reply_enabled && (
                  <div className="mt-4 space-y-3">
                    <div className="grid grid-cols-2 gap-3 sm:max-w-md">
                      <CrmFormField label="We are open from" error={errors.business_hours_start}>
                        <CrmInput
                          type="time"
                          value={data.business_hours_start}
                          onChange={(e) => setData('business_hours_start', e.target.value)}
                        />
                      </CrmFormField>
                      <CrmFormField label="Until" error={errors.business_hours_end}>
                        <CrmInput
                          type="time"
                          value={data.business_hours_end}
                          onChange={(e) => setData('business_hours_end', e.target.value)}
                        />
                      </CrmFormField>
                    </div>

                    <CrmFormField label="Open on">
                      <div className="flex flex-wrap gap-2">
                        {WEEKDAYS.map((day) => {
                          const on = data.business_days.includes(day.value);

                          return (
                            <button
                              key={day.value}
                              type="button"
                              aria-pressed={on}
                              onClick={() =>
                                setData(
                                  'business_days',
                                  on
                                    ? data.business_days.filter((d) => d !== day.value)
                                    : [...data.business_days, day.value]
                                )
                              }
                              className={`min-h-[40px] rounded-full px-4 text-[12.5px] font-medium transition ${
                                on
                                  ? 'bg-ovs-crm-ink text-white'
                                  : 'bg-white text-ovs-crm-text-secondary ring-1 ring-black/10'
                              }`}
                            >
                              {day.label}
                            </button>
                          );
                        })}
                      </div>
                    </CrmFormField>

                    <CrmFormField
                      label="What we say"
                      hint={`Read in ${timezone ?? 'your organisation’s timezone'}. Leave empty to use the standard note.`}
                      error={errors.away_reply_message}
                    >
                      <CrmTextarea
                        rows={3}
                        value={data.away_reply_message}
                        onChange={(e) => setData('away_reply_message', e.target.value)}
                        placeholder="Thank you for your message. Our team is away right now and will reply when we are back."
                      />
                    </CrmFormField>
                  </div>
                )}
              </div>
            </CrmSection>
          </div>
        )}

        {/* ═══ Sending & Delivery ════════════════════════════════════════ */}
        {activeTab === 'sending' && (
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <CrmSection
              step={0}
              title="Pace and volume"
              description="Meta throttles bursts. These two caps keep a large send from tripping that."
              className="lg:col-span-7"
              icon={Gauge}
              hue="#235496"
            >
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <CrmFormField
                  label="Most in an hour, per number"
                  hint="Applied as each message leaves the queue. A lower number spreads a large send out over more hours."
                  error={errors.hourly_dispatch_rate}
                >
                  <CrmInput
                    type="number"
                    min={1}
                    value={data.hourly_dispatch_rate}
                    onChange={(e) => setData('hourly_dispatch_rate', Number(e.target.value))}
                  />
                </CrmFormField>

                <CrmFormField
                  label="Most in a day, across the organisation"
                  hint="Counted from messages actually sent today. Once reached, anything still waiting is held until tomorrow rather than dropped."
                  error={errors.max_daily_messages}
                >
                  <CrmInput
                    type="number"
                    min={1}
                    value={data.max_daily_messages}
                    onChange={(e) => setData('max_daily_messages', Number(e.target.value))}
                  />
                </CrmFormField>
              </div>

              <p className="mt-3 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                The two work together: the hourly limit paces each sending number, the daily limit
                caps total volume. A message has to satisfy both before it goes out.
              </p>
            </CrmSection>

            <CrmSection
              step={1}
              title="Quiet hours"
              description="Nothing goes out inside this window."
              className="lg:col-span-5"
              icon={Moon}
              hue="#235496"
            >
              <div className="rounded-[22px] p-4" style={washStyle('#235496', 10)}>
                <label className="flex cursor-pointer items-start gap-3">
                  <input
                    type="checkbox"
                    checked={data.quiet_hours_enabled}
                    onChange={(e) => setData('quiet_hours_enabled', e.target.checked)}
                    className="mt-0.5 h-4 w-4 shrink-0 rounded-[4px] accent-ovs-crm-ink"
                  />
                  <span className="min-w-0">
                    <span className="block text-[12px] font-medium text-ovs-crm-text-primary">
                      Hold messages overnight
                    </span>
                    <span className="mt-0.5 block text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                      Anything due inside the window waits until it closes, then goes out. A clinic
                      owner woken at 2am is a complaint, not a lead.
                    </span>
                  </span>
                </label>

                {data.quiet_hours_enabled && (
                  <>
                    <div className="mt-3 grid grid-cols-2 gap-3">
                      <CrmFormField label="Quiet from">
                        <CrmInput
                          type="time"
                          value={data.quiet_hours_start}
                          onChange={(e) => setData('quiet_hours_start', e.target.value)}
                        />
                      </CrmFormField>
                      <CrmFormField label="Until">
                        <CrmInput
                          type="time"
                          value={data.quiet_hours_end}
                          onChange={(e) => setData('quiet_hours_end', e.target.value)}
                        />
                      </CrmFormField>
                    </div>

                    {/*
                      * Which clock these hours are read against is the whole
                      * meaning of the setting, so it is stated rather than
                      * assumed.
                      */}
                    <p className="mt-2 text-[11.5px] text-ovs-crm-text-muted">
                      Read in {timezone ?? 'your organisation’s timezone'} — your own local hours,
                      not the server’s.
                    </p>
                  </>
                )}
              </div>
            </CrmSection>

            <CrmSection
              step={2}
              title="What a message costs"
              description="Meta charges each delivered template message. The cost shown on campaigns is built from these rupee rates — set them to match your Meta invoice."
              className="lg:col-span-12"
              icon={IndianRupee}
              hue="#2FA96B"
            >
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                {(['MARKETING', 'UTILITY', 'AUTHENTICATION'] as const).map((category) => (
                  <CrmFormField
                    key={category}
                    label={`${category.charAt(0)}${category.slice(1).toLowerCase()} message`}
                    hint={`In use: ₹${(messageRates[category] ?? defaultMessageRates[category]).toFixed(4)} · Meta default ₹${defaultMessageRates[category].toFixed(4)}`}
                    error={(errors as Record<string, string>)[`message_rates.${category}`]}
                  >
                    <CrmInput
                      type="number"
                      min={0}
                      step="0.0001"
                      placeholder={String(defaultMessageRates[category])}
                      value={data.message_rates[category]}
                      onChange={(e) => setData('message_rates', { ...data.message_rates, [category]: e.target.value })}
                    />
                  </CrmFormField>
                ))}
              </div>
              <p className="mt-3 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                An estimate only: the invoice is Meta&rsquo;s, and its rate depends on the recipient&rsquo;s country.
                Leave a field blank to use the default. Replies inside 24 hours of a customer writing first are free.
              </p>
            </CrmSection>
          </div>
        )}

        {/* ═══ Compliance ════════════════════════════════════════════════ */}
        {activeTab === 'compliance' && (
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <CrmSection
              step={0}
              title="How someone tells you to stop"
              description="Checked against every inbound message as it arrives."
              className="lg:col-span-6"
              icon={Ban}
              hue="#EF5B39"
            >
              <CrmFormField
                label="Words that mean stop"
                hint="Comma separated. A reply matching any of these opts the contact out immediately, whatever else the message says — and an opted-out contact is excluded from every campaign and automation from that moment."
                error={errors.opt_out_keywords}
              >
                <CrmTextarea
                  rows={3}
                  value={data.opt_out_keywords}
                  onChange={(e) => setData('opt_out_keywords', e.target.value)}
                  placeholder="STOP, UNSUBSCRIBE, REMOVE"
                />
              </CrmFormField>

              <label className="mt-4 flex cursor-pointer items-start gap-3">
                <input
                  type="checkbox"
                  checked={data.opt_out_reply_enabled}
                  onChange={(e) => setData('opt_out_reply_enabled', e.target.checked)}
                  className="mt-0.5 h-4 w-4 shrink-0 rounded-[4px] accent-ovs-crm-ink"
                />
                <span className="min-w-0">
                  <span className="block text-[12px] font-medium text-ovs-crm-text-primary">
                    Confirm to them that they are unsubscribed
                  </span>
                  <span className="mt-0.5 block text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                    One short message right after they opt out, so they know it worked.
                  </span>
                </span>
              </label>

              {data.opt_out_reply_enabled && (
                <div className="mt-3">
                  <CrmFormField
                    label="What we say"
                    hint="Leave empty to use the standard note."
                    error={errors.opt_out_reply_message}
                  >
                    <CrmTextarea
                      rows={2}
                      value={data.opt_out_reply_message}
                      onChange={(e) => setData('opt_out_reply_message', e.target.value)}
                      placeholder="You have been unsubscribed and will not receive more marketing messages from us."
                    />
                  </CrmFormField>
                </div>
              )}
            </CrmSection>

            <CrmSection
              step={1}
              title="Numbers that keep failing"
              description="Protects the reputation of the number you send from."
              className="lg:col-span-6"
              icon={PhoneOff}
              hue="#E0932E"
            >
              <div className="rounded-[22px] p-4" style={washStyle('#E0932E', 10)}>
                <label className="flex cursor-pointer items-start gap-3">
                  <input
                    type="checkbox"
                    checked={data.auto_suppress_on_failures}
                    onChange={(e) => setData('auto_suppress_on_failures', e.target.checked)}
                    className="mt-0.5 h-4 w-4 shrink-0 rounded-[4px] accent-ovs-crm-ink"
                  />
                  <span className="min-w-0">
                    <span className="block text-[12px] font-medium text-ovs-crm-text-primary">
                      Give up on numbers that keep failing
                    </span>
                    <span className="mt-0.5 block text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                      Meta counts repeated failures against your sending number. A contact suppressed
                      this way is recorded with a reason and stays on the register until someone
                      restores them.
                    </span>
                  </span>
                </label>

                {data.auto_suppress_on_failures && (
                  <div className="mt-3">
                    <CrmFormField label="After how many failures" error={errors.max_consecutive_failures}>
                      <CrmInput
                        type="number"
                        min={1}
                        value={data.max_consecutive_failures}
                        onChange={(e) => setData('max_consecutive_failures', Number(e.target.value))}
                      />
                    </CrmFormField>
                  </div>
                )}
              </div>
            </CrmSection>
          </div>
        )}
        </fieldset>

        {showSaveButton && (
          <CrmActionBar
            note={
              recentlySuccessful ? (
                <span className="text-[13px] font-medium text-emerald-700" role="status">Saved</span>
              ) : isDirty ? (
                'Unsaved changes'
              ) : undefined
            }
          >
            <CrmButton tone="primary" type="submit" icon={CheckCircle2} loading={processing}>
              Save settings
            </CrmButton>
          </CrmActionBar>
        )}
      </form>

      {/* ═══ Safety ══════════════════════════════════════════════════════
        * Deliberately outside the settings form: this is not a preference
        * that waits for a Save, it is a switch that takes effect at once.
        */}
      {activeTab === 'safety' && (
        <CrmSection
          step={0}
          icon={Snowflake}
          hue={frozen ? '#EF5B39' : '#1F9D66'}
          title="Emergency freeze"
          description="The one control that stops everything at once."
        >
          <div className="mb-3">
            <CrmStatusPill tone={frozen ? 'bad' : 'good'}>
              {frozen ? 'Sending frozen' : 'Sending normally'}
            </CrmStatusPill>
          </div>

          <div className="rounded-[22px] p-4" style={washStyle(frozen ? '#EF5B39' : '#1F9D66', 12)}>
            <p className="text-[13px] leading-relaxed text-ovs-crm-text-secondary">
              While frozen, campaign messages are held and automations stop starting new runs.
              Nothing is cancelled and nothing is lost — every held message goes out when you lift
              it, subject to your pace limits and quiet hours.
            </p>
            <p className="mt-2 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
              Takes effect immediately, without saving. Use it when something is going out wrong and
              you need it stopped now.
            </p>
          </div>

          <div className="mt-4">
            {! mayFreeze ? (
              <p className="text-[12.5px] text-ovs-crm-text-secondary">Freezing or lifting the freeze needs the kill switch permission.</p>
            ) : frozen ? (
              <CrmButton tone="primary" icon={PlayCircle} onClick={() => setShowFreezeModal(true)}>
                Lift the freeze
              </CrmButton>
            ) : (
              <CrmButton tone="danger" icon={Snowflake} onClick={() => setShowFreezeModal(true)}>
                Freeze all sending
              </CrmButton>
            )}
          </div>
        </CrmSection>
      )}

      <CrmConfirm
        open={showFreezeModal}
        onClose={() => setShowFreezeModal(false)}
        onConfirm={handleToggleFreeze}
        tone={frozen ? 'primary' : 'danger'}
        title={frozen ? 'Lift the freeze?' : 'Freeze all sending?'}
        description={
          frozen
            ? 'Campaigns and automations resume from where they stopped. Anything that queued up while frozen goes out, subject to your pace limits.'
            : 'Every campaign and automation stops sending immediately. Nothing is cancelled or lost — it waits until you lift this.'
        }
        confirmLabel={frozen ? 'Resume sending' : 'Freeze everything'}
      />
    </MarketingShell>
  );
}
