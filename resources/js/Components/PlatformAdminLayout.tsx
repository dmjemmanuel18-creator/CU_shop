import { useEffect, useRef, useState } from 'react';
import type { FormEvent, PropsWithChildren } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AccessibleDialog from './AccessibleDialog';
import Icon from './Icon';
import NotificationBell from './NotificationBell';
import type { SharedProps } from '../types';

export type AdminBadges = {
  pendingVerifications: number;
  openReports: number;
  openRefunds: number;
  openDisputes: number;
  failedNotifications: number;
  openSupportTickets?: number;
  unseen?: Record<string, number>;
};

type Props = PropsWithChildren<{
  title: string;
  active: 'overview' | 'users' | 'stores' | 'verifications' | 'catalog' | 'orders' | 'disputes' | 'moderation' | 'coupons' | 'bookings' | 'categories' | 'engagement' | 'site-feedback' | 'support' | 'referrals' | 'free-trials' | 'operations' | 'benefits' | 'audit' | 'security';
  badges: AdminBadges;
}>;

export function AdminReasonModal({
  open,
  title,
  description,
  confirmLabel,
  onClose,
  onConfirm,
}: {
  open: boolean;
  title: string;
  description: string;
  confirmLabel: string;
  onClose: () => void;
  onConfirm: (reason: string) => void;
}) {
  const [reason, setReason] = useState('');

  if (!open) return null;

  function submit(event: FormEvent) {
    event.preventDefault();
    if (!reason.trim()) return;
    onConfirm(reason.trim());
    setReason('');
  }

  return (
    <AccessibleDialog open={open} onClose={onClose} ariaLabel={title}>
      <div className="admin-dialog-heading">
        <div>
          <span className="admin-eyebrow">AUDITED ACTION</span>
          <h2>{title}</h2>
        </div>
        <button type="button" className="admin-dialog-close" onClick={onClose} aria-label="Close">×</button>
      </div>
      <p className="platform-modal-desc">{description}</p>
      <form onSubmit={submit} className="admin-form-grid">
        <label className="admin-field admin-field--wide">
          Reason (recorded in audit log)
          <textarea
            rows={3}
            required
            minLength={3}
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            placeholder="Explain why this action is being taken..."
            autoFocus
          />
        </label>
        <div className="admin-form-actions admin-field--wide">
          <button type="button" className="admin-button admin-button--outline" onClick={onClose}>Cancel</button>
          <button type="submit" className="admin-button admin-button--primary">{confirmLabel}</button>
        </div>
      </form>
    </AccessibleDialog>
  );
}

