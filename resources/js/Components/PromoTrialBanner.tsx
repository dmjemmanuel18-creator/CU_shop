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
// the very first page visit keep the banner open.
let initialVisitSignature: string | null = null;
let initialVisitPathname: string | null = null;

function buildOfferSignature(banners: PromoTrialBannersProp): string {
  const open = banners?.openOffer;
  const code = banners?.promoCodeOffer;
  return `${open?.id ?? 0}:${open?.endsAt ?? ''}|${code?.id ?? 0}:${code?.endsAt ?? ''}`;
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

      // Same first page mount (e.g., StrictMode re-run) before the user closed it or navigated away.
      if (
        stored === 'seen'
        && initialVisitSignature === signature
        && initialVisitPathname === currentPath
      ) {
        setIsBannerOpen(true);
        return;
      }

      // Already seen earlier in this browser session or explicitly closed.
      setIsBannerOpen(false);
    } catch {
      // Fallback if sessionStorage is unavailable (e.g., restricted private mode)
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

function OpenOfferGraphic() {
  return (
    <svg className="promo-card-art" viewBox="0 0 220 160" fill="none" aria-hidden="true">
      <defs>
        <radialGradient id="promoOpenGlow" cx="72%" cy="28%" r="65%">
          <stop offset="0%" stopColor="#d6ee7d" stopOpacity="0.34" />
          <stop offset="60%" stopColor="#2dd4bf" stopOpacity="0.1" />
          <stop offset="100%" stopColor="#102b25" stopOpacity="0" />
        </radialGradient>
      </defs>
      <rect width="220" height="160" fill="url(#promoOpenGlow)" />
      <g stroke="#d6ee7d" strokeOpacity="0.18" strokeWidth="1">
        <circle cx="170" cy="48" r="34" />
        <circle cx="170" cy="48" r="56" strokeDasharray="4 5" />
        <circle cx="170" cy="48" r="82" strokeOpacity="0.1" />
      </g>
      <path d="M170 28l4.5 14 14.5 4.5-14.5 4.5-4.5 14-4.5-14-14.5-4.5 14.5-4.5L170 28Z" fill="#d6ee7d" fillOpacity="0.24" stroke="#d6ee7d" strokeOpacity="0.65" strokeWidth="1.2" />
      <path d="M126 106l2.5 7 7 2.5-7 2.5-2.5 7-2.5-7-7-2.5 7-2.5 2.5-7Z" fill="#d6ee7d" fillOpacity="0.4" />
      <circle cx="195" cy="112" r="3.5" fill="#d6ee7d" fillOpacity="0.5" />
    </svg>
  );
}

function PromoCodeGraphic() {
  return (
    <svg className="promo-card-art" viewBox="0 0 220 160" fill="none" aria-hidden="true">
      <defs>
        <radialGradient id="promoCodeGlow" cx="75%" cy="32%" r="65%">
          <stop offset="0%" stopColor="#fbbf24" stopOpacity="0.3" />
          <stop offset="60%" stopColor="#f59e0b" stopOpacity="0.09" />
          <stop offset="100%" stopColor="#1c160d" stopOpacity="0" />
        </radialGradient>
      </defs>
      <rect width="220" height="160" fill="url(#promoCodeGlow)" />
      <g transform="translate(122 24) rotate(11)">
        <rect x="0" y="0" width="84" height="50" rx="10" fill="#fbbf24" fillOpacity="0.1" stroke="#fbbf24" strokeOpacity="0.42" strokeWidth="1.2" />
        <line x1="24" y1="4" x2="24" y2="46" stroke="#fbbf24" strokeOpacity="0.35" strokeWidth="1.2" strokeDasharray="3 3" />
        <circle cx="0" cy="25" r="5" fill="#1c160d" />
        <circle cx="84" cy="25" r="5" fill="#1c160d" />
        <rect x="33" y="16" width="38" height="5" rx="2.5" fill="#fde68a" fillOpacity="0.48" />
        <rect x="33" y="27" width="26" height="4" rx="2" fill="#fde68a" fillOpacity="0.28" />
      </g>
      <path d="M138 106l3 8 8 3-8 3-3 8-3-8-8-3 8-3 3-8Z" fill="#fde68a" fillOpacity="0.4" />
      <circle cx="188" cy="116" r="3" fill="#fbbf24" fillOpacity="0.55" />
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

  useEffect(() => {
    const timer = window.setInterval(() => setNowMs(Date.now()), 30000);
    return () => window.clearInterval(timer);
  }, []);

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [onClose]);

  if (!openOffer && !promoCodeOffer) return null;

  const isDual = Boolean(openOffer && promoCodeOffer);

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
      const separator = offer.claimUrl.includes('?') ? '&' : '?';
      return `${offer.claimUrl}${separator}code=${encodeURIComponent(offer.code)}`;
    }
    return offer.claimUrl;
  }

  return (
    <section
      className="promo-banner-region"
      aria-label="Active free trial promotions"
    >
      <div className={`promo-banner-shell${isDual ? ' is-dual' : ''}`}>
        <div className="promo-banner-topbar">
          <div className="promo-banner-topbar-label">
            <span className="promo-live-dot" aria-hidden="true" />
            <span>
              {isDual
                ? '2 limited-time Campus Store free trials are open right now'
                : openOffer
                  ? 'Limited-time open free trial is live on Campus Store'
                  : 'Limited-time promo-code free trial is live on Campus Store'}
            </span>
          </div>
          <button
            type="button"
            className="promo-banner-close"
            onClick={onClose}
            aria-label="Close promotion banner"
            title="Minimize to header tag"
          >
            <span>Dismiss</span>
            <Icon name="close" size={14} />
          </button>
        </div>

        <div className={`promo-cards-grid${isDual ? ' is-dual' : ''}`}>
          {openOffer && (
            <article className="promo-card promo-card--open">
              <OpenOfferGraphic />
              <div className="promo-card-inner">
                <div className="promo-card-top">
                  <span className="promo-pill promo-pill--open">
                    <Icon name="sparkles" size={12} /> Open free trial
                  </span>
                  <span className="promo-plan-tag">{openOffer.planLabel}</span>
                  {openOffer.spotsLeft !== null && (
                    <span className="promo-spots-tag">
                      {openOffer.spotsLeft} spot{openOffer.spotsLeft === 1 ? '' : 's'} left
                    </span>
                  )}
                </div>

                <div className="promo-card-body">
                  <div className="promo-emblem promo-emblem--open" aria-hidden="true">
                    <Icon name={openOffer.planKey === 'direct_plus' ? 'sparkles' : 'store'} size={22} />
                  </div>
                  <div className="promo-copy">
                    <span className="promo-offer-eyebrow">{openOffer.name}</span>
                    <h3>
                      {openOffer.durationLabel} free {openOffer.planLabel}
                    </h3>
                    <p>
                      {openOffer.description
                        ? openOffer.description
                        : `Unlock full ${openOffer.planLabel} features at ₦0 upfront with no code required.`}
                    </p>
                  </div>
                </div>

                <div className="promo-card-footer">
                  <div className="promo-deadline-box">
                    <Icon name="clock" size={14} />
                    <div>
                      <small>{openOffer.endsAt ? 'Offer ends' : 'Availability'}</small>
                      <strong>{formatEndDate(openOffer.endsAt)}</strong>
                    </div>
                    {openOffer.endsAt && (
                      <span className="promo-countdown-chip">
                        {computeCountdown(openOffer.endsAt, nowMs)}
                      </span>
                    )}
                  </div>

                  <Link
                    href={resolveClaimHref(openOffer)}
                    className="promo-cta promo-cta--open"
                    onClick={onClose}
                  >
                    {isAuthenticated ? 'Claim free trial' : 'Sign up to claim offer now'}
                    <Icon name="arrow-right" size={15} />
                  </Link>
                </div>
              </div>
            </article>
          )}

          {promoCodeOffer && (
            <article className="promo-card promo-card--code">
              <PromoCodeGraphic />
              <div className="promo-card-inner">
                <div className="promo-card-top">
                  <span className="promo-pill promo-pill--code">
                    <Icon name="wallet" size={12} /> Promo-code offer
                  </span>
                  <span className="promo-plan-tag promo-plan-tag--code">{promoCodeOffer.planLabel}</span>
                  {promoCodeOffer.spotsLeft !== null && (
                    <span className="promo-spots-tag promo-spots-tag--code">
                      {promoCodeOffer.spotsLeft} spot{promoCodeOffer.spotsLeft === 1 ? '' : 's'} left
                    </span>
                  )}
                </div>

                <div className="promo-card-body">
                  <div className="promo-emblem promo-emblem--code" aria-hidden="true">
                    <Icon name="sparkles" size={22} />
                  </div>
                  <div className="promo-copy">
                    <span className="promo-offer-eyebrow promo-offer-eyebrow--code">{promoCodeOffer.name}</span>
                    <h3>
                      {promoCodeOffer.durationLabel} free {promoCodeOffer.planLabel} with code
                    </h3>
                    <p>
                      {promoCodeOffer.description
                        ? promoCodeOffer.description
                        : `Apply the promo code on the seller plans page for instant ${promoCodeOffer.planLabel} access.`}
                    </p>
                  </div>
                </div>

                {promoCodeOffer.code && (
                  <div className="promo-voucher-strip">
                    <div className="promo-voucher-code">
                      <small>PROMO CODE</small>
                      <code>{promoCodeOffer.code}</code>
                    </div>
                    <button
                      type="button"
                      className={`promo-copy-btn${copiedCode ? ' is-copied' : ''}`}
                      onClick={() => copyCode(promoCodeOffer.code!)}
                    >
                      <Icon name={copiedCode ? 'check' : 'copy'} size={13} />
                      <span>{copiedCode ? 'Copied!' : 'Copy code'}</span>
                    </button>
                  </div>
                )}

                <div className="promo-card-footer">
                  <div className="promo-deadline-box promo-deadline-box--code">
                    <Icon name="clock" size={14} />
                    <div>
                      <small>{promoCodeOffer.endsAt ? 'Code expires' : 'Availability'}</small>
                      <strong>{formatEndDate(promoCodeOffer.endsAt)}</strong>
                    </div>
                    {promoCodeOffer.endsAt && (
                      <span className="promo-countdown-chip promo-countdown-chip--code">
                        {computeCountdown(promoCodeOffer.endsAt, nowMs)}
                      </span>
                    )}
                  </div>

                  <Link
                    href={resolveClaimHref(promoCodeOffer)}
                    className="promo-cta promo-cta--code"
                    onClick={onClose}
                  >
                    {isAuthenticated ? 'Redeem code' : 'Sign up to claim offer now'}
                    <Icon name="arrow-right" size={15} />
                  </Link>
                </div>
              </div>
            </article>
          )}
        </div>
      </div>
    </section>
  );
}
