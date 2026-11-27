import React from 'react';
import { ArrowLeft } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton, goBack } from '@/components/auth/AuthInput';

export default function Error404() {
  return (
    <AuthShell
      pageTitle="Page not found"
      code="404"
      moduleLinks
      formTitle="This page is not here"
      formSubtitle="The link may be old or mistyped, or the record may have been removed."
    >
      <AuthButton href="/company/dashboard">Go to dashboard</AuthButton>
      <AuthButton type="button" tone="secondary" icon={ArrowLeft} onClick={goBack}>
        Go back
      </AuthButton>
    </AuthShell>
  );
}
