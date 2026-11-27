import React from 'react';
import { useForm } from '@inertiajs/react';
import { AuthShell } from '@/components/auth/AuthShell';
import { OtpDigitInput } from '@/components/auth/OtpDigitInput';
import { AuthButton, AuthAlert } from '@/components/auth/AuthInput';
import { RefreshCw } from 'lucide-react';

export default function OtpVerification({ email = 'you@oralcares.in' }: { email?: string }) {
  const { data, setData, post, processing, errors } = useForm({
    code: '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/company/otp-verify');
  };

  return (
    <AuthShell
      pageTitle="OTP Verification"
      formTitle="Enter Security Code"
      formSubtitle={`We sent a 6-digit security code to ${email}`}
    >
      <AuthAlert message={errors.code || ''} />

      <form onSubmit={handleSubmit} className="space-y-4 text-center">
        <div className="space-y-2">
          <label className="block text-[12.5px] font-bold text-ovs-crm-text-primary">
            6-Digit Verification Code
          </label>
          <OtpDigitInput
            value={data.code}
            onChange={val => setData('code', val)}
            disabled={processing}
          />
        </div>

        <AuthButton
          type="submit"
          loading={processing}
          disabled={data.code.length < 6}
        >
          Verify & Continue
        </AuthButton>

        <div className="pt-2 border-t border-ovs-crm-border-soft flex items-center justify-between text-[12px] text-ovs-crm-text-secondary">
          <span>Didn't receive the code?</span>
          <button
            type="button"
            onClick={() => alert('A new OTP code has been sent to your email.')}
            className="font-bold text-ovs-crm-text-primary hover:underline inline-flex items-center gap-1"
          >
            <RefreshCw className="w-3 h-3" /> Resend Code
          </button>
        </div>
      </form>
    </AuthShell>
  );
}
