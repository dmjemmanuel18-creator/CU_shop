import { Link, usePage } from '@inertiajs/react';
import Icon from './Icon';
import type { SharedProps } from '../types';

export default function MobilePromoBanner() {
  const { auth, promoTrialBanners } = usePage<SharedProps>().props;
  const offer = promoTrialBanners?.openOffer ?? promoTrialBanners?.promoCodeOffer ?? null;

  if (!offer) {
    return null;
  }

  const offerCount = (promoTrialBanners?.openOffer ? 1 : 0) + (promoTrialBanners?.promoCodeOffer ? 1 : 0);
  const isFree = offer.isFreeTrial ?? ((offer.discountPercentage ?? 100) >= 100);
  const href = auth.user
    ? (offer.code ? `/redeem-code?code=${encodeURIComponent(offer.code)}` : '/redeem-code')
    : (offer.code ? `/register?promo=${encodeURIComponent(offer.code)}` : '/register?promo=1');
  const title = offer.modalHeadline
    || (isFree
      ? `${offer.durationLabel} Free ${offer.planLabel}`
      : `${offer.discountPercentage ?? 100}% Off ${offer.planLabel}`);
  const tag = offer.headerTagLabel?.trim() || (isFree ? 'Free trial available' : 'Promo available');

  return (
    <aside className="explore-mobile-promo" aria-label="Available promotion">
      <div className="explore-mobile-promo-copy">
        <div className="explore-mobile-promo-meta">
          <span className="explore-mobile-promo-pill">
            <Icon name="sparkles" size={12} />
            <span>{tag}</span>
          </span>
          {offerCount > 1 && (
            <span className="explore-mobile-promo-count">{offerCount} offers</span>
          )}
        </div>
        <strong>{title}</strong>
        <small>
          {offer.code
            ? <>Use code <code>{offer.code}</code>{offer.spotsLeft !== null ? ` · ${offer.spotsLeft} left` : ''}</>
            : (offer.spotsLeft !== null
              ? `No promo code needed · ${offer.spotsLeft} spot${offer.spotsLeft === 1 ? '' : 's'} left`
              : 'No promo code needed · Claim in one tap')}
        </small>
      </div>
      <Link className="explore-mobile-promo-cta" href={href}>
        <span>{auth.user ? (isFree ? 'Claim trial' : 'View offer') : 'Claim offer'}</span>
        <Icon name="arrow-right" size={14} />
      </Link>
    </aside>
  );
}
