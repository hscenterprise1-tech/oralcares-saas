import React from 'react';
import { useForm } from '@inertiajs/react';
import { AuthShell } from '@/components/auth/AuthShell';
import { PinPadInput } from '@/components/auth/OtpDigitInput';
import { AuthButton, AuthAlert } from '@/components/auth/AuthInput';

export default function PinVerification({ userName = 'Enterprise Administrator' }: { userName?: string }) {
  const { data, setData, post, processing, errors } = useForm({
    pin: '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/company/pin-verify');
  };

  return (
    <AuthShell
      pageTitle="PIN Verification"
      formTitle="Quick PIN Unlock"
      formSubtitle={`Welcome back, ${userName}. Enter your 4-digit security PIN to unlock workspace.`}
    >
      <AuthAlert message={errors.pin || ''} />

      <form onSubmit={handleSubmit} className="space-y-4 text-center">
        <PinPadInput
          value={data.pin}
          onChange={val => setData('pin', val)}
          disabled={processing}
        />

        <AuthButton
          type="submit"
          loading={processing}
          disabled={data.pin.length < 4}
        >
          Unlock Session
        </AuthButton>

        <div className="pt-2 border-t border-ovs-crm-border-soft text-center">
          <a
            href="/company/login"
            className="text-[12px] font-bold text-ovs-crm-text-primary hover:underline"
          >
            Sign in with Password instead
          </a>
        </div>
      </form>
    </AuthShell>
  );
}
