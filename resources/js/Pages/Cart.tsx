import { Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import Icon from '../Components/Icon';
import StorefrontCheckout from '../Components/StorefrontCheckout';
import type { CheckoutCartItem, CheckoutContactMethod } from '../Components/StorefrontCheckout';
import SiteLayout from '../Components/SiteLayout';
import { formatNaira, productHref } from '../lib/format';
import { useCampusCart } from '../lib/cart';

interface CartStore {
  name: string;
  slug: string;
  category: string;
  verified: boolean;
  onlineCheckoutEnabled: boolean;
  onlineCheckoutAvailable: boolean;
  onlineCheckoutMessage: string | null;
  paystackCommissionPercentage: number;
  offersPickup: boolean;
  offersDelivery: boolean;
  pickupLocation: string | null;
  deliveryZones: { name: string; fee: number }[];
  contacts: CheckoutContactMethod[];
}

interface CartProps {
  stores: CartStore[];
}

export default function Cart({ stores }: CartProps) {
  const { items, count, setQuantity, clearCart, clearStore } = useCampusCart();
  const [checkoutSlug, setCheckoutSlug] = useState<string | null>(null);
  const storeBySlug = useMemo(() => new Map(stores.map((store) => [store.slug, store])), [stores]);
  const groups = useMemo(() => {
    const grouped = new Map<string, typeof items>();
    items.forEach((item) => grouped.set(item.store.slug, [...(grouped.get(item.store.slug) ?? []), item]));
    return [...grouped.entries()];
  }, [items]);
  const subtotal = items.reduce((total, item) => total + item.price * item.quantity, 0);

  return (
    <SiteLayout title="Your cart" headerVariant="cart">
      <main className="campus-cart-page section-shell">
        <div className="campus-cart-heading">
          <div><span className="eyebrow">READY WHEN YOU ARE</span><h1>Your cart</h1><p>{count} {count === 1 ? 'item' : 'items'} from {groups.length} {groups.length === 1 ? 'shop' : 'shops'}</p></div>
          {items.length > 0 && <button className="campus-cart-clear" type="button" onClick={clearCart}>Clear cart</button>}
        </div>

        {!items.length ? <section className="campus-cart-empty">
          <span><Icon name="cart" size={24} /></span><h2>Your cart is empty</h2><p>Explore campus products and add something you like.</p>
          <Link className="button button-dark" href="/stores"><Icon name="basket" size={16} />Browse products</Link>
        </section> : <div className="campus-cart-content">
          <div className="campus-cart-groups">
            {groups.map(([slug, storeItems]) => {
              const store = storeBySlug.get(slug);
              const shopName = store?.name ?? storeItems[0].store.name;
              const checkoutItems: CheckoutCartItem[] = storeItems.map(({ id, name, price, quantity, stock }) => ({ id, name, price, quantity, stock }));
              const shopSubtotal = storeItems.reduce((total, item) => total + item.price * item.quantity, 0);

              return <section className="campus-cart-shop" key={slug}>
                <div className="campus-cart-shop-heading">
                  <div><span className="eyebrow">YOUR SHOP</span><h2>{shopName}</h2></div>
                  {store && <Link href={`/${encodeURIComponent(store.slug)}`}>Visit shop<Icon name="arrow-right" size={14} /></Link>}
                </div>
                {storeItems.map((item) => <article className="campus-cart-item" key={`${slug}-${item.id}`}>
                  <Link className="campus-cart-item-image" href={productHref(item.store.slug, item.slug)} aria-label={`View ${item.name}`}>
                    <img src={item.imageUrl || '/images/product-placeholder.svg'} alt={item.imageUrl ? item.name : `Product placeholder for ${item.name}`} onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/product-placeholder.svg'; }} />
                  </Link>
                  <div className="campus-cart-item-info">
                    <Link href={productHref(item.store.slug, item.slug)}><b>{item.name}</b></Link>
                    <span>{formatNaira(item.price)} each</span>
                  </div>
                  <div className="campus-cart-item-quantity" aria-label={`Quantity of ${item.name}`}>
                    <button type="button" aria-label={`Remove one ${item.name}`} onClick={() => setQuantity(slug, item.id, item.quantity - 1)}>−</button>
                    <span>{item.quantity}</span>
                    <button type="button" aria-label={`Add one ${item.name}`} disabled={item.quantity >= item.stock} onClick={() => setQuantity(slug, item.id, item.quantity + 1)}>+</button>
                  </div>
                  <b className="campus-cart-item-total">{formatNaira(item.price * item.quantity)}</b>
                  <button className="campus-cart-item-remove" type="button" aria-label={`Remove ${item.name}`} onClick={() => setQuantity(slug, item.id, 0)}><Icon name="close" size={16} /></button>
                </article>)}
                <div className="campus-cart-shop-footer">
                  <span>Shop subtotal <b>{formatNaira(shopSubtotal)}</b></span>
                  {store ? <button className="button button-dark" type="button" onClick={() => setCheckoutSlug(checkoutSlug === slug ? null : slug)}>
                    <Icon name="lock" size={15} />{checkoutSlug === slug ? 'Close checkout' : 'Checkout with this shop'}
                  </button> : <p>This shop is no longer available. Remove these items to continue.</p>}
                </div>
                {store && checkoutSlug === slug && <StorefrontCheckout
                  storeSlug={store.slug}
                  storeName={store.name}
                  items={checkoutItems}
                  contacts={store.contacts}
                  onlineCheckoutEnabled={store.onlineCheckoutEnabled}
                  onlineCheckoutAvailable={store.onlineCheckoutAvailable}
                  onlineCheckoutMessage={store.onlineCheckoutMessage}
                  paystackCommissionPercentage={store.paystackCommissionPercentage}
                  offersPickup={store.offersPickup}
                  offersDelivery={store.offersDelivery}
                  pickupLocation={store.pickupLocation}
                  deliveryZones={store.deliveryZones}
                  onOrderPlaced={() => {}}
                  onContactContinue={() => { clearStore(slug); setCheckoutSlug(null); }}
                  onQuantityChange={(productId, quantity) => setQuantity(slug, productId, quantity)}
                  onClose={() => setCheckoutSlug(null)}
                />}
              </section>;
            })}
          </div>

          <aside className="campus-cart-summary"><span className="eyebrow">ORDER SUMMARY</span><h2>Cart total</h2><div><span>Items ({count})</span><b>{formatNaira(subtotal)}</b></div><p>Delivery and pickup options are confirmed during each shop’s checkout.</p></aside>
        </div>}
      </main>
    </SiteLayout>
  );
}
