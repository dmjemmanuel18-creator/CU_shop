import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import Icon from '../Components/Icon';
import SocialContactInput from '../Components/SocialContactInput';
import type { SocialContactChannel } from '../Components/SellerContactLinks';
import type { CheckoutContactMethod } from '../Components/StorefrontCheckout';
import SiteLayout from '../Components/SiteLayout';
import { checkoutHref, formatNaira, formatPercent, productHref } from '../lib/format';
import { useCampusCart } from '../lib/cart';
import type { SharedProps } from '../types';

interface CartStore {
  isStandalone?: boolean;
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
  freeDeliveryThreshold?: number | null;
  contacts: CheckoutContactMethod[];
}

interface RecentCartOrder {
  id: number;
  orderNumber: string;
  storeSlug: string;
  storeName: string;
  isStandalone: boolean;
  status: string;
  statusLabel: string;
  paymentStatus: string | null;
  paymentMethod: string | null;
  total: number;
  createdAt: string | null;
  productIds: number[];
  items: {
    name: string;
    variantName: string | null;
    quantity: number;
    lineTotal: number;
  }[];
  orderUrl: string;
  trackUrl: string;
}

interface CartProps {
  stores: CartStore[];
  recentOrders?: RecentCartOrder[];
}

function statusPillTone(status: string): string {
  if (['completed', 'delivered'].includes(status)) return 'is-complete';
  if (['confirmed', 'preparing', 'ready_for_pickup', 'ready', 'out_for_delivery'].includes(status)) return 'is-progress';
  if (['cancelled', 'refunded'].includes(status)) return 'is-closed';
  return 'is-pending';
}

