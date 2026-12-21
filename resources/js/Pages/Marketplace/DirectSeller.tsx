import { Link } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import ProductCard from '../../Components/ProductCard';
import SellerContactLinks, { type SellerContactLink } from '../../Components/SellerContactLinks';
import SiteLayout from '../../Components/SiteLayout';
import type { ProductPreview } from '../../types';

interface DirectSellerProps {
  seller: {
    id: number;
    name: string;
    slug: string;
    campusZone: string | null;
    pickupLocation: string | null;
    offersPickup: boolean;
    verified: boolean;
    directTier: 'free' | 'plus';
    onlineCheckoutAvailable: boolean;
    isOwnProfile: boolean;
    ratingAvg: number;
    reviewsCount: number;
    contacts: SellerContactLink[];
  };
  products: ProductPreview[];
}

export default function DirectSeller({ seller, products }: DirectSellerProps) {
  return (
    <SiteLayout title={`${seller.name} - Direct Seller`} headerVariant="explore">
      <section className="market-hero direct-seller-hero">
        <div className="section-shell direct-seller-hero-inner">
          <div className="direct-seller-identity">
            <span className="direct-seller-avatar" aria-hidden="true">
              {seller.name.slice(0, 1).toUpperCase()}
            </span>
            <div>
              <span className="eyebrow">
                DIRECT CAMPUS SELLER{seller.verified ? ' · VERIFIED' : ''}
              </span>
              <h1>{seller.name}</h1>
              <div className="direct-seller-meta-row">
                {seller.campusZone && (
                  <span><Icon name="map-pin" size={14} />{seller.campusZone}</span>
                )}
                {seller.offersPickup && (
                  <span><Icon name="package" size={14} />Pickup: {seller.pickupLocation || 'Arranged on campus'}</span>
                )}
                {seller.reviewsCount > 0 && (
                  <span>★ {seller.ratingAvg.toFixed(1)} ({seller.reviewsCount} {seller.reviewsCount === 1 ? 'review' : 'reviews'})</span>
                )}
                <span>{products.length} {products.length === 1 ? 'listing' : 'listings'}</span>
              </div>
            </div>
          </div>

          {!seller.isOwnProfile && seller.contacts.length > 0 && (
            <div className="direct-seller-contacts-panel">
              <SellerContactLinks heading="Contact seller" compact contacts={seller.contacts} />
            </div>
          )}
        </div>
      </section>

      <section className="market-page section-shell">
        {seller.isOwnProfile && (
          <div className="own-listing-notice" role="status" style={{ marginBottom: 20 }}>
            <Icon name="shield-check" size={17} />
            <span>
              <strong>This is your public seller profile</strong>
              <small>Buyers can see all of your active individual listings and contact links here. You cannot purchase your own items.</small>
            </span>
          </div>
        )}

        <div className="market-section-heading">
          <div>
            <span className="eyebrow">AVAILABLE LISTINGS</span>
            <h2>Items from {seller.name}</h2>
          </div>
          <Link className="text-link text-link-icon" href="/stores">
            <span>Browse all products</span>
            <Icon name="arrow-right" size={15} />
          </Link>
        </div>

        {products.length > 0 ? (
          <div className="market-product-grid">
            {products.map((product, index) => (
              <ProductCard key={product.id} product={product} index={index} />
            ))}
          </div>
        ) : (
          <div className="market-empty">
            <span className="market-empty-icon"><Icon name="box" size={21} /></span>
            <h3>No active listings right now.</h3>
            <p>Check back later or explore other campus finds across Covenant University.</p>
            <Link className="button button-dark" href="/explore">
              <Icon name="basket" size={15} />Explore marketplace
            </Link>
          </div>
        )}
      </section>
    </SiteLayout>
  );
}
