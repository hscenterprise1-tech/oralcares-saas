import React from 'react';
import { RefreshCw } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton } from '@/components/auth/AuthInput';

export default function Error500({ incidentId }: { incidentId?: string }) {
  return (
    <AuthShell
      pageTitle="Something went wrong"
      code="500"
      formTitle="Something went wrong"
      formSubtitle={
        <>
          The problem is on our side. Try again in a moment.
          {incidentId && <span className="mt-2 block">Reference: {incidentId}</span>}
        </>
      }
    >
      <AuthButton type="button" icon={RefreshCw} onClick={() => window.location.reload()}>
        Try again
      </AuthButton>
      <AuthButton href="/company/dashboard" tone="secondary">
        Go to dashboard
      </AuthButton>
    </AuthShell>
  );
}
