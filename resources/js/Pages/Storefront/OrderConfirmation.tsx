import { Link } from '@inertiajs/react';
import { useEffect } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';
import { useCampusCart } from '../../lib/cart';

interface OrderConfirmationProps {
  store: { name: string; slug: string };
  order: {
    orderNumber: string;
    status: string;
    paymentMethod: string;
    paymentStatus: string;
    paymentReference: string | null;
    total: number;
    deliveryFee: number;
    fulfillmentType: string;
    pickupLocation: string | null;
    deliveryZone: string | null;
    items: { name: string; quantity: number; lineTotal: number }[];
  };
}

export default function OrderConfirmation({ store, order }: OrderConfirmationProps) {
  const { clearStore } = useCampusCart();
  const paid = order.paymentStatus === 'paid';
  const refunded = order.paymentStatus === 'refunded';
  const refundPending = order.paymentStatus === 'refund_pending';
  const failed = ['failed', 'expired'].includes(order.paymentStatus);
  const heading = paid ? 'Payment confirmed' : refunded ? 'Payment refunded' : refundPending ? 'Refund in progress' : failed ? 'Payment not completed' : 'Payment is being confirmed';
  const message = paid
    ? `${store.name} has received your paid order. Keep your order number for reference.`
    : refunded
      ? 'The payment could not be matched to available stock, so Paystack has been asked to refund it.'
      : refundPending
        ? 'Your payment was received, but the items could not be reserved. A refund request is being processed.'
      : failed
        ? 'Your payment did not complete. No items are being held for this checkout.'
        : 'Paystack is still confirming this transaction. Refresh this page shortly if the status has not updated.';

  useEffect(() => {
    if (paid) clearStore(store.slug);
  }, [paid, store.slug]);

  return (
    <SiteLayout title={`Order ${order.orderNumber}`} headerVariant="storefront">
      <main className="shopfront-order-confirmation section-shell">
        <div className={`shopfront-order-confirmation-mark${paid ? ' is-success' : failed ? ' is-failed' : ''}`}>
          <Icon name={paid ? 'check' : failed ? 'close' : 'lock'} size={24} />
        </div>
        <span className="shopfront-section-kicker">ORDER {order.orderNumber}</span>
        <h1>{heading}</h1>
        <p>{message}</p>
        <section className="shopfront-order-confirmation-card" aria-label="Order details">
          <div className="shopfront-order-confirmation-row"><span>Shop</span><b>{store.name}</b></div>
          <div className="shopfront-order-confirmation-row"><span>Payment</span><b>{order.paymentStatus.replace(/_/g, ' ')}</b></div>
          <div className="shopfront-order-confirmation-row"><span>Fulfillment</span><b>{order.fulfillmentType === 'dorm_delivery' ? `Delivery · ${order.deliveryZone ?? 'Campus'}` : `Pickup · ${order.pickupLocation ?? 'Campus'}`}</b></div>
          {order.items.map((item) => <div className="shopfront-order-confirmation-row" key={item.name}><span>{item.quantity} × {item.name}</span><b>{formatNaira(item.lineTotal)}</b></div>)}
          {order.deliveryFee > 0 && <div className="shopfront-order-confirmation-row"><span>Delivery fee</span><b>{formatNaira(order.deliveryFee)}</b></div>}
          <div className="shopfront-order-confirmation-row is-total"><span>Total</span><b>{formatNaira(order.total)}</b></div>
        </section>
        <div className="shopfront-order-confirmation-actions">
          {!paid && !failed && !refunded && !refundPending && order.paymentReference && <button type="button" className="button button-outline" onClick={() => window.location.assign(`/payments/paystack/callback?reference=${encodeURIComponent(order.paymentReference ?? '')}`)}><Icon name="arrow-right" size={15} />Check payment status</button>}
          <Link className="button button-dark" href={`/${encodeURIComponent(store.slug)}`}><Icon name="store" size={15} />Return to {store.name}</Link>
        </div>
      </main>
    </SiteLayout>
  );
}
