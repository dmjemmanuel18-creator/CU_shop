import { Link, router, usePage } from '@inertiajs/react';
import type { CSSProperties, FormEvent } from 'react';
import { useEffect, useState } from 'react';
import Icon from '../../Components/Icon';
import ProductArt from '../../Components/ProductArt';
import ProductCard from '../../Components/ProductCard';
import ReviewsSection, { type StorefrontReviewItem } from '../../Components/ReviewsSection';
import SellerContactLinks, { type SocialContactChannel } from '../../Components/SellerContactLinks';
import SocialContactInput, { formatSocialContactNote } from '../../Components/SocialContactInput';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../../lib/phoneInput';
import type { CheckoutContactMethod } from '../../Components/StorefrontCheckout';
import SiteLayout from '../../Components/SiteLayout';
import { checkoutHref, formatNaira, formatPercent } from '../../lib/format';
import { useCampusCart } from '../../lib/cart';
import { recordRecentlyViewed } from '../../lib/recentlyViewed';
import type { ProductPreview, ProductSpecification, ProductVariantPreview, SharedProps } from '../../types';

interface ProductDetailProps {
  store: {
    isStandalone?: boolean;
    sellerProfileSlug?: string | null;
    name: string;
    slug: string;
    logoUrl: string | null;
    storefrontChrome: {
      logoUrl: string | null; shopName: string; shopSlug: string; copyrightText: string;
      links: { id: string; type: string; label: string; url: string }[];
    };
    category: string;
    verified: boolean;
    isOwnStore?: boolean;
    billingTier: 'basic' | 'paid' | 'free';
    accentColor: string;
    backgroundColor: string;
    surfaceColor: string;
    textColor: string;
    mutedTextColor: string;
    borderColor: string;
    onlineCheckoutEnabled: boolean;
    onlineCheckoutAvailable: boolean;
    onlineCheckoutMessage: string | null;
    paystackCommissionPercentage: number;
    offersPickup: boolean;
    offersDelivery: boolean;
    pickupLocation: string | null;
    deliveryZones: { name: string; fee: number }[];
    contacts: CheckoutContactMethod[];
  };
  product: {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    specifications?: ProductSpecification[];
    usefulInfo?: string | null;
    subcategory: string | null;
    promoTag: string | null;
    price: number;
    stock: number;
    imageUrl: string | null;
    galleryUrls?: string[];
    isService?: boolean;
    serviceDurationMinutes?: number | null;
    requiresBookingSlot?: boolean;
    isPreorder?: boolean;
    preorderDate?: string | null;
    variants?: ProductVariantPreview[];
  };
  reviews?: StorefrontReviewItem[];
  ratingSummary?: { average: number; count: number };
  canReviewProduct?: boolean;
  hasReviewedProduct?: boolean;
  moreLikeThis: ProductPreview[];
}

