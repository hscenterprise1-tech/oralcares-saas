import { useForm, usePage } from '@inertiajs/react';
import { LogIn, MailQuestion, UserPlus } from 'lucide-react';
import { AuthButton, AuthField, AuthInput } from '../components/AuthControls';
import { AuthNotice } from '../components/AuthNotice';
import { AuthStatus } from '../components/AuthStatus';
import { ClinicPreAuthShell } from '../components/ClinicPreAuthShell';
import { PasswordInput } from '../components/PasswordInput';

/*
 * Invitee-facing password setup — same pre-auth shell as ClinicLogin and
 * SetupPassword, because this is the same pre-auth visual context, not the
 * CRM shell an already-signed-in admin sees.
 */

interface AcceptInvitationProps {
  /**
   * valid: new login, set a password. existing: the email already has a login;
   * confirm with its password to add this clinic. The rest explain why the
   * link can't be used as it stands.
   */
  status: 'valid' | 'existing' | 'invalid' | 'already_member' | 'wrong_account' | 'account_conflict';
  employeeName?: string;
  email?: string;
  roleName?: string | null;
  clinicName?: string;
  clinicLogo?: string | null;
}

interface FlashPageProps {
  flash?: { error?: string | null };
  [key: string]: unknown;
}

/** Why an invitation link can't be used as it stands. */
const NOTICES = {
  invalid: {
    title: "This invitation link doesn't work anymore",
    body: 'It may have expired, already been used, or been replaced by a newer one. Ask the clinic admin who invited you to send a fresh link.',
  },
  already_member: {
    title: 'This account is already a member of this clinic',
    body: 'There is nothing to accept. Sign in as usual to open the clinic.',
  },
  wrong_account: {
    title: 'This invitation is for a different account',
    body: 'You are signed in as someone else. Sign out, then open the invitation link again.',
  },
  account_conflict: {
    title: "This email can't join a clinic",
    body: 'It belongs to an OralCares staff account. Ask the clinic admin to invite a different email.',
  },
} as const;

/** Mirrors the server's `Password::defaults()` — see SetupPassword. */
const PASSWORD_HINT = 'At least 8 characters.';

export default function AcceptInvitation({
  status,
  employeeName,
  email,
  roleName,
  clinicName,
  clinicLogo,
}: AcceptInvitationProps) {
  const { props } = usePage<FlashPageProps>();
  const seatLimitError = props.flash?.error;

  const { data, setData, post, processing, errors, reset } = useForm({
    password: '',
    password_confirmation: '',
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    post(window.location.pathname + window.location.search, {
      onError: () => reset('password', 'password_confirmation'),
    });
  };

  const notice = NOTICES[status as keyof typeof NOTICES];

  if (notice) {
    return (
      <ClinicPreAuthShell title="Invitation link" headline="Your clinic invitation">
        <AuthStatus icon={MailQuestion} title={notice.title}>
          {notice.body}
        </AuthStatus>
      </ClinicPreAuthShell>
    );
  }

  const invitedAs = roleName ? `${employeeName} · ${roleName}` : employeeName;

  if (status === 'existing') {
    return (
      <ClinicPreAuthShell
        title={`Join ${clinicName ?? 'your clinic'}`}
        clinicName={clinicName}
        clinicLogo={clinicLogo}
        heading="You're invited to join the team"
        subheading={
          <>
            You already have an OralCares account. Enter its password to add this clinic to it as{' '}
            <span className="font-semibold text-clinic-ink">{invitedAs}</span>.
          </>
        }
      >
        <form onSubmit={submit} noValidate className="space-y-5">
          {seatLimitError && <AuthNotice tone="error">{seatLimitError}</AuthNotice>}

          {email && (
            <AuthField label="Your sign-in email">
              <AuthInput
                type="email"
                name="email"
                value={email}
                autoComplete="username"
                readOnly
                className="bg-clinic-inset"
              />
            </AuthField>
          )}

          <AuthField
            label="Your current password"
            hint={errors.password ? undefined : 'Your password stays as it is.'}
            error={errors.password}
          >
            <PasswordInput
              name="password"
              value={data.password}
              autoComplete="current-password"
              onChange={(e) => setData('password', e.target.value)}
              readOnly={processing}
              invalid={!!errors.password}
              autoFocus
            />
          </AuthField>

          <AuthButton type="submit" tone="primary" size="lg" icon={LogIn} loading={processing} className="w-full">
            Confirm &amp; join
          </AuthButton>
        </form>
      </ClinicPreAuthShell>
    );
  }

  return (
    <ClinicPreAuthShell
      title={`Join ${clinicName ?? 'your clinic'}`}
      clinicName={clinicName}
      clinicLogo={clinicLogo}
      heading="You're invited to join the team"
      subheading={
        <>
          Set a password to finish creating your account as{' '}
          <span className="font-semibold text-clinic-ink">{invitedAs}</span>.
        </>
      }
    >
      <form onSubmit={submit} noValidate className="space-y-5">
        {seatLimitError && <AuthNotice tone="error">{seatLimitError}</AuthNotice>}

        {/*
         * The invited email, read-only — it is the sign-in the new password
         * belongs to, and what a password manager saves it against.
         */}
        {email && (
          <AuthField label="Your sign-in email">
            <AuthInput
              type="email"
              name="email"
              value={email}
              autoComplete="username"
              readOnly
              className="bg-clinic-inset"
            />
          </AuthField>
        )}

        <AuthField label="Password" hint={errors.password ? undefined : PASSWORD_HINT} error={errors.password}>
          <PasswordInput
            name="password"
            value={data.password}
            autoComplete="new-password"
            onChange={(e) => setData('password', e.target.value)}
            readOnly={processing}
            invalid={!!errors.password}
            autoFocus
          />
        </AuthField>

        <AuthField label="Confirm password" error={errors.password_confirmation}>
          <PasswordInput
            name="password_confirmation"
            value={data.password_confirmation}
            autoComplete="new-password"
            onChange={(e) => setData('password_confirmation', e.target.value)}
            readOnly={processing}
            invalid={!!errors.password_confirmation}
          />
        </AuthField>

        <AuthButton type="submit" tone="primary" size="lg" icon={UserPlus} loading={processing} className="w-full">
          Set password &amp; join
        </AuthButton>
      </form>
    </ClinicPreAuthShell>
  );
}
