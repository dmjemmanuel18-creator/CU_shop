import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import Icon from './Icon';
import type { PromoTrialBannerOffer } from '../types';

type PromoTrialBannersProp = {
  openOffer: PromoTrialBannerOffer | null;
  promoCodeOffer: PromoTrialBannerOffer | null;
} | undefined;

// Module-level session memory so Inertia SPA navigations treat subsequent pages in the
// same browser session as "already shown once", while React StrictMode double-mounts on
// the very first page visit keep the popup open.
let initialVisitSignature: string | null = null;
let initialVisitPathname: string | null = null;

function buildOfferSignature(banners: PromoTrialBannersProp): string {
  const open = banners?.openOffer;
  const code = banners?.promoCodeOffer;
  return `${open?.id ?? 0}:${open?.claimDeadlineAt ?? ''}:${open?.endsAt ?? ''}|${code?.id ?? 0}:${code?.claimDeadlineAt ?? ''}:${code?.endsAt ?? ''}`;
}

export function usePromoTrialBanner(
  banners: PromoTrialBannersProp,
  disabled = false,
) {
  const openOffer = disabled ? null : (banners?.openOffer ?? null);
  const promoCodeOffer = disabled ? null : (banners?.promoCodeOffer ?? null);
  const hasAnyOffer = Boolean(openOffer || promoCodeOffer);
  const signature = useMemo(() => buildOfferSignature(banners), [banners]);
  const storageKey = `cs_promo_trial_session_v1:${signature}`;

  const [isBannerOpen, setIsBannerOpen] = useState(false);

  useEffect(() => {
    if (!hasAnyOffer || typeof window === 'undefined') {
      setIsBannerOpen(false);
      return;
    }

    const currentPath = window.location.pathname;
    try {
      const stored = window.sessionStorage.getItem(storageKey);

      if (stored === null) {
        window.sessionStorage.setItem(storageKey, 'seen');
        initialVisitSignature = signature;
        initialVisitPathname = currentPath;
        setIsBannerOpen(true);
        return;
      }

      if (
        stored === 'seen'
        && initialVisitSignature === signature
        && initialVisitPathname === currentPath
      ) {
        setIsBannerOpen(true);
        return;
      }

      setIsBannerOpen(false);
    } catch {
      setIsBannerOpen(false);
    }
  }, [hasAnyOffer, signature, storageKey]);

  const closeBanner = useCallback(() => {
    setIsBannerOpen(false);
    initialVisitSignature = null;
    initialVisitPathname = null;
    try {
      window.sessionStorage.setItem(storageKey, 'closed');
    } catch {
      // Ignore storage errors
    }
  }, [storageKey]);

  const openBanner = useCallback(() => {
    if (!hasAnyOffer) return;
    setIsBannerOpen(true);
  }, [hasAnyOffer]);

  return {
    openOffer,
    promoCodeOffer,
    hasAnyOffer,
    offerCount: (openOffer ? 1 : 0) + (promoCodeOffer ? 1 : 0),
    isBannerOpen: hasAnyOffer && isBannerOpen,
    showHeaderTag: hasAnyOffer && !isBannerOpen,
    openBanner,
    closeBanner,
  };
}

function formatEndDate(iso: string | null): string {
  if (!iso) return 'Limited time only';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return 'Limited time only';
  return d.toLocaleString('en-NG', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  });
}

function computeCountdown(iso: string | null, nowMs: number): string | null {
  if (!iso) return null;
  const target = new Date(iso).getTime();
  if (Number.isNaN(target)) return null;
  const diff = target - nowMs;
  if (diff <= 0) return 'Ending soon';

  const totalMinutes = Math.floor(diff / 60000);
  const days = Math.floor(totalMinutes / (60 * 24));
  const hours = Math.floor((totalMinutes % (60 * 24)) / 60);
  const minutes = totalMinutes % 60;

  if (days > 0) return `${days}d ${hours}h left`;
  if (hours > 0) return `${hours}h ${minutes}m left`;
  return `${Math.max(1, minutes)}m left`;
}