export default function PlatformAdminLayout({ title, active, badges, children }: Props) {
  const { auth, flash, errors } = usePage<SharedProps>().props;
  const [mobileOpen, setMobileOpen] = useState(false);
  const [copiedCreds, setCopiedCreds] = useState(false);
  const mobileMenuBtnRef = useRef<HTMLButtonElement | null>(null);
  const sidebarCloseBtnRef = useRef<HTMLButtonElement | null>(null);
  const wasMobileOpenRef = useRef(false);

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
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setMobileOpen(false);
    };
    window.addEventListener('keydown', onKeyDown);
    return () => {
      document.body.style.overflow = previousOverflow;
      window.removeEventListener('keydown', onKeyDown);
    };
  }, [mobileOpen]);

  const unseenFor = (key: string) => badges.unseen?.[key] ?? 0;

  const navItems = [
    { key: 'overview', label: 'Overview', href: '/admin', icon: 'home' as const, badge: 0 },
    { key: 'users', label: 'Users', href: '/admin/users', icon: 'users' as const, badge: unseenFor('users') },
    { key: 'stores', label: 'Stores & logins', href: '/admin/stores', icon: 'store' as const, badge: unseenFor('stores') },
    { key: 'verifications', label: 'Verifications', href: '/admin/verifications', icon: 'shield-check' as const, badge: Math.max(badges.pendingVerifications, unseenFor('verifications')) },
    { key: 'catalog', label: 'Catalog & products', href: '/admin/catalog', icon: 'box' as const, badge: unseenFor('catalog') },
    { key: 'orders', label: 'Orders & payouts', href: '/admin/orders', icon: 'wallet' as const, badge: unseenFor('orders') },
    { key: 'disputes', label: 'Refunds & disputes', href: '/admin/disputes', icon: 'bag' as const, badge: Math.max(badges.openRefunds + badges.openDisputes, unseenFor('disputes')) },
    { key: 'moderation', label: 'Reports & reviews', href: '/admin/moderation', icon: 'message' as const, badge: Math.max(badges.openReports, unseenFor('moderation')) },
  ];

  const toolItems = [
    { key: 'coupons', label: 'Coupons', href: '/admin/coupons', icon: 'sparkles' as const, badge: unseenFor('coupons') },
    { key: 'bookings', label: 'Service bookings', href: '/admin/bookings', icon: 'package' as const, badge: unseenFor('bookings') },
    { key: 'categories', label: 'Categories & art', href: '/admin/categories', icon: 'image' as const, badge: unseenFor('categories') },
    { key: 'engagement', label: 'Notifications & activity', href: '/admin/engagement', icon: 'shopping-bag' as const, badge: unseenFor('engagement') },
    { key: 'site-feedback', label: 'Site feedback', href: '/admin/site-feedback', icon: 'sparkles' as const, badge: unseenFor('site-feedback') },
    { key: 'support', label: 'Support inbox', href: '/admin/support', icon: 'message' as const, badge: Math.max(badges.openSupportTickets ?? 0, unseenFor('support')) },
    { key: 'referrals', label: 'Referrals', href: '/admin/referrals', icon: 'user-plus' as const, badge: unseenFor('referrals') },
    { key: 'free-trials', label: 'Promos & trials', href: '/admin/free-trials', icon: 'sparkles' as const, badge: unseenFor('free-trials') },
    { key: 'operations', label: 'Subscriptions & mail', href: '/admin/operations', icon: 'message' as const, badge: Math.max(badges.failedNotifications, unseenFor('operations')) },
    { key: 'benefits', label: 'Plan benefits', href: '/admin/benefits', icon: 'settings' as const, badge: unseenFor('benefits') },
    { key: 'security', label: 'Security & 2FA', href: '/admin/security', icon: 'lock' as const, badge: 0 },
    { key: 'audit', label: 'Audit logs', href: '/admin/audit-logs', icon: 'chart' as const, badge: unseenFor('audit') },
  ];

  const errorList = Object.values(errors ?? {}).flat();

  return (
    <div className="admin-shell platform-admin-shell">
      <a className="skip-link" href="#main-content">Skip to main content</a>
      <Head title={`${title} · Platform Admin`} />
      <button className={`admin-mobile-scrim${mobileOpen ? ' is-visible' : ''}`} aria-label="Close navigation" onClick={() => setMobileOpen(false)} />

      <aside className={`admin-sidebar${mobileOpen ? ' is-open' : ''}`}>
        <div className="admin-sidebar-head">
          <Link className="admin-brand" href="/admin">
            <img src="/images/campus-store-logo.png" alt="" />
            <span><strong>Campus Store</strong><small>Platform Admin</small></span>
          </Link>
          <button ref={sidebarCloseBtnRef} type="button" className="admin-sidebar-close" aria-label="Close navigation" onClick={() => setMobileOpen(false)}>
            <Icon name="close" size={18} />
          </button>
        </div>

        <nav className="admin-nav" aria-label="Platform administration">
          <section className="admin-nav-group">
            <div className="admin-nav-label">Operations</div>
            {navItems.map((item) => (
              <Link
                key={item.key}
                href={item.href}
                className={`admin-nav-link${active === item.key ? ' is-active' : ''}`}
                aria-current={active === item.key ? 'page' : undefined}
                onClick={() => setMobileOpen(false)}
              >
                <Icon name={item.icon} size={18} />
                <span>{item.label}</span>
                {item.badge > 0 && <small>{item.badge}</small>}
              </Link>
            ))}
          </section>
          <section className="admin-nav-group">
            <div className="admin-nav-label">Marketplace &amp; Tools</div>
            {toolItems.map((item) => (
              <Link
                key={item.key}
                href={item.href}
                className={`admin-nav-link${active === item.key ? ' is-active' : ''}`}
                aria-current={active === item.key ? 'page' : undefined}
                onClick={() => setMobileOpen(false)}
              >
                <Icon name={item.icon} size={18} />
                <span>{item.label}</span>
                {item.badge > 0 && <small>{item.badge}</small>}
              </Link>
            ))}
          </section>
        </nav>

        <div className="admin-sidebar-bottom">
          <Link className="admin-nav-link" href="/seller-admin"><Icon name="store" size={18} /><span>Seller Admin (Demo)</span></Link>
          <Link className="admin-nav-link" href="/explore"><Icon name="external" size={18} /><span>Marketplace</span></Link>
          <div className="admin-account">
            <span className="admin-account-avatar">{(auth.user?.name ?? 'A').slice(0, 1).toUpperCase()}</span>
            <Link className="admin-account-copy" href="/profile"><strong>{auth.user?.name ?? 'Admin'}</strong><small>Platform admin</small></Link>
            <button type="button" className="admin-account-menu" aria-label="Log out" onClick={() => router.post('/logout')}><span aria-hidden="true">↗</span></button>
          </div>
        </div>
      </aside>

      <main id="main-content" tabIndex={-1} className="admin-main">
        <header className="admin-topbar">
          <button ref={mobileMenuBtnRef} className="admin-mobile-menu" type="button" aria-label="Open navigation" aria-expanded={mobileOpen} onClick={() => setMobileOpen(true)}>
            <Icon name="menu" size={21} />
          </button>
          <h1 className="platform-topbar-title">{title}</h1>
          <div className="admin-topbar-actions">
            <NotificationBell />
            <span className="admin-status-pill is-live"><i />Platform Admin</span>
          </div>
        </header>

        {flash.status && <div className="admin-flash" role="status">{flash.status}</div>}
        {flash.provisionedCredentials && (
          <div className="admin-flash admin-flash--banner" role="status" style={{ alignItems: 'flex-start', flexWrap: 'wrap', gap: 12 }}>
            <div>
              <strong>Shop login provisioned for {flash.provisionedCredentials.storeName} ({flash.provisionedCredentials.role})</strong>
              <div style={{ marginTop: 4, fontSize: 13 }}>
                Email: <code>{flash.provisionedCredentials.email}</code> · Password: <code>{flash.provisionedCredentials.password}</code> · Login URL: <code>{flash.provisionedCredentials.loginUrl}</code>
              </div>
            </div>
            <button
              type="button"
              className="admin-button admin-button--primary"
              onClick={() => {
                const creds = flash.provisionedCredentials!;
                const text = `Shop: ${creds.storeName}\nRole: ${creds.role}\nLogin URL: ${creds.loginUrl}\nEmail: ${creds.email}\nPassword: ${creds.password}`;
                void navigator.clipboard.writeText(text).then(() => setCopiedCreds(true));
              }}
            >
              <Icon name={copiedCreds ? 'check' : 'copy'} size={15} />
              <span>{copiedCreds ? 'Copied credentials' : 'Copy login details'}</span>
            </button>
          </div>
        )}
        {errorList.length > 0 && (
          <div className="admin-flash is-error" role="alert">{String(errorList[0])}</div>
        )}
        {auth.user && !auth.user.twoFactorEnabled && active !== 'security' && (
          <div className="admin-flash admin-flash--banner">
            <span>Two-factor authentication is off for your admin account. Protect console access with opt-in 2FA.</span>
            <Link className="admin-button admin-button--outline" href="/admin/security">Set up 2FA</Link>
          </div>
        )}

        <div className="admin-content">{children}</div>
      </main>
    </div>
  );
}
