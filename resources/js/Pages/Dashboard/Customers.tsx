import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import { formatNaira } from '../../lib/format';

type Customer = { name: string; phone: string; email: string | null; whatsAppUrl: string; ordersCount: number; paidTotal: number; lastOrderAt: string | null };
type PaginationLink = { url: string | null; label: string; active: boolean };
type PaginatedCustomers = { data: Customer[]; links: PaginationLink[]; current_page: number; last_page: number; total: number };
type Props = { activeStore: ActiveAdminStore; stores: AdminStore[]; customers: PaginatedCustomers; repeatCustomers: number; search: string };
const dateFormat = (date: string | null) => date ? new Intl.DateTimeFormat('en-NG', { dateStyle: 'medium' }).format(new Date(date)) : '—';

export default function Customers({ activeStore, stores, customers, repeatCustomers, search }: Props) {
  const [query, setQuery] = useState(search);
  const submit = (event: FormEvent) => { event.preventDefault(); router.get('/seller-admin/customers', { store: activeStore.slug, q: query || undefined }, { preserveState: true, replace: true }); };
  return <AdminLayout title="Customers" active="customers" stores={stores} activeStore={activeStore}>
    <section className="admin-stat-grid admin-stat-grid--compact"><article className="admin-stat-card"><span className="admin-stat-label">Customers</span><strong>{customers.total}</strong><small>{search ? 'Matching buyers' : 'Buyers with an order'}</small></article><article className="admin-stat-card"><span className="admin-stat-label">Repeat customers</span><strong>{repeatCustomers}</strong><small>More than one order</small></article><article className="admin-stat-card"><span className="admin-stat-label">Customer records</span><strong>Order-based</strong><small>Grouped by phone number</small></article></section>
    <section className="admin-panel"><div className="admin-list-toolbar"><div><span className="admin-eyebrow">BUYER RELATIONSHIPS</span><h2 className="admin-toolbar-title">Your customers</h2></div><form className="admin-search-field" onSubmit={submit}><Icon name="search" size={17} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search name, email or number" /></form></div>
      {customers.data.length ? <><div className="admin-table-wrap"><table className="admin-table"><caption className="sr-only">Store customers</caption><thead><tr><th scope="col">Customer</th><th scope="col">Orders</th><th scope="col">Paid online</th><th scope="col">Last order</th><th scope="col">Contact</th></tr></thead><tbody>{customers.data.map((customer) => <tr key={customer.phone}><td><div className="admin-customer-name"><span>{customer.name.trim().slice(0, 1).toUpperCase() || '?'}</span><div><strong>{customer.name}</strong><small>{customer.email || customer.phone}</small>{customer.email && <small>{customer.phone}</small>}</div></div></td><td>{customer.ordersCount}</td><td><strong>{formatNaira(customer.paidTotal)}</strong></td><td>{dateFormat(customer.lastOrderAt)}</td><td><a className="admin-contact-link" href={customer.whatsAppUrl} target="_blank" rel="noreferrer"><Icon name="message" size={16} /> WhatsApp</a></td></tr>)}</tbody></table></div>{customers.last_page > 1 && <nav className="admin-pagination" aria-label="Customer pages">{customers.links.map((page, index) => <Link key={`${page.label}-${index}`} href={page.url ?? '#'} preserveScroll aria-current={page.active ? 'page' : undefined} className={`${page.active ? 'is-active' : ''}${page.url ? '' : ' is-disabled'}`}>{page.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}</nav>}</> : <div className="admin-empty-state"><span><Icon name="users" size={22} /></span><h3>{search ? 'No customers match' : 'Your customer list will grow here'}</h3><p>Customers are summarized from existing orders, grouped by their phone number.</p></div>}
    </section>
  </AdminLayout>;
}
