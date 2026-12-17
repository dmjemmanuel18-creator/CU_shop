import type { CSSProperties, MouseEvent as ReactMouseEvent, PropsWithChildren } from 'react';
import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { SharedProps } from '../types';
import Icon from './Icon';
import NotificationBell from './NotificationBell';
import { useCampusCart } from '../lib/cart';
import { elementCss, type ElementAppearance } from '../lib/storefrontElements';

type HeaderVariant = 'home' | 'explore' | 'stores' | 'shops' | 'cart' | 'profile' | 'auth' | 'dashboard' | 'shop-setup' | 'storefront';

interface SiteLayoutProps extends PropsWithChildren {
  title: string;
  headerVariant: HeaderVariant;
  description?: string;
  ogTitle?: string;
  ogImage?: string;
  ogUrl?: string;
  themeStyle?: CSSProperties;
  storefrontChrome?: {
    logoUrl: string | null;
    shopName: string;
    shopSlug: string;
    copyrightText: string;
    editorMode?: boolean;
    links: { id: string; type: string; label: string; url: string }[];
    elements?: { target: string; style: Partial<ElementAppearance> }[];
  };
}

export function Brand({ footer = false, compact = false, className = '' }: { footer?: boolean; compact?: boolean; className?: string }) {
  return (
    <Link className={`brand${footer ? ' brand-footer' : ''}${compact ? ' brand-compact' : ''}${className ? ` ${className}` : ''}`} href="/" aria-label="Campus Store — Campus Marketplace home">
      <img className="brand-logo" src="/images/campus-store-logo.png" alt="" />
      <span className="brand-copy"><strong>Campus Store</strong><small>Campus Marketplace</small></span>
    </Link>
  );
}

