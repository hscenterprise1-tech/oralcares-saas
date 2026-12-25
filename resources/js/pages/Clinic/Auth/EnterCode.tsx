import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { AuthButton, AuthField, AuthInput } from '../components/AuthControls';
import { AuthNotice } from '../components/AuthNotice';
import { ClinicPreAuthShell } from '../components/ClinicPreAuthShell';

/*
 * The 6-digit code from "Forgot your password?". A right code opens the
 * page that sets a new password.
 */

const LINK = 'rounded font-semibold text-[#0F766E] hover:text-[#063F3B] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E]/40';

export default function EnterCode({
    sentTo,
    whatsApp,
    clinicName,
    clinicLogo,
}: {
    sentTo: string;
    whatsApp: boolean;
    clinicName?: string | null;
    clinicLogo?: string | null;
}) {
    const { flash } = usePage<{ flash?: { success?: string | null }; [key: string]: unknown }>().props;
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(window.location.pathname + window.location.search, { preserveScroll: true });
    };

    return (
        <ClinicPreAuthShell
            title="Enter the code"
            clinicName={clinicName}
            clinicLogo={clinicLogo}
            heading="Enter the code"
            subheading={
                <>
                    Check your {whatsApp ? 'email and WhatsApp' : 'email'}. You asked for <span className="font-semibold text-[#1D1D1F]">{sentTo}</span>.
                </>
            }
        >
            <form onSubmit={submit} noValidate className="space-y-5">
                {flash?.success && <AuthNotice tone="success">{flash.success}</AuthNotice>}

                <AuthField label="6-digit code" error={errors.code}>
                    <AuthInput
                        type="text"
                        name="code"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={6}
                        value={data.code}
                        onChange={(e) => setData('code', e.target.value.replace(/\D/g, ''))}
                        readOnly={processing}
                        invalid={!!errors.code}
                        className="text-center text-[24px] font-semibold tracking-[0.5em]"
                        autoFocus
                    />
                </AuthField>

                <AuthButton type="submit" tone="primary" size="lg" icon={ShieldCheck} loading={processing} disabled={data.code.length !== 6} className="w-full">
                    Verify code
                </AuthButton>

                <div className="flex flex-wrap items-center justify-between gap-2 text-[14px]">
                    <button type="button" className={LINK} onClick={() => router.post(route('clinic.password.resend') + window.location.search, {}, { preserveScroll: true })}>
                        Send a new code
                    </button>
                    <Link href={route('clinic.password.request') + window.location.search} className={LINK}>
                        Change email or mobile
                    </Link>
                </div>
            </form>
        </ClinicPreAuthShell>
    );
}
