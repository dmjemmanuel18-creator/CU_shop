import type { PropsWithChildren, ReactNode } from 'react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import Icon from './Icon';
import NotificationBell from './NotificationBell';
import { useDialogFocus } from '../lib/useDialogFocus';
import { formatPercent } from '../lib/format';
import type { SharedProps } from '../types';

export type DirectWorkspaceMeta = {
  sellerName: string;
  sellerEmail: string;
  commissionPercentage: number;
  freeCommissionPercentage: number;
  freeListingLimit: number;
  plusPrice: number;
  productsCount: number;
  ordersCount: number;
  verified: boolean;
  verificationStatus: string;
  hasShopAccess: boolean;
  hasLockedStore: boolean;
  nextPaymentAt: string | null;
  grace: {
    endsAt: string;
    daysRemaining: number;
  } | null;
};

type Props = PropsWithChildren<{
  title: string;
  active: 'home' | 'products' | 'orders' | 'payouts' | 'verification' | 'settings';
  workspace: DirectWorkspaceMeta;
  actions?: ReactNode;
}>;

const navGroups = [
  {
    label: 'Workspace',
    links: [
      { key: 'home', label: 'Home', href: '/direct-admin', icon: 'home' },
      { key: 'orders', label: 'Orders', href: '/direct-admin/orders', icon: 'bag' },
      { key: 'products', label: 'Listings', href: '/direct-admin/products', icon: 'box' },
      { key: 'payouts', label: 'Payouts', href: '/direct-admin/payouts', icon: 'wallet' },
    ],
  },
  {
    label: 'Trust & Plan',
    links: [
      { key: 'verification', label: 'Verification', href: '/direct-admin/verification', icon: 'shield-check' },
      { key: 'plan', label: 'Plans & billing', href: '/seller-plan?mode=direct&from=sell', icon: 'sparkles' },
    ],
  },
  {
    label: 'Manage',
    links: [
      { key: 'settings', label: 'Settings', href: '/direct-admin/settings', icon: 'settings' },
    ],
  },
];

const shortcuts = navGroups.flatMap((group) => group.links);

