import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import MobilePromoBanner from '../../Components/MobilePromoBanner';
import CategoryScroller from '../../Components/CategoryScroller';
import ProductCard from '../../Components/ProductCard';
import SiteLayout from '../../Components/SiteLayout';
import { formatDate, formatNaira, productHref } from '../../lib/format';
import type { ProductPreview } from '../../types';

interface CarouselProduct extends ProductPreview {
  category: string;
  hasDiscount: boolean;
  discountPercent: number;
  savingsAmount: number;
}

interface StoresProps {
  products: ProductPreview[];
  carouselProducts?: CarouselProduct[];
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

type CategoryVisualMeta = {
  tone: 'apparel' | 'food' | 'tech' | 'study' | 'care' | 'hostel' | 'services' | 'default';
  icon: 'shirt' | 'basket' | 'laptop' | 'book' | 'sparkles' | 'home' | 'clock' | 'bag';
  promoHeadline: string;
  featuredLabel: string;
};

const CATEGORY_VISUALS: Record<string, CategoryVisualMeta> = {
  'Apparel': { tone: 'apparel', icon: 'shirt', promoHeadline: 'APPAREL STYLE DROP', featuredLabel: 'FEATURED IN APPAREL' },
  'Food & Snacks': { tone: 'food', icon: 'basket', promoHeadline: 'HOT CAMPUS BITE DEAL', featuredLabel: 'FEATURED IN FOOD & SNACKS' },
  'Tech & Gadgets': { tone: 'tech', icon: 'laptop', promoHeadline: 'TECH FLASH DROP', featuredLabel: 'FEATURED IN TECH & GADGETS' },
  'Books & Study': { tone: 'study', icon: 'book', promoHeadline: 'STUDY SAVER DEAL', featuredLabel: 'FEATURED IN BOOKS & STUDY' },
  'Beauty & Care': { tone: 'care', icon: 'sparkles', promoHeadline: 'GLOW-UP PROMO', featuredLabel: 'FEATURED IN BEAUTY & CARE' },
  'Hostel & Essentials': { tone: 'hostel', icon: 'home', promoHeadline: 'DORM ESSENTIAL STEAL', featuredLabel: 'FEATURED IN HOSTEL & ESSENTIALS' },
  'Campus Services': { tone: 'services', icon: 'clock', promoHeadline: 'CAMPUS SERVICE SPECIAL', featuredLabel: 'FEATURED IN CAMPUS SERVICES' },
};

function categoryVisualFor(category: string): CategoryVisualMeta {
  return CATEGORY_VISUALS[category] ?? {
    tone: 'default',
    icon: 'bag',
    promoHeadline: 'CAMPUS PROMO DEAL',
    featuredLabel: 'FEATURED CAMPUS FIND',
  };
}

function storesHref(search: string, category: string): string {
  const params = new URLSearchParams();
  if (search) params.set('q', search);
  if (category) params.set('category', category);
  return `/stores${params.size ? `?${params.toString()}` : ''}`;
}

export default function Stores({
  products,
  carouselProducts = [],
  pagination,
  categories,
  campusZones = [],
  categoryImages,
  search,
  selectedCategory,
  filters,
}: StoresProps) {
  const slides = carouselProducts.slice(0, 5);
  const slideCount = slides.length;
  const hasMultipleSlides = slideCount > 1;

  const [query, setQuery] = useState(search);
  const [hall, setHall] = useState(filters?.hall ?? '');
  const [minPrice, setMinPrice] = useState(filters?.min_price ?? '');
  const [maxPrice, setMaxPrice] = useState(filters?.max_price ?? '');
  const [inStock, setInStock] = useState(Boolean(filters?.in_stock));
  const [sort, setSort] = useState(filters?.sort ?? 'featured');
  const [slide, setSlide] = useState(hasMultipleSlides ? 1 : 0);
  const [transitioning, setTransitioning] = useState(true);
  const [paused, setPaused] = useState(false);

  useEffect(() => {
    setTransitioning(false);
    setSlide(slideCount > 1 ? 1 : 0);
    const timer = window.setTimeout(() => setTransitioning(true), 40);
    return () => window.clearTimeout(timer);
  }, [slideCount, selectedCategory]);

  useEffect(() => {
    if (paused || !hasMultipleSlides) return;
    const timer = window.setTimeout(() => setSlide((current) => current + 1), 5200);
    return () => window.clearTimeout(timer);
  }, [paused, slide, hasMultipleSlides]);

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
    if (!hasMultipleSlides) return;
    if (slide === 0) {
      setTransitioning(false);
      setSlide(slideCount);
      window.setTimeout(() => setTransitioning(true), 40);
    } else if (slide === slideCount + 1) {
      setTransitioning(false);
      setSlide(1);
      window.setTimeout(() => setTransitioning(true), 40);
    }
  }

  const activeSlideIndex = hasMultipleSlides
    ? (slide - 1 + slideCount) % slideCount
    : 0;
  const slideTrack = hasMultipleSlides
    ? [slides[slideCount - 1], ...slides, slides[0]]
    : slides;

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

      <div className="section-shell">
        <MobilePromoBanner />
      </div>

