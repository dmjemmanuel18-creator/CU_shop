import { formatDateTime } from '../lib/format';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import Icon from './Icon';
import { useDialogFocus } from '../lib/useDialogFocus';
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
  return `${open?.id ?? 0}:${open?.discountPercentage ?? 100}:${open?.headerTagLabel ?? ''}:${open?.claimDeadlineAt ?? ''}:${open?.endsAt ?? ''}|${code?.id ?? 0}:${code?.discountPercentage ?? 100}:${code?.headerTagLabel ?? ''}:${code?.claimDeadlineAt ?? ''}:${code?.endsAt ?? ''}`;
}

function resolveDefaultHeaderTag(offer: PromoTrialBannerOffer | null): string {
  if (!offer) return 'Promo available';
  if (offer.headerTagLabel && offer.headerTagLabel.trim()) {
    return offer.headerTagLabel.trim();
  }
  const isFree = offer.isFreeTrial ?? ((offer.discountPercentage ?? 100) >= 100);
  return isFree ? 'Free trial available' : 'Promo available';
}

function resolveShortHeaderTag(label: string, isFree: boolean): string {
  if (label.length <= 16) return label;
  return isFree ? 'Free trial' : 'Promo offer';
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

  const primaryOffer = openOffer ?? promoCodeOffer;
  const primaryIsFreeTrial = primaryOffer ? (primaryOffer.isFreeTrial ?? ((primaryOffer.discountPercentage ?? 100) >= 100)) : false;
  const headerTagLabel = resolveDefaultHeaderTag(primaryOffer);
  const headerTagShortLabel = resolveShortHeaderTag(headerTagLabel, primaryIsFreeTrial);

  return {
    openOffer,
    promoCodeOffer,
    hasAnyOffer,
    offerCount: (openOffer ? 1 : 0) + (promoCodeOffer ? 1 : 0),
    headerTagLabel,
    headerTagShortLabel,
    isBannerOpen: hasAnyOffer && isBannerOpen,
    showHeaderTag: hasAnyOffer && !isBannerOpen,
    openBanner,
    closeBanner,
  };
}

