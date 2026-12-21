import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import PaginationControls from '../../Components/PaginationControls';
import ShareQrCard from '../../Components/ShareQrCard';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira, productHref } from '../../lib/format';
import type { PaginatedData } from '../../types';

type QrListing = {
  id: number;
  name: string;
  slug: string;
  category: string;
  price: number;
  stock: number;
  imageUrl: string | null;
  active: boolean;
};

type Props = {
  canUseQrCodes?: boolean;
  products: PaginatedData<QrListing>;
  search: string;
  productStatusFilter: string;
  stats: { total: number; active: number };
  isPlusTier: boolean;
};

export default function QrCodes({ canUseQrCodes = false, products, search, productStatusFilter, stats, isPlusTier }: Props) {
  const [query, setQuery] = useState(search);

  function navigateFilters(next: { q?: string; product_status?: string }) {
    router.get('/sell/qr-codes', {
      q: (next.q !== undefined ? next.q : query) || undefined,
      product_status: next.product_status ?? productStatusFilter,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  return (
    <SiteLayout title="Listing QR codes" headerVariant="profile">
      <section className="account-page">
        <div className="account-shell">
          <header className="account-heading">
            <div>
              <span className="eyebrow">SHARE &amp; PROMOTE · {isPlusTier ? 'DIRECT PLUS' : 'DIRECT FREE'}</span>
              <h1>Listing QR codes</h1>
              <p style={{ margin: '6px 0 0', color: '#55665d' }}>
                Download individual scannable QR posters for every item you sell on Campus Store.
              </p>
            </div>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 10 }}>
              <Link className="button button-outline" href="/sell">
                <Icon name="arrow-left" size={16} />Back to listings
              </Link>
              {isPlusTier && (
                <Link className="button button-dark" href="/direct-admin/qr-codes">
                  <Icon name="qr-code" size={16} />Direct Plus QR Hub
                </Link>
              )}
            </div>
          </header>

          <section className="account-panel">
            {!canUseQrCodes ? (
              <div className="admin-empty-state">
                <span><Icon name="lock" size={22} /></span>
                <h3>QR code posters are a Direct Plus feature</h3>
                <p>Upgrade to Direct Plus to generate downloadable QR code posters for every listing and unlock unlimited items, lower commission, and verification.</p>
                <Link className="admin-button admin-button--primary" href="/seller-plan?mode=direct&from=sell">
                  <Icon name="sparkles" size={16} />Upgrade to Direct Plus
                </Link>
              </div>
            ) : (
              <>
                <div className="admin-list-toolbar" style={{ marginBottom: 16 }}>
                  <div className="admin-filter-tabs">
                    <button type="button" className={productStatusFilter === 'all' ? 'is-active' : ''} onClick={() => navigateFilters({ product_status: 'all' })}>
                      All <small>{stats.total}</small>
                    </button>
                    <button type="button" className={productStatusFilter === 'active' ? 'is-active' : ''} onClick={() => navigateFilters({ product_status: 'active' })}>
                      Active <small>{stats.active}</small>
                    </button>
                    <button type="button" className={productStatusFilter === 'inactive' ? 'is-active' : ''} onClick={() => navigateFilters({ product_status: 'inactive' })}>
                      Paused
                    </button>
                  </div>
                  <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); navigateFilters({ q: query }); }}>
                    <Icon name="search" size={16} />
                    <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search listing QR codes" />
                  </form>
                </div>

                {products.data.length > 0 ? (
                  <>
                    <div className="qr-grid">
                      {products.data.map((product) => (
                        <ShareQrCard
                          key={product.id}
                          compact
                          eyebrow={product.category}
                          title={product.name}
                          meta={`${formatNaira(product.price)} · ${product.stock} left`}
                          badge={{ label: product.active ? 'Live' : 'Paused', tone: product.active ? 'live' : 'draft' }}
                          description=""
                          url={productHref('', product.slug, true)}
                          fileSlug={`item-${product.slug}`}
                          qrSize={132}
                        />
                      ))}
                    </div>
                    <PaginationControls pagination={products} label="listing QR codes" />
                  </>
                ) : (
                  <div className="admin-empty-state">
                    <span><Icon name="qr-code" size={22} /></span>
                    <h3>{search || productStatusFilter !== 'all' ? 'No matching listing QR codes' : 'No listings yet'}</h3>
                    <p>{search || productStatusFilter !== 'all' ? 'Try another search or filter.' : 'Add an item in Direct Listings to automatically generate its QR code.'}</p>
                    <Link className="admin-button admin-button--primary" href="/sell">
                      <Icon name="plus" size={16} />Go to listings
                    </Link>
                  </div>
                )}
              </>
            )}
          </section>
        </div>
      </section>
    </SiteLayout>
  );
}
