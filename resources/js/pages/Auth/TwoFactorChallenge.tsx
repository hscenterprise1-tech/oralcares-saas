import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { ArrowLeft, ShieldCheck } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthInput, AuthButton, AuthAlert, AuthLink } from '@/components/auth/AuthInput';
import { OtpDigitInput } from '@/components/auth/OtpDigitInput';

export default function TwoFactorChallenge({ action = '/two-factor-challenge' }: { action?: string }) {
  const [useRecovery, setUseRecovery] = useState(false);
  const { data, setData, post, processing, errors } = useForm({
    code: '',
    recovery_code: '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(action);
  };

  return (
    <AuthShell
      pageTitle="Two-step sign-in"
      formTitle="Enter your code"
      formSubtitle={useRecovery ? 'Enter one of the recovery codes you saved.' : 'Open your authenticator app and enter the 6-digit code.'}
      icon={ShieldCheck}
    >
      <AuthAlert message={errors.code || errors.recovery_code || ''} />

      <form onSubmit={handleSubmit} className="space-y-4">
        {!useRecovery ? (
          <OtpDigitInput value={data.code} onChange={val => setData('code', val)} disabled={processing} />
        ) : (
          <AuthInput
            id="recovery_code"
            label="Recovery code"
            value={data.recovery_code}
            onChange={e => setData('recovery_code', e.target.value)}
            disabled={processing}
            autoFocus
            autoComplete="one-time-code"
            required
            placeholder="XXXXX-XXXXX"
          />
        )}

        <AuthButton type="submit" loading={processing}>
          Verify
        </AuthButton>

        <AuthLink onClick={() => setUseRecovery(!useRecovery)}>
          {useRecovery ? 'Use the authenticator app' : 'Use a recovery code'}
        </AuthLink>

        <AuthLink href="/company/login" icon={ArrowLeft}>
          Back to sign in
        </AuthLink>
      </form>
    </AuthShell>
  );
}
