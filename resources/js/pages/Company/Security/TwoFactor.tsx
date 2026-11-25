import React from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ShieldCheck, ShieldAlert } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmCardIcon,
  CrmFormField,
  CrmInput,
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

interface Props {
  enabled: boolean;
  required: boolean;
  enforced: boolean;
  pending: { secret: string; uri: string } | null;
  recoveryCodesRemaining: number;
  recoveryCodes: string[] | null;
}

export default function TwoFactor({ enabled, required, enforced, pending, recoveryCodesRemaining, recoveryCodes }: Props) {
  const confirm = useForm({ code: '' });
  const passwordForm = useForm({ password: '' });

  const holdingAdmin = required && enforced && ! enabled;

  return (
    <AdministrationShell title="Security">
      <Head title="Two-factor sign-in — OralCares" />

      <div className="mb-7">
        <p className="mb-1.5 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">Your account</p>
        <h1 className="text-[32px] font-bold leading-[1.05] tracking-[-0.03em] text-ovs-crm-text-primary sm:text-[38px]">
          Two-factor sign-in
        </h1>
      </div>

      {holdingAdmin && (
        <CrmCard className="mb-5 p-5">
          <p className="text-[13.5px] text-ovs-crm-text-primary">
            Your role requires two-factor authentication. Set it up below to continue to the rest of the portal.
          </p>
        </CrmCard>
      )}

      <div className="mx-auto max-w-[640px] space-y-5">
        {recoveryCodes && (
          <CrmCard className="p-6">
            <h2 className="text-[15px] font-semibold text-ovs-crm-text-primary">Save your recovery codes</h2>
            <p className="mt-1 text-[12.5px] text-ovs-crm-text-muted">
              Each works once if you lose your phone. They are shown only now.
            </p>
            <ul className="mt-4 grid grid-cols-2 gap-2 font-mono text-[13px] text-ovs-crm-text-primary">
              {recoveryCodes.map((code) => (
                <li key={code} className="rounded-[12px] border border-ovs-crm-border px-3 py-2">{code}</li>
              ))}
            </ul>
          </CrmCard>
        )}

        <CrmCard className="p-6">
          <div className="mb-4 flex items-start gap-3">
            <div className="min-w-0 flex-1">
              <h2 className="text-[15px] font-semibold text-ovs-crm-text-primary">Authenticator app</h2>
              <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-muted">
                A 6-digit code from Google Authenticator, 1Password or any similar app, asked for after your password.
              </p>
            </div>
            <CrmStatusPill tone={enabled ? 'good' : 'neutral'}>{enabled ? 'On' : 'Off'}</CrmStatusPill>
            <CrmCardIcon icon={enabled ? ShieldCheck : ShieldAlert} hue="#7C6FE0" />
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
        </CrmCard>
      </div>
    </AdministrationShell>
  );
}
