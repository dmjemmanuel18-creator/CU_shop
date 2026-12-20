import { Link, router } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { useEffect } from 'react';
import Icon from '../../Components/Icon';
import SellerContactLinks, { type SellerContactLink } from '../../Components/SellerContactLinks';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';
import { useCampusCart } from '../../lib/cart';

interface OrderConfirmationProps {
  store: {
    isStandalone?: boolean;
    name: string;
    slug: string;
    logoUrl: string | null;
    storefrontChrome: {
      logoUrl: string | null; shopName: string; shopSlug: string; copyrightText: string;
      links: { id: string; type: string; label: string; url: string }[];
    };
    accentColor: string;
    backgroundColor: string;
    surfaceColor: string;
    textColor: string;
    mutedTextColor: string;
    borderColor: string;
    contacts?: SellerContactLink[];
  };
  order: {
    orderNumber: string;
    status: string;
    paymentMethod: string;
    paymentStatus: string;
    paymentReference: string | null;
    buyerName?: string | null;
    buyerPhone?: string | null;
    buyerEmail?: string | null;
    subtotal?: number;
    couponCode?: string | null;
    discountAmount?: number;
    vatAmount: number;
    paymentFee?: number;
    amountPaid: number;
    deliveryFee: number;
    fulfillmentType: string;
    pickupLocation: string | null;
    deliveryZone: string | null;
    paidAt?: string | null;
    createdAt?: string | null;
    receiptUrl?: string;
    items: { name: string; quantity: number; lineTotal: number }[];
  };
}

function formatReceiptDate(value?: string | null): string | null {
  if (!value) return null;
  return new Intl.DateTimeFormat('en-NG', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Africa/Lagos',
  }).format(new Date(value));
}

