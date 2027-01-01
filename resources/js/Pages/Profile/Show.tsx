import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { formatDate, formatNaira } from '../../lib/format';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../../lib/phoneInput';

type ProfileData = {
  name: string; email: string; phone: string | null; whatsappNumber: string | null; telegramHandle?: string | null; snapchatHandle?: string | null; instagramHandle?: string | null; tiktokHandle?: string | null; telegramChatId: string | null; studentId: string | null; role: string;
  billingHostel: string | null; billingRoom: string | null;
  notifyOrderUpdates: boolean; notifySellerOrders: boolean; notifyLowStock: boolean; notifyWhatsapp: boolean; notifyTelegram: boolean;
};
type OrderActivity = {
  id: number; orderNumber: string; storeName: string; storeSlug: string | null; storeActive: boolean; status: string; paymentStatus: string;
  paymentMethod: string; total: number; createdAt: string | null; items: { name: string; quantity: number }[];
};
type PageLink = { url: string | null; label: string; active: boolean };
type OrdersPage = { data: OrderActivity[]; links: PageLink[]; current_page: number; last_page: number; total: number };
type Shop = { id: number; name: string; slug: string; status: string; isActive: boolean };
type ReferralSummary = {
  code: string;
  shareUrl: string;
  totalReferred: number;
  rewardedCount: number;
  maxReferrals?: number;
  remainingReferrals?: number;
  isPaidPlanMember: boolean;
  hasActivePromoOrTrial?: boolean;
  commissionFreeUntil: string | null;
  nextSubscriptionDiscountPercent: number;
  referralDiscountCredits?: number;
  recent: { id: number; referredName: string; status: string; rewardType: string | null; rewardNote: string | null; createdAt: string | null }[];
};
type Props = { profile: ProfileData; orders: OrdersPage; shops: Shop[]; campusZones: string[]; referral?: ReferralSummary };
type AccountData = { name: string; email: string; current_password: string; phone: string; student_id: string; whatsapp_number: string; telegram_handle: string; snapchat_handle: string; instagram_handle: string; tiktok_handle: string };
type BillingData = { billing_hostel: string; billing_room: string };
type PasswordData = { current_password: string; password: string; password_confirmation: string };

