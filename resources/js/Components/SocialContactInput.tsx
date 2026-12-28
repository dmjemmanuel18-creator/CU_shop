import type { SocialContactChannel } from './SellerContactLinks';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../lib/phoneInput';

export const SOCIAL_CONTACT_OPTIONS: {
  key: SocialContactChannel;
  label: string;
  placeholder: string;
  inputType: 'tel' | 'text';
}[] = [
  { key: 'whatsapp', label: 'WhatsApp', placeholder: '+234 800 000 0000', inputType: 'tel' },
  { key: 'telegram', label: 'Telegram', placeholder: '@username', inputType: 'text' },
  { key: 'snapchat', label: 'Snapchat', placeholder: 'username', inputType: 'text' },
  { key: 'instagram', label: 'Instagram', placeholder: '@username', inputType: 'text' },
  { key: 'tiktok', label: 'TikTok', placeholder: '@username', inputType: 'text' },
];

export function formatSocialContactNote(channel: SocialContactChannel, handle: string): string | null {
  const trimmed = handle.trim();
  if (!trimmed) return null;
  const option = SOCIAL_CONTACT_OPTIONS.find((item) => item.key === channel);
  return `Preferred contact (${option?.label ?? channel}): ${trimmed}`;
}

interface SocialContactInputProps {
  idPrefix: string;
  channel: SocialContactChannel;
  value: string;
  label?: string;
  optional?: boolean;
  onChannelChange: (channel: SocialContactChannel) => void;
  onValueChange: (value: string) => void;
  error?: string;
}

export default function SocialContactInput({
  idPrefix,
  channel,
  value,
  label = 'Preferred social contact',
  optional = true,
  onChannelChange,
  onValueChange,
  error,
}: SocialContactInputProps) {
  const selected = SOCIAL_CONTACT_OPTIONS.find((item) => item.key === channel) ?? SOCIAL_CONTACT_OPTIONS[0];
  const isWhatsapp = selected.key === 'whatsapp';

  return (
    <div className="social-contact-picker">
      <label htmlFor={`${idPrefix}-handle`}>
        {label}{optional && <> <span>(optional)</span></>}
      </label>
      <div className="social-contact-picker-row">
        <select
          id={`${idPrefix}-channel`}
          aria-label="Choose contact method"
          value={channel}
          onChange={(event) => {
            const next = event.target.value as SocialContactChannel;
            onChannelChange(next);
            if (next === 'whatsapp') {
              onValueChange(sanitizePhoneInput(value));
            }
          }}
        >
          {SOCIAL_CONTACT_OPTIONS.map((option) => (
            <option key={option.key} value={option.key}>{option.label}</option>
          ))}
        </select>
        <input
          id={`${idPrefix}-handle`}
          name={isWhatsapp ? 'whatsapp_number' : `${selected.key}_handle`}
          {...(isWhatsapp ? PHONE_INPUT_PROPS : { type: 'text', autoComplete: 'off' })}
          value={value}
          onChange={(event) => onValueChange(isWhatsapp ? sanitizePhoneInput(event.target.value) : event.target.value)}
          placeholder={selected.placeholder}
          maxLength={isWhatsapp ? 24 : 80}
        />
      </div>
      {error && <small className="field-error" role="alert">{error}</small>}
    </div>
  );
}
