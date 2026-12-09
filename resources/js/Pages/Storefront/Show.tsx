import { Link } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import ProductArt from '../../Components/ProductArt';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';
import type { ProductPreview, StorePreview } from '../../types';

interface StorefrontProps {
  store: StorePreview & { whatsappNumber: string };
  products: Omit<ProductPreview, 'store'>[];
}

function whatsappHref(number: string, message: string) {
  const digits = number.replace(/\D/g, '');
  return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
}

export default function Show({ store, products }: StorefrontProps) {
  return (
    <SiteLayout title={store.name}>
      <section className="storefront-hero">
        <div className="section-shell storefront-hero-inner">
          <Link className="storefront-back" href="/explore"><Icon name="arrow-left" size={14} />Back to the marketplace</Link>
          <div className="storefront-branding">
            <div className="storefront-monogram">{store.logoUrl ? <img src={store.logoUrl} alt="" /> : <Icon name="store" size={31} />}</div>
            <div><span className="eyebrow">{store.category} · CU CAMPUS</span><h1>{store.name} {store.verified && <span className="storefront-verified">✓ CU checked</span>}</h1><p>{store.bio}</p></div>
          </div>
          <div className="storefront-meta"><span>Student-run campus shop</span><a href={whatsappHref(store.whatsappNumber, 'Hi! I found your shop on CU Shop and would love to know more.')} target="_blank" rel="noopener noreferrer"><Icon name="message" size={14} />Message this shop on WhatsApp</a></div>
        </div>
      </section>
      <section className="storefront-catalog section-shell">
        <div className="market-section-heading"><div><span className="eyebrow">FROM {store.name.toUpperCase()}</span><h2>Shop the finds.</h2></div><span className="result-count">{products.length} {products.length === 1 ? 'item' : 'items'}</span></div>
        {products.length > 0 ? <div className="market-product-grid">
          {products.map((product, index) => <article className="market-product-card" key={product.id}>
            <ProductArt className="market-product-image" variant={index} imageUrl={product.imageUrl} label={store.name} caption="MADE FOR CU"><span className="product-card-arrow" aria-hidden="true"><Icon name="shopping-bag" size={14} /></span></ProductArt>
            <div className="market-product-meta"><span>{product.stock > 0 ? 'Available on campus' : 'Check availability'}</span></div>
            <h3>{product.name}</h3>
            <div className="market-price-row"><b>{formatNaira(product.price)}</b><span>{product.stock} in stock</span></div>
            <a className="whatsapp-item-link" href={whatsappHref(store.whatsappNumber, `Hi! I found ${product.name} on CU Shop for ${formatNaira(product.price)}. Is it available?`)} target="_blank" rel="noopener noreferrer"><span className="whatsapp-link-label"><Icon name="message" size={13} />Ask about this item</span></a>
          </article>)}
        </div> : <div className="market-empty"><span className="market-empty-icon"><Icon name="shopping-bag" size={22} /></span><h3>This shop is getting ready.</h3><p>Message the seller to ask what’s available today.</p><a className="button button-dark" href={whatsappHref(store.whatsappNumber, 'Hi! I found your shop on CU Shop. What do you have available?')} target="_blank" rel="noopener noreferrer"><Icon name="message" size={15} />Message on WhatsApp</a></div>}
      </section>
    </SiteLayout>
  );
}
