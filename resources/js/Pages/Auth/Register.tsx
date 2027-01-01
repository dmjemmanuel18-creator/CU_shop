import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import Icon from '../../Components/Icon';
import PasswordInput from '../../Components/PasswordInput';
import SocialContactInput from '../../Components/SocialContactInput';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../../lib/phoneInput';
import type { SocialContactChannel } from '../../Components/SellerContactLinks';
import SiteLayout, { Brand } from '../../Components/SiteLayout';
import { formatPercent } from '../../lib/format';
import type { SharedProps } from '../../types';

type SignupStage = 'role' | 'shop-preference' | 'plan' | 'details' | 'billing';

type PlanSummary = {
  price: number;
  commissionPercentage: number;
  listingLimit?: number;
  benefits: string[];
  available: boolean;
};

type Props = {
  campusZones: string[];
  checkoutRedirect?: boolean;
  referralCode?: string;
  sellerPlans?: {
    basic: PlanSummary;
    pro: PlanSummary;
    noShop?: {
      commissionPercentage: number;
      listingLimit: number;
    };
    direct?: {
      free: PlanSummary;
      plus: PlanSummary;
    };
  };
};

function normalizeErrors(raw?: Record<string, string | string[]>): Record<string, string | undefined> {
  if (!raw) return {};
  const result: Record<string, string | undefined> = {};
  for (const [key, value] of Object.entries(raw)) {
    const first = Array.isArray(value) ? value[0] : value;
    if (first) result[key] = first;
  }
  return result;
}

