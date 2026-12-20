import { useState } from 'react';
import { Link } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import SellerContactLinks, { type SellerContactLink } from '../../Components/SellerContactLinks';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';

type GroupOrder = {
  orderNumber: string;
  storeName: string;
  storeSlug: string;
  status: string;
  paymentMethod: string;
  paymentStatus: string;
  subtotal: number;
  discountAmount: number;
  deliveryFee: number;
  total: number;
  amountPaid: number;
  contactUrl: string | null;
  contactLabel: string;
  contacts?: SellerContactLink[];
  confirmationUrl: string | null;
  items: { name: string; variantName: string | null; quantity: number; lineTotal: number }[];
};

type Props = {
  groupId: string;
  orders: GroupOrder[];
};

export default function CheckoutGroup({ groupId, orders }: Props) {
  const [payingOrder, setPayingOrder] = useState<string | null>(null);
  const [error, setError] = useState('');

  async function startPaystack(orderNumber: string) {
    setPayingOrder(orderNumber);
    setError('');
    try {
      const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
      const response = await fetch(`/checkout-groups/${encodeURIComponent(groupId)}/orders/${encodeURIComponent(orderNumber)}/pay`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        },
      });
      const data = await response.json();
      if (!response.ok || !data.authorization_url) {
        throw new Error(String(data.message ?? 'Could not initialize Paystack payment.'));
      }
      window.location.assign(data.authorization_url);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Could not initialize Paystack payment.');
      setPayingOrder(null);
    }
  }

  return (
    <SiteLayout title={`Multi-store checkout · ${groupId}`} headerVariant="cart">
      <main className="section-shell buyer-feature-page">
        <div className="buyer-page-heading">
          <div>
            <span className="eyebrow">MULTI-STORE CHECKOUT</span>
            <h1>Your orders ({orders.length} shops)</h1>
            <p>Each shop’s order is routed to that seller directly. Complete any Paystack payments or contact messages below.</p>
          </div>
          <Link className="button button-outline" href="/orders">View my orders</Link>
        </div>

        {error && <p className="shopfront-checkout-error" role="alert">{error}</p>}

        <div className="buyer-order-grid">
          {orders.map((order) => (
            <article className="buyer-order-card" key={order.orderNumber}>
              <div className="buyer-order-card-top">
                <div>
                  <span className="buyer-order-number">#{order.orderNumber}</span>
                  <h3>{order.storeName}</h3>
                </div>
                <span className={`admin-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span>
              </div>

              <div className="buyer-line-list" style={{ marginTop: 12 }}>
                {order.items.map((item, idx) => (
                  <div className="buyer-line-row" key={idx}>
                    <span>{item.quantity} × {item.name}{item.variantName ? ` (${item.variantName})` : ''}</span>
                    <b>{formatNaira(item.lineTotal)}</b>
                  </div>
                ))}
                {order.discountAmount > 0 && <div className="buyer-line-row"><span>Discount</span><b>−{formatNaira(order.discountAmount)}</b></div>}
                {order.deliveryFee > 0 && <div className="buyer-line-row"><span>Delivery</span><b>{formatNaira(order.deliveryFee)}</b></div>}
                <div className="buyer-line-row is-total"><span>Total</span><b>{formatNaira(order.amountPaid)}</b></div>
              </div>

              <div className="buyer-order-card-foot" style={{ marginTop: 14 }}>
                {order.paymentMethod === 'paystack' && order.paymentStatus !== 'paid' ? (
                  <button
                    type="button"
                    className="button button-dark"
                    disabled={payingOrder === order.orderNumber}
                    onClick={() => void startPaystack(order.orderNumber)}
                  >
                    <Icon name="lock" size={15} />
                    {payingOrder === order.orderNumber ? 'Opening Paystack…' : `Pay ${formatNaira(order.amountPaid)} with Paystack`}
                  </button>
                ) : order.paymentMethod === 'contact' && ((order.contacts?.length ?? 0) > 0 || order.contactUrl) ? (
                  <SellerContactLinks
                    compact
                    heading="Message seller via"
                    contacts={
                      order.contacts && order.contacts.length > 0
                        ? order.contacts
                        : (order.contactUrl ? [{ key: 'whatsapp', label: order.contactLabel, url: order.contactUrl }] : [])
                    }
                  />
                ) : null}

                {order.confirmationUrl && (
                  <Link className="button button-outline" href={order.confirmationUrl}>Order receipt</Link>
                )}
              </div>
            </article>
          ))}
        </div>
      </main>
    </SiteLayout>
  );
}
