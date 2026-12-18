import { Link, useForm } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';
import { formatPercent } from '../../lib/format';

type Props = {
  currentTier: 'none' | 'basic' | 'pro';
  planSelected: boolean;
  preselectedTier?: 'basic' | 'pro' | null;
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
  source: 'signup' | 'seller-admin';
  storeSlug: string | null;
};

export default function SellerPlan({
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
  source,
  storeSlug,
}: Props) {
  const basicForm = useForm({ tier: 'basic' as const, source, store_slug: storeSlug ?? '' });
  const proForm = useForm({ tier: 'pro' as const, source, store_slug: storeSlug ?? '' });
  const declineForm = useForm({ tier: 'none' as const, source, store_slug: storeSlug ?? '' });
  const processing = basicForm.processing || proForm.processing || declineForm.processing;
  const tierError = basicForm.errors.tier || proForm.errors.tier || declineForm.errors.tier;

  const choose = (tier: 'basic' | 'pro' | 'none') => {
    const targetForm = tier === 'basic' ? basicForm : tier === 'pro' ? proForm : declineForm;
    targetForm.post('/seller-plan', { preserveScroll: true });
  };

  const backToAdminHref = storeSlug ? `/seller-admin?store=${encodeURIComponent(storeSlug)}` : '/seller-admin';
  const formattedGraceEnd = graceEndsAt
    ? (() => {
        const parsed = new Date(graceEndsAt);
        return Number.isNaN(parsed.getTime())
          ? null
          : parsed.toLocaleDateString('en-NG', { month: 'short', day: 'numeric', year: 'numeric' });
      })()
    : null;

  return (
    <SiteLayout title="Choose your seller plan" headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell auth-shell-register seller-plan-shell">
          <div className="auth-story auth-story-register">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">SELL ON CAMPUS STORE</span>
              <h1>Choose the plan<br />that launches your shop.</h1>
              <p>Opening and running a campus shop requires an active Basic or Pro subscription billed monthly through Paystack.</p>
              <div className="register-perks">
                <div><span>01</span><p><b>Built for campus</b><small>Reach buyers across Covenant University.</small></p></div>
                <div><span>02</span><p><b>Transparent billing</b><small>Commission rates are shown clearly before checkout.</small></p></div>
              </div>
            </div>
          </div>
          <div className="auth-form-side auth-form-side-register">
            <div className="auth-form-wrap seller-plan-content">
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
                      Missed payment — {graceDaysRemaining || 7} {(graceDaysRemaining || 7) === 1 ? 'day' : 'days'} left before shop access is locked
                    </strong>
                    <p>
                      Your {previousTier === 'pro' ? 'Pro' : 'Basic'} payment window passed, so your shop is temporarily running on the <b>Basic tier</b>
                      {formattedGraceEnd ? ` until ${formattedGraceEnd}` : ' for 7 days'}.
                      {hasArchivedProDesign
                        ? ' Custom Store Editor styling has been archived (your logos, banners, images, and Basic accent color remain intact) and returns automatically when you renew Pro.'
                        : ' Your logos, banners, images, and Basic accent color remain intact.'}{' '}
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
                      {hasArchivedProDesign ? ' — renewing Pro also restores all of your saved custom Store Editor designs and promo tags.' : '.'}
                    </p>
                  </div>
                </div>
              )}

              <div className="seller-plan-cards">
                <article className={`seller-plan-card${currentTier === 'basic' || (currentTier === 'none' && preselectedTier === 'basic') ? ' is-current' : ''}`}>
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
                  <p className="seller-plan-price">₦{basicPrice.toLocaleString('en-NG')} <small>/ month</small></p>
                  <ul>
                    {(basicBenefits.length > 0 ? basicBenefits : [
                      `Up to ${basicListingLimit} product listings`,
                      `${formatPercent(basicCommissionPercentage)}% commission, split between buyer and seller`,
                      'Standard storefront appearance (logo & accent color)',
                      'Standard product cards (no promo tags)',
                      'Standard seller profile (verified badge on Pro)',
                      'Standard search & category placement',
                    ]).map((item, idx) => <li key={idx}>{item}</li>)}
                  </ul>
                  <button
                    type="button"
                    className="button button-dark seller-plan-select"
                    disabled={processing || !basicAvailable || (currentTier === 'basic' && planSelected) || currentTier === 'pro'}
                    onClick={() => choose('basic')}
                  >
                    {basicForm.processing
                      ? 'Connecting to Paystack…'
                      : currentTier === 'basic' && planSelected
                        ? 'Basic active'
                        : currentTier === 'pro'
                          ? 'Pro subscription active'
                          : basicAvailable
                            ? (inGracePeriod || hasLockedShop ? 'Renew on Basic' : 'Continue with Basic')
                            : 'Basic checkout unavailable'}
                    {(currentTier === 'none' || inGracePeriod) && basicAvailable && <Icon name="arrow-right" size={15} />}
                  </button>
                  {!basicAvailable && <small className="seller-plan-unavailable">Basic Paystack checkout is currently unavailable.</small>}
                </article>

                <article className={`seller-plan-card seller-plan-card-pro${currentTier === 'pro' || (currentTier === 'none' && preselectedTier === 'pro') ? ' is-current' : ''}`}>
                  <span className="seller-plan-popular">PRO</span>
                  <div className="seller-plan-card-title">
                    <span><Icon name="sparkles" size={18} /></span>
                    <div>
                      <h3>Pro</h3>
                      <small>{currentTier === 'pro' ? 'Current plan' : preselectedTier === 'pro' ? 'Selected during signup' : 'Grow your reach'}</small>
                    </div>
                  </div>
                  <p className="seller-plan-price">₦{proPrice.toLocaleString('en-NG')} <small>/ month</small></p>
                  <ul>
                    {(proBenefits.length > 0 ? proBenefits : [
                      'Unlimited product listings',
                      'Full storefront editor access',
                      'Featured / Top Vendor badges',
                      'Homepage and category boost',
                      'Product promo tags',
                      `${formatPercent(proCommissionPercentage)}% commission, split between buyer and seller`,
                    ]).map((item, idx) => <li key={idx}>{item}</li>)}
                  </ul>
                  <button
                    type="button"
                    className="button button-dark seller-plan-select"
                    disabled={processing || !proAvailable || currentTier === 'pro'}
                    onClick={() => choose('pro')}
                  >
                    {proForm.processing
                      ? 'Connecting to Paystack…'
                      : currentTier === 'pro'
                        ? 'Pro active'
                        : proAvailable
                          ? (inGracePeriod || hasLockedShop
                              ? (hasArchivedProDesign ? 'Renew Pro & restore design' : 'Renew on Pro')
                              : currentTier === 'basic'
                                ? 'Upgrade to Pro'
                                : 'Continue with Pro')
                          : 'Pro checkout unavailable'}
                    {currentTier !== 'pro' && proAvailable && <Icon name="arrow-right" size={15} />}
                  </button>
                  {!proAvailable && <small className="seller-plan-unavailable">Pro checkout is currently unavailable.</small>}
                </article>
              </div>

              {currentTier === 'none' && !hasLockedShop && (
                <div className="seller-plan-decline">
                  <div>
                    <strong>Prefer not to subscribe right now?</strong>
                    <small>You will not have shop access, and you can list up to 10 individual items on Direct Free (20% split commission) or upgrade to Direct Plus for unlimited items.</small>
                  </div>
                  <button
                    type="button"
                    className="admin-button admin-button--outline"
                    disabled={processing}
                    onClick={() => choose('none')}
                  >
                    {declineForm.processing ? 'Continuing…' : 'Continue without a shop'}
                  </button>
                </div>
              )}

              <p className="seller-plan-footnote">
                <Icon name="lock" size={13} /> Secure recurring payments are handled by Paystack. If a subscription is not active, shop creation and storefront management remain disabled.
              </p>
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
