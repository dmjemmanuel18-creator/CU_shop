import { useState } from 'react';
import type { AnimationEvent, FormEvent, MouseEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import CategoryScroller from '../../Components/CategoryScroller';
import Icon from '../../Components/Icon';
import ProductCard from '../../Components/ProductCard';
import RecentlyViewedStrip from '../../Components/RecentlyViewedStrip';
import ShopArtwork from '../../Components/ShopArtwork';
import SiteLayout from '../../Components/SiteLayout';
import type { ProductPreview, SharedProps, StorePreview } from '../../types';

interface ExploreProps {
  stores: StorePreview[];
  products: ProductPreview[];
  trendingProducts?: ProductPreview[];
  categories: string[];
  campusZones?: string[];
  categoryImages: Record<string, string>;
  search: string;
  selectedCategory: string;
  filters?: { hall: string; sort: string; in_stock: boolean };
}

function exploreHref(search: string, category: string): string {
  const params = new URLSearchParams();
  if (search) params.set('q', search);
  if (category) params.set('category', category);
  return `/explore${params.size ? `?${params.toString()}` : ''}`;
}

export default function Explore({ stores, products, trendingProducts = [], categories, campusZones = [], categoryImages, search, selectedCategory, filters }: ExploreProps) {
  const { auth, promoTrialBanners } = usePage<SharedProps>().props;
  const isSeller = auth.user?.role === 'vendor';
  const startSellingHref = auth.user ? '/seller-plan' : '/register';
  const mobilePromoOffer = promoTrialBanners?.openOffer ?? promoTrialBanners?.promoCodeOffer ?? null;
  const mobilePromoCount = (promoTrialBanners?.openOffer ? 1 : 0) + (promoTrialBanners?.promoCodeOffer ? 1 : 0);
  const mobilePromoIsFree = mobilePromoOffer ? (mobilePromoOffer.isFreeTrial ?? ((mobilePromoOffer.discountPercentage ?? 100) >= 100)) : false;
  const mobilePromoHref = mobilePromoOffer
    ? (auth.user
      ? (mobilePromoOffer.code ? `/redeem-code?code=${encodeURIComponent(mobilePromoOffer.code)}` : '/redeem-code')
      : (mobilePromoOffer.code ? `/register?promo=${encodeURIComponent(mobilePromoOffer.code)}` : '/register?promo=1'))
    : '/redeem-code';
  const mobilePromoTitle = mobilePromoOffer
    ? (mobilePromoOffer.modalHeadline
      || (mobilePromoIsFree
        ? `${mobilePromoOffer.durationLabel} Free ${mobilePromoOffer.planLabel}`
        : `${mobilePromoOffer.discountPercentage ?? 100}% Off ${mobilePromoOffer.planLabel}`))
    : '';
  const mobilePromoTag = mobilePromoOffer?.headerTagLabel?.trim()
    || (mobilePromoIsFree ? 'Free trial available' : 'Promo available');
  const [query, setQuery] = useState(search);
  const [hall, setHall] = useState(filters?.hall ?? '');
  const [sort, setSort] = useState(filters?.sort ?? 'featured');
  const [pendingPage, setPendingPage] = useState<string | null>(null);

  function applyExploreFilter(nextHall = hall, nextSort = sort) {
    router.get('/explore', {
      q: query || undefined,
      category: selectedCategory || undefined,
      hall: nextHall || undefined,
      sort: nextSort !== 'featured' ? nextSort : undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    router.get('/explore', { q: query || undefined, category: selectedCategory || undefined }, { preserveState: true, preserveScroll: true, replace: true });
  }

  function transitionPage(event: MouseEvent, href: string) {
    if (pendingPage) {
      event.preventDefault();
      return;
    }
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      router.visit(href);
      return;
    }
    setPendingPage(href);
  }

  function finishRouteTransition(event: AnimationEvent<HTMLDivElement>) {
    if (event.target !== event.currentTarget || event.animationName !== 'explore-slide-out-left' || !pendingPage) return;
    router.visit(pendingPage);
  }

  return (
    <SiteLayout title="Explore Campus Store" headerVariant="explore">
      <div className={`explore-route-content${pendingPage ? ' is-leaving' : ''}`} onAnimationEnd={finishRouteTransition}>
      <section className="market-hero">
        <div className="section-shell market-hero-inner">
          <div><span className="eyebrow">COVENANT UNIVERSITY · OTA</span><h1>Find your next<br /><em>campus favourite.</em></h1><p>Browse student-run stores and individual finds from around CU.</p></div>
          <span className="market-hero-mark" aria-hidden="true"><img className="market-hero-logo" src="/images/campus-store-logo.png" alt="" /><span>✳</span></span>
          <form action="/explore" method="GET" className="market-search" onSubmit={submit}>
            <label className="sr-only" htmlFor="market-search">Search shops and products</label>
            <span className="market-search-icon"><Icon name="search" size={19} /></span><input id="market-search" name="q" type="search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search shops, snacks, study gear..." />
            {selectedCategory && <input type="hidden" name="category" value={selectedCategory} />}
            <button type="submit">Search</button>
          </form>
        </div>
      </section>

      <section className="market-page section-shell">
        {mobilePromoOffer && (
          <aside className="explore-mobile-promo" aria-label="Available promotion">
            <div className="explore-mobile-promo-copy">
              <div className="explore-mobile-promo-meta">
                <span className="explore-mobile-promo-pill">
                  <Icon name="sparkles" size={12} />
                  <span>{mobilePromoTag}</span>
                </span>
                {mobilePromoCount > 1 && (
                  <span className="explore-mobile-promo-count">{mobilePromoCount} offers</span>
                )}
              </div>
              <strong>{mobilePromoTitle}</strong>
              <small>
                {mobilePromoOffer.code
                  ? <>Use code <code>{mobilePromoOffer.code}</code>{mobilePromoOffer.spotsLeft !== null ? ` · ${mobilePromoOffer.spotsLeft} left` : ''}</>
                  : (mobilePromoOffer.spotsLeft !== null
                    ? `No promo code needed · ${mobilePromoOffer.spotsLeft} spot${mobilePromoOffer.spotsLeft === 1 ? '' : 's'} left`
                    : 'No promo code needed · Claim in one tap')}
              </small>
            </div>
            <Link className="explore-mobile-promo-cta" href={mobilePromoHref}>
              <span>{auth.user ? (mobilePromoIsFree ? 'Claim trial' : 'View offer') : 'Claim offer'}</span>
              <Icon name="arrow-right" size={14} />
            </Link>
          </aside>
        )}
        {stores.length > 0 && <>
          <div className="market-section-heading"><div><span className="eyebrow">THE PEOPLE BEHIND THE FINDS</span><h2>{search || selectedCategory ? 'Shops for you' : 'Shops around campus'}</h2></div><Link className="text-link text-link-icon" href="/shops" onClick={(event) => transitionPage(event, '/shops')} aria-disabled={Boolean(pendingPage)}><span>All shops</span><Icon name="arrow-right" size={15} /></Link></div>
          <div className="market-store-list">
            {stores.map((store) => <article className="shop-card-stack market-shop-card" key={store.id}>
              <div className="shop-card-details">
                <div className="shop-card-meta-row">
                  <span className="shop-card-category">{store.category}{store.verified ? ' · Verified' : ''}</span>
                  {store.hoursStatusLabel && (
                    <span className={`open-now-pill${store.isOpenNow ? ' is-open' : ' is-closed'}`}>
                      <i aria-hidden="true" />
                      {store.hoursStatusLabel}
                    </span>
                  )}
                  {store.billingTier === 'paid' && <span className="pro-vendor-badge">Top Vendor</span>}
                </div>
                <h3>{store.name}</h3>
                <p>{store.bio ?? 'Student-run finds, made for campus life.'}</p>
                <span className="shop-card-item-count">{store.productsCount} {store.productsCount === 1 ? 'item' : 'items'} in the shop</span>
                <Link className="shop-card-link" href={`/${encodeURIComponent(store.slug)}`}><Icon name="shopping-bag" size={13} />Visit shop</Link>
              </div>
              <Link className="shop-card-front" href={`/${encodeURIComponent(store.slug)}`} aria-label={`Open ${store.name}`}>
                <ShopArtwork
                  name={store.name}
                  imageUrl={store.landingCardImageUrl || store.coverImageUrl}
                  logoUrl={store.logoUrl}
                  bannerStyle={store.bannerStyle}
                  accentColor={store.accentColor}
                />
              </Link>
            </article>)}
          </div>
          <p className="deck-hint"><span aria-hidden="true">✳</span> Hover over a shop to peek inside</p>
        </>}

        <div className="catalog-products-page explore-products-catalog">
          {!search && !selectedCategory && trendingProducts.length > 0 && (
            <section className="campus-rail-section" aria-label="Trending on campus">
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
                  <div className="campus-product-rail-item" key={`ex-trend-${product.id}`}>
                    <ProductCard product={product} index={index} />
                  </div>
                ))}
              </div>
            </section>
          )}
          {!search && !selectedCategory && <RecentlyViewedStrip />}
          <div className="market-section-heading market-products-heading"><div><span className="eyebrow">GOOD THINGS, CLOSE BY</span><h2>{search ? 'Matching finds' : 'Fresh from campus'}</h2></div><Link className="text-link text-link-icon" href="/stores" onClick={(event) => transitionPage(event, '/stores')} aria-disabled={Boolean(pendingPage)}><span>All products</span><Icon name="arrow-right" size={15} /></Link></div>
          <CategoryScroller
            categories={categories}
            categoryImages={categoryImages}
            selectedCategory={selectedCategory}
            allLabel="Everything"
            ariaLabel="Browse marketplace categories"
            hrefForCategory={(category) => exploreHref(search, category)}
          />

          <div className="market-filter-bar">
            {campusZones.length > 0 && (
              <select value={hall} onChange={(e) => { setHall(e.target.value); applyExploreFilter(e.target.value, sort); }} aria-label="Filter by campus hall">
                <option value="">All halls</option>
                {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
              </select>
            )}
            <select value={sort} onChange={(e) => { setSort(e.target.value); applyExploreFilter(hall, e.target.value); }} aria-label="Sort results">
              <option value="featured">Featured</option>
              <option value="newest">Newest</option>
              <option value="price_asc">Price: Low to High</option>
              <option value="price_desc">Price: High to Low</option>
            </select>
          </div>

          {products.length > 0 ? <div className="market-product-grid">{products.map((product, index) => <ProductCard product={product} index={index} key={product.id} />)}</div> : (
            <div className="market-empty"><span className="market-empty-icon"><Icon name="search" size={21} /></span><h3>No finds matched this search.</h3><p>Try a different word or browse all shops on campus.</p><Link className="button button-dark" href="/explore"><Icon name="basket" size={15} />Browse everything</Link></div>
          )}
        </div>

        {!isSeller && (
          <div className="market-seller-banner"><div><span className="eyebrow">YOUR IDEA BELONGS HERE</span><h2>Have a shop of your own?</h2><p>Open a Campus Store storefront and let campus find you.</p></div><Link className="button button-dark" href={startSellingHref}><Icon name="store" size={15} />Start selling</Link></div>
        )}
      </section>
      </div>
    </SiteLayout>
  );
}
