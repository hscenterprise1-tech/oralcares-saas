import { QRCodeSVG } from 'qrcode.react';
import { clinicDisplayName, useClinic } from '../context';
import { ChoiceChips } from '../ui/ChoiceChips';
import { Field, Input } from '../ui/controls';
import { formatMoney } from '../ui/visuals';

/** A payment as it is typed: the amount stays text until it is sent. */
export interface PaymentValue {
  method: string;
  amount: string;
  reference: string;
}

export type PaymentMethodOption = { value: string; label: string };

/** A fresh payment: the first method the clinic accepts, the whole amount due. */
export function paymentFor(methods: PaymentMethodOption[], due: number | null): PaymentValue {
  return { method: methods[0]?.value ?? '', amount: due !== null && due > 0 ? String(due) : '', reference: '' };
}

/** The body every payment endpoint takes. */
export function paymentPayloadOf(value: PaymentValue): { method: string; amount: number; reference: string | null } {
  return { method: value.method, amount: Number(value.amount), reference: value.reference.trim() || null };
}

/** What is wrong with it before it is sent, in words; null when it can go. */
export function paymentProblem(value: PaymentValue, due: number | null, currency = 'INR'): string | null {
  const amount = Number(value.amount);
  if (value.method === '') {
    return 'Choose how the patient is paying.';
  }
  if (!(amount > 0)) {
    return 'Enter the amount received.';
  }
  if (due !== null && amount > due) {
    return `The amount is more than the ${formatMoney(due, currency)} due.`;
  }

  return null;
}

/** The address every UPI app understands: who is paid and how much. */
export function upiLink(upiId: string, payee: string, amount: number): string {
  return `upi://pay?pa=${encodeURIComponent(upiId).replace('%40', '@')}&pn=${encodeURIComponent(payee)}&am=${amount.toFixed(2)}&cu=INR`;
}

/**
 * The clinic's own UPI QR with the amount filled in. It takes no money and
 * hears nothing back: the desk records the payment once it arrives.
 */
function UpiQr({ amount, label }: { amount: number; label: string }) {
  const clinic = useClinic();

  if (!clinic?.upi_id) {
    return <p className="text-[12px] text-clinic-secondary">To show a QR code here, add the clinic’s UPI ID in Settings, under Billing and tax.</p>;
  }

  const payee = clinicDisplayName(clinic);
  const share = `${payee}: please pay ${label} by UPI to ${clinic.upi_id}`;

  return (
    <div className="flex flex-wrap items-center gap-4 rounded-2xl border border-[#D6E7EC] bg-[#F4FBFB] p-3">
      <div className="rounded-xl bg-white p-2 shadow-sm">
        <QRCodeSVG value={upiLink(clinic.upi_id, payee, amount)} size={128} title={`UPI QR code for ${label}`} />
      </div>
      <div className="min-w-0 flex-1 text-[12.5px] text-clinic-secondary">
        <p className="text-[14px] font-bold text-clinic-ink">Scan to pay {label}</p>
        <p className="break-all">Any UPI app · {clinic.upi_id}</p>
        <p className="mt-1">Record the payment after it shows on your phone.</p>
        <a href={`https://wa.me/?text=${encodeURIComponent(share)}`} target="_blank" rel="noopener noreferrer" className="mt-1.5 inline-block font-semibold text-[#0F766E] underline">
          Send these details on WhatsApp
        </a>
      </div>
    </div>
  );
}

/**
 * The one way a payment is entered — at the desk, at checkout, on a bill in
 * Patient 360, at check-in. The methods are the clinic's accepted ones (from
 * the server); the amount due is the server's. A part payment says what will
 * stay outstanding. The server checks all of it again.
 */
export function PaymentForm({
  value,
  onChange,
  methods,
  due,
  currency = 'INR',
  idPrefix,
  error,
  methodLabel = 'Paid by',
}: {
  value: PaymentValue;
  onChange: (patch: Partial<PaymentValue>) => void;
  methods: PaymentMethodOption[];
  /** What is owed; null when there is no ceiling to show. */
  due: number | null;
  currency?: string;
  idPrefix: string;
  error?: string | null;
  methodLabel?: string;
}) {
  const amount = Number(value.amount);
  const money = (n: number) => formatMoney(n, currency);

  return (
    <div className="space-y-3">
      <div>
        <p id={`${idPrefix}-method-label`} className="mb-1.5 text-[12px] font-semibold text-clinic-ink">
          {methodLabel}
        </p>
        <ChoiceChips label={methodLabel} id={`${idPrefix}-method`} options={methods} value={value.method} onChange={(method) => onChange({ method })} />
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Amount received" htmlFor={`${idPrefix}-amount`} hint={due !== null ? `Due ${money(due)}` : undefined}>
          <Input
            id={`${idPrefix}-amount`}
            inputMode="decimal"
            value={value.amount}
            onChange={(event) => onChange({ amount: event.target.value.replace(/[^0-9.]/g, '') })}
            invalid={!!error}
            aria-describedby={error ? `${idPrefix}-error` : undefined}
          />
        </Field>
        {value.method !== '' && value.method !== 'cash' && (
          <Field label="Reference" htmlFor={`${idPrefix}-reference`} hint="UPI or card reference (optional)">
            <Input id={`${idPrefix}-reference`} value={value.reference} maxLength={100} onChange={(event) => onChange({ reference: event.target.value })} autoComplete="off" />
          </Field>
        )}
      </div>
      {value.method === 'upi' && amount > 0 && <UpiQr amount={amount} label={money(amount)} />}
      {due !== null && amount > 0 && amount < due && <p className="text-[12px] text-clinic-secondary">{money(due - amount)} will stay outstanding on the bill.</p>}
      {error && (
        <p id={`${idPrefix}-error`} role="alert" className="text-[12px] font-medium text-clinic-danger">
          {error}
        </p>
      )}
    </div>
  );
}
