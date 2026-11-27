import React from 'react';
import { Clock } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton } from '@/components/auth/AuthInput';

export default function SessionExpired() {
  return (
    <AuthShell
      pageTitle="Signed out"
      formTitle="You have been signed out"
      formSubtitle="Your session ended after a period with no activity. Sign in again to carry on."
      icon={Clock}
      art="status"
    >
      <AuthButton href="/company/login">Sign in</AuthButton>
    </AuthShell>
  );
}
