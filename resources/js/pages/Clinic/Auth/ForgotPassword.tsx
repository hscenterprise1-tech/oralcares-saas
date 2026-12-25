import { Link, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { AuthButton, AuthField, AuthInput } from '../components/AuthControls';
import { ClinicPreAuthShell } from '../components/ClinicPreAuthShell';

/*
 * "Forgot your password?" — asks for an email or a mobile number and sends a
 * 6-digit code to both. The answer is the same whether or not an account
 * exists (`ClinicPasswordResetController`).
 */

export default function ForgotPassword({
    clinicName,
    clinicLogo,
    whatsApp = false,
}: {
    clinicName?: string | null;
    clinicLogo?: string | null;
    whatsApp?: boolean;
}) {
    const { data, setData, post, processing, errors } = useForm({ identifier: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(window.location.pathname + window.location.search, { preserveScroll: true });
    };

    return (
        <ClinicPreAuthShell
            title="Forgot your password"
            clinicName={clinicName}
            clinicLogo={clinicLogo}
            heading="Forgot your password?"
            subheading={`We'll send a 6-digit code to your ${whatsApp ? 'email and WhatsApp' : 'email'}.`}
        >
            <form onSubmit={submit} noValidate className="space-y-5">
                <AuthField label="Email or mobile number" error={errors.identifier}>
                    <AuthInput
                        type="text"
                        name="identifier"
                        value={data.identifier}
                        autoComplete="username"
                        autoCapitalize="none"
                        autoCorrect="off"
                        spellCheck={false}
                        onChange={(e) => setData('identifier', e.target.value)}
                        readOnly={processing}
                        placeholder="name@clinic.com or 98765 43210"
                        invalid={!!errors.identifier}
                        autoFocus
                    />
                </AuthField>

                <AuthButton type="submit" tone="primary" size="lg" icon={Send} loading={processing} className="w-full">
                    Send code
                </AuthButton>

                <p className="text-center text-[14px] text-[#515154]">
                    Remembered it?{' '}
                    <Link
                        href={route('clinic.login') + window.location.search}
                        className="rounded font-semibold text-[#0F766E] hover:text-[#063F3B] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E]/40"
                    >
                        Back to sign in
                    </Link>
                </p>
            </form>
        </ClinicPreAuthShell>
    );
}
