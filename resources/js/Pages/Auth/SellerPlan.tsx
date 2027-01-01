import { Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';
import { formatDate, formatPercent } from '../../lib/format';
import type { PromoTrialBannerOffer, SharedProps } from '../../types';

type Props = {
  mode?: 'shop' | 'direct';
  currentTier: 'none' | 'basic' | 'pro';
  planSelected: boolean;
  preselectedTier?: 'basic' | 'pro' | 'direct_free' | 'direct_plus' | null;
  inGracePeriod?: boolean;
  graceEndsAt?: string | null;
  graceDaysRemaining?: number;
  previousTier?: 'pro' | 'basic' | null;
  hasLockedShop?: boolean;
  hasArchivedProDesign?: boolean;
  basicPrice: number;
  proPrice: number;
  basicListingLimit: number;
  basicCommissionPercentage: number;
  proCommissionPercentage: number;
  basicBenefits?: string[];
  proBenefits?: string[];
  basicAvailable: boolean;
  proAvailable: boolean;
  directCurrentTier?: 'free' | 'plus';
  directPlusActive?: boolean;
  directInGracePeriod?: boolean;
  directGraceEndsAt?: string | null;
  directGraceDaysRemaining?: number;
  directFreeListingLimit?: number;
  directFreeCommissionPercentage?: number;
  directPlusCommissionPercentage?: number;
  directPlusPrice?: number;
  directPlusAvailable?: boolean;
  directFreeBenefits?: string[];
  directPlusBenefits?: string[];
  availableTrials?: {
    id: number;
    name: string;
    description: string | null;
    planKey: 'basic' | 'pro' | 'direct_plus';
    planKeys?: ('basic' | 'pro' | 'direct_plus')[];
    planOptions?: { key: 'basic' | 'pro' | 'direct_plus'; label: string }[];
    isMultiPlan?: boolean;
    planLabel: string;
    discountPercentage?: number;
    isFreeTrial?: boolean;
    durationLabel: string;
    claimDeadlineAt?: string | null;
    endsAt: string | null;
    spotsLeft: number | null;
  }[];
  activeTrial?: {
    id: number;
    trialName: string;
    planKey: 'basic' | 'pro' | 'direct_plus';
    planLabel: string;
    endsAt: string;
    daysRemaining: number;
  } | null;
  choosePromoPlan?: {
    trialId: number;
    code: string | null;
    name: string;
    discountPercentage: number;
    isFreeTrial: boolean;
    durationLabel: string;
    planOptions: { key: 'basic' | 'pro' | 'direct_plus'; label: string }[];
  } | null;
  userDiscountPercent?: number;
  userDiscountByPlan?: Partial<Record<'basic' | 'pro' | 'direct_plus', number>>;
  referralDiscountCredits?: number;
  source: 'signup' | 'seller-admin' | 'sell';
  storeSlug: string | null;
};

export default function SellerPlan({
  mode = 'shop',
  currentTier,
  planSelected,
  preselectedTier = null,
  inGracePeriod = false,
  graceEndsAt = null,
  graceDaysRemaining = 0,
  previousTier = null,
  hasLockedShop = false,
  hasArchivedProDesign = false,
  basicPrice,
  proPrice,
  basicListingLimit,
  basicCommissionPercentage,
  proCommissionPercentage,
  basicBenefits = [],
  proBenefits = [],
  basicAvailable,
  proAvailable,
  directCurrentTier = 'free',
  directPlusActive = false,
  directInGracePeriod = false,
  directGraceEndsAt = null,
  directGraceDaysRemaining = 0,
  directFreeListingLimit = 10,
  directFreeCommissionPercentage = 20,
  directPlusCommissionPercentage = 15,
  directPlusPrice = 3000,
  directPlusAvailable = false,
  directFreeBenefits = [],
  directPlusBenefits = [],
  availableTrials = [],
  activeTrial = null,
  choosePromoPlan = null,
  userDiscountPercent = 0,
  userDiscountByPlan,
  referralDiscountCredits = 0,
  source,
  storeSlug,
}: Props) {
  const { promoTrialBanners } = usePage<SharedProps>().props;
  const [activeMode, setActiveMode] = useState<'shop' | 'direct'>(mode);
  const [selectedOfferPlans, setSelectedOfferPlans] = useState<Record<number, 'basic' | 'pro' | 'direct_plus'>>({});
  const planChooserRef = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    if (choosePromoPlan) {
      planChooserRef.current?.querySelector<HTMLButtonElement>('button')?.focus();
    }
  }, [choosePromoPlan]);
  const basicForm = useForm({ tier: 'basic' as const, source, store_slug: storeSlug ?? '' });
  const proForm = useForm({ tier: 'pro' as const, source, store_slug: storeSlug ?? '' });
  const declineForm = useForm({ tier: 'none' as const, source, store_slug: storeSlug ?? '' });
  const directFreeForm = useForm({ tier: 'direct_free' as const, source, store_slug: '' });
  const directPlusForm = useForm({ tier: 'direct_plus' as const, source, store_slug: '' });
  const initialPromoCode = typeof window !== 'undefined'
    ? (new URLSearchParams(window.location.search).get('code') ?? '').toUpperCase()
    : '';
  const claimTrialForm = useForm({ trial_id: '', code: initialPromoCode, plan_key: '' });
  const processing = basicForm.processing || proForm.processing || declineForm.processing || directFreeForm.processing || directPlusForm.processing || claimTrialForm.processing;
  const tierError = basicForm.errors.tier || proForm.errors.tier || declineForm.errors.tier || directFreeForm.errors.tier || directPlusForm.errors.tier;
  const trialCodeError = (claimTrialForm.errors as Record<string, string | undefined>).trial_code;

  const choose = (tier: 'basic' | 'pro' | 'none' | 'direct_free' | 'direct_plus') => {
    const targetForm = tier === 'basic'
      ? basicForm
      : tier === 'pro'
        ? proForm
        : tier === 'direct_free'
          ? directFreeForm
          : tier === 'direct_plus'
            ? directPlusForm
            : declineForm;
    targetForm.post('/seller-plan', { preserveScroll: true });
  };

  const backToAdminHref = storeSlug ? `/seller-admin?store=${encodeURIComponent(storeSlug)}` : '/seller-admin';
  const formatDateOrNull = (iso: string | null) => {
    const formatted = formatDate(iso, '');
    return formatted || null;
  };
  const formattedGraceEnd = formatDateOrNull(graceEndsAt);
  const formattedDirectGraceEnd = formatDateOrNull(directGraceEndsAt);
  const isDirectMode = activeMode === 'direct';

  type CardPromoDisplay = {
    isFreeTrial: boolean;
    discountPercent: number;
    offerName: string;
    durationLabel: string | null;
    code: string | null;
    endsAt: string | null;
    appliedToAccount: boolean;
  };

  const computePromoPrice = (basePrice: number, percent: number) => {
    const clamped = Math.max(0, Math.min(99, Math.round(percent)));
    if (clamped <= 0) return basePrice;
    return Math.max(100, Math.round((basePrice * (100 - clamped)) / 100));
  };

  const promoSupportsPlan = (
    offer: { planKey: 'basic' | 'pro' | 'direct_plus'; planKeys?: ('basic' | 'pro' | 'direct_plus')[] },
    planKey: 'basic' | 'pro' | 'direct_plus',
  ) => (offer.planKeys && offer.planKeys.length > 0 ? offer.planKeys.includes(planKey) : offer.planKey === planKey);

  const resolvePlanPromo = (planKey: 'basic' | 'pro' | 'direct_plus', isPlanActive: boolean): CardPromoDisplay | null => {
    if (isPlanActive || activeTrial) return null;

    const candidates: Array<{
      isFreeTrial: boolean;
      discountPercent: number;
      name: string;
      durationLabel: string | null;
      code: string | null;
      endsAt: string | null;
    }> = [];

    for (const offer of availableTrials) {
      if (!promoSupportsPlan(offer, planKey)) continue;
      const pct = Math.max(1, Math.min(100, offer.discountPercentage ?? 100));
      candidates.push({
        isFreeTrial: offer.isFreeTrial ?? pct >= 100,
        discountPercent: pct,
        name: offer.name,
        durationLabel: offer.durationLabel,
        code: null,
        endsAt: offer.claimDeadlineAt ?? offer.endsAt,
      });
    }

    const bannerCandidates: Array<PromoTrialBannerOffer | null | undefined> = [
      promoTrialBanners?.openOffer,
      promoTrialBanners?.promoCodeOffer,
    ];
    for (const offer of bannerCandidates) {
      if (!offer || !promoSupportsPlan(offer, planKey)) continue;
      const pct = Math.max(1, Math.min(100, offer.discountPercentage ?? 100));
      candidates.push({
        isFreeTrial: offer.isFreeTrial ?? pct >= 100,
        discountPercent: pct,
        name: offer.name,
        durationLabel: offer.durationLabel,
        code: offer.code,
        endsAt: offer.claimDeadlineAt ?? offer.endsAt,
      });
    }

    candidates.sort((a, b) => b.discountPercent - a.discountPercent);
    const bestOffer = candidates[0] ?? null;

    if (bestOffer) {
      return {
        isFreeTrial: bestOffer.isFreeTrial,
        discountPercent: bestOffer.discountPercent,
        offerName: bestOffer.name,
        durationLabel: bestOffer.durationLabel,
        code: bestOffer.code,
        endsAt: bestOffer.endsAt,
        appliedToAccount: false,
      };
    }

    const planDiscountPercent = userDiscountByPlan
      ? (userDiscountByPlan[planKey] ?? 0)
      : userDiscountPercent;
    if (planDiscountPercent > 0) {
      return {
        isFreeTrial: false,
        discountPercent: planDiscountPercent,
        offerName: 'Promo discount applied',
        durationLabel: null,
        code: null,
        endsAt: null,
        appliedToAccount: true,
      };
    }

    if (referralDiscountCredits > 0) {
      return {
        isFreeTrial: false,
        discountPercent: 50,
        offerName: referralDiscountCredits === 1
          ? 'Referral reward (1 due payment)'
          : `Referral reward (${referralDiscountCredits} due payments queued)`,
        durationLabel: null,
        code: null,
        endsAt: null,
        appliedToAccount: true,
      };
    }

    return null;
  };

  const renderPlanPricing = (basePrice: number, promo: CardPromoDisplay | null) => {
    if (!promo) {
      return <p className="seller-plan-price">₦{basePrice.toLocaleString('en-NG')} <small>/ month</small></p>;
    }

    const promoPrice = promo.isFreeTrial ? 0 : computePromoPrice(basePrice, promo.discountPercent);

    return (
      <div className={`seller-plan-promo-price${promo.isFreeTrial ? ' is-free-trial' : ''}`}>
        <div className="seller-plan-promo-badges">
          <span className={`seller-plan-promo-badge${promo.isFreeTrial ? ' is-free-trial' : ''}`}>
            <Icon name="sparkles" size={12} />
            {promo.isFreeTrial ? 'FREE TRIAL' : `${promo.discountPercent}% OFF`}
          </span>
          {!promo.isFreeTrial && promo.appliedToAccount && (
            <span className="seller-plan-promo-applied">Applied</span>
          )}
        </div>
        <div className="seller-plan-price-row">
          <p className="seller-plan-price">
            ₦{promoPrice.toLocaleString('en-NG')}{' '}
            <small>{promo.isFreeTrial && promo.durationLabel ? `/ ${promo.durationLabel}` : '/ month'}</small>
          </p>
          <span className="seller-plan-price-old">₦{basePrice.toLocaleString('en-NG')}</span>
        </div>
        <p className="seller-plan-promo-note">
          <strong>{promo.offerName}</strong>
          {promo.isFreeTrial
            ? (promo.durationLabel ? ` - ${promo.durationLabel} free` : ' - free trial running')
            : (promo.appliedToAccount ? ` - ${promo.discountPercent}% off your next payment` : ` - ${promo.discountPercent}% off promo`)}
          {promo.code && !promo.appliedToAccount && (
            <> · Code: <code>{promo.code}</code></>
          )}
          {promo.endsAt && formatDateOrNull(promo.endsAt) && (
            <> · Ends {formatDateOrNull(promo.endsAt)}</>
          )}
        </p>
      </div>
    );
  };

  const basicPromo = resolvePlanPromo('basic', currentTier === 'basic' && planSelected);
  const proPromo = resolvePlanPromo('pro', currentTier === 'pro');
  const directPlusPromo = resolvePlanPromo('direct_plus', directPlusActive);
  const basicFreeTrialOpen = Boolean(basicPromo?.isFreeTrial && !basicPromo.code);
  const proFreeTrialOpen = Boolean(proPromo?.isFreeTrial && !proPromo.code);
  const directPlusFreeTrialOpen = Boolean(directPlusPromo?.isFreeTrial && !directPlusPromo.code);
  const promoChargeLabel = (basePrice: number, promo: CardPromoDisplay | null) => {
    if (!promo || promo.isFreeTrial || promo.code) return null;
    return `₦${computePromoPrice(basePrice, promo.discountPercent).toLocaleString('en-NG')}`;
  };
  const basicPromoCharge = promoChargeLabel(basicPrice, basicPromo);
  const proPromoCharge = promoChargeLabel(proPrice, proPromo);
  const directPlusPromoCharge = promoChargeLabel(directPlusPrice, directPlusPromo);

  return (
    <SiteLayout title={isDirectMode ? 'Choose your direct seller plan' : 'Choose your seller plan'} headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell auth-shell-register seller-plan-shell">
          <div className="auth-story auth-story-register">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">SELL ON CAMPUS STORE</span>
              {isDirectMode ? (
                <>
                  <h1>Sell directly,<br />at your own pace.</h1>
                  <p>List individual items on the Campus Marketplace without opening a storefront - start on Free or upgrade to Plus for unlimited items, lower commission, and verification.</p>
                </>
              ) : (
                <>
                  <h1>Choose the plan<br />that launches your shop.</h1>
                  <p>Opening and running a campus shop requires an active Basic or Pro subscription billed monthly through Paystack.</p>
                </>
              )}
              <div className="register-perks">
                <div><span>01</span><p><b>Built for campus</b><small>Reach buyers across Covenant University.</small></p></div>
                <div><span>02</span><p><b>Transparent billing</b><small>Commission rates are shown clearly before checkout.</small></p></div>
              </div>
            </div>
          </div>
          <div className="auth-form-side auth-form-side-register">
            <div className="auth-form-wrap seller-plan-content">
              <div className="seller-plan-mode-tabs" role="tablist" aria-label="Seller plan type">
                <button
                  type="button"
                  role="tab"
                  aria-selected={!isDirectMode}
                  className={!isDirectMode ? 'is-active' : ''}
                  onClick={() => setActiveMode('shop')}
                >
                  <Icon name="store" size={14} /> Shop plans (Basic &amp; Pro)
                </button>
                <button
                  type="button"
                  role="tab"
                  aria-selected={isDirectMode}
                  className={isDirectMode ? 'is-active' : ''}
                  onClick={() => setActiveMode('direct')}
                >
                  <Icon name="box" size={14} /> Direct seller (Free &amp; Plus)
                </button>
              </div>

              {(planSelected || inGracePeriod || directPlusActive || directInGracePeriod) && (
                <div className="seller-sub-manage-bar">
                  <div className="seller-sub-manage-copy">
                    <span className="seller-sub-manage-icon" aria-hidden="true">
                      <Icon name="wallet" size={16} />
                    </span>
                    <div>
                      <strong>Active paid subscription</strong>
                      <span>Stop auto-renewal or review billing dates anytime.</span>
                    </div>
                  </div>
                  <Link className="button button-outline button-small seller-sub-manage-btn" href="/subscriptions">
                    Manage / cancel <Icon name="arrow-right" size={14} />
                  </Link>
                </div>
              )}

              {referralDiscountCredits > 0 && (
                <div className="seller-plan-alert-banner" role="status" style={{ marginBottom: 14, background: '#ecfdf5', borderColor: '#a7f3d0', color: '#065f46' }}>
                  <Icon name="sparkles" size={17} />
                  <div>
                    <strong>
                      {referralDiscountCredits === 1
                        ? 'Referral reward active: 50% off your next due full payment (1 reward queued)'
                        : `Referral rewards active: 50% off your next ${referralDiscountCredits} due full payments (${referralDiscountCredits} rewards queued)`}
                    </strong>
                    <p style={{ margin: '4px 0 0', fontSize: 12.5 }}>
                      Applies automatically to your next due full payment (including auto-renewals). If you start a free trial or promo now, your referral {referralDiscountCredits === 1 ? 'reward stays' : 'rewards stay'} saved until your next due full payment.
                    </p>
                  </div>
                </div>
              )}

              {activeTrial && (
                <div className="seller-trial-banner seller-trial-banner--active">
                  <span className="seller-trial-icon" aria-hidden="true">
                    <Icon name="clock" size={18} />
                  </span>
                  <div className="seller-trial-banner-copy">
                    <div className="seller-trial-banner-head">
                      <span className="seller-trial-pill">Active free trial</span>
                      <span className="seller-trial-days-chip">
                        {activeTrial.daysRemaining} day{activeTrial.daysRemaining === 1 ? '' : 's'} left
                      </span>
                    </div>
                    <strong>{activeTrial.planLabel} · {activeTrial.trialName}</strong>
                    <span>Full plan access is unlocked until {formatDate(activeTrial.endsAt)}.</span>
                  </div>
                </div>
              )}

              {!activeTrial && availableTrials.length > 0 && (
                <div className="seller-trial-offers" aria-label="Available promos and free trials">
                  {availableTrials.map((offer) => {
                    const discountPct = offer.discountPercentage ?? 100;
                    const isFree = offer.isFreeTrial ?? discountPct >= 100;
                    const pickedPlan = selectedOfferPlans[offer.id] ?? offer.planKey;
                    return (
                    <article key={offer.id} className="seller-trial-offer-card">
                      <div className="seller-trial-offer-body">
                        <div className="seller-trial-offer-meta">
                          <span className="seller-trial-pill">
                            <Icon name="sparkles" size={12} /> {isFree ? `${offer.durationLabel} free trial` : `${discountPct}% off promo`}
                          </span>
                          <span className="seller-trial-plan-chip">{offer.planLabel}</span>
                          {offer.spotsLeft !== null && (
                            <span className="seller-trial-spots-chip">
                              {offer.spotsLeft} spot{offer.spotsLeft === 1 ? '' : 's'} left
                            </span>
                          )}
                        </div>
                        <strong>{offer.name}</strong>
                        <p>
                          {offer.description
                            ? offer.description
                            : (isFree
                              ? `Try ${offer.planLabel} free for ${offer.durationLabel} with zero upfront payment.`
                              : `Get ${discountPct}% off your next ${offer.planLabel} subscription payment.`)}
                        </p>
                        {offer.isMultiPlan && offer.planOptions && offer.planOptions.length > 1 && (
                          <div className="promo-offer-plan-picker" role="group" aria-label={`Choose plan for ${offer.name}`}>
                            {offer.planOptions.map((opt) => (
                              <button
                                key={opt.key}
                                type="button"
                                className={pickedPlan === opt.key ? 'is-active' : ''}
                                onClick={() => setSelectedOfferPlans((prev) => ({ ...prev, [offer.id]: opt.key }))}
                              >
                                {opt.label}
                              </button>
                            ))}
                          </div>
                        )}
                        {(offer.claimDeadlineAt || offer.endsAt) && (
                          <small className="seller-trial-dates">
                            {offer.claimDeadlineAt
                              ? `Claim by ${formatDate(offer.claimDeadlineAt)}`
                              : ''}
                            {offer.claimDeadlineAt && offer.endsAt ? ' · ' : ''}
                            {offer.endsAt
                              ? `Promo ends ${formatDate(offer.endsAt)}`
                              : ''}
                          </small>
                        )}
                      </div>
                      <button
                        type="button"
                        className="button button-dark button-small seller-trial-cta"
                        disabled={processing}
                        onClick={() => {
                          claimTrialForm.transform(() => ({ trial_id: String(offer.id), code: '', plan_key: pickedPlan }));
                          claimTrialForm.post('/seller-plan/claim-trial', { preserveScroll: true });
                        }}
                      >
                        {claimTrialForm.processing ? 'Applying…' : (isFree ? 'Start free trial' : `Claim ${discountPct}% off`)}
                        <Icon name="arrow-right" size={14} />
                      </button>
                    </article>
                    );
                  })}
                </div>
              )}

              {!activeTrial && (
                <div className="seller-trial-code-card">
                  <div className="seller-trial-code-head">
                    <span className="seller-trial-code-badge">
                      <Icon name="sparkles" size={13} /> Promo code
                    </span>
                    <small>Have a Campus Store free trial code? Redeem it for instant plan access.</small>
                  </div>
                  <form
                    className="seller-trial-code-form"
                    onSubmit={(e) => {
                      e.preventDefault();
                      claimTrialForm.transform((d) => ({ trial_id: '', code: d.code }));
                      claimTrialForm.post('/seller-plan/claim-trial', {
                        preserveScroll: true,
                        onSuccess: () => claimTrialForm.reset('code'),
                      });
                    }}
                  >
                    <input
                      type="text"
                      value={claimTrialForm.data.code}
                      onChange={(e) => claimTrialForm.setData('code', e.target.value.toUpperCase())}
                      placeholder="e.g. LAUNCHPRO14"
                      aria-label="Free trial promo code"
                      aria-invalid={Boolean(trialCodeError) || undefined}
                      aria-describedby={trialCodeError ? 'seller-trial-code-error' : undefined}
                      autoCapitalize="characters"
                      spellCheck={false}
                    />
                    <button
                      type="submit"
                      className="button button-dark button-small seller-trial-code-submit"
                      disabled={processing || !claimTrialForm.data.code.trim()}
                    >
                      {claimTrialForm.processing ? 'Applying…' : 'Apply code'}
                    </button>
                  </form>
                  {trialCodeError && (
                    <p id="seller-trial-code-error" className="seller-trial-code-error" role="alert">{trialCodeError}</p>
                  )}
                  {choosePromoPlan && (
                    <div ref={planChooserRef} className="promo-plan-chooser" role="group" aria-label="Choose a plan for this promo" aria-live="polite">
                      <strong>
                        Choose which plan to apply &ldquo;{choosePromoPlan.name}&rdquo; (
                        {choosePromoPlan.isFreeTrial ? `${choosePromoPlan.durationLabel} free trial` : `${choosePromoPlan.discountPercentage}% off`}
                        ) to:
                      </strong>
                      <div className="promo-plan-chooser-actions">
                        {choosePromoPlan.planOptions.map((opt) => (
                          <button
                            key={opt.key}
                            type="button"
                            className="button button-dark button-small"
                            disabled={processing}
                            onClick={() => {
                              claimTrialForm.transform(() => ({
                                trial_id: choosePromoPlan.code ? '' : String(choosePromoPlan.trialId),
                                code: choosePromoPlan.code ?? '',
                                plan_key: opt.key,
                              }));
                              claimTrialForm.post('/seller-plan/claim-trial', { preserveScroll: true });
                            }}
                          >
                            Apply to {opt.label}
                            <Icon name="arrow-right" size={14} />
                          </button>
                        ))}
                      </div>
                    </div>
                  )}
                </div>
              )}

              {isDirectMode ? (
                <>
                  <span className="eyebrow">DIRECT SELLER PLANS</span>
                  <h2>{source === 'sell' ? 'Manage your direct seller tier' : 'Compare Direct Free and Direct Plus'}</h2>
                  <p className="auth-subtitle">Sell individual items without a storefront. Direct Free is ₦0/month up to {directFreeListingLimit} items; Direct Plus unlocks unlimited listings, lower split commission, and Campus Seller verification.</p>
                  {(source === 'sell' || directPlusActive || directInGracePeriod) && (
                    <p className="auth-subtitle">
                      <Link className="text-link" href={directPlusActive || directInGracePeriod ? '/direct-admin' : '/sell'}>
                        &larr; {directPlusActive || directInGracePeriod ? 'Back to Direct Plus Admin' : 'Back to direct listings'}
                      </Link>
                    </p>
                  )}
                  {tierError && <div className="form-alert" role="alert">{tierError}</div>}

                  {directInGracePeriod && (
                    <div className="seller-plan-alert-banner is-warning" role="alert">
                      <Icon name="lock" size={17} />
                      <div>
                        <strong>
                          Missed Direct Plus payment - {directGraceDaysRemaining || 7} {(directGraceDaysRemaining || 7) === 1 ? 'day' : 'days'} left before reverting to Free
                        </strong>
                        <p>
                          Your Direct Plus payment window passed, so your unlimited listings, {formatPercent(directPlusCommissionPercentage)}% split commission, and verified badge stay active
                          {formattedDirectGraceEnd ? ` until ${formattedDirectGraceEnd}` : ' for 7 days'}.
                          Renew below before the grace period ends, or your account will revert to Direct Free (existing items remain live, new listings past {directFreeListingLimit} pause, and your verified badge pauses until renewal).
                        </p>
                      </div>
                    </div>
                  )}

                  <div className="seller-plan-cards" aria-label="Direct seller plans">
                    <article className={`seller-plan-card${(directCurrentTier === 'free' && !directInGracePeriod) || preselectedTier === 'direct_free' ? ' is-current' : ''}`}>
                      <div className="seller-plan-card-title">
                        <span><Icon name="box" size={18} /></span>
                        <div>
                          <h3>Free</h3>
                          <small>
                            {directCurrentTier === 'free' && !directInGracePeriod
                              ? 'Current direct tier'
                              : preselectedTier === 'direct_free'
                                ? 'Selected during signup'
                                : 'Start selling directly'}
                          </small>
                        </div>
                      </div>
                      <p className="seller-plan-price">₦0 <small>/ month</small></p>
                      <ul>
                        {(directFreeBenefits.length > 0 ? directFreeBenefits : [
                          `Up to ${directFreeListingLimit} individual item listings`,
                          `${formatPercent(directFreeCommissionPercentage)}% commission, split between buyer and seller`,
                          'Standard seller profile (verified badge on Plus)',
                          'Standard in-stock listings (pre-orders on Plus)',
                          'Shareable listing links (QR code posters on Plus)',
                          'Individual listing links only (seller profile page on Plus)',
                          'Earn a commission-free week with referrals',
                          'Commission-free contact checkout (WhatsApp / phone)',
                          'No monthly fee - upgrade to Direct Plus or a shop anytime',
                        ]).map((item, idx) => <li key={idx}>{item}</li>)}
                      </ul>
                      <button
                        type="button"
                        className="button button-dark seller-plan-select"
                        disabled={processing || directPlusActive}
                        onClick={() => choose('direct_free')}
                      >
                        {directFreeForm.processing
                          ? 'Opening workspace…'
                          : directPlusActive
                            ? 'Direct Plus active'
                            : 'Continue with Free'}
                        {!directPlusActive && <Icon name="arrow-right" size={15} />}
                      </button>
                    </article>

                    <article className={`seller-plan-card seller-plan-card-pro${directPlusActive || directInGracePeriod || preselectedTier === 'direct_plus' ? ' is-current' : ''}${directPlusPromo ? ' has-promo' : ''}`}>
                      <span className="seller-plan-popular">PLUS</span>
                      <div className="seller-plan-card-title">
                        <span><Icon name="sparkles" size={18} /></span>
                        <div>
                          <h3>Plus</h3>
                          <small>
                            {directPlusActive
                              ? 'Current direct tier'
                              : directInGracePeriod
                                ? '7-day renewal grace active'
                                : preselectedTier === 'direct_plus'
                                  ? 'Selected during signup'
                                  : 'Unlimited & verified'}
                          </small>
                        </div>
                      </div>
                      {renderPlanPricing(directPlusPrice, directPlusPromo)}
                      <ul>
                        {(directPlusBenefits.length > 0 ? directPlusBenefits : [
                          'Unlimited individual item listings',
                          `${formatPercent(directPlusCommissionPercentage)}% lower commission, split between buyer and seller`,
                          'Verified Campus Seller badge (@stu.cu.edu.ng or CU ID)',
                          'Pre-order listings with release dates',
                          'Shareable QR code posters for every listing',
                          'Public direct seller profile page (/sellers/your-name)',
                          'Earn 50% off your next subscription with referrals',
                          'Commission-free contact checkout (WhatsApp / phone)',
                          'Direct Paystack card & bank transfer payouts',
                        ]).map((item, idx) => <li key={idx}>{item}</li>)}
                      </ul>
                      <button
                        type="button"
                        className="button button-dark seller-plan-select"
                        disabled={processing || (!directPlusAvailable && !directPlusFreeTrialOpen) || directPlusActive}
                        onClick={() => choose('direct_plus')}
                      >
                        {directPlusForm.processing
                          ? (directPlusFreeTrialOpen ? 'Activating free trial…' : 'Connecting to Paystack…')
                          : directPlusActive
                            ? 'Direct Plus active'
                            : directPlusFreeTrialOpen
                              ? 'Continue with Plus (Free)'
                              : directPlusAvailable
                                ? (directInGracePeriod
                                    ? (directPlusPromoCharge ? `Renew Direct Plus (${directPlusPromoCharge})` : 'Renew Direct Plus')
                                    : (directPlusPromoCharge ? `Upgrade to Plus (${directPlusPromoCharge})` : 'Upgrade to Plus'))
                                : 'Direct Plus checkout unavailable'}
                        {!directPlusActive && (directPlusAvailable || directPlusFreeTrialOpen) && <Icon name="arrow-right" size={15} />}
                      </button>
                      {!directPlusAvailable && !directPlusFreeTrialOpen && <small className="seller-plan-unavailable">Direct Plus Paystack plan code is not configured yet.</small>}
                    </article>
                  </div>

                  <div className="seller-plan-decline">
                    <div>
                      <strong>Ready for your own campus storefront link?</strong>
                      <small>Compare Basic (₦{basicPrice.toLocaleString('en-NG')}/mo) and Pro (₦{proPrice.toLocaleString('en-NG')}/mo) shop plans with custom storefronts &amp; Store Editor.</small>
                    </div>
                    <button
                      type="button"
                      className="admin-button admin-button--outline"
                      onClick={() => setActiveMode('shop')}
                    >
                      Compare shop plans
                    </button>
                  </div>

                  <p className="seller-plan-footnote">
                    <Icon name="lock" size={13} /> Secure recurring payments are handled by Paystack. If Direct Plus expires after its 7-day grace window, existing listings stay live on Direct Free.
                  </p>
                </>
              ) : (
                <>
                  <span className="eyebrow">YOUR SELLER PLAN</span>
                  <h2>{source === 'seller-admin' ? 'Manage your shop subscription' : 'Select a paid plan to open your shop'}</h2>
                  <p className="auth-subtitle">Both Basic and Pro renew monthly through Paystack. Without an active paid plan, shop access stays locked.</p>
                  {source === 'seller-admin' && currentTier !== 'none' && (
                    <p className="auth-subtitle">
                      <a className="text-link" href={backToAdminHref}>&larr; Back to seller admin</a>
                    </p>
                  )}
                  {tierError && <div className="form-alert" role="alert">{tierError}</div>}

                  {inGracePeriod && (
                    <div className="seller-plan-alert-banner is-warning" role="alert">
                      <Icon name="lock" size={17} />
                      <div>
                        <strong>
                          Missed payment - {graceDaysRemaining || 7} {(graceDaysRemaining || 7) === 1 ? 'day' : 'days'} left before shop access is locked
                        </strong>
                        <p>
                          Your {previousTier === 'pro' ? 'Pro' : 'Basic'} payment window passed, so your shop is temporarily running on the <b>Basic tier</b>
                          {formattedGraceEnd ? ` until ${formattedGraceEnd}` : ' for 7 days'}.
                          {hasArchivedProDesign
                            ? ' Pro-only features (custom Store Editor styling, promo tags/flash sales, pre-orders, and verified badge) have been archived - shared details like your logos, banners, images, products, contacts, and Basic accent color remain intact and return automatically when you switch back to Pro.'
                            : ' Your logos, banners, images, products, contacts, and Basic accent color remain intact.'}{' '}
                          Renew below before the grace period ends to prevent your shop from being locked.
                        </p>
                      </div>
                    </div>
                  )}

                  {!inGracePeriod && hasLockedShop && (
                    <div className="seller-plan-alert-banner is-locked" role="status">
                      <Icon name="lock" size={17} />
                      <div>
                        <strong>Your shop is currently locked and hidden from buyers</strong>
                        <p>
                          Your 7-day subscription grace period ended. Your storefront is hidden on the marketplace, while all of your active products remain purchasable as individual items (manageable under{' '}
                          <Link className="text-link" href="/sell">Direct listings</Link>). Renew a Basic or Pro plan below to immediately unlock your shop
                          {hasArchivedProDesign ? ' - renewing Pro also restores your archived Store Editor designs, promo tags, pre-orders, and verified badge.' : '.'}
                        </p>
                      </div>
                    </div>
                  )}

                  <div className="seller-plan-cards">
                    <article className={`seller-plan-card${currentTier === 'basic' || (currentTier === 'none' && preselectedTier === 'basic') ? ' is-current' : ''}${basicPromo ? ' has-promo' : ''}`}>
                      <div className="seller-plan-card-title">
                        <span><Icon name="store" size={18} /></span>
                        <div>
                          <h3>Basic</h3>
                          <small>
                            {currentTier === 'basic' && planSelected
                              ? 'Current plan'
                              : inGracePeriod
                                ? 'Temporary 7-day grace tier'
                                : preselectedTier === 'basic'
                                  ? 'Selected during signup'
                                  : 'Essential storefront'}
                          </small>
                        </div>
                      </div>
                      {renderPlanPricing(basicPrice, basicPromo)}
                      <ul>
                        {(basicBenefits.length > 0 ? basicBenefits : [
                          `Up to ${basicListingLimit} product listings`,
                          `${formatPercent(basicCommissionPercentage)}% commission, split between buyer and seller`,
                          'Standard storefront appearance (logo & accent color)',
                          'Standard product cards (promo tags & flash sales on Pro)',
                          'Standard seller profile (verified badge on Pro)',
                          'Standard search & category placement',
                          'Standard in-stock listings (pre-orders on Pro)',
                          'Shareable links only (QR code posters on Pro)',
                          'CSV product export & import (up to listing limit)',
                          'Earn 50% off your next subscription with referrals',
                        ]).map((item, idx) => <li key={idx}>{item}</li>)}
                      </ul>
                      <button
                        type="button"
                        className="button button-dark seller-plan-select"
                        disabled={processing || (!basicAvailable && !basicFreeTrialOpen) || (currentTier === 'basic' && planSelected) || currentTier === 'pro'}
                        onClick={() => choose('basic')}
                      >
                        {basicForm.processing
                          ? (basicFreeTrialOpen ? 'Activating free trial…' : 'Connecting to Paystack…')
                          : currentTier === 'basic' && planSelected
                            ? 'Basic active'
                            : currentTier === 'pro'
                              ? 'Pro subscription active'
                              : basicFreeTrialOpen
                                ? 'Continue with Basic (Free)'
                                : basicAvailable
                                  ? (inGracePeriod || hasLockedShop
                                      ? (basicPromoCharge ? `Renew on Basic (${basicPromoCharge})` : 'Renew on Basic')
                                      : (basicPromoCharge ? `Continue with Basic (${basicPromoCharge})` : 'Continue with Basic'))
                                  : 'Basic checkout unavailable'}
                        {(currentTier === 'none' || inGracePeriod) && (basicAvailable || basicFreeTrialOpen) && <Icon name="arrow-right" size={15} />}
                      </button>
                      {!basicAvailable && !basicFreeTrialOpen && <small className="seller-plan-unavailable">Basic Paystack checkout is currently unavailable.</small>}
                    </article>

                    <article className={`seller-plan-card seller-plan-card-pro${currentTier === 'pro' || (currentTier === 'none' && preselectedTier === 'pro') ? ' is-current' : ''}${proPromo ? ' has-promo' : ''}`}>
                      <span className="seller-plan-popular">PRO</span>
                      <div className="seller-plan-card-title">
                        <span><Icon name="sparkles" size={18} /></span>
                        <div>
                          <h3>Pro</h3>
                          <small>{currentTier === 'pro' ? 'Current plan' : preselectedTier === 'pro' ? 'Selected during signup' : 'Grow your reach'}</small>
                        </div>
                      </div>
                      {renderPlanPricing(proPrice, proPromo)}
                      <ul>
                        {(proBenefits.length > 0 ? proBenefits : [
                          'Unlimited product listings',
                          'Full storefront editor access',
                          'Featured / Top Vendor badges',
                          'Homepage and category boost',
                          'Promo tags & scheduled flash sales',
                          'Pre-order listings with release dates',
                          'QR code posters for shop & products',
                          'Bulk CSV product import & export',
                          'Earn 50% off your next subscription with referrals',
                          `${formatPercent(proCommissionPercentage)}% commission, split between buyer and seller`,
                        ]).map((item, idx) => <li key={idx}>{item}</li>)}
                      </ul>
                      <button
                        type="button"
                        className="button button-dark seller-plan-select"
                        disabled={processing || (!proAvailable && !proFreeTrialOpen) || currentTier === 'pro'}
                        onClick={() => choose('pro')}
                      >
                        {proForm.processing
                          ? (proFreeTrialOpen ? 'Activating free trial…' : 'Connecting to Paystack…')
                          : currentTier === 'pro'
                            ? 'Pro active'
                            : proFreeTrialOpen
                              ? 'Continue with Pro (Free)'
                              : proAvailable
                                ? (inGracePeriod || hasLockedShop
                                    ? (hasArchivedProDesign
                                        ? (proPromoCharge ? `Renew Pro (${proPromoCharge}) & restore` : 'Renew Pro & restore design')
                                        : (proPromoCharge ? `Renew on Pro (${proPromoCharge})` : 'Renew on Pro'))
                                    : currentTier === 'basic'
                                      ? (proPromoCharge ? `Upgrade to Pro (${proPromoCharge})` : 'Upgrade to Pro')
                                      : (proPromoCharge ? `Continue with Pro (${proPromoCharge})` : 'Continue with Pro'))
                                : 'Pro checkout unavailable'}
                        {currentTier !== 'pro' && (proAvailable || proFreeTrialOpen) && <Icon name="arrow-right" size={15} />}
                      </button>
                      {!proAvailable && !proFreeTrialOpen && <small className="seller-plan-unavailable">Pro checkout is currently unavailable.</small>}
                    </article>
                  </div>

                  {currentTier === 'none' && !hasLockedShop && (
                    <div className="seller-plan-decline">
                      <div>
                        <strong>Prefer not to open a shop right now?</strong>
                        <small>Compare Direct Free (up to {directFreeListingLimit} items, {formatPercent(directFreeCommissionPercentage)}% split) and Direct Plus (unlimited &amp; verified, ₦{directPlusPrice.toLocaleString('en-NG')}/mo).</small>
                      </div>
                      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
                        <button
                          type="button"
                          className="admin-button admin-button--outline"
                          disabled={processing}
                          onClick={() => setActiveMode('direct')}
                        >
                          View direct plans
                        </button>
                        <button
                          type="button"
                          className="admin-button admin-button--outline"
                          disabled={processing}
                          onClick={() => choose('none')}
                        >
                          {declineForm.processing ? 'Continuing…' : 'Continue without a shop'}
                        </button>
                      </div>
                    </div>
                  )}

                  <p className="seller-plan-footnote">
                    <Icon name="lock" size={13} /> Secure recurring payments are handled by Paystack. If a subscription is not active, shop creation and storefront management remain disabled.
                  </p>
                </>
              )}
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
