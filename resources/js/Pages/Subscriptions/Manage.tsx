import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import AccessibleDialog from '../../Components/AccessibleDialog';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { formatDate, formatNaira } from '../../lib/format';

type PlanItem = {
  type: 'shop' | 'direct';
  name: string;
  price: number;
  status: string;
  isTrial: boolean;
  isGracePeriod: boolean;
  renewsAt: string | null;
  canCancel: boolean;
  description: string;
};

type Props = {
  plans: PlanItem[];
  referralDiscountCredits?: number;
  nonReferralPromoDiscountPercent?: number;
};



function statusLabel(plan: PlanItem) {
  if (plan.isTrial) return 'Free trial';
  if (plan.isGracePeriod) return 'Grace period';
  if (plan.status === 'non_renewing') return 'Auto-renewal off';
  return 'Active';
}

export default function Manage({ plans, referralDiscountCredits = 0, nonReferralPromoDiscountPercent = 0 }: Props) {
  const [confirmPlan, setConfirmPlan] = useState<PlanItem | null>(null);
  const cancelForm = useForm({ plan_type: '' as '' | 'shop' | 'direct', reason: '' });

  const autoRenewCount = plans.filter((p) => !p.isTrial && p.status === 'active').length;
  const trialCount = plans.filter((p) => p.isTrial).length;

  function openCancel(plan: PlanItem) {
    setConfirmPlan(plan);
    cancelForm.clearErrors();
    cancelForm.setData({ plan_type: plan.type, reason: '' });
  }

  function submitCancel(event: FormEvent) {
    event.preventDefault();
    if (!confirmPlan) return;
    cancelForm.post('/subscriptions/cancel', {
      preserveScroll: true,
      onSuccess: () => setConfirmPlan(null),
    });
  }

  return (
    <SiteLayout title="Manage subscriptions" headerVariant="profile">
      <section className="account-page">
        <div className="account-shell sub-manage-shell">
          <Link className="sub-back-link" href="/profile">
            <Icon name="arrow-left" size={14} /> Back to profile
          </Link>

          <header className="account-heading sub-manage-header">
            <div>
              <span className="eyebrow">BILLING &amp; PLANS</span>
              <h1>Manage subscriptions</h1>
              <p>Review renewal dates, switch tiers, or cancel auto-renewal for Shop Basic, Shop Pro, and Direct Plus. Direct Free never bills and needs no cancellation.</p>
            </div>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              <Link className="button button-outline button-small" href="/redeem-code">
                <Icon name="sparkles" size={14} /> Redeem code
              </Link>
              <Link className="button button-outline button-small" href="/seller-plan">
                Compare plans <Icon name="arrow-right" size={14} />
              </Link>
            </div>
          </header>

          <div className="account-overview-stats sub-overview-stats">
            <article>
              <span>Active paid plans</span>
              <strong>{plans.length}</strong>
            </article>
            <article>
              <span>Auto-renewing</span>
              <strong>{autoRenewCount}</strong>
            </article>
            <article>
              <span>Active free trials</span>
              <strong>{trialCount}</strong>
            </article>
          </div>

          {referralDiscountCredits > 0 && (
            <div className="referral-reward-banner" role="status" style={{ marginBottom: 18 }}>
              <Icon name="sparkles" size={16} />
              <span>
                {referralDiscountCredits === 1
                  ? 'Referral reward queued: Your next due full payment (including auto-renewal) will automatically be 50% off (1 due referral reward).'
                  : `Referral rewards queued: Your next ${referralDiscountCredits} due full payments (including auto-renewals) will each automatically be 50% off (${referralDiscountCredits} due referral rewards).`}
              </span>
            </div>
          )}

          {nonReferralPromoDiscountPercent > 0 && (
            <div className="referral-reward-banner" role="status" style={{ marginBottom: 18 }}>
              <Icon name="shield-check" size={16} />
              <span>
                Promo discount active: {nonReferralPromoDiscountPercent}% off your next subscription checkout.
                {referralDiscountCredits > 0 ? ` Your ${referralDiscountCredits} referral ${referralDiscountCredits === 1 ? 'reward stays' : 'rewards stay'} saved for subsequent due full payments.` : ''}
              </span>
            </div>
          )}

          {plans.length === 0 ? (
            <div className="sub-empty-card">
              <span className="sub-empty-icon" aria-hidden="true">
                <Icon name="wallet" size={26} />
              </span>
              <h2>No active paid subscriptions</h2>
              <p>You don&apos;t have an active Shop Basic, Shop Pro, or Direct Plus subscription right now.</p>
              <div className="sub-empty-actions">
                <Link className="button button-dark button-small" href="/seller-plan">
                  Explore seller plans <Icon name="arrow-right" size={14} />
                </Link>
                <Link className="button button-outline button-small" href="/profile">
                  Return to profile
                </Link>
              </div>
            </div>
          ) : (
            <div className="sub-plan-list">
              {plans.map((plan) => (
                <article
                  key={plan.type}
                  className={`sub-plan-card${plan.isTrial ? ' sub-plan-card--trial' : ''}${plan.status === 'non_renewing' ? ' sub-plan-card--ending' : ''}`}
                >
                  <div className="sub-plan-head">
                    <div className="sub-plan-identity">
                      <span className="sub-plan-icon" aria-hidden="true">
                        <Icon name={plan.type === 'direct' ? 'sparkles' : 'store'} size={20} />
                      </span>
                      <div>
                        <div className="sub-plan-title-row">
                          <h2>{plan.name}</h2>
                          <span className={`sub-status-pill${plan.status === 'non_renewing' ? ' is-muted' : plan.isTrial ? ' is-trial' : plan.isGracePeriod ? ' is-grace' : ''}`}>
                            {statusLabel(plan)}
                          </span>
                        </div>
                        <span className="sub-plan-category">
                          {plan.type === 'direct' ? 'Direct Seller Subscription' : 'Campus Shop Subscription'}
                        </span>
                      </div>
                    </div>
                    <div className="sub-plan-price-box">
                      <strong>
                        {plan.isTrial
                          ? '₦0'
                          : referralDiscountCredits > 0 && plan.status === 'active'
                            ? formatNaira(Math.max(100, Math.round(plan.price * 0.5)))
                            : formatNaira(plan.price)}
                      </strong>
                      <small>
                        {plan.isTrial
                          ? 'Free trial'
                          : referralDiscountCredits > 0 && plan.status === 'active'
                            ? `50% off next payment (reg. ${formatNaira(plan.price)})`
                            : 'per month'}
                      </small>
                    </div>
                  </div>

                  <div className="sub-plan-meta-grid">
                    <div>
                      <span>Billing status</span>
                      <strong>{statusLabel(plan)}</strong>
                    </div>
                    <div>
                      <span>
                        {plan.status === 'non_renewing'
                          ? 'Access ends on'
                          : plan.isTrial
                            ? 'Trial expires on'
                            : plan.isGracePeriod
                              ? 'Grace window ends'
                              : 'Next billing date'}
                      </span>
                      <strong>{formatDate(plan.renewsAt)}</strong>
                    </div>
                    <div>
                      <span>Auto-renewal</span>
                      <strong>{plan.isTrial ? 'None (trial)' : plan.status === 'non_renewing' ? 'Turned off' : 'Enabled'}</strong>
                    </div>
                  </div>

                  <p className="sub-plan-desc">
                    <Icon name={plan.isTrial ? 'clock' : 'shield-check'} size={15} />
                    <span>{plan.description}</span>
                  </p>

                  <div className="sub-plan-actions">
                    <Link
                      className="button button-outline button-small"
                      href={plan.type === 'direct' ? '/seller-plan?mode=direct' : '/seller-plan'}
                    >
                      Change plan
                    </Link>
                    {plan.canCancel ? (
                      <button
                        type="button"
                        className="button button-small sub-btn-danger"
                        onClick={() => openCancel(plan)}
                      >
                        {plan.isTrial ? 'End free trial' : 'Cancel subscription'}
                      </button>
                    ) : (
                      <span className="sub-cancelled-note">
                        <Icon name="check" size={14} /> Auto-renewal is already off - access remains active until {formatDate(plan.renewsAt)}
                      </span>
                    )}
                  </div>
                </article>
              ))}
            </div>
          )}
        </div>
      </section>

      <AccessibleDialog open={Boolean(confirmPlan)} onClose={() => setConfirmPlan(null)} ariaLabel="Cancel subscription">
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">CONFIRM CANCELLATION</span>
            <h2>{confirmPlan?.isTrial ? `End ${confirmPlan.name} trial?` : `Cancel ${confirmPlan?.name ?? ''}?`}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setConfirmPlan(null)} aria-label="Close">×</button>
        </div>

        <div className="sub-dialog-notice">
          <Icon name={confirmPlan?.isTrial ? 'clock' : 'shield-check'} size={16} />
          <p>
            {confirmPlan?.isTrial
              ? `Ending your ${confirmPlan.name} free trial removes trial benefits immediately.`
              : `Auto-renewal for ${confirmPlan?.name ?? ''} will stop right away. You keep full paid access until ${formatDate(confirmPlan?.renewsAt ?? null)}.`}
          </p>
        </div>

        <form onSubmit={submitCancel} className="sub-dialog-form">
          <label className="sub-dialog-field">
            <span>Reason for cancelling <small>(optional)</small></span>
            <textarea
              rows={3}
              value={cancelForm.data.reason}
              onChange={(e) => cancelForm.setData('reason', e.target.value)}
              placeholder="Share quick feedback so we can improve Campus Store..."
            />
          </label>
          <div className="sub-dialog-actions">
            <button type="button" className="button button-outline button-small" onClick={() => setConfirmPlan(null)}>
              Keep plan
            </button>
            <button type="submit" className="button button-small sub-btn-danger" disabled={cancelForm.processing}>
              {cancelForm.processing ? 'Cancelling…' : (confirmPlan?.isTrial ? 'End trial now' : 'Confirm cancellation')}
            </button>
          </div>
        </form>
      </AccessibleDialog>
    </SiteLayout>
  );
}
