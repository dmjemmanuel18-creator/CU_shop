/**
 * Strips letters and email characters from phone / WhatsApp inputs.
 * If browser autofill dumps an email address (contains "@"), it is rejected outright.
 */
export function sanitizePhoneInput(raw: string): string {
  if (raw.includes('@')) {
    return '';
  }

  const cleaned = raw.replace(/[^0-9+\s-]/g, '');
  const hasLeadingPlus = cleaned.trimStart().startsWith('+');
  const withoutExtraPluses = cleaned.replace(/\+/g, '');

  return (hasLeadingPlus ? `+${withoutExtraPluses}` : withoutExtraPluses).slice(0, 24);
}

export const PHONE_INPUT_PROPS = {
  type: 'tel' as const,
  inputMode: 'tel' as const,
  autoComplete: 'tel',
  pattern: '^\\+?[0-9\\s-]{7,20}$',
  title: 'Enter a phone number using digits only (optional leading +).',
};
