import { formatDate } from '../lib/format';
import type { MouseEvent as ReactMouseEvent, PropsWithChildren, ReactNode } from 'react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import Icon from './Icon';
import NotificationBell from './NotificationBell';
import { useDialogFocus } from '../lib/useDialogFocus';
import type { SharedProps } from '../types';

export type AdminStore = {
  id: number;
  name: string;
  slug: string;
  status: string;
  isActive: boolean;
  isDemo?: boolean;
  verificationStatus: string;
  billingTier?: 'basic' | 'paid' | 'free';
  productsCount: number;
  ordersCount: number;
};

export type ActiveAdminStore = Pick<AdminStore, 'id' | 'name' | 'slug' | 'status' | 'isActive' | 'isDemo' | 'verificationStatus'> & {
  billingTier: 'basic' | 'paid' | 'free';
  category: string;
  tagline: string | null;
  subcategories: string[];
  logoUrl: string | null;
  canUseQrCodes?: boolean;
  productsCount: number;
  ordersCount: number;
};

export type SubscriptionGraceInfo = {
  endsAt: string;
  daysRemaining: number;
  previousTier: 'pro' | 'basic';
  hasArchivedProDesign: boolean;
};

type Props = PropsWithChildren<{
  title: string;
  active: string;
  stores: AdminStore[];
  activeStore: ActiveAdminStore;
  subscriptionGrace?: SubscriptionGraceInfo | null;
  actions?: ReactNode;
}>;

const navGroups = [
  { label: 'Workspace', links: [
    { key: 'home', label: 'Home', href: '/seller-admin', icon: 'home' },
    { key: 'orders', label: 'Orders', href: '/seller-admin/orders', icon: 'bag' },
    { key: 'products', label: 'Products', href: '/seller-admin/products', icon: 'box' },
    { key: 'inventory', label: 'Inventory', href: '/seller-admin/inventory', icon: 'package' },
    { key: 'customers', label: 'Customers', href: '/seller-admin/customers', icon: 'users' },
    { key: 'analytics', label: 'Analytics', href: '/seller-admin/analytics', icon: 'chart' },
    { key: 'payouts', label: 'Payouts', href: '/seller-admin/payouts', icon: 'wallet' },
    { key: 'coupons', label: 'Promo codes', href: '/seller-admin/coupons', icon: 'sparkles' },
    { key: 'bookings', label: 'Bookings', href: '/seller-admin/bookings', icon: 'message' },
  ] },
  { label: 'Sales channels', links: [
    { key: 'design', label: 'Shop editor', href: '/seller-admin/design', icon: 'store' },
    { key: 'qr-codes', label: 'QR codes', href: '/seller-admin/qr-codes', icon: 'qr-code' },
  ] },
  { label: 'Manage', links: [
    { key: 'plan', label: 'Plans & billing', href: '/seller-plan', icon: 'sparkles' },
    { key: 'settings', label: 'Settings', href: '/seller-admin/settings', icon: 'settings' },
  ] },
];

const shortcuts = navGroups.flatMap((group) => group.links);

