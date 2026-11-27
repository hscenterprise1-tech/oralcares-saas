import React from 'react';
import { useForm } from '@inertiajs/react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthInput, AuthButton, AuthAlert } from '@/components/auth/AuthInput';
import { ArrowLeft } from 'lucide-react';

export default function MagicLink({ status }: { status?: string }) {
  const { data, setData, post, processing, errors } = useForm({
    email: '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/company/magic-link');
  };

  return (
    <AuthShell
      pageTitle="Magic Link Login"
      formTitle="Passwordless Sign In"
      formSubtitle="Enter your corporate email to receive a instant sign-in magic link."
    >
      {status && <AuthAlert type="success" message={status} />}
      <AuthAlert message={errors.email || ''} />

      <form onSubmit={handleSubmit} className="space-y-4">
        <AuthInput
          id="email"
          label="Corporate Email"
          type="email"
          value={data.email}
          onChange={e => setData('email', e.target.value)}
          disabled={processing}
          autoFocus
          required
          placeholder="you@oralcares.in"
          error={errors.email}
        />

        <AuthButton
          type="submit"
          loading={processing}
        >
          Send Magic Link
        </AuthButton>

        <div className="text-center pt-2 border-t border-ovs-crm-border-soft">
          <a
            href="/company/login"
            className="inline-flex items-center gap-1.5 text-[12px] font-bold text-ovs-crm-text-secondary hover:text-[#0F172A] hover:underline py-1"
          >
            <ArrowLeft className="w-3.5 h-3.5" /> Sign in with Password instead
          </a>
        </div>
      </form>
    </AuthShell>
  );
}
