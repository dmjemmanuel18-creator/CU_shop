import { useEffect, useState } from 'react';
import QRCode from 'qrcode';
import Icon from './Icon';

interface ShareQrOption {
  label: string;
  url: string;
  subtitle?: string;
}

interface ShareQrCardProps {
  title: string;
  eyebrow?: string;
  description?: string;
  url?: string;
  options?: ShareQrOption[];
  fileSlug?: string;
  compact?: boolean;
  meta?: string;
  badge?: { label: string; tone?: 'live' | 'draft' };
  qrSize?: number;
}

function toAbsoluteUrl(raw: string): string {
  if (!raw) return '';
  if (/^https?:\/\//i.test(raw)) return raw;
  if (typeof window !== 'undefined') {
    return `${window.location.origin}${raw.startsWith('/') ? '' : '/'}${raw}`;
  }
  return raw;
}

export default function ShareQrCard({
  title,
  eyebrow = 'SHARE & PROMOTE',
  description = 'Download a printable QR card for WhatsApp statuses, hostel doors, or fliers.',
  url,
  options,
  fileSlug = 'campus-store-qr',
  compact = false,
  meta,
  badge,
  qrSize = 144,
}: ShareQrCardProps) {
  const [selectedIndex, setSelectedIndex] = useState(0);
  const [qrDataUrl, setQrDataUrl] = useState<string>('');
  const [copied, setCopied] = useState(false);
  const [downloading, setDownloading] = useState(false);

  const safeIndex = options && options.length > 0 ? Math.min(selectedIndex, options.length - 1) : 0;
  const activeOption = options && options.length > 0
    ? options[safeIndex]
    : (url ? { label: title, url } : null);
  const resolvedUrl = activeOption ? toAbsoluteUrl(activeOption.url) : '';
  const downloadSlug = (fileSlug || 'campus-store-qr')
    .toLowerCase()
    .replace(/[^a-z0-9-]+/g, '-')
    .replace(/^-+|-+$/g, '') || 'campus-store-qr';

  useEffect(() => {
    let active = true;
    if (!resolvedUrl) {
      setQrDataUrl('');
      return;
    }

    void QRCode.toDataURL(resolvedUrl, {
      width: 320,
      margin: 2,
      color: {
        dark: '#102b25',
        light: '#ffffff',
      },
    }).then((dataUrl) => {
      if (active) setQrDataUrl(dataUrl);
    }).catch(() => {
      if (active) setQrDataUrl('');
    });

    return () => {
      active = false;
    };
  }, [resolvedUrl]);

  if (!activeOption || !resolvedUrl) {
    return null;
  }

  async function copyLink() {
    try {
      await navigator.clipboard.writeText(resolvedUrl);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2200);
    } catch {
      setCopied(false);
    }
  }

  async function downloadPoster() {
    if (!qrDataUrl || downloading) return;
    setDownloading(true);
    try {
      const canvas = document.createElement('canvas');
      const width = 640;
      const height = 820;
      canvas.width = width;
      canvas.height = height;
      const ctx = canvas.getContext('2d');
      if (!ctx) return;

      // Background
      ctx.fillStyle = '#f5f7f3';
      ctx.fillRect(0, 0, width, height);

      // Header band
      ctx.fillStyle = '#102b25';
      ctx.fillRect(0, 0, width, 150);

      ctx.fillStyle = '#a7f3d0';
      ctx.font = '700 18px system-ui, -apple-system, sans-serif';
      ctx.textAlign = 'center';
      ctx.fillText('CAMPUS STORE · COVENANT UNIVERSITY', width / 2, 54);

      ctx.fillStyle = '#ffffff';
      ctx.font = '800 32px system-ui, -apple-system, sans-serif';
      const activeLabel = activeOption?.label ?? title;
      const displayName = activeLabel.length > 28
        ? `${activeLabel.slice(0, 27)}…`
        : activeLabel;
      ctx.fillText(displayName, width / 2, 108);

      // White QR card
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(100, 195, 440, 440);
      ctx.strokeStyle = '#d1dfd7';
      ctx.lineWidth = 3;
      ctx.strokeRect(100, 195, 440, 440);

      const img = new Image();
      await new Promise<void>((resolve, reject) => {
        img.onload = () => resolve();
        img.onerror = () => reject(new Error('QR image failed to load'));
        img.src = qrDataUrl;
      });
      ctx.drawImage(img, 140, 235, 360, 360);

      // Footer copy
      ctx.fillStyle = '#102b25';
      ctx.font = '700 22px system-ui, -apple-system, sans-serif';
      ctx.fillText('Scan to view & order on Campus Store', width / 2, 695);

      ctx.fillStyle = '#4b5f57';
      ctx.font = '500 17px ui-monospace, SFMono-Regular, Menlo, monospace';
      const shortUrl = resolvedUrl.replace(/^https?:\/\//i, '');
      ctx.fillText(shortUrl.length > 48 ? `${shortUrl.slice(0, 47)}…` : shortUrl, width / 2, 740);

      const link = document.createElement('a');
      link.download = `${downloadSlug}-qr.png`;
      link.href = canvas.toDataURL('image/png');
      link.click();
    } finally {
      setDownloading(false);
    }
  }

  return (
    <div className={`share-qr-card${compact ? ' share-qr-card--compact' : ''}`}>
      <div className="share-qr-preview">
        {qrDataUrl ? (
          <img src={qrDataUrl} alt={`QR code for ${activeOption.label}`} width={qrSize} height={qrSize} />
        ) : (
          <div className="share-qr-skeleton" aria-hidden="true" />
        )}
      </div>
      <div className="share-qr-body">
        <div className="share-qr-heading-row">
          <span className="admin-eyebrow">{eyebrow}</span>
          {badge && (
            <span className={`admin-tag ${badge.tone === 'draft' ? 'admin-tag--draft' : 'admin-tag--live'}`}>
              {badge.label}
            </span>
          )}
        </div>
        <h3>{title}</h3>
        {meta && <p className="share-qr-meta">{meta}</p>}
        {description && <p>{description}</p>}
        {options && options.length > 1 && (
          <label className="admin-field share-qr-select-wrap">
            Choose listing
            <select
              value={safeIndex}
              onChange={(e) => setSelectedIndex(Number(e.target.value))}
            >
              {options.map((opt, idx) => (
                <option key={`${opt.url}-${idx}`} value={idx}>{opt.label}</option>
              ))}
            </select>
          </label>
        )}
        <div className="share-qr-url" title={resolvedUrl}>{resolvedUrl}</div>
        <div className="share-qr-actions">
          <button type="button" className="admin-button admin-button--primary" onClick={() => void downloadPoster()} disabled={!qrDataUrl || downloading}>
            <Icon name="image" size={15} />
            <span>{downloading ? 'Preparing PNG…' : compact ? 'Download PNG' : 'Download QR poster'}</span>
          </button>
          <button type="button" className="admin-button admin-button--outline" onClick={() => void copyLink()}>
            <Icon name={copied ? 'check' : 'copy'} size={15} />
            <span>{copied ? 'Link copied' : 'Copy link'}</span>
          </button>
        </div>
      </div>
    </div>
  );
}
