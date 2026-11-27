import React from 'react';
import { Download, Globe } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton } from '@/components/auth/AuthInput';

export default function BrowserUnsupported() {
  return (
    <AuthShell
      pageTitle="Update your browser"
      formTitle="Please update your browser"
      formSubtitle="This browser is too old to run OralCares. Use a recent version of Chrome, Edge, Firefox or Safari."
      icon={Globe}
      art="status"
    >
      <AuthButton href="https://www.google.com/chrome/" target="_blank" icon={Download}>
        Download Chrome
      </AuthButton>
    </AuthShell>
  );
}
