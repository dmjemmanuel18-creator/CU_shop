import { Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import Icon from '../../Components/Icon';
import ProductArt from '../../Components/ProductArt';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';
import type { ProductPreview, StorePreview } from '../../types';

interface StorefrontProps {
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
    returnPolicy: string | null;
    orderInstructions: string | null;
  };
  products: Omit<ProductPreview, 'store'>[];
}

function whatsappHref(number: string, message: string) {
  const digits = number.replace(/\D/g, '');
  return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
}

function currentOpeningStatus(hours: StorefrontProps['store']['operatingHours']): 'Open now' | 'Closed now' | null {
  if (!Object.keys(hours).length) return null;

  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Africa/Lagos',
    weekday: 'long',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(new Date());
  const values = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
  const today = hours[values.weekday];
  if (!today?.open || !today.start || !today.end) return 'Closed now';

  const now = Number(values.hour) * 60 + Number(values.minute);
  const start = Number(today.start.slice(0, 2)) * 60 + Number(today.start.slice(3, 5));
  const end = Number(today.end.slice(0, 2)) * 60 + Number(today.end.slice(3, 5));
  const isOpen = end >= start ? now >= start && now < end : now >= start || now < end;

  return isOpen ? 'Open now' : 'Closed now';
}

export default function Show({ store, products }: StorefrontProps) {
  const storefrontStyle = { '--store-accent': store.accentColor } as CSSProperties;
  const openingStatus = currentOpeningStatus(store.operatingHours);
  const cleanHandle = (handle: string) => handle.trim().replace(/^@/, '');
  const contactMethods: { label: string; href: string; inquiryHref: string }[] = [];
  if (store.acceptsWhatsappOrders && store.whatsappNumber?.trim()) {
    contactMethods.push({
      label: 'WhatsApp',
      href: whatsappHref(store.whatsappNumber, 'Hi! I found your shop on CU Shop and would love to know more.'),
      inquiryHref: whatsappHref(store.whatsappNumber, 'Hi! I found your shop on CU Shop. Is this item available?'),
    });
  }
  if (store.telegramHandle?.trim()) {
    const handle = cleanHandle(store.telegramHandle);
    contactMethods.push({ label: 'Telegram', href: `https://t.me/${encodeURIComponent(handle)}`, inquiryHref: `https://t.me/${encodeURIComponent(handle)}` });
  }
  if (store.snapchatHandle?.trim()) {
    const handle = cleanHandle(store.snapchatHandle);
    contactMethods.push({ label: 'Snapchat', href: `https://www.snapchat.com/add/${encodeURIComponent(handle)}`, inquiryHref: `https://www.snapchat.com/add/${encodeURIComponent(handle)}` });
  }
  if (store.instagramHandle?.trim()) {
    const handle = cleanHandle(store.instagramHandle);
    contactMethods.push({ label: 'Instagram', href: `https://www.instagram.com/${encodeURIComponent(handle)}`, inquiryHref: `https://www.instagram.com/${encodeURIComponent(handle)}` });
  }
  const primaryContact = contactMethods[0];
  const businessTypeLabel = ({
    products: 'Products',
    food: 'Food & snacks',
    services: 'Services & bookings',
    hybrid: 'Products & services',
  } as Record<string, string>)[store.businessType] ?? 'Campus shop';

  return (
    <SiteLayout title={store.name}>
      <section className={`storefront-hero storefront-hero--${store.bannerStyle}`} style={storefrontStyle}>
        <div className="section-shell storefront-hero-inner">
          <Link className="storefront-back" href="/explore"><Icon name="arrow-left" size={14} />Back to the marketplace</Link>
          {store.announcementBanner && <div className="storefront-announcement">{store.announcementBanner}</div>}
          <div className="storefront-branding">
            <div className="storefront-monogram">{store.logoUrl ? <img src={store.logoUrl} alt="" /> : <Icon name="store" size={31} />}</div>
            <div><span className="eyebrow">{store.category} · CU CAMPUS</span><h1>{store.name} {store.verified && <span className="storefront-verified">✓ CU checked</span>}</h1>{store.tagline && <p className="storefront-tagline">{store.tagline}</p>}<p>{store.bio}</p>{store.subcategories.length > 0 && <div className="storefront-tags">{store.subcategories.map((tag) => <span key={tag}>{tag}</span>)}</div>}</div>
          </div>
          <div className="storefront-meta">
            <span>{businessTypeLabel}{store.campusZone ? ` · ${store.campusZone}` : ''}</span>
            {openingStatus && <span className={`storefront-open-status${openingStatus === 'Open now' ? ' is-open' : ''}`}>{openingStatus}</span>}
            {store.offersPickup && store.pickupLocation && <span>Pickup: {store.pickupLocation}</span>}
            {store.offersDelivery && store.deliveryZones.length > 0 && <span>Campus delivery: {store.deliveryZones.map((zone) => `${zone.name} (${zone.fee === 0 ? 'Free' : formatNaira(zone.fee)})`).join(' · ')}</span>}
            {store.prepOrDeliveryTime && <span>{store.prepOrDeliveryTime}</span>}
            <div className="storefront-socials">
              {contactMethods.map((contact) => <a href={contact.href} target="_blank" rel="noopener noreferrer" aria-label={`Contact ${store.name} on ${contact.label}`} key={contact.label}><Icon name="message" size={13} />{contact.label}</a>)}
            </div>
            {primaryContact && <a href={primaryContact.href} target="_blank" rel="noopener noreferrer"><Icon name="message" size={14} />Contact this shop on {primaryContact.label}</a>}
          </div>
        </div>
      </section>
      <section className={`storefront-catalog section-shell storefront-catalog--${store.layoutStyle}`} style={storefrontStyle}>
        <div className="market-section-heading"><div><span className="eyebrow">FROM {store.name.toUpperCase()}</span><h2>Shop the finds.</h2></div><span className="result-count">{products.length} {products.length === 1 ? 'item' : 'items'}</span></div>
        {products.length > 0 ? <div className={`market-product-grid market-product-grid--${store.layoutStyle}`}>
          {products.map((product, index) => <article className="market-product-card" key={product.id}>
            <ProductArt className="market-product-image" variant={index} imageUrl={product.imageUrl} label={store.name} caption="MADE FOR CU"><span className="product-card-arrow" aria-hidden="true"><Icon name="shopping-bag" size={14} /></span></ProductArt>
            <div className="market-product-meta"><span>{product.stock > 0 ? 'Available on campus' : 'Check availability'}</span></div>
            <h3>{product.name}</h3>
            <div className="market-price-row"><b>{formatNaira(product.price)}</b><span>{product.stock} in stock</span></div>
            {primaryContact && <a className="whatsapp-item-link" href={primaryContact.label === 'WhatsApp' ? whatsappHref(store.whatsappNumber ?? '', `Hi! I found ${product.name} on CU Shop for ${formatNaira(product.price)}. Is it available?`) : primaryContact.inquiryHref} target="_blank" rel="noopener noreferrer"><span className="whatsapp-link-label"><Icon name="message" size={13} />Ask on {primaryContact.label}</span></a>}
          </article>)}
        </div> : <div className="market-empty"><span className="market-empty-icon"><Icon name="shopping-bag" size={22} /></span><h3>This shop is getting ready.</h3><p>Message the seller to ask what’s available today.</p>{primaryContact && <a className="button button-dark" href={primaryContact.href} target="_blank" rel="noopener noreferrer"><Icon name="message" size={15} />Contact on {primaryContact.label}</a>}</div>}
        {(store.orderInstructions || store.returnPolicy) && <aside className="storefront-policies">
          {store.orderInstructions && <div><b>Order notes</b><p>{store.orderInstructions}</p></div>}
          {store.returnPolicy && <div><b>Returns</b><p>{store.returnPolicy}</p></div>}
        </aside>}
      </section>
    </SiteLayout>
  );
}
