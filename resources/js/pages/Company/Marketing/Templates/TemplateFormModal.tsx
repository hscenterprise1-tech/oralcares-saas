import React, { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { CrmButton, CrmFormField, CrmInput, CrmModal, CrmSelect, CrmTextarea } from '@/pages/Company/design';

/**
 * Write a WhatsApp template and send it to Meta for approval.
 *
 * The rules Meta enforces are shown as the author types — blanks numbered in
 * order, sample values for each, three buttons at most — because Meta's
 * rejection arrives a day later and says less than this does now. The server
 * checks the same rules again; this is only the early warning.
 */

const VARIABLE = /\{\{(\d+)\}\}/g;

const countBlanks = (text: string): number | null => {
  const numbers = Array.from(new Set(Array.from(text.matchAll(VARIABLE)).map((m) => Number(m[1])))).sort((a, b) => a - b);
  if (numbers.length === 0) return text.includes('{{') ? null : 0;
  return numbers.every((n, i) => n === i + 1) ? numbers.length : null;
};

export interface TemplateDraft {
  name: string;
  category: string;
  header: string;
  body: string;
  footer: string;
  buttons: string[];
  examples: string[];
}

export const EMPTY_TEMPLATE: TemplateDraft = { name: '', category: 'MARKETING', header: '', body: '', footer: '', buttons: [], examples: [] };

export function TemplateFormModal({
  open,
  accountId,
  categories,
  draft,
  onClose,
}: {
  open: boolean;
  accountId: number | null;
  categories: string[];
  draft: TemplateDraft;
  onClose: () => void;
}) {
  const [form, setForm] = useState<TemplateDraft>(draft);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    if (open) {
      setForm(draft);
      setErrors({});
    }
  }, [open, draft]);

  const blanks = useMemo(() => countBlanks(form.body), [form.body]);

  /* Keep one sample-value box per blank, without losing what was typed. */
  useEffect(() => {
    if (blanks === null) return;
    setForm((current) => {
      const examples = Array.from({ length: blanks }, (_, i) => current.examples[i] ?? '');
      return examples.join('\u0000') === current.examples.join('\u0000') ? current : { ...current, examples };
    });
  }, [blanks]);

  const set = <K extends keyof TemplateDraft>(key: K, value: TemplateDraft[K]) => setForm((current) => ({ ...current, [key]: value }));

  const submit = () => {
    setBusy(true);
    setErrors({});
    router.post(
      route('company.marketing.templates.store'),
      { whatsapp_account_id: accountId, language: 'en', ...form },
      {
        preserveScroll: true,
        onFinish: () => setBusy(false),
        onSuccess: onClose,
        onError: (e) => setErrors(e as Record<string, string>),
      },
    );
  };

  const problem =
    blanks === null ? 'Number the blanks in order without gaps: {{1}}, {{2}}, {{3}}.' : null;

  return (
    <CrmModal
      open={open}
      onClose={onClose}
      title="New message template"
      description="Meta reviews every template before it can be used. This usually takes a few minutes to a day."
      footer={
        <div className="flex justify-end gap-2">
          <CrmButton tone="secondary" size="sm" onClick={onClose}>Close</CrmButton>
          <CrmButton
            tone="primary"
            size="sm"
            onClick={submit}
            disabled={busy || ! accountId || ! form.name.trim() || ! form.body.trim() || blanks === null}
          >
            {busy ? 'Sending…' : 'Send to Meta'}
          </CrmButton>
        </div>
      }
    >
      <div className="space-y-4">
        <CrmFormField label="Name" hint="Lowercase letters, numbers and underscores, e.g. festival_offer." error={errors.name}>
          <CrmInput value={form.name} onChange={(e) => set('name', e.target.value.toLowerCase().replace(/\s+/g, '_'))} />
        </CrmFormField>

        <CrmFormField label="Kind" hint="Utility is for messages about something the person asked for. Marketing is for offers." error={errors.category}>
          <CrmSelect value={form.category} onChange={(e) => set('category', e.target.value)}>
            {categories.map((category) => (
              <option key={category} value={category}>{category.charAt(0) + category.slice(1).toLowerCase()}</option>
            ))}
          </CrmSelect>
        </CrmFormField>

        <CrmFormField label="Heading (optional)" error={errors.header}>
          <CrmInput value={form.header} maxLength={60} onChange={(e) => set('header', e.target.value)} />
        </CrmFormField>

        <CrmFormField
          label="Message"
          hint="Use {{1}}, {{2}} for blanks filled per person, e.g. Hello {{1}}, your demo is on {{2}}."
          error={errors.body ?? problem ?? undefined}
        >
          <CrmTextarea rows={5} maxLength={1024} value={form.body} onChange={(e) => set('body', e.target.value)} />
        </CrmFormField>

        {blanks !== null && blanks > 0 && (
          <div className="space-y-2">
            <p className="text-[11.5px] font-medium text-ovs-crm-text-secondary">Sample value for each blank (Meta uses them to review)</p>
            {form.examples.map((value, index) => (
              <CrmInput
                key={index}
                value={value}
                placeholder={`Sample for {{${index + 1}}}`}
                onChange={(e) => set('examples', form.examples.map((v, i) => (i === index ? e.target.value : v)))}
              />
            ))}
            {errors.examples && <p role="alert" className="text-[12px] text-ovs-crm-danger">{errors.examples}</p>}
          </div>
        )}

        <CrmFormField label="Footer (optional)" error={errors.footer}>
          <CrmInput value={form.footer} maxLength={60} onChange={(e) => set('footer', e.target.value)} />
        </CrmFormField>

        <div className="space-y-2">
          <p className="text-[11.5px] font-medium text-ovs-crm-text-secondary">Reply buttons (up to 3, optional)</p>
          {form.buttons.map((label, index) => (
            <div key={index} className="flex items-center gap-2">
              <CrmInput
                value={label}
                maxLength={25}
                placeholder="e.g. Interested"
                onChange={(e) => set('buttons', form.buttons.map((v, i) => (i === index ? e.target.value : v)))}
              />
              <button
                type="button"
                aria-label="Remove button"
                onClick={() => set('buttons', form.buttons.filter((_, i) => i !== index))}
                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-ovs-crm-border hover:bg-ovs-crm-surface-inset"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
          ))}
          {form.buttons.length < 3 && (
            <CrmButton size="sm" tone="ghost" icon={Plus} onClick={() => set('buttons', [...form.buttons, ''])}>
              Add a button
            </CrmButton>
          )}
          {errors.buttons && <p role="alert" className="text-[12px] text-ovs-crm-danger">{errors.buttons}</p>}
        </div>
      </div>
    </CrmModal>
  );
}
