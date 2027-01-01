import { Link, usePage } from '@inertiajs/react';
import Icon from '../Components/Icon';
import MobilePromoBanner from '../Components/MobilePromoBanner';
import ProductArt from '../Components/ProductArt';
import ProductCard from '../Components/ProductCard';
import RecentlyViewedStrip from '../Components/RecentlyViewedStrip';
import ShopArtwork from '../Components/ShopArtwork';
import SiteLayout from '../Components/SiteLayout';
import { formatNaira, productHref, storeHref } from '../lib/format';
import type { ProductPreview, SharedProps, StorePreview } from '../types';

interface LandingProps {
  featuredStores: StorePreview[];
  featuredProducts: ProductPreview[];
  trendingProducts?: ProductPreview[];
}

export default function Landing({ featuredStores, featuredProducts, trendingProducts = [] }: LandingProps) {
  const { auth } = usePage<SharedProps>().props;
  const user = auth.user;
  const isSeller = user?.role === 'vendor';
  const startSellingHref = !user ? '/register' : '/seller-plan';

  return (
    <SiteLayout title="Your campus, one marketplace" headerVariant="home">
      <section className="hero-section">
        <div className="hero-shell">
          <div className="hero-copy">
            <div className="location-pill"><Icon name="map-pin" size={14} /> Covenant University · Ota, Ogun State</div>
            <h1>Your campus.<br /><em>One marketplace.</em></h1>
            <p className="hero-intro">Find the good stuff students make and sell. Shop campus businesses, discover individual finds, or open a store of your own.</p>
            <div className="hero-actions">
              <Link className="button button-dark" href="/explore"><Icon name="cart" size={17} />Explore marketplace</Link>
              {!isSeller && (
                <Link className="button button-outline" href={startSellingHref}><Icon name="store" size={16} />Start selling</Link>
              )}
            </div>
          </div>

          <div className="hero-visual" aria-label="A preview of products available on Campus Store">
            <div className="visual-topline"><span><b>CU</b> MARKETPLACE</span><span className="visual-live"><i /> OPEN ON CAMPUS</span></div>
            <div className="visual-title-row"><div><h2>Little finds.<br />Big campus energy.</h2></div><span className="sparkle" aria-hidden="true">✳</span></div>
            <div className="hero-product-grid">
              {featuredProducts.length ? featuredProducts.map((product, index) => (
                <Link className="hero-product" href={productHref(product.store.slug, product.slug)} key={product.id}>
                  <ProductArt variant={index} imageUrl={product.imageUrl} label={product.name}>
                    <span className="art-arrow" aria-hidden="true">↗</span>
                  </ProductArt>
                  <div className="hero-product-info"><span>{product.store.name}</span><b>{product.name}</b><strong>{formatNaira(product.price)}</strong></div>
                </Link>
              )) : (
                <>
                  <Link className="hero-product" href="/shops"><ProductArt variant={0} label="Campus"><span className="art-arrow" aria-hidden="true">↗</span></ProductArt><div className="hero-product-info"><span>Campus Store</span><b>Explore campus finds</b><strong>All shops <span aria-hidden="true">↗</span></strong></div></Link>
                  <Link className="hero-product" href="/explore"><ProductArt variant={1} label="CU"><span className="art-arrow" aria-hidden="true">↗</span></ProductArt><div className="hero-product-info"><span>Student sellers</span><b>Discover something new</b><strong>Explore <span aria-hidden="true">↗</span></strong></div></Link>
                </>
              )}
            </div>
            <div className="visual-bottomline"><span>From campus people, for campus people</span><span>01 - 04</span></div>
            <span className="visual-sticker" aria-hidden="true">CU<br /><small>LOCAL</small></span>
          </div>
        </div>
        <div className="hero-ornament hero-ornament-one" aria-hidden="true" />
        <div className="hero-ornament hero-ornament-two" aria-hidden="true" />
      </section>

      <section className="category-strip" aria-label="Shop by category">
        <div className="section-shell category-shell">
          <span className="strip-label">A little bit of everything</span>
          <div className="category-links">
            <Link href="/explore?category=Apparel"><span>01</span>Apparel</Link>
            <Link href="/explore?category=Food%20%26%20Snacks"><span>02</span>Food &amp; snacks</Link>
            <Link href="/explore?category=Tech%20%26%20Gadgets"><span>03</span>Tech &amp; gadgets</Link>
            <Link href="/explore?category=Books%20%26%20Study"><span>04</span>Books &amp; study</Link>
            <Link className="category-more" href="/explore">See everything <span aria-hidden="true">↗</span></Link>
          </div>
        </div>
      </section>

      <section className="stores-section" id="shops">
        <div className="section-shell">
          <MobilePromoBanner />
          {trendingProducts.length > 0 && (
            <section className="campus-rail-section" aria-label="Trending on campus" style={{ marginBottom: 42 }}>
              <div className="market-section-heading">
                <div>
                  <span className="eyebrow">POPULAR RIGHT NOW</span>
                  <h2>Trending on campus</h2>
                </div>
                <Link className="text-link text-link-icon" href="/stores">
                  <span>All products</span>
                  <Icon name="arrow-right" size={14} />
                </Link>
              </div>
              <div className="campus-product-rail">
                {trendingProducts.map((product, index) => (
                  <div className="campus-product-rail-item" key={`trend-${product.id}`}>
                    <ProductCard product={product} index={index} />
                  </div>
                ))}
              </div>
            </section>
          )}
          <RecentlyViewedStrip />
          <div className="section-heading"><div><span className="eyebrow">GOOD PEOPLE, GOOD FINDS</span><h2>Meet your campus shops.</h2></div><Link className="text-link text-link-icon" href="/shops"><Icon name="shopping-bag" size={14} />All shops</Link></div>
          {featuredStores.length ? (
            <div className="store-deck-stage" aria-label="Featured campus shops">
              <div className="store-deck">
                {featuredStores.slice(0, 5).map((store, index) => (
                  <article className={`shop-card-stack shop-card-stack--${index + 1}`} key={store.id}>
                    <div className="shop-card-details">
                      <div className="shop-card-meta-row">
                        <span className="shop-card-category">{store.category}{store.verified ? ' · Verified' : ''}</span>
                        {store.billingTier === 'paid' && <span className="pro-vendor-badge">Top Vendor</span>}
                      </div>
                      <h3>{store.name}</h3>
                      <p>{store.bio ?? 'Student-run finds, made for campus life.'}</p>
                      <span className="shop-card-item-count">{store.productsCount} {store.productsCount === 1 ? 'find' : 'finds'} on the shelf</span>
                      <Link className="shop-card-link" href={storeHref(store.slug)}><Icon name="shopping-bag" size={13} />Explore shop</Link>
                    </div>
                    <Link className="shop-card-front" href={storeHref(store.slug)} aria-label={`Open ${store.name}`}>
                      <ShopArtwork
                        name={store.name}
                        imageUrl={store.landingCardImageUrl || store.coverImageUrl}
                        logoUrl={store.logoUrl}
                        bannerStyle={store.bannerStyle}
                        accentColor={store.accentColor}
                      />
                    </Link>
                  </article>
                ))}
              </div>
              <p className="deck-hint"><span aria-hidden="true">✳</span> Hover over a card to peek inside</p>
            </div>
          ) : (
            <div className="empty-stores"><div className="empty-sparkle"><Icon name="store" size={24} /></div><h3>Your next favourite shop could be here.</h3><p>We’re getting campus sellers set up. Be one of the first to open a shop.</p>{!isSeller && <Link className="text-link text-link-icon" href={startSellingHref}><Icon name="store" size={14} />Start selling</Link>}</div>
          )}
        </div>
      </section>

      <section className="how-section" id="how-it-works">
        <div className="section-shell how-shell">
          <div className="how-copy"><span className="eyebrow eyebrow-light">CAMPUS LIFE, A LITTLE EASIER</span><h2>Good finds.<br />Close by.</h2><p>Campus Store brings campus sellers and students together in one simple place. Discover a shop, find a one-off gem, and connect directly with the person behind it.</p><Link className="button button-light" href="/explore"><Icon name="basket" size={16} />Explore Campus Store</Link></div>
          <div className="how-steps">
            <article><span>01</span><div><h3>Browse around</h3><p>Explore stores and individual products from the CU community.</p></div><b aria-hidden="true"><Icon name="search" size={23} /></b></article>
            <article><span>02</span><div><h3>Find your person</h3><p>See what a student seller has made, picked, or put together.</p></div><b aria-hidden="true"><Icon name="user" size={23} /></b></article>
            <article><span>03</span><div><h3>Keep it on campus</h3><p>Make your order and arrange a convenient campus pickup.</p></div><b aria-hidden="true"><Icon name="map-pin" size={23} /></b></article>
          </div>
          <div className="how-stamp" aria-hidden="true">MADE<br />FOR CU<br /><span>✳</span></div>
        </div>
      </section>

      <section className="telegram-channel-section" aria-labelledby="telegram-channel-heading">
        <div className="section-shell">
          <div className="telegram-channel-card">
            <div className="telegram-channel-copy">
              <div className="telegram-channel-eyebrow">
                <span className="telegram-channel-badge" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M21.94 4.18a1.25 1.25 0 0 0-1.35-.2L2.78 11.12a1.25 1.25 0 0 0 .06 2.34l4.52 1.54 1.75 5.44a1.25 1.25 0 0 0 2.08.47l2.58-2.66 4.42 3.24a1.25 1.25 0 0 0 1.96-.75l2.55-15.22a1.25 1.25 0 0 0-.76-1.34ZM9.7 14.44l8.36-5.5-6.64 6.72-.28 2.94-1.26-3.92-.18-.24Z" />
                  </svg>
                </span>
                <span>JOIN OUR TELEGRAM CHANNEL</span>
              </div>
              <h2 id="telegram-channel-heading">Never miss a campus drop.</h2>
              <p>
                Join <strong>@campusmarketplace</strong> on Telegram for flash deals, newly launched student shops, promo codes, and platform updates straight to your phone.
              </p>
              <div className="telegram-channel-perks">
                <span><Icon name="sparkles" size={13} /> Flash deals &amp; promos</span>
                <span><Icon name="store" size={13} /> New shop launches</span>
                <span><Icon name="bell" size={13} /> Campus updates</span>
              </div>
            </div>
            <div className="telegram-channel-cta">
              <a
                className="telegram-channel-btn"
                href="https://t.me/campusmarketplace"
                target="_blank"
                rel="noopener noreferrer"
              >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M21.94 4.18a1.25 1.25 0 0 0-1.35-.2L2.78 11.12a1.25 1.25 0 0 0 .06 2.34l4.52 1.54 1.75 5.44a1.25 1.25 0 0 0 2.08.47l2.58-2.66 4.42 3.24a1.25 1.25 0 0 0 1.96-.75l2.55-15.22a1.25 1.25 0 0 0-.76-1.34ZM9.7 14.44l8.36-5.5-6.64 6.72-.28 2.94-1.26-3.92-.18-.24Z" />
                </svg>
                <span>Join @campusmarketplace</span>
                <span aria-hidden="true">↗</span>
              </a>
              <small>t.me/campusmarketplace</small>
            </div>
          </div>
        </div>
      </section>

      {!isSeller && (
        <section className="seller-cta"><div className="section-shell seller-cta-inner"><div><span className="eyebrow">HAVE SOMETHING TO SELL?</span><h2>Make room for your idea.</h2><p>Set up a storefront and let the CU community find you.</p></div><Link className="button button-dark" href={startSellingHref}><Icon name="store" size={16} />Open your shop</Link></div></section>
      )}
    </SiteLayout>
  );
}
