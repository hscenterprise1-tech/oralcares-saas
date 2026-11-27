import React from 'react';
import { useForm } from '@inertiajs/react';
import { LogOut, MailCheck } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton, AuthAlert, AuthLink } from '@/components/auth/AuthInput';

export default function VerifyEmail({ status }: { status?: string }) {
  const { post, processing } = useForm({});

  const handleResend = (e: React.FormEvent) => {
    e.preventDefault();
    post('/email/verification-notification');
  };

  return (
    <AuthShell
      pageTitle="Verify your email"
      formTitle="Check your email"
      formSubtitle="We sent a verification link to your email address. Open it to continue. If it has not arrived, send it again."
      icon={MailCheck}
    >
      {status === 'verification-link-sent' && <AuthAlert type="success" message="A new verification link has been sent." />}

      <form onSubmit={handleResend}>
        <AuthButton type="submit" loading={processing}>
          Send the email again
        </AuthButton>
      </form>

      <AuthLink icon={LogOut} onClick={() => post('/company/logout')}>
        Sign out
      </AuthLink>
    </AuthShell>
  );
}
