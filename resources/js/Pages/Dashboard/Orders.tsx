import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import OrderChatPanel, { type OrderChatMessage } from '../../Components/OrderChatPanel';
import { formatDateTime, formatNaira, formatPercent } from '../../lib/format';
import type { SharedProps } from '../../types';

type PayoutBreakdown = {
  grossTotal: number;
  buyerVat: number;
  sellerCommission: number;
  paymentFee: number;
  commissionRate: number;
  sellerCommissionRate?: number;
  sellerCommissionWaived?: boolean;
  estimatedNetPayout: number;
};

type Order = {
  id: number; orderNumber: string; buyerName: string; buyerPhone: string; buyerWhatsAppUrl: string | null; status: string; paymentStatus: string; paymentMethod: string | null; fulfillmentType: string; pickupLocation: string | null; deliveryZone: string | null; hasPickupCode?: boolean; pickupVerifiedAt?: string | null; total: number; paymentFee: number; payoutBreakdown?: PayoutBreakdown | null; notes: string | null; createdAt: string | null;
  items: { name: string; variantName?: string | null; quantity: number; lineTotal: number }[];
  refundRequests?: { id: number; amount: number; reason: string; status: string; reviewNote: string | null }[];
  disputes?: { id: number; reason: string; details: string; status: string; sellerResponse: string | null }[];
  messages?: OrderChatMessage[];
};
type PaginationLink = { url: string | null; label: string; active: boolean };
type PaginatedOrders = { data: Order[]; links: PaginationLink[]; current_page: number; last_page: number; total: number; per_page: number };
type Props = { activeStore: ActiveAdminStore; stores: AdminStore[]; orders: PaginatedOrders; filter: string; search: string };
const filters = [['all', 'All orders'], ['pending', 'Pending / awaiting payment'], ['paid', 'Paid online'], ['preparing', 'Preparing'], ['ready_for_pickup', 'Ready'], ['completed', 'Completed'], ['cancelled', 'Cancelled']];
const dateFormat = (date: string | null) => formatDateTime(date);