export function PromoOfferHeaderTag({
  onClick,
  offerCount = 1,
  variant = 'header',
}: {
  onClick: () => void;
  offerCount?: number;
  variant?: 'header' | 'drawer';
}) {
  return (
    <button
      type="button"
      className={variant === 'drawer' ? 'nav-promo-tag nav-promo-tag--drawer' : 'nav-promo-tag'}
      onClick={onClick}
      aria-label="Open available promo free trial offer"
    >
      <span className="nav-promo-dot" aria-hidden="true" />
      <Icon name="sparkles" size={13} />
      <span className="nav-promo-label-full">Promo offer available</span>
      <span className="nav-promo-label-short">Promo offer</span>
      {offerCount > 1 && <span className="nav-promo-count">{offerCount}</span>}
    </button>
  );
}

function ModalHeroArt() {
  return (
    <svg className="promo-modal-hero-art" viewBox="0 0 460 190" fill="none" aria-hidden="true">
      <defs>
        <radialGradient id="promoHeroGoldGlow" cx="50%" cy="15%" r="72%">
          <stop offset="0%" stopColor="#f3cf7a" stopOpacity="0.34" />
          <stop offset="55%" stopColor="#d6ee7d" stopOpacity="0.12" />
          <stop offset="100%" stopColor="#102b25" stopOpacity="0" />
        </radialGradient>
      </defs>
      <rect width="460" height="190" fill="url(#promoHeroGoldGlow)" />
      <g stroke="#e8c36a" strokeOpacity="0.2" strokeWidth="1">
        <circle cx="230" cy="72" r="54" />
        <circle cx="230" cy="72" r="88" strokeDasharray="4 6" />
        <circle cx="230" cy="72" r="126" strokeOpacity="0.11" />
      </g>
      <path d="M74 44l3 9 9 3-9 3-3 9-3-9-9-3 9-3 3-9Z" fill="#f3cf7a" fillOpacity="0.48" />
      <path d="M388 38l3.5 10.5L402 52l-10.5 3.5L388 66l-3.5-10.5L374 52l10.5-3.5L388 38Z" fill="#d6ee7d" fillOpacity="0.45" />
      <circle cx="96" cy="136" r="3" fill="#f3cf7a" fillOpacity="0.45" />
      <circle cx="366" cy="132" r="2.5" fill="#d6ee7d" fillOpacity="0.5" />
    </svg>
  );
}

function GoldTicketArt() {
  return (
    <svg className="promo-gold-ticket-art" viewBox="0 0 140 90" fill="none" aria-hidden="true">
      <g transform="translate(46 10) rotate(12)">
        <rect x="0" y="0" width="76" height="44" rx="8" fill="#f6d57a" fillOpacity="0.11" stroke="#f6d57a" strokeOpacity="0.42" strokeWidth="1.2" />
        <line x1="22" y1="4" x2="22" y2="40" stroke="#f6d57a" strokeOpacity="0.38" strokeWidth="1.1" strokeDasharray="3 3" />
        <circle cx="0" cy="22" r="4.5" fill="#21180b" />
        <circle cx="76" cy="22" r="4.5" fill="#21180b" />
        <rect x="30" y="14" width="34" height="4.5" rx="2" fill="#fde68a" fillOpacity="0.5" />
        <rect x="30" y="24" width="22" height="3.5" rx="1.8" fill="#fde68a" fillOpacity="0.28" />
      </g>
      <path d="M22 60l2.5 7 7 2.5-7 2.5-2.5 7-2.5-7-7-2.5 7-2.5 2.5-7Z" fill="#fde68a" fillOpacity="0.45" />
    </svg>
  );
}

