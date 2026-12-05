/** Why a contact is not messaged, in words. A reason somebody typed is shown as written. */
const REASON_LABEL: Record<string, string> = {
  opted_out: 'Asked to stop',
  manual: 'Stopped by your team',
  manual_suppression: 'Stopped by your team',
  manual_unsuppress: 'Allowed again by your team',
  customer_request: 'Asked to stop',
  lead_won: 'Became a customer',
  invalid_number: 'Number does not work',
  whatsapp_blocked: 'Blocked on WhatsApp',
};

export function suppressionReason(reason: string): string {
  if (REASON_LABEL[reason]) {
    return REASON_LABEL[reason];
  }

  const words = reason.replace(/_/g, ' ');

  return words.charAt(0).toUpperCase() + words.slice(1);
}
