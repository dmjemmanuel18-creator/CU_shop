import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Icon from './Icon';
import SocialContactInput, { formatSocialContactNote } from './SocialContactInput';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../lib/phoneInput';
import type { SocialContactChannel } from './SellerContactLinks';
import { formatNaira, formatPercent } from '../lib/format';
import type { SharedProps } from '../types';

export interface CheckoutCartItem {
  id: number;
  name: string;
  price: number;
  quantity: number;
  stock: number;
  variantId?: number | null;
  variantName?: string | null;
}

export interface CheckoutContactMethod {
  key: 'whatsapp' | 'telegram' | 'snapchat' | 'instagram' | 'tiktok';
  label: string;
  url?: string;
}

interface DeliveryZone {
  name: string;
  fee: number;
}

interface CheckoutProps {
  storeSlug: string;
  storeName: string;
  items: CheckoutCartItem[];
  contacts: CheckoutContactMethod[];
  onlineCheckoutEnabled: boolean;
  onlineCheckoutAvailable: boolean;
  onlineCheckoutMessage?: string | null;
  paystackCommissionPercentage: number;
  offersPickup: boolean;
  offersDelivery: boolean;
  pickupLocation: string | null;
  deliveryZones: DeliveryZone[];
  freeDeliveryThreshold?: number | null;
  orderUrl?: string;
  checkoutRedirectUrl?: string;
  hideCoupons?: boolean;
  isStandalone?: boolean;
  onOrderPlaced: () => void;
  onContactContinue?: () => void;
  onQuantityChange: (productId: number, quantity: number, variantId?: number | null) => void;
  onClose?: () => void;
}

interface ContactResult {
  orderNumber: string;
  method: CheckoutContactMethod['key'];
  label: string;
  url: string;
  summary: string;
}

