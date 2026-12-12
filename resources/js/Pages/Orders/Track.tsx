import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';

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
    total: number;
    amountPaid: number;
    createdAt: string | null;
    items: { name: string; variantName: string | null; quantity: number; lineTotal: number }[];
  } | null;
};

export default function Track({ searched, order }: Props) {
  const form = useForm({ order_number: '', contact: '' });

  function submit(event: FormEvent) {
    event.preventDefault();
    form.post('/track-order');
  }

  return (
    <SiteLayout title="Track an order" headerVariant="explore">
      <main className="section-shell buyer-feature-page">
        <div className="buyer-page-heading">
          <div>
            <span className="eyebrow">ORDER LOOKUP</span>
            <h1>Track your campus order</h1>
            <p>Enter both your order number and the email or phone number used at checkout.</p>
          </div>
          <Link className="button button-outline" href="/orders">Sign in for full history</Link>
        </div>

        <form className="account-panel buyer-track-form" onSubmit={submit}>
          <div className="account-form-grid">
            <label>Order number<input value={form.data.order_number} onChange={(e) => form.setData('order_number', e.target.value)} placeholder="e.g. CS-ABC1234567" required /></label>
            <label>Checkout email or phone<input value={form.data.contact} onChange={(e) => form.setData('contact', e.target.value)} placeholder="you@covenantuniversity.edu.ng or 080..." required /></label>
          </div>
          <button className="button button-dark" type="submit" disabled={form.processing}>Find order</button>
        </form>

        {searched && !order && (
          <div className="account-panel buyer-track-empty">
            <h3>No matching order found</h3>
            <p>Check that your order number and checkout email or phone number match exactly.</p>
          </div>
        )}

        {order && (
          <section className="account-panel buyer-track-result">
            <div className="buyer-order-card-top">
              <div>
                <span className="buyer-order-number">#{order.orderNumber}</span>
                <h2>{order.storeName}</h2>
              </div>
              <div className="buyer-order-badges">
                <span className={`admin-tag admin-tag--${order.status}`}>{order.status.replaceAll('_', ' ')}</span>
                <span className={`admin-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span>
              </div>
            </div>
            <p>Fulfillment: {order.fulfillmentType === 'hostel_delivery' ? `Delivery (${order.deliveryZone ?? 'Campus'})` : `Pickup (${order.pickupLocation ?? 'Campus'})`}</p>
            <div className="buyer-line-list">
              {order.items.map((item, idx) => (
                <div className="buyer-line-row" key={idx}>
                  <span>{item.quantity} × {item.name}{item.variantName ? ` (${item.variantName})` : ''}</span>
                  <b>{formatNaira(item.lineTotal)}</b>
                </div>
              ))}
              <div className="buyer-line-row is-total"><span>Total</span><b>{formatNaira(order.amountPaid)}</b></div>
            </div>
          </section>
        )}
      </main>
    </SiteLayout>
  );
}
