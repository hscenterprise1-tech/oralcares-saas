import React from 'react';
import { ArrowLeft } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton, goBack } from '@/components/auth/AuthInput';

export default function Error403() {
  return (
    <AuthShell
      pageTitle="No access"
      code="403"
      formTitle="You do not have access"
      formSubtitle="Your role does not include this page. If you need it, ask an admin to add it to your role."
    >
      <AuthButton href="/company/dashboard">Go to dashboard</AuthButton>
      <AuthButton type="button" tone="secondary" icon={ArrowLeft} onClick={goBack}>
        Go back
      </AuthButton>
    </AuthShell>
  );
}