export default function StorefrontCheckout({
  storeSlug,
  storeName,
  items,
  contacts,
  onlineCheckoutEnabled,
  onlineCheckoutAvailable,
  onlineCheckoutMessage,
  paystackCommissionPercentage,
  offersPickup,
  offersDelivery,
  pickupLocation,
  deliveryZones,
  freeDeliveryThreshold = null,
  orderUrl,
  checkoutRedirectUrl,
  hideCoupons = false,
  isStandalone = false,
  onOrderPlaced,
  onContactContinue,
  onQuantityChange,
  onClose,
}: CheckoutProps) {
  const { auth } = usePage<SharedProps>().props;
  const contactDefaults = auth.user?.contactDefaults;
  const matchedDefaultZone = deliveryZones.find(
    (z) => contactDefaults?.billingHostel && z.name.toLowerCase() === contactDefaults.billingHostel.toLowerCase(),
  )?.name;
  const [buyerName, setBuyerName] = useState(auth.user?.name ?? '');
  const [buyerPhone, setBuyerPhone] = useState(contactDefaults?.phone ?? '');
  const [buyerSocialChannel, setBuyerSocialChannel] = useState<SocialContactChannel>(contactDefaults?.preferredChannel ?? 'whatsapp');
  const [buyerSocialHandle, setBuyerSocialHandle] = useState(contactDefaults?.preferredHandle ?? '');
  const [buyerEmail, setBuyerEmail] = useState(auth.user?.email ?? '');
  const [fulfillmentType, setFulfillmentType] = useState(offersPickup ? 'campus_pickup' : 'hostel_delivery');
  const [deliveryZone, setDeliveryZone] = useState(matchedDefaultZone ?? deliveryZones[0]?.name ?? '');
  const [notes, setNotes] = useState('');
  const [couponInput, setCouponInput] = useState('');
  const [appliedCoupon, setAppliedCoupon] = useState<{ code: string; discount: number } | null>(null);
  const [couponFeedback, setCouponFeedback] = useState<{ error?: string; ok?: string }>({});
  const [applyingCoupon, setApplyingCoupon] = useState(false);
  const [paymentMethod, setPaymentMethod] = useState<'contact' | 'paystack'>(onlineCheckoutAvailable ? 'paystack' : 'contact');
  const [contactMethod, setContactMethod] = useState<CheckoutContactMethod['key']>(contacts[0]?.key ?? 'whatsapp');
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [submitting, setSubmitting] = useState(false);
  const [contactResult, setContactResult] = useState<ContactResult | null>(null);
  const [copied, setCopied] = useState(false);

  const subtotal = items.reduce((total, item) => total + item.price * item.quantity, 0);
  const selectedDeliveryZone = deliveryZones.find((zone) => zone.name === deliveryZone);
  const baseDeliveryFee = fulfillmentType === 'hostel_delivery' ? Number(selectedDeliveryZone?.fee ?? 0) : 0;
  const qualifiesFreeDelivery = fulfillmentType === 'hostel_delivery'
    && freeDeliveryThreshold !== null
    && freeDeliveryThreshold > 0
    && subtotal >= freeDeliveryThreshold;
  const deliveryFee = qualifiesFreeDelivery ? 0 : baseDeliveryFee;
  const discountAmount = appliedCoupon ? Math.min(subtotal, appliedCoupon.discount) : 0;
  const sellerTotal = Math.max(0, subtotal - discountAmount + deliveryFee);
  const sellerTotalKobo = Math.round(sellerTotal * 100);
  const buyerCommissionWaived = Boolean(auth.user?.hasCommissionFreeWeek);
  const fullCommissionKobo = Math.round(sellerTotalKobo * paystackCommissionPercentage / 100);
  const buyerCommissionKobo = buyerCommissionWaived ? 0 : Math.round(fullCommissionKobo / 2);
  const buyerCommissionPercentage = buyerCommissionWaived ? 0 : paystackCommissionPercentage / 2;
  const commissionAmount = paymentMethod === 'paystack' ? buyerCommissionKobo / 100 : 0;
  const total = (sellerTotalKobo + (paymentMethod === 'paystack' ? buyerCommissionKobo : 0)) / 100;
  const paystackDescription = !onlineCheckoutAvailable
    ? onlineCheckoutMessage || `Online checkout is not configured for ${isStandalone ? 'this seller' : 'this shop'} yet.`
    : buyerCommissionWaived
      ? 'Buyer VAT waived during your active commission-free week!'
      : buyerCommissionPercentage > 0
        ? `Includes your ${formatPercent(buyerCommissionPercentage)}% buyer fee (VAT: ${formatNaira(buyerCommissionKobo / 100)}) added to the online checkout total.`
        : 'Secure card, bank transfer, or USSD checkout.';

  async function applyCouponCode() {
    const trimmed = couponInput.trim().toUpperCase();
    if (!trimmed) return;
    setApplyingCoupon(true);
    setCouponFeedback({});
    try {
      const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
      const response = await fetch(`/${encodeURIComponent(storeSlug)}/coupons/validate`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        },
        body: JSON.stringify({ code: trimmed, subtotal }),
      });
      if (response.status === 401) {
        window.location.assign(`/login?redirect=${encodeURIComponent(checkoutRedirectUrl ?? `/${storeSlug}/checkout`)}`);
        return;
      }

      const data = await response.json();
      if (!response.ok) {
        const message = data.errors ? Object.values(data.errors).flat()[0] : data.message;
        setAppliedCoupon(null);
        setCouponFeedback({ error: String(message || 'Invalid promo code.') });
        return;
      }
      setAppliedCoupon({ code: data.code, discount: Number(data.discount ?? 0) });
      setCouponInput(data.code);
      setCouponFeedback({ ok: `${data.code} applied (−${formatNaira(Number(data.discount ?? 0))})` });
    } catch {
      setCouponFeedback({ error: 'Could not validate promo code right now.' });
    } finally {
      setApplyingCoupon(false);
    }
  }

  async function submitOrder(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError('');
    setFieldErrors({});

    if (items.length === 0) {
      setError('Add an item to your cart before checking out.');
      return;
    }

    setSubmitting(true);
    try {
      const simpleQuantities = Object.fromEntries(
        items.filter((item) => !item.variantId).map((item) => [item.id, item.quantity]),
      );
      const variantQuantities = Object.fromEntries(
        items.filter((item) => Boolean(item.variantId)).map((item) => [item.variantId as number, item.quantity]),
      );

      const socialNote = formatSocialContactNote(buyerSocialChannel, buyerSocialHandle);
      const combinedNotes = [notes.trim(), socialNote].filter(Boolean).join('\n');

      const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
      const response = await fetch(orderUrl ?? `/${encodeURIComponent(storeSlug)}/orders`, {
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
          fulfillment_type: fulfillmentType,
          delivery_zone: fulfillmentType === 'hostel_delivery' ? deliveryZone : undefined,
          notes: combinedNotes || undefined,
          coupon_code: appliedCoupon?.code || undefined,
          payment_method: paymentMethod,
          contact_method: paymentMethod === 'contact' ? contactMethod : undefined,
          quantities: simpleQuantities,
          variant_quantities: variantQuantities,
        }),
      });
      if (response.status === 401) {
        window.location.assign(`/login?redirect=${encodeURIComponent(checkoutRedirectUrl ?? `/${storeSlug}/checkout`)}`);
        return;
      }

      const data = await response.json();

      if (!response.ok) {
        if (data.errors && typeof data.errors === 'object') {
          const mapped: Record<string, string> = {};
          for (const [key, val] of Object.entries(data.errors as Record<string, unknown>)) {
            const msg = Array.isArray(val) ? val[0] : val;
            if (typeof msg === 'string' && msg) mapped[key] = msg;
          }
          setFieldErrors(mapped);
        }
        const firstFieldError = data.errors ? Object.values(data.errors).flat()[0] : null;
        throw new Error(String(firstFieldError ?? data.message ?? 'We could not place this order. Please try again.'));
      }

      if (data.authorization_url) {
        window.location.assign(data.authorization_url);
        return;
      }

      if (data.confirmation_url) {
        window.location.assign(data.confirmation_url);
        return;
      }

      setContactResult({
        orderNumber: data.order_number,
        method: data.contact_method,
        label: data.contact_label,
        url: data.contact_url,
        summary: data.order_summary,
      });
      onOrderPlaced();
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : 'We could not place this order. Please try again.');
    } finally {
      setSubmitting(false);
    }
  }

  async function copyOrderSummary() {
    if (!contactResult) return;

    try {
      await navigator.clipboard.writeText(contactResult.summary);
      setCopied(true);
    } catch {
      setCopied(false);
      setError('Copy is unavailable in this browser. Select the order summary below and copy it.');
    }
  }

  return (
    <section className="shopfront-checkout" aria-labelledby="checkout-title">
      <div className="shopfront-checkout-heading">
        <div><span className="shopfront-section-kicker">YOUR CART</span><h2 id="checkout-title">Checkout with {storeName}</h2></div>
        {onClose && <button type="button" className="shopfront-checkout-close" onClick={onClose} aria-label="Close checkout"><Icon name="close" size={18} /></button>}
      </div>

      {contactResult ? <div className="shopfront-checkout-result" role="status">
        <span className="shopfront-checkout-result-icon"><Icon name="check" size={19} /></span>
        <h3>Your order is ready</h3>
        <p>Order <b>{contactResult.orderNumber}</b> has been saved. Continue to the seller on {contactResult.label} to confirm it.</p>
        {contactResult.method !== 'whatsapp' && <p className="shopfront-checkout-copy-hint">The order summary is not sent automatically through {contactResult.label}. Copy it first, then paste it into your message.</p>}
        <div className="shopfront-order-summary"><pre>{contactResult.summary}</pre></div>
        <div className="shopfront-checkout-result-actions">
          <button type="button" className="button button-outline" onClick={copyOrderSummary}><Icon name={copied ? 'check' : 'copy'} size={15} />{copied ? 'Copied' : 'Copy order summary'}</button>
          <a className="button button-outline" href={`/orders/${encodeURIComponent(contactResult.orderNumber)}`}><Icon name="truck" size={15} />Track item</a>
          <a className="button button-dark" href={contactResult.url} target="_blank" rel="noopener noreferrer" onClick={() => { if (contactResult.method !== 'whatsapp') void copyOrderSummary(); onContactContinue?.(); }}><Icon name="message" size={15} />Continue to {contactResult.label}</a>
        </div>
      </div> : <>
        <div className="shopfront-checkout-items">
          {items.map((item) => <div className="shopfront-checkout-item" key={`${item.id}-${item.variantId ?? 'base'}`}>
            <div><b>{item.name}{item.variantName ? ` (${item.variantName})` : ''}</b><span>{formatNaira(item.price)} each</span></div>
            <div className="shopfront-quantity-control">
              <button type="button" onClick={() => onQuantityChange(item.id, item.quantity - 1, item.variantId)} aria-label={`Remove one ${item.name}`}>−</button>
              <span>{item.quantity}</span>
              <button type="button" onClick={() => onQuantityChange(item.id, item.quantity + 1, item.variantId)} disabled={item.quantity >= item.stock} aria-label={`Add one ${item.name}`}>+</button>
            </div>
            <b>{formatNaira(item.price * item.quantity)}</b>
          </div>)}
          {items.length === 0 && <p className="shopfront-muted-note">Your cart is empty. Add a product to continue.</p>}
        </div>

        <form className="shopfront-checkout-form" onSubmit={submitOrder}>
          <div className="shopfront-checkout-fields">
            <label>Full name<input value={buyerName} aria-invalid={Boolean(fieldErrors.buyer_name)} aria-describedby={fieldErrors.buyer_name ? 'checkout-buyer-name-error' : undefined} onChange={(event) => setBuyerName(event.target.value)} required maxLength={120} autoComplete="name" />{fieldErrors.buyer_name && <small id="checkout-buyer-name-error" className="shopfront-checkout-error" role="alert">{fieldErrors.buyer_name}</small>}</label>
            <label>Phone number<input name="buyer_phone" {...PHONE_INPUT_PROPS} value={buyerPhone} aria-invalid={Boolean(fieldErrors.buyer_phone)} aria-describedby={fieldErrors.buyer_phone ? 'checkout-buyer-phone-error' : undefined} onChange={(event) => setBuyerPhone(sanitizePhoneInput(event.target.value))} required maxLength={24} />{fieldErrors.buyer_phone && <small id="checkout-buyer-phone-error" className="shopfront-checkout-error" role="alert">{fieldErrors.buyer_phone}</small>}</label>
            {paymentMethod === 'paystack' && <label>Email for payment receipt<input type="email" value={buyerEmail} aria-invalid={Boolean(fieldErrors.buyer_email)} aria-describedby={fieldErrors.buyer_email ? 'checkout-buyer-email-error' : undefined} onChange={(event) => setBuyerEmail(event.target.value)} required maxLength={255} autoComplete="email" />{fieldErrors.buyer_email && <small id="checkout-buyer-email-error" className="shopfront-checkout-error" role="alert">{fieldErrors.buyer_email}</small>}</label>}
          </div>

          <SocialContactInput
            idPrefix="checkout-social"
            label="Preferred social contact for seller follow-up"
            channel={buyerSocialChannel}
            value={buyerSocialHandle}
            onChannelChange={setBuyerSocialChannel}
            onValueChange={setBuyerSocialHandle}
          />

          <fieldset className="shopfront-checkout-options">
            <legend>How should you receive this order?</legend>
            {offersPickup && <label><input type="radio" name="fulfillment" checked={fulfillmentType === 'campus_pickup'} onChange={() => setFulfillmentType('campus_pickup')} /><span><b>Campus pickup</b><small>{pickupLocation || `Arrange pickup with the ${isStandalone ? 'seller' : 'shop'}`}</small></span></label>}
            {offersDelivery && <label><input type="radio" name="fulfillment" checked={fulfillmentType === 'hostel_delivery'} onChange={() => setFulfillmentType('hostel_delivery')} /><span><b>Hostel delivery</b><small>Delivery fees are set by the {isStandalone ? 'seller' : 'shop'}.</small></span></label>}
          </fieldset>

          {fulfillmentType === 'hostel_delivery' && <label className="shopfront-checkout-select">Delivery area
            <select value={deliveryZone} aria-invalid={Boolean(fieldErrors.delivery_zone)} aria-describedby={fieldErrors.delivery_zone ? 'checkout-delivery-zone-error' : undefined} onChange={(event) => setDeliveryZone(event.target.value)} required>
              <option value="">Choose a delivery area</option>
              {deliveryZones.map((zone) => <option value={zone.name} key={zone.name}>{zone.name} · {zone.fee === 0 ? 'Free' : formatNaira(zone.fee)}</option>)}
            </select>
            {fieldErrors.delivery_zone && <small id="checkout-delivery-zone-error" className="shopfront-checkout-error" role="alert">{fieldErrors.delivery_zone}</small>}
          </label>}

          <label className="shopfront-checkout-notes">Order notes (optional)<textarea rows={2} maxLength={500} value={notes} aria-invalid={Boolean(fieldErrors.notes)} aria-describedby={fieldErrors.notes ? 'checkout-notes-error' : undefined} onChange={(event) => setNotes(event.target.value)} placeholder="Add a size, colour, or delivery note" />{fieldErrors.notes && <small id="checkout-notes-error" className="shopfront-checkout-error" role="alert">{fieldErrors.notes}</small>}</label>

          {!(hideCoupons || isStandalone) && (
            <div className="shopfront-coupon-block">
              <label className="shopfront-checkout-notes">
                Promo code (optional)
                <span className="shopfront-coupon-row">
                  <input
                    value={couponInput}
                    aria-invalid={Boolean(couponFeedback.error)}
                    aria-describedby={(couponFeedback.error || couponFeedback.ok) ? 'checkout-coupon-feedback' : undefined}
                    onChange={(e) => setCouponInput(e.target.value.toUpperCase())}
                    placeholder="Enter code"
                    maxLength={40}
                  />
                  <button type="button" className="button button-outline" onClick={() => void applyCouponCode()} disabled={applyingCoupon || !couponInput.trim()}>
                    {applyingCoupon ? 'Checking…' : 'Apply'}
                  </button>
                  {appliedCoupon && (
                    <button
                      type="button"
                      className="button button-outline"
                      onClick={() => { setAppliedCoupon(null); setCouponInput(''); setCouponFeedback({}); }}
                    >
                      Remove
                    </button>
                  )}
                </span>
              </label>
              {couponFeedback.ok && <small id="checkout-coupon-feedback" role="status" aria-live="polite" style={{ color: '#047857' }}>{couponFeedback.ok}</small>}
              {couponFeedback.error && <small id="checkout-coupon-feedback" role="alert" className="shopfront-checkout-error">{couponFeedback.error}</small>}
            </div>
          )}

          <fieldset className="shopfront-checkout-options shopfront-payment-options">
            <legend>Choose how to pay</legend>
            {contacts.length > 0 && <label><input type="radio" name="payment" checked={paymentMethod === 'contact'} onChange={() => setPaymentMethod('contact')} /><span><b>Contact the seller</b><small>Confirm and arrange payment directly through the seller’s selected channel.</small></span></label>}
            {onlineCheckoutEnabled && <label className={!onlineCheckoutAvailable ? 'is-disabled' : ''}><input type="radio" name="payment" checked={paymentMethod === 'paystack'} disabled={!onlineCheckoutAvailable} onChange={() => setPaymentMethod('paystack')} /><span><b>Pay online with Paystack</b><small>{paystackDescription}</small></span></label>}
          </fieldset>

          {paymentMethod === 'contact' && contacts.length > 0 && <fieldset className="shopfront-contact-choice">
            <legend>Contact the seller through</legend>
            <div>{contacts.map((contact) => <label key={contact.key}><input type="radio" name="contact_method" checked={contactMethod === contact.key} onChange={() => setContactMethod(contact.key)} /><span>{contact.label}</span></label>)}</div>
          </fieldset>}

          <div className="shopfront-checkout-total"><span>Items</span><b>{formatNaira(subtotal)}</b></div>
          {discountAmount > 0 && (
            <div className="shopfront-checkout-total"><span>Discount ({appliedCoupon?.code})</span><b>−{formatNaira(discountAmount)}</b></div>
          )}
          {fulfillmentType === 'hostel_delivery' && (
            <div className="shopfront-checkout-total">
              <span>{qualifiesFreeDelivery ? 'Delivery (Free threshold reached)' : 'Delivery'}</span>
              <b>{formatNaira(deliveryFee)}</b>
            </div>
          )}
          {paymentMethod === 'paystack' && commissionAmount > 0 && <div className="shopfront-checkout-total"><span>VAT ({formatPercent(buyerCommissionPercentage)}%)</span><b>{formatNaira(commissionAmount)}</b></div>}
          <div className="shopfront-checkout-total is-grand-total"><span>Total</span><b>{formatNaira(total)}</b></div>
          {error && <p className="shopfront-checkout-error" role="alert">{error}</p>}
          <button className="button button-dark shopfront-checkout-submit" type="submit" disabled={submitting || items.length === 0 || (paymentMethod === 'contact' && contacts.length === 0) || (paymentMethod === 'paystack' && !onlineCheckoutAvailable)}>
            <Icon name={paymentMethod === 'paystack' ? 'lock' : 'message'} size={16} />
            {submitting ? 'Preparing checkout…' : paymentMethod === 'paystack' ? `Continue to Paystack · ${formatNaira(total)}` : 'Place order and contact seller'}
          </button>
          <p className="terms-note" style={{ marginTop: 8 }}>
            By placing this order, you agree to our <a href="/terms">Terms</a> and <a href="/refund-policy">Refund &amp; Dispute Policy</a>.
          </p>
        </form>
      </>}
    </section>
  );
}
