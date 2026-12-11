import { useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, BellRing, CalendarX2, Languages, MessageCircle,Moon, Plus, RotateCcw, Save, Smile, X, Zap } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button, IconButton } from '@/clinic/ui/Button';
import { Chips } from '@/clinic/ui/colourful';
import { Select, Switch } from '@/clinic/ui/controls';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { BTN_PRIMARY, FOCUS, IconTile, type Tone } from '../Patients/components/patient360/v2/ui';
import { SettingsTabs, type SettingsLinks } from './SettingsTabs';

type RecallRule = { procedure_id: number; months: number };

const monthsLabel = (months: number) => (months === 0 ? 'No check-up' : months === 1 ? '1 month' : `${months} months`);

type Props = {
  patient: { auto_no_show: boolean; no_show_after_minutes: number; recall_months: number; recall_choices: number[]; recall_rules: RecallRule[]; recall_rule_choices: number[]; recall_treatments: { id: number; name: string }[];staff_alerts: boolean; morning_digest: boolean; day_summary: boolean; stock_alerts: boolean; payroll_draft: boolean; monthly_report: boolean; day_closing_alert: boolean; collection_drop_alert: boolean; auto_assign_doctor: boolean; whatsapp_replies: boolean; owner_whatsapp: boolean; message_language: string };
  whatsapp: {
    enabled: boolean;
    require_opt_in: boolean;
    status: { state: string; label: string; number: string | null };
    automations: { key: string; label: string; group: string; enabled: boolean }[];
  };
  links: { update: string; patient_form: string; self: string; physio: string | null };
  settings_links: SettingsLinks;
};

export default function AutomationSettings(props: Props) {
  return (
    <ClinicPortalShell title="Automation & messages">
      <AutomationPage {...props} />
    </ClinicPortalShell>
  );
}

function Panel({ icon, tone, title, caption, children }: { icon: typeof Smile; tone: Tone; title: string; caption: string; children: React.ReactNode }) {
  return (
    <section className="h-full rounded-[24px] border border-white bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)] sm:p-6">
      <header className="mb-4 flex items-start gap-3">
        <IconTile icon={icon} tone={tone} />
        <div>
          <h2 className="pt-0.5 text-[15px] font-semibold text-cx-nav-ink">{title}</h2>
          <p className="mt-0.5 text-[12.5px] text-cx-text-2">{caption}</p>
        </div>
      </header>
      {children}
    </section>
  );
}

/** Treatments that need their check-up sooner or later than usual. */
function RecallRules({ rules, treatments, choices, onChange }: { rules: RecallRule[]; treatments: { id: number; name: string }[]; choices: number[]; onChange: (rules: RecallRule[]) => void }) {
  const used = new Set(rules.map((rule) => rule.procedure_id));
  const unused = treatments.filter((treatment) => !used.has(treatment.id));
  const change = (index: number, next: Partial<RecallRule>) => onChange(rules.map((rule, at) => (at === index ? { ...rule, ...next } : rule)));

  return (
    <div className="mt-5 border-t border-[#EEF2F6] pt-4">
      <p className="text-[12.5px] font-semibold text-cx-nav-ink">Different time for some treatments</p>
      <p className="mt-0.5 text-[12px] text-cx-text-2">For example, see an implant patient after 3 months.</p>
      <ul className="mt-3 space-y-2">
        {rules.map((rule, index) => (
          <li key={rule.procedure_id} className="flex flex-wrap items-center gap-2">
            <div className="min-w-0 flex-1 basis-44">
              <Select
                aria-label="Treatment"
                value={String(rule.procedure_id)}
                onChange={(event) => change(index, { procedure_id: Number(event.target.value) })}
                options={treatments.map((treatment) => ({ value: String(treatment.id), label: treatment.name, disabled: treatment.id !== rule.procedure_id && used.has(treatment.id) }))}
              />
            </div>
            <div className="w-36">
              <Select aria-label="Check-up after" value={String(rule.months)} onChange={(event) => change(index, { months: Number(event.target.value) })} options={choices.map((months) => ({ value: String(months), label: monthsLabel(months) }))} />
            </div>
            <IconButton icon={X} label="Remove this treatment" onClick={() => onChange(rules.filter((_, at) => at !== index))} />
          </li>
        ))}
      </ul>
      {unused.length > 0 && rules.length < 40 && (
        <Button size="sm" icon={Plus} className="mt-3" onClick={() => onChange([...rules, { procedure_id: unused[0].id, months: 3 }])}>
          Add treatment
        </Button>
      )}
    </div>
  );
}

/**
 * The owner's automation settings: what runs by itself for patients and
 * staff. WhatsApp messages are chosen on the WhatsApp page; this one only
 * says where that stands. One Save; the server checks every value again.
 */
