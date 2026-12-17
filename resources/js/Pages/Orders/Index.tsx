import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';

type BuyerOrder = {
  id: number;
  orderNumber: string;
  storeName: string;
  storeSlug: string | null;
  status: string;
  paymentStatus: string;
  paymentMethod: string | null;
  total: number;
  amountPaid: number;
  createdAt: string | null;
  canReview: boolean;
  hasReview: boolean;
  refundStatus: string | null;
  disputeStatus: string | null;
  items: { productId: number; name: string; variantName: string | null; quantity: number; lineTotal: number }[];
};

type BookingSummary = {
  id: number;
  storeName: string;
  storeSlug: string;
  productName: string;
  scheduledDate: string | null;
  timeSlot: string;
  status: string;
  sellerNote: string | null;
};

type Props = {
  orders: {
    data: BuyerOrder[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
  };
  bookings?: BookingSummary[];
  search: string;
  statusFilter: string;
};

const statuses = ['all', 'pending', 'awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup', 'completed', 'cancelled', 'refunded'];

export default function Index({ orders, bookings = [], search, statusFilter }: Props) {
  const [query, setQuery] = useState(search);

  function applyFilter(nextStatus: string, q = query) {
    router.get('/orders', { status: nextStatus !== 'all' ? nextStatus : undefined, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submit(event: FormEvent) {
    event.preventDefault();
    applyFilter(statusFilter, query);
  }

  return (
    <SiteLayout title="My orders" headerVariant="profile">
      <div className="section-shell buyer-feature-page">
        <div className="buyer-page-heading">
          <div>
            <span className="eyebrow">ORDER TRACKING &amp; HISTORY</span>
            <h1>Your orders</h1>
            <p>Track delivery status, download receipts, request refunds, or review verified purchases.</p>
          </div>
          <Link className="button button-outline" href="/track-order"><Icon name="search" size={15} />Guest order lookup</Link>
        </div>

        <div className="buyer-toolbar">
          <div className="buyer-filter-row">
            {statuses.map((status) => (
              <button
                key={status}
                type="button"
                className={`filter-chip${statusFilter === status ? ' filter-chip-active' : ''}`}
                onClick={() => applyFilter(status)}
              >
                {status.replaceAll('_', ' ')}
              </button>
            ))}
          </div>
          <form className="buyer-search-form" onSubmit={submit}>
            <input type="search" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search order #, shop, or item..." />
            <button type="submit" className="button button-dark">Search</button>
          </form>
        </div>

        {orders.data.length === 0 ? (
          <section className="campus-cart-empty">
            <span><Icon name="bag" size={24} /></span>
            <h2>No orders found</h2>
            <p>Orders you place while signed in will appear here with live tracking.</p>
            <Link className="button button-dark" href="/explore">Explore campus shops</Link>
          </section>
        ) : (
          <div className="buyer-order-grid">
            {orders.data.map((order) => (
              <article className="buyer-order-card" key={order.id}>
                <div className="buyer-order-card-top">
                  <div>
                    <span className="buyer-order-number">#{order.orderNumber}</span>
                    <h3>{order.storeName}</h3>
                  </div>
                  <div className="buyer-order-badges">
                    <span className={`admin-tag admin-tag--${order.status}`}>{order.status.replaceAll('_', ' ')}</span>
                    <span className={`admin-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span>
                    {order.refundStatus && <span className="admin-tag">Refund: {order.refundStatus}</span>}
                    {order.disputeStatus && <span className="admin-tag">Issue: {order.disputeStatus.replaceAll('_', ' ')}</span>}
                  </div>
                </div>
                <div className="buyer-order-items-line">
                  {order.items.map((item, idx) => (
                    <span key={idx}>
                      {item.quantity}× {item.name}{item.variantName ? ` (${item.variantName})` : ''}
                    </span>
                  ))}
                </div>
                <div className="buyer-order-card-foot">
                  <strong>{formatNaira(order.amountPaid)}</strong>
                  <div className="buyer-order-card-links">
                    {order.storeSlug && <Link href={`/${encodeURIComponent(order.storeSlug)}`}>Visit shop</Link>}
                    <Link className="button button-dark" href={`/orders/${encodeURIComponent(order.orderNumber)}`}>Track &amp; manage</Link>
                  </div>
                </div>
              </article>
            ))}
          </div>
        )}

        {orders.last_page > 1 && (
          <nav className="account-pagination" aria-label="Order pages">
            {orders.links.map((link, index) => (
              link.url
                ? <Link key={index} href={link.url} className={link.active ? 'is-active' : ''} aria-current={link.active ? 'page' : undefined}>{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>
                : <span key={index} className="is-disabled" aria-disabled="true">{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</span>
            ))}
          </nav>
        )}

        {bookings.length > 0 && (
          <section className="account-panel" style={{ marginTop: 28 }}>
            <h2>Service bookings ({bookings.length})</h2>
            <div className="buyer-order-grid" style={{ marginTop: 12 }}>
              {bookings.map((booking) => (
                <article key={booking.id} className="buyer-order-card">
                  <div className="buyer-order-card-top">
                    <div>
                      <span className="buyer-order-number">{booking.storeName}</span>
                      <h3>{booking.productName}</h3>
                    </div>
                    <span className={`admin-tag admin-tag--${booking.status}`}>{booking.status}</span>
                  </div>
                  <p style={{ margin: '8px 0 0' }}>{booking.scheduledDate ?? '—'} · {booking.timeSlot}</p>
                  {booking.sellerNote && <small style={{ display: 'block', marginTop: 6 }}>Seller note: {booking.sellerNote}</small>}
                </article>
              ))}
            </div>
          </section>
        )}
      </div>
    </SiteLayout>
  );
}
