import type { CSSProperties, MouseEvent as ReactMouseEvent, PropsWithChildren } from 'react';
import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { SharedProps } from '../types';
import Icon from './Icon';
import NotificationBell from './NotificationBell';
import FooterSiteReview from './FooterSiteReview';
import InstallAppButton from './InstallAppButton';
import PromoTrialBanner, { PromoOfferHeaderTag, usePromoTrialBanner } from './PromoTrialBanner';
import TestModeBanner from './TestModeBanner';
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
    <Link className={`brand${footer ? ' brand-footer' : ''}${compact ? ' brand-compact' : ''}${className ? ` ${className}` : ''}`} href="/" aria-label="Campus Store - Campus Marketplace home">
      <img className="brand-logo" src="/images/campus-store-logo.png" alt="" />
      <span className="brand-copy"><strong>Campus Store</strong><small>Campus Marketplace</small></span>
    </Link>
  );
}

export default function SiteLayout({ title, headerVariant, children, description, ogTitle, ogImage, ogUrl, themeStyle, storefrontChrome }: SiteLayoutProps) {
  const page = usePage<SharedProps>();
  const { auth, flash, promoTrialBanners } = page.props;
  const pathname = (page.url || '/').split('?')[0].split('#')[0] || '/';
  const { count: cartCount } = useCampusCart();
  const [accountMenuOpen, setAccountMenuOpen] = useState(false);
  const [mobileNavOpen, setMobileNavOpen] = useState(false);
  const promoBanner = usePromoTrialBanner(
    promoTrialBanners,
    Boolean(storefrontChrome?.editorMode || headerVariant === 'auth'),
  );
  const accountMenuRef = useRef<HTMLDivElement | null>(null);
  const accountTriggerRef = useRef<HTMLButtonElement | null>(null);
  const mobileToggleRef = useRef<HTMLButtonElement | null>(null);
  const mobileNavRef = useRef<HTMLElement | null>(null);
  const wasMobileNavOpenRef = useRef(false);
  const showHeader = headerVariant !== 'auth';
  const isPublicPage = ['home', 'explore', 'stores', 'shops', 'cart', 'profile', 'storefront'].includes(headerVariant);
  const userInitial = (auth.user?.name?.trim().charAt(0) || 'U').toUpperCase();
  const firstName = auth.user?.name?.trim().split(/\s+/)[0] || 'Account';
  const currentYear = new Date().getFullYear();

  const isActivePath = (target: string) => (target === '/' ? pathname === '/' : pathname === target || pathname.startsWith(`${target}/`));
  const isLegalPage = ['/terms', '/privacy', '/refund-policy'].some((path) => isActivePath(path));
  const isTrackingPage = isActivePath('/track-order') || isActivePath('/orders');
  const isUtilityFooter = headerVariant === 'cart' || headerVariant === 'dashboard' || headerVariant === 'shop-setup';

  const footerContext = (() => {
    if (isLegalPage) {
      return {
        eyebrow: 'CAMPUS STORE POLICIES',
        title: 'Clear rules for buyers and student sellers',
        copy: 'Need to check an active purchase or report an order issue? Jump straight to tracking or return to the marketplace.',
        primary: { label: 'Track an order', href: '/track-order', icon: 'truck' as const },
        secondary: { label: 'Explore marketplace', href: '/explore' },
      };
    }
    if (isTrackingPage) {
      return {
        eyebrow: 'BUYER PROTECTION',
        title: 'Need help with a campus order?',
        copy: 'Review cancellation rules, Paystack refund timelines, and how in-app order disputes are resolved.',
        primary: { label: 'Refund & dispute policy', href: '/refund-policy', icon: 'shield-check' as const },
        secondary: { label: 'Continue shopping', href: '/explore' },
      };
    }
    if (headerVariant === 'profile') {
      return {
        eyebrow: 'YOUR CAMPUS HUB',
        title: auth.user?.role === 'vendor' ? 'Manage your campus sales & orders' : 'Everything in one place',
        copy: auth.user?.role === 'vendor'
          ? 'Jump between your buyer orders, storefront tools, and campus policy guidelines.'
          : 'Track orders, revisit saved shops, and browse fresh finds across Covenant University.',
        primary: auth.user?.role === 'vendor'
          ? (auth.user.storeSlug
            ? { label: 'Seller dashboard', href: '/seller-admin', icon: 'store' as const }
            : { label: 'Direct listings', href: '/sell', icon: 'box' as const })
          : { label: 'Explore marketplace', href: '/explore', icon: 'search' as const },
        secondary: { label: 'Track an order', href: '/track-order' },
      };
    }
    if (headerVariant === 'explore' || headerVariant === 'stores' || headerVariant === 'shops') {
      return {
        eyebrow: 'SELL ON CAMPUS STORE',
        title: auth.user?.role === 'vendor' ? 'Grow your reach across CU' : 'Have something to sell on campus?',
        copy: auth.user?.role === 'vendor'
          ? 'Manage your inventory, respond to campus orders, or customize your storefront anytime.'
          : 'Open a student storefront or list individual items directly to Covenant University buyers.',
        primary: auth.user?.role === 'vendor'
          ? (auth.user.storeSlug
            ? { label: 'Open seller dashboard', href: '/seller-admin', icon: 'store' as const }
            : { label: 'Manage direct listings', href: '/sell', icon: 'box' as const })
          : { label: 'Start selling', href: auth.user ? '/seller-plan' : '/register', icon: 'store' as const },
        secondary: { label: 'Track an order', href: '/track-order' },
      };
    }
    return {
      eyebrow: 'COVENANT UNIVERSITY · OTA',
      title: 'Built for student commerce on campus',
      copy: 'Browse verified student-run shops, check out with Paystack or direct chat, and track every campus order.',
      primary: { label: 'Browse campus shops', href: '/shops', icon: 'store' as const },
      secondary: auth.user
        ? { label: 'My orders', href: '/orders' }
        : { label: 'Create an account', href: '/register' },
    };
  })();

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
        <meta head-key="og-title" property="og:title" content={ogTitle ?? `${title} - Campus Store`} />
        <meta head-key="og-description" property="og:description" content={description ?? 'Campus Store is the Campus Marketplace for student-run shops and campus finds at Covenant University, Ota, Ogun State.'} />
        <meta head-key="og-image" property="og:image" content={ogImage ?? '/images/campus-store-logo.png'} />
        {ogUrl && <meta head-key="og-url" property="og:url" content={ogUrl} />}
        <meta head-key="theme-color" name="theme-color" content="#F8FAFC" />
      </Head>
      {!storefrontChrome?.editorMode && <TestModeBanner />}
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
            {promoBanner.showHeaderTag && (
              <PromoOfferHeaderTag
                onClick={promoBanner.openBanner}
                offerCount={promoBanner.offerCount}
                label={promoBanner.headerTagLabel}
                shortLabel={promoBanner.headerTagShortLabel}
              />
            )}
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
                    <Link className="nav-account-item" href="/redeem-code" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                      <Icon name="wallet" size={15} />
                      <span>Redeem promo code</span>
                    </Link>
                    <Link className="nav-account-item" href="/support" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                      <Icon name="message" size={15} />
                      <span>Help &amp; Support</span>
                    </Link>
                    {isPublicPage && auth.user.role === 'vendor' && (
                      auth.user.storeSlug ? (
                        <>
                          <Link className="nav-account-item" href="/seller-admin" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                            <Icon name="store" size={15} />
                            <span>My dashboard</span>
                          </Link>
                          {auth.user.hasDirectPlus && (
                            <Link className="nav-account-item" href="/direct-admin" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                              <Icon name="sparkles" size={15} />
                              <span>Direct dashboard</span>
                            </Link>
                          )}
                        </>
                      ) : (
                        <>
                          <Link className="nav-account-item" href={auth.user.hasDirectPlus ? '/direct-admin' : '/sell'} role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                            <Icon name={auth.user.hasDirectPlus ? 'store' : 'box'} size={15} />
                            <span>{auth.user.hasDirectPlus ? 'My dashboard' : 'Direct listings'}</span>
                          </Link>
                          <Link className="nav-account-item" href={auth.user.hasLockedStore ? '/seller-plan?from=seller-admin' : '/seller-plan?from=register'} role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                            <Icon name={auth.user.hasLockedStore ? 'lock' : 'store'} size={15} />
                            <span>{auth.user.hasLockedStore ? 'Unlock shop' : 'Open a shop'}</span>
                          </Link>
                        </>
                      )
                    )}
                    {auth.user.role === 'admin' && (
                      <>
                        <Link className="nav-account-item" href="/admin" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                          <Icon name="shield-check" size={15} />
                          <span>Admin console</span>
                        </Link>
                        <Link className="nav-account-item" href="/seller-admin" role="menuitem" onClick={() => setAccountMenuOpen(false)}>
                          <Icon name="store" size={15} />
                          <span>Seller admin (Demo)</span>
                        </Link>
                      </>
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
              <Link href="/support" onClick={() => setMobileNavOpen(false)}>Help &amp; Support</Link>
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
                  <Link href="/redeem-code" onClick={() => setMobileNavOpen(false)}>Redeem promo code</Link>
                  <Link href="/notifications" onClick={() => setMobileNavOpen(false)}>Notifications</Link>
                  {isPublicPage && auth.user.role === 'vendor' && (
                    auth.user.storeSlug ? (
                      <>
                        <Link href="/seller-admin" onClick={() => setMobileNavOpen(false)}>My dashboard</Link>
                        {auth.user.hasDirectPlus && (
                          <Link href="/direct-admin" onClick={() => setMobileNavOpen(false)}>Direct dashboard</Link>
                        )}
                      </>
                    ) : (
                      <>
                        <Link href={auth.user.hasDirectPlus ? '/direct-admin' : '/sell'} onClick={() => setMobileNavOpen(false)}>
                          {auth.user.hasDirectPlus ? 'My dashboard' : 'Direct listings'}
                        </Link>
                        <Link href={auth.user.hasLockedStore ? '/seller-plan?from=seller-admin' : '/seller-plan?from=register'} onClick={() => setMobileNavOpen(false)}>
                          {auth.user.hasLockedStore ? 'Unlock shop' : 'Open a shop'}
                        </Link>
                      </>
                    )
                  )}
                  {auth.user.role === 'admin' && (
                    <>
                      <Link href="/admin" onClick={() => setMobileNavOpen(false)}>Admin console</Link>
                      <Link href="/seller-admin" onClick={() => setMobileNavOpen(false)}>Seller admin (Demo)</Link>
                    </>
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
            <div className="nav-mobile-install">
              {promoBanner.showHeaderTag && (
                <PromoOfferHeaderTag
                  variant="drawer"
                  offerCount={promoBanner.offerCount}
                  label={promoBanner.headerTagLabel}
                  shortLabel={promoBanner.headerTagShortLabel}
                  onClick={() => {
                    setMobileNavOpen(false);
                    promoBanner.openBanner();
                  }}
                />
              )}
              <InstallAppButton variant="drawer" onAction={() => setMobileNavOpen(false)} />
            </div>
          </nav>
        </>
      )}
      {promoBanner.isBannerOpen && (
        <PromoTrialBanner
          openOffer={promoBanner.openOffer}
          promoCodeOffer={promoBanner.promoCodeOffer}
          isAuthenticated={Boolean(auth.user)}
          onClose={promoBanner.closeBanner}
        />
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
            <div className="shopfront-footer-bottom-meta">
              <Link href="/track-order">Track order</Link>
              <span aria-hidden="true">·</span>
              <Link href="/refund-policy">Refund policy</Link>
              <span aria-hidden="true">·</span>
              <span>Powered by <Link href="/">Campus Store</Link></span>
            </div>
          </div>
          <div className="section-shell footer-storefront-review-wrap">
            <FooterSiteReview variant="compact" pagePath={pathname} />
          </div>
        </footer>
      ) : headerVariant === 'auth' ? (
        <footer className="site-footer site-footer--compact">
          <div className="footer-shell footer-compact-bar">
            <div className="footer-compact-brand">
              <Brand footer />
              <span className="footer-compact-note">Covenant University · Ota, Ogun State</span>
            </div>
            <nav className="footer-inline-links" aria-label="Footer links">
              <Link className={isActivePath('/track-order') ? 'is-current' : undefined} aria-current={isActivePath('/track-order') ? 'page' : undefined} href="/track-order">Track an order</Link>
              <Link className={isActivePath('/terms') ? 'is-current' : undefined} aria-current={isActivePath('/terms') ? 'page' : undefined} href="/terms">Terms</Link>
              <Link className={isActivePath('/privacy') ? 'is-current' : undefined} aria-current={isActivePath('/privacy') ? 'page' : undefined} href="/privacy">Privacy</Link>
              <Link className={isActivePath('/refund-policy') ? 'is-current' : undefined} aria-current={isActivePath('/refund-policy') ? 'page' : undefined} href="/refund-policy">Refund policy</Link>
            </nav>
            <span className="footer-pill">₦ NGN · Campus Marketplace</span>
          </div>
          <div className="footer-shell footer-compact-review-wrap">
            <FooterSiteReview variant="compact" pagePath={pathname} />
          </div>
          <div className="footer-shell footer-bottom footer-bottom--compact">
            <p className="footer-copyright">
              <span className="footer-copyright-mark" aria-hidden="true">©</span>
              <span>{currentYear} <strong>Campus Store</strong>. All rights reserved.</span>
              <span className="footer-copyright-sep" aria-hidden="true">·</span>
              <span>Covenant University, Ota, Ogun State.</span>
            </p>
            <div className="footer-trust-pills">
              <span><Icon name="lock" size={12} /> Paystack Secured</span>
              <span><Icon name="shield-check" size={12} /> Verified Campus Shops</span>
            </div>
          </div>
        </footer>
      ) : isUtilityFooter ? (
        <footer className="site-footer site-footer--utility">
          <div className="footer-shell footer-utility-inner">
            <div className="footer-utility-top">
              <div className="footer-utility-brand">
                <Brand footer />
                <p>
                  {headerVariant === 'cart'
                    ? 'Checkout safely with Paystack or direct seller contact across Covenant University.'
                    : 'Seller tools, storefront setup, and campus payouts powered by Campus Store.'}
                </p>
              </div>
              <nav className="footer-inline-links" aria-label="Footer quick links">
                {headerVariant === 'cart' ? (
                  <>
                    <Link href="/explore">Continue shopping</Link>
                    <Link className={isActivePath('/track-order') ? 'is-current' : undefined} aria-current={isActivePath('/track-order') ? 'page' : undefined} href="/track-order">Track an order</Link>
                  </>
                ) : (
                  <>
                    <Link href="/explore">Marketplace</Link>
                    <Link href="/seller-plan">Seller plans</Link>
                    <Link href="/sell">Direct listings</Link>
                  </>
                )}
                <Link className={isActivePath('/support') ? 'is-current' : undefined} aria-current={isActivePath('/support') ? 'page' : undefined} href="/support">Help &amp; Support</Link>
                <Link className={isActivePath('/terms') ? 'is-current' : undefined} aria-current={isActivePath('/terms') ? 'page' : undefined} href="/terms">Terms</Link>
                <Link className={isActivePath('/privacy') ? 'is-current' : undefined} aria-current={isActivePath('/privacy') ? 'page' : undefined} href="/privacy">Privacy</Link>
                <Link className={isActivePath('/refund-policy') ? 'is-current' : undefined} aria-current={isActivePath('/refund-policy') ? 'page' : undefined} href="/refund-policy">Refund policy</Link>
              </nav>
            </div>
            <div className="footer-bottom">
              <p className="footer-copyright">
                <span className="footer-copyright-mark" aria-hidden="true">©</span>
                <span>{currentYear} <strong>Campus Store</strong>. All rights reserved.</span>
                <span className="footer-copyright-sep" aria-hidden="true">·</span>
                <span>Covenant University, Ota, Ogun State.</span>
              </p>
              <div className="footer-trust-pills">
                <span><Icon name="lock" size={12} /> Paystack Secured</span>
                <span>₦ NGN</span>
              </div>
            </div>
            <FooterSiteReview variant="compact" pagePath={pathname} />
          </div>
        </footer>
      ) : (
        <footer className={`site-footer site-footer--rich site-footer--${isLegalPage ? 'legal' : isTrackingPage ? 'tracking' : headerVariant}`}>
          <div className="footer-shell footer-rich-inner">
            <div className="footer-context-banner">
              <div className="footer-context-copy">
                <span className="footer-context-eyebrow">{footerContext.eyebrow}</span>
                <h2>{footerContext.title}</h2>
                <p>{footerContext.copy}</p>
              </div>
              <div className="footer-context-actions">
                <Link className="button button-dark" href={footerContext.primary.href}>
                  <Icon name={footerContext.primary.icon} size={15} />
                  {footerContext.primary.label}
                </Link>
                <Link className="button button-outline" href={footerContext.secondary.href}>
                  {footerContext.secondary.label}
                </Link>
              </div>
            </div>

            <div className="footer-grid">
              <div className="footer-brand-col">
                <Brand footer />
                <p className="footer-brand-desc">
                  The student marketplace - connecting campus shops, direct listings, and verified student sellers in Covenant University.
                </p>
                <div className="footer-meta-badges">
                  <span className="footer-pill"><Icon name="map-pin" size={12} /> Covenant University, Ota</span>
                  <span className="footer-pill">₦ NGN</span>
                </div>
              </div>

              <div className="footer-col">
                <h3>Marketplace</h3>
                <ul>
                  <li><Link className={isActivePath('/') ? 'is-current' : undefined} aria-current={isActivePath('/') ? 'page' : undefined} href="/">Home</Link></li>
                  <li><Link className={isActivePath('/explore') ? 'is-current' : undefined} aria-current={isActivePath('/explore') ? 'page' : undefined} href="/explore">Explore</Link></li>
                  <li><Link className={isActivePath('/stores') ? 'is-current' : undefined} aria-current={isActivePath('/stores') ? 'page' : undefined} href="/stores">All products</Link></li>
                  <li><Link className={isActivePath('/shops') ? 'is-current' : undefined} aria-current={isActivePath('/shops') ? 'page' : undefined} href="/shops">All shops</Link></li>
                  <li><Link className={isActivePath('/cart') ? 'is-current' : undefined} aria-current={isActivePath('/cart') ? 'page' : undefined} href="/cart">Cart{cartCount > 0 ? ` (${cartCount > 99 ? '99+' : cartCount})` : ''}</Link></li>
                </ul>
              </div>

              <div className="footer-col">
                <h3>Orders &amp; Selling</h3>
                <ul>
                  <li><Link className={isActivePath('/track-order') ? 'is-current' : undefined} aria-current={isActivePath('/track-order') ? 'page' : undefined} href="/track-order">Track an order</Link></li>
                  {auth.user ? (
                    <>
                      <li><Link className={isActivePath('/orders') ? 'is-current' : undefined} aria-current={isActivePath('/orders') ? 'page' : undefined} href="/orders">My orders</Link></li>
                      <li><Link className={isActivePath('/favorites') ? 'is-current' : undefined} aria-current={isActivePath('/favorites') ? 'page' : undefined} href="/favorites">Saved favorites</Link></li>
                      <li><Link className={isActivePath('/profile') ? 'is-current' : undefined} aria-current={isActivePath('/profile') ? 'page' : undefined} href="/profile">Account profile</Link></li>
                      {auth.user.role === 'vendor' && (
                        auth.user.storeSlug ? (
                          <>
                            <li><Link href="/seller-admin">My dashboard</Link></li>
                            {auth.user.hasDirectPlus && (
                              <li><Link href="/direct-admin">Direct dashboard</Link></li>
                            )}
                          </>
                        ) : (
                          <>
                            <li>
                              <Link
                                className={isActivePath(auth.user.hasDirectPlus ? '/direct-admin' : '/sell') ? 'is-current' : undefined}
                                aria-current={isActivePath(auth.user.hasDirectPlus ? '/direct-admin' : '/sell') ? 'page' : undefined}
                                href={auth.user.hasDirectPlus ? '/direct-admin' : '/sell'}
                              >
                                {auth.user.hasDirectPlus ? 'My dashboard' : 'Direct listings'}
                              </Link>
                            </li>
                            {auth.user.hasLockedStore && (
                              <li><Link href="/seller-plan?from=seller-admin">Unlock shop</Link></li>
                            )}
                          </>
                        )
                      )}
                    </>
                  ) : (
                    <>
                      <li><Link href="/login">Log in</Link></li>
                      <li><Link href="/register">Create an account</Link></li>
                      <li><Link href="/register">Sell on Campus Store</Link></li>
                    </>
                  )}
                </ul>
              </div>

              <div className="footer-col">
                <h3>Policies &amp; Trust</h3>
                <ul>
                  <li><Link className={isActivePath('/support') ? 'is-current' : undefined} aria-current={isActivePath('/support') ? 'page' : undefined} href="/support">Help Center &amp; Support</Link></li>
                  <li><Link className={isActivePath('/terms') ? 'is-current' : undefined} aria-current={isActivePath('/terms') ? 'page' : undefined} href="/terms">Terms of Service</Link></li>
                  <li><Link className={isActivePath('/privacy') ? 'is-current' : undefined} aria-current={isActivePath('/privacy') ? 'page' : undefined} href="/privacy">Privacy Policy</Link></li>
                  <li><Link className={isActivePath('/refund-policy') ? 'is-current' : undefined} aria-current={isActivePath('/refund-policy') ? 'page' : undefined} href="/refund-policy">Refund &amp; Dispute Policy</Link></li>
                </ul>
                <div className="footer-trust-note">
                  <Icon name="shield-check" size={15} />
                  <span>Verified Pro shops complete CU student ID or @stu.cu.edu.ng checks.</span>
                </div>
              </div>
            </div>

            <FooterSiteReview variant="full" pagePath={pathname} />

            <div className="footer-bottom">
              <p className="footer-copyright">
                <span className="footer-copyright-mark" aria-hidden="true">©</span>
                <span>{currentYear} <strong>Campus Store</strong>. All rights reserved.</span>
                <span className="footer-copyright-sep" aria-hidden="true">·</span>
                <span>Made for campus life at Covenant University, Ota, Ogun State.</span>
              </p>
              <div className="footer-trust-pills">
                <InstallAppButton variant="footer" />
                <span><Icon name="lock" size={12} /> Paystack Secured</span>
                <span><Icon name="shield-check" size={12} /> Verified Campus Shops</span>
              </div>
            </div>
          </div>
        </footer>
      )}
    </div>
  );
}
