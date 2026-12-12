import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import CategoryScroller from '../../Components/CategoryScroller';
import ProductCard from '../../Components/ProductCard';
import SiteLayout from '../../Components/SiteLayout';
import type { ProductPreview } from '../../types';

interface StoresProps {
  products: ProductPreview[];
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
    min_price: string;
    max_price: string;
    in_stock: boolean;
    business_type: string;
    sort: string;
  };
}

const promos = [
  { category: 'Apparel', icon: 'shirt' as const, eyebrow: 'FIND YOUR CAMPUS FIT', title: 'Style for every day on campus.', copy: 'Explore apparel picked and shared by student sellers.', action: 'Browse apparel', tone: 'apparel' },
  { category: 'Food & Snacks', icon: 'basket' as const, eyebrow: 'CAMPUS BREAK, SORTED', title: 'Make snack time the best part.', copy: 'Find bites and treats from around the Covenant community.', action: 'Browse food & snacks', tone: 'food' },
  { category: 'Tech & Gadgets', icon: 'laptop' as const, eyebrow: 'READY FOR WHAT’S NEXT', title: 'Everyday tech, close by.', copy: 'Discover gadgets and useful gear from campus sellers.', action: 'Browse tech', tone: 'tech' },
  { category: 'Books & Study', icon: 'book' as const, eyebrow: 'BUILT FOR STUDY DAYS', title: 'Find your next study essential.', copy: 'Browse books and study supplies available around campus.', action: 'Browse books & study', tone: 'study' },
  { category: 'Beauty & Care', icon: 'sparkles' as const, eyebrow: 'A LITTLE CAMPUS SELF-CARE', title: 'Make room for a refresh.', copy: 'Explore beauty and care finds shared by student shops.', action: 'Browse beauty & care', tone: 'care' },
];

function storesHref(search: string, category: string): string {
  const params = new URLSearchParams();
  if (search) params.set('q', search);
  if (category) params.set('category', category);
  return `/stores${params.size ? `?${params.toString()}` : ''}`;
}

