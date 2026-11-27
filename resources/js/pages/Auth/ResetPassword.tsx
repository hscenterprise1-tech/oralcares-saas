import React from 'react';
import { useForm } from '@inertiajs/react';
import { ArrowLeft, KeyRound } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthInput, AuthButton, AuthAlert, AuthLink } from '@/components/auth/AuthInput';

export default function ResetPassword({ token, email }: { token: string; email: string }) {
  const { data, setData, post, processing, errors } = useForm({
    token: token || '',
    email: email || '',
    password: '',
    password_confirmation: '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/reset-password');
  };

  return (
    <AuthShell pageTitle="Set a new password" formTitle="Set a new password" formSubtitle="Choose a password of at least 8 characters." icon={KeyRound}>
      {/* The email field is locked, so an error about it (an expired link) has to be said up here. */}
      <AuthAlert message={errors.email || ''} />

      <form onSubmit={handleSubmit} className="space-y-4">
        <AuthInput
          id="email"
          label="Work email"
          type="email"
          value={data.email}
          onChange={e => setData('email', e.target.value)}
          disabled
          autoComplete="username"
          required
        />

        <AuthInput
          id="password"
          label="New password"
          isPassword
          value={data.password}
          onChange={e => setData('password', e.target.value)}
          disabled={processing}
          autoFocus
          autoComplete="new-password"
          required
          placeholder="At least 8 characters"
          error={errors.password}
        />

        <AuthInput
          id="password_confirmation"
          label="Type it again"
          isPassword
          value={data.password_confirmation}
          onChange={e => setData('password_confirmation', e.target.value)}
          disabled={processing}
          autoComplete="new-password"
          required
          placeholder="Repeat the new password"
          error={errors.password_confirmation}
        />

        <AuthButton type="submit" loading={processing}>
          Save new password
        </AuthButton>

        <AuthLink href="/company/login" icon={ArrowLeft}>
          Back to sign in
        </AuthLink>
      </form>
    </AuthShell>
  );
}
