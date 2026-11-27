import React, { useState, useEffect } from 'react';
import { router } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { AuthShell } from '@/components/auth/AuthShell';
import { AuthButton, AuthLink } from '@/components/auth/AuthInput';

export default function SessionTimeout({ countdownSeconds = 60 }: { countdownSeconds?: number }) {
  const [seconds, setSeconds] = useState(countdownSeconds);

  useEffect(() => {
    if (seconds <= 0) {
      window.location.href = '/company/login?expired=1';

      return;
    }

    const timer = setInterval(() => setSeconds(s => s - 1), 1000);

    return () => clearInterval(timer);
  }, [seconds]);

  return (
    <AuthShell
      pageTitle="Still there?"
      formTitle="Are you still there?"
      formSubtitle={`Nothing has happened for a while. You will be signed out in ${seconds} seconds.`}
      art="status"
      code={String(Math.max(seconds, 0))}
      codeSuffix="s"
      progress={countdownSeconds > 0 ? seconds / countdownSeconds : 0}
    >
      {/* Opening any page renews the session, so staying signed in is just going back to work. */}
      <AuthButton type="button" onClick={() => router.visit('/company/dashboard')}>
        Stay signed in
      </AuthButton>

      <AuthLink icon={LogOut} onClick={() => router.post('/company/logout')}>
        Sign out now
      </AuthLink>
    </AuthShell>
  );
}
