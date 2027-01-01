import { formatDate } from '../../lib/format';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';

type ActivePlanItem = {
  planKey: 'basic' | 'pro' | 'direct_plus';
  planLabel: string;
  status: string;
  nextPaymentAt: string | null;
};

type PlanOption = {
  key: 'basic' | 'pro' | 'direct_plus';
  label: string;
};

type ChoosePromoPlanPrompt = {
  trialId: number;
  code: string | null;
  name: string;
  discountPercentage: number;
  isFreeTrial: boolean;
  durationLabel: string;
  planOptions: PlanOption[];
};

type OpenOfferItem = {
  id: number;
  name: string;
  description: string | null;
  planKey: 'basic' | 'pro' | 'direct_plus';
  planKeys?: ('basic' | 'pro' | 'direct_plus')[];
  planOptions?: PlanOption[];
  isMultiPlan?: boolean;
  planLabel: string;
  discountPercentage?: number;
  isFreeTrial?: boolean;
  durationLabel: string;
  claimDeadlineAt?: string | null;
  endsAt: string | null;
  spotsLeft: number | null;
};

type RedemptionHistoryItem = {
  id: number;
  trialName: string;
  code: string | null;
  planKey: 'basic' | 'pro' | 'direct_plus';
  planLabel: string;
  durationLabel: string | null;
  startedAt: string | null;
  endsAt: string | null;
  status: string;
  isActive: boolean;
};

type Props = {
  prefillCode: string;
  isAdmin: boolean;
  activePlans: ActivePlanItem[];
  availableOffers: OpenOfferItem[];
  redemptions: RedemptionHistoryItem[];
  choosePromoPlan?: ChoosePromoPlanPrompt | null;
};