export default function Stores({ products, pagination, categories, campusZones = [], categoryImages, search, selectedCategory, filters }: StoresProps) {
  const [query, setQuery] = useState(search);
  const [hall, setHall] = useState(filters?.hall ?? '');
  const [minPrice, setMinPrice] = useState(filters?.min_price ?? '');
  const [maxPrice, setMaxPrice] = useState(filters?.max_price ?? '');
  const [inStock, setInStock] = useState(Boolean(filters?.in_stock));
  const [sort, setSort] = useState(filters?.sort ?? 'featured');
  const [slide, setSlide] = useState(1);
  const [transitioning, setTransitioning] = useState(true);
  const [paused, setPaused] = useState(false);

  useEffect(() => {
    if (paused) return;
    const timer = window.setTimeout(() => setSlide((current) => current + 1), 5200);
    return () => window.clearTimeout(timer);
  }, [paused, slide]);

  function applyFilters(overrides: { q?: string; hall?: string; min_price?: string; max_price?: string; in_stock?: boolean; sort?: string } = {}) {
    const nextSort = overrides.sort ?? sort;
    const nextInStock = overrides.in_stock ?? inStock;
    router.get('/stores', {
      q: (overrides.q ?? query) || undefined,
      category: selectedCategory || undefined,
      hall: (overrides.hall ?? hall) || undefined,
      min_price: (overrides.min_price ?? minPrice) || undefined,
      max_price: (overrides.max_price ?? maxPrice) || undefined,
      in_stock: nextInStock ? '1' : undefined,
      sort: nextSort !== 'featured' ? nextSort : undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    applyFilters();
  }

  function finishSlideTransition() {
    if (slide === 0) {
      setTransitioning(false);
      setSlide(promos.length);
      window.setTimeout(() => setTransitioning(true), 40);
    } else if (slide === promos.length + 1) {
      setTransitioning(false);
      setSlide(1);
      window.setTimeout(() => setTransitioning(true), 40);
    }
  }

  const activePromo = (slide - 1 + promos.length) % promos.length;
  const promoTrack = [promos[promos.length - 1], ...promos, promos[0]];

  return (
    <SiteLayout title="Shop products" headerVariant="stores">
      <div className="signup-stage-content">
      <section className="stores-search-section">
        <form action="/stores" method="GET" className="market-search" onSubmit={submit}>
          <label className="sr-only" htmlFor="stores-search">Search products</label>
          <span className="market-search-icon"><Icon name="search" size={19} /></span><input id="stores-search" name="q" type="search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search products, snacks, study gear..." />
          {selectedCategory && <input type="hidden" name="category" value={selectedCategory} />}
          <button type="submit">Search</button>
        </form>
      </section>

      <section className="catalog-promo-section section-shell" aria-label="Featured campus collections">
        <div className="catalog-promo-carousel" onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)} onFocus={() => setPaused(true)} onBlur={(event) => { if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setPaused(false); }}>
          <button className="catalog-promo-arrow catalog-promo-arrow--previous" type="button" aria-label="Previous promotion" onClick={() => setSlide((current) => Math.max(current - 1, 0))}><Icon name="arrow-left" size={18} /></button>
          <div className="catalog-promo-window" role="region" aria-roledescription="carousel" aria-label="Campus product promotions" aria-live="off">
            <div className="catalog-promo-track" style={{ transform: `translateX(-${slide * 100 / promoTrack.length}%)`, transition: transitioning ? undefined : 'none' }} onTransitionEnd={finishSlideTransition}>
              {promoTrack.map((promo, index) => <article className={`catalog-promo-slide catalog-promo-slide--${promo.tone}`} role="group" aria-roledescription="slide" aria-label={`Promotion ${((index - 1 + promos.length) % promos.length) + 1} of ${promos.length}`} aria-hidden={index !== slide} key={`${promo.tone}-${index}`}>
                <div className="catalog-promo-copy">
                  <span className="catalog-promo-eyebrow"><Icon name="sparkles" size={14} />{promo.eyebrow}</span>
                  <h2>{promo.title}</h2>
                  <p>{promo.copy}</p>
                  <Link className="catalog-promo-cta" href={storesHref('', promo.category)} tabIndex={index === slide ? undefined : -1}>{promo.action}<Icon name="arrow-right" size={16} /></Link>
                  <span className="catalog-promo-count">0{(index - 1 + promos.length) % promos.length + 1} <i>/</i> 0{promos.length}</span>
                </div>
                <div className="catalog-promo-art" aria-hidden="true">
                  <span className="catalog-promo-orbit catalog-promo-orbit--one" />
                  <span className="catalog-promo-orbit catalog-promo-orbit--two" />
                  <div className="catalog-promo-icon"><Icon name={promo.icon} size={62} /></div>
                  <span className="catalog-promo-art-label">CAMPUS<br />FINDS</span>
                  <span className="catalog-promo-spark">✳</span>
                </div>
              </article>)}
            </div>
          </div>
          <button className="catalog-promo-arrow catalog-promo-arrow--next" type="button" aria-label="Next promotion" onClick={() => setSlide((current) => Math.min(current + 1, promos.length + 1))}><Icon name="arrow-right" size={18} /></button>
          <div className="catalog-promo-dots" aria-label="Choose a promotion">
            {promos.map((promo, index) => <button className={activePromo === index ? 'is-active' : ''} type="button" aria-label={`Show promotion ${index + 1}: ${promo.category}`} aria-current={activePromo === index ? 'true' : undefined} onClick={() => setSlide(index + 1)} key={promo.category} />)}
          </div>
        </div>
      </section>

      <section className="market-page section-shell catalog-products-page">
        <div className="market-section-heading market-products-heading"><div><span className="eyebrow">THE STORE CATALOG</span><h2>{search ? 'Matching products' : 'Shop individual products'}</h2></div><span className="result-count">{products.length} {products.length === 1 ? 'item' : 'items'}</span></div>
        <CategoryScroller
          categories={categories}
          categoryImages={categoryImages}
          selectedCategory={selectedCategory}
          allLabel="All finds"
          ariaLabel="Browse product categories"
          hrefForCategory={(category) => storesHref(search, category)}
        />

        <form className="market-filter-bar" onSubmit={(e) => { e.preventDefault(); applyFilters(); }}>
          {campusZones.length > 0 && (
            <select value={hall} onChange={(e) => { setHall(e.target.value); applyFilters({ hall: e.target.value }); }} aria-label="Filter by campus hall">
              <option value="">All halls</option>
              {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
            </select>
          )}
          <input type="number" min="0" placeholder="Min ₦" value={minPrice} onChange={(e) => setMinPrice(e.target.value)} aria-label="Minimum price" />
          <input type="number" min="0" placeholder="Max ₦" value={maxPrice} onChange={(e) => setMaxPrice(e.target.value)} aria-label="Maximum price" />
          <label className="market-filter-check">
            <input type="checkbox" checked={inStock} onChange={(e) => { setInStock(e.target.checked); applyFilters({ in_stock: e.target.checked }); }} />
            <span>In stock only</span>
          </label>
          <select value={sort} onChange={(e) => { setSort(e.target.value); applyFilters({ sort: e.target.value }); }} aria-label="Sort products">
            <option value="featured">Featured</option>
            <option value="newest">Newest</option>
            <option value="price_asc">Price: Low to High</option>
            <option value="price_desc">Price: High to Low</option>
          </select>
          <button type="submit" className="button button-outline">Apply</button>
        </form>

        {products.length > 0 ? <div className="market-product-grid">{products.map((product, index) => <ProductCard product={product} index={index} key={product.id} />)}</div> : (
          <div className="market-empty"><span className="market-empty-icon"><Icon name="search" size={21} /></span><h3>No products matched this search.</h3><p>Try a different word or browse the full product catalog.</p><Link className="button button-dark" href="/stores"><Icon name="basket" size={15} />Browse products</Link></div>
        )}

        {pagination && pagination.lastPage > 1 && (
          <nav className="account-pagination" aria-label="Product pages">
            {pagination.links.map((link, index) => link.url ? (
              <Link key={index} href={link.url} className={link.active ? 'is-active' : ''}>{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>
            ) : (
              <span key={index} className="is-disabled">{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</span>
            ))}
          </nav>
        )}

        <div className="market-seller-banner"><div><span className="eyebrow">LOOKING FOR A SHOP?</span><h2>Meet the people behind the products.</h2><p>Browse student-run stores across the Covenant University community.</p></div><Link className="button button-dark" href="/shops"><Icon name="store" size={15} />All shops</Link></div>
      </section>
      </div>
    </SiteLayout>
  );
}
