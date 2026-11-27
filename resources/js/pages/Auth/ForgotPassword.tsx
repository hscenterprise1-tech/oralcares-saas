import React from 'react';
import { useForm } from '@inertiajs/react';
import { ArrowLeft, KeyRound } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthInput, AuthButton, AuthAlert, AuthLink } from '@/components/auth/AuthInput';

export default function ForgotPassword({ status }: { status?: string }) {
  const { data, setData, post, processing, errors } = useForm({
    email: '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/forgot-password');
  };

  return (
    <AuthShell
      pageTitle="Forgot password"
      formTitle="Reset your password"
      formSubtitle="Enter your work email and we will send you a reset link."
      icon={KeyRound}
    >
      <AuthAlert type="success" message={status || ''} />

      <form onSubmit={handleSubmit} className="space-y-4">
        <AuthInput
          id="email"
          label="Work email"
          type="email"
          name="email"
          value={data.email}
          onChange={e => setData('email', e.target.value)}
          disabled={processing}
          autoFocus
          autoComplete="username"
          required
          placeholder="you@oralcares.in"
          error={errors.email}
        />

        <AuthButton type="submit" loading={processing}>
          Send reset link
        </AuthButton>

        <AuthLink href="/company/login" icon={ArrowLeft}>
          Back to sign in
        </AuthLink>
      </form>
    </AuthShell>
  );
}
