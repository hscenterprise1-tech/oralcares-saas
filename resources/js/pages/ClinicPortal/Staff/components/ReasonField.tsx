import { Field, Textarea } from '@/clinic/ui/controls';

/** The same limits as the server (`AccessReason`). */
export const REASON_MIN = 5;
export const REASON_MAX = 300;

/** Whether a reason is long enough to send; an optional empty one is fine. */
export const reasonOk = (value: string, required: boolean) => {
  const text = value.trim();

  return text === '' ? !required : text.length >= REASON_MIN;
};

/**
 * One reason box for every access change: required when someone's access is
 * switched off, optional for the routine ones. It is kept in the security
 * activity trail as typed, so the hint says what must never go in it.
 */
export function ReasonField({
  id,
  value,
  onChange,
  required,
  error,
}: {
  id: string;
  value: string;
  onChange: (value: string) => void;
  required: boolean;
  error?: string | null;
}) {
  return (
    <Field
      label={required ? 'Reason' : 'Reason (optional)'}
      htmlFor={id}
      required={required}
      error={error}
      hint="Saved in the security activity. Never type a password or a link here."
      className="mt-3"
    >
      <Textarea id={id} value={value} rows={2} maxLength={REASON_MAX} invalid={Boolean(error)} onChange={(event) => onChange(event.target.value)} />
    </Field>
  );
}
