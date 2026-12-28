import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import Icon from '../../Components/Icon';
import PaginationControls from '../../Components/PaginationControls';
import ShareQrCard from '../../Components/ShareQrCard';
import { formatNaira, productHref, storeHref } from '../../lib/format';
import type { PaginatedData } from '../../types';

type QrProduct = {
  id: number;
  name: string;
  slug: string;
  price: number;
  stock: number;
  subcategory: string | null;
  imageUrl: string | null;
  active: boolean;
};

type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  canUseQrCodes?: boolean;
  products: PaginatedData<QrProduct>;
  search: string;
  statusFilter: string;
  stats: { total: number; active: number };
};

export default function QrCodes({ activeStore, stores, canUseQrCodes = false, products, search, statusFilter, stats }: Props) {
  const [query, setQuery] = useState(search);
  const isUnpublished = !activeStore.isDemo && (!activeStore.isActive || activeStore.status !== 'active');

  function navigateFilters(next: { q?: string; status?: string }) {
    router.get('/seller-admin/qr-codes', {
      store: activeStore.slug,
      q: (next.q !== undefined ? next.q : query) || undefined,
      status: next.status ?? statusFilter,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  return (
    <AdminLayout
      title="QR codes"
      active="qr-codes"
      stores={stores}
      activeStore={activeStore}
      actions={
        <Link className="admin-button admin-button--outline" href={`/seller-admin/products?store=${encodeURIComponent(activeStore.slug)}`}>
          <Icon name="box" size={16} />Manage products
        </Link>
      }
    >
      {!canUseQrCodes ? (
        <section className="admin-panel">
          <div className="admin-empty-state">
            <span><Icon name="lock" size={22} /></span>
            <h3>QR code posters are a Shop Pro feature</h3>
            <p>Upgrade {activeStore.name} to Shop Pro to generate downloadable QR code posters for your storefront and every individual product.</p>
            <Link className="admin-button admin-button--primary" href={`/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`}>
              <Icon name="sparkles" size={16} />Upgrade to Shop Pro
            </Link>
          </div>
        </section>
      ) : (
        <>
          <section className="admin-panel" style={{ marginBottom: 18 }}>
            <ShareQrCard
              title={activeStore.name}
              eyebrow={isUnpublished ? 'SHOP QR CODE (PREVIEW)' : 'SHOP QR CODE'}
              description={
                isUnpublished
                  ? 'Your shop storefront QR poster goes live to buyers once you finish onboarding. All individual product QR codes below are already live via direct listing links!'
                  : 'Share your full storefront on WhatsApp status, hostel noticeboards, or printed fliers.'
              }
              url={isUnpublished ? `${storeHref(activeStore.slug)}?preview_draft=1` : storeHref(activeStore.slug)}
              fileSlug={`${activeStore.slug}-shop`}
            />
          </section>

          <section className="admin-panel">
            <div className="admin-section-heading">
              <div>
                <span className="admin-eyebrow">PRODUCT QR CODES</span>
                <h2>Individual product codes ({stats.total})</h2>
                <p>Each product gets its own scannable QR poster linking straight to its checkout page.</p>
              </div>
              <span className="admin-progress-count">{stats.active} active</span>
            </div>

            <div className="admin-list-toolbar" style={{ marginTop: 14 }}>
              <div className="admin-filter-tabs">
                <button type="button" className={statusFilter === 'all' ? 'is-active' : ''} onClick={() => navigateFilters({ status: 'all' })}>
                  All <small>{stats.total}</small>
                </button>
                <button type="button" className={statusFilter === 'active' ? 'is-active' : ''} onClick={() => navigateFilters({ status: 'active' })}>
                  Active
                </button>
                <button type="button" className={statusFilter === 'inactive' ? 'is-active' : ''} onClick={() => navigateFilters({ status: 'inactive' })}>
                  Paused
                </button>
              </div>
              <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); navigateFilters({ q: query }); }}>
                <Icon name="search" size={17} />
                <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search product QR codes" />
              </form>
            </div>

            {products.data.length > 0 ? (
              <>
                <div className="qr-grid">
                  {products.data.map((product) => (
                    <ShareQrCard
                      key={product.id}
                      compact
                      eyebrow={product.subcategory || 'PRODUCT'}
                      title={product.name}
                      meta={`${formatNaira(product.price)} · ${product.stock} in stock`}
                      badge={{ label: product.active ? 'Active' : 'Paused', tone: product.active ? 'live' : 'draft' }}
                      description=""
                      url={productHref(activeStore.slug, product.slug, isUnpublished)}
                      fileSlug={`${activeStore.slug}-${product.slug}`}
                      qrSize={132}
                    />
                  ))}
                </div>
                <PaginationControls pagination={products} label="product QR codes" />
              </>
            ) : (
              <div className="admin-empty-state">
                <span><Icon name="qr-code" size={22} /></span>
                <h3>{search || statusFilter !== 'all' ? 'No matching product QR codes' : 'No products yet'}</h3>
                <p>{search || statusFilter !== 'all' ? 'Try clearing your search or status filter.' : 'Add products to automatically generate individual QR posters for each item.'}</p>
                <Link className="admin-button admin-button--primary" href={`/seller-admin/products?store=${encodeURIComponent(activeStore.slug)}`}>
                  <Icon name="plus" size={16} />Go to products
                </Link>
              </div>
            )}
          </section>
        </>
      )}
    </AdminLayout>
  );
}
