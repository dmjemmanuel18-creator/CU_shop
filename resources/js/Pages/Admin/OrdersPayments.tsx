import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import { formatNaira } from '../../lib/format';

type OrderMessageRow = {
  id: number;
  senderRole: string;
  senderName: string;
  body: string;
  createdAt: string | null;
};

type OrderRow = {
  id: number;
  orderNumber: string;
  storeId: number | null;
  storeName: string;
  storeSlug: string;
  buyerName: string;
  buyerPhone: string;
  buyerEmail: string | null;
  status: string;
  fulfillmentType: string;
  pickupLocation: string | null;
  deliveryZone: string | null;
  paymentMethod: string | null;
  paymentStatus: string;
  paymentReference: string | null;
  deliveryFee: number;
  total: number;
  amountPaid: number;
  paymentFee: number;
  notes: string | null;
  itemsCount: number;
  messages: OrderMessageRow[];
};

type Props = {
  badges: AdminBadges;
  search: string;
  paymentFilter: string;
  campusZones: string[];
  storeOptions: { id: number; name: string; slug: string }[];
  productOptions: { id: number; storeId: number; name: string; storeName: string; price: number }[];
  reconciliation: {
    grossSales: number;
    buyerVatCollected: number;
    platformCommission: number;
    paystackFees: number;
    refundsTotal: number;
    paidOrdersCount: number;
    providerSettlementAvailable: boolean;
    providerSettlementNote: string;
  };
  orders: { data: OrderRow[]; links: { url: string | null; label: string; active: boolean }[]; last_page: number };
};