export default function OrderConfirmation({ store, order }: OrderConfirmationProps) {
  const { clearStore } = useCampusCart();
  const storefrontStyle = {
    '--shopfront-accent': store.accentColor,
    '--shopfront-background': store.backgroundColor,
    '--shopfront-surface': store.surfaceColor,
    '--shopfront-text': store.textColor,
    '--shopfront-muted': store.mutedTextColor,
    '--shopfront-border': store.borderColor,
  } as CSSProperties;
  const paid = order.paymentStatus === 'paid';
  const needsReview = order.paymentStatus === 'review';
  const refunded = order.paymentStatus === 'refunded';
  const refundPending = order.paymentStatus === 'refund_pending';
  const failed = ['failed', 'expired'].includes(order.paymentStatus);
  const heading = paid ? 'Payment confirmed' : needsReview ? 'Payment needs review' : refunded ? 'Payment refunded' : refundPending ? 'Refund in progress' : failed ? 'Payment not completed' : 'Payment is being confirmed';
  const message = paid
    ? `${store.name} has received your paid order. Keep your order number for reference.`
    : needsReview
      ? 'Paystack reported a successful payment, but its details need a manual review. Your order is not confirmed yet.'
      : refunded
        ? 'The payment could not be matched to available stock, so Paystack has been asked to refund it.'
        : refundPending
          ? 'Your payment was received, but the items could not be reserved. A refund request is being processed.'
          : failed
            ? 'Your payment did not complete. No items are being held for this checkout.'
            : 'Paystack is still confirming this transaction. This page will update automatically when the status changes.';
  const formattedDate = formatReceiptDate(order.paidAt ?? order.createdAt);
  const receiptHref = order.receiptUrl ?? `/${encodeURIComponent(store.slug)}/orders/${encodeURIComponent(order.orderNumber)}/receipt`;

  useEffect(() => {
    if (paid) clearStore(store.slug);
  }, [paid, store.slug]);

  useEffect(() => {
    if (!order.paymentReference || !['pending', 'review'].includes(order.paymentStatus)) return;

    let active = true;
    let attempts = 0;
    let timer = 0;

    const checkPayment = async () => {
      attempts += 1;

      try {
        const response = await fetch(`/payments/paystack/callback?reference=${encodeURIComponent(order.paymentReference ?? '')}`, {
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
        });
        const data = await response.json();

        if (active && response.ok && data.paymentStatus !== order.paymentStatus) {
          router.reload({ only: ['order'] });
          return;
        }
      } catch {
        // Keep retrying briefly in case Paystack's verification API is delayed.
      }

      if (active && attempts < 8) timer = window.setTimeout(checkPayment, 4000);
    };

    timer = window.setTimeout(checkPayment, 1000);
    return () => {
      active = false;
      window.clearTimeout(timer);
    };
  }, [order.paymentReference, order.paymentStatus]);

  return (
    <SiteLayout title={`Order ${order.orderNumber}`} headerVariant="storefront" themeStyle={storefrontStyle} storefrontChrome={store.storefrontChrome}>
      <div className="shopfront-page" style={storefrontStyle}>
        <main className="shopfront-order-confirmation section-shell">
          <div className={`shopfront-order-confirmation-mark${paid ? ' is-success' : failed || needsReview ? ' is-failed' : ''}`}>
            <Icon name={paid ? 'check' : failed ? 'close' : 'lock'} size={24} />
          </div>
          <span className="shopfront-section-kicker">ORDER {order.orderNumber}</span>
          <h1>{heading}</h1>
          <p>{message}</p>
          <section className="shopfront-order-confirmation-card" aria-label="Order receipt">
            <div className="shopfront-order-confirmation-row"><span>{store.isStandalone ? 'Seller' : 'Shop'}</span><b>{store.name}</b></div>
            {formattedDate && <div className="shopfront-order-confirmation-row"><span>Date</span><b>{formattedDate}</b></div>}
            {order.buyerName && <div className="shopfront-order-confirmation-row"><span>Buyer</span><b>{order.buyerName}</b></div>}
            <div className="shopfront-order-confirmation-row"><span>Payment</span><b>{order.paymentStatus.replace(/_/g, ' ')}</b></div>
            {order.paymentReference && <div className="shopfront-order-confirmation-row"><span>Reference</span><b className="shopfront-order-reference">{order.paymentReference}</b></div>}
            <div className="shopfront-order-confirmation-row"><span>Fulfillment</span><b>{order.fulfillmentType === 'hostel_delivery' ? `Delivery · ${order.deliveryZone ?? 'Campus'}` : `Pickup · ${order.pickupLocation ?? 'Campus'}`}</b></div>
            {order.items.map((item, index) => <div className="shopfront-order-confirmation-row" key={`${item.name}-${index}`}><span>{item.quantity} × {item.name}</span><b>{formatNaira(item.lineTotal)}</b></div>)}
            {(order.discountAmount ?? 0) > 0 && <div className="shopfront-order-confirmation-row"><span>Discount{order.couponCode ? ` (${order.couponCode})` : ''}</span><b>−{formatNaira(order.discountAmount ?? 0)}</b></div>}
            {order.deliveryFee > 0 && <div className="shopfront-order-confirmation-row"><span>Delivery fee</span><b>{formatNaira(order.deliveryFee)}</b></div>}
            {order.vatAmount > 0 && <div className="shopfront-order-confirmation-row"><span>VAT</span><b>{formatNaira(order.vatAmount)}</b></div>}
            {(order.paymentFee ?? 0) > 0 && <div className="shopfront-order-confirmation-row"><span>Paystack charges</span><b>{formatNaira(order.paymentFee ?? 0)}</b></div>}
            <div className="shopfront-order-confirmation-row is-total"><span>Total</span><b>{formatNaira(order.amountPaid)}</b></div>
          </section>
          {(store.contacts?.length ?? 0) > 0 && (
            <div className="seller-contact-card-box" style={{ width: '100%' }}>
              <SellerContactLinks heading="Message seller" compact contacts={store.contacts ?? []} />
            </div>
          )}
          <div className="shopfront-order-confirmation-actions">
            {paid && <>
              <button type="button" className="button button-outline" onClick={() => window.print()}>Print receipt</button>
              <a className="button button-outline" href={receiptHref} download={`receipt-${order.orderNumber}.html`}>Download receipt</a>
            </>}
            {!paid && !failed && !refunded && !refundPending && order.paymentReference && <button type="button" className="button button-outline" onClick={() => window.location.assign(`/payments/paystack/callback?reference=${encodeURIComponent(order.paymentReference ?? '')}`)}><Icon name="arrow-right" size={15} />Check payment status</button>}
            <Link className="button button-dark" href={store.isStandalone ? '/explore' : `/${encodeURIComponent(store.slug)}`}><Icon name="store" size={15} />{store.isStandalone ? 'Back to Marketplace' : `Return to ${store.name}`}</Link>
          </div>
        </main>
      </div>
    </SiteLayout>
  );
}
