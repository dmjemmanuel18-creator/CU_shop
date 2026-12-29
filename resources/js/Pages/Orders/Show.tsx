import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import OrderChatPanel, { type OrderChatMessage } from '../../Components/OrderChatPanel';
import SellerContactLinks, { type SellerContactLink } from '../../Components/SellerContactLinks';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';

type Props = {
  order: {
    id: number;
    orderNumber: string;
    status: string;
    paymentStatus: string;
    paymentMethod: string | null;
    paymentReference: string | null;
    fulfillmentType: string;
    pickupLocation: string | null;
    deliveryZone: string | null;
    pickupCode?: string | null;
    pickupVerifiedAt?: string | null;
    subtotal: number;
    couponCode?: string | null;
    discountAmount?: number;
    deliveryFee: number;
    vatAmount: number;
    paymentFee: number;
    total: number;
    amountPaid: number;
    remainingRefundable?: number;
    notes: string | null;
    createdAt: string | null;
    paidAt: string | null;
    canCancel: boolean;
    canRequestRefund: boolean;
    canReview: boolean;
    receiptUrl: string | null;
    store: { name: string; slug: string | null; whatsappUrl?: string | null; contacts?: SellerContactLink[] } | null;
    items: { id: number; productId: number; name: string; variantName: string | null; unitPrice: number; quantity: number; lineTotal: number; reviewed: boolean }[];
    refundRequests: { id: number; amount: number; reason: string; details: string | null; status: string; reviewNote: string | null; createdAt: string | null }[];
    disputes: { id: number; reason: string; details: string; status: string; sellerResponse: string | null; adminResolution: string | null; createdAt: string | null }[];
    messages?: OrderChatMessage[];
  };
};

