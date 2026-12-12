import { Link, useForm } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';
import { formatPercent } from '../../lib/format';

type Props = {
  currentTier: 'free' | 'pro';
  planSelected: boolean;
  proPrice: number;
  freeListingLimit: number;
  freeCommissionPercentage: number;
  proCommissionPercentage: number;
  freeBenefits?: string[];
  proBenefits?: string[];
  proAvailable: boolean;
  source: 'signup' | 'seller-admin';
  storeSlug: string | null;
};

export default function SellerPlan({
  currentTier,
  planSelected,
  proPrice,
  freeListingLimit,
  freeCommissionPercentage,
  proCommissionPercentage,
  freeBenefits = [],
  proBenefits = [],
  proAvailable,
  source,
  storeSlug,
}: Props) {
  const freeForm = useForm({ tier: 'free' as const, source, store_slug: storeSlug ?? '' });
  const proForm = useForm({ tier: 'pro' as const, source, store_slug: storeSlug ?? '' });
  const processing = freeForm.processing || proForm.processing;
  const tierError = freeForm.errors.tier || proForm.errors.tier;
  const choose = (tier: 'free' | 'pro') => {
    (tier === 'free' ? freeForm : proForm).post('/seller-plan', { preserveScroll: true });
  };
  const backToAdminHref = storeSlug ? `/seller-admin?store=${encodeURIComponent(storeSlug)}` : '/seller-admin';

  return <SiteLayout title="Choose your seller plan" headerVariant="auth">
    <section className="auth-page">
      <div className="auth-shell auth-shell-register seller-plan-shell">
        <div className="auth-story auth-story-register">
          <Brand compact className="auth-brand" />
          <div className="auth-story-content">
            <span className="eyebrow eyebrow-light">SELL ON CAMPUS STORE</span>
            <h1>Choose how<br />you want to grow.</h1>
            <p>Start with the plan that fits your shop. You can upgrade to Pro whenever you’re ready.</p>
            <div className="register-perks">
              <div><span>01</span><p><b>Built for campus</b><small>Reach buyers across Covenant University.</small></p></div>
              <div><span>02</span><p><b>Simple pricing</b><small>Commission rates are clear before checkout.</small></p></div>
            </div>
          </div>
        </div>
        <div className="auth-form-side auth-form-side-register">
          <div className="auth-form-wrap seller-plan-content">
            <span className="eyebrow">YOUR SELLER PLAN</span>
            <h2>{source === 'seller-admin' ? 'Upgrade your shop to Pro' : 'Pick a plan before setting up your shop'}</h2>
            <p className="auth-subtitle">Pro renews monthly through Paystack. If renewal fails or the subscription ends, your shop returns to Free.</p>
            {source === 'seller-admin' && <p className="auth-subtitle"><Link className="text-link" href={backToAdminHref}>&larr; Back to seller admin</Link></p>}
            {tierError && <div className="form-alert" role="alert">{tierError}</div>}
            <div className="seller-plan-cards">
              <article className={`seller-plan-card${currentTier === 'free' ? ' is-current' : ''}`}>
                <div className="seller-plan-card-title"><span><Icon name="store" size={18} /></span><div><h3>Free</h3><small>{currentTier === 'free' && planSelected ? 'Current plan' : 'Start selling'}</small></div></div>
                <p className="seller-plan-price">₦0 <small>forever</small></p>
                <ul>
                  {(freeBenefits.length > 0 ? freeBenefits : [
                    `Up to ${freeListingLimit} product listings`,
                    'Clean campus storefront with accent color and logo',
                    'Standard search, category placement',
                    `${formatPercent(freeCommissionPercentage)}% commission, split between buyer and seller`,
                  ]).map((item, idx) => <li key={idx}>{item}</li>)}
                </ul>
                <button type="button" className="button button-dark seller-plan-select" disabled={processing || (currentTier === 'free' && planSelected) || currentTier === 'pro'} onClick={() => choose('free')}>
                  {currentTier === 'free' && planSelected ? 'Selected' : currentTier === 'pro' ? 'Pro subscription active' : 'Choose Free'}
                </button>
              </article>
              <article className={`seller-plan-card seller-plan-card-pro${currentTier === 'pro' ? ' is-current' : ''}`}>
                <span className="seller-plan-popular">PRO</span>
                <div className="seller-plan-card-title"><span><Icon name="sparkles" size={18} /></span><div><h3>Pro</h3><small>{currentTier === 'pro' ? 'Current plan' : 'Grow your reach'}</small></div></div>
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
                <button type="button" className="button button-dark seller-plan-select" disabled={processing || !proAvailable || currentTier === 'pro'} onClick={() => choose('pro')}>
                  {processing ? 'Connecting to Paystack…' : currentTier === 'pro' ? 'Pro active' : proAvailable ? 'Continue with Pro' : 'Pro checkout unavailable'}
                  {currentTier !== 'pro' && proAvailable && <Icon name="arrow-right" size={15} />}
                </button>
                {!proAvailable && <small className="seller-plan-unavailable">Pro checkout is being configured. You can start with Free.</small>}
              </article>
            </div>
            <p className="seller-plan-footnote"><Icon name="lock" size={13} /> Secure recurring payments are handled by Paystack. Choosing Free does not require payment details.</p>
          </div>
        </div>
      </div>
    </section>
  </SiteLayout>;
}
