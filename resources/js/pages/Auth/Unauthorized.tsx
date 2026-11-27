import React from 'react';
import { ArrowLeft, Lock } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton, goBack } from '@/components/auth/AuthInput';

export default function Unauthorized() {
  return (
    <AuthShell
      pageTitle="No access"
      formTitle="You do not have access"
      formSubtitle="Your role does not include this page. If you need it, ask an admin to add it to your role."
      icon={Lock}
      art="status"
    >
      <AuthButton href="/company/dashboard">Go to dashboard</AuthButton>
      <AuthButton type="button" tone="secondary" icon={ArrowLeft} onClick={goBack}>
        Go back
      </AuthButton>
    </AuthShell>
  );
}
