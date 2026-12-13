import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import PaginationControls from '../../Components/PaginationControls';
import ProductCard from '../../Components/ProductCard';
import SiteLayout from '../../Components/SiteLayout';
import type { PaginatedData, ProductPreview, StorePreview } from '../../types';

type Props = {
  stores: PaginatedData<StorePreview>;
  products: PaginatedData<ProductPreview>;
  search: string;
  tabFilter: string;
};

export default function Index({ stores, products, search, tabFilter }: Props) {
  const [query, setQuery] = useState(search);

  function applyFilters(next: { q?: string; tab?: string }) {
    router.get('/favorites', {
      q: (next.q !== undefined ? next.q : query) || undefined,
      tab: next.tab ?? tabFilter,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  return (
    <SiteLayout title="Saved favorites" headerVariant="profile">
      <main className="section-shell buyer-feature-page">
        <div className="buyer-page-heading">
          <div>
            <span className="eyebrow">YOUR WISHLIST</span>
            <h1>Saved shops &amp; products</h1>
            <p>Quickly jump back to campus storefronts and items you saved.</p>
          </div>
          <Link className="button button-outline" href="/explore">Browse marketplace</Link>
        </div>

        <div className="admin-list-toolbar" style={{ marginBottom: 18 }}>
          <div className="admin-filter-tabs">
            {[
              { key: 'all', label: `All (${stores.total + products.total})` },
              { key: 'stores', label: `Shops (${stores.total})` },
              { key: 'products', label: `Products (${products.total})` },
            ].map((tab) => (
              <button
                key={tab.key}
                type="button"
                className={tabFilter === tab.key ? 'is-active' : ''}
                onClick={() => applyFilters({ tab: tab.key })}
              >
                {tab.label}
              </button>
            ))}
          </div>
          <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); applyFilters({ q: query }); }}>
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search saved shops or items" />
          </form>
        </div>

        {(tabFilter === 'all' || tabFilter === 'stores') && (
          <section className="buyer-favorites-section">
            <h2>Saved shops ({stores.total})</h2>
            {stores.data.length === 0 ? (
              <p className="shopfront-muted-note">{search ? 'No saved shops match your search.' : 'No saved shops yet. Click the save button on any storefront to keep it here.'}</p>
            ) : (
              <>
                <div className="buyer-fav-store-grid">
                  {stores.data.map((store) => (
                    <article className="account-panel buyer-fav-store-card" key={store.id}>
                      <div>
                        <span className="eyebrow">{store.category}</span>
                        <h3><Link href={`/${encodeURIComponent(store.slug)}`}>{store.name}</Link></h3>
                        <p>{store.bio || 'Campus Store storefront'}</p>
                      </div>
                      <div className="buyer-order-card-links">
                        <Link className="button button-dark" href={`/${encodeURIComponent(store.slug)}`}>Visit shop</Link>
                        <button type="button" className="button button-outline" onClick={() => router.post(`/favorites/stores/${encodeURIComponent(store.slug)}`, {}, { preserveScroll: true })}>Remove</button>
                      </div>
                    </article>
                  ))}
                </div>
                <PaginationControls pagination={stores} label="saved shops" />
              </>
            )}
          </section>
        )}

        {(tabFilter === 'all' || tabFilter === 'products') && (
          <section className="buyer-favorites-section">
            <h2>Saved products ({products.total})</h2>
            {products.data.length === 0 ? (
              <p className="shopfront-muted-note">{search ? 'No saved products match your search.' : 'No saved products yet.'}</p>
            ) : (
              <>
                <div className="market-product-grid">
                  {products.data.map((product, index) => (
                    <ProductCard product={product} index={index} key={product.id} />
                  ))}
                </div>
                <PaginationControls pagination={products} label="saved products" />
              </>
            )}
          </section>
        )}
      </main>
    </SiteLayout>
  );
}
