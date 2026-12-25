import React from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ShieldCheck, ShieldAlert } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmCardIcon,
  CrmFormField,
  CrmInput,
  CrmPageHead,
  CrmStatusPill,
} from '@/pages/Company/design';
import { AdministrationShell } from '@/pages/Company/design';

/**
 * Company → Your two-factor sign-in
 *
 * The signed-in user's own authenticator app. Setup is two steps — scan or
 * type the key, then prove it works with a code — and the recovery codes are
 * shown once, straight after, because they are stored only as digests.
 */

export interface TwoFactorProps {
  enabled: boolean;
  required: boolean;
  enforced: boolean;
  pending: { secret: string; uri: string } | null;
  recoveryCodesRemaining: number;
  recoveryCodes: string[] | null;
}

export default function TwoFactor(props: TwoFactorProps) {
  const holdingAdmin = props.required && props.enforced && ! props.enabled;

  return (
    <AdministrationShell title="Security">
      <Head title="Two-factor sign-in — OralCares" />

      <CrmPageHead eyebrow="Your account" title="Two-factor sign-in" />

      <div className="max-w-[640px] space-y-4">
        {holdingAdmin && (
          <CrmCard className="p-5">
            <p className="text-[13.5px] text-ovs-crm-text-primary">
              Your role requires two-factor authentication. Set it up below to continue to the rest of the portal.
            </p>
          </CrmCard>
        )}
        <CrmCard className="p-6">
          <TwoFactorSettings {...props} />
        </CrmCard>
      </div>
    </AdministrationShell>
  );
}

/** The setup steps themselves: a card on this page, a popup on Security. */
export function TwoFactorSettings({ enabled, required, enforced, pending, recoveryCodesRemaining, recoveryCodes }: TwoFactorProps) {
  const confirm = useForm({ code: '' });
  const passwordForm = useForm({ password: '' });

  return (
    <div className="space-y-4">
      {recoveryCodes && (
        <div className="rounded-[18px] border border-ovs-crm-border p-4">
          <h2 className="text-[14px] font-semibold text-ovs-crm-text-primary">Save your recovery codes</h2>
          <p className="mt-1 text-[12.5px] text-ovs-crm-text-muted">Each works once if you lose your phone. They are shown only now.</p>
          <ul className="mt-3 grid grid-cols-2 gap-2 font-mono text-[13px] text-ovs-crm-text-primary">
            {recoveryCodes.map((code) => (
              <li key={code} className="rounded-[12px] border border-ovs-crm-border px-3 py-2">{code}</li>
            ))}
          </ul>
        </div>
      )}

      <div className="flex items-start gap-3">
        <CrmCardIcon icon={enabled ? ShieldCheck : ShieldAlert} hue="#235496" />
        <div className="min-w-0 flex-1">
          <h2 className="text-[14px] font-semibold text-ovs-crm-text-primary">Authenticator app</h2>
          <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-muted">
            A 6-digit code from Google Authenticator, 1Password or any similar app, asked for after your password.
          </p>
        </div>
        <CrmStatusPill tone={enabled ? 'good' : 'neutral'}>{enabled ? 'On' : 'Off'}</CrmStatusPill>
      </div>

          {! enabled && ! pending && (
            <CrmButton tone="primary" onClick={() => router.post(route('company.two-factor.start'), {}, { preserveScroll: true })}>
              Set up authenticator app
            </CrmButton>
          )}

          {! enabled && pending && (
            <form
              className="space-y-4"
              onSubmit={(event) => {
                event.preventDefault();
                confirm.post(route('company.two-factor.confirm'), { preserveScroll: true, onSuccess: () => confirm.reset() });
              }}
            >
              <div>
                <p className="mb-1.5 text-[11.5px] font-medium text-ovs-crm-text-secondary">
                  1. In your app, add an account with this key (choose “time-based”)
                </p>
                <p className="break-all rounded-[12px] border border-ovs-crm-border px-3 py-2 font-mono text-[13px] tracking-wider text-ovs-crm-text-primary">
                  {pending.secret}
                </p>
              </div>

              <CrmFormField label="2. Enter the 6-digit code it shows" error={confirm.errors.code}>
                <CrmInput
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  maxLength={7}
                  value={confirm.data.code}
                  onChange={(event) => confirm.setData('code', event.target.value)}
                />
              </CrmFormField>

              <CrmButton tone="primary" type="submit" loading={confirm.processing}>
                Turn on two-factor
              </CrmButton>
            </form>
          )}

          {enabled && (
            <div className="space-y-4">
              <p className="text-[12.5px] text-ovs-crm-text-muted">
                {recoveryCodesRemaining} unused recovery {recoveryCodesRemaining === 1 ? 'code' : 'codes'} left.
              </p>

              <form
                className="space-y-3"
                onSubmit={(event) => event.preventDefault()}
              >
                <CrmFormField label="Your password, to change this" error={passwordForm.errors.password}>
                  <CrmInput
                    type="password"
                    autoComplete="current-password"
                    value={passwordForm.data.password}
                    onChange={(event) => passwordForm.setData('password', event.target.value)}
                  />
                </CrmFormField>

                <div className="flex flex-wrap gap-2">
                  <CrmButton
                    type="button"
                    loading={passwordForm.processing}
                    onClick={() => passwordForm.post(route('company.two-factor.regenerate'), { preserveScroll: true, onSuccess: () => passwordForm.reset() })}
                  >
                    Issue new recovery codes
                  </CrmButton>

                  {! (required && enforced) && (
                    <CrmButton
                      type="button"
                      tone="danger"
                      loading={passwordForm.processing}
                      onClick={() => {
                        if (window.confirm('Turn off two-factor sign-in for your account?')) {
                          passwordForm.post(route('company.two-factor.disable'), { preserveScroll: true, onSuccess: () => passwordForm.reset() });
                        }
                      }}
                    >
                      Turn off
                    </CrmButton>
                  )}
                </div>
              </form>
            </div>
          )}
    </div>
  );
}
