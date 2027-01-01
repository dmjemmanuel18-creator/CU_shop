import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import CategoryScroller from '../../Components/CategoryScroller';
import Icon from '../../Components/Icon';
import MobilePromoBanner from '../../Components/MobilePromoBanner';
import ShopArtwork from '../../Components/ShopArtwork';
import SiteLayout from '../../Components/SiteLayout';
import type { SharedProps, StorePreview } from '../../types';

interface ShopsProps {
  shops: StorePreview[];
  pagination?: {
    currentPage: number;
    lastPage: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
  };
  categories: string[];
  campusZones?: string[];
  categoryImages: Record<string, string>;
  search: string;
  selectedCategory: string;
  filters?: {
    hall: string;
    min_rating: string;
    open_now?: boolean;
    business_type: string;
    sort: string;
  };
}

function shopsHref(search: string, category: string): string {
  const params = new URLSearchParams();
  if (search) params.set('q', search);
  if (category) params.set('category', category);
  return `/shops${params.size ? `?${params.toString()}` : ''}`;
}

export default function Shops({ shops, pagination, categories, campusZones = [], categoryImages, search, selectedCategory, filters }: ShopsProps) {
  const { auth } = usePage<SharedProps>().props;
  const isSeller = auth.user?.role === 'vendor';
  const startSellingHref = auth.user ? '/seller-plan' : '/register';
  const [query, setQuery] = useState(search);
  const [hall, setHall] = useState(filters?.hall ?? '');
  const [minRating, setMinRating] = useState(filters?.min_rating ?? '');
  const [openNow, setOpenNow] = useState(Boolean(filters?.open_now));
  const [sort, setSort] = useState(filters?.sort ?? 'featured');

  function applyFilters(overrides: { q?: string; hall?: string; min_rating?: string; open_now?: boolean; sort?: string } = {}) {
    const nextSort = overrides.sort ?? sort;
    const nextOpenNow = overrides.open_now ?? openNow;
    router.get('/shops', {
      q: (overrides.q ?? query) || undefined,
      category: selectedCategory || undefined,
      hall: (overrides.hall ?? hall) || undefined,
      min_rating: (overrides.min_rating ?? minRating) || undefined,
      open_now: nextOpenNow ? 1 : undefined,
      sort: nextSort !== 'featured' ? nextSort : undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    applyFilters();
  }

  return (
    <SiteLayout title="Campus shops" headerVariant="shops">
      <div className="signup-stage-content">
      <section className="market-hero">
        <div className="section-shell market-hero-inner">
          <div><span className="eyebrow">THE PEOPLE BEHIND THE FINDS</span><h1>Meet your<br /><em>campus shops.</em></h1><p>Discover student-run shops and the people building them at Covenant University.</p></div>
          <span className="market-hero-mark" aria-hidden="true"><img className="market-hero-logo" src="/images/campus-store-logo.png" alt="" /><span>✳</span></span>
          <form action="/shops" method="GET" className="market-search" onSubmit={submit}>
            <label className="sr-only" htmlFor="shops-search">Search campus shops</label>
            <span className="market-search-icon"><Icon name="search" size={19} /></span><input id="shops-search" name="q" type="search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search shops, categories, campus finds..." />
            {selectedCategory && <input type="hidden" name="category" value={selectedCategory} />}
            <button type="submit">Search</button>
          </form>
        </div>
      </section>

      <section className="market-page section-shell">
        <MobilePromoBanner />
        <div className="market-section-heading"><div><span className="eyebrow">CAMPUS-BASED SELLERS</span><h2>{search || selectedCategory ? 'Shops for you' : 'Shops around campus'}</h2></div><span className="result-count">{shops.length} {shops.length === 1 ? 'shop' : 'shops'}</span></div>
        <CategoryScroller
          categories={categories}
          categoryImages={categoryImages}
          selectedCategory={selectedCategory}
          allLabel="All shops"
          allIcon="store"
          ariaLabel="Browse shop categories"
          hrefForCategory={(category) => shopsHref(search, category)}
        />

        <div className="market-filter-bar market-filter-bar--between">
          <div className="market-filter-row" role="group" aria-label="Sort shops">
            {[
              { value: 'featured', label: 'Featured shops' },
              { value: 'top_rated', label: 'Top rated' },
              { value: 'newest', label: 'Newest' },
            ].map((option) => (
              <button
                key={option.value}
                type="button"
                className={`filter-chip${sort === option.value ? ' filter-chip-active' : ''}`}
                aria-pressed={sort === option.value}
                onClick={() => { setSort(option.value); applyFilters({ sort: option.value }); }}
              >
                {option.label}
              </button>
            ))}
            <button
              type="button"
              className={`filter-chip${openNow ? ' filter-chip-active' : ''}`}
              aria-pressed={openNow}
              onClick={() => {
                const next = !openNow;
                setOpenNow(next);
                applyFilters({ open_now: next });
              }}
            >
              Open now
            </button>
          </div>
          <div className="market-filter-selects">
            {campusZones.length > 0 && (
              <select value={hall} onChange={(e) => { setHall(e.target.value); applyFilters({ hall: e.target.value }); }} aria-label="Filter shops by hall">
                <option value="">All halls</option>
                {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
              </select>
            )}
            <select value={minRating} onChange={(e) => { setMinRating(e.target.value); applyFilters({ min_rating: e.target.value }); }} aria-label="Minimum rating">
              <option value="">Any rating</option>
              <option value="4">4★ &amp; up</option>
              <option value="3">3★ &amp; up</option>
            </select>
          </div>
        </div>

        {shops.length > 0 ? <>
          <div className="market-store-list">
            {shops.map((shop) => <article className="shop-card-stack market-shop-card" key={shop.id}>
              <div className="shop-card-details">
                <div className="shop-card-meta-row">
                  <span className="shop-card-category">{shop.category}{shop.verified ? ' · Verified' : ''}</span>
                  {shop.hoursStatusLabel && (
                    <span className={`open-now-pill${shop.isOpenNow ? ' is-open' : ' is-closed'}`}>
                      <i aria-hidden="true" />
                      {shop.hoursStatusLabel}
                    </span>
                  )}
                  {shop.billingTier === 'paid' && <span className="pro-vendor-badge">Top Vendor</span>}
                </div>
                <h3>{shop.name}</h3>
                <p>{shop.bio ?? 'Student-run finds, made for campus life.'}</p>
                <span className="shop-card-item-count">{shop.productsCount} {shop.productsCount === 1 ? 'item' : 'items'} in the shop</span>
                <Link className="shop-card-link" href={`/${encodeURIComponent(shop.slug)}`}><Icon name="shopping-bag" size={13} />Visit shop</Link>
              </div>
              <Link className="shop-card-front" href={`/${encodeURIComponent(shop.slug)}`} aria-label={`Open ${shop.name}`}>
                <ShopArtwork
                  name={shop.name}
                  imageUrl={shop.landingCardImageUrl || shop.coverImageUrl}
                  logoUrl={shop.logoUrl}
                  bannerStyle={shop.bannerStyle}
                  accentColor={shop.accentColor}
                />
              </Link>
            </article>)}
          </div>
          <p className="deck-hint"><span aria-hidden="true">✳</span> Hover over a shop to peek inside</p>
        </> : (
          <div className="market-empty"><span className="market-empty-icon"><Icon name="store" size={21} /></span><h3>No shops matched this search.</h3><p>Try another name or browse individual products from the store.</p><Link className="button button-dark" href="/stores"><Icon name="basket" size={15} />Browse products</Link></div>
        )}

        {pagination && pagination.lastPage > 1 && (
          <nav className="account-pagination" aria-label="Shop pages">
            {pagination.links.map((link, index) => link.url ? (
              <Link key={index} href={link.url} className={link.active ? 'is-active' : ''}>{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>
            ) : (
              <span key={index} className="is-disabled">{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</span>
            ))}
          </nav>
        )}

        {!isSeller && (
          <div className="market-seller-banner"><div><span className="eyebrow">YOUR IDEA BELONGS HERE</span><h2>Have a shop of your own?</h2><p>Open a Campus Store storefront and let campus find you.</p></div><Link className="button button-dark" href={startSellingHref}><Icon name="store" size={15} />Start selling</Link></div>
        )}
      </section>
      </div>
    </SiteLayout>
  );
}