export default function PromoTrialBanner({
  openOffer,
  promoCodeOffer,
  isAuthenticated,
  onClose,
}: {
  openOffer: PromoTrialBannerOffer | null;
  promoCodeOffer: PromoTrialBannerOffer | null;
  isAuthenticated: boolean;
  onClose: () => void;
}) {
  const [nowMs, setNowMs] = useState(() => Date.now());
  const [copiedCode, setCopiedCode] = useState(false);
  const [activeKind, setActiveKind] = useState<'open' | 'promo_code'>(() => (openOffer ? 'open' : 'promo_code'));

  useEffect(() => {
    if (activeKind === 'open' && !openOffer && promoCodeOffer) {
      setActiveKind('promo_code');
    } else if (activeKind === 'promo_code' && !promoCodeOffer && openOffer) {
      setActiveKind('open');
    }
  }, [activeKind, openOffer, promoCodeOffer]);

  useEffect(() => {
    const timer = window.setInterval(() => setNowMs(Date.now()), 30000);
    return () => window.clearInterval(timer);
  }, []);

  useEffect(() => {
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => {
      document.body.style.overflow = previousOverflow;
      window.removeEventListener('keydown', onKeyDown);
    };
  }, [onClose]);

  const activeOffer = activeKind === 'open'
    ? (openOffer ?? promoCodeOffer)
    : (promoCodeOffer ?? openOffer);

  if (!activeOffer) return null;

  const hasBoth = Boolean(openOffer && promoCodeOffer);
  const isPromoCode = activeOffer.kind === 'promo_code';

  const badgeText = activeOffer.modalBadge
    || (isPromoCode ? 'Promo-Code Free Trial' : 'Open Free Trial');
  const headlineText = activeOffer.modalHeadline
    || `${activeOffer.durationLabel} Free ${activeOffer.planLabel}`;
  const descriptionText = activeOffer.description
    || (isPromoCode
      ? `Apply this gold launch pass on the Seller Plans page to unlock ${activeOffer.planLabel} free for ${activeOffer.durationLabel}.`
      : `Claim ${activeOffer.durationLabel} of ${activeOffer.planLabel} at ₦0 upfront with zero promo code needed.`);
  const ctaText = !isAuthenticated
    ? 'Sign up to claim offer now'
    : (activeOffer.modalCtaLabel || (isPromoCode ? 'Redeem promo code' : 'Claim free trial'));
  const footerNote = activeOffer.modalFooterNote || 'No upfront charge · Cancel anytime from Manage Subscriptions';

  function copyCode(code: string) {
    if (typeof navigator !== 'undefined' && navigator.clipboard) {
      navigator.clipboard.writeText(code).catch(() => {});
    }
    setCopiedCode(true);
    window.setTimeout(() => setCopiedCode(false), 2200);
  }

  function resolveClaimHref(offer: PromoTrialBannerOffer): string {
    if (!isAuthenticated) {
      return '/register';
    }
    if (offer.code) {
      return `/redeem-code?code=${encodeURIComponent(offer.code)}`;
    }
    return '/redeem-code';
  }

  return (
    <div
      className="promo-modal-backdrop"
      role="dialog"
      aria-modal="true"
      aria-labelledby="promo-modal-title"
      onClick={(event) => {
        if (event.target === event.currentTarget) onClose();
      }}
    >
      <div className="promo-modal-card">
        <div className="promo-modal-hero">
          <ModalHeroArt />
          <button
            type="button"
            className="promo-modal-close"
            onClick={onClose}
            aria-label="Close promotion modal"
            title="Close (minimizes to header tag)"
          >
            <Icon name="close" size={16} />
          </button>

          <div className="promo-modal-hero-inner">
            <span className="promo-modal-badge">
              <Icon name="sparkles" size={12} />
              <span>{badgeText}</span>
            </span>

            <div className="promo-modal-emblem" aria-hidden="true">
              <Icon name={activeOffer.planKey === 'direct_plus' ? 'sparkles' : 'store'} size={24} />
            </div>

            {hasBoth && (
              <div className="promo-modal-switcher" role="tablist" aria-label="Available trial offers">
                <button
                  type="button"
                  role="tab"
                  aria-selected={activeKind === 'open'}
                  className={activeKind === 'open' ? 'is-active' : ''}
                  onClick={() => {
                    setCopiedCode(false);
                    setActiveKind('open');
                  }}
                >
                  Open Offer
                </button>
                <button
                  type="button"
                  role="tab"
                  aria-selected={activeKind === 'promo_code'}
                  className={activeKind === 'promo_code' ? 'is-active' : ''}
                  onClick={() => {
                    setCopiedCode(false);
                    setActiveKind('promo_code');
                  }}
                >
                  Promo Code
                </button>
              </div>
            )}
          </div>
        </div>

        <div className="promo-modal-body">
          <div className="promo-modal-meta-row">
            <span className="promo-modal-chip promo-modal-chip--plan">{activeOffer.planLabel}</span>
            {activeOffer.spotsLeft !== null && (
              <span className="promo-modal-chip promo-modal-chip--spots">
                {activeOffer.spotsLeft} spot{activeOffer.spotsLeft === 1 ? '' : 's'} left
              </span>
            )}
          </div>

          <h2 id="promo-modal-title" className="promo-modal-headline">
            {headlineText}
          </h2>

          <p className="promo-modal-desc">
            {descriptionText}
          </p>

          {/* Signature Gold Ticket */}
          <div className="promo-gold-ticket">
            <GoldTicketArt />
            <div className="promo-gold-ticket-inner">
              {isPromoCode && activeOffer.code ? (
                <>
                  <div className="promo-gold-ticket-top">
                    <span className="promo-gold-ticket-label">
                      <Icon name="wallet" size={12} /> GOLD PROMO PASS
                    </span>
                    <span className="promo-gold-ticket-plan">{activeOffer.planLabel}</span>
                  </div>
                  <div className="promo-gold-ticket-divider" aria-hidden="true" />
                  <div className="promo-gold-ticket-code-row">
                    <div className="promo-gold-ticket-code-wrap">
                      <small>ENTER CODE AT CHECKOUT</small>
                      <code>{activeOffer.code}</code>
                    </div>
                    <button
                      type="button"
                      className={`promo-gold-copy-btn${copiedCode ? ' is-copied' : ''}`}
                      onClick={() => copyCode(activeOffer.code!)}
                    >
                      <Icon name={copiedCode ? 'check' : 'copy'} size={13} />
                      <span>{copiedCode ? 'Copied!' : 'Copy code'}</span>
                    </button>
                  </div>
                </>
              ) : (
                <>
                  <div className="promo-gold-ticket-top">
                    <span className="promo-gold-ticket-label">
                      <Icon name="sparkles" size={12} /> GOLD OPEN PASS
                    </span>
                    <span className="promo-gold-ticket-plan">{activeOffer.planLabel}</span>
                  </div>
                  <div className="promo-gold-ticket-divider" aria-hidden="true" />
                  <div className="promo-gold-ticket-open-row">
                    <div>
                      <small>INSTANT ACTIVATION</small>
                      <strong>No promo code required</strong>
                    </div>
                    <span className="promo-gold-value-pill">₦0 upfront</span>
                  </div>
                </>
              )}
            </div>
          </div>

          {/* Claim Cutoff / End Date & Live Countdown */}
          <div className={`promo-modal-deadline${activeOffer.claimDeadlineAt ? ' promo-modal-deadline--split' : ''}`}>
            <div className="promo-modal-deadline-row">
              <div className="promo-modal-deadline-left">
                <span className="promo-modal-deadline-icon" aria-hidden="true">
                  <Icon name="clock" size={15} />
                </span>
                <div>
                  <small>
                    {activeOffer.claimDeadlineAt
                      ? 'Last date to claim'
                      : (activeOffer.endsAt ? (isPromoCode ? 'Promo code expires' : 'Offer ends') : 'Availability')}
                  </small>
                  <strong>{formatEndDate(activeOffer.claimDeadlineAt ?? activeOffer.endsAt)}</strong>
                </div>
              </div>
              {(activeOffer.claimDeadlineAt || activeOffer.endsAt) && (
                <span className="promo-modal-countdown">
                  {computeCountdown(activeOffer.claimDeadlineAt ?? activeOffer.endsAt, nowMs)}
                </span>
              )}
            </div>
            {activeOffer.claimDeadlineAt && activeOffer.endsAt && (
              <div className="promo-modal-deadline-sub">
                <span>Promo runs until <strong>{formatEndDate(activeOffer.endsAt)}</strong> - claim before the cutoff to keep it till then.</span>
              </div>
            )}
          </div>

          <Link
            href={resolveClaimHref(activeOffer)}
            className="promo-modal-cta"
            onClick={onClose}
          >
            <span>{ctaText}</span>
            <Icon name="arrow-right" size={16} />
          </Link>

          <p className="promo-modal-footnote">{footerNote}</p>

          <button type="button" className="promo-modal-later" onClick={onClose}>
            Maybe later
          </button>
        </div>
      </div>
    </div>
  );
}