function AutomationPage({ patient, whatsapp, links, settings_links }: Props) {
  const initial = useMemo(
    () => ({
      auto_no_show: patient.auto_no_show,
      no_show_after_minutes: patient.no_show_after_minutes,
      recall_months: patient.recall_months,
      recall_rules: patient.recall_rules,
      staff_alerts: patient.staff_alerts,
      morning_digest: patient.morning_digest,
      day_summary: patient.day_summary,
      stock_alerts: patient.stock_alerts,
      payroll_draft: patient.payroll_draft,
      monthly_report: patient.monthly_report,
      day_closing_alert: patient.day_closing_alert,
      collection_drop_alert: patient.collection_drop_alert,
      auto_assign_doctor: patient.auto_assign_doctor,
      whatsapp_replies: patient.whatsapp_replies,
      owner_whatsapp: patient.owner_whatsapp,
      message_language: patient.message_language,
    }),
    [patient],
  );
  const [form, setForm] = useState(initial);
  const [saving, setSaving] = useState(false);
  const dirty = JSON.stringify(form) !== JSON.stringify(initial);
  const messagesOn = whatsapp.automations.filter((item) => item.enabled).length;

  const save = () =>
    router.put(links.update, form as never, {
      preserveScroll: true,
      onStart: () => setSaving(true),
      onFinish: () => setSaving(false),
    });

  return (
    <div className="mx-auto w-full max-w-[1200px] pb-24 lg:pb-8">
      <SettingsTabs active="automation" links={settings_links} />

      <PageHeader
        icon={Zap}
        title="Automation & messages"
        description="What the clinic does by itself for patients and staff."
        actionsClassName="max-lg:hidden"
        actions={
          <>
            {dirty && (
              <button type="button" onClick={() => setForm(initial)} className={cn('inline-flex h-10 items-center gap-1.5 rounded-full px-3 text-[13px] font-semibold text-cx-text-2 hover:text-cx-nav-ink', FOCUS)}>
                <RotateCcw className="h-4 w-4" aria-hidden="true" /> Undo
              </button>
            )}
            <button type="button" className={BTN_PRIMARY} disabled={!dirty || saving} onClick={save}>
              <Save className="h-4 w-4" aria-hidden="true" /> {saving ? 'Saving…' : 'Save changes'}
            </button>
          </>
        }
      />

      <div className="grid items-stretch gap-5 lg:grid-cols-2">
        <Panel icon={CalendarX2} tone="rose" title="Missed appointments" caption="A booking nobody checked in for is marked a no-show by itself, and the patient gets the missed-appointment message.">
          <Switch checked={form.auto_no_show} onCheckedChange={(on) => setForm((current) => ({ ...current, auto_no_show: on }))} label="Mark missed bookings automatically" />
          <label className="mt-4 block text-[12.5px] font-semibold text-cx-nav-ink" htmlFor="no-show-after">
            Mark as missed after
          </label>
          <div className="mt-1.5 flex items-center gap-2">
            <input
              id="no-show-after"
              type="number"
              min={5}
              max={240}
              step={5}
              disabled={!form.auto_no_show}
              value={form.no_show_after_minutes}
              onChange={(e) => setForm((current) => ({ ...current, no_show_after_minutes: Number(e.target.value) }))}
              className="h-11 w-28 rounded-xl border border-[#E2E4F6] bg-white px-3 text-[14px] text-cx-nav-ink disabled:opacity-60"
            />
            <span className="text-[13px] text-cx-text-2">minutes past the booked time</span>
          </div>
        </Panel>

        <Panel icon={Smile} tone="blue" title="Dental recall" caption="When a dental treatment plan is completed, a routine check-up follow-up is booked; its reminders go out like any follow-up.">
          <p className="mb-2 text-[12.5px] font-semibold text-cx-nav-ink">Book the recall after</p>
          <div role="radiogroup" aria-label="Recall interval" className="flex flex-wrap gap-2">
            {patient.recall_choices.map((months) => (
              <button
                key={months}
                type="button"
                role="radio"
                aria-checked={form.recall_months === months}
                onClick={() => setForm((current) => ({ ...current, recall_months: months }))}
                className={cn('h-10 rounded-full border px-4 text-[13px] font-semibold transition-colors', FOCUS, form.recall_months === months ? 'border-transparent bg-gradient-to-r from-[#0F766E] to-[#0E7C93] text-white' : 'border-[#D6E7EC] bg-white text-cx-text-2 hover:border-[#9CC9D3]')}
              >
                {months === 0 ? 'Off' : `${months} months`}
              </button>
            ))}
          </div>
          {patient.recall_treatments.length > 0 && (
            <RecallRules rules={form.recall_rules} treatments={patient.recall_treatments} choices={patient.recall_rule_choices} onChange={(recall_rules) => setForm((current) => ({ ...current, recall_rules }))} />
          )}
        </Panel>
      </div>

      <div className="mt-5">
        <Panel icon={BellRing} tone="violet" title="Staff reminders" caption="Each evening, the people who own the work are told what is still open: unsigned consultations, results waiting for review, overdue lab cases, dental plans with no work for a month, and cases with no visit for 45 days (a suggestion only — nothing closes by itself).">
          <div className="space-y-3">
            <Switch checked={form.staff_alerts} onCheckedChange={(on) => setForm((current) => ({ ...current, staff_alerts: on }))} label="Evening reminders of open work" />
            <Switch checked={form.morning_digest} onCheckedChange={(on) => setForm((current) => ({ ...current, morning_digest: on }))} label="Morning summary — each doctor's day, and bookings, money owed and cases to close for the owner" />
            <Switch checked={form.auto_assign_doctor} onCheckedChange={(on) => setForm((current) => ({ ...current, auto_assign_doctor: on }))} label="Assign a patient with no doctor to the doctor of their first consultation — after that, only that doctor can write in their record" />
          </div>
        </Panel>
      </div>

      <div className="mt-5">
        <Panel icon={Moon} tone="amber" title="Your updates" caption="Sent to the owner in the bell at the top of the portal.">
          <div className="space-y-3">
            <Switch checked={form.day_summary} onCheckedChange={(on) => setForm((current) => ({ ...current, day_summary: on }))} label="Today's money (9 pm) — collected, spent, what is left, patients seen and tomorrow's bookings" />
            <Switch checked={form.day_closing_alert} onCheckedChange={(on) => setForm((current) => ({ ...current, day_closing_alert: on }))} label="Day not closed (9 am) — money was taken yesterday and nobody counted the cash" />
            <Switch checked={form.collection_drop_alert} onCheckedChange={(on) => setForm((current) => ({ ...current, collection_drop_alert: on }))} label="Money has dropped (9 am) — the last 7 days brought in much less than the 7 days before (once a week)" />
            <Switch checked={form.stock_alerts}onCheckedChange={(on) => setForm((current) => ({ ...current, stock_alerts: on }))} label="Stock alerts (9 pm) — items finished, running low, expired or expiring soon (once a week unless something changes)" />
            <Switch checked={form.payroll_draft} onCheckedChange={(on) => setForm((current) => ({ ...current, payroll_draft: on }))} label="Salaries (the 1st) — last month's payroll is worked out from attendance and leave, ready for you to check" />
            <Switch checked={form.monthly_report} onCheckedChange={(on) => setForm((current) => ({ ...current, monthly_report: on }))} label="Last month's report (the 1st) — money collected, expenses, salaries and profit" />
            <Switch checked={form.owner_whatsapp} onCheckedChange={(on) => setForm((current) => ({ ...current, owner_whatsapp: on }))} label="Also send today's money and last month's report to my own WhatsApp (needs WhatsApp switched on and your mobile number saved on your profile)" />
          </div>
        </Panel>
      </div>

      {/* The messages themselves are chosen in one place, the WhatsApp page. */}
      <div className="mt-5 space-y-5">
        <Panel icon={Languages}tone="blue" title="Language and replies" caption="The language patients are written to in, and what happens when they answer.">
          <p className="mb-2 text-[12.5px] font-semibold text-cx-nav-ink">Write to patients in</p>
          <Chips
            label="Message language"
            value={form.message_language}
            options={[
              { value: 'en', label: 'English' },
              { value: 'hi', label: 'हिन्दी (Hindi)' },
            ]}
            onChange={(language) => setForm((current) => ({ ...current, message_language: language }))}
          />
          <p className="mt-2 text-[12px] text-cx-text-2">A WhatsApp template goes out in the words WhatsApp approved. Ask OralCares for the Hindi one.</p>
          <div className="mt-4 border-t border-[#EEF2F6] pt-4">
            <Switch checked={form.whatsapp_replies} onCheckedChange={(on) => setForm((current) => ({ ...current, whatsapp_replies: on }))} label="When a patient replies CONFIRM or CANCEL on WhatsApp, update the appointment and tell me" />
          </div>
        </Panel>

        <Panel icon={MessageCircle} tone="teal" title="WhatsApp messages" caption="Which messages patients receive is chosen on the WhatsApp page.">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-[13px] text-cx-text-2">
              {whatsapp.enabled ? `On · ${messagesOn} of ${whatsapp.automations.length} messages ticked` : 'WhatsApp messages are switched off'}
            </p>
            {settings_links.whatsapp && (
              <Link href={settings_links.whatsapp} className={cn('inline-flex h-10 items-center gap-1.5 rounded-full border border-[#E2E4F6] bg-white px-4 text-[13px] font-semibold text-cx-nav-ink hover:border-[#B9C6D8]', FOCUS)}>
                Choose messages <ArrowRight className="h-4 w-4" aria-hidden="true" />
              </Link>
            )}
          </div>
        </Panel>
      </div>

      <div className="fixed inset-x-0 bottom-0 z-30 flex items-center justify-end gap-3 border-t border-[#E6EBF1] bg-white/95 px-4 py-3 backdrop-blur lg:hidden">
        <button type="button" className={cn(BTN_PRIMARY, 'flex-1')} disabled={!dirty || saving} onClick={save}>
          <Save className="h-4 w-4" aria-hidden="true" /> {saving ? 'Saving…' : 'Save changes'}
        </button>
      </div>
    </div>
  );
}