      {slideCount > 0 && (
        <section className="catalog-promo-section section-shell" aria-label="Featured campus products">
          <div
            className="catalog-promo-carousel"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            onFocus={() => setPaused(true)}
            onBlur={(event) => {
              if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setPaused(false);
            }}
          >
            {hasMultipleSlides && (
              <button
                className="catalog-promo-arrow catalog-promo-arrow--previous"
                type="button"
                aria-label="Previous product highlight"
                onClick={() => setSlide((current) => Math.max(current - 1, 0))}
              >
                <Icon name="arrow-left" size={18} />
              </button>
            )}
            <div className="catalog-promo-window" role="region" aria-roledescription="carousel" aria-label="Featured campus products" aria-live="off">
              <div
                className="catalog-promo-track"
                style={{
                  width: `${slideTrack.length * 100}%`,
                  transform: `translateX(-${slide * (100 / slideTrack.length)}%)`,
                  transition: transitioning ? undefined : 'none',
                }}
                onTransitionEnd={finishSlideTransition}
              >
                {slideTrack.map((item, index) => {
                  const visual = categoryVisualFor(item.category);
                  const realIndex = hasMultipleSlides
                    ? (index - 1 + slideCount) % slideCount
                    : index;
                  const isCurrentSlide = index === slide;
                  const isPromoSlide = item.hasDiscount || Boolean(item.promoTag);
                  const href = productHref(item.store.slug, item.slug, Boolean(item.store.isStandalone));
                  const summary = item.description?.trim()
                    ? (item.description.trim().length > 125
                      ? `${item.description.trim().slice(0, 122)}...`
                      : item.description.trim())
                    : `Available now from ${item.store.name} on Campus Store.`;

                  return (
                    <article
                      className={`catalog-promo-slide catalog-promo-slide--${visual.tone}${isPromoSlide ? ' catalog-promo-slide--discounted' : ''}`}
                      style={{ flex: `0 0 ${100 / slideTrack.length}%` }}
                      role="group"
                      aria-roledescription="slide"
                      aria-label={`Product ${realIndex + 1} of ${slideCount}: ${item.name}`}
                      aria-hidden={!isCurrentSlide}
                      key={`${item.id}-${index}`}
                    >
                      <div className="catalog-promo-copy">
                        <div className="catalog-promo-badges">
                          <span className="catalog-promo-eyebrow">
                            <Icon name={visual.icon} size={14} />
                            {isPromoSlide ? visual.promoHeadline : visual.featuredLabel}
                          </span>
                          {item.hasDiscount && (
                            <span className="catalog-promo-discount-pill">
                              <Icon name="sparkles" size={12} />
                              {item.discountPercent}% OFF
                            </span>
                          )}
                          {item.promoTag && (
                            <span className="catalog-promo-tag-pill">{item.promoTag}</span>
                          )}
                        </div>

                        <h2>{item.name}</h2>
                        <p>{summary}</p>

                        <div className="catalog-promo-price-row">
                          <strong className="catalog-promo-price">{formatNaira(item.price)}</strong>
                          {item.hasDiscount && item.originalPrice && (
                            <span className="catalog-promo-price-old">{formatNaira(item.originalPrice)}</span>
                          )}
                          {item.hasDiscount && item.savingsAmount > 0 && (
                            <span className="catalog-promo-save-pill">Save {formatNaira(item.savingsAmount)}</span>
                          )}
                          <span className="catalog-promo-shop-meta">
                            By {item.store.name}
                            {item.promoEndsAt ? ` · Ends ${formatDate(item.promoEndsAt)}` : ''}
                          </span>
                        </div>

                        <Link className="catalog-promo-cta" href={href} tabIndex={isCurrentSlide ? undefined : -1}>
                          {isPromoSlide ? 'Shop promo deal' : 'View product'}
                          <Icon name="arrow-right" size={16} />
                        </Link>

                        {hasMultipleSlides && (
                          <span className="catalog-promo-count">0{realIndex + 1} <i>/</i> 0{slideCount}</span>
                        )}
                      </div>

                      <div className="catalog-promo-art" aria-hidden="true">
                        <span className="catalog-promo-orbit catalog-promo-orbit--one" />
                        <span className="catalog-promo-orbit catalog-promo-orbit--two" />
                        <div className={`catalog-promo-product-frame${isPromoSlide ? ' is-promo' : ''}`}>
                          <img
                            src={item.imageUrl || '/images/product-placeholder.svg'}
                            alt=""
                            onError={(event) => {
                              event.currentTarget.onerror = null;
                              event.currentTarget.src = '/images/product-placeholder.svg';
                            }}
                          />
                          {item.hasDiscount && (
                            <span className="catalog-promo-seal">-{item.discountPercent}%</span>
                          )}
                          <span className="catalog-promo-cat-chip">
                            <Icon name={visual.icon} size={13} />
                            {item.category}
                          </span>
                        </div>
                        <span className="catalog-promo-spark">✳</span>
                      </div>
                    </article>
                  );
                })}
              </div>
            </div>
            {hasMultipleSlides && (
              <button
                className="catalog-promo-arrow catalog-promo-arrow--next"
                type="button"
                aria-label="Next product highlight"
                onClick={() => setSlide((current) => Math.min(current + 1, slideCount + 1))}
              >
                <Icon name="arrow-right" size={18} />
              </button>
            )}
            {hasMultipleSlides && (
              <div className="catalog-promo-dots" aria-label="Choose a featured product">
                {slides.map((item, index) => (
                  <button
                    className={activeSlideIndex === index ? 'is-active' : ''}
                    type="button"
                    aria-label={`Show product ${index + 1}: ${item.name}`}
                    aria-current={activeSlideIndex === index ? 'true' : undefined}
                    onClick={() => setSlide(index + 1)}
                    key={item.id}
                  />
                ))}
              </div>
            )}
          </div>
        </section>
      )}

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
