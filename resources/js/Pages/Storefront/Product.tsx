import { Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { useState } from 'react';
import Icon from '../../Components/Icon';
import ProductArt from '../../Components/ProductArt';
import ProductCard from '../../Components/ProductCard';
import StorefrontCheckout from '../../Components/StorefrontCheckout';
import type { CheckoutCartItem, CheckoutContactMethod } from '../../Components/StorefrontCheckout';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';
import { useCampusCart } from '../../lib/cart';
import type { ProductPreview } from '../../types';

interface ProductDetailProps {
  store: {
    name: string;
    slug: string;
    logoUrl: string | null;
    storefrontChrome: {
      logoUrl: string | null; shopName: string; shopSlug: string; copyrightText: string;
      links: { id: string; type: string; label: string; url: string }[];
    };
    category: string;
    verified: boolean;
    billingTier: 'free' | 'paid';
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
    subcategory: string | null;
    promoTag: string | null;
    price: number;
    stock: number;
    imageUrl: string | null;
  };
  moreLikeThis: ProductPreview[];
}

export default function ProductDetail({ store, product, moreLikeThis }: ProductDetailProps) {
  const [quantity, setQuantity] = useState(1);
  const [checkoutOpen, setCheckoutOpen] = useState(false);
  const { items: savedCart, addItem, setQuantity: setCartQuantity, clearStore } = useCampusCart();
  const storefrontStyle = {
    '--shopfront-accent': store.accentColor,
    '--shopfront-background': store.backgroundColor,
    '--shopfront-surface': store.surfaceColor,
    '--shopfront-text': store.textColor,
    '--shopfront-muted': store.mutedTextColor,
    '--shopfront-border': store.borderColor,
  } as CSSProperties;
  const storeCart = savedCart.filter((item) => item.store.slug === store.slug);
  const cartQuantity = storeCart.find((item) => item.id === product.id)?.quantity ?? 0;
  const cartItems: CheckoutCartItem[] = storeCart.map(({ id, name, price, quantity: itemQuantity, stock }) => ({ id, name, price, stock, quantity: itemQuantity }));
  const inStock = product.stock > 0;

  function addToCart() {
    addItem({
      ...product,
      store: { name: store.name, slug: store.slug, category: store.category, verified: store.verified, billingTier: store.billingTier },
    }, quantity);
    setQuantity(1);
  }

  function changeCartQuantity(productId: number, nextQuantity: number) {
    setCartQuantity(store.slug, productId, nextQuantity);
  }

  return (
    <SiteLayout title={`${product.name} · ${store.name}`} headerVariant="storefront" themeStyle={storefrontStyle} storefrontChrome={store.storefrontChrome}>
      <div className="shopfront-page shopfront-product-page" style={storefrontStyle}>
      <main className="shopfront-product-detail section-shell">
        <nav className="shopfront-product-breadcrumb" aria-label="Breadcrumb">
          <Link href={`/${encodeURIComponent(store.slug)}`}>{store.name}</Link>
          <Icon name="arrow-right" size={14} />
          <span>{product.name}</span>
        </nav>

        <div className="shopfront-product-detail-grid">
          <div className="shopfront-product-detail-image">
            <ProductArt variant={product.id} imageUrl={product.imageUrl} label={product.name} />
            <span className={`shopfront-product-detail-stock${inStock ? ' is-available' : ''}`}><i />{inStock ? `${product.stock} available` : 'Currently unavailable'}</span>
          </div>

          <section className="shopfront-product-detail-copy" aria-labelledby="product-detail-title">
            <span className="shopfront-section-kicker">{product.subcategory || store.category}</span>
            {product.promoTag && <span className="promo-tag">{product.promoTag}</span>}
            <h1 id="product-detail-title">{product.name}</h1>
            <p className="shopfront-product-detail-price">{formatNaira(product.price)}</p>
            <p className="shopfront-product-detail-description">{product.description || `Available from ${store.name}, a campus shop on Covenant University campus.`}</p>

            <Link className="shopfront-product-seller" href={`/${encodeURIComponent(store.slug)}`}>
              <span className="shopfront-product-seller-icon"><Icon name="store" size={17} /></span>
              <span><small>Sold by</small><b>{store.name}{store.verified && <span className="shopfront-product-verified"> · Verified</span>}{store.billingTier === 'paid' && <span className="pro-vendor-badge">Top Vendor</span>}</b></span>
              <Icon name="arrow-right" size={16} />
            </Link>

            {inStock && <div className="shopfront-product-detail-purchase">
              <div className="shopfront-product-detail-quantity" aria-label="Choose quantity">
                <button type="button" onClick={() => setQuantity((current) => Math.max(1, current - 1))} aria-label="Decrease quantity">−</button>
                <span aria-live="polite">{quantity}</span>
                <button type="button" onClick={() => setQuantity((current) => Math.min(Math.max(1, product.stock - cartQuantity), current + 1))} disabled={quantity >= product.stock - cartQuantity} aria-label="Increase quantity">+</button>
              </div>
              <button type="button" className="button button-dark shopfront-product-detail-add" onClick={addToCart} disabled={quantity > product.stock - cartQuantity}>
                <Icon name="shopping-bag" size={17} />Add to cart
              </button>
            </div>}

            {!inStock && <p className="shopfront-product-out-of-stock">This item is out of stock. Contact the shop to ask when it will be available.</p>}

            {cartQuantity > 0 && <div className="shopfront-product-detail-cart">
              <span><Icon name="check" size={16} />{cartQuantity} {cartQuantity === 1 ? 'item' : 'items'} in your cart</span>
              <button type="button" onClick={() => setCheckoutOpen(true)}>Continue to checkout<Icon name="arrow-right" size={15} /></button>
            </div>}

            <div className="shopfront-product-detail-notes">
              <div><Icon name="map-pin" size={16} /><span>{store.offersPickup ? `Pickup at ${store.pickupLocation || 'a campus location'}` : 'Pickup details arranged with seller'}</span></div>
              {store.offersDelivery && <div><Icon name="truck" size={16} /><span>Campus delivery available</span></div>}
              <div><Icon name="lock" size={16} /><span>Pay online or confirm directly with the shop</span></div>
            </div>
          </section>
        </div>

        {moreLikeThis.length > 0 && <section className="shopfront-more-like-this catalog-products-page" aria-labelledby="more-like-this-title">
          <div className="market-section-heading"><div><span className="eyebrow">KEEP EXPLORING</span><h2 id="more-like-this-title">More like this</h2></div></div>
          <div className="market-product-grid">{moreLikeThis.map((relatedProduct, index) => <ProductCard product={relatedProduct} index={index} key={relatedProduct.id} />)}</div>
        </section>}

        {checkoutOpen && <StorefrontCheckout
          storeSlug={store.slug}
          storeName={store.name}
          items={cartItems}
          contacts={store.contacts}
          onlineCheckoutEnabled={store.onlineCheckoutEnabled}
          onlineCheckoutAvailable={store.onlineCheckoutAvailable}
          onlineCheckoutMessage={store.onlineCheckoutMessage}
          paystackCommissionPercentage={store.paystackCommissionPercentage}
          offersPickup={store.offersPickup}
          offersDelivery={store.offersDelivery}
          pickupLocation={store.pickupLocation}
          deliveryZones={store.deliveryZones}
              onOrderPlaced={() => clearStore(store.slug)}
          onQuantityChange={changeCartQuantity}
          onClose={() => setCheckoutOpen(false)}
        />}
      </main>
      </div>
    </SiteLayout>
  );
}
