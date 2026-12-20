import { Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import Icon from '../../Components/Icon';
import StorefrontCheckout from '../../Components/StorefrontCheckout';
import type { CheckoutCartItem, CheckoutContactMethod } from '../../Components/StorefrontCheckout';
import SiteLayout from '../../Components/SiteLayout';
import { storeHref } from '../../lib/format';
import { useCampusCart } from '../../lib/cart';

interface CheckoutPageProps {
  store: {
    isStandalone?: boolean;
    productSlug?: string | null;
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
    freeDeliveryThreshold?: number | null;
    contacts: CheckoutContactMethod[];
  };
}

export default function Checkout({ store }: CheckoutPageProps) {
  const { items: savedCart, setQuantity, clearStore } = useCampusCart();
  const storefrontStyle = {
    '--shopfront-accent': store.accentColor,
    '--shopfront-background': store.backgroundColor,
    '--shopfront-surface': store.surfaceColor,
    '--shopfront-text': store.textColor,
    '--shopfront-muted': store.mutedTextColor,
    '--shopfront-border': store.borderColor,
  } as CSSProperties;

  const storeCart = savedCart.filter((item) => item.store.slug === store.slug);
  const cartItems: CheckoutCartItem[] = storeCart.map(({ id, name, price, quantity, stock, variantId, variantName }) => ({
    id,
    name,
    price,
    stock,
    quantity,
    variantId,
    variantName,
  }));

  const isStandalone = Boolean(store.isStandalone && store.productSlug);
  const backHref = isStandalone && store.productSlug
    ? `/items/${encodeURIComponent(store.productSlug)}`
    : storeHref(store.slug);
  const checkoutUrl = isStandalone && store.productSlug
    ? `/items/${encodeURIComponent(store.productSlug)}/checkout`
    : undefined;
  const orderUrl = isStandalone && store.productSlug
    ? `/items/${encodeURIComponent(store.productSlug)}/orders`
    : undefined;

  return (
    <SiteLayout title={`Checkout · ${store.name}`} headerVariant="storefront" themeStyle={storefrontStyle} storefrontChrome={store.storefrontChrome}>
      <div className="shopfront-page shopfront-checkout-page" style={storefrontStyle}>
        <div className="section-shell shopfront-checkout-shell">
          <nav className="shopfront-product-breadcrumb" aria-label="Breadcrumb">
            <Link href={backHref}>{isStandalone ? 'Item details' : store.name}</Link>
            <Icon name="arrow-right" size={14} />
            <Link href="/cart">Cart</Link>
            <Icon name="arrow-right" size={14} />
            <span>Checkout</span>
          </nav>

          {store.isOwnStore ? (
            <section className="campus-cart-empty">
              <span><Icon name="shield-check" size={24} /></span>
              <h2>You cannot purchase from your own {isStandalone ? 'listing' : 'shop'}</h2>
              <p>Sellers can preview their listings inside their dashboard or storefront, but self-purchases are disabled.</p>
              <div className="shopfront-order-confirmation-actions">
                <Link className="button button-dark" href={backHref}><Icon name="store" size={15} />{isStandalone ? 'Back to listing' : `Back to ${store.name}`}</Link>
                <Link className="button button-outline" href="/explore"><Icon name="basket" size={15} />Explore marketplace</Link>
              </div>
            </section>
          ) : cartItems.length > 0 ? (
            <StorefrontCheckout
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
              freeDeliveryThreshold={store.freeDeliveryThreshold ?? null}
              orderUrl={orderUrl}
              checkoutRedirectUrl={checkoutUrl}
              hideCoupons={isStandalone}
              isStandalone={isStandalone}
              onOrderPlaced={() => { }}
              onContactContinue={() => clearStore(store.slug)}
              onQuantityChange={(productId, quantity, variantId) => setQuantity(store.slug, productId, quantity, variantId)}
            />
          ) : (
            <section className="campus-cart-empty">
              <span><Icon name="cart" size={24} /></span>
              <h2>Your cart for {store.name} is empty</h2>
              <p>Add an item from {store.name} before proceeding to checkout.</p>
              <div className="shopfront-order-confirmation-actions">
                <Link className="button button-dark" href={backHref}><Icon name="store" size={15} />{isStandalone ? 'Back to item' : `Browse ${store.name}`}</Link>
                <Link className="button button-outline" href="/cart"><Icon name="cart" size={15} />Go to cart</Link>
              </div>
            </section>
          )}
        </div>
      </div>
    </SiteLayout>
  );
}
