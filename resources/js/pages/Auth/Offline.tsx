import React from 'react';
import { RefreshCw, WifiOff } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton } from '@/components/auth/AuthInput';

export default function Offline() {
  return (
    <AuthShell
      pageTitle="Offline"
      formTitle="You are offline"
      formSubtitle="Check your internet connection, then try again."
      icon={WifiOff}
      art="status"
    >
      <AuthButton type="button" icon={RefreshCw} onClick={() => window.location.reload()}>
        Try again
      </AuthButton>
    </AuthShell>
  );
}