export default function RedeemCode({ prefillCode, isAdmin, activePlans, availableOffers, redemptions, choosePromoPlan = null }: Props) {
  const [selectedOfferPlans, setSelectedOfferPlans] = useState<Record<number, 'basic' | 'pro' | 'direct_plus'>>({});
  const planChooserRef = useRef<HTMLDivElement | null>(null);
  const form = useForm({
    trial_id: '',
    code: prefillCode,
    plan_key: '',
  });

  const codeError = (form.errors as Record<string, string | undefined>).code;

  useEffect(() => {
    if (choosePromoPlan) {
      planChooserRef.current?.querySelector<HTMLButtonElement>('button')?.focus();
    }
  }, [choosePromoPlan]);

  function submitCode(event: FormEvent) {
    event.preventDefault();
    if (!form.data.code.trim()) return;
    form.transform((d) => ({ trial_id: '', code: d.code.trim().toUpperCase(), plan_key: '' }));
    form.post('/redeem-code', {
      preserveScroll: true,
      onSuccess: () => form.reset('code'),
    });
  }

  function claimOffer(offer: OpenOfferItem) {
    const picked = selectedOfferPlans[offer.id] ?? offer.planKey;
    form.transform(() => ({ trial_id: String(offer.id), code: '', plan_key: picked }));
    form.post('/redeem-code', { preserveScroll: true });
  }

  function confirmPromoPlan(prompt: ChoosePromoPlanPrompt, planKey: 'basic' | 'pro' | 'direct_plus') {
    form.transform(() => ({
      trial_id: prompt.code ? '' : String(prompt.trialId),
      code: prompt.code ?? '',
      plan_key: planKey,
    }));
    form.post('/redeem-code', { preserveScroll: true });
  }

  return (
    <SiteLayout title="Redeem promo code" headerVariant="profile">
      <section className="account-page">
        <div className="account-shell redeem-shell">
          <div className="redeem-top-links">
            <Link className="sub-back-link" href="/profile">
              <Icon name="arrow-left" size={14} /> Back to profile
            </Link>
            <Link className="sub-back-link" href="/subscriptions">
              Manage subscriptions <Icon name="arrow-right" size={14} />
            </Link>
          </div>

          <header className="account-heading redeem-header">
            <div>
              <span className="eyebrow">PROMO CODES &amp; FREE TRIALS</span>
              <h1>Redeem a promo code</h1>
              <p>Enter a Campus Store trial code below. If you are already subscribed to that plan, the free period is automatically added to your next payment date.</p>
            </div>
          </header>

          {/* Main Gold-Trimmed Redeem Card */}
          <section className="redeem-hero-card">
            <div className="redeem-hero-crest">
              <span className="redeem-hero-badge">
                <Icon name="sparkles" size={12} /> Gold Launch &amp; Trial Pass
              </span>
              <h2>Apply your code in one step</h2>
              <p>Works for new sellers starting a trial and existing subscribers extending their next billing cycle.</p>
            </div>

            <div className="redeem-hero-body">
              {isAdmin && (
                <div className="redeem-admin-notice" role="note">
                  <Icon name="shield-check" size={16} />
                  <span>You are signed in as a Platform Admin. To manage or assign free trials to sellers, open <Link href="/admin/free-trials">Admin Free Trials</Link>.</span>
                </div>
              )}

              <form onSubmit={submitCode} className="redeem-code-form">
                <label className="sr-only" htmlFor="redeem-code-input">Promo code</label>
                <div className="redeem-input-wrap">
                  <Icon name="wallet" size={17} />
                  <input
                    id="redeem-code-input"
                    type="text"
                    value={form.data.code}
                    onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                    placeholder="ENTER CODE (E.G. CULAUNCH)"
                    autoCapitalize="characters"
                    spellCheck={false}
                    aria-invalid={Boolean(codeError) || undefined}
                    aria-describedby={codeError ? 'redeem-code-error' : undefined}
                    disabled={isAdmin || form.processing}
                  />
                </div>
                <button
                  type="submit"
                  className="redeem-submit-btn"
                  disabled={isAdmin || form.processing || !form.data.code.trim()}
                >
                  {form.processing ? 'Redeeming…' : 'Redeem code'}
                  <Icon name="arrow-right" size={15} />
                </button>
              </form>

              {codeError && (
                <p id="redeem-code-error" className="redeem-error-alert" role="alert">{codeError}</p>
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
                        disabled={form.processing}
                        onClick={() => confirmPromoPlan(choosePromoPlan, opt.key)}
                      >
                        Apply to {opt.label}
                        <Icon name="arrow-right" size={14} />
                      </button>
                    ))}
                  </div>
                </div>
              )}

              <div className="redeem-how-strip">
                <div>
                  <span className="redeem-how-icon"><Icon name="store" size={14} /></span>
                  <span><strong>New to the plan?</strong> Activates your free trial right away at ₦0 upfront.</span>
                </div>
                <div>
                  <span className="redeem-how-icon"><Icon name="clock" size={14} /></span>
                  <span><strong>Already subscribed?</strong> Pushes your next payment date forward by the trial duration.</span>
                </div>
              </div>
            </div>
          </section>

          {/* Active Plans Summary */}
          {activePlans.length > 0 && (
            <section className="redeem-section">
              <div className="redeem-section-head">
                <h2>Your active plans</h2>
                <Link className="text-link" href="/subscriptions">Manage billing →</Link>
              </div>
              <div className="redeem-plans-grid">
                {activePlans.map((plan) => (
                  <article key={plan.planKey} className="redeem-plan-pill-card">
                    <div>
                      <span className="sub-status-pill">{plan.status.replace('_', ' ')}</span>
                      <strong>{plan.planLabel}</strong>
                    </div>
                    <div className="redeem-plan-date">
                      <small>Next payment / ends</small>
                      <strong>{formatDate(plan.nextPaymentAt)}</strong>
                    </div>
                  </article>
                ))}
              </div>
            </section>
          )}

          {/* Available Open Offers */}
          {availableOffers.length > 0 && (
            <section className="redeem-section">
              <div className="redeem-section-head">
                <h2>Open free trial offers</h2>
                <span>No promo code needed</span>
              </div>
              <div className="redeem-offers-list">
                {availableOffers.map((offer) => {
                  const discountPct = offer.discountPercentage ?? 100;
                  const isFree = offer.isFreeTrial ?? discountPct >= 100;
                  const pickedPlan = selectedOfferPlans[offer.id] ?? offer.planKey;
                  const alreadyOn = isFree && activePlans.some((p) => p.planKey === pickedPlan);
                  return (
                    <article key={offer.id} className="seller-trial-offer-card">
                      <div className="seller-trial-offer-body">
                        <div className="seller-trial-offer-meta">
                          <span className="seller-trial-pill">
                            <Icon name="sparkles" size={12} /> {isFree ? `${offer.durationLabel} free` : `${discountPct}% off`}
                          </span>
                          <span className="seller-trial-plan-chip">{offer.planLabel}</span>
                          {alreadyOn && (
                            <span className="seller-trial-spots-chip">Applies to next payment</span>
                          )}
                        </div>
                        <strong>{offer.name}</strong>
                        <p>
                          {offer.description
                            ? offer.description
                            : (isFree
                              ? `Get ${offer.durationLabel} free on ${offer.planLabel}.`
                              : `Get ${discountPct}% off your next ${offer.planLabel} payment.`)}
                        </p>
                        {offer.isMultiPlan && offer.planOptions && offer.planOptions.length > 1 && (
                          <div className="promo-offer-plan-picker" role="group" aria-label={`Choose plan for ${offer.name}`}>
                            {offer.planOptions.map((opt) => (
                              <button
                                key={opt.key}
                                type="button"
                                aria-pressed={pickedPlan === opt.key}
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
                            {offer.claimDeadlineAt ? `Claim by ${formatDate(offer.claimDeadlineAt)}` : ''}
                            {offer.claimDeadlineAt && offer.endsAt ? ' · ' : ''}
                            {offer.endsAt ? `Promo ends ${formatDate(offer.endsAt)}` : ''}
                          </small>
                        )}
                      </div>
                      <button
                        type="button"
                        className="button button-dark button-small seller-trial-cta"
                        disabled={form.processing}
                        onClick={() => claimOffer(offer)}
                      >
                        {alreadyOn ? 'Apply to next payment' : (isFree ? 'Claim free trial' : `Claim ${discountPct}% off`)}
                        <Icon name="arrow-right" size={14} />
                      </button>
                    </article>
                  );
                })}
              </div>
            </section>
          )}

          {/* Redemption History */}
          {redemptions.length > 0 && (
            <section className="redeem-section">
              <div className="redeem-section-head">
                <h2>Your redeemed offers</h2>
              </div>
              <div className="redeem-history-list">
                {redemptions.map((item) => (
                  <article key={item.id} className="redeem-history-row">
                    <div>
                      <strong>{item.trialName}</strong>
                      <small>
                        {item.planLabel}
                        {item.durationLabel ? ` · ${item.durationLabel}` : ''}
                        {item.code ? <> · <code>{item.code}</code></> : ''}
                      </small>
                    </div>
                    <div className="redeem-history-meta">
                      <span className={`sub-status-pill${item.isActive ? '' : ' is-muted'}`}>
                        {item.isActive ? 'Active' : item.status}
                      </span>
                      <small>Valid until {formatDate(item.endsAt)}</small>
                    </div>
                  </article>
                ))}
              </div>
            </section>
          )}
        </div>
      </section>
    </SiteLayout>
  );
}
