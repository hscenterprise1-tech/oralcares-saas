import React from 'react';
import { useForm } from '@inertiajs/react';
import { LogIn } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthInput, AuthButton, AuthAlert, AuthLink } from '@/components/auth/AuthInput';

export default function Login({ status }: { status?: string }) {
  const { data, setData, post, processing, errors } = useForm({
    email: '',
    password: '',
    remember: false,
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/login');
  };

  return (
    <AuthShell pageTitle="Sign in" formTitle="Sign in to your account" formSubtitle="Use your email and password." icon={LogIn}>
      <AuthAlert type="success" message={status || ''} />

      <form onSubmit={handleSubmit} className="space-y-4">
        <AuthInput
          id="email"
          label="Email"
          type="email"
          name="email"
          value={data.email}
          onChange={e => setData('email', e.target.value)}
          disabled={processing}
          autoFocus
          autoComplete="username"
          required
          placeholder="you@example.com"
          error={errors.email}
        />

        <AuthInput
          id="password"
          label="Password"
          isPassword
          name="password"
          value={data.password}
          onChange={e => setData('password', e.target.value)}
          disabled={processing}
          autoComplete="current-password"
          required
          placeholder="Enter your password"
          error={errors.password}
        />

        <label className="flex cursor-pointer select-none items-center gap-2.5 py-1 text-[13px] text-ovs-crm-text-secondary">
          <input
            type="checkbox"
            checked={data.remember}
            onChange={e => setData('remember', e.target.checked)}
            disabled={processing}
            className="h-4 w-4 rounded border-ovs-crm-border-strong accent-[#111827]"
          />
          Keep me signed in on this device
        </label>

        <AuthButton type="submit" loading={processing}>
          Sign in
        </AuthButton>

        <AuthLink href="/forgot-password">Forgot password?</AuthLink>
      </form>
    </AuthShell>
  );
}
