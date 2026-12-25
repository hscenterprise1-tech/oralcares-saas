import React from 'react';
import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, KeyRound, Mail, UserRound } from 'lucide-react';
import {
  CompanyShell,
  CrmButton,
  CrmFormField,
  CrmInput,
  CrmPageHead,
  CrmPageStat,
  CrmSection,
} from '@/pages/Company/design';
import { moduleSettingsHref } from '@/ovs/layouts/sidebar-configs';
import { useModuleRail } from '@/pages/Company/design/useModuleRail';

/**
 * The signed-in person's own profile and password.
 *
 * It was a Blade page in the old application layout — a different logo, a
 * different top bar, no heading — reached from the avatar menu of every Company
 * screen. Same two forms and same routes; only the surface changed.
 */

interface Props {
  profile: {
    name: string;
    email: string;
    phone: string | null;
    must_verify: boolean;
    verified: boolean;
  };
}

export default function Profile({ profile }: Props) {
  const info = useForm({ name: profile.name, email: profile.email, phone: profile.phone ?? '' });
  const password = useForm({ current_password: '', password: '', password_confirmation: '' });

  const saveInfo = (event: React.FormEvent) => {
    event.preventDefault();
    info.patch(route('profile.update'), { preserveScroll: true });
  };

  const savePassword = (event: React.FormEvent) => {
    event.preventDefault();
    password.put(route('password.update'), {
      preserveScroll: true,
      errorBag: 'updatePassword',
      onSuccess: () => password.reset(),
    });
  };

  const initial = (profile.name || '?').charAt(0).toUpperCase();

  const rail = useModuleRail('home');

  return (
    <CompanyShell
      title="Profile"
      rail={rail}
      settingsHref={moduleSettingsHref('home')}
    >
      <CrmPageHead
        eyebrow="Account"
        title="Profile"
        description="Your name, sign-in email, WhatsApp number and password."
        stats={
          <>
            <CrmPageStat icon={UserRound} hue="#235496" value={profile.name} caption="Signed in as" />
            <CrmPageStat
              icon={profile.verified ? CheckCircle2 : Mail}
              hue={profile.verified ? '#2FA96B' : '#E0A02E'}
              value={profile.verified ? 'Verified' : 'Not verified'}
              caption="Email status"
            />
          </>
        }
      />

      <div className="grid gap-5 pb-12 lg:grid-cols-2">
        <CrmSection
          title="Profile information"
          description="Your account's name and email address."
          icon={UserRound}
          hue="#235496"
        >
          <div className="mb-5 flex items-center gap-3 rounded-2xl bg-ovs-crm-surface-inset px-4 py-3">
            <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-ovs-crm-accent-teal text-[15px] font-bold text-white">
              {initial}
            </span>
            <div className="min-w-0">
              <p className="truncate text-[14px] font-semibold text-ovs-crm-text-primary">{profile.name}</p>
              <p className="truncate text-[12.5px] text-ovs-crm-text-secondary">{profile.email}</p>
            </div>
          </div>

          <form onSubmit={saveInfo} className="space-y-4">
            <CrmFormField label="Name" error={info.errors.name}>
              <CrmInput
                value={info.data.name}
                onChange={(e) => info.setData('name', e.target.value)}
                autoComplete="name"
                required
              />
            </CrmFormField>

            <CrmFormField label="Email" error={info.errors.email}>
              <CrmInput
                type="email"
                value={info.data.email}
                onChange={(e) => info.setData('email', e.target.value)}
                autoComplete="username"
                required
              />
            </CrmFormField>

            {profile.must_verify && ! profile.verified && (
              <div className="flex flex-wrap items-center gap-3 rounded-2xl bg-[#E0A02E1A] px-4 py-3 text-[12.5px] text-[#8A5A00]">
                <span className="font-semibold">Your email address is unverified.</span>
                <button
                  type="button"
                  onClick={() => router.post(route('verification.send'), {}, { preserveScroll: true })}
                  className="rounded-full bg-white px-3 py-1 text-[12px] font-semibold text-ovs-crm-text-primary hover:bg-ovs-crm-surface-inset"
                >
                  Re-send the verification email
                </button>
              </div>
            )}

            <CrmFormField
              label="WhatsApp number"
              hint="Used for CRM WhatsApp reminders, such as your daily demo schedule."
              error={info.errors.phone}
            >
              <CrmInput
                type="tel"
                value={info.data.phone}
                onChange={(e) => info.setData('phone', e.target.value)}
                placeholder="+91 98765 43210"
                autoComplete="tel"
              />
            </CrmFormField>

            <div className="flex items-center gap-3">
              <CrmButton tone="primary" type="submit" loading={info.processing}>
                Save
              </CrmButton>
              {info.recentlySuccessful && (
                <span className="inline-flex items-center gap-1.5 text-[12.5px] font-semibold text-[#2FA96B]">
                  <CheckCircle2 className="h-4 w-4" aria-hidden />
                  Saved
                </span>
              )}
            </div>
          </form>
        </CrmSection>

        <CrmSection
          title="Update password"
          description="Use a long, random password to keep the account secure."
          icon={KeyRound}
          hue="#235496"
        >
          <form onSubmit={savePassword} className="space-y-4">
            <CrmFormField label="Current password" error={password.errors.current_password}>
              <CrmInput
                type="password"
                value={password.data.current_password}
                onChange={(e) => password.setData('current_password', e.target.value)}
                autoComplete="current-password"
              />
            </CrmFormField>

            <CrmFormField label="New password" error={password.errors.password}>
              <CrmInput
                type="password"
                value={password.data.password}
                onChange={(e) => password.setData('password', e.target.value)}
                autoComplete="new-password"
              />
            </CrmFormField>

            <CrmFormField label="Confirm new password" error={password.errors.password_confirmation}>
              <CrmInput
                type="password"
                value={password.data.password_confirmation}
                onChange={(e) => password.setData('password_confirmation', e.target.value)}
                autoComplete="new-password"
              />
            </CrmFormField>

            <div className="flex items-center gap-3">
              <CrmButton tone="primary" type="submit" loading={password.processing}>
                Update password
              </CrmButton>
              {password.recentlySuccessful && (
                <span className="inline-flex items-center gap-1.5 text-[12.5px] font-semibold text-[#2FA96B]">
                  <CheckCircle2 className="h-4 w-4" aria-hidden />
                  Saved
                </span>
              )}
            </div>
          </form>
        </CrmSection>
      </div>
    </CompanyShell>
  );
}
