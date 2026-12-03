import React from 'react';
import { Mail, MessageCircle, Phone, ShieldCheck, Users } from 'lucide-react';
import { CrmAvatar, CrmCard, CrmEmpty, CrmSection, CrmStatusPill, csToneHex, humanize } from '@/pages/Company/design';
import type { AccountPageProps } from './types';

/*
 * Who to speak to: the person who signs in as their administrator, and the
 * people who decide.
 */

/** A number as WhatsApp reads it: digits only, with India's code when it has none. */
const whatsapp = (phone: string) => {
  const digits = phone.replace(/\D/g, '');

  return `https://wa.me/${digits.length === 10 ? `91${digits}` : digits}`;
};

function Reach({ email, phone }: { email?: string | null; phone?: string | null }) {
  const links = [
    phone && { href: `tel:${phone}`, label: 'Call', icon: Phone },
    phone && { href: whatsapp(phone), label: 'WhatsApp', icon: MessageCircle },
    email && { href: `mailto:${email}`, label: 'Email', icon: Mail },
  ].filter(Boolean) as Array<{ href: string; label: string; icon: typeof Phone }>;

  if (links.length === 0) return <p className="text-[12px] text-ovs-crm-text-secondary">No phone or email on record.</p>;

  return (
    <div className="flex flex-wrap gap-1.5">
      {links.map((link) => (
        <a
          key={link.label}
          href={link.href}
          target={link.label === 'WhatsApp' ? '_blank' : undefined}
          rel="noreferrer"
          className="inline-flex min-h-[36px] items-center gap-1.5 rounded-full bg-ovs-crm-surface-inset px-3.5 text-[12.5px] font-semibold text-ovs-crm-text-primary transition-colors hover:bg-ovs-crm-ink hover:text-white"
        >
          <link.icon className="h-3.5 w-3.5" aria-hidden="true" />
          {link.label}
        </a>
      ))}
    </div>
  );
}

export function PeopleTab({ account, contacts = [], primaryAdmin }: Pick<AccountPageProps, 'account' | 'contacts' | 'primaryAdmin'>) {
  return (
    <div className="space-y-3.5">
      <CrmSection title="Signs in as administrator" icon={ShieldCheck} hue={csToneHex('info')}>
        {primaryAdmin ? (
          <div className="flex flex-wrap items-center gap-3">
            <CrmAvatar name={primaryAdmin.name} size="lg" />
            <div className="min-w-0 flex-1 basis-[200px]">
              <p className="break-words text-[15px] font-semibold text-ovs-crm-text-primary">{primaryAdmin.name}</p>
              <p className="break-all text-[12.5px] text-ovs-crm-text-secondary">{primaryAdmin.email}</p>
            </div>
            <CrmStatusPill tone={primaryAdmin.email_verified_at ? 'good' : 'warn'}>{primaryAdmin.email_verified_at ? 'Has signed up' : 'Not signed up yet'}</CrmStatusPill>
          </div>
        ) : (
          <CrmEmpty compact icon={ShieldCheck} hue={csToneHex('warn')} title="No administrator account" description="Nobody can sign in for this customer yet." />
        )}
      </CrmSection>

      {contacts.length === 0 ? (
        <CrmCard plain className="!p-3">
          <CrmEmpty icon={Users} hue={csToneHex('info')} title="No contacts" description="Contacts arrive with the deal that won this customer, and are added on the deal in CRM." />
        </CrmCard>
      ) : (
        <ul className="grid auto-rows-fr grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
          {contacts.map((contact) => (
            <li key={contact.id} className="flex min-w-0 flex-col rounded-[24px] bg-white p-4 shadow-ovs-crmPanel">
              <div className="flex items-start gap-3">
                <CrmAvatar name={contact.name} />
                <div className="min-w-0 flex-1">
                  <p className="break-words text-[14.5px] font-semibold text-ovs-crm-text-primary">{contact.name}</p>
                  <p className="text-[12px] text-ovs-crm-text-secondary">{contact.designation || humanize(contact.role ?? '') || 'Contact'}</p>
                </div>
              </div>
              <div className="mt-2.5 flex flex-wrap gap-1.5">
                {contact.is_primary && <CrmStatusPill tone="info">Main contact</CrmStatusPill>}
                {contact.decision_power === 'decision_maker' && <CrmStatusPill tone="good">Decides</CrmStatusPill>}
              </div>
              <div className="mt-auto pt-3">
                <Reach email={contact.email} phone={contact.phone} />
              </div>
            </li>
          ))}
        </ul>
      )}

      {(account.email || account.mobile) && (
        <CrmSection title="The organisation" icon={Users} hue={csToneHex('neutral')}>
          <p className="mb-2 text-[12.5px] text-ovs-crm-text-secondary">{[account.contact_person, account.address, account.city, account.state].filter(Boolean).join(', ')}</p>
          <Reach email={account.email} phone={account.mobile} />
        </CrmSection>
      )}
    </div>
  );
}