export default function Register({ campusZones, checkoutRedirect = false, referralCode = '', sellerPlans }: Props) {
  const { errors: rawPageErrors } = usePage<SharedProps>().props;
  const pageErrors = normalizeErrors(rawPageErrors);
  const initialStage: SignupStage = (pageErrors.billing_hostel || pageErrors.billing_room)
    ? 'billing'
    : (pageErrors.email || pageErrors.name || pageErrors.student_id || pageErrors.phone || pageErrors.password || pageErrors.password_confirmation)
      ? 'details'
      : 'role';

  const [stage, setStage] = useState<SignupStage>(initialStage);
  const [direction, setDirection] = useState<'forward' | 'backward'>('forward');
  const [checkingEmail, setCheckingEmail] = useState(false);
  const emailInputRef = useRef<HTMLInputElement | null>(null);
  const form = useForm({
    role: '' as '' | 'customer' | 'vendor',
    open_shop: null as boolean | null,
    selected_plan: '' as '' | 'basic' | 'pro' | 'direct_free' | 'direct_plus',
    name: '',
    email: '',
    student_id: '',
    phone: '',
    whatsapp_number: '',
    telegram_handle: '',
    snapchat_handle: '',
    instagram_handle: '',
    tiktok_handle: '',
    billing_hostel: '',
    billing_room: '',
    referral_code: referralCode,
    password: '',
    password_confirmation: '',
  });
  const [socialChannel, setSocialChannel] = useState<SocialContactChannel>('whatsapp');
  const [socialHandle, setSocialHandle] = useState('');
  const errors: Record<string, string | undefined> = { ...pageErrors, ...form.errors };
  const primaryError = errors.email
    || errors.role
    || errors.student_id
    || errors.password
    || errors.password_confirmation
    || errors.name
    || errors.billing_hostel
    || errors.billing_room
    || Object.values(errors).find(Boolean);

  const basicPlan: PlanSummary = sellerPlans?.basic ?? {
    price: 2500,
    commissionPercentage: 15,
    listingLimit: 10,
    benefits: [
      'Up to 10 product listings',
      '15% commission, split between buyer and seller',
      'Standard storefront appearance (logo & accent color)',
      'Standard product cards (promo tags & flash sales on Pro)',
      'Standard seller profile (verified badge on Pro)',
      'Standard search & category placement',
      'Standard in-stock listings (pre-orders on Pro)',
      'Shareable links only (QR code posters on Pro)',
      'CSV product export & import (up to listing limit)',
      'Earn 50% off your next subscription with referrals',
    ],
    available: true,
  };

  const noShopPlan = sellerPlans?.noShop ?? { commissionPercentage: 20, listingLimit: 10 };
  const directFreePlan: PlanSummary = sellerPlans?.direct?.free ?? {
    price: 0,
    commissionPercentage: noShopPlan.commissionPercentage,
    listingLimit: noShopPlan.listingLimit,
    benefits: [
      `Up to ${noShopPlan.listingLimit} individual item listings`,
      `${formatPercent(noShopPlan.commissionPercentage)}% commission, split between buyer and seller`,
      'Standard seller profile (verified badge on Plus)',
      'Standard in-stock listings (pre-orders on Plus)',
      'Shareable listing links (QR code posters on Plus)',
      'Individual listing links only (seller profile page on Plus)',
      'Earn a commission-free week with referrals',
      'Commission-free contact checkout (WhatsApp / phone)',
      'No monthly fee - upgrade to Direct Plus or a shop anytime',
    ],
    available: true,
  };
  const directPlusPlan: PlanSummary = sellerPlans?.direct?.plus ?? {
    price: 3000,
    commissionPercentage: 15,
    benefits: [
      'Unlimited individual item listings',
      '15% lower commission, split between buyer and seller',
      'Verified Campus Seller badge (@stu.cu.edu.ng or CU ID)',
      'Pre-order listings with release dates',
      'Shareable QR code posters for every listing',
      'Public direct seller profile page (/sellers/your-name)',
      'Earn 50% off your next subscription with referrals',
      'Commission-free contact checkout (WhatsApp / phone)',
      'Direct Paystack card & bank transfer payouts',
    ],
    available: true,
  };
  const noShopSummary = `View Free (₦0/mo · up to ${directFreePlan.listingLimit ?? 10} items, ${formatPercent(directFreePlan.commissionPercentage)}% split) & Plus (₦${directPlusPlan.price.toLocaleString('en-NG')}/mo · unlimited, ${formatPercent(directPlusPlan.commissionPercentage)}% split & verification).`;

  const proPlan: PlanSummary = sellerPlans?.pro ?? {
    price: 5000,
    commissionPercentage: 10,
    benefits: [
      'Unlimited product listings',
      'Full storefront editor access',
      'Featured / Top Vendor badges',
      'Homepage and category boost',
      'Promo tags & scheduled flash sales',
      'Pre-order listings with release dates',
      'QR code posters for shop & products',
      'Bulk CSV product import & export',
      'Earn 50% off your next subscription with referrals',
      '10% commission, split between buyer and seller',
    ],
    available: true,
  };

  function transitionTo(nextStage: SignupStage, nextDirection: 'forward' | 'backward' = 'forward') {
    setDirection(nextDirection);
    setStage(nextStage);
  }

  function chooseRole(role: 'customer' | 'vendor') {
    form.clearErrors('role');
    form.setData((current) => ({ ...current, role, open_shop: null, selected_plan: '' }));
    transitionTo(role === 'vendor' ? 'shop-preference' : 'details');
  }

  function chooseShopPreference(openShop: boolean) {
    form.clearErrors('open_shop', 'selected_plan');
    form.setData((current) => ({ ...current, open_shop: openShop, selected_plan: '' }));
    transitionTo('plan');
  }

  function chooseSignupPlan(plan: 'basic' | 'pro' | 'direct_free' | 'direct_plus') {
    form.clearErrors('open_shop', 'selected_plan');
    const isShopTier = plan === 'basic' || plan === 'pro';
    form.setData((current) => ({
      ...current,
      open_shop: isShopTier,
      selected_plan: plan,
    }));
    transitionTo('details');
  }

  function switchPlanGroup(openShop: boolean) {
    form.clearErrors('open_shop', 'selected_plan');
    form.setData((current) => ({
      ...current,
      open_shop: openShop,
      selected_plan: '',
    }));
  }

  function declinePaidPlan() {
    switchPlanGroup(false);
  }

  async function continueToBilling(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    form.clearErrors('email', 'password', 'password_confirmation');

    if (form.data.password.length < 8) {
      form.setError('password', 'Password must be at least 8 characters.');
      return;
    }

    if (form.data.password !== form.data.password_confirmation) {
      form.setError('password_confirmation', 'The password confirmation does not match.');
      return;
    }

    const trimmedEmail = form.data.email.trim();
    if (!trimmedEmail) {
      form.setError('email', 'Enter your email address.');
      emailInputRef.current?.focus();
      return;
    }

    setCheckingEmail(true);
    try {
      const response = await fetch(`/api/auth/check-email?email=${encodeURIComponent(trimmedEmail)}`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      if (response.ok) {
        const result = (await response.json()) as { available?: boolean; message?: string | null };
        if (result.available === false) {
          form.setError('email', result.message || 'This email address is already in use by another account. Please log in instead.');
          requestAnimationFrame(() => emailInputRef.current?.focus());
          return;
        }
      }
    } catch {
      // Fall through to server-side validation on submit if offline check fails.
    } finally {
      setCheckingEmail(false);
    }

    transitionTo('billing');
  }

  function submitRegistration(skipBilling = false) {
    form.transform((data) => skipBilling ? {
      ...data,
      billing_hostel: '', billing_room: '',
    } : data);
    form.post('/register', {
      preserveState: true,
      preserveScroll: true,
      onError: (submitErrors) => {
        const hasBillingError = Object.keys(submitErrors).some((key) => key.startsWith('billing_'));
        if (hasBillingError) {
          transitionTo('billing', 'backward');
          return;
        }
        if (submitErrors.role && !form.data.role) {
          transitionTo('role', 'backward');
          return;
        }
        transitionTo('details', 'backward');
        if (submitErrors.email) {
          window.setTimeout(() => emailInputRef.current?.focus(), 0);
        }
      },
    });
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    submitRegistration();
  }

  const isSeller = form.data.role === 'vendor';
  const isPlanStage = stage === 'plan';

  return (
    <SiteLayout title="Create an account" headerVariant="auth">
      <section className="auth-page">
        <div className={`auth-shell auth-shell-register${isPlanStage ? ' seller-plan-shell' : ''}`}>
          <div className="auth-story auth-story-register">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">A LITTLE MORE CAMPUS, ONLINE</span>
              <h1>Find your people.<br />Make your thing.</h1>
              <p>Join the marketplace made for Covenant University. Shop student finds or set up a home for your own idea.</p>
              <div className="register-perks">
                <div><span>01</span><p><b>One campus marketplace</b><small>Stores and one-of-a-kind finds, together.</small></p></div>
                <div><span>02</span><p><b>Made for student sellers</b><small>Your own link, ready to share.</small></p></div>
                <div><span>03</span><p><b>Easy to find on campus</b><small>Connect with people right here at CU.</small></p></div>
              </div>
            </div>
            <span className="auth-story-orbit orbit-a" aria-hidden="true" /><span className="auth-story-orbit orbit-b" aria-hidden="true" />
            <span className="auth-side-caption">COVENANT UNIVERSITY · OTA, OGUN STATE</span>
          </div>

          <div className="auth-form-side auth-form-side-register">
            <div className={`auth-form-wrap signup-stage-content signup-stage-content-${direction}${isPlanStage ? ' seller-plan-content' : ''}`} key={stage}>
              {stage === 'role' && <>
                <span className="eyebrow">YOUR CAMPUS, YOUR CALL</span>
                <h2>How will you use Campus Store?</h2>
                <p className="auth-subtitle">Choose an account type to get started.</p>
                {checkoutRedirect && <div className="form-alert" role="status">Sign in or create an account to continue your checkout. Your cart items are saved.</div>}
                {typeof window !== 'undefined' && (() => {
                  const promoParam = new URLSearchParams(window.location.search).get('promo')?.trim();
                  if (!promoParam) return null;
                  return (
                    <div className="seller-trial-banner seller-trial-banner--active" role="status" style={{ marginBottom: 14 }}>
                      <span className="seller-trial-icon" aria-hidden="true"><Icon name="sparkles" size={16} /></span>
                      <div className="seller-trial-banner-copy">
                        <strong>Promo offer waiting for you</strong>
                        <span>
                          {promoParam === '1'
                            ? 'Finish creating and verifying your account, then claim your open free trial or promo offer from Redeem Code.'
                            : <>Finish creating and verifying your account, then apply code <code>{promoParam.toUpperCase()}</code> at Redeem Code.</>}
                        </span>
                      </div>
                    </div>
                  );
                })()}
                {primaryError && (
                  <div className="form-alert" role="alert">
                    {primaryError}
                    {errors.email && <Link href="/login">Log in instead →</Link>}
                  </div>
                )}
                <div className="signup-choice-list" aria-label="Choose your account type">
                  <button className="signup-choice-card" type="button" onClick={() => chooseRole('customer')}>
                    <span className="signup-choice-icon"><Icon name="shopping-bag" size={19} /></span>
                    <span><b>Buyer</b><small>Browse and buy campus finds.</small></span>
                    <Icon name="arrow-right" size={16} />
                  </button>
                  <button className="signup-choice-card" type="button" onClick={() => chooseRole('vendor')}>
                    <span className="signup-choice-icon"><Icon name="store" size={19} /></span>
                    <span><b>Seller</b><small>Share your products on campus.</small></span>
                    <Icon name="arrow-right" size={16} />
                  </button>
                </div>
              </>}

              {stage === 'shop-preference' && <>
                <button className="signup-back-button" type="button" onClick={() => transitionTo('role', 'backward')}><Icon name="arrow-left" size={14} />Back</button>
                <span className="eyebrow">SELL ON CAMPUS STORE</span>
                <h2>Would you like to open a shop?</h2>
                <p className="auth-subtitle">Opening a shop requires a paid Basic or Pro monthly subscription. Sellers without a paid plan do not get shop access.</p>
                {primaryError && (
                  <div className="form-alert" role="alert">
                    {primaryError}
                    {errors.email && <Link href="/login">Log in instead →</Link>}
                  </div>
                )}
                <div className="signup-choice-list" aria-label="Choose whether to open a shop">
                  <button className="signup-choice-card" type="button" onClick={() => chooseShopPreference(true)}>
                    <span className="signup-choice-icon"><Icon name="store" size={19} /></span>
                    <span><b>With a shop</b><small>View Basic (₦{basicPlan.price.toLocaleString('en-NG')}/mo) &amp; Pro (₦{proPlan.price.toLocaleString('en-NG')}/mo) plans.</small></span>
                    <Icon name="arrow-right" size={16} />
                  </button>
                  <button className="signup-choice-card" type="button" onClick={() => chooseShopPreference(false)}>
                    <span className="signup-choice-icon"><Icon name="user" size={19} /></span>
                    <span><b>Without a shop</b><small>{noShopSummary}</small></span>
                    <Icon name="arrow-right" size={16} />
                  </button>
                </div>
              </>}

              {stage === 'plan' && form.data.open_shop === true && <>
                <button className="signup-back-button" type="button" onClick={() => transitionTo('shop-preference', 'backward')}><Icon name="arrow-left" size={14} />Back</button>
                <span className="eyebrow">CHOOSE YOUR SHOP PLAN</span>
                <h2>Compare Basic and Pro plans</h2>
                <p className="auth-subtitle">Select one of the two paid tiers below to complete checkout after activating your email. If you prefer not to pay for a shop, compare Direct Free &amp; Plus tiers instead.</p>
                <div className="seller-plan-cards" aria-label="Paid shop plans">
                  <article className={`seller-plan-card${form.data.selected_plan === 'basic' ? ' is-current' : ''}`}>
                    <div className="seller-plan-card-title">
                      <span><Icon name="store" size={18} /></span>
                      <div><h3>Basic</h3><small>Essential campus shop</small></div>
                    </div>
                    <p className="seller-plan-price">₦{basicPlan.price.toLocaleString('en-NG')} <small>/ month</small></p>
                    <ul>
                      {(basicPlan.benefits.length > 0 ? basicPlan.benefits : [
                        `Up to ${basicPlan.listingLimit ?? 10} product listings`,
                        `${formatPercent(basicPlan.commissionPercentage)}% commission, split between buyer and seller`,
                        'Standard storefront appearance (logo & accent color)',
                        'Standard product cards (no promo tags)',
                        'Standard seller profile (verified badge on Pro)',
                        'Standard search & category placement',
                      ]).map((item, idx) => <li key={idx}>{item}</li>)}
                    </ul>
                    <button type="button" className="button button-dark seller-plan-select" onClick={() => chooseSignupPlan('basic')}>
                      Choose Basic <Icon name="arrow-right" size={15} />
                    </button>
                  </article>

                  <article className={`seller-plan-card seller-plan-card-pro${form.data.selected_plan === 'pro' ? ' is-current' : ''}`}>
                    <span className="seller-plan-popular">PRO</span>
                    <div className="seller-plan-card-title">
                      <span><Icon name="sparkles" size={18} /></span>
                      <div><h3>Pro</h3><small>Grow your reach</small></div>
                    </div>
                    <p className="seller-plan-price">₦{proPlan.price.toLocaleString('en-NG')} <small>/ month</small></p>
                    <ul>
                      {(proPlan.benefits.length > 0 ? proPlan.benefits : [
                        'Unlimited product listings',
                        'Full storefront editor access',
                        'Featured / Top Vendor badges',
                        'Homepage and category boost',
                        'Product promo tags',
                        `${formatPercent(proPlan.commissionPercentage)}% commission, split between buyer and seller`,
                      ]).map((item, idx) => <li key={idx}>{item}</li>)}
                    </ul>
                    <button type="button" className="button button-dark seller-plan-select" onClick={() => chooseSignupPlan('pro')}>
                      Choose Pro <Icon name="arrow-right" size={15} />
                    </button>
                  </article>
                </div>

                <div className="seller-plan-decline">
                  <div>
                    <strong>Don’t want a shop subscription right now?</strong>
                    <small>Compare Direct Free (up to {directFreePlan.listingLimit ?? 10} items, ₦0/mo) and Direct Plus (unlimited &amp; verified, ₦{directPlusPlan.price.toLocaleString('en-NG')}/mo) without a shop.</small>
                  </div>
                  <button type="button" className="admin-button admin-button--outline" onClick={declinePaidPlan}>
                    Compare direct plans
                  </button>
                </div>
              </>}

              {stage === 'plan' && form.data.open_shop === false && <>
                <button className="signup-back-button" type="button" onClick={() => transitionTo('shop-preference', 'backward')}><Icon name="arrow-left" size={14} />Back</button>
                <span className="eyebrow">CHOOSE YOUR DIRECT SELLER PLAN</span>
                <h2>Compare Free and Plus plans</h2>
                <p className="auth-subtitle">Sell individual items directly on Campus Store without opening a shop. Start for free or choose Plus for unlimited listings, lower commission, and verification.</p>
                <div className="seller-plan-cards" aria-label="Direct seller plans">
                  <article className={`seller-plan-card${form.data.selected_plan === 'direct_free' ? ' is-current' : ''}`}>
                    <div className="seller-plan-card-title">
                      <span><Icon name="box" size={18} /></span>
                      <div><h3>Free</h3><small>Start selling directly</small></div>
                    </div>
                    <p className="seller-plan-price">₦0 <small>/ month</small></p>
                    <ul>
                      {directFreePlan.benefits.map((item, idx) => <li key={idx}>{item}</li>)}
                    </ul>
                    <button type="button" className="button button-dark seller-plan-select" onClick={() => chooseSignupPlan('direct_free')}>
                      Choose Free <Icon name="arrow-right" size={15} />
                    </button>
                  </article>

                  <article className={`seller-plan-card seller-plan-card-pro${form.data.selected_plan === 'direct_plus' ? ' is-current' : ''}`}>
                    <span className="seller-plan-popular">PLUS</span>
                    <div className="seller-plan-card-title">
                      <span><Icon name="sparkles" size={18} /></span>
                      <div><h3>Plus</h3><small>Unlimited &amp; verified</small></div>
                    </div>
                    <p className="seller-plan-price">₦{directPlusPlan.price.toLocaleString('en-NG')} <small>/ month</small></p>
                    <ul>
                      {directPlusPlan.benefits.map((item, idx) => <li key={idx}>{item}</li>)}
                    </ul>
                    <button type="button" className="button button-dark seller-plan-select" onClick={() => chooseSignupPlan('direct_plus')}>
                      Choose Plus <Icon name="arrow-right" size={15} />
                    </button>
                  </article>
                </div>

                <div className="seller-plan-decline">
                  <div>
                    <strong>Want your own campus storefront link instead?</strong>
                    <small>Compare Basic (₦{basicPlan.price.toLocaleString('en-NG')}/mo) and Pro (₦{proPlan.price.toLocaleString('en-NG')}/mo) shop plans with custom storefronts.</small>
                  </div>
                  <button type="button" className="admin-button admin-button--outline" onClick={() => switchPlanGroup(true)}>
                    Compare shop plans
                  </button>
                </div>
              </>}

              {stage === 'details' && <>
                <button
                  className="signup-back-button"
                  type="button"
                  onClick={() => transitionTo(isSeller ? 'plan' : 'role', 'backward')}
                >
                  <Icon name="arrow-left" size={14} />Back
                </button>
                <span className="eyebrow">{isSeller ? 'JOIN AS A SELLER' : 'JOIN AS A BUYER'}</span>
                <h2>{isSeller ? 'Create your seller account' : 'Create your buyer account'}</h2>
                <p className="auth-subtitle">Add your details to become part of Campus Store.</p>
                {isSeller && form.data.open_shop && form.data.selected_plan && (
                  <div className="signup-plan-pill">
                    <span>
                      Selected shop tier: <strong>{form.data.selected_plan === 'pro' ? `Pro (₦${proPlan.price.toLocaleString('en-NG')}/mo)` : `Basic (₦${basicPlan.price.toLocaleString('en-NG')}/mo)`}</strong>
                    </span>
                    <button type="button" onClick={() => transitionTo('plan', 'backward')}>Change plan</button>
                  </div>
                )}
                {isSeller && form.data.open_shop === false && (
                  <div className="signup-plan-pill">
                    <span>
                      Selected direct tier: <strong>{form.data.selected_plan === 'direct_plus' ? `Plus (₦${directPlusPlan.price.toLocaleString('en-NG')}/mo)` : 'Free (₦0/mo · up to ' + (directFreePlan.listingLimit ?? 10) + ' items)'}</strong>
                    </span>
                    <button type="button" onClick={() => transitionTo('plan', 'backward')}>Change plan</button>
                  </div>
                )}
                {checkoutRedirect && <div className="form-alert" role="status">Create an account to continue your checkout. Your cart items are saved.</div>}
                {primaryError && (
                  <div className="form-alert" role="alert">
                    {primaryError}
                    {errors.email && <Link href="/login">Log in instead →</Link>}
                  </div>
                )}

                <form onSubmit={continueToBilling} className="auth-form">
                  <input type="hidden" name="role" value={form.data.role} />
                  {isSeller && <input type="hidden" name="open_shop" value={String(form.data.open_shop)} />}
                  {isSeller && form.data.selected_plan && <input type="hidden" name="selected_plan" value={form.data.selected_plan} />}
                  <label htmlFor="name">Full name</label>
                  <input
                    id="name"
                    name="name"
                    type="text"
                    value={form.data.name}
                    onChange={(event) => {
                      if (form.errors.name) form.clearErrors('name');
                      form.setData('name', event.target.value);
                    }}
                    placeholder="Your name"
                    autoComplete="name"
                    aria-invalid={Boolean(errors.name)}
                    aria-describedby={errors.name ? 'register-name-error' : undefined}
                    required
                    autoFocus
                  />
                  {errors.name && <span id="register-name-error" className="field-error" role="alert">{errors.name}</span>}
                  <label htmlFor="email">Email address</label>
                  <input
                    ref={emailInputRef}
                    id="email"
                    name="email"
                    type="email"
                    value={form.data.email}
                    onChange={(event) => {
                      if (form.errors.email) form.clearErrors('email');
                      form.setData('email', event.target.value);
                    }}
                    placeholder="you@covenantuniversity.edu.ng"
                    autoComplete="email"
                    aria-invalid={Boolean(errors.email)}
                    aria-describedby={errors.email ? 'register-email-error' : undefined}
                    required
                  />
                  {errors.email && <span id="register-email-error" className="field-error" role="alert">{errors.email}</span>}
                  <div className="auth-field-pair">
                    <div>
                      <label htmlFor="student_id">Matric/Reg No. <span>(optional)</span></label>
                      <input
                        id="student_id"
                        name="student_id"
                        type="text"
                        value={form.data.student_id}
                        onChange={(event) => {
                          if (form.errors.student_id) form.clearErrors('student_id');
                          form.setData('student_id', event.target.value);
                        }}
                        placeholder="25XX00000/2X0XXXX"
                        autoComplete="off"
                        aria-invalid={Boolean(errors.student_id)}
                        aria-describedby={errors.student_id ? 'register-student-id-error' : undefined}
                      />
                      {errors.student_id && <span id="register-student-id-error" className="field-error" role="alert">{errors.student_id}</span>}
                    </div>
                    <div>
                      <label htmlFor="phone">Phone <span>(optional)</span></label>
                      <input
                        id="phone"
                        name="phone"
                        {...PHONE_INPUT_PROPS}
                        value={form.data.phone}
                        onChange={(event) => {
                          if (form.errors.phone) form.clearErrors('phone');
                          form.setData('phone', sanitizePhoneInput(event.target.value));
                        }}
                        placeholder="0800 000 0000"
                        maxLength={24}
                        aria-invalid={Boolean(errors.phone)}
                        aria-describedby={errors.phone ? 'register-phone-error' : undefined}
                      />
                      {errors.phone && <span id="register-phone-error" className="field-error" role="alert">{errors.phone}</span>}
                    </div>
                  </div>
                  <SocialContactInput
                    idPrefix="register-social"
                    label="Social contact"
                    channel={socialChannel}
                    value={socialHandle}
                    onChannelChange={(nextChannel) => {
                      setSocialChannel(nextChannel);
                      form.setData({
                        ...form.data,
                        whatsapp_number: nextChannel === 'whatsapp' ? socialHandle : '',
                        telegram_handle: nextChannel === 'telegram' ? socialHandle : '',
                        snapchat_handle: nextChannel === 'snapchat' ? socialHandle : '',
                        instagram_handle: nextChannel === 'instagram' ? socialHandle : '',
                        tiktok_handle: nextChannel === 'tiktok' ? socialHandle : '',
                      });
                    }}
                    onValueChange={(nextValue) => {
                      setSocialHandle(nextValue);
                      form.setData({
                        ...form.data,
                        whatsapp_number: socialChannel === 'whatsapp' ? nextValue : '',
                        telegram_handle: socialChannel === 'telegram' ? nextValue : '',
                        snapchat_handle: socialChannel === 'snapchat' ? nextValue : '',
                        instagram_handle: socialChannel === 'instagram' ? nextValue : '',
                        tiktok_handle: socialChannel === 'tiktok' ? nextValue : '',
                      });
                    }}
                    error={errors.whatsapp_number || errors.telegram_handle || errors.snapchat_handle || errors.instagram_handle || errors.tiktok_handle}
                  />
                  <label htmlFor="password">Create a password</label>
                  <PasswordInput
                    id="password"
                    name="password"
                    value={form.data.password}
                    onChange={(event) => {
                      if (form.errors.password) form.clearErrors('password');
                      form.setData('password', event.target.value);
                    }}
                    placeholder="At least 8 characters"
                    autoComplete="new-password"
                    aria-invalid={Boolean(errors.password)}
                    aria-describedby={errors.password ? 'register-password-error' : undefined}
                    required
                  />
                  {errors.password && <span id="register-password-error" className="field-error" role="alert">{errors.password}</span>}
                  <label htmlFor="password_confirmation">Confirm password</label>
                  <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    value={form.data.password_confirmation}
                    onChange={(event) => {
                      if (form.errors.password_confirmation) form.clearErrors('password_confirmation');
                      form.setData('password_confirmation', event.target.value);
                    }}
                    placeholder="Enter it again"
                    autoComplete="new-password"
                    aria-invalid={Boolean(errors.password_confirmation)}
                    aria-describedby={errors.password_confirmation ? 'register-password-confirmation-error' : undefined}
                    required
                  />
                  {errors.password_confirmation && <span id="register-password-confirmation-error" className="field-error" role="alert">{errors.password_confirmation}</span>}
                  <label htmlFor="referral_code">Referral / ambassador code <span>(optional)</span></label>
                  <input
                    id="referral_code"
                    name="referral_code"
                    type="text"
                    value={form.data.referral_code}
                    onChange={(event) => form.setData('referral_code', event.target.value.toUpperCase())}
                    placeholder="e.g. CU-JOHN12"
                    maxLength={32}
                    autoComplete="off"
                  />
                  {errors.referral_code && <span className="field-error" role="alert">{errors.referral_code}</span>}
                  <button className="button button-dark auth-submit" type="submit" disabled={checkingEmail}>
                    {checkingEmail ? 'Checking email…' : 'Continue to billing details'} <Icon name="arrow-right" size={16} />
                  </button>
                  <p className="terms-note">
                    By continuing, you agree to the <Link href="/terms">Terms of Service</Link>, <Link href="/privacy">Privacy Policy</Link>, and <Link href="/refund-policy">Refund Policy</Link>.
                  </p>
                </form>

                <p className="auth-switch">Already have an account? <Link href="/login">Log in</Link></p>
                <div className="auth-currency"><span>₦</span> Local campus finds, priced in Nigerian naira.</div>
              </>}

              {stage === 'billing' && <>
                <div className="signup-billing-top"><button className="signup-billing-back" type="button" onClick={() => transitionTo('details', 'backward')}><Icon name="arrow-left" size={14} />Back</button><button type="button" onClick={() => submitRegistration(true)} disabled={form.processing}>Skip for now <Icon name="arrow-right" size={14} /></button></div>
                <span className="eyebrow">BILLING DETAILS · OPTIONAL</span>
                <h2>Add billing information</h2>
                <p className="auth-subtitle">Use these details for billing records. You can update them anytime in your profile.</p>
                <div className="signup-billing-account"><span><Icon name="user" size={17} /></span><div><b>{form.data.name}</b><small>{form.data.email}{form.data.phone ? ` · ${form.data.phone}` : ''}</small></div></div>
                {primaryError && <div className="form-alert" role="alert">{errors.billing_hostel || errors.billing_room || primaryError}</div>}
                <form onSubmit={submit} className="auth-form signup-billing-form">
                  <label htmlFor="billing_hostel">Hostel / hall</label>
                  <select id="billing_hostel" name="billing_hostel" value={form.data.billing_hostel} aria-invalid={Boolean(errors.billing_hostel)} aria-describedby={errors.billing_hostel ? 'register-billing-hostel-error' : undefined} onChange={(event) => form.setData('billing_hostel', event.target.value)}>
                    <option value="">Choose your hostel</option>
                    {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
                  </select>
                  {errors.billing_hostel && <span id="register-billing-hostel-error" className="field-error" role="alert">{errors.billing_hostel}</span>}
                  <label htmlFor="billing_room">Room number <span>(optional)</span></label>
                  <input id="billing_room" name="billing_room" type="text" value={form.data.billing_room} aria-invalid={Boolean(errors.billing_room)} aria-describedby={errors.billing_room ? 'register-billing-room-error' : undefined} onChange={(event) => form.setData('billing_room', event.target.value)} placeholder="e.g. A204" maxLength={40} />
                  {errors.billing_room && <span id="register-billing-room-error" className="field-error" role="alert">{errors.billing_room}</span>}
                  <button className="button button-dark auth-submit" type="submit" disabled={form.processing}>{form.processing ? 'Creating account…' : 'Create account'} <Icon name="user-plus" size={16} /></button>
                </form>
                <div className="auth-currency"><span>₦</span> You can add or edit billing details from your profile later.</div>
              </>}
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