export default function Cart({ stores, recentOrders = [] }: CartProps) {
  const { auth } = usePage<SharedProps>().props;
  const { items, count, setQuantity, clearCart } = useCampusCart();
  const [multiOpen, setMultiOpen] = useState(
    () => typeof window !== 'undefined' && Boolean(auth.user) && new URLSearchParams(window.location.search).get('multi') === '1',
  );
  const contactDefaults = auth.user?.contactDefaults;
  const [buyerName, setBuyerName] = useState(auth.user?.name ?? '');
  const [buyerPhone, setBuyerPhone] = useState(contactDefaults?.phone ?? '');
  const [buyerSocialChannel, setBuyerSocialChannel] = useState<SocialContactChannel>(contactDefaults?.preferredChannel ?? 'whatsapp');
  const [buyerSocialHandle, setBuyerSocialHandle] = useState(contactDefaults?.preferredHandle ?? '');
  const [buyerEmail, setBuyerEmail] = useState(auth.user?.email ?? '');
  const [multiError, setMultiError] = useState('');
  const [multiSubmitting, setMultiSubmitting] = useState(false);

  const storeBySlug = useMemo(() => new Map(stores.map((store) => [store.slug, store])), [stores]);
  const groups = useMemo(() => {
    const grouped = new Map<string, typeof items>();
    items.forEach((item) => grouped.set(item.store.slug, [...(grouped.get(item.store.slug) ?? []), item]));
    return [...grouped.entries()];
  }, [items]);

  const activeOrderByGroup = useMemo(() => {
    const map = new Map<string, RecentCartOrder>();
    for (const [slug, storeItems] of groups) {
      const cartProductIds = new Set(storeItems.map((i) => i.id));
      const matched = recentOrders.find(
        (order) =>
          order.storeSlug === slug
          && !['cancelled', 'refunded'].includes(order.status)
          && order.productIds.some((pid) => cartProductIds.has(pid)),
      );
      if (matched) {
        map.set(slug, matched);
      }
    }
    return map;
  }, [groups, recentOrders]);

  const checkoutableGroups = useMemo(
    () => groups.filter(([slug]) => !activeOrderByGroup.has(slug) && storeBySlug.has(slug)),
    [groups, activeOrderByGroup, storeBySlug],
  );

  const subtotal = items.reduce((total, item) => total + item.price * item.quantity, 0);
  const buyerCommissionWaived = Boolean(auth.user?.hasCommissionFreeWeek);
  const estimatedOnlineVat = buyerCommissionWaived ? 0 : checkoutableGroups.reduce((vatTotal, [slug, storeItems]) => {
    const store = storeBySlug.get(slug);
    if (!store?.onlineCheckoutAvailable || !store.paystackCommissionPercentage) return vatTotal;
    const shopSubtotal = storeItems.reduce((sum, item) => sum + item.price * item.quantity, 0);
    const needsDelivery = !store.offersPickup && store.offersDelivery && store.deliveryZones.length > 0;
    const qualifiesFree = store.freeDeliveryThreshold != null && store.freeDeliveryThreshold > 0 && shopSubtotal >= store.freeDeliveryThreshold;
    const estimatedDelivery = needsDelivery && !qualifiesFree ? Number(store.deliveryZones[0]?.fee ?? 0) : 0;
    const sellerTotalKobo = Math.round((shopSubtotal + estimatedDelivery) * 100);
    const fullCommissionKobo = Math.round(sellerTotalKobo * store.paystackCommissionPercentage / 100);
    return vatTotal + Math.round(fullCommissionKobo / 2) / 100;
  }, 0);

  async function submitMultiCheckout(event: FormEvent) {
    event.preventDefault();
    setMultiError('');
    setMultiSubmitting(true);
    try {
      const shopsConfig: Record<string, unknown> = {};
      for (const [slug] of checkoutableGroups) {
        const s = storeBySlug.get(slug);
        if (!s) continue;
        const fulfillmentType = s.offersPickup ? 'campus_pickup' : 'hostel_delivery';
        const paymentMethod = s.onlineCheckoutAvailable ? 'paystack' : 'contact';
        const preferredSellerContact = s.contacts.find((c) => c.key === buyerSocialChannel)?.key ?? s.contacts[0]?.key ?? 'whatsapp';
        shopsConfig[slug] = {
          fulfillment_type: fulfillmentType,
          delivery_zone: fulfillmentType === 'hostel_delivery' ? (s.deliveryZones[0]?.name ?? '') : undefined,
          payment_method: paymentMethod,
          contact_method: paymentMethod === 'contact' ? preferredSellerContact : undefined,
        };
      }

      const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
      const response = await fetch('/cart/checkout-multi', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        },
        body: JSON.stringify({
          buyer_name: buyerName,
          buyer_phone: buyerPhone,
          buyer_email: buyerEmail || undefined,
          items: checkoutableGroups.flatMap(([, groupItems]) =>
            groupItems.map((item) => ({
              store_slug: item.store.slug,
              product_id: item.id,
              variant_id: item.variantId ?? null,
              quantity: item.quantity,
            })),
          ),
          shops: shopsConfig,
        }),
      });

      if (response.status === 401) {
        router.visit(`/login?redirect=${encodeURIComponent('/cart?multi=1')}`);
        return;
      }

      const data = await response.json();
      if (!response.ok || !data.group_url) {
        const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
        throw new Error(String(firstErr ?? data.message ?? 'Could not complete multi-store checkout.'));
      }

      clearCart();
      window.location.assign(data.group_url);
    } catch (err) {
      setMultiError(err instanceof Error ? err.message : 'Could not complete multi-store checkout.');
    } finally {
      setMultiSubmitting(false);
    }
  }

  return (
    <SiteLayout title="Your cart" headerVariant="cart">
      <main className="campus-cart-page section-shell">
        <div className="campus-cart-heading">
          <div><span className="eyebrow">READY WHEN YOU ARE</span><h1>Your cart</h1><p>{count} {count === 1 ? 'item' : 'items'} from {groups.length} {groups.length === 1 ? 'shop' : 'shops'}</p></div>
          {items.length > 0 && <button className="campus-cart-clear" type="button" onClick={clearCart}>Clear cart</button>}
        </div>

        {!items.length ? (
          <div className="cart-empty-stack">
            <section className="campus-cart-empty">
              <span><Icon name="cart" size={24} /></span><h2>Your cart is empty</h2><p>Explore campus products and add something you like.</p>
              <Link className="button button-dark" href="/stores"><Icon name="basket" size={16} />Browse products</Link>
            </section>

            {recentOrders.length > 0 && (
              <section className="cart-recent-orders" aria-label="Recent orders">
                <div className="cart-recent-orders-head">
                  <div>
                    <span className="eyebrow">RECENTLY CHECKED OUT</span>
                    <h2>Track your orders</h2>
                  </div>
                  <Link className="text-link text-link-icon" href="/orders">All orders<Icon name="arrow-right" size={14} /></Link>
                </div>
                <div className="cart-recent-orders-list">
                  {recentOrders.slice(0, 5).map((order) => (
                    <article className="campus-cart-shop cart-recent-order-card" key={order.id}>
                      <div className="campus-cart-shop-heading">
                        <div>
                          <span className="eyebrow">{order.isStandalone ? 'DIRECT SELLER' : 'SHOP ORDER'} · #{order.orderNumber}</span>
                          <h2>{order.storeName}</h2>
                        </div>
                        <span className={`cart-order-status-pill ${statusPillTone(order.status)}`}>{order.statusLabel}</span>
                      </div>
                      <ul className="cart-recent-order-items">
                        {order.items.map((item, idx) => (
                          <li key={`${order.id}-${idx}`}>
                            <span>{item.quantity}× {item.name}{item.variantName ? ` (${item.variantName})` : ''}</span>
                            <b>{formatNaira(item.lineTotal)}</b>
                          </li>
                        ))}
                      </ul>
                      <div className="campus-cart-shop-footer">
                        <div className="campus-cart-shop-totals">
                          <span>Order total <b>{formatNaira(order.total)}</b></span>
                        </div>
                        <Link className="button button-dark" href={auth.user ? order.orderUrl : order.trackUrl}>
                          <Icon name="truck" size={15} />Track item
                        </Link>
                      </div>
                    </article>
                  ))}
                </div>
              </section>
            )}
          </div>
        ) : <div className="campus-cart-content">
          <div className="campus-cart-groups">
            {groups.map(([slug, storeItems]) => {
              const store = storeBySlug.get(slug);
              const matchedOrder = activeOrderByGroup.get(slug);
              const shopName = store?.name ?? storeItems[0].store.name;
              const shopSubtotal = storeItems.reduce((total, item) => total + item.price * item.quantity, 0);
              const buyerRate = !buyerCommissionWaived && store?.onlineCheckoutAvailable ? store.paystackCommissionPercentage / 2 : 0;
              const needsDelivery = Boolean(store && !store.offersPickup && store.offersDelivery && store.deliveryZones.length > 0);
              const qualifiesFree = Boolean(store && store.freeDeliveryThreshold != null && store.freeDeliveryThreshold > 0 && shopSubtotal >= store.freeDeliveryThreshold);
              const estimatedDelivery = needsDelivery && !qualifiesFree ? Number(store?.deliveryZones[0]?.fee ?? 0) : 0;
              const shopSubtotalKobo = Math.round((shopSubtotal + estimatedDelivery) * 100);
              const shopBuyerVat = buyerRate > 0 ? Math.round(Math.round(shopSubtotalKobo * (store?.paystackCommissionPercentage ?? 0) / 100) / 2) / 100 : 0;

              return <section className="campus-cart-shop" key={slug}>
                <div className="campus-cart-shop-heading">
                  <div><span className="eyebrow">{store?.isStandalone ? 'DIRECT SELLER' : 'YOUR SHOP'}</span><h2>{shopName}</h2></div>
                  {store && !store.isStandalone && <Link href={`/${encodeURIComponent(store.slug)}`}>Visit shop<Icon name="arrow-right" size={14} /></Link>}
                </div>
                {storeItems.map((item) => {
                  const isStandalone = Boolean(store?.isStandalone ?? item.store.isStandalone);
                  const itemHref = productHref(item.store.slug, item.slug, isStandalone);
                  return (
                    <article className="campus-cart-item" key={`${slug}-${item.id}-${item.variantId ?? 'base'}`}>
                      <Link className="campus-cart-item-image" href={itemHref} aria-label={`View ${item.name}`}>
                        <img src={item.imageUrl || '/images/product-placeholder.svg'} alt={item.imageUrl ? item.name : `Product placeholder for ${item.name}`} onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/product-placeholder.svg'; }} />
                      </Link>
                      <div className="campus-cart-item-info">
                        <Link href={itemHref}><b>{item.name}{item.variantName ? ` (${item.variantName})` : ''}</b></Link>
                        <span>{formatNaira(item.price)} each</span>
                      </div>
                      <div className="campus-cart-item-quantity" aria-label={`Quantity of ${item.name}`}>
                        <button type="button" aria-label={`Remove one ${item.name}`} onClick={() => setQuantity(slug, item.id, item.quantity - 1, item.variantId)}>−</button>
                        <span>{item.quantity}</span>
                        <button type="button" aria-label={`Add one ${item.name}`} disabled={item.quantity >= item.stock} onClick={() => setQuantity(slug, item.id, item.quantity + 1, item.variantId)}>+</button>
                      </div>
                      <b className="campus-cart-item-total">{formatNaira(item.price * item.quantity)}</b>
                      <button className="campus-cart-item-remove" type="button" aria-label={`Remove ${item.name}`} onClick={() => setQuantity(slug, item.id, 0, item.variantId)}><Icon name="close" size={16} /></button>
                    </article>
                  );
                })}
                <div className="campus-cart-shop-footer">
                  <div className="campus-cart-shop-totals">
                    <span>{store?.isStandalone ? 'Seller subtotal' : 'Shop subtotal'} <b>{formatNaira(shopSubtotal)}</b></span>
                    {shopBuyerVat > 0 && !matchedOrder && <small className="campus-cart-vat-note">Online checkout VAT ({formatPercent(buyerRate)}%): {formatNaira(shopBuyerVat)}</small>}
                  </div>
                  {matchedOrder ? (
                    <div className="cart-order-status-bar">
                      <span className={`cart-order-status-pill ${statusPillTone(matchedOrder.status)}`}>
                        #{matchedOrder.orderNumber} · {matchedOrder.statusLabel}
                      </span>
                      <Link className="button button-dark" href={auth.user ? matchedOrder.orderUrl : matchedOrder.trackUrl}>
                        <Icon name="truck" size={15} />Track item
                      </Link>
                    </div>
                  ) : store ? <Link className="button button-dark" href={checkoutHref(store.slug, Boolean(store.isStandalone), storeItems[0]?.slug)}>
                    <Icon name="lock" size={15} />{store.isStandalone ? 'Checkout with this seller' : 'Checkout with this shop'}
                  </Link> : <p>This listing is no longer available. Remove these items to continue.</p>}
                </div>
              </section>;
            })}
          </div>

          <aside className="campus-cart-summary">
            <span className="eyebrow">ORDER SUMMARY</span>
            <h2>Cart total</h2>
            <div><span>Items ({count})</span><b>{formatNaira(subtotal)}</b></div>
            {estimatedOnlineVat > 0 && <div><span>Est. online checkout VAT</span><b>{formatNaira(estimatedOnlineVat)}</b></div>}
            <p>Delivery, pickup, and final VAT are confirmed during each shop’s checkout.</p>

            {checkoutableGroups.length >= 2 && (
              <div style={{ marginTop: 14, display: 'grid', gap: 10 }}>
                <button
                  type="button"
                  className="button button-dark"
                  onClick={() => {
                    if (!auth.user) {
                      router.visit(`/login?redirect=${encodeURIComponent('/cart?multi=1')}`);
                      return;
                    }
                    setMultiOpen((v) => !v);
                  }}
                >
                  {multiOpen ? 'Hide combined checkout' : `Checkout all ${checkoutableGroups.length} shops together`}
                </button>
                {multiOpen && (
                  <form onSubmit={submitMultiCheckout} className="shopfront-booking-card">
                    <input value={buyerName} onChange={(e) => setBuyerName(e.target.value)} placeholder="Full name" required />
                    <input type="tel" value={buyerPhone} onChange={(e) => setBuyerPhone(e.target.value)} placeholder="Phone number" required />
                    <input type="email" value={buyerEmail} onChange={(e) => setBuyerEmail(e.target.value)} placeholder="Email (for receipts / Paystack)" />
                    <SocialContactInput
                      idPrefix="multi-checkout-social"
                      label="Preferred social contact"
                      channel={buyerSocialChannel}
                      value={buyerSocialHandle}
                      onChannelChange={setBuyerSocialChannel}
                      onValueChange={setBuyerSocialHandle}
                    />
                    {multiError && <small className="shopfront-checkout-error">{multiError}</small>}
                    <button type="submit" className="button button-dark" disabled={multiSubmitting}>
                      {multiSubmitting ? 'Creating orders…' : `Create ${checkoutableGroups.length} shop orders`}
                    </button>
                  </form>
                )}
              </div>
            )}
          </aside>
        </div>}
      </main>
    </SiteLayout>
  );
}
