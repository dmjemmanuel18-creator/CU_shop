import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';
import type { SharedProps } from '../../types';

type Props = {
  searched: boolean;
  order: {
    orderNumber: string;
    storeName: string;
    storeSlug: string | null;
    status: string;
    paymentStatus: string;
    fulfillmentType: string;
    pickupLocation: string | null;
    deliveryZone: string | null;
    pickupCode?: string | null;
    pickupVerifiedAt?: string | null;
    total: number;
    amountPaid: number;
    createdAt: string | null;
    items: { name: string; variantName: string | null; quantity: number; lineTotal: number }[];
  } | null;
};

const TRACK_STEPS = [
  { key: 'placed', label: 'Order placed', hint: 'Received by seller' },
  { key: 'confirmed', label: 'Confirmed', hint: 'Accepted & queued' },
  { key: 'ready', label: 'Preparing / Ready', hint: 'Packing for handoff' },
  { key: 'completed', label: 'Completed', hint: 'Delivered or picked up' },
];

function readableStatus(value: string) {
  return value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function getStepIndex(status: string): number {
  switch (status) {
    case 'completed':
      return 3;
    case 'preparing':
    case 'ready_for_pickup':
      return 2;
    case 'confirmed':
      return 1;
    default:
      return 0;
  }
}

export default function Track({ searched, order }: Props) {
  const { auth } = usePage<SharedProps>().props;
  const initialOrderParam = typeof window !== 'undefined'
    ? (new URLSearchParams(window.location.search).get('order') ?? '')
    : '';
  const form = useForm({
    order_number: initialOrderParam,
    contact: auth.user?.email ?? '',
  });

  function submit(event: FormEvent) {
    event.preventDefault();
    form.post('/track-order', { preserveScroll: true });
  }

  const isTerminalClosed = order ? ['cancelled', 'refunded'].includes(order.status) : false;
  const activeStepIndex = order ? getStepIndex(order.status) : 0;

  return (
    <SiteLayout
      title="Track an order · Campus Store"
      headerVariant="explore"
      description="Look up your Covenant University Campus Store order status, pickup or hostel delivery details, and payment confirmation."
    >
      <div className="track-page-wrap">
        <section className="track-hero">
          <div className="section-shell track-hero-inner">
            <div className="track-hero-copy">
              <span className="eyebrow">ORDER TRACKING</span>
              <h1>Track your campus order</h1>
              <p>Enter your order number and the email address or phone number used at checkout to see live fulfillment and payment status.</p>
            </div>
            <div className="track-hero-actions">
              {auth.user ? (
                <Link className="button button-dark" href="/orders">
                  <Icon name="bag" size={15} />
                  View my orders
                </Link>
              ) : (
                <Link className="button button-outline" href="/login?redirect=/orders">
                  <Icon name="user" size={15} />
                  Sign in for full history
                </Link>
              )}
            </div>
          </div>
        </section>

        <div className="section-shell track-content-shell">
          <section className="track-lookup-card" aria-labelledby="track-lookup-heading">
            <div className="track-lookup-head">
              <div>
                <h2 id="track-lookup-heading">Order lookup</h2>
                <p>Works for both Paystack online checkouts and direct seller contact orders.</p>
              </div>
              <span className="track-lookup-badge"><Icon name="lock" size={13} /> Verified match required</span>
            </div>

            {(form.errors.order_number || form.errors.contact) && (
              <div className="form-alert" role="alert">
                {form.errors.order_number || form.errors.contact}
              </div>
            )}

            <form className="track-lookup-form" onSubmit={submit}>
              <div className="track-input-group">
                <label htmlFor="track-order-number">Order number</label>
                <div className="track-input-wrap">
                  <Icon name="package" size={16} />
                  <input
                    id="track-order-number"
                    name="order_number"
                    value={form.data.order_number}
                    aria-invalid={Boolean(form.errors.order_number)}
                    aria-describedby={form.errors.order_number ? 'track-order-number-error' : 'track-order-number-hint'}
                    onChange={(e) => {
                      if (form.errors.order_number) form.clearErrors('order_number');
                      form.setData('order_number', e.target.value);
                    }}
                    placeholder="e.g. CS-ABC1234567"
                    autoComplete="off"
                    required
                  />
                </div>
                {form.errors.order_number ? (
                  <small id="track-order-number-error" className="field-error" role="alert">{form.errors.order_number}</small>
                ) : (
                  <small id="track-order-number-hint" className="track-field-hint">Shown on your confirmation page and receipt.</small>
                )}
              </div>

              <div className="track-input-group">
                <label htmlFor="track-contact">Checkout email or phone</label>
                <div className="track-input-wrap">
                  <Icon name="user" size={16} />
                  <input
                    id="track-contact"
                    name="contact"
                    value={form.data.contact}
                    aria-invalid={Boolean(form.errors.contact)}
                    aria-describedby={form.errors.contact ? 'track-contact-error' : 'track-contact-hint'}
                    onChange={(e) => {
                      if (form.errors.contact) form.clearErrors('contact');
                      form.setData('contact', e.target.value);
                    }}
                    placeholder="you@covenantuniversity.edu.ng or 080..."
                    autoComplete="email"
                    required
                  />
                </div>
                {form.errors.contact ? (
                  <small id="track-contact-error" className="field-error" role="alert">{form.errors.contact}</small>
                ) : (
                  <small id="track-contact-hint" className="track-field-hint">Must match the email or phone entered at checkout.</small>
                )}
              </div>

              <div className="track-submit-col">
                <button className="button button-dark track-submit-btn" type="submit" disabled={form.processing}>
                  <Icon name="search" size={15} />
                  {form.processing ? 'Searching…' : 'Find order'}
                </button>
              </div>
            </form>
          </section>

          {searched && !order && (
            <section className="track-empty-card" role="status" aria-live="polite">
              <span className="track-empty-icon" aria-hidden="true"><Icon name="search" size={22} /></span>
              <div>
                <h3>No matching order found</h3>
                <p>We could not find an order matching both that order number and contact detail. Double-check the following:</p>
                <ul className="track-empty-tips">
                  <li>Include the full order number prefix (for example, <code>CS-</code>) without extra spaces.</li>
                  <li>Use the exact email address or phone number submitted when placing the order.</li>
                  <li>If you placed the order while signed in, open <Link className="text-link" href="/orders">My orders</Link> for instant access.</li>
                </ul>
              </div>
            </section>
          )}

          {order && (
            <section className="track-result-card" aria-live="polite">
              <div className="track-result-head">
                <div>
                  <span className="buyer-order-number">ORDER #{order.orderNumber}</span>
                  <h2>
                    {order.storeSlug ? (
                      <Link href={`/${encodeURIComponent(order.storeSlug)}`}>{order.storeName}</Link>
                    ) : (
                      order.storeName
                    )}
                  </h2>
                  {order.createdAt && (
                    <p className="track-result-date">
                      Placed on {new Date(order.createdAt).toLocaleDateString('en-NG', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })}
                    </p>
                  )}
                </div>
                <div className="buyer-order-badges">
                  <span className={`admin-tag admin-tag--${order.status}`}>{readableStatus(order.status)}</span>
                  <span className={`admin-tag admin-tag--${order.paymentStatus}`}>{readableStatus(order.paymentStatus)}</span>
                </div>
              </div>

              {isTerminalClosed ? (
                <div className="track-closed-banner" role="status">
                  <Icon name="shield-check" size={18} />
                  <div>
                    <strong>Order {readableStatus(order.status)}</strong>
                    <span>
                      {order.status === 'refunded'
                        ? 'This order has been refunded. Check your email or signed-in order page for refund notes.'
                        : 'This order was cancelled and any reserved stock has been released.'}
                    </span>
                  </div>
                </div>
              ) : (
                <ol className="track-stepper" aria-label="Order progress">
                  {TRACK_STEPS.map((step, index) => {
                    const isDone = index < activeStepIndex;
                    const isCurrent = index === activeStepIndex;
                    return (
                      <li
                        key={step.key}
                        className={`track-step${isDone ? ' is-done' : ''}${isCurrent ? ' is-current' : ''}`}
                        aria-current={isCurrent ? 'step' : undefined}
                      >
                        <span className="track-step-dot" aria-hidden="true">
                          {isDone ? <Icon name="check" size={13} /> : index + 1}
                        </span>
                        <div className="track-step-copy">
                          <strong>{step.label}</strong>
                          <small>{step.hint}</small>
                        </div>
                      </li>
                    );
                  })}
                </ol>
              )}

              {order.fulfillmentType === 'campus_pickup' && order.pickupCode && (
                <div className="pickup-code-card">
                  <div className="pickup-code-copy">
                    <span className="eyebrow">CAMPUS PICKUP CODE</span>
                    <strong>Show this 6-digit code at pickup</strong>
                    <p>
                      {order.pickupVerifiedAt
                        ? 'Your seller has verified this pickup handoff.'
                        : 'Share this code with the seller when collecting your order.'}
                    </p>
                  </div>
                  <div className="pickup-code-value">
                    <span className="pickup-code-digits">{order.pickupCode}</span>
                    {order.pickupVerifiedAt && (
                      <span className="pickup-verified-pill"><Icon name="shield-check" size={13} /> Pickup verified</span>
                    )}
                  </div>
                </div>
              )}

              <div className="track-meta-grid">
                <div className="track-meta-tile">
                  <span>Fulfillment</span>
                  <strong>
                    {order.fulfillmentType === 'hostel_delivery'
                      ? `Hostel delivery · ${order.deliveryZone ?? 'Campus'}`
                      : `Campus pickup · ${order.pickupLocation ?? 'Arrange with seller'}`}
                  </strong>
                </div>
                <div className="track-meta-tile">
                  <span>Payment status</span>
                  <strong>{readableStatus(order.paymentStatus)}</strong>
                </div>
                <div className="track-meta-tile">
                  <span>Amount paid / due</span>
                  <strong>{formatNaira(order.amountPaid)}</strong>
                </div>
              </div>

              <div className="track-items-box">
                <h3>Order summary</h3>
                <div className="buyer-line-list">
                  {order.items.map((item, idx) => (
                    <div className="buyer-line-row" key={idx}>
                      <span>
                        {item.quantity} × {item.name}
                        {item.variantName ? <em className="track-variant-note"> ({item.variantName})</em> : ''}
                      </span>
                      <b>{formatNaira(item.lineTotal)}</b>
                    </div>
                  ))}
                  <div className="buyer-line-row is-total">
                    <span>Total</span>
                    <b>{formatNaira(order.amountPaid)}</b>
                  </div>
                </div>
              </div>

              <div className="track-result-actions">
                <Link
                  className="button button-dark"
                  href={auth.user ? `/orders/${encodeURIComponent(order.orderNumber)}` : `/login?redirect=${encodeURIComponent(`/orders/${order.orderNumber}`)}`}
                >
                  <Icon name="message" size={15} />
                  {auth.user ? 'Open full order, receipt & chat' : 'Sign in to view receipt & chat'}
                </Link>
                {order.storeSlug && (
                  <Link className="button button-outline" href={`/${encodeURIComponent(order.storeSlug)}`}>
                    <Icon name="store" size={15} />
                    Visit {order.storeName}
                  </Link>
                )}
                <Link className="text-link" href="/refund-policy">Refund &amp; dispute policy</Link>
              </div>
            </section>
          )}

          <section className="track-guide-grid" aria-label="How order tracking works">
            <article className="track-guide-card">
              <span className="track-guide-icon" aria-hidden="true"><Icon name="package" size={18} /></span>
              <h3>1. Locate your order code</h3>
              <p>Every Campus Store checkout generates a unique code (starting with <code>CS-</code>) shown on your confirmation screen and receipt.</p>
            </article>
            <article className="track-guide-card">
              <span className="track-guide-icon" aria-hidden="true"><Icon name="truck" size={18} /></span>
              <h3>2. Follow live campus stages</h3>
              <p>See when your seller confirms your order, prepares it for pickup or hostel delivery, and marks fulfillment complete.</p>
            </article>
            <article className="track-guide-card">
              <span className="track-guide-icon" aria-hidden="true"><Icon name="shield-check" size={18} /></span>
              <h3>3. Manage receipts &amp; disputes</h3>
              <p>Signed-in buyers can download VAT receipts, message the seller in-app, or submit a refund request under our <Link className="text-link" href="/refund-policy">Refund Policy</Link>.</p>
            </article>
          </section>
        </div>
      </div>
    </SiteLayout>
  );
}