export default function DirectAdminLayout({ title, active, workspace, actions, children }: Props) {
  const { auth, flash, errors } = usePage<SharedProps>().props;
  const [searchOpen, setSearchOpen] = useState(false);
  const [search, setSearch] = useState('');
  const [mobileOpen, setMobileOpen] = useState(false);
  const commandDialogRef = useRef<HTMLElement | null>(null);
  const commandInputRef = useRef<HTMLInputElement | null>(null);
  const searchTriggerRef = useRef<HTMLButtonElement | null>(null);
  const mobileMenuBtnRef = useRef<HTMLButtonElement | null>(null);
  const sidebarCloseBtnRef = useRef<HTMLButtonElement | null>(null);
  const wasMobileOpenRef = useRef(false);

  const results = useMemo(
    () => shortcuts.filter((item) => item.label.toLowerCase().includes(search.toLowerCase())),
    [search],
  );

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
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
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

  const formattedGraceDate = useMemo(() => {
    if (!workspace.grace?.endsAt) return null;
    const parsed = new Date(workspace.grace.endsAt);
    if (Number.isNaN(parsed.getTime())) return null;
    return parsed.toLocaleDateString('en-NG', { month: 'short', day: 'numeric', year: 'numeric' });
  }, [workspace.grace?.endsAt]);

  const isPlatformAdmin = auth.user?.role === 'admin';
  const verificationLabel = workspace.verified
    ? 'Verified'
    : workspace.verificationStatus === 'pending'
      ? 'Pending review'
      : workspace.verificationStatus === 'rejected'
        ? 'Needs resubmission'
        : 'Unverified';

  return (
    <div className="admin-shell">
      <a className="skip-link" href="#main-content">Skip to main content</a>
      <Head title={`${title} · Direct Plus Admin`}>
        <meta name="theme-color" content="#111827" />
      </Head>
      <button className={`admin-mobile-scrim${mobileOpen ? ' is-visible' : ''}`} aria-label="Close navigation" onClick={() => setMobileOpen(false)} />

      <aside className={`admin-sidebar${mobileOpen ? ' is-open' : ''}`}>
        <div className="admin-sidebar-head">
          <Link className="admin-brand" href="/direct-admin">
            <img src="/images/campus-store-logo.png" alt="" />
            <span><strong>Campus Store</strong><small>Direct Plus Admin</small></span>
          </Link>
          <button ref={sidebarCloseBtnRef} type="button" className="admin-sidebar-close" aria-label="Close navigation" onClick={() => setMobileOpen(false)}>
            <Icon name="close" size={18} />
          </button>
        </div>

        <div className="admin-store-switcher-label">Your direct workspace</div>
        <div className="admin-store-switcher-wrap" style={{ paddingRight: 12 }}>
          <span className="admin-store-avatar admin-store-avatar--placeholder">{(workspace.sellerName || 'D').slice(0, 1).toUpperCase()}</span>
          <div style={{ minWidth: 0, display: 'grid', gap: 1 }}>
            <strong style={{ fontSize: 12, color: '#fff', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{workspace.sellerName}</strong>
            <small style={{ fontSize: 10, color: '#9ca3af' }}>Direct Plus · Unlimited</small>
          </div>
        </div>

        <nav className="admin-nav" aria-label="Direct Plus seller admin">
          {navGroups.map((group) => (
            <section className="admin-nav-group" key={group.label}>
              <div className="admin-nav-label">{group.label}</div>
              {group.links.map((item) => (
                <Link
                  key={item.key}
                  className={`admin-nav-link${active === item.key ? ' is-active' : ''}`}
                  aria-current={active === item.key ? 'page' : undefined}
                  href={item.href}
                  onClick={() => setMobileOpen(false)}
                >
                  <Icon name={item.icon as never} size={18} />
                  <span>{item.key === 'plan' && workspace.grace ? 'Renew Direct Plus' : item.label}</span>
                  {item.key === 'orders' && workspace.ordersCount > 0 && <small>{workspace.ordersCount}</small>}
                  {item.key === 'products' && workspace.productsCount > 0 && <small>{workspace.productsCount}</small>}
                </Link>
              ))}
            </section>
          ))}
        </nav>

        <div className="admin-sidebar-bottom">
          {isPlatformAdmin && (
            <Link className="admin-nav-link" href="/admin"><Icon name="shield-check" size={18} /><span>Platform Admin</span></Link>
          )}
          {workspace.hasShopAccess ? (
            <Link className="admin-nav-link" href="/seller-admin"><Icon name="store" size={18} /><span>Shop Seller Admin</span></Link>
          ) : (
            <Link className="admin-nav-link" href={workspace.hasLockedStore ? '/seller-plan?from=seller-admin' : '/seller-plan?mode=shop&from=sell'}>
              <Icon name={workspace.hasLockedStore ? 'lock' : 'store'} size={18} />
              <span>{workspace.hasLockedStore ? 'Unlock shop' : 'Open a shop'}</span>
            </Link>
          )}
          <Link className="admin-nav-link" href="/explore"><Icon name="external" size={18} /><span>Explore marketplace</span></Link>
          <div className="admin-account">
            <span className="admin-account-avatar">{(auth.user?.name ?? 'S').slice(0, 1).toUpperCase()}</span>
            <Link className="admin-account-copy" href="/profile"><strong>{auth.user?.name ?? workspace.sellerName}</strong><small>Profile &amp; account</small></Link>
            <button type="button" className="admin-account-menu" aria-label="Log out" title="Log out" onClick={() => router.post('/logout')}><span aria-hidden="true">↗</span></button>
          </div>
        </div>
      </aside>

      <main id="main-content" tabIndex={-1} className="admin-main">
        <header className="admin-topbar">
          <button ref={mobileMenuBtnRef} className="admin-mobile-menu" type="button" aria-label="Open navigation" aria-expanded={mobileOpen} onClick={() => setMobileOpen(true)}><Icon name="menu" size={21} /></button>
          <button ref={searchTriggerRef} className="admin-command-trigger" type="button" onClick={() => setSearchOpen(true)}><Icon name="search" size={17} /><span>Search Direct Plus admin</span><kbd>Ctrl K</kbd></button>
          <div className="admin-topbar-actions">
            <NotificationBell />
            <span className={`admin-status-pill ${workspace.grace ? 'is-demo' : 'is-live'}`}>
              <Icon name={workspace.grace ? 'lock' : 'sparkles'} size={13} />
              {workspace.grace ? `Direct Plus · Grace (${workspace.grace.daysRemaining}d left)` : 'Direct Plus'}
            </span>
            <span className={`admin-status-pill ${workspace.verified ? 'is-live' : 'is-draft'}`}>
              <i />{verificationLabel}
            </span>
            <Link className="admin-view-link" href="/explore">Marketplace <Icon name="external" size={15} /></Link>
          </div>
        </header>

        <div className="admin-page-wrap">
          {workspace.grace && (
            <div className="admin-grace-banner" role="alert">
              <div className="admin-grace-banner-copy">
                <Icon name="lock" size={17} />
                <div>
                  <strong>
                    Missed Direct Plus payment — {workspace.grace.daysRemaining} {workspace.grace.daysRemaining === 1 ? 'day' : 'days'} remaining before reverting to Free
                  </strong>
                  <p>
                    Your Direct Plus Seller Admin, unlimited listings, {formatPercent(workspace.commissionPercentage)}% split commission, and Campus Seller verification remain active
                    {formattedGraceDate ? ` until ${formattedGraceDate}` : ' for 7 days'}.
                    Renew before the grace week ends to keep Direct Plus active (otherwise your account reverts to Direct Free capped at {workspace.freeListingLimit} new listings and {formatPercent(workspace.freeCommissionPercentage)}% split commission).
                  </p>
                </div>
              </div>
              <Link className="admin-button admin-button--primary" href="/seller-plan?mode=direct&from=sell">Renew Direct Plus</Link>
            </div>
          )}

          <div className="admin-page-heading">
            <div><div className="admin-eyebrow">DIRECT PLUS SELLER ADMIN</div><h1>{title}</h1></div>
            {actions && <div className="admin-heading-actions">{actions}</div>}
          </div>
          {flash.status && <div className="admin-flash" role="status"><Icon name="check" size={16} /><span>{flash.status}</span></div>}
          {errors?.status && <div className="admin-flash admin-flash--error" role="alert"><Icon name="close" size={16} /><span>{Array.isArray(errors.status) ? errors.status[0] : errors.status}</span></div>}
          {children}
        </div>
      </main>

      {searchOpen && (
        <div className="admin-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setSearchOpen(false); }}>
          <section ref={commandDialogRef} className="admin-command-dialog" role="dialog" aria-modal="true" aria-label="Search Direct Plus admin">
            <div className="admin-command-input"><Icon name="search" size={19} /><input ref={commandInputRef} placeholder="Jump to Direct Plus pages…" value={search} onChange={(event) => setSearch(event.target.value)} /><kbd>ESC</kbd></div>
            <div className="admin-command-results">
              {results.length ? results.map((item) => (
                <Link key={item.key} href={item.href} onClick={() => setSearchOpen(false)}>
                  <Icon name={item.icon as never} size={17} /><span>{item.label}</span><span className="admin-command-enter" aria-hidden="true">↵</span>
                </Link>
              )) : <p>No matching pages.</p>}
            </div>
          </section>
        </div>
      )}
    </div>
  );
}
