import Icon from './Icon';

export type SocialContactChannel = 'whatsapp' | 'telegram' | 'snapchat' | 'instagram' | 'tiktok';

export interface SellerContactLink {
  key: SocialContactChannel | string;
  label: string;
  url: string;
}

interface SellerContactLinksProps {
  contacts: SellerContactLink[];
  heading?: string;
  compact?: boolean;
  className?: string;
}

export default function SellerContactLinks({
  contacts,
  heading,
  compact = false,
  className = '',
}: SellerContactLinksProps) {
  const valid = contacts.filter((c) => Boolean(c.url));
  if (valid.length === 0) return null;

  return (
    <div className={`seller-contact-links${compact ? ' is-compact' : ''}${className ? ` ${className}` : ''}`}>
      {heading && <span className="seller-contact-links-heading">{heading}</span>}
      <div className="seller-contact-links-row" role="group" aria-label={heading || 'Contact seller options'}>
        {valid.map((contact) => (
          <a
            key={contact.key}
            href={contact.url}
            target="_blank"
            rel="noopener noreferrer"
            className={`seller-contact-pill is-${contact.key}`}
          >
            <Icon name="message" size={14} />
            <span>{contact.label}</span>
          </a>
        ))}
      </div>
    </div>
  );
}
