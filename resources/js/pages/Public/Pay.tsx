import { Head, router } from '@inertiajs/react';
import { Check, CheckCircle2, Copy, Smartphone } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { useState } from 'react';
import { Button } from '@/clinic/ui/Button';
import { formatMoney } from '@/clinic/ui/visuals';

/** `PaymentRequestController::show`: the server is the contract. */
interface Props {
  clinic: { name: string; logo_url: string | null };
  bill: { number: string; owed: number };
  upi_id: string | null;
  upi_link: string | null;
  confirm_url: string | null;
  told: boolean;
}

const CARD = 'rounded-3xl border border-[#D6E7EC] bg-white p-5 shadow-[0_14px_28px_-22px_rgba(15,60,90,0.45)]';

/**
 * Where a patient pays one bill by UPI. It takes no money: the clinic records
 * the payment when it arrives, and "I have paid" only tells the clinic to check.
 */
export default function Pay({ clinic, bill, upi_id: upiId, upi_link: upiLink, confirm_url: confirmUrl, told }: Props) {
  const [copied, setCopied] = useState(false);
  const [sending, setSending] = useState(false);
  const settled = bill.owed <= 0;

  const copy = async () => {
    if (!upiId) {
      return;
    }
    await navigator.clipboard?.writeText(upiId);
    setCopied(true);
    window.setTimeout(() => setCopied(false), 2500);
  };
  const tell = () => confirmUrl && router.post(confirmUrl, {}, { preserveScroll: true, onStart: () => setSending(true), onFinish: () => setSending(false) });

  return (
    <div className="min-h-screen bg-[#F4F8FB] px-3 py-4 sm:py-8">
      <Head title={`Pay ${clinic.name}`} />
      <main className="mx-auto w-full max-w-[460px] space-y-3">
        <header className="rounded-[26px] bg-[linear-gradient(115deg,#0F766E_0%,#0B84A5_55%,#3B82F6_100%)] px-5 py-5 text-white shadow-[0_20px_36px_-24px_rgba(8,110,150,0.85)]">
          <p className="text-[13px] font-semibold text-white/90">{clinic.name}</p>
          <h1 className="mt-1 text-[24px] font-bold leading-8">{settled ? 'This bill is paid' : 'Pay your bill'}</h1>
          <p className="mt-0.5 text-[13.5px] text-white/90">Bill {bill.number}</p>
        </header>

        {settled ? (
          <section className={CARD}>
            <p className="flex items-center gap-2 text-[16px] font-bold text-[#065F46]">
              <CheckCircle2 className="h-5 w-5" aria-hidden="true" /> Nothing is due on this bill
            </p>
            <p className="mt-1 text-[13.5px] text-cx-text-2">Thank you. You do not need to pay anything.</p>
          </section>
        ) : (
          <>
            <section className={CARD}>
              <p className="text-[13px] font-semibold text-cx-text-2">Amount to pay</p>
              <p className="mt-1 text-[40px] font-extrabold leading-none tabular-nums text-[#0F766E]">{formatMoney(bill.owed)}</p>
              {upiLink && (
                <a href={upiLink} className="mt-4 flex h-12 w-full items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-[#0F766E] to-[#0E7C93] text-[15px] font-bold text-white focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#0F766E]/30">
                  <Smartphone className="h-5 w-5" aria-hidden="true" /> Open my UPI app
                </a>
              )}
              <p className="mt-2 text-center text-[12.5px] text-cx-text-3">On a phone this opens GPay, PhonePe, Paytm or any UPI app with the amount filled in.</p>
            </section>

            <section className={CARD} aria-label="Pay with a QR code">
              <p className="text-[14px] font-bold text-cx-nav-ink">Or scan this with another phone</p>
              {upiLink && (
                <div className="mt-3 grid place-items-center rounded-2xl bg-[#F4F8FB] p-4">
                  <QRCodeSVG value={upiLink} size={190} title={`UPI QR code to pay ${formatMoney(bill.owed)}`} />
                </div>
              )}
              {upiId && (
                <div className="mt-3 flex items-center justify-between gap-3 rounded-2xl border border-[#D6E7EC] px-4 py-3">
                  <div className="min-w-0">
                    <p className="text-[12px] text-cx-text-3">UPI ID</p>
                    <p className="break-all text-[14px] font-semibold text-cx-nav-ink">{upiId}</p>
                  </div>
                  <button type="button" onClick={copy} className="inline-flex shrink-0 items-center gap-1.5 text-[12.5px] font-semibold text-[#0F766E]">
                    {copied ? <Check className="h-4 w-4" aria-hidden="true" /> : <Copy className="h-4 w-4" aria-hidden="true" />}
                    {copied ? 'Copied' : 'Copy'}
                  </button>
                </div>
              )}
            </section>

            <section className={CARD}>
              {told ? (
                <p className="flex items-start gap-2 text-[14px] font-semibold text-[#065F46]" role="status">
                  <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" /> The clinic has been told. They will check and confirm your payment.
                </p>
              ) : (
                <>
                  <p className="text-[14px] font-bold text-cx-nav-ink">Already paid?</p>
                  <p className="mt-0.5 text-[13px] text-cx-text-2">Tap below and the clinic will check their account and mark this bill paid.</p>
                  <Button className="mt-3 w-full justify-center" onClick={tell} loading={sending}>I have paid</Button>
                </>
              )}
            </section>
          </>
        )}
      </main>
    </div>
  );
}
