import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import AccessibleDialog from '../../Components/AccessibleDialog';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';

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
};

function formatDate(iso: string | null) {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleDateString('en-NG', { month: 'short', day: 'numeric', year: 'numeric' });
}

function statusLabel(plan: PlanItem) {
  if (plan.isTrial) return 'Free trial';
  if (plan.isGracePeriod) return 'Grace period';
  if (plan.status === 'non_renewing') return 'Cancelling (non-renewing)';
  return 'Active';
}

export default function Manage({ plans }: Props) {
  const [confirmPlan, setConfirmPlan] = useState<PlanItem | null>(null);
  const cancelForm = useForm({ plan_type: '' as '' | 'shop' | 'direct', reason: '' });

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
          <header className="account-heading">
            <div>
              <span className="eyebrow">BILLING &amp; PLANS</span>
              <h1>Manage subscriptions</h1>
              <p>Review or cancel any active paid plan (Shop Basic, Shop Pro, or Direct Plus). Direct Free has no subscription to cancel.</p>
            </div>
            <Link className="button button-outline" href="/seller-plan">
              View plans
            </Link>
          </header>

          {plans.length === 0 ? (
            <div className="sub-empty-card">
              <Icon name="wallet" size={28} />
              <h2>No active paid subscriptions</h2>
              <p>You are currently not subscribed to Shop Basic, Shop Pro, or Direct Plus.</p>
              <Link className="button button-dark" href="/seller-plan">
                Explore seller plans
              </Link>
            </div>
          ) : (
            <div className="sub-plan-list">
              {plans.map((plan) => (
                <article key={plan.type} className="sub-plan-card">
                  <div className="sub-plan-head">
                    <div>
                      <span className={`sub-status-pill${plan.status === 'non_renewing' ? ' is-muted' : plan.isTrial ? ' is-trial' : ''}`}>
                        {statusLabel(plan)}
                      </span>
                      <h2>{plan.name}</h2>
                      <p className="sub-plan-price">
                        {plan.isTrial ? '₦0 (Trial)' : `${formatNaira(plan.price)} / month`}
                      </p>
                    </div>
                    <div className="sub-plan-date">
                      <small>{plan.status === 'non_renewing' ? 'Access ends' : plan.isTrial ? 'Trial ends' : plan.isGracePeriod ? 'Grace ends' : 'Next renewal'}</small>
                      <strong>{formatDate(plan.renewsAt)}</strong>
                    </div>
                  </div>
                  <p className="sub-plan-desc">{plan.description}</p>
                  <div className="sub-plan-actions">
                    <Link
                      className="button button-outline"
                      href={plan.type === 'direct' ? '/seller-plan?mode=direct' : '/seller-plan'}
                    >
                      Change plan
                    </Link>
                    {plan.canCancel ? (
                      <button
                        type="button"
                        className="button sub-btn-danger"
                        onClick={() => openCancel(plan)}
                      >
                        {plan.isTrial ? 'End free trial' : 'Cancel subscription'}
                      </button>
                    ) : (
                      <span className="sub-cancelled-note">
                        <Icon name="check" size={14} /> Auto-renewal is already off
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
            <h2>{confirmPlan?.isTrial ? `End ${confirmPlan.name} trial?` : `Cancel ${confirmPlan?.name}?`}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setConfirmPlan(null)} aria-label="Close">×</button>
        </div>
        <p className="platform-modal-desc">
          {confirmPlan?.isTrial
            ? `Your ${confirmPlan.name} free trial will end immediately.`
            : `Automatic monthly renewal for ${confirmPlan?.name ?? ''} will be stopped. You keep full access until ${formatDate(confirmPlan?.renewsAt ?? null)}.`}
        </p>
        <form onSubmit={submitCancel} className="admin-form-grid">
          <label className="admin-field admin-field--wide">
            Reason (optional)
            <textarea
              rows={3}
              value={cancelForm.data.reason}
              onChange={(e) => cancelForm.setData('reason', e.target.value)}
              placeholder="Tell us why you're cancelling (optional)..."
            />
          </label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="button button-outline" onClick={() => setConfirmPlan(null)}>Keep plan</button>
            <button type="submit" className="button sub-btn-danger" disabled={cancelForm.processing}>
              {cancelForm.processing ? 'Cancelling…' : (confirmPlan?.isTrial ? 'End trial now' : 'Confirm cancellation')}
            </button>
          </div>
        </form>
      </AccessibleDialog>
    </SiteLayout>
  );
}
