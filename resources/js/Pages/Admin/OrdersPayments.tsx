import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import { formatNaira } from '../../lib/format';

type OrderRow = {
  id: number;
  orderNumber: string;
  storeName: string;
  storeSlug: string;
  buyerName: string;
  status: string;
  paymentMethod: string | null;
  paymentStatus: string;
  paymentReference: string | null;
  total: number;
  amountPaid: number;
  paymentFee: number;
  itemsCount: number;
};

type Props = {
  badges: AdminBadges;
  search: string;
  paymentFilter: string;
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

export default function OrdersPayments({ badges, orders, reconciliation, search, paymentFilter }: Props) {
  const [query, setQuery] = useState(search);

  function filter(nextPayment = paymentFilter, q = query) {
    router.get('/admin/orders', { payment: nextPayment, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    filter();
  }

  return (
    <PlatformAdminLayout title="Orders & payment reconciliation" active="orders" badges={badges}>
      <div className="platform-inline-actions" style={{ marginBottom: 14 }}>
        <button type="button" className="admin-button admin-button--primary" onClick={() => router.post('/admin/payments/sync-settlements')}>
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
              <tr><th>Order</th><th>Shop</th><th>Buyer</th><th>Payment</th><th className="is-right">Amount paid</th></tr>
            </thead>
            <tbody>
              {orders.data.map((order) => (
                <tr key={order.id}>
                  <td><strong>#{order.orderNumber}</strong><small>{order.itemsCount} items · {order.status.replaceAll('_', ' ')}</small></td>
                  <td>{order.storeName}</td>
                  <td>{order.buyerName}</td>
                  <td><span className={`admin-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span><small>{order.paymentReference || order.paymentMethod || '—'}</small></td>
                  <td className="is-right"><strong>{formatNaira(order.amountPaid)}</strong><small>Fee: {formatNaira(order.paymentFee)}</small></td>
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
    </PlatformAdminLayout>
  );
}