export default function Show({ order }: Props) {
  const [cancelReason, setCancelReason] = useState('');
  const maxRefundable = order.remainingRefundable ?? order.amountPaid;
  const refundForm = useForm({ reason: '', details: '', amount: String(maxRefundable) });
  const disputeForm = useForm({ reason: '', details: '' });
  const reviewForm = useForm({ product_id: String(order.items[0]?.productId ?? ''), rating: '5', title: '', body: '' });

  function cancelOrder(event: FormEvent) {
    event.preventDefault();
    router.post(`/orders/${encodeURIComponent(order.orderNumber)}/cancel`, { reason: cancelReason || undefined });
  }

  function submitRefund(event: FormEvent) {
    event.preventDefault();
    refundForm.post(`/orders/${encodeURIComponent(order.orderNumber)}/refund-request`, {
      onSuccess: () => refundForm.reset('reason', 'details'),
    });
  }

  function submitDispute(event: FormEvent) {
    event.preventDefault();
    disputeForm.post(`/orders/${encodeURIComponent(order.orderNumber)}/disputes`, {
      onSuccess: () => disputeForm.reset(),
    });
  }

  function submitReview(event: FormEvent) {
    event.preventDefault();
    reviewForm.post(`/orders/${encodeURIComponent(order.orderNumber)}/reviews`, {
      onSuccess: () => reviewForm.reset('title', 'body'),
    });
  }

  const timelineSteps = ['pending', 'confirmed', 'preparing', 'ready_for_pickup', 'completed'];
  const currentStepIndex = timelineSteps.indexOf(order.status);

  return (
    <SiteLayout title={`Order #${order.orderNumber}`} headerVariant="profile">
      <main className="section-shell buyer-feature-page">
        <div className="buyer-page-heading">
          <div>
            <Link href="/orders" className="text-link"><Icon name="arrow-left" size={14} /> Back to all orders</Link>
            <h1>Order #{order.orderNumber}</h1>
            <p>{order.store?.name ?? 'Campus shop'} · Status: <strong>{order.status.replaceAll('_', ' ')}</strong> · Payment: <strong>{order.paymentStatus.replaceAll('_', ' ')}</strong></p>
          </div>
          <div className="buyer-order-card-links">
            {order.receiptUrl && <a className="button button-outline" href={order.receiptUrl}>Download receipt</a>}
          </div>
        </div>

        {order.store && ((order.store.contacts?.length ?? 0) > 0 || order.store.whatsappUrl) && (
          <div className="seller-contact-card-box">
            <SellerContactLinks
              heading="Contact seller"
              compact
              contacts={
                order.store.contacts && order.store.contacts.length > 0
                  ? order.store.contacts
                  : (order.store.whatsappUrl ? [{ key: 'whatsapp', label: 'WhatsApp', url: order.store.whatsappUrl }] : [])
              }
            />
          </div>
        )}

        {order.fulfillmentType === 'campus_pickup' && order.pickupCode && (
          <section className="pickup-code-card" aria-label="Campus pickup confirmation code">
            <div className="pickup-code-copy">
              <span className="eyebrow">CAMPUS PICKUP CODE</span>
              <strong>Show this 6-digit code at pickup</strong>
              <p>
                {order.pickupVerifiedAt
                  ? 'Your seller has verified this pickup handoff.'
                  : 'Share this code with the seller when collecting your order to confirm handoff.'}
              </p>
            </div>
            <div className="pickup-code-value">
              <span className="pickup-code-digits" aria-label={`Pickup code ${order.pickupCode}`}>{order.pickupCode}</span>
              {order.pickupVerifiedAt && (
                <span className="pickup-verified-pill"><Icon name="shield-check" size={13} /> Pickup verified</span>
              )}
            </div>
          </section>
        )}

        <section className="buyer-timeline" aria-label="Order progress">
          {timelineSteps.map((step, idx) => (
            <div key={step} className={`buyer-timeline-step${idx <= currentStepIndex ? ' is-done' : ''}`}>
              <span>0{idx + 1}</span>
              <b>{step.replaceAll('_', ' ')}</b>
            </div>
          ))}
        </section>

        <div className="buyer-detail-grid">
          <section className="account-panel">
            <h2>Items &amp; breakdown</h2>
            <div className="buyer-line-list">
              {order.items.map((item) => (
                <div className="buyer-line-row" key={item.id}>
                  <span>{item.quantity} × {item.name}{item.variantName ? ` (${item.variantName})` : ''}</span>
                  <b>{formatNaira(item.lineTotal)}</b>
                </div>
              ))}
              {(order.discountAmount ?? 0) > 0 && <div className="buyer-line-row"><span>Discount{order.couponCode ? ` (${order.couponCode})` : ''}</span><b>−{formatNaira(order.discountAmount ?? 0)}</b></div>}
              {order.deliveryFee > 0 && <div className="buyer-line-row"><span>Delivery fee</span><b>{formatNaira(order.deliveryFee)}</b></div>}
              {order.vatAmount > 0 && <div className="buyer-line-row"><span>VAT</span><b>{formatNaira(order.vatAmount)}</b></div>}
              <div className="buyer-line-row is-total"><span>Total</span><b>{formatNaira(order.amountPaid)}</b></div>
            </div>

            {order.canCancel && (
              <form className="buyer-inline-form" onSubmit={cancelOrder}>
                <h3>Cancel unpaid order</h3>
                <input value={cancelReason} onChange={(e) => setCancelReason(e.target.value)} placeholder="Optional cancellation reason" />
                <button type="submit" className="button button-outline">Cancel order</button>
              </form>
            )}

            {order.canRequestRefund && (
              <form className="buyer-inline-form" onSubmit={submitRefund}>
                <h3>Request a refund</h3>
                <input value={refundForm.data.reason} onChange={(e) => refundForm.setData('reason', e.target.value)} placeholder="Reason (e.g. Item out of stock / damaged)" required />
                <input type="number" min="1" max={maxRefundable} step="0.01" value={refundForm.data.amount} onChange={(e) => refundForm.setData('amount', e.target.value)} required />
                <textarea rows={2} value={refundForm.data.details} onChange={(e) => refundForm.setData('details', e.target.value)} placeholder="Add details for the seller and admin team" />
                {refundForm.errors.reason && <small className="account-field-error">{refundForm.errors.reason}</small>}
                {refundForm.errors.amount && <small className="account-field-error">{refundForm.errors.amount}</small>}
                <button type="submit" className="button button-dark" disabled={refundForm.processing}>Submit refund request</button>
              </form>
            )}

            {order.refundRequests.length > 0 && (
              <div className="buyer-issue-list">
                <h3>Refund requests</h3>
                {order.refundRequests.map((refund) => (
                  <div className="buyer-issue-item" key={refund.id}>
                    <strong>{formatNaira(refund.amount)} · {refund.status}</strong>
                    <p>{refund.reason}</p>
                    {refund.reviewNote && <small>Review note: {refund.reviewNote}</small>}
                  </div>
                ))}
              </div>
            )}
          </section>

          <section className="account-panel">
            <h2>Verified review &amp; issue resolution</h2>
            {order.canReview && order.items.some((item) => !item.reviewed) && (
              <form className="buyer-inline-form" onSubmit={submitReview}>
                <h3>Rate your purchase</h3>
                <select value={reviewForm.data.product_id} onChange={(e) => reviewForm.setData('product_id', e.target.value)}>
                  {order.items.filter((i) => !i.reviewed).map((item) => (
                    <option key={item.id} value={item.productId}>{item.name}</option>
                  ))}
                </select>
                <select value={reviewForm.data.rating} onChange={(e) => reviewForm.setData('rating', e.target.value)}>
                  <option value="5">5 stars - Excellent</option>
                  <option value="4">4 stars - Good</option>
                  <option value="3">3 stars - Okay</option>
                  <option value="2">2 stars - Poor</option>
                  <option value="1">1 star - Very poor</option>
                </select>
                <input value={reviewForm.data.title} onChange={(e) => reviewForm.setData('title', e.target.value)} placeholder="Short headline (optional)" />
                <textarea rows={2} value={reviewForm.data.body} onChange={(e) => reviewForm.setData('body', e.target.value)} placeholder="Share how pickup/delivery and quality went" />
                {reviewForm.errors.rating && <small className="account-field-error">{reviewForm.errors.rating}</small>}
                <button type="submit" className="button button-dark" disabled={reviewForm.processing}>Publish review</button>
              </form>
            )}

            <form className="buyer-inline-form" onSubmit={submitDispute}>
              <h3>Open an order dispute</h3>
              <input value={disputeForm.data.reason} onChange={(e) => disputeForm.setData('reason', e.target.value)} placeholder="Issue summary" required />
              <textarea rows={2} value={disputeForm.data.details} onChange={(e) => disputeForm.setData('details', e.target.value)} placeholder="Describe what happened" required />
              {disputeForm.errors.details && <small className="account-field-error">{disputeForm.errors.details}</small>}
              <button type="submit" className="button button-outline" disabled={disputeForm.processing}>Open dispute</button>
            </form>

            {order.disputes.length > 0 && (
              <div className="buyer-issue-list">
                <h3>Order disputes</h3>
                {order.disputes.map((dispute) => (
                  <div className="buyer-issue-item" key={dispute.id}>
                    <strong>{dispute.reason} · {dispute.status.replaceAll('_', ' ')}</strong>
                    <p>{dispute.details}</p>
                    {dispute.sellerResponse && <small>Seller: {dispute.sellerResponse}</small>}
                    {dispute.adminResolution && <small>Platform: {dispute.adminResolution}</small>}
                  </div>
                ))}
              </div>
            )}
          </section>
        </div>

        <section className="account-panel" style={{ marginTop: 22 }}>
          <OrderChatPanel orderNumber={order.orderNumber} messages={order.messages ?? []} />
        </section>
      </main>
    </SiteLayout>
  );
}
