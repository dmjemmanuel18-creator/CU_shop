import { Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { useState } from 'react';
import Icon from '../../Components/Icon';
import StorefrontCheckout from '../../Components/StorefrontCheckout';
import type { CheckoutCartItem, CheckoutContactMethod } from '../../Components/StorefrontCheckout';
import SiteLayout, { Brand } from '../../Components/SiteLayout';
import { formatNaira, productHref } from '../../lib/format';
import { useCampusCart } from '../../lib/cart';
import { searchMatches } from '../../lib/search';
import type { ProductPreview, StorePreview } from '../../types';

interface StorefrontProps {
  socialMeta: {
    title: string;
    description: string;
    imageUrl: string;
    url: string;
  };
  store: StorePreview & {
    whatsappNumber: string | null;
    tagline: string | null;
    businessType: string;
    subcategories: string[];
    accentColor: string;
    bannerStyle: string;
    layoutStyle: string;
    announcementBanner: string | null;
    instagramHandle: string | null;
    telegramHandle: string | null;
    snapchatHandle: string | null;
    campusZone: string | null;
    pickupLocation: string | null;
    deliveryZones: { name: string; fee: number }[];
    offersPickup: boolean;
    offersDelivery: boolean;
    prepOrDeliveryTime: string | null;
    operatingHours: Record<string, { open: boolean; start: string; end: string }>;
    acceptsWhatsappOrders: boolean;
    onlineCheckoutEnabled: boolean;
    onlineCheckoutAvailable: boolean;
    onlineCheckoutMessage: string | null;
    returnPolicy: string | null;
    orderInstructions: string | null;
  };
  products: Omit<ProductPreview, 'store'>[];
}

type ContactMethod = {
  key: CheckoutContactMethod['key'];
  label: 'WhatsApp' | 'Telegram' | 'Snapchat' | 'Instagram';
  href: string;
  inquiryHref: string;
};

const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function whatsappHref(number: string, message: string) {
  const digits = number.replace(/\D/g, '');
  return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
}

function currentCampusDay() {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Africa/Lagos',
    weekday: 'long',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(new Date());
  return Object.fromEntries(parts.map(({ type, value }) => [type, value]));
}

function currentOpeningStatus(hours: StorefrontProps['store']['operatingHours']): 'Open now' | 'Closed now' | null {
  if (!Object.keys(hours).length) return null;

  const values = currentCampusDay();
  const today = hours[values.weekday];
  if (!today?.open || !today.start || !today.end) return 'Closed now';

  const now = Number(values.hour) * 60 + Number(values.minute);
  const start = Number(today.start.slice(0, 2)) * 60 + Number(today.start.slice(3, 5));
  const end = Number(today.end.slice(0, 2)) * 60 + Number(today.end.slice(3, 5));
  const isOpen = end >= start ? now >= start && now < end : now >= start || now < end;

  return isOpen ? 'Open now' : 'Closed now';
}

function formatTime(time: string) {
  const [hourText, minute] = time.split(':');
  const hour = Number(hourText);
  const suffix = hour >= 12 ? 'pm' : 'am';
  const hour12 = hour % 12 || 12;
  return `${hour12}:${minute} ${suffix}`;
}

export default function Show({ store, products, socialMeta }: StorefrontProps) {
  const [search, setSearch] = useState('');
  const [selectedSubcategory, setSelectedSubcategory] = useState('');
  const [checkoutOpen, setCheckoutOpen] = useState(false);
  const { items: savedCart, addItem, setQuantity, clearStore } = useCampusCart();
  const storefrontStyle = { '--shopfront-accent': store.accentColor } as CSSProperties;
  const coverImageUrl = store.coverImageUrl || '/images/shop-placeholder.svg';
  const dayValues = currentCampusDay();
  const today = dayValues.weekday;
  const openingStatus = currentOpeningStatus(store.operatingHours);
  const cleanHandle = (handle: string) => handle.trim().replace(/^@/, '');
  const contactMethods: ContactMethod[] = [];

  if (store.acceptsWhatsappOrders && store.whatsappNumber?.trim()) {
    contactMethods.push({
      key: 'whatsapp',
      label: 'WhatsApp',
      href: whatsappHref(store.whatsappNumber, `Hi! I found ${store.name} on Campus Store and would love to know more.`),
      inquiryHref: whatsappHref(store.whatsappNumber, `Hi! I found ${store.name} on Campus Store. Is this item available?`),
    });
  }
  if (store.telegramHandle?.trim()) {
    const handle = cleanHandle(store.telegramHandle);
    const href = `https://t.me/${encodeURIComponent(handle)}`;
    contactMethods.push({ key: 'telegram', label: 'Telegram', href, inquiryHref: href });
  }
  if (store.snapchatHandle?.trim()) {
    const handle = cleanHandle(store.snapchatHandle);
    const href = `https://www.snapchat.com/add/${encodeURIComponent(handle)}`;
    contactMethods.push({ key: 'snapchat', label: 'Snapchat', href, inquiryHref: href });
  }
  if (store.instagramHandle?.trim()) {
    const handle = cleanHandle(store.instagramHandle);
    const href = `https://www.instagram.com/${encodeURIComponent(handle)}`;
    contactMethods.push({ key: 'instagram', label: 'Instagram', href, inquiryHref: href });
  }

  const primaryContact = contactMethods[0];
  const storeCart = savedCart.filter((item) => item.store.slug === store.slug);
  const cart = Object.fromEntries(storeCart.map((item) => [item.id, item.quantity]));
  const cartItems: CheckoutCartItem[] = storeCart.map(({ id, name, price, quantity, stock }) => ({ id, name, price, quantity, stock }));
  const cartCount = cartItems.reduce((count, item) => count + item.quantity, 0);
  const cartSubtotal = cartItems.reduce((total, item) => total + item.price * item.quantity, 0);

  function changeCartQuantity(productId: number, quantity: number) {
    setQuantity(store.slug, productId, quantity);
  }

  function addProductToCart(product: Omit<ProductPreview, 'store'>) {
    addItem({
      ...product,
      store: { name: store.name, slug: store.slug, category: store.category, verified: store.verified },
    });
  }

  const businessTypeLabel = ({
    products: 'Products',
    food: 'Food & snacks',
    services: 'Services & bookings',
    hybrid: 'Products & services',
  } as Record<string, string>)[store.businessType] ?? 'Campus shop';
  const filteredProducts = products.filter((product) => {
    const matchesSearch = searchMatches(search, [product.name, product.description, product.subcategory]);
    const matchesSubcategory = !selectedSubcategory || product.subcategory === selectedSubcategory;
    return matchesSearch && matchesSubcategory;
  });
  return (
    <SiteLayout
      title={store.name}
      headerVariant="storefront"
      description={socialMeta.description}
      ogTitle={socialMeta.title}
      ogImage={socialMeta.imageUrl}
      ogUrl={socialMeta.url}
    >
      <div className="shopfront-page" style={storefrontStyle}>
        <div className="shopfront-topbar section-shell">
          <Link className="shopfront-back" href="/shops"><Icon name="arrow-left" size={15} />Back to campus shops</Link>
          <Brand compact className="shopfront-brand" />
          <span className="shopfront-location"><Icon name="map-pin" size={14} />Ota, Ogun State</span>
        </div>

        {store.announcementBanner && <div className="shopfront-announcement"><Icon name="sparkles" size={14} />{store.announcementBanner}</div>}

        <section className="shopfront-hero section-shell" aria-labelledby="shopfront-title">
          <div
            className={`shopfront-cover shopfront-cover--${store.bannerStyle} has-image`}
          >
            <img className="shopfront-cover-image" src={coverImageUrl} alt="" onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/shop-placeholder.svg'; }} />
            <span className="shopfront-cover-label"><Icon name="sparkles" size={14} />MADE FOR CAMPUS LIFE</span>
            {store.verified && <span className="shopfront-cover-verified"><Icon name="shield-check" size={14} />Verified</span>}
          </div>

          <div className="shopfront-identity">
            <div className="shopfront-logo"><img src={store.logoUrl || '/images/campus-store-logo.png'} alt={`${store.name} logo`} onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/campus-store-logo.png'; }} /></div>
            <div className="shopfront-identity-copy">
              <div className="shopfront-eyebrow-row"><span>{store.category}</span><i />{businessTypeLabel}</div>
              <h1 id="shopfront-title">{store.name}</h1>
              {store.tagline && <p className="shopfront-tagline">{store.tagline}</p>}
              {store.bio && <p className="shopfront-description">{store.bio}</p>}
              {store.subcategories.length > 0 && <div className="shopfront-tags">{store.subcategories.map((tag) => <span key={tag}>{tag}</span>)}</div>}
            </div>
            <div className="shopfront-hero-actions">
              <a className="button button-dark" href="#shopfront-products"><Icon name="shopping-bag" size={16} />Browse products</a>
              {primaryContact && <a className="button button-outline shopfront-contact-button" href={primaryContact.href} target="_blank" rel="noopener noreferrer"><Icon name="message" size={15} />Contact seller</a>}
            </div>
          </div>

          <div className="shopfront-facts" aria-label="Shop details">
            <div className="shopfront-fact">
              <span className={`shopfront-fact-icon${openingStatus === 'Open now' ? ' is-open' : ''}`}><i /></span>
              <div><small>SHOP STATUS</small><b>{openingStatus ?? 'Campus shop'}</b><span>{store.campusZone || 'Covenant University'}</span></div>
            </div>
            <div className="shopfront-fact">
              <span className="shopfront-fact-icon"><Icon name="map-pin" size={17} /></span>
              <div><small>PICKUP</small><b>{store.offersPickup ? 'Campus collection' : 'Ask the seller'}</b><span>{store.offersPickup && store.pickupLocation ? store.pickupLocation : 'Arrange a convenient spot'}</span></div>
            </div>
            <div className="shopfront-fact">
              <span className="shopfront-fact-icon"><Icon name="truck" size={18} /></span>
              <div><small>DELIVERY</small><b>{store.offersDelivery ? 'Campus delivery' : 'Pickup available'}</b><span>{store.offersDelivery ? `${store.deliveryZones.length} campus ${store.deliveryZones.length === 1 ? 'area' : 'areas'}` : 'Contact for details'}</span></div>
            </div>
            <div className="shopfront-fact">
              <span className="shopfront-fact-icon"><Icon name="package" size={17} /></span>
              <div><small>COLLECTION TIME</small><b>{store.prepOrDeliveryTime || 'Arranged with seller'}</b><span>Direct from this campus shop</span></div>
            </div>
          </div>
        </section>

        <div className="shopfront-content section-shell">
          <section className="shopfront-catalog" id="shopfront-products" aria-labelledby="shopfront-catalog-title">
            <div className="shopfront-catalog-heading">
              <div><span className="shopfront-section-kicker">THE COLLECTION</span><h2 id="shopfront-catalog-title">Find your next favourite.</h2><p>Browse what {store.name} has available on campus.</p></div>
              <div className="shopfront-catalog-actions">
                <span className="shopfront-product-count">{products.length}<small>{products.length === 1 ? 'item' : 'items'}</small></span>
                {cartCount > 0 && <button type="button" className="shopfront-cart-trigger" onClick={() => setCheckoutOpen(true)}><Icon name="basket" size={17} /><span>{cartCount} in cart</span><b>{formatNaira(cartSubtotal)}</b></button>}
              </div>
            </div>

            <label className="shopfront-search" htmlFor="shopfront-search-input"><Icon name="search" size={17} /><input id="shopfront-search-input" type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder={`Search ${store.name}...`} /><span>Search</span></label>

            {store.subcategories.length > 0 && <div className="shopfront-category-chips" aria-label="Filter products by category">
              <button type="button" className={!selectedSubcategory ? 'is-active' : ''} aria-pressed={!selectedSubcategory} onClick={() => setSelectedSubcategory('')}>All products</button>
              {store.subcategories.map((tag) => <button type="button" className={selectedSubcategory === tag ? 'is-active' : ''} aria-pressed={selectedSubcategory === tag} onClick={() => setSelectedSubcategory(selectedSubcategory === tag ? '' : tag)} key={tag}>{tag}</button>)}
            </div>}

            {checkoutOpen && <StorefrontCheckout
              storeSlug={store.slug}
              storeName={store.name}
              items={cartItems}
              contacts={contactMethods.map(({ key, label }) => ({ key, label }))}
              onlineCheckoutEnabled={store.onlineCheckoutEnabled}
              onlineCheckoutAvailable={store.onlineCheckoutAvailable}
              onlineCheckoutMessage={store.onlineCheckoutMessage}
              offersPickup={store.offersPickup}
              offersDelivery={store.offersDelivery}
              pickupLocation={store.pickupLocation}
              deliveryZones={store.deliveryZones}
              onOrderPlaced={() => clearStore(store.slug)}
              onQuantityChange={changeCartQuantity}
              onClose={() => setCheckoutOpen(false)}
            />}

            {filteredProducts.length > 0 ? <div className={`shopfront-product-grid shopfront-product-grid--${store.layoutStyle}`}>
              {filteredProducts.map((product, index) => <article className="shopfront-product-card" key={product.id}>
                <Link className="shopfront-product-media" href={productHref(store.slug, product.slug)} aria-label={`View ${product.name}`}>
                  <img src={product.imageUrl || '/images/product-placeholder.svg'} alt={product.imageUrl ? product.name : `Product placeholder for ${product.name}`} loading="lazy" onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/product-placeholder.svg'; }} />
                  <span className={`shopfront-stock-badge${product.stock > 0 ? ' is-available' : ''}`}><i />{product.stock > 0 ? 'Available' : 'Check availability'}</span>
                  <span className="shopfront-product-index">{String(index + 1).padStart(2, '0')}</span>
                </Link>
                <div className="shopfront-product-body">
                  <span className="shopfront-product-category">{businessTypeLabel}</span>
                  <h3><Link href={productHref(store.slug, product.slug)}>{product.name}</Link></h3>
                  {product.description && <p>{product.description}</p>}
                  <div className="shopfront-product-bottom"><b>{formatNaira(product.price)}</b><span>{product.stock > 0 ? `${product.stock} in stock` : 'Limited availability'}</span></div>
                  <button type="button" className="shopfront-product-cta shopfront-product-cta--add" onClick={() => addProductToCart(product)} disabled={product.stock <= 0 || (cart[product.id] ?? 0) >= product.stock}>
                    <span><Icon name="shopping-bag" size={15} />{product.stock <= 0 ? 'Out of stock' : 'Add to cart'}</span><Icon name="arrow-right" size={15} />
                  </button>
                </div>
              </article>)}
            </div> : <div className="shopfront-empty-catalog"><span><Icon name={search || selectedSubcategory ? 'search' : 'package'} size={22} /></span><h3>{search || selectedSubcategory ? 'No matching products' : 'The collection is taking shape.'}</h3><p>{search || selectedSubcategory ? 'Try a different search or choose another category.' : 'Check back soon or contact the seller to ask what is available.'}</p>{(search || selectedSubcategory) && <button type="button" onClick={() => { setSearch(''); setSelectedSubcategory(''); }}>Clear filters</button>}</div>}
          </section>

          <aside className="shopfront-sidebar">
            <section className="shopfront-side-card shopfront-contact-card">
              <span className="shopfront-section-kicker">SAY HELLO</span>
              <h2>Talk to the seller.</h2>
              <p>Questions about a product, order, or pickup? Reach out directly.</p>
              <div className="shopfront-contact-list">{contactMethods.map((contact) => <a href={contact.href} target="_blank" rel="noopener noreferrer" key={contact.label}><span><Icon name="message" size={15} />{contact.label}</span><Icon name="arrow-up-right" size={15} /></a>)}</div>
              {!contactMethods.length && <p className="shopfront-muted-note">Seller contact details are not available right now.</p>}
            </section>

            <section className="shopfront-side-card">
              <span className="shopfront-section-kicker">CAMPUS DETAILS</span>
              <h2>Close by, on campus.</h2>
              {store.campusZone && <div className="shopfront-location-line"><Icon name="map-pin" size={15} /><span>Serving <b>{store.campusZone}</b></span></div>}
              {store.offersPickup && store.pickupLocation && <div className="shopfront-location-line"><Icon name="shopping-bag" size={15} /><span>Pickup at <b>{store.pickupLocation}</b></span></div>}
              {store.offersDelivery && store.deliveryZones.length > 0 && <div className="shopfront-delivery-zones">{store.deliveryZones.map((zone) => <div key={zone.name}><span>{zone.name}</span><b>{zone.fee === 0 ? 'Free' : formatNaira(zone.fee)}</b></div>)}</div>}
            </section>

            <section className="shopfront-side-card shopfront-hours-card">
              <div className="shopfront-hours-heading"><div><span className="shopfront-section-kicker">OPENING HOURS</span><h2>Plan a visit.</h2></div>{openingStatus && <span className={`shopfront-hours-status${openingStatus === 'Open now' ? ' is-open' : ''}`}>{openingStatus}</span>}</div>
              {Object.keys(store.operatingHours).length ? <div className="shopfront-hours-list">{weekdays.map((day) => {
                const hours = store.operatingHours[day];
                return <div className={day === today ? 'is-today' : ''} key={day}><span>{day}{day === today ? ' · Today' : ''}</span><b>{hours?.open && hours.start && hours.end ? `${formatTime(hours.start)} – ${formatTime(hours.end)}` : 'Closed'}</b></div>;
              })}</div> : <p className="shopfront-muted-note">Hours have not been listed. Message the seller to check when they are available.</p>}
            </section>

            {(store.returnPolicy || store.orderInstructions) && <section className="shopfront-side-card shopfront-policy-card">
              <span className="shopfront-section-kicker">BEFORE YOU ORDER</span><h2>Good to know.</h2>
              {store.returnPolicy && <div><b>Returns & exchanges</b><p>{store.returnPolicy}</p></div>}
              {store.orderInstructions && <div><b>Order notes</b><p>{store.orderInstructions}</p></div>}
            </section>}
          </aside>
        </div>

        <section className="shopfront-bottom-cta section-shell">
          <div><span className="shopfront-section-kicker">SHOP LOCAL AT CU</span><h2>Good finds, closer to home.</h2><p>Explore more shops and products from the Covenant University community.</p></div>
          <Link className="button button-dark" href="/explore"><Icon name="store" size={16} />Explore marketplace</Link>
        </section>
      </div>
    </SiteLayout>
  );
}