export default function ProductDetail({
  store,
  product,
  reviews = [],
  ratingSummary,
  canReviewProduct = false,
  hasReviewedProduct = false,
  moreLikeThis,
}: ProductDetailProps) {
  const { auth, favorites } = usePage<SharedProps>().props;
  const variants = product.variants ?? [];
  const gallery = (product.galleryUrls?.length ? product.galleryUrls : (product.imageUrl ? [product.imageUrl] : []));
  const [activeImage, setActiveImage] = useState<string | null>(gallery[0] ?? product.imageUrl);
  const [selectedVariantId, setSelectedVariantId] = useState<number | null>(variants[0]?.id ?? null);
  const selectedVariant = variants.find((v) => v.id === selectedVariantId) ?? null;
  const [quantity, setQuantity] = useState(1);
  const [reportOpen, setReportOpen] = useState(false);
  const [reportReason, setReportReason] = useState('');
  const [reportDetails, setReportDetails] = useState('');
  const contactDefaults = auth.user?.contactDefaults;
  const defaultSpot = [contactDefaults?.billingHostel, contactDefaults?.billingRoom].filter(Boolean).join(' · ');
  const [bookingName, setBookingName] = useState(auth.user?.name ?? '');
  const [bookingPhone, setBookingPhone] = useState(contactDefaults?.phone ?? '');
  const [bookingSocialChannel, setBookingSocialChannel] = useState<SocialContactChannel>(contactDefaults?.preferredChannel ?? 'whatsapp');
  const [bookingSocialHandle, setBookingSocialHandle] = useState(contactDefaults?.preferredHandle ?? '');
  const [bookingDate, setBookingDate] = useState('');
  const [bookingSlot, setBookingSlot] = useState('10:00 AM');
  const [bookingLocation, setBookingLocation] = useState(defaultSpot);
  const [bookingNotes, setBookingNotes] = useState('');
  const [bookingDone, setBookingDone] = useState('');
  const [stockAlertEmail, setStockAlertEmail] = useState(auth.user?.email ?? '');
  const [stockAlertSending, setStockAlertSending] = useState(false);
  const [stockAlertDone, setStockAlertDone] = useState('');
  const [stockAlertError, setStockAlertError] = useState('');
  const { items: savedCart, addItem } = useCampusCart();

  useEffect(() => {
    if (store.isOwnStore) return;
    recordRecentlyViewed({
      id: product.id,
      name: product.name,
      slug: product.slug,
      description: product.description,
      promoTag: product.promoTag,
      price: product.price,
      stock: product.stock,
      imageUrl: product.imageUrl,
      isService: product.isService,
      isPreorder: product.isPreorder,
      preorderDate: product.preorderDate,
      store: {
        name: store.name,
        slug: store.slug,
        sellerProfileSlug: store.sellerProfileSlug ?? null,
        category: store.category,
        verified: store.verified,
        billingTier: store.billingTier,
        isStandalone: Boolean(store.isStandalone),
      },
    });
  }, [product.id]);

  function submitStockAlert(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setStockAlertError('');
    setStockAlertDone('');
    setStockAlertSending(true);
    router.post(
      '/stock-alerts',
      {
        product_id: product.id,
        product_variant_id: selectedVariant?.id ?? undefined,
        email: stockAlertEmail.trim() || undefined,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setStockAlertDone(`We'll email ${stockAlertEmail.trim() || auth.user?.email || 'you'} as soon as this item is restocked.`);
        },
        onError: (errors) => {
          const msg = errors.email || errors.product_id || 'Could not save your alert. Please check your email and try again.';
          setStockAlertError(Array.isArray(msg) ? msg[0] : String(msg));
        },
        onFinish: () => setStockAlertSending(false),
      },
    );
  }
  const storefrontStyle = {
    '--shopfront-accent': store.accentColor,
    '--shopfront-background': store.backgroundColor,
    '--shopfront-surface': store.surfaceColor,
    '--shopfront-text': store.textColor,
    '--shopfront-muted': store.mutedTextColor,
    '--shopfront-border': store.borderColor,
  } as CSSProperties;
  const storeCart = savedCart.filter((item) => item.store.slug === store.slug);
  const cartQuantity = storeCart.find((item) => item.id === product.id && (item.variantId ?? null) === (selectedVariant?.id ?? null))?.quantity ?? 0;
  const activeStock = selectedVariant ? selectedVariant.stock : product.stock;
  const activePrice = selectedVariant && selectedVariant.price !== null ? selectedVariant.price : product.price;
  const inStock = activeStock > 0;
  const buyerCommissionPercentage = store.paystackCommissionPercentage / 2;
  const isFavorited = (favorites?.products ?? []).includes(product.id);

  function addToCart() {
    addItem(
      {
        ...product,
        store: { name: store.name, slug: store.slug, category: store.category, verified: store.verified, billingTier: store.billingTier, isStandalone: store.isStandalone },
      },
      quantity,
      selectedVariant ? { id: selectedVariant.id, name: selectedVariant.name, price: selectedVariant.price, stock: selectedVariant.stock } : null,
    );
    setQuantity(1);
  }

  function submitReport(event: FormEvent) {
    event.preventDefault();
    router.post('/reports', {
      reportable_type: 'product',
      reportable_id: product.id,
      reason: reportReason,
      details: reportDetails || undefined,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        setReportOpen(false);
        setReportReason('');
        setReportDetails('');
      },
    });
  }

  function submitBooking(event: FormEvent) {
    event.preventDefault();
    const bookingUrl = store.isStandalone
      ? `/items/${encodeURIComponent(product.slug)}/bookings`
      : `/${encodeURIComponent(store.slug)}/products/${product.id}/bookings`;
    const socialNote = formatSocialContactNote(bookingSocialChannel, bookingSocialHandle);
    const combinedNotes = [bookingNotes.trim(), socialNote].filter(Boolean).join('\n');
    router.post(bookingUrl, {
      buyer_name: bookingName,
      buyer_phone: bookingPhone,
      scheduled_date: bookingDate,
      time_slot: bookingSlot,
      location_note: bookingLocation || undefined,
      custom_requirements: combinedNotes || undefined,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        setBookingDone(`Booking requested for ${bookingDate} (${bookingSlot}).`);
        setBookingNotes('');
      },
    });
  }

  return (
    <SiteLayout title={`${product.name} · ${store.name}`} headerVariant="storefront" themeStyle={storefrontStyle} storefrontChrome={store.storefrontChrome}>
      <div className="shopfront-page shopfront-product-page" style={storefrontStyle}>
        <main className="shopfront-product-detail section-shell">
          <nav className="shopfront-product-breadcrumb" aria-label="Breadcrumb">
            <Link href={store.isStandalone ? '/stores' : `/${encodeURIComponent(store.slug)}`}>{store.isStandalone ? 'Campus Marketplace' : store.name}</Link>
            <Icon name="arrow-right" size={14} />
            <span>{product.name}</span>
          </nav>

          <div className="shopfront-product-detail-grid">
            <div className="shopfront-product-detail-image">
              <ProductArt variant={product.id} imageUrl={activeImage} label={product.name} />
              {gallery.length > 1 && (
                <div className="shopfront-gallery-thumbs" role="list" aria-label="Product gallery">
                  {gallery.map((url, idx) => (
                    <button
                      key={`${url}-${idx}`}
                      type="button"
                      className={`shopfront-gallery-thumb${activeImage === url ? ' is-active' : ''}`}
                      onClick={() => setActiveImage(url)}
                    >
                      <img src={url} alt={`${product.name} view ${idx + 1}`} />
                    </button>
                  ))}
                </div>
              )}
              <span className={`shopfront-product-detail-stock${inStock ? ' is-available' : ''}`}><i />{inStock ? `${activeStock} available` : 'Currently unavailable'}</span>
            </div>

            <section className="shopfront-product-detail-copy" aria-labelledby="product-detail-title">
              <span className="shopfront-section-kicker">{product.subcategory || store.category}</span>
              {product.isPreorder && (
                <span className="promo-tag">
                  Pre-order{product.preorderDate ? ` · Available ${new Date(`${product.preorderDate}T00:00:00`).toLocaleDateString('en-NG', { day: 'numeric', month: 'short', year: 'numeric' })}` : ''}
                </span>
              )}
              {product.promoTag && <span className="promo-tag">{product.promoTag}</span>}
              <h1 id="product-detail-title">{product.name}</h1>
              <p className="shopfront-product-detail-price">{formatNaira(activePrice)}</p>
              <p className="shopfront-product-detail-description">{product.description || `Available from ${store.name}, a campus shop on Covenant University campus.`}</p>

              {variants.length > 0 && (
                <div className="shopfront-variant-picker" role="group" aria-label="Choose an option">
                  <span className="shopfront-variant-label">Options</span>
                  <div className="shopfront-variant-options">
                    {variants.map((variant) => (
                      <button
                        key={variant.id}
                        type="button"
                        className={`shopfront-variant-chip${selectedVariant?.id === variant.id ? ' is-selected' : ''}`}
                        onClick={() => { setSelectedVariantId(variant.id); setQuantity(1); }}
                      >
                        <b>{variant.name}</b>
                        <small>{variant.stock > 0 ? `${variant.stock} left` : 'Out'}</small>
                      </button>
                    ))}
                  </div>
                </div>
              )}

              {store.isStandalone ? (
                store.sellerProfileSlug ? (
                  <Link className="shopfront-product-seller" href={`/sellers/${encodeURIComponent(store.sellerProfileSlug)}`}>
                    <span className="shopfront-product-seller-icon"><Icon name="user" size={17} /></span>
                    <span><small>Sold by</small><b>{store.name}{store.verified && <span className="shopfront-product-verified"> · Verified</span>}</b></span>
                    <Icon name="arrow-right" size={16} />
                  </Link>
                ) : (
                  <div className="shopfront-product-seller">
                    <span className="shopfront-product-seller-icon"><Icon name="user" size={17} /></span>
                    <span><small>Sold by</small><b>{store.name}{store.verified && <span className="shopfront-product-verified"> · Verified</span>}</b></span>
                  </div>
                )
              ) : (
                <Link className="shopfront-product-seller" href={`/${encodeURIComponent(store.slug)}`}>
                  <span className="shopfront-product-seller-icon"><Icon name="store" size={17} /></span>
                  <span><small>Sold by</small><b>{store.name}{store.verified && <span className="shopfront-product-verified"> · Verified</span>}{store.billingTier === 'paid' && <span className="pro-vendor-badge">Top Vendor</span>}</b></span>
                  <Icon name="arrow-right" size={16} />
                </Link>
              )}

              {store.isOwnStore ? (
                <div className="own-listing-notice" role="status">
                  <Icon name="shield-check" size={17} />
                  <span>
                    <strong>This is your own listing</strong>
                    <small>You can preview how buyers see it here, but you cannot purchase or book from your own {store.isStandalone ? 'account' : 'shop'}.</small>
                  </span>
                </div>
              ) : (
                <>
                  {inStock && <div className="shopfront-product-detail-purchase">
                    <div className="shopfront-product-detail-quantity" aria-label="Choose quantity">
                      <button type="button" onClick={() => setQuantity((current) => Math.max(1, current - 1))} aria-label="Decrease quantity">−</button>
                      <span aria-live="polite">{quantity}</span>
                      <button type="button" onClick={() => setQuantity((current) => Math.min(Math.max(1, activeStock - cartQuantity), current + 1))} disabled={quantity >= activeStock - cartQuantity} aria-label="Increase quantity">+</button>
                    </div>
                    <button type="button" className="button button-dark shopfront-product-detail-add" onClick={addToCart} disabled={quantity > activeStock - cartQuantity}>
                      <Icon name="shopping-bag" size={17} />Add to cart
                    </button>
                    {auth.user && (
                      <button
                        type="button"
                        className={`button button-outline shopfront-fav-button${isFavorited ? ' is-saved' : ''}`}
                        onClick={() => router.post(`/favorites/products/${product.id}`, {}, { preserveScroll: true })}
                      >
                        {isFavorited ? 'Saved' : 'Save'}
                      </button>
                    )}
                  </div>}

                  {!inStock && (
                    <>
                      <p className="shopfront-product-out-of-stock">This item is out of stock. Leave your email below or contact the {store.isStandalone ? 'seller' : 'shop'} to know when it returns.</p>
                      <form className="stock-alert-box" onSubmit={submitStockAlert} aria-label="Back-in-stock alert">
                        <div className="stock-alert-head">
                          <Icon name="bell" size={16} />
                          <div>
                            <strong>Notify me when back in stock</strong>
                            <small>Get a one-time alert as soon as the seller restocks{selectedVariant ? ` (${selectedVariant.name})` : ''}.</small>
                          </div>
                        </div>
                        {stockAlertDone ? (
                          <p className="stock-alert-success" role="status"><Icon name="check" size={14} /> {stockAlertDone}</p>
                        ) : (
                          <div className="stock-alert-row">
                            <input
                              type="email"
                              value={stockAlertEmail}
                              onChange={(e) => setStockAlertEmail(e.target.value)}
                              placeholder="Enter your email address"
                              required={!auth.user?.email}
                              aria-label="Email for restock notification"
                            />
                            <button type="submit" className="button button-dark" disabled={stockAlertSending}>
                              {stockAlertSending ? 'Saving…' : 'Notify me'}
                            </button>
                          </div>
                        )}
                        {stockAlertError && <small className="account-field-error" role="alert">{stockAlertError}</small>}
                      </form>
                    </>
                  )}

                  {cartQuantity > 0 && <div className="shopfront-product-detail-cart">
                    <span><Icon name="check" size={16} />{cartQuantity} {cartQuantity === 1 ? 'item' : 'items'} in your cart</span>
                    <Link href={checkoutHref(store.slug, Boolean(store.isStandalone), product.slug)}>Continue to checkout<Icon name="arrow-right" size={15} /></Link>
                  </div>}
                </>
              )}

              <div className="shopfront-product-detail-notes">
                <div><Icon name="map-pin" size={16} /><span>{store.offersPickup ? `Pickup at ${store.pickupLocation || 'a campus location'}` : 'Pickup details arranged with seller'}</span></div>
                {store.offersDelivery && <div><Icon name="truck" size={16} /><span>Campus delivery available</span></div>}
                <div><Icon name="lock" size={16} /><span>{store.onlineCheckoutAvailable && buyerCommissionPercentage > 0 ? `Pay online (+${formatPercent(buyerCommissionPercentage)}% buyer VAT) or confirm directly with the ${store.isStandalone ? 'seller' : 'shop'}` : `Pay online or confirm directly with the ${store.isStandalone ? 'seller' : 'shop'}`}</span></div>
              </div>

              {!store.isOwnStore && store.contacts.some((c) => Boolean(c.url)) && (
                <div className="seller-contact-card-box">
                  <SellerContactLinks
                    heading={`Contact ${store.isStandalone ? 'seller' : 'shop'}`}
                    compact
                    contacts={store.contacts
                      .filter((c) => Boolean(c.url))
                      .map((c) => ({ key: c.key, label: c.label, url: c.url as string }))}
                  />
                </div>
              )}

              {(product.specifications?.length ?? 0) > 0 && (
                <section className="shopfront-specs-card" aria-label="Item specifications">
                  <h3>Item specifications</h3>
                  <dl className="shopfront-spec-grid">
                    {product.specifications!.map((spec, idx) => (
                      <div key={`${spec.label}-${idx}`}>
                        <dt>{spec.label}</dt>
                        <dd>{spec.value}</dd>
                      </div>
                    ))}
                  </dl>
                </section>
              )}

              {product.usefulInfo && (
                <section className="shopfront-useful-info" aria-label="Useful product information">
                  <h3>Useful info</h3>
                  <p>{product.usefulInfo}</p>
                </section>
              )}

              {product.isService && !store.isOwnStore && (
                <form className="shopfront-booking-card" onSubmit={submitBooking}>
                  <h3>Book a time slot{product.serviceDurationMinutes ? ` (${product.serviceDurationMinutes} mins)` : ''}</h3>
                  <div className="shopfront-booking-grid">
                    <input value={bookingName} onChange={(e) => setBookingName(e.target.value)} placeholder="Your name" required />
                    <input name="buyer_phone" {...PHONE_INPUT_PROPS} value={bookingPhone} onChange={(e) => setBookingPhone(sanitizePhoneInput(e.target.value))} placeholder="Phone number" maxLength={24} required />
                    <input type="date" value={bookingDate} onChange={(e) => setBookingDate(e.target.value)} required />
                    <select value={bookingSlot} onChange={(e) => setBookingSlot(e.target.value)}>
                      <option value="09:00 AM">09:00 AM</option>
                      <option value="10:00 AM">10:00 AM</option>
                      <option value="12:00 PM">12:00 PM</option>
                      <option value="02:00 PM">02:00 PM</option>
                      <option value="04:00 PM">04:00 PM</option>
                    </select>
                  </div>
                  <input value={bookingLocation} onChange={(e) => setBookingLocation(e.target.value)} placeholder="Hostel / preferred campus spot (optional)" />
                  <SocialContactInput
                    idPrefix="booking-social"
                    label="Preferred social contact"
                    channel={bookingSocialChannel}
                    value={bookingSocialHandle}
                    onChannelChange={setBookingSocialChannel}
                    onValueChange={setBookingSocialHandle}
                  />
                  <textarea rows={2} value={bookingNotes} onChange={(e) => setBookingNotes(e.target.value)} placeholder="Custom notes or service requirements (optional)" />
                  {bookingDone && <small style={{ color: '#047857' }}>{bookingDone}</small>}
                  <button type="submit" className="button button-outline">Request booking slot</button>
                </form>
              )}

              <div className="shopfront-report-bar">
                <button
                  type="button"
                  className={`shopfront-report-trigger${reportOpen ? ' is-open' : ''}`}
                  aria-expanded={reportOpen}
                  onClick={() => setReportOpen((v) => !v)}
                >
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                    <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z" />
                    <line x1="4" y1="22" x2="4" y2="15" />
                  </svg>
                  <span>{reportOpen ? 'Close report' : 'Report this listing'}</span>
                </button>
                {reportOpen && (
                  <form className="shopfront-report-form" onSubmit={submitReport}>
                    <div className="shopfront-report-form-head">
                      <b>Report {product.name}</b>
                      <small>Reports are reviewed privately by Campus Store moderation.</small>
                    </div>
                    <input value={reportReason} onChange={(e) => setReportReason(e.target.value)} placeholder="Reason (e.g. Prohibited item / misleading)" required />
                    <textarea rows={2} value={reportDetails} onChange={(e) => setReportDetails(e.target.value)} placeholder="Additional details (optional)" />
                    <div className="shopfront-report-form-actions">
                      <button type="submit" className="button button-dark">Submit report</button>
                      <button type="button" className="button button-outline" onClick={() => setReportOpen(false)}>Cancel</button>
                    </div>
                  </form>
                )}
              </div>
            </section>
          </div>

          <section className="shopfront-reviews-section" aria-label="Product reviews">
            <h2>Product reviews {reviews.length > 0 ? `(${reviews.length})` : ''}</h2>
            <ReviewsSection
              actionUrl={store.isStandalone ? `/items/${encodeURIComponent(product.slug)}/reviews` : `/${encodeURIComponent(store.slug)}/products/${encodeURIComponent(product.slug)}/reviews`}
              loginRedirectUrl={store.isStandalone ? `/items/${encodeURIComponent(product.slug)}` : `/${encodeURIComponent(store.slug)}/products/${encodeURIComponent(product.slug)}`}
              targetLabel="product"
              reviews={reviews}
              ratingSummary={ratingSummary}
              canReview={canReviewProduct}
              hasReviewed={hasReviewedProduct}
              isAuthenticated={Boolean(auth.user)}
            />
          </section>

          {moreLikeThis.length > 0 && <section className="shopfront-more-like-this catalog-products-page" aria-labelledby="more-like-this-title">
            <div className="market-section-heading"><div><span className="eyebrow">KEEP EXPLORING</span><h2 id="more-like-this-title">More like this</h2></div></div>
            <div className="market-product-grid">{moreLikeThis.map((relatedProduct, index) => <ProductCard product={relatedProduct} index={index} key={relatedProduct.id} />)}</div>
          </section>}
        </main>
      </div>
    </SiteLayout>
  );
}
