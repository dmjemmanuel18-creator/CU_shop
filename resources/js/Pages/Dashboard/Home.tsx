import { Link } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import { formatDate, formatNaira } from '../../lib/format';

type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  setup: { hasProducts: boolean; hasDesign: boolean; hasPaymentsOrPickup: boolean };
  stats: { products: number; activeProducts: number; orders: number; pendingOrders: number; onlineSales: number; paidOrders: number };
  recentOrders: { id: number; orderNumber: string; buyerName: string; status: string; paymentStatus: string; total: number; createdAt: string | null; itemsCount: number }[];
};

function shortDate(date: string | null) {
  return formatDate(date);
}

export default function Home({ activeStore, stores, setup, stats, recentOrders }: Props) {
  const storeQuery = `?store=${encodeURIComponent(activeStore.slug)}`;
  const isUnpublished = !activeStore.isDemo && (!activeStore.isActive || activeStore.status !== 'active');
  const storefrontUrl = isUnpublished
    ? `/${encodeURIComponent(activeStore.slug)}?preview_draft=1`
    : `/${encodeURIComponent(activeStore.slug)}`;
  const checklist = [
    { complete: setup.hasProducts, number: '01', title: 'Add your first product', copy: 'List something buyers can order from your shop.', href: `/seller-admin/products${storeQuery}`, action: 'Add product', icon: 'box' as const },
    { complete: setup.hasDesign, number: '02', title: 'Build your shop page', copy: 'Arrange sections, add content and shape the live layout.', href: `/seller-admin/design${storeQuery}`, action: 'Open shop editor', icon: 'store' as const },
    { complete: setup.hasPaymentsOrPickup, number: '03', title: 'Set up how orders work', copy: 'Choose your buyer contact, pickup and payment options.', href: `/seller-admin/settings${storeQuery}`, action: 'Review settings', icon: 'settings' as const },
  ];

  return <AdminLayout title="Home" active="home" stores={stores} activeStore={activeStore}>
    <section className="admin-welcome-card">
      <div><span className="admin-welcome-kicker">YOUR CAMPUS BUSINESS, AT A GLANCE</span><h2>Welcome back{activeStore.name ? ` to ${activeStore.name}` : ''}</h2><p>Manage your products, keep orders moving and grow your campus shop.</p><div className="admin-welcome-actions">
        <Link className="admin-button admin-button--light" href={`/seller-admin/products${storeQuery}`}><Icon name="plus" size={17} />Add product</Link>
        <a className="admin-button admin-button--glass" href={storefrontUrl} target="_blank" rel="noreferrer">{isUnpublished ? 'Preview draft' : 'View storefront'} <Icon name="arrow-up-right" size={16} /></a>
      </div></div>
      <div className="admin-welcome-mark"><img src="/images/campus-store-logo.png" alt="" /></div>
      <span className="admin-welcome-orbit admin-welcome-orbit--one" /><span className="admin-welcome-orbit admin-welcome-orbit--two" />
    </section>

    <section className="admin-stat-grid" aria-label="Shop overview">
      <article className="admin-stat-card"><span className="admin-stat-icon admin-tone-green"><Icon name="bag" size={18} /></span><span className="admin-stat-label">Orders</span><strong>{stats.orders}</strong><small>{stats.pendingOrders} need attention</small></article>
      <article className="admin-stat-card"><span className="admin-stat-icon admin-tone-violet"><Icon name="box" size={18} /></span><span className="admin-stat-label">Products</span><strong>{stats.products}</strong><small>{stats.activeProducts} active listings</small></article>
      <article className="admin-stat-card"><span className="admin-stat-icon admin-tone-amber"><Icon name="chart" size={18} /></span><span className="admin-stat-label">Online sales</span><strong>{formatNaira(stats.onlineSales)}</strong><small>{stats.paidOrders} paid online orders</small></article>
    </section>

    {checklist.some((item) => !item.complete) && <section className="admin-panel admin-setup-panel">
      <div className="admin-section-heading"><div><span className="admin-eyebrow">GET STARTED</span><h2>Set up your shop</h2><p>Complete a few essentials to give buyers a better experience.</p></div><span className="admin-progress-count">{checklist.filter((item) => item.complete).length} / 3 done</span></div>
      <div className="admin-setup-grid">{checklist.map((item) => <article className={`admin-setup-card${item.complete ? ' is-complete' : ''}`} key={item.number}>
        <div className="admin-setup-card-top"><span className="admin-step-number">{item.number}</span><span className="admin-setup-icon"><Icon name={item.icon} size={19} /></span>{item.complete && <span className="admin-complete-mark"><Icon name="check" size={14} /></span>}</div>
        <h3>{item.title}</h3><p>{item.copy}</p>
        <Link href={item.href} className="admin-text-link">{item.complete ? 'Review' : item.action}<Icon name="arrow-right" size={15} /></Link>
      </article>)}</div>
    </section>}

    <section className="admin-panel">
      <div className="admin-section-heading"><div><span className="admin-eyebrow">LATEST ACTIVITY</span><h2>Recent orders</h2><p>Your latest buyer orders for {activeStore.name}.</p></div><Link className="admin-button admin-button--outline" href={`/seller-admin/orders${storeQuery}`}>View all orders <Icon name="arrow-right" size={15} /></Link></div>
      {recentOrders.length ? <div className="admin-table-wrap"><table className="admin-table"><caption className="sr-only">Recent store orders</caption><thead><tr><th scope="col">Order</th><th scope="col">Buyer</th><th scope="col">Date</th><th scope="col">Payment</th><th scope="col">Status</th><th scope="col" className="is-right">Total</th></tr></thead><tbody>{recentOrders.map((order) => <tr key={order.id}><td><strong>#{order.orderNumber}</strong><small>{order.itemsCount} items</small></td><td>{order.buyerName}</td><td>{shortDate(order.createdAt)}</td><td><span className={`admin-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span></td><td><span className={`admin-tag admin-tag--${order.status}`}>{order.status.replaceAll('_', ' ')}</span></td><td className="is-right"><strong>{formatNaira(order.total)}</strong></td></tr>)}</tbody></table></div> : <div className="admin-empty-state"><span><Icon name="bag" size={22} /></span><h3>No orders yet</h3><p>When buyers place orders, you’ll see them here.</p><a href={storefrontUrl} target="_blank" rel="noreferrer" className="admin-text-link">{isUnpublished ? 'Preview draft storefront' : 'View your storefront'} <Icon name="arrow-up-right" size={15} /></a></div>}
    </section>
  </AdminLayout>;
}