function readableStatus(value: string) {
  return value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

export default function Show({ profile, orders, shops, campusZones, referral }: Props) {
  const [copiedRef, setCopiedRef] = useState(false);
  const account = useForm<AccountData>({
    name: profile.name,
    email: profile.email,
    current_password: '',
    phone: profile.phone ?? '',
    student_id: profile.studentId ?? '',
    whatsapp_number: profile.whatsappNumber ?? '',
    telegram_handle: profile.telegramHandle ?? '',
    snapchat_handle: profile.snapchatHandle ?? '',
    instagram_handle: profile.instagramHandle ?? '',
    tiktok_handle: profile.tiktokHandle ?? '',
  });
  const billing = useForm<BillingData>({
    billing_hostel: profile.billingHostel ?? '', billing_room: profile.billingRoom ?? '',
  });
  const password = useForm<PasswordData>({ current_password: '', password: '', password_confirmation: '' });
  const notifications = useForm({
    notify_order_updates: profile.notifyOrderUpdates,
    notify_seller_orders: profile.notifySellerOrders,
    notify_low_stock: profile.notifyLowStock,
    notify_whatsapp: profile.notifyWhatsapp,
    notify_telegram: profile.notifyTelegram,
    whatsapp_number: profile.whatsappNumber ?? '',
    telegram_chat_id: profile.telegramChatId ?? '',
  });
  const roleLabel = profile.role === 'vendor' ? 'Seller account' : 'Buyer account';

  const emailChanged = account.data.email.trim().toLowerCase() !== profile.email.toLowerCase();
  const saveAccount = (event: FormEvent) => {
    event.preventDefault();
    account.put('/profile', { preserveScroll: true, onSuccess: () => account.setData('current_password', '') });
  };
  const saveBilling = (event: FormEvent) => { event.preventDefault(); billing.put('/profile/billing', { preserveScroll: true }); };
  const savePassword = (event: FormEvent) => { event.preventDefault(); password.put('/profile/password', { preserveScroll: true, onSuccess: () => password.reset() }); };
  const saveNotifications = (event: FormEvent) => { event.preventDefault(); notifications.put('/profile/notifications', { preserveScroll: true }); };

  return <SiteLayout title="Your profile" headerVariant="profile">
    <section className="account-page">
      <div className="account-shell">
        <header className="account-heading"><div><span className="eyebrow">CAMPUS STORE ACCOUNT</span><h1>Your profile</h1><p>Manage your account, billing details, shops, and order activity.</p></div><span className="account-role-pill">{roleLabel}</span></header>

        <div className="account-overview-stats"><article><span>Orders placed</span><strong>{orders.total}</strong></article><article><span>Your shops</span><strong>{shops.length}</strong></article><article><span>Account type</span><strong>{profile.role === 'vendor' ? 'Seller' : 'Buyer'}</strong></article></div>

        <div className="account-content-grid">
          <aside className="account-sidebar">
            <div className="account-identity"><span className="account-avatar">{profile.name.trim().slice(0, 1).toUpperCase()}</span><strong>{profile.name}</strong><small>{profile.email}</small></div>
            <nav aria-label="Profile sections"><a href="#account-details">Account details</a><a href="#billing-details">Billing information</a>{referral && <a href="#referrals">Referrals &amp; rewards</a>}<a href="#notifications">Notifications</a><a href="#security">Password & security</a><a href="#activity">Order activity</a><Link href="/subscriptions">Manage subscription</Link><Link href="/redeem-code">Redeem promo code</Link><Link href="/orders">Order tracking</Link><Link href="/favorites">Saved favorites</Link></nav>
            {shops.length > 0 && <div className="account-shops"><h2>Your shops</h2>{shops.map((shop) => <Link href={shop.isActive && shop.status === 'active' ? `/${encodeURIComponent(shop.slug)}` : `/seller-admin?store=${encodeURIComponent(shop.slug)}`} key={shop.id}><span><b>{shop.name}</b><small>{readableStatus(shop.status)}</small></span><Icon name="arrow-up-right" size={15} /></Link>)}</div>}
            {profile.role === 'vendor' && shops.length === 0 && <div className="account-shop-prompt"><b>Selling without a shop?</b><p>List up to 5 individual items directly at a 20% split commission or open a shop anytime.</p><Link href="/sell">Manage direct listings <Icon name="arrow-right" size={14} /></Link></div>}
          </aside>

          <div className="account-panels">
            <section className="account-panel" id="account-details"><div className="account-panel-heading"><span className="account-panel-icon"><Icon name="user" size={18} /></span><div><h2>Account details</h2><p>Your contact information and Campus Store identity.</p></div></div>
              <form className="account-form-grid" onSubmit={saveAccount}>
                <label>Full name<input value={account.data.name} aria-invalid={Boolean(account.errors.name)} aria-describedby={account.errors.name ? 'profile-name-error' : undefined} onChange={(event) => account.setData('name', event.target.value)} autoComplete="name" required maxLength={255} />{account.errors.name && <small id="profile-name-error" className="account-field-error" role="alert">{account.errors.name}</small>}</label>
                <label>Email address<input type="email" value={account.data.email} aria-invalid={Boolean(account.errors.email)} aria-describedby={account.errors.email ? 'profile-email-error' : undefined} onChange={(event) => account.setData('email', event.target.value)} autoComplete="email" required maxLength={255} />{account.errors.email && <small id="profile-email-error" className="account-field-error" role="alert">{account.errors.email}</small>}</label>
                {emailChanged && (
                  <label className="account-form-wide">Current password <span>(required to change your email)</span><input type="password" value={account.data.current_password} aria-invalid={Boolean(account.errors.current_password)} aria-describedby={account.errors.current_password ? 'profile-email-password-error' : undefined} onChange={(event) => account.setData('current_password', event.target.value)} autoComplete="current-password" required />{account.errors.current_password && <small id="profile-email-password-error" className="account-field-error" role="alert">{account.errors.current_password}</small>}</label>
                )}
                <label>Phone number<input name="phone" {...PHONE_INPUT_PROPS} value={account.data.phone} aria-invalid={Boolean(account.errors.phone)} aria-describedby={account.errors.phone ? 'profile-phone-error' : undefined} onChange={(event) => account.setData('phone', sanitizePhoneInput(event.target.value))} maxLength={24} />{account.errors.phone && <small id="profile-phone-error" className="account-field-error" role="alert">{account.errors.phone}</small>}</label>
                <label>Matric/Reg No. <span>(optional)</span><input value={account.data.student_id} aria-invalid={Boolean(account.errors.student_id)} aria-describedby={account.errors.student_id ? 'profile-student-id-error' : undefined} onChange={(event) => account.setData('student_id', event.target.value)} placeholder="25XX00000/2X0XXXX" autoComplete="off" maxLength={50} />{account.errors.student_id && <small id="profile-student-id-error" className="account-field-error" role="alert">{account.errors.student_id}</small>}</label>
                <label>WhatsApp number <span>(optional)</span><input name="whatsapp_number" {...PHONE_INPUT_PROPS} value={account.data.whatsapp_number} onChange={(event) => account.setData('whatsapp_number', sanitizePhoneInput(event.target.value))} placeholder="+234 800 000 0000" maxLength={24} /></label>
                <label>Telegram handle <span>(optional)</span><input value={account.data.telegram_handle} onChange={(event) => account.setData('telegram_handle', event.target.value)} placeholder="@username" maxLength={80} /></label>
                <label>Snapchat username <span>(optional)</span><input value={account.data.snapchat_handle} onChange={(event) => account.setData('snapchat_handle', event.target.value)} placeholder="username" maxLength={80} /></label>
                <label>Instagram handle <span>(optional)</span><input value={account.data.instagram_handle} onChange={(event) => account.setData('instagram_handle', event.target.value)} placeholder="@username" maxLength={80} /></label>
                <label>TikTok handle <span>(optional)</span><input value={account.data.tiktok_handle} onChange={(event) => account.setData('tiktok_handle', event.target.value)} placeholder="@username" maxLength={80} /></label>
                <div className="account-form-actions"><button className="button button-dark" type="submit" disabled={account.processing}>{account.processing ? 'Saving…' : 'Save account details'}</button></div>
              </form>
            </section>

            <section className="account-panel" id="billing-details"><div className="account-panel-heading"><span className="account-panel-icon"><Icon name="wallet" size={18} /></span><div><h2>Billing information</h2><p>Add your hostel and room details for campus billing and delivery records.</p></div></div>
              <form className="account-form-grid" onSubmit={saveBilling}>
                <label>Hostel / hall<select value={billing.data.billing_hostel} aria-invalid={Boolean(billing.errors.billing_hostel)} aria-describedby={billing.errors.billing_hostel ? 'profile-hostel-error' : undefined} onChange={(event) => billing.setData('billing_hostel', event.target.value)}><option value="">Choose your hostel</option>{campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}</select>{billing.errors.billing_hostel && <small id="profile-hostel-error" className="account-field-error" role="alert">{billing.errors.billing_hostel}</small>}</label>
                <label>Room number <span>(optional)</span><input value={billing.data.billing_room} aria-invalid={Boolean(billing.errors.billing_room)} aria-describedby={billing.errors.billing_room ? 'profile-room-error' : undefined} onChange={(event) => billing.setData('billing_room', event.target.value)} maxLength={40} placeholder="e.g. A204" />{billing.errors.billing_room && <small id="profile-room-error" className="account-field-error" role="alert">{billing.errors.billing_room}</small>}</label>
                <div className="account-form-actions"><button className="button button-dark" type="submit" disabled={billing.processing}>{billing.processing ? 'Saving…' : 'Save billing information'}</button></div>
              </form>
            </section>

            {referral && (
              <section className="account-panel" id="referrals">
                <div className="account-panel-heading">
                  <span className="account-panel-icon"><Icon name="sparkles" size={18} /></span>
                  <div>
                    <h2>Invite friends &amp; earn rewards</h2>
                    <p>
                      {referral.isPaidPlanMember
                        ? 'Earn 50% off your next due full subscription payment whenever a student joins and verifies with your referral link (up to 3 rewards; multiple rewards queue onto consecutive due full payments, including auto-renewals).'
                        : 'Earn a 7-day commission-free week whenever a student joins and verifies with your referral link (up to 3 rewards).'}
                    </p>
                  </div>
                </div>

                {(referral.commissionFreeUntil || (referral.referralDiscountCredits ?? 0) > 0 || referral.nextSubscriptionDiscountPercent > 0) && (
                  <div className="referral-reward-banner" role="status">
                    <Icon name="shield-check" size={16} />
                    <span>
                      {(referral.referralDiscountCredits ?? 0) > 0
                        ? ((referral.referralDiscountCredits ?? 0) === 1
                            ? `Active referral reward: Your next due full subscription payment${referral.hasActivePromoOrTrial ? ' (after your current trial/promo)' : ''} is 50% off (1 referral reward due).`
                            : `Active referral rewards: Your next ${referral.referralDiscountCredits} due full subscription payments${referral.hasActivePromoOrTrial ? ' (after your current trial/promo)' : ''} are each 50% off (${referral.referralDiscountCredits} referral rewards due).`)
                        : referral.nextSubscriptionDiscountPercent > 0
                          ? `Active reward: ${referral.nextSubscriptionDiscountPercent}% off your next subscription checkout.`
                          : `Active reward: Commission-free week active until ${formatDate(referral.commissionFreeUntil as string)}.`}
                    </span>
                  </div>
                )}

                <div className="referral-share-box">
                  <div>
                    <small>Your referral code</small>
                    <strong className="referral-code-value">{referral.code}</strong>
                  </div>
                  <div className="share-qr-url" title={referral.shareUrl}>{referral.shareUrl}</div>
                  <div className="share-qr-actions">
                    <button
                      type="button"
                      className="button button-dark"
                      onClick={() => {
                        void navigator.clipboard.writeText(referral.shareUrl).then(() => {
                          setCopiedRef(true);
                          window.setTimeout(() => setCopiedRef(false), 2200);
                        });
                      }}
                    >
                      <Icon name={copiedRef ? 'check' : 'copy'} size={15} />
                      {copiedRef ? 'Referral link copied' : 'Copy referral link'}
                    </button>
                  </div>
                </div>

                <div className="account-overview-stats" style={{ marginTop: 14, marginBottom: 0 }}>
                  <article><span>Total invited</span><strong>{referral.totalReferred}</strong></article>
                  <article><span>Rewards used</span><strong>{referral.rewardedCount} / {referral.maxReferrals ?? 3}</strong></article>
                  <article><span>Remaining</span><strong>{referral.remainingReferrals ?? Math.max(0, 3 - referral.rewardedCount)}</strong></article>
                </div>

                {referral.recent.length > 0 && (
                  <div className="buyer-issue-list" style={{ marginTop: 14 }}>
                    <h3>Recent referrals</h3>
                    {referral.recent.map((item) => (
                      <div className="buyer-issue-item" key={item.id}>
                        <strong>{item.referredName} · {readableStatus(item.status)}</strong>
                        {item.rewardNote && <small>{item.rewardNote}</small>}
                      </div>
                    ))}
                  </div>
                )}
              </section>
            )}

            <section className="account-panel" id="notifications"><div className="account-panel-heading"><span className="account-panel-icon"><Icon name="message" size={18} /></span><div><h2>Notification preferences</h2><p>Receive updates via Gmail, WhatsApp, and Telegram (or both when configured).</p></div></div>
              <form className="account-form-grid" onSubmit={saveNotifications}>
                <label>WhatsApp number <span>(optional)</span><input name="whatsapp_number" {...PHONE_INPUT_PROPS} value={notifications.data.whatsapp_number} aria-invalid={Boolean(notifications.errors.whatsapp_number)} aria-describedby={notifications.errors.whatsapp_number ? 'profile-whatsapp-error' : undefined} onChange={(e) => notifications.setData('whatsapp_number', sanitizePhoneInput(e.target.value))} placeholder="+234 800 000 0000" maxLength={24} />{notifications.errors.whatsapp_number && <small id="profile-whatsapp-error" className="account-field-error" role="alert">{notifications.errors.whatsapp_number}</small>}</label>
                <label>Telegram chat ID <span>(optional)</span><input value={notifications.data.telegram_chat_id} aria-invalid={Boolean(notifications.errors.telegram_chat_id)} aria-describedby={notifications.errors.telegram_chat_id ? 'profile-telegram-error' : undefined} onChange={(e) => notifications.setData('telegram_chat_id', e.target.value)} placeholder="e.g. 123456789" />{notifications.errors.telegram_chat_id && <small id="profile-telegram-error" className="account-field-error" role="alert">{notifications.errors.telegram_chat_id}</small>}</label>
                <label className="remember-row"><input type="checkbox" checked={notifications.data.notify_order_updates} onChange={(e) => notifications.setData('notify_order_updates', e.target.checked)} /><span>Order &amp; payment updates</span></label>
                <label className="remember-row"><input type="checkbox" checked={notifications.data.notify_seller_orders} onChange={(e) => notifications.setData('notify_seller_orders', e.target.checked)} /><span>New seller order alerts</span></label>
                <label className="remember-row"><input type="checkbox" checked={notifications.data.notify_low_stock} onChange={(e) => notifications.setData('notify_low_stock', e.target.checked)} /><span>Low-stock inventory alerts</span></label>
                <label className="remember-row"><input type="checkbox" checked={notifications.data.notify_whatsapp} onChange={(e) => notifications.setData('notify_whatsapp', e.target.checked)} /><span>WhatsApp alerts when available</span></label>
                <label className="remember-row"><input type="checkbox" checked={notifications.data.notify_telegram} onChange={(e) => notifications.setData('notify_telegram', e.target.checked)} /><span>Telegram alerts when available</span></label>
                <div className="account-form-actions"><button className="button button-outline" type="submit" disabled={notifications.processing}>{notifications.processing ? 'Saving…' : 'Save preferences'}</button></div>
              </form>
            </section>

            <section className="account-panel" id="security"><div className="account-panel-heading"><span className="account-panel-icon"><Icon name="lock" size={18} /></span><div><h2>Password & security</h2><p>Choose a new password to keep your account secure.</p></div></div>
              <form className="account-form-grid" onSubmit={savePassword}>
                <label>Current password<input type="password" value={password.data.current_password} aria-invalid={Boolean(password.errors.current_password)} aria-describedby={password.errors.current_password ? 'profile-current-password-error' : undefined} onChange={(event) => password.setData('current_password', event.target.value)} autoComplete="current-password" required />{password.errors.current_password && <small id="profile-current-password-error" className="account-field-error" role="alert">{password.errors.current_password}</small>}</label>
                <label>New password<input type="password" value={password.data.password} aria-invalid={Boolean(password.errors.password)} aria-describedby={password.errors.password ? 'profile-new-password-error' : undefined} onChange={(event) => password.setData('password', event.target.value)} autoComplete="new-password" minLength={8} required />{password.errors.password && <small id="profile-new-password-error" className="account-field-error" role="alert">{password.errors.password}</small>}</label>
                <label>Confirm new password<input type="password" value={password.data.password_confirmation} aria-invalid={Boolean(password.errors.password_confirmation)} aria-describedby={password.errors.password_confirmation ? 'profile-confirm-password-error' : undefined} onChange={(event) => password.setData('password_confirmation', event.target.value)} autoComplete="new-password" minLength={8} required />{password.errors.password_confirmation && <small id="profile-confirm-password-error" className="account-field-error" role="alert">{password.errors.password_confirmation}</small>}</label>
                <div className="account-form-actions"><button className="button button-outline" type="submit" disabled={password.processing}>{password.processing ? 'Updating…' : 'Update password'}</button></div>
              </form>
            </section>

            <section className="account-panel account-activity-panel" id="activity"><div className="account-panel-heading"><span className="account-panel-icon"><Icon name="bag" size={18} /></span><div><h2>Order activity</h2><p>Orders placed while signed in are listed here.</p></div></div>
              {orders.data.length > 0 ? <div className="account-order-list">{orders.data.map((order) => <article className="account-order-card" key={order.id}><div className="account-order-top"><div><span className="account-order-number">{order.orderNumber}</span><strong>{order.storeActive && order.storeSlug ? <Link href={`/${encodeURIComponent(order.storeSlug)}`}>{order.storeName}</Link> : order.storeName}</strong></div><span className={`account-order-status account-order-status--${order.status}`}>{readableStatus(order.status)}</span></div><div className="account-order-meta"><span>{order.createdAt ? formatDate(order.createdAt) : 'Date unavailable'}</span><span>{readableStatus(order.paymentStatus || order.paymentMethod)}</span></div><div className="account-order-bottom"><span>{order.items.map((item) => `${item.quantity}× ${item.name}`).join(' · ')}</span><strong>{formatNaira(order.total)}</strong></div>{order.storeActive && order.storeSlug && <Link className="account-order-link" href={`/${encodeURIComponent(order.storeSlug)}/orders/${encodeURIComponent(order.orderNumber)}`}>View order details <Icon name="arrow-right" size={14} /></Link>}</article>)}</div> : <div className="account-empty-activity"><span><Icon name="bag" size={20} /></span><b>No orders to show yet</b><p>Your signed-in orders will appear here after checkout.</p><Link href="/explore">Explore campus shops <Icon name="arrow-right" size={14} /></Link></div>}
              {orders.last_page > 1 && <nav className="account-pagination" aria-label="Order activity pages">{orders.links.map((link, index) => link.url ? <Link key={`${link.label}-${index}`} href={link.url} preserveScroll className={link.active ? 'is-active' : ''} aria-current={link.active ? 'page' : undefined}>{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link> : <span key={`${link.label}-${index}`} className="is-disabled" aria-disabled="true">{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</span>)}</nav>}
            </section>
          </div>
        </div>
      </div>
    </section>
  </SiteLayout>;
}
