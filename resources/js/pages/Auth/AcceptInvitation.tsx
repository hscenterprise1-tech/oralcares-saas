import React from 'react';
import { useForm } from '@inertiajs/react';
import { KeyRound, MailWarning } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthInput, AuthButton, AuthAlert, AuthLink } from '@/components/auth/AuthInput';

/**
 * An invited employee chooses their password here. A link that is used, expired
 * or withdrawn says so instead of showing a form that cannot succeed.
 */
export default function AcceptInvitation({ token = '', name, email, problem }: { token?: string; name?: string; email?: string; problem?: string }) {
  const { data, setData, post, processing, errors } = useForm({
    password: '',
    password_confirmation: '',
  });

  if (problem) {
    return (
      <AuthShell pageTitle="Invitation" formTitle="This link cannot be used" formSubtitle="Ask the person who invited you to send a new one." icon={MailWarning}>
        <AuthAlert message={problem} />
        <div className="mt-4 text-center">
          <AuthLink href="/company/login">Go to sign in</AuthLink>
        </div>
      </AuthShell>
    );
  }

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    post(`/employee/accept-invitation/${token}`);
  };

  return (
    <AuthShell
      pageTitle="Set your password"
      formTitle={name ? `Welcome, ${name.split(' ')[0]}` : 'Welcome'}
      formSubtitle={`Choose a password for ${email ?? 'your account'}.`}
      icon={KeyRound}
    >
      <AuthAlert message={errors.password || ''} />

      <form onSubmit={submit} className="space-y-4">
        <AuthInput
          id="password"
          label="New password"
          isPassword
          value={data.password}
          onChange={(e) => setData('password', e.target.value)}
          disabled={processing}
          autoComplete="new-password"
          autoFocus
          required
          placeholder="12 or more, letters and numbers"
        />

        <AuthInput
          id="password_confirmation"
          label="Type it again"
          isPassword
          value={data.password_confirmation}
          onChange={(e) => setData('password_confirmation', e.target.value)}
          disabled={processing}
          autoComplete="new-password"
          required
          placeholder="The same password"
        />

        <AuthButton type="submit" loading={processing}>
          Set password
        </AuthButton>
      </form>
    </AuthShell>
  );
}
