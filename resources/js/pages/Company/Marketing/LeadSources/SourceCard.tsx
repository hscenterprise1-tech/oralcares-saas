import React from 'react';
import { Camera, Globe, Megaphone, Pencil, QrCode, Search, ThumbsUp, Trash2, Users, type LucideIcon } from 'lucide-react';
import { CrmButton, CrmCard, CrmStatusPill, CrmValue } from '@/pages/Company/design';

export interface LeadSource {
  id: number;
  name: string;
  channel: string;
  whatsapp_account_id: number | null;
  prefilled_message: string | null;
  is_active: boolean;
  link: string | null;
  conversations: number;
  leads: number;
  won: number;
}

/** One colour and mark per channel, so a source is recognised before its name is read. */
export const CHANNEL_LOOK: Record<string, { hue: string; icon: LucideIcon }> = {
  instagram: { hue: '#0B6B76', icon: Camera },
  facebook: { hue: '#235496', icon: ThumbsUp },
  google_ads: { hue: '#E0932E', icon: Search },
  poster: { hue: '#235496', icon: QrCode },
  website: { hue: '#0E8793', icon: Globe },
  referral: { hue: '#2FA96B', icon: Users },
  other: { hue: '#EF6F4E', icon: Megaphone },
};

const FIGURES = [
  { key: 'conversations', label: 'Chats', hue: '#235496' },
  { key: 'leads', label: 'Leads', hue: '#235496' },
  { key: 'won', label: 'Won', hue: '#2FA96B' },
] as const;

/**
 * One place the company advertises: what it has brought, the message it sends,
 * and its two ways out — a QR code to print and a link to paste.
 */
export function SourceCard({
  source,
  channelLabel,
  step,
  copy,
  onQr,
  onEdit,
  onRemove,
}: {
  source: LeadSource;
  channelLabel: string;
  step: number;
  /** The copy-link control, drawn by the page that owns the clipboard feedback. */
  copy: React.ReactNode;
  onQr: () => void;
  onEdit: () => void;
  onRemove: () => void;
}) {
  const { hue, icon: Icon } = CHANNEL_LOOK[source.channel] ?? CHANNEL_LOOK.other;

  return (
    <CrmCard as="article" aria-label={source.name} step={step} frostHue={hue} className="flex flex-col gap-4">
      <div className="flex items-start gap-3">
        <span
          className="flex h-11 w-11 shrink-0 items-center justify-center rounded-[16px] text-white"
          style={{ background: `linear-gradient(140deg, ${hue}, ${hue}B3)` }}
        >
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>

        <div className="min-w-0 flex-1">
          <h3 className="line-clamp-2 break-words text-[15px] font-semibold leading-snug tracking-[-0.01em] text-ovs-crm-text-primary">{source.name}</h3>
          <p className="text-[12px] font-medium" style={{ color: hue }}>{channelLabel}</p>
        </div>

        <CrmStatusPill tone={source.is_active ? 'good' : 'neutral'}>{source.is_active ? 'Tracking' : 'Off'}</CrmStatusPill>
      </div>

      {/* Drawn as the chat bubble the visitor will see, ready to send. */}
      <p className="min-h-[58px] rounded-[16px] rounded-br-[4px] bg-[#D9FDD3] px-3.5 py-2.5 text-[12.5px] leading-snug text-[#0B3D1E]">
        {source.prefilled_message}
      </p>

      <div className="grid grid-cols-3 gap-2">
        {FIGURES.map((figure) => (
          <div key={figure.key} className="rounded-[14px] px-3 py-2" style={{ backgroundColor: `${figure.hue}14` }}>
            <CrmValue value={source[figure.key]} size="minor" />
            <p className="mt-1 text-[11px] font-semibold" style={{ color: figure.hue }}>{figure.label}</p>
          </div>
        ))}
      </div>

      <div className="mt-auto flex flex-wrap items-center gap-2">
        {source.link ? (
          <>
            <CrmButton tone="primary" size="sm" icon={QrCode} onClick={onQr} aria-label={`QR code for ${source.name}`}>
              QR code
            </CrmButton>
            {copy}
          </>
        ) : (
          <span className="text-[12px] text-ovs-crm-text-muted">Connect a WhatsApp number to get its link</span>
        )}

        <span className="ml-auto flex items-center gap-1">
          <button
            type="button"
            aria-label={`Edit ${source.name}`}
            onClick={onEdit}
            className="flex h-9 w-9 items-center justify-center rounded-full bg-white/80 text-ovs-crm-text-secondary transition-colors hover:bg-white hover:text-ovs-crm-text-primary"
          >
            <Pencil className="h-4 w-4" aria-hidden="true" />
          </button>
          <button
            type="button"
            aria-label={`Remove ${source.name}`}
            onClick={onRemove}
            className="flex h-9 w-9 items-center justify-center rounded-full bg-white/80 text-ovs-crm-text-secondary transition-colors hover:bg-white hover:text-ovs-crm-danger-text"
          >
            <Trash2 className="h-4 w-4" aria-hidden="true" />
          </button>
        </span>
      </div>
    </CrmCard>
  );
}