export default function OrdersPayments({ badges, orders, reconciliation, search, paymentFilter, campusZones, storeOptions, productOptions }: Props) {
  const [query, setQuery] = useState(search);
  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<OrderRow | null>(null);
  const [chatOrder, setChatOrder] = useState<OrderRow | null>(null);
  const [editingMsgId, setEditingMsgId] = useState<number | null>(null);
  const [editingMsgBody, setEditingMsgBody] = useState('');

  const orderForm = useForm({
    store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
    product_id: '',
    quantity: '1',
    buyer_name: '',
    buyer_phone: '',
    buyer_email: '',
    fulfillment_type: 'campus_pickup',
    pickup_location: '',
    delivery_zone: '',
    delivery_fee: '0',
    custom_total: '0',
    total: '0',
    status: 'pending',
    payment_method: 'contact',
    payment_status: 'contact_pending',
    notes: '',
  });

  const msgForm = useForm({ body: '', sender_role: 'admin' });

  function filter(nextPayment = paymentFilter, q = query) {
    router.get('/admin/orders', { payment: nextPayment, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    filter();
  }

  function openCreate() {
    setEditing(null);
    orderForm.clearErrors();
    orderForm.setData({
      store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
      product_id: '',
      quantity: '1',
      buyer_name: '',
      buyer_phone: '',
      buyer_email: '',
      fulfillment_type: 'campus_pickup',
      pickup_location: '',
      delivery_zone: '',
      delivery_fee: '0',
      custom_total: '0',
      total: '0',
      status: 'confirmed',
      payment_method: 'contact',
      payment_status: 'contact_pending',
      notes: '',
    });
    setFormOpen(true);
  }

  function openEdit(order: OrderRow) {
    setEditing(order);
    orderForm.clearErrors();
    orderForm.setData({
      store_id: order.storeId ? String(order.storeId) : '',
      product_id: '',
      quantity: '1',
      buyer_name: order.buyerName,
      buyer_phone: order.buyerPhone,
      buyer_email: order.buyerEmail ?? '',
      fulfillment_type: order.fulfillmentType,
      pickup_location: order.pickupLocation ?? '',
      delivery_zone: order.deliveryZone ?? '',
      delivery_fee: String(order.deliveryFee),
      custom_total: String(order.total),
      total: String(order.total),
      status: order.status,
      payment_method: order.paymentMethod || 'contact',
      payment_status: order.paymentStatus,
      notes: order.notes ?? '',
    });
    setFormOpen(true);
  }

  function submitOrder(e: FormEvent) {
    e.preventDefault();
    if (editing) {
      orderForm.put(`/admin/orders/${editing.id}`, {
        preserveScroll: true,
        onSuccess: () => {
          setFormOpen(false);
          setEditing(null);
        },
      });
    } else {
      orderForm.post('/admin/orders', {
        preserveScroll: true,
        onSuccess: () => setFormOpen(false),
      });
    }
  }

  const storeProducts = productOptions.filter((p) => String(p.storeId) === orderForm.data.store_id);

  return (
    <PlatformAdminLayout title="Orders & payment reconciliation" active="orders" badges={badges}>
      <div className="platform-inline-actions" style={{ marginBottom: 14 }}>
        <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>+ Create order</button>
        <button type="button" className="admin-button admin-button--outline" onClick={() => router.post('/admin/payments/sync-settlements')}>
          Sync Paystack settlements
        </button>
        <a className="admin-button admin-button--outline" href="/admin/export/orders.csv">Export orders CSV</a>
      </div>

      <section className="admin-stat-grid">
        <article className="admin-stat-card">
          <span className="admin-stat-label">Gross online sales ({reconciliation.paidOrdersCount} paid)</span>
          <strong>{formatNaira(reconciliation.grossSales)}</strong>
          <small>Buyer VAT: {formatNaira(reconciliation.buyerVatCollected)}</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Platform commission</span>
          <strong>{formatNaira(reconciliation.platformCommission)}</strong>
          <small>Paystack fees recorded: {formatNaira(reconciliation.paystackFees)}</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Refunds completed</span>
          <strong>{formatNaira(reconciliation.refundsTotal)}</strong>
          <small>{reconciliation.providerSettlementNote}</small>
        </article>
      </section>

      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'paid', 'pending', 'refund_pending', 'refunded', 'contact_pending'].map((p) => (
              <button key={p} type="button" className={paymentFilter === p ? 'is-active' : ''} onClick={() => filter(p)}>{p.replaceAll('_', ' ')}</button>
            ))}
          </div>
          <form className="admin-search-field" onSubmit={submitSearch}>
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Order #, shop, buyer, or Paystack ref" />
          </form>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Order</th><th>Shop</th><th>Buyer</th><th>Payment</th><th className="is-right">Amount &amp; actions</th></tr>
            </thead>
            <tbody>
              {orders.data.map((order) => (
                <tr key={order.id}>
                  <td><strong>#{order.orderNumber}</strong><small>{order.itemsCount} items · {order.status.replaceAll('_', ' ')}</small></td>
                  <td>{order.storeName}</td>
                  <td><strong>{order.buyerName}</strong><small>{order.buyerPhone}</small></td>
                  <td><span className={`admin-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span><small>{order.paymentReference || order.paymentMethod || '—'}</small></td>
                  <td className="is-right">
                    <strong>{formatNaira(order.amountPaid)}</strong>
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end', marginTop: 6 }}>
                      <button type="button" className="admin-button admin-button--outline" onClick={() => setChatOrder(order)}>Messages ({order.messages.length})</button>
                      <button type="button" className="admin-button admin-button--outline" onClick={() => openEdit(order)}>Edit</button>
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        onClick={() => {
                          if (window.confirm(`Delete order #${order.orderNumber}?`)) {
                            router.delete(`/admin/orders/${order.id}`, { preserveScroll: true });
                          }
                        }}
                      >
                        Delete
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {orders.last_page > 1 && (
          <nav className="admin-pagination">
            {orders.links.map((p, i) => <Link key={i} href={p.url ?? '#'} className={`${p.active ? 'is-active' : ''}${p.url ? '' : ' is-disabled'}`}>{p.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}
          </nav>
        )}
      </section>

      {formOpen && (
        <div className="admin-dialog-backdrop" role="presentation" onMouseDown={(e) => { if (e.target === e.currentTarget) setFormOpen(false); }}>
          <section className="admin-form-dialog" role="dialog" aria-modal="true" aria-label={editing ? 'Edit order' : 'Create order'}>
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">ORDER CRUD</span><h2>{editing ? `Edit order #${editing.orderNumber}` : 'Create order'}</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setFormOpen(false)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitOrder} className="admin-form-grid">
              {!editing && (
                <>
                  <label className="admin-field admin-field--wide">
                    Shop
                    <select value={orderForm.data.store_id} onChange={(e) => orderForm.setData({ ...orderForm.data, store_id: e.target.value, product_id: '' })} required>
                      {storeOptions.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                    </select>
                  </label>
                  <label className="admin-field">
                    Product (optional)
                    <select value={orderForm.data.product_id} onChange={(e) => orderForm.setData('product_id', e.target.value)}>
                      <option value="">Custom total amount</option>
                      {storeProducts.map((p) => <option key={p.id} value={p.id}>{p.name} ({formatNaira(p.price)})</option>)}
                    </select>
                  </label>
                  <label className="admin-field">
                    {orderForm.data.product_id ? 'Quantity' : 'Custom subtotal (₦)'}
                    {orderForm.data.product_id ? (
                      <input type="number" min="1" value={orderForm.data.quantity} onChange={(e) => orderForm.setData('quantity', e.target.value)} />
                    ) : (
                      <input type="number" min="0" step="0.01" value={orderForm.data.custom_total} onChange={(e) => orderForm.setData('custom_total', e.target.value)} />
                    )}
                  </label>
                </>
              )}
              <label className="admin-field">Buyer name<input value={orderForm.data.buyer_name} onChange={(e) => orderForm.setData('buyer_name', e.target.value)} required /></label>
              <label className="admin-field">Buyer phone<input value={orderForm.data.buyer_phone} onChange={(e) => orderForm.setData('buyer_phone', e.target.value)} required /></label>
              <label className="admin-field">Buyer email<input type="email" value={orderForm.data.buyer_email} onChange={(e) => orderForm.setData('buyer_email', e.target.value)} /></label>
              <label className="admin-field">Fulfillment<select value={orderForm.data.fulfillment_type} onChange={(e) => orderForm.setData('fulfillment_type', e.target.value)}><option value="campus_pickup">campus_pickup</option><option value="hostel_delivery">hostel_delivery</option></select></label>
              <label className="admin-field">Pickup / campus spot<select value={orderForm.data.pickup_location} onChange={(e) => orderForm.setData('pickup_location', e.target.value)}><option value="">Default</option>{campusZones.map((z) => <option key={z} value={z}>{z}</option>)}</select></label>
              <label className="admin-field">Delivery fee (₦)<input type="number" min="0" step="0.01" value={orderForm.data.delivery_fee} onChange={(e) => orderForm.setData('delivery_fee', e.target.value)} /></label>
              {editing && (
                <label className="admin-field">Order total (₦)<input type="number" min="0" step="0.01" value={orderForm.data.total} onChange={(e) => orderForm.setData('total', e.target.value)} required /></label>
              )}
              <label className="admin-field">
                Order status
                <select value={orderForm.data.status} onChange={(e) => orderForm.setData('status', e.target.value)}>
                  {['pending', 'awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup', 'completed', 'cancelled'].map((s) => <option key={s} value={s}>{s}</option>)}
                </select>
              </label>
              <label className="admin-field">
                Payment status
                <select value={orderForm.data.payment_status} onChange={(e) => orderForm.setData('payment_status', e.target.value)}>
                  {['contact_pending', 'pending', 'paid', 'failed', 'refund_pending', 'refunded'].map((s) => <option key={s} value={s}>{s}</option>)}
                </select>
              </label>
              <label className="admin-field admin-field--wide">Notes<textarea rows={2} value={orderForm.data.notes} onChange={(e) => orderForm.setData('notes', e.target.value)} /></label>
              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setFormOpen(false)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={orderForm.processing}>Save order</button>
              </div>
            </form>
          </section>
        </div>
      )}

      {chatOrder && (
        <div className="admin-dialog-backdrop" role="presentation" onMouseDown={(e) => { if (e.target === e.currentTarget) setChatOrder(null); }}>
          <section className="admin-form-dialog" role="dialog" aria-modal="true" aria-label={`Order messages for ${chatOrder.orderNumber}`}>
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">ORDER MESSAGES CRUD</span><h2>Order #{chatOrder.orderNumber}</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setChatOrder(null)} aria-label="Close">×</button>
            </div>
            <div style={{ display: 'grid', gap: 8, marginBottom: 14, maxHeight: 280, overflowY: 'auto' }}>
              {chatOrder.messages.map((m) => (
                <div key={m.id} style={{ padding: 10, borderRadius: 8, border: '1px solid #e2e8f0' }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 12 }}>
                    <strong>{m.senderName} ({m.senderRole})</strong>
                    <div className="platform-inline-actions">
                      <button type="button" className="admin-text-link" onClick={() => { setEditingMsgId(m.id); setEditingMsgBody(m.body); }}>Edit</button>
                      <button type="button" className="admin-text-link" onClick={() => router.delete(`/admin/order-messages/${m.id}`, { preserveScroll: true, onSuccess: () => setChatOrder(null) })}>Delete</button>
                    </div>
                  </div>
                  {editingMsgId === m.id ? (
                    <div style={{ display: 'flex', gap: 6, marginTop: 6 }}>
                      <input value={editingMsgBody} onChange={(e) => setEditingMsgBody(e.target.value)} style={{ flex: 1 }} />
                      <button type="button" className="admin-button admin-button--primary" onClick={() => router.put(`/admin/order-messages/${m.id}`, { body: editingMsgBody }, { preserveScroll: true, onSuccess: () => { setEditingMsgId(null); setChatOrder(null); } })}>Save</button>
                    </div>
                  ) : (
                    <p style={{ margin: '4px 0 0', fontSize: 13 }}>{m.body}</p>
                  )}
                </div>
              ))}
              {chatOrder.messages.length === 0 && <p className="shopfront-muted-note">No messages on this order yet.</p>}
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                msgForm.post(`/admin/orders/${chatOrder.id}/messages`, {
                  preserveScroll: true,
                  onSuccess: () => {
                    msgForm.reset();
                    setChatOrder(null);
                  },
                });
              }}
              className="admin-form-grid"
            >
              <label className="admin-field">Sender role<select value={msgForm.data.sender_role} onChange={(e) => msgForm.setData('sender_role', e.target.value)}><option value="admin">admin</option><option value="seller">seller</option><option value="buyer">buyer</option></select></label>
              <label className="admin-field admin-field--wide">New message<textarea rows={2} value={msgForm.data.body} onChange={(e) => msgForm.setData('body', e.target.value)} required /></label>
              <div className="admin-form-actions admin-field--wide">
                <button type="submit" className="admin-button admin-button--primary" disabled={msgForm.processing}>Post message</button>
              </div>
            </form>
          </section>
        </div>
      )}
    </PlatformAdminLayout>
  );
}