export default function SiteLayout({ title, headerVariant, children, description, ogTitle, ogImage, ogUrl, themeStyle, storefrontChrome }: SiteLayoutProps) {
  const { auth, flash } = usePage<SharedProps>().props;
  const { count: cartCount } = useCampusCart();
  const [accountMenuOpen, setAccountMenuOpen] = useState(false);
  const [mobileNavOpen, setMobileNavOpen] = useState(false);
  const accountMenuRef = useRef<HTMLDivElement | null>(null);
  const accountTriggerRef = useRef<HTMLButtonElement | null>(null);
  const mobileToggleRef = useRef<HTMLButtonElement | null>(null);
  const mobileNavRef = useRef<HTMLElement | null>(null);
  const wasMobileNavOpenRef = useRef(false);
  const showHeader = headerVariant !== 'auth';
  const isPublicPage = ['home', 'explore', 'stores', 'shops', 'cart', 'profile', 'storefront'].includes(headerVariant);
  const userInitial = (auth.user?.name?.trim().charAt(0) || 'U').toUpperCase();
  const firstName = auth.user?.name?.trim().split(/\s+/)[0] || 'Account';

  useEffect(() => {
    setMobileNavOpen(false);
  }, [headerVariant]);

  useEffect(() => {
    if (!mobileNavOpen) {
      if (wasMobileNavOpenRef.current) {
        wasMobileNavOpenRef.current = false;
        mobileToggleRef.current?.focus();
      }
      return;
    }
    wasMobileNavOpenRef.current = true;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const firstLink = mobileNavRef.current?.querySelector<HTMLElement>('a[href], button:not([disabled])');
    firstLink?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setMobileNavOpen(false);
    };
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.body.style.overflow = previousOverflow;
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [mobileNavOpen]);

  useEffect(() => {
    if (!accountMenuOpen) return;
    const onPointerDown = (event: MouseEvent) => {
      if (accountMenuRef.current && !accountMenuRef.current.contains(event.target as Node)) {
        setAccountMenuOpen(false);
      }
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setAccountMenuOpen(false);
        accountTriggerRef.current?.focus();
      }
    };
    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [accountMenuOpen]);
  const storefrontElementStyle = (target: string): CSSProperties | undefined => {
    const style = storefrontChrome?.elements?.find((element) => element.target === target)?.style;
    return elementCss(style);
  };
  const storefrontElementPositionProps = (target: string) => ({
    'data-shop-editor-free': storefrontChrome?.elements?.find((element) => element.target === target)?.style.position === 'free' ? 'true' : undefined,
  });
  const captureStorefrontEditorClick = (event: ReactMouseEvent<HTMLDivElement>) => {
    if (!storefrontChrome?.editorMode || window.parent === window) return;
    const clicked = event.target as HTMLElement;
    const target = clicked.closest<HTMLElement>('[data-shop-editor-target]');
    const section = clicked.closest<HTMLElement>('[data-shop-editor-section]');
    if (!target && !section) {
      if ((event.target as HTMLElement).closest('a, button')) {
        event.preventDefault();
        event.stopPropagation();
      }
      return;
    }
    event.preventDefault();
    event.stopPropagation();
    window.parent.postMessage({
      type: 'campus-store-editor:select',
      target: target?.dataset.shopEditorTarget ?? 'section',
      sectionId: target?.closest<HTMLElement>('[data-shop-editor-section]')?.dataset.shopEditorSection ?? section?.dataset.shopEditorSection,
      stickerId: target?.dataset.shopEditorStickerId,
    }, window.location.origin);
  };

  return (
    <div className={themeStyle ? 'site-layout site-layout--themed' : 'site-layout'} data-shop-editor-mode={storefrontChrome?.editorMode ? 'true' : undefined} style={themeStyle} onClickCapture={captureStorefrontEditorClick}>
      <a className="skip-link" href="#main-content">Skip to main content</a>
      <Head title={title}>
        <meta head-key="description" name="description" content={description ?? 'Campus Store is the Campus Marketplace for student-run shops and campus finds at Covenant University, Ota, Ogun State.'} />
        <meta head-key="application-name" name="application-name" content="Campus Store" />
        <meta head-key="og-site-name" property="og:site_name" content="Campus Marketplace" />
        <meta head-key="og-type" property="og:type" content="website" />
        <meta head-key="og-title" property="og:title" content={ogTitle ?? `${title} — Campus Store`} />
        <meta head-key="og-description" property="og:description" content={description ?? 'Campus Store is the Campus Marketplace for student-run shops and campus finds at Covenant University, Ota, Ogun State.'} />
        <meta head-key="og-image" property="og:image" content={ogImage ?? '/images/campus-store-logo.png'} />
        {ogUrl && <meta head-key="og-url" property="og:url" content={ogUrl} />}
        <meta head-key="theme-color" name="theme-color" content="#F8FAFC" />
      </Head>
      {showHeader && <header className={`site-header site-header--${headerVariant}`}>
        <div className="nav-shell">
          {headerVariant === 'storefront' && storefrontChrome ? (
            <Link className="storefront-shell-brand" data-shop-editor-target={storefrontChrome.editorMode ? 'header:brand' : undefined} {...storefrontElementPositionProps('header:brand')} style={storefrontElementStyle('header:brand')} href={`/${encodeURIComponent(storefrontChrome.shopSlug)}`}>
              <img src={storefrontChrome.logoUrl || '/images/campus-store-logo.png'} alt="" />
              <span>{storefrontChrome.shopName}</span>
            </Link>
          ) : <Brand />}
          {headerVariant !== 'storefront' && <nav className="main-nav" aria-label="Main navigation">
            {headerVariant === 'home' && <>
              <Link href="/explore">Explore</Link>
              <Link href="/stores">All products</Link>
              <Link href="/shops">All shops</Link>
              <a href="/#how-it-works">How it works</a>
            </>}
            {headerVariant === 'explore' && <>
              <Link href="/">Home</Link>
              <Link className="is-active" href="/explore" aria-current="page">Explore</Link>
              <Link href="/stores">All products</Link>
              <Link href="/shops">All shops</Link>
            </>}
            {headerVariant === 'stores' && <>
              <Link href="/">Home</Link>
              <Link href="/explore">Explore</Link>
              <Link className="is-active" href="/stores" aria-current="page">All products</Link>
              <Link href="/shops">All shops</Link>
            </>}
            {headerVariant === 'shops' && <>
              <Link href="/">Home</Link>
              <Link href="/explore">Explore</Link>
              <Link href="/stores">All products</Link>
              <Link className="is-active" href="/shops" aria-current="page">All shops</Link>
            </>}
            {headerVariant === 'dashboard' && <>
              <Link href="/explore">Marketplace</Link>
              <Link className="is-active" href="/dashboard" aria-current="page">Dashboard</Link>
            </>}
            {headerVariant === 'shop-setup' && <Link href="/dashboard">Seller dashboard</Link>}
            {headerVariant === 'cart' && <>
              <Link href="/explore">Explore</Link>
              <Link href="/stores">All products</Link>
              <Link href="/shops">All shops</Link>
            </>}
            {headerVariant === 'profile' && <>
              <Link href="/explore">Explore</Link>
              <Link href="/stores">All products</Link>
              <Link href="/shops">All shops</Link>
            </>}
          </nav>}
          <div className="nav-actions">
            <NotificationBell />
            {headerVariant === 'storefront' && <Link className="storefront-shell-back" href="/shops"><Icon name="arrow-left" size={15} />All shops</Link>}
            {headerVariant !== 'cart' && <Link className="nav-cart" href="/cart" aria-label={`Cart${cartCount ? `, ${cartCount} ${cartCount === 1 ? 'item' : 'items'}` : ''}`}>
              <Icon name="cart" size={19} />{cartCount > 0 && <span className="nav-cart-count">{cartCount > 99 ? '99+' : cartCount}</span>}
            </Link>}
            {auth.user ? (
              <div className={`nav-account${accountMenuOpen ? ' is-open' : ''}`} ref={accountMenuRef}>
                <button
                  ref={accountTriggerRef}
                  type="button"
                  className="nav-account-trigger"
                  aria-haspopup="menu"
                  aria-expanded={accountMenuOpen}
                  onClick={() => {
                    setMobileNavOpen(false);
                    setAccountMenuOpen((open) => !open);
                  }}
                >
                  <span className="nav-account-avatar" aria-hidden="true">{userInitial}</span>
                  <span className="nav-account-name">{firstName}</span>
                  <svg className="nav-account-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
                </button>
                {accountMenuOpen && (
                  <div className="nav-account-menu" role="menu">
                    <div className="nav-account-summary">
                      <strong>{auth.user.name}</strong>
                      <small>{auth.user.email}</small>
                    </div>
                    <Link className={`nav-account-item${headerVariant === 'profile' ? ' is-active' : ''}`} href="/profile" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                      <Icon name="user" size={15} />
                      <span>Profile</span>
                    </Link>
                    <Link className="nav-account-item" href="/orders" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                      <Icon name="bag" size={15} />
                      <span>My orders</span>
                    </Link>
                    <Link className="nav-account-item" href="/favorites" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                      <Icon name="sparkles" size={15} />
                      <span>Favorites</span>
                    </Link>
                    {isPublicPage && auth.user.role === 'vendor' && (
                      auth.user.storeSlug ? (
                        <Link className="nav-account-item" href="/seller-admin" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                          <Icon name="store" size={15} />
                          <span>Seller dashboard</span>
                        </Link>
                      ) : (
                        <>
                          <Link className="nav-account-item" href="/sell" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                            <Icon name="box" size={15} />
                            <span>Direct listings</span>
                          </Link>
                          <Link className="nav-account-item" href="/seller-plan?from=register" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                            <Icon name="store" size={15} />
                            <span>Open a shop</span>
                          </Link>
                        </>
                      )
                    )}
                    {auth.user.role === 'admin' && (
                      <Link className="nav-account-item" href="/admin" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                        <Icon name="shield-check" size={15} />
                        <span>Admin console</span>
                      </Link>
                    )}
                    <div className="nav-account-divider" role="separator" />
                    <button
                      type="button"
                      className="nav-account-item nav-account-logout"
                      role="menuitem"
                      onClick={() => {
                        setAccountMenuOpen(false);
                        router.post('/logout');
                      }}
                    >
                      <Icon name="arrow-up-right" size={15} />
                      <span>Log out</span>
                    </button>
                  </div>
                )}
              </div>
            ) : headerVariant === 'storefront' ? null : (
              <>
                <Link className="nav-login" href="/login">Log in</Link>
                <Link className="button button-small button-dark" href="/register">Sign up <span aria-hidden="true">↗</span></Link>
              </>
            )}
            {headerVariant !== 'storefront' && (
              <button
                ref={mobileToggleRef}
                type="button"
                className="nav-mobile-toggle"
                aria-label={mobileNavOpen ? 'Close navigation menu' : 'Open navigation menu'}
                aria-expanded={mobileNavOpen}
                aria-controls="site-mobile-nav"
                onClick={() => {
                  setAccountMenuOpen(false);
                  setMobileNavOpen((open) => !open);
                }}
              >
                <Icon name={mobileNavOpen ? 'close' : 'menu'} size={20} />
              </button>
            )}
          </div>
        </div>
      </header>}
      {showHeader && headerVariant !== 'storefront' && mobileNavOpen && (
        <>
          <button
            type="button"
            className="nav-mobile-backdrop"
            aria-label="Close navigation menu"
            onClick={() => setMobileNavOpen(false)}
          />
          <nav ref={mobileNavRef} id="site-mobile-nav" className="nav-mobile-drawer" aria-label="Mobile navigation">
            <div className="nav-mobile-section-label">Browse</div>
            <div className="nav-mobile-links">
              {headerVariant === 'home' && <>
                <Link href="/explore" onClick={() => setMobileNavOpen(false)}>Explore</Link>
                <Link href="/stores" onClick={() => setMobileNavOpen(false)}>All products</Link>
                <Link href="/shops" onClick={() => setMobileNavOpen(false)}>All shops</Link>
                <a href="/#how-it-works" onClick={() => setMobileNavOpen(false)}>How it works</a>
              </>}
              {headerVariant === 'explore' && <>
                <Link href="/" onClick={() => setMobileNavOpen(false)}>Home</Link>
                <Link className="is-active" href="/explore" aria-current="page" onClick={() => setMobileNavOpen(false)}>Explore</Link>
                <Link href="/stores" onClick={() => setMobileNavOpen(false)}>All products</Link>
                <Link href="/shops" onClick={() => setMobileNavOpen(false)}>All shops</Link>
              </>}
              {headerVariant === 'stores' && <>
                <Link href="/" onClick={() => setMobileNavOpen(false)}>Home</Link>
                <Link href="/explore" onClick={() => setMobileNavOpen(false)}>Explore</Link>
                <Link className="is-active" href="/stores" aria-current="page" onClick={() => setMobileNavOpen(false)}>All products</Link>
                <Link href="/shops" onClick={() => setMobileNavOpen(false)}>All shops</Link>
              </>}
              {headerVariant === 'shops' && <>
                <Link href="/" onClick={() => setMobileNavOpen(false)}>Home</Link>
                <Link href="/explore" onClick={() => setMobileNavOpen(false)}>Explore</Link>
                <Link href="/stores" onClick={() => setMobileNavOpen(false)}>All products</Link>
                <Link className="is-active" href="/shops" aria-current="page" onClick={() => setMobileNavOpen(false)}>All shops</Link>
              </>}
              {headerVariant === 'dashboard' && <>
                <Link href="/explore" onClick={() => setMobileNavOpen(false)}>Marketplace</Link>
                <Link className="is-active" href="/dashboard" aria-current="page" onClick={() => setMobileNavOpen(false)}>Dashboard</Link>
              </>}
              {headerVariant === 'shop-setup' && <Link href="/dashboard" onClick={() => setMobileNavOpen(false)}>Seller dashboard</Link>}
              {(headerVariant === 'cart' || headerVariant === 'profile') && <>
                <Link href="/explore" onClick={() => setMobileNavOpen(false)}>Explore</Link>
                <Link href="/stores" onClick={() => setMobileNavOpen(false)}>All products</Link>
                <Link href="/shops" onClick={() => setMobileNavOpen(false)}>All shops</Link>
              </>}
              <Link href="/track-order" onClick={() => setMobileNavOpen(false)}>Track an order</Link>
              <Link href="/cart" onClick={() => setMobileNavOpen(false)}>
                <span>Cart{cartCount > 0 ? ` (${cartCount > 99 ? '99+' : cartCount})` : ''}</span>
              </Link>
            </div>

            {auth.user ? (
              <>
                <div className="nav-mobile-section-label">Account · {firstName}</div>
                <div className="nav-mobile-links">
                  <Link href="/profile" onClick={() => setMobileNavOpen(false)}>Profile</Link>
                  <Link href="/orders" onClick={() => setMobileNavOpen(false)}>My orders</Link>
                  <Link href="/favorites" onClick={() => setMobileNavOpen(false)}>Favorites</Link>
                  <Link href="/notifications" onClick={() => setMobileNavOpen(false)}>Notifications</Link>
                  {isPublicPage && auth.user.role === 'vendor' && (
                    auth.user.storeSlug ? (
                      <Link href="/seller-admin" onClick={() => setMobileNavOpen(false)}>Seller dashboard</Link>
                    ) : (
                      <>
                        <Link href="/sell" onClick={() => setMobileNavOpen(false)}>Direct listings</Link>
                        <Link href="/seller-plan?from=register" onClick={() => setMobileNavOpen(false)}>Open a shop</Link>
                      </>
                    )
                  )}
                  {auth.user.role === 'admin' && (
                    <Link href="/admin" onClick={() => setMobileNavOpen(false)}>Admin console</Link>
                  )}
                  <button
                    type="button"
                    className="nav-mobile-logout"
                    onClick={() => {
                      setMobileNavOpen(false);
                      router.post('/logout');
                    }}
                  >
                    Log out
                  </button>
                </div>
              </>
            ) : (
              <div className="nav-mobile-auth">
                <Link className="button button-light" href="/login" onClick={() => setMobileNavOpen(false)}>Log in</Link>
                <Link className="button button-dark" href="/register" onClick={() => setMobileNavOpen(false)}>Sign up <span aria-hidden="true">↗</span></Link>
              </div>
            )}
          </nav>
        </>
      )}
      {flash.status && <div className="flash-message" role="status">{flash.status}</div>}
      <main id="main-content" tabIndex={-1}>{children}</main>
      {headerVariant === 'storefront' && storefrontChrome ? (
        <footer className="site-footer shopfront-site-footer">
          <div className="shopfront-footer-main section-shell">
            <Link className="shopfront-footer-brand" data-shop-editor-target={storefrontChrome.editorMode ? 'footer:brand' : undefined} {...storefrontElementPositionProps('footer:brand')} style={storefrontElementStyle('footer:brand')} href={`/${encodeURIComponent(storefrontChrome.shopSlug)}`}>
              <img src={storefrontChrome.logoUrl || '/images/campus-store-logo.png'} alt="" />
              <strong>{storefrontChrome.shopName}</strong>
            </Link>
            <nav className="shopfront-footer-links" data-shop-editor-target={storefrontChrome.editorMode ? 'footer:links' : undefined} {...storefrontElementPositionProps('footer:links')} style={storefrontElementStyle('footer:links')} aria-label={`${storefrontChrome.shopName} social and policy links`}>
              {storefrontChrome.links.map((link) => <a key={link.id} data-shop-editor-target={storefrontChrome.editorMode ? 'footer:links' : undefined} {...storefrontElementPositionProps('footer:links')} style={storefrontElementStyle('footer:links')} className={`shopfront-footer-link shopfront-footer-link--${link.type}`} href={link.url} target={link.url.startsWith('https://') ? '_blank' : undefined} rel={link.url.startsWith('https://') ? 'noopener noreferrer' : undefined}>{link.label}</a>)}
            </nav>
          </div>
          <div className="shopfront-footer-bottom section-shell">
            <p data-shop-editor-target={storefrontChrome.editorMode ? 'footer:copyright' : undefined} {...storefrontElementPositionProps('footer:copyright')} style={storefrontElementStyle('footer:copyright')}>{storefrontChrome.copyrightText}</p>
            <span>Powered by <Link href="/">Campus Store</Link></span>
          </div>
        </footer>
      ) : (
        <footer className="site-footer">
          <div className="footer-shell">
            <Brand footer />
            <p>
              Made for campus life at Covenant University, Ota, Ogun State.{' '}
              <Link className="text-link" href="/track-order">Track an order</Link>
              {' · '}
              <Link className="text-link" href="/terms">Terms</Link>
              {' · '}
              <Link className="text-link" href="/privacy">Privacy</Link>
              {' · '}
              <Link className="text-link" href="/refund-policy">Refund policy</Link>
            </p>
            <div className="hero-note"><span className="avatar-stack" aria-hidden="true"><i>CU</i><i>+</i><i>₦</i></span><span>Campus sellers<br /></span></div>
          </div>
        </footer>
      )}
    </div>
  );
}
