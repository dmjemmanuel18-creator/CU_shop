import { Link, router } from '@inertiajs/react';
import ProductCard from '../../Components/ProductCard';
import SiteLayout from '../../Components/SiteLayout';
import type { ProductPreview, StorePreview } from '../../types';

type Props = {
  stores: StorePreview[];
  products: ProductPreview[];
};

export default function Index({ stores, products }: Props) {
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

        <section className="buyer-favorites-section">
          <h2>Saved shops ({stores.length})</h2>
          {stores.length === 0 ? (
            <p className="shopfront-muted-note">No saved shops yet. Click the save button on any storefront to keep it here.</p>
          ) : (
            <div className="buyer-fav-store-grid">
              {stores.map((store) => (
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
          )}
        </section>

        <section className="buyer-favorites-section">
          <h2>Saved products ({products.length})</h2>
          {products.length === 0 ? (
            <p className="shopfront-muted-note">No saved products yet.</p>
          ) : (
            <div className="market-product-grid">
              {products.map((product, index) => (
                <ProductCard product={product} index={index} key={product.id} />
              ))}
            </div>
          )}
        </section>
      </main>
    </SiteLayout>
  );
}