export default function AdminLayout({ title, active, stores, activeStore, subscriptionGrace: subscriptionGraceProp, actions, children }: Props) {
  const { auth, flash, errors, subscriptionGrace: sharedGrace } = usePage<SharedProps & { subscriptionGrace?: SubscriptionGraceInfo | null }>().props;
  const subscriptionGrace = subscriptionGraceProp ?? sharedGrace ?? null;
  const [searchOpen, setSearchOpen] = useState(false);
  const [search, setSearch] = useState('');
  const [mobileOpen, setMobileOpen] = useState(false);
  const commandDialogRef = useRef<HTMLElement | null>(null);
  const commandInputRef = useRef<HTMLInputElement | null>(null);
  const searchTriggerRef = useRef<HTMLButtonElement | null>(null);
  const mobileMenuBtnRef = useRef<HTMLButtonElement | null>(null);
  const sidebarCloseBtnRef = useRef<HTMLButtonElement | null>(null);
  const wasMobileOpenRef = useRef(false);
  const baseUrl = typeof window === 'undefined' ? '/seller-admin' : window.location.pathname;
  const results = useMemo(() => shortcuts.filter((item) => item.label.toLowerCase().includes(search.toLowerCase())), [search]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        setSearchOpen(true);
      }
      if (event.key === 'Escape') {
        setSearchOpen(false);
        setMobileOpen(false);
      }
    };
    const onOpen = () => setSearchOpen(true);
    window.addEventListener('keydown', onKey);
    window.addEventListener('seller-admin:search', onOpen);
    return () => {
      window.removeEventListener('keydown', onKey);
      window.removeEventListener('seller-admin:search', onOpen);
    };
  }, []);

  useDialogFocus(searchOpen, commandDialogRef, () => setSearchOpen(false), commandInputRef);

  useEffect(() => {
    if (!mobileOpen) {
      if (wasMobileOpenRef.current) {
        wasMobileOpenRef.current = false;
        mobileMenuBtnRef.current?.focus();
      }
      return;
    }
    wasMobileOpenRef.current = true;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    sidebarCloseBtnRef.current?.focus();
    return () => {
      document.body.style.overflow = previousOverflow;
    };
  }, [mobileOpen]);

  const storeHref = (href: string) => `${href}?store=${encodeURIComponent(activeStore.slug)}`;
  const planHref = `/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`;
  const openShopEditor = (event: ReactMouseEvent<HTMLAnchorElement>) => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    setMobileOpen(false);
    if (window.innerWidth <= 1024) {
      window.location.assign(storeHref('/seller-admin/design'));
      return;
    }
    const width = Math.max(800, Math.min(1800, window.screen.availWidth || 1200));
    const height = Math.max(600, Math.min(1200, window.screen.availHeight || 800));
    const popup = window.open(
      storeHref('/seller-admin/design'),
      `campus-store-editor-${activeStore.id}`,
      `popup=yes,width=${width},height=${height},left=0,top=0,resizable=yes,scrollbars=yes`,
    );
    if (!popup) window.location.assign(storeHref('/seller-admin/design'));
    else popup.focus();
  };
  const isDemo = Boolean(activeStore.isDemo);
  const isPlatformAdmin = auth.user?.role === 'admin';
  const showGraceBanner = Boolean(subscriptionGrace && !isDemo);
  const formattedGraceDate = useMemo(() => {
    if (!subscriptionGrace?.endsAt) return null;
    const parsed = new Date(subscriptionGrace.endsAt);
    if (Number.isNaN(parsed.getTime())) return null;
    return formatDate(parsed);
  }, [subscriptionGrace?.endsAt]);
  const isLive = !isDemo && activeStore.isActive && activeStore.status === 'active';
  const isUnpublished = !isDemo && !isLive;
  const storefrontUrl = isUnpublished
    ? `/${encodeURIComponent(activeStore.slug)}?preview_draft=1`
    : `/${encodeURIComponent(activeStore.slug)}`;
  const statusLabel = isDemo
    ? 'Demo · Hidden'
    : activeStore.status === 'draft' || !activeStore.isActive
      ? 'Not published'
      : 'Pending review';

  return (
    <div className="admin-shell">
      <a className="skip-link" href="#main-content">Skip to main content</a>
      <Head title={`${title} · ${activeStore.name}`}>
        <meta name="theme-color" content="#111827" />
      </Head>
      <button className={`admin-mobile-scrim${mobileOpen ? ' is-visible' : ''}`} aria-label="Close navigation" onClick={() => setMobileOpen(false)} />
      <aside className={`admin-sidebar${mobileOpen ? ' is-open' : ''}`}>
        <div className="admin-sidebar-head">
          <Link className="admin-brand" href="/seller-admin">
            <img src="/images/campus-store-logo.png" alt="" />
            <span><strong>Campus Store</strong><small>Seller workspace</small></span>
          </Link>
          <button ref={sidebarCloseBtnRef} type="button" className="admin-sidebar-close" aria-label="Close navigation" onClick={() => setMobileOpen(false)}>
            <Icon name="close" size={18} />
          </button>
        </div>

        <label className="admin-store-switcher-label" htmlFor="admin-store-switcher">Your shop</label>
        <div className="admin-store-switcher-wrap">
          {activeStore.logoUrl ? <img className="admin-store-avatar" src={activeStore.logoUrl} alt="" /> : <span className="admin-store-avatar admin-store-avatar--placeholder">{activeStore.name.slice(0, 1).toUpperCase()}</span>}
          <select id="admin-store-switcher" value={activeStore.slug} onChange={(event) => router.visit(`${baseUrl}?store=${encodeURIComponent(event.target.value)}`)} aria-label="Choose a shop">
            {stores.map((store) => <option key={store.id} value={store.slug}>{store.name}</option>)}
          </select>
          <span className="admin-chevron" aria-hidden="true">⌄</span>
        </div>

        <nav className="admin-nav" aria-label="Seller admin">
          {navGroups.map((group) => <section className="admin-nav-group" key={group.label}>
            <div className="admin-nav-label">{group.label}</div>
            {group.links
              .filter((item) => !(isPlatformAdmin && isDemo && item.key === 'plan'))
              .map((item) => item.key === 'design' && activeStore.billingTier === 'paid' ? <a key={item.key} className={`admin-nav-link${active === item.key ? ' is-active' : ''}`} aria-current={active === item.key ? 'page' : undefined} href={storeHref(item.href)} onClick={openShopEditor}>
                <Icon name={item.icon as never} size={18} /><span>{activeStore.billingTier === 'paid' ? item.label : 'Store appearance'}</span>
              </a> : <Link key={item.key} className={`admin-nav-link${active === item.key ? ' is-active' : ''}`} aria-current={active === item.key ? 'page' : undefined} href={item.key === 'plan' ? planHref : storeHref(item.href)} onClick={() => setMobileOpen(false)}>
                <Icon name={item.icon as never} size={18} /><span>{item.key === 'design' && activeStore.billingTier !== 'paid' ? 'Store appearance' : item.key === 'plan' && showGraceBanner ? 'Renew subscription' : item.key === 'plan' && activeStore.billingTier !== 'paid' ? 'Upgrade to Pro' : item.label}</span>
                {item.key === 'orders' && stores.length > 0 && activeStore.ordersCount > 0 && <small>{activeStore.ordersCount}</small>}
                {item.key === 'qr-codes' && activeStore.canUseQrCodes === false && <small>Pro</small>}
              </Link>)}
          </section>)}
        </nav>

        <div className="admin-sidebar-bottom">
          {isPlatformAdmin && (
            <Link className="admin-nav-link" href="/admin"><Icon name="shield-check" size={18} /><span>Platform Admin</span></Link>
          )}
          <a className="admin-nav-link" href={storefrontUrl} target="_blank" rel="noreferrer"><Icon name="external" size={18} /><span>{isDemo ? 'Preview demo store' : isUnpublished ? 'Preview draft' : 'View storefront'}</span></a>
          {!isPlatformAdmin && (
            <Link className="admin-nav-link" href="/stores/create?new=1"><Icon name="plus" size={18} /><span>Open another shop</span></Link>
          )}
          <div className="admin-account">
            <span className="admin-account-avatar">{(auth.user?.name ?? 'S').slice(0, 1).toUpperCase()}</span>
            <Link className="admin-account-copy" href="/profile"><strong>{auth.user?.name ?? 'Seller account'}</strong><small>Profile & account</small></Link>
            <button type="button" className="admin-account-menu" aria-label="Log out" title="Log out" onClick={() => router.post('/logout')}><span aria-hidden="true">↗</span></button>
          </div>
        </div>
      </aside>

      <main id="main-content" tabIndex={-1} className="admin-main">
        <header className="admin-topbar">
          <button ref={mobileMenuBtnRef} className="admin-mobile-menu" type="button" aria-label="Open navigation" aria-expanded={mobileOpen} onClick={() => setMobileOpen(true)}><Icon name="menu" size={21} /></button>
          <button ref={searchTriggerRef} className="admin-command-trigger" type="button" onClick={() => setSearchOpen(true)}><Icon name="search" size={17} /><span>Search workspace</span><kbd>Ctrl K</kbd></button>
          <div className="admin-topbar-actions"><NotificationBell /><span className={`admin-status-pill ${showGraceBanner ? 'is-demo' : 'is-live'}`}><Icon name={showGraceBanner ? 'lock' : activeStore.billingTier === 'paid' ? 'sparkles' : 'store'} size={13} />{showGraceBanner && subscriptionGrace ? `Basic · Grace (${subscriptionGrace.daysRemaining}d left)` : activeStore.billingTier === 'paid' ? 'Pro' : 'Basic'}</span><span className={`admin-status-pill ${isDemo ? 'is-demo' : isLive ? 'is-live' : 'is-draft'}`}><i />{isDemo ? 'Demo · Hidden' : isLive ? 'Live' : statusLabel}</span><a className="admin-view-link" href={storefrontUrl} target="_blank" rel="noreferrer">{isDemo ? 'Preview demo' : isUnpublished ? 'Preview draft' : 'View store'} <Icon name="external" size={15} /></a></div>
        </header>

        <div className="admin-page-wrap">
          {isDemo && (
            <div className="admin-demo-banner" role="status">
              <div className="admin-demo-banner-copy">
                <Icon name="shield-check" size={16} />
                <span><strong>Admin testing sandbox:</strong> This demo shop and its products are hidden from the public marketplace and return 404 to non-admin visitors.</span>
              </div>
              {isPlatformAdmin && (
                <Link className="admin-button admin-button--outline" href="/admin">Back to Platform Admin</Link>
              )}
            </div>
          )}
          {isUnpublished && (
            <div className="admin-unpublished-banner" role="status">
              <div className="admin-unpublished-banner-copy">
                <Icon name="store" size={16} />
                <span><strong>Not published:</strong> Your shop is not live on the marketplace yet. Finish onboarding whenever you are ready to publish it.</span>
              </div>
              <Link className="admin-button admin-button--primary" href="/stores/create">Finish shop setup</Link>
            </div>
          )}
          {showGraceBanner && subscriptionGrace && (
            <div className="admin-grace-banner" role="alert">
              <div className="admin-grace-banner-copy">
                <Icon name="lock" size={17} />
                <div>
                  <strong>
                    Missed payment - {subscriptionGrace.daysRemaining} {subscriptionGrace.daysRemaining === 1 ? 'day' : 'days'} remaining before your shop is locked
                  </strong>
                  <p>
                    Your shop has been reverted to the <b>Basic tier</b>{formattedGraceDate ? ` until ${formattedGraceDate}` : ' for 7 days'}.
                    {subscriptionGrace.hasArchivedProDesign
                      ? ' Custom Store Editor designs have been safely archived (your logos, banners, images, and Basic accent color remain active) and will be restored when you renew Pro.'
                      : ' Your logos, banners, images, and Basic accent color remain active.'}{' '}
                    Renew or select a plan before the grace week ends, or your shop will be locked and hidden from buyers while your products remain purchasable as individual items.
                  </p>
                </div>
              </div>
              <Link className="admin-button admin-button--primary" href={planHref}>Renew or choose plan</Link>
            </div>
          )}
          <div className="admin-page-heading">
            <div><div className="admin-eyebrow">{activeStore.name}</div><h1>{title}</h1></div>
            {actions && <div className="admin-heading-actions">{actions}</div>}
          </div>
          {flash.status && <div className="admin-flash" role="status"><Icon name="check" size={16} /><span>{flash.status}</span></div>}
          {errors?.status && <div className="admin-flash admin-flash--error" role="alert"><Icon name="close" size={16} /><span>{Array.isArray(errors.status) ? errors.status[0] : errors.status}</span></div>}
          {children}
        </div>
      </main>

      {searchOpen && <div className="admin-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setSearchOpen(false); }}>
        <section ref={commandDialogRef} className="admin-command-dialog" role="dialog" aria-modal="true" aria-label="Search seller workspace">
          <div className="admin-command-input"><Icon name="search" size={19} /><input ref={commandInputRef} placeholder="Search pages and actions…" value={search} onChange={(event) => setSearch(event.target.value)} /><kbd>ESC</kbd></div>
          <div className="admin-command-results">{results.length ? results.map((item) => item.key === 'design' ? <a key={item.key} href={storeHref(item.href)} onClick={(event) => { setSearchOpen(false); openShopEditor(event); }}><Icon name={item.icon as never} size={17} /><span>{item.label}</span><span className="admin-command-enter" aria-hidden="true">↗</span></a> : <Link key={item.key} href={storeHref(item.href)} onClick={() => setSearchOpen(false)}><Icon name={item.icon as never} size={17} /><span>{item.label}</span><span className="admin-command-enter" aria-hidden="true">↵</span></Link>) : <p>No matching pages.</p>}</div>
        </section>
      </div>}
    </div>
  );
}
