import React from 'react';
import { RefreshCw, Wrench } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton } from '@/components/auth/AuthInput';

export default function Maintenance({ estimatedCompletion }: { estimatedCompletion?: string }) {
  return (
    <AuthShell
      pageTitle="Maintenance"
      formTitle="Back shortly"
      formSubtitle={
        <>
          OralCares is being updated.
          {estimatedCompletion && <span className="mt-2 block">Expected back by {estimatedCompletion}.</span>}
        </>
      }
      icon={Wrench}
      art="status"
    >
      <AuthButton type="button" icon={RefreshCw} onClick={() => window.location.reload()}>
        Check again
      </AuthButton>
    </AuthShell>
  );
}