function formatEndDate(iso: string | null): string {
  return formatDateTime(iso, 'Limited time only');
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
  label = 'Promo available',
  shortLabel = 'Promo offer',
  variant = 'header',
}: {
  onClick: () => void;
  offerCount?: number;
  label?: string;
  shortLabel?: string;
  variant?: 'header' | 'drawer';
}) {
  return (
    <button
      type="button"
      className={variant === 'drawer' ? 'nav-promo-tag nav-promo-tag--drawer' : 'nav-promo-tag'}
      onClick={onClick}
      aria-label={`Open ${label}`}
    >
      <span className="nav-promo-dot" aria-hidden="true" />
      <Icon name="sparkles" size={13} />
      <span className="nav-promo-label-full">{label}</span>
      <span className="nav-promo-label-short">{shortLabel}</span>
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
  const [copyStatus, setCopyStatus] = useState<'idle' | 'copied' | 'failed'>('idle');
  const [activeKind, setActiveKind] = useState<'open' | 'promo_code'>(() => (openOffer ? 'open' : 'promo_code'));
  const cardRef = useRef<HTMLDivElement | null>(null);
  const copiedCode = copyStatus === 'copied';

  useDialogFocus(true, cardRef, onClose);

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

  const activeOffer = activeKind === 'open'
    ? (openOffer ?? promoCodeOffer)
    : (promoCodeOffer ?? openOffer);

  if (!activeOffer) return null;

  const hasBoth = Boolean(openOffer && promoCodeOffer);
  const isPromoCode = activeOffer.kind === 'promo_code';
  const discountPct = Math.max(1, Math.min(100, activeOffer.discountPercentage ?? 100));
  const isFreeTrial = activeOffer.isFreeTrial ?? discountPct >= 100;

  const badgeText = activeOffer.modalBadge
    || (isFreeTrial
      ? (isPromoCode ? 'Promo-Code Free Trial' : 'Open Free Trial')
      : (isPromoCode ? `${discountPct}% Off Promo Code` : `${discountPct}% Off Promo`));
  const headlineText = activeOffer.modalHeadline
    || (isFreeTrial
      ? `${activeOffer.durationLabel} Free ${activeOffer.planLabel}`
      : `${discountPct}% Off ${activeOffer.planLabel}`);
  const descriptionText = activeOffer.description
    || (isFreeTrial
      ? (isPromoCode
        ? `Apply this gold launch pass to unlock ${activeOffer.planLabel} free for ${activeOffer.durationLabel}.`
        : `Claim ${activeOffer.durationLabel} of ${activeOffer.planLabel} at ₦0 upfront with zero promo code needed.`)
      : (isPromoCode
        ? `Apply this gold promo code to get ${discountPct}% off your next ${activeOffer.planLabel} subscription payment.`
        : `Claim ${discountPct}% off your next ${activeOffer.planLabel} subscription payment with zero promo code needed.`));
  const ctaText = !isAuthenticated
    ? (isFreeTrial ? 'Sign up to claim free trial' : 'Sign up to claim offer now')
    : (activeOffer.modalCtaLabel || (isFreeTrial
      ? (isPromoCode ? 'Redeem free trial code' : 'Claim free trial')
      : (isPromoCode ? 'Redeem promo code' : `Claim ${discountPct}% off`)));
  const footerNote = activeOffer.modalFooterNote
    || (isFreeTrial
      ? 'No upfront charge · Cancel anytime from Manage Subscriptions'
      : `Applies ${discountPct}% off your next billing cycle · Cancel anytime`);

  function copyCode(code: string) {
    if (typeof navigator === 'undefined' || !navigator.clipboard?.writeText) {
      setCopyStatus('failed');
      window.setTimeout(() => setCopyStatus('idle'), 3000);
      return;
    }
    navigator.clipboard.writeText(code)
      .then(() => {
        setCopyStatus('copied');
        window.setTimeout(() => setCopyStatus('idle'), 2200);
      })
      .catch(() => {
        setCopyStatus('failed');
        window.setTimeout(() => setCopyStatus('idle'), 3000);
      });
  }

  function resolveClaimHref(offer: PromoTrialBannerOffer): string {
    if (!isAuthenticated) {
      return offer.code
        ? `/register?promo=${encodeURIComponent(offer.code)}`
        : '/register?promo=1';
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
      <div className="promo-modal-card" ref={cardRef} tabIndex={-1}>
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
              <div
                className="promo-modal-switcher"
                role="tablist"
                aria-label="Available trial offers"
                onKeyDown={(event) => {
                  if (event.key === 'ArrowRight' || event.key === 'ArrowLeft' || event.key === 'Home' || event.key === 'End') {
                    event.preventDefault();
                    setCopyStatus('idle');
                    const next = event.key === 'Home'
                      ? 'open'
                      : event.key === 'End'
                        ? 'promo_code'
                        : (activeKind === 'open' ? 'promo_code' : 'open');
                    setActiveKind(next);
                    const btn = event.currentTarget.querySelector<HTMLButtonElement>(`#promo-tab-${next}`);
                    btn?.focus();
                  }
                }}
              >
                <button
                  id="promo-tab-open"
                  type="button"
                  role="tab"
                  aria-selected={activeKind === 'open'}
                  aria-controls="promo-offer-tabpanel"
                  tabIndex={activeKind === 'open' ? 0 : -1}
                  className={activeKind === 'open' ? 'is-active' : ''}
                  onClick={() => {
                    setCopyStatus('idle');
                    setActiveKind('open');
                  }}
                >
                  Open Offer
                </button>
                <button
                  id="promo-tab-promo_code"
                  type="button"
                  role="tab"
                  aria-selected={activeKind === 'promo_code'}
                  aria-controls="promo-offer-tabpanel"
                  tabIndex={activeKind === 'promo_code' ? 0 : -1}
                  className={activeKind === 'promo_code' ? 'is-active' : ''}
                  onClick={() => {
                    setCopyStatus('idle');
                    setActiveKind('promo_code');
                  }}
                >
                  Promo Code
                </button>
              </div>
            )}
          </div>
        </div>

        <div
          id="promo-offer-tabpanel"
          className="promo-modal-body"
          role={hasBoth ? 'tabpanel' : undefined}
          aria-labelledby={hasBoth ? `promo-tab-${activeKind}` : undefined}
        >
          <div className="promo-modal-meta-row">
            {activeOffer.isMultiPlan && activeOffer.planOptions && activeOffer.planOptions.length > 1 ? (
              activeOffer.planOptions.map((opt) => (
                <span key={opt.key} className="promo-modal-chip promo-modal-chip--plan">{opt.label}</span>
              ))
            ) : (
              <span className="promo-modal-chip promo-modal-chip--plan">{activeOffer.planLabel}</span>
            )}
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
                      <Icon name="wallet" size={12} /> {isFreeTrial ? 'GOLD FREE TRIAL PASS' : 'GOLD PROMO PASS'}
                    </span>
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
                      <span>{copyStatus === 'copied' ? 'Copied!' : copyStatus === 'failed' ? 'Copy failed' : 'Copy code'}</span>
                    </button>
                  </div>
                  <span className="sr-only" aria-live="polite">
                    {copyStatus === 'copied'
                      ? `Promo code ${activeOffer.code} copied to clipboard.`
                      : copyStatus === 'failed'
                        ? 'Could not copy automatically. Please copy the promo code manually.'
                        : ''}
                  </span>
                </>
              ) : (
                <>
                  <div className="promo-gold-ticket-top">
                    <span className="promo-gold-ticket-label">
                      <Icon name="sparkles" size={12} /> GOLD OPEN PASS
                    </span>
                  </div>
                  <div className="promo-gold-ticket-divider" aria-hidden="true" />
                  <div className="promo-gold-ticket-open-row">
                    <div>
                      <small>INSTANT ACTIVATION</small>
                      <strong>No promo code required</strong>
                    </div>
                    <span className="promo-gold-value-pill">{isFreeTrial ? '₦0 upfront' : `${discountPct}% off`}</span>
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