export default function Orders({ activeStore, stores, orders, filter, search }: Props) {
  const { errors } = usePage<SharedProps>().props;
  const [query, setQuery] = useState(search);
  const [pickupCodes, setPickupCodes] = useState<Record<number, string>>({});
  const [pickupErrorOrderId, setPickupErrorOrderId] = useState<number | null>(null);
  const storeQuery = { store: activeStore.slug };
  const navigate = (nextFilter: string, q = query) => router.get('/seller-admin/orders', { ...storeQuery, filter: nextFilter, q: q || undefined }, { preserveState: true, replace: true });
  const isPaymentLocked = (order: Order) => !['contact_pending', 'paid'].includes(order.paymentStatus);
  const currentOrders = orders.data;

  function handleStatusChange(order: Order, nextStatus: string) {
    setPickupErrorOrderId(order.id);
    const code = (pickupCodes[order.id] ?? '').trim();
    router.patch(
      `/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/orders/${order.id}/status`,
      {
        status: nextStatus,
        pickup_code: nextStatus === 'completed' && code !== '' ? code : undefined,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setPickupErrorOrderId(null);
          if (nextStatus === 'completed') {
            setPickupCodes((prev) => ({ ...prev, [order.id]: '' }));
          }
        },
      },
    );
  }

  return <AdminLayout
    title="Orders"
    active="orders"
    stores={stores}
    activeStore={activeStore}
    actions={<a className="admin-button admin-button--outline" href={`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/export/orders.csv`}>Export orders CSV</a>}
  >
    <section className="admin-stat-grid admin-stat-grid--compact"><article className="admin-stat-card"><span className="admin-stat-label">Total matching orders</span><strong>{orders.total}</strong><small>Page {orders.current_page} of {orders.last_page}</small></article><article className="admin-stat-card"><span className="admin-stat-label">Payment not confirmed</span><strong>{currentOrders.filter((order) => isPaymentLocked(order)).length}</strong><small>On this page</small></article><article className="admin-stat-card"><span className="admin-stat-label">Needs fulfillment</span><strong>{currentOrders.filter((order) => ['paid', 'contact_pending'].includes(order.paymentStatus) && !['completed', 'cancelled'].includes(order.status)).length}</strong><small>On this page</small></article></section>
    <div className="admin-payout-timing-notice" role="note">
      <span className="admin-payout-timing-icon" aria-hidden="true"><Icon name="wallet" size={18} /></span>
      <div>
        <strong>Paystack payout timing (T+1 business day)</strong>
        <p>Online payments are split automatically to your connected bank account through Paystack, but funds are not instant - Paystack settles payouts on a <b>T+1 business day</b> cycle (excluding weekends and public holidays). Expand any Paystack order below to see your estimated net payout after commission and fees.</p>
      </div>
    </div>
    <section className="admin-panel"><div className="admin-list-toolbar admin-list-toolbar--orders"><div className="admin-filter-tabs admin-filter-tabs--scroll">{filters.map(([key, label]) => <button key={key} onClick={() => navigate(key)} className={filter === key ? 'is-active' : ''}>{label}</button>)}</div><form className="admin-search-field" onSubmit={(event) => { event.preventDefault(); navigate(filter); }}><Icon name="search" size={17} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search orders or buyers" /></form></div>
      {currentOrders.length ? <><div className="admin-order-list">{currentOrders.map((order) => <details className="admin-order-card" key={order.id}><summary><span className="admin-order-number"><strong>#{order.orderNumber}</strong><small>{dateFormat(order.createdAt)}</small></span><span className="admin-order-buyer"><strong>{order.buyerName}</strong><small>{order.buyerPhone}</small></span><span className="admin-order-items">{order.items.reduce((sum, item) => sum + item.quantity, 0)} items</span><span className={`admin-tag admin-order-payment-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span><span className="admin-order-total"><strong>{formatNaira(order.total)}</strong>{order.payoutBreakdown && <small className="admin-order-net-sub">Net {formatNaira(order.payoutBreakdown.estimatedNetPayout)}</small>}</span><span className={`admin-tag admin-order-status-tag admin-tag--${order.status}`}>{order.status.replaceAll('_', ' ')}</span><span className="admin-order-chevron">⌄</span></summary>
        <div className="admin-order-detail"><div className="admin-order-lines">{order.items.map((item, index) => <div key={`${order.id}-${index}`}><span>{item.quantity} × {item.name}{item.variantName ? ` (${item.variantName})` : ''}</span><strong>{formatNaira(item.lineTotal)}</strong></div>)}</div>
          {order.payoutBreakdown && (
            <div className="admin-order-payout-breakdown">
              <div className="admin-order-payout-head">
                <strong>Revenue &amp; payout breakdown</strong>
                <span>{order.paymentStatus === 'paid' ? 'Estimated bank payout' : 'After buyer pays online'}</span>
              </div>
              <div className="admin-order-payout-row">
                <span>Order total (gross)</span>
                <b>{formatNaira(order.payoutBreakdown.grossTotal)}</b>
              </div>
              <div className="admin-order-payout-row is-deduction">
                <span>
                  {order.payoutBreakdown.sellerCommissionWaived
                    ? 'Seller commission share (waived)'
                    : `Seller commission share (${formatPercent(order.payoutBreakdown.sellerCommissionRate ?? order.payoutBreakdown.commissionRate / 2)}% - half of ${formatPercent(order.payoutBreakdown.commissionRate)}% split)`}
                </span>
                <b>{order.payoutBreakdown.sellerCommissionWaived ? '₦0.00' : `−${formatNaira(order.payoutBreakdown.sellerCommission)}`}</b>
              </div>
              <div className="admin-order-payout-row is-deduction">
                <span>Paystack processing fee</span>
                <b>{order.paymentStatus === 'paid' || order.payoutBreakdown.paymentFee > 0 ? `−${formatNaira(order.payoutBreakdown.paymentFee)}` : 'Confirmed on payment'}</b>
              </div>
              <div className="admin-order-payout-row is-net">
                <span>Estimated net payout to your bank</span>
                <strong>{formatNaira(order.payoutBreakdown.estimatedNetPayout)}</strong>
              </div>
              <small className="admin-order-payout-note">
                {order.paymentStatus === 'paid'
                  ? 'Settled automatically by Paystack in T+1 business day (excluding weekends and public holidays).'
                  : 'Shown as an estimate until Paystack confirms this payment.'}
                {order.payoutBreakdown.buyerVat > 0 ? ` Buyer also paid ${formatNaira(order.payoutBreakdown.buyerVat)} toward the platform fee.` : ''}
              </small>
            </div>
          )}
          <div className="admin-order-info"><div><span>Fulfillment</span><strong>{order.fulfillmentType === 'hostel_delivery' ? `Delivery · ${order.deliveryZone || 'Area not specified'}` : `Pickup · ${order.pickupLocation || 'Location not specified'}`}</strong></div><div><span>Payment method</span><strong>{order.paymentMethod || 'Contact seller'}</strong></div>{order.notes && <div><span>Buyer note</span><strong>{order.notes}</strong></div>}</div><div className="admin-order-actions">{order.buyerWhatsAppUrl && <a className="admin-button admin-button--outline" href={order.buyerWhatsAppUrl} target="_blank" rel="noreferrer"><Icon name="message" size={16} />Contact buyer</a>}{order.pickupVerifiedAt && <span className="pickup-verified-pill"><Icon name="shield-check" size={13} /> Pickup verified</span>}{isPaymentLocked(order) ? <span className="admin-muted-note">This order cannot be fulfilled until payment is confirmed.</span> : <div className="pickup-code-inline">{order.fulfillmentType === 'campus_pickup' && order.hasPickupCode && order.status !== 'completed' && <input type="text" inputMode="numeric" maxLength={6} className="pickup-code-input" value={pickupCodes[order.id] ?? ''} onChange={(e) => setPickupCodes((prev) => ({ ...prev, [order.id]: e.target.value.replace(/\D/g, '').slice(0, 6) }))} placeholder="6-digit code (optional)" aria-label={`Optional pickup confirmation code for order ${order.orderNumber}`} />}<label className="admin-status-select">Update status<select value={order.status} onChange={(event) => handleStatusChange(order, event.target.value)}><option value={order.status}>{order.status.replaceAll('_', ' ')}</option>{['preparing', 'ready_for_pickup', 'completed', ...(order.paymentStatus === 'paid' ? [] : ['cancelled'])].filter((status) => status !== order.status).map((status) => <option key={status} value={status}>{status.replaceAll('_', ' ')}</option>)}</select></label></div>}</div>{pickupErrorOrderId === order.id && errors?.pickup_code && <small className="admin-field-error">{Array.isArray(errors.pickup_code) ? errors.pickup_code[0] : errors.pickup_code}</small>}
          {(order.refundRequests ?? []).map((refund) => (
            <div className="admin-issue-box" key={`r-${refund.id}`}>
              <strong>Refund request: {formatNaira(refund.amount)} · {refund.status}</strong>
              <p>{refund.reason}</p>
              {['requested', 'failed'].includes(refund.status) && (
                <div className="admin-order-actions">
                  <button type="button" className="admin-button admin-button--primary" onClick={() => router.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/refunds/${refund.id}/approve`, { note: 'Approved by seller' })}>Approve &amp; refund</button>
                  <button type="button" className="admin-button admin-button--outline" onClick={() => { const note = window.prompt('Reason for declining refund?'); if (note) router.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/refunds/${refund.id}/reject`, { note }); }}>Decline</button>
                </div>
              )}
            </div>
          ))}
          {(order.disputes ?? []).map((dispute) => (
            <div className="admin-issue-box" key={`d-${dispute.id}`}>
              <strong>Dispute: {dispute.reason} · {dispute.status.replaceAll('_', ' ')}</strong>
              <p>{dispute.details}</p>
              {dispute.sellerResponse && <small>Your response: {dispute.sellerResponse}</small>}
              {['open', 'seller_responded'].includes(dispute.status) && (
                <div className="admin-order-actions">
                  <button type="button" className="admin-button admin-button--outline" onClick={() => { const reply = window.prompt('Enter your response to the buyer:'); if (reply) router.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/disputes/${dispute.id}/respond`, { seller_response: reply }); }}>Respond to dispute</button>
                </div>
              )}
            </div>
          ))}
          <OrderChatPanel orderNumber={order.orderNumber} messages={order.messages ?? []} />
        </div>
      </details>)}</div>
      {orders.last_page > 1 && <nav className="admin-pagination" aria-label="Order pages">{orders.links.map((page, index) => <Link key={`${page.label}-${index}`} href={page.url ?? '#'} preserveScroll aria-current={page.active ? 'page' : undefined} className={`${page.active ? 'is-active' : ''}${page.url ? '' : ' is-disabled'}`}>{page.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}</nav>}</> : <div className="admin-empty-state"><span><Icon name="bag" size={22} /></span><h3>No orders found</h3><p>Try a different filter or search term. New orders will appear here.</p></div>}
    </section>
  </AdminLayout>;
}
