import type { PropsWithChildren } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { SharedProps } from '../types';
import Icon from './Icon';
import { useCampusCart } from '../lib/cart';

type HeaderVariant = 'home' | 'explore' | 'stores' | 'shops' | 'cart' | 'auth' | 'dashboard' | 'shop-setup' | 'storefront';

interface SiteLayoutProps extends PropsWithChildren {
  title: string;
  headerVariant: HeaderVariant;
  description?: string;
  ogTitle?: string;
  ogImage?: string;
  ogUrl?: string;
}

export function Brand({ footer = false, compact = false, className = '' }: { footer?: boolean; compact?: boolean; className?: string }) {
  return (
    <Link className={`brand${footer ? ' brand-footer' : ''}${compact ? ' brand-compact' : ''}${className ? ` ${className}` : ''}`} href="/" aria-label="Campus Store — Campus Marketplace home">
      <img className="brand-logo" src="/images/campus-store-logo.png" alt="" />
      <span className="brand-copy"><strong>Campus Store</strong><small>Campus Marketplace</small></span>
    </Link>
  );
}

export default function SiteLayout({ title, headerVariant, children, description, ogTitle, ogImage, ogUrl }: SiteLayoutProps) {
  const { auth, flash } = usePage<SharedProps>().props;
  const { count: cartCount } = useCampusCart();
  const showHeader = headerVariant !== 'auth';
  const isPublicPage = ['home', 'explore', 'stores', 'shops', 'cart', 'storefront'].includes(headerVariant);

  return (
    <>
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
          <Brand />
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
          </nav>}
          <div className="nav-actions">
            {headerVariant !== 'cart' && <Link className="nav-cart" href="/cart" aria-label={`Cart${cartCount ? `, ${cartCount} ${cartCount === 1 ? 'item' : 'items'}` : ''}`}>
              <Icon name="cart" size={19} />{cartCount > 0 && <span className="nav-cart-count">{cartCount > 99 ? '99+' : cartCount}</span>}
            </Link>}
            {auth.user ? (
              <>
                <span className="nav-user">Hi, {auth.user.name.split(' ')[0]}</span>
                {isPublicPage && auth.user.role === 'vendor' && <Link className="nav-login" href="/dashboard">My dashboard</Link>}
                <button className="nav-login nav-logout" onClick={() => router.post('/logout')}>Log out</button>
              </>
            ) : (
              <>
                <Link className="nav-login" href="/login">Log in</Link>
                <Link className="button button-small button-dark" href="/register">Open your shop <span aria-hidden="true">↗</span></Link>
              </>
            )}
          </div>
        </div>
      </header>}
      {flash.status && <div className="flash-message" role="status">{flash.status}</div>}
      <main>{children}</main>
      <footer className="site-footer">
        <div className="footer-shell">
          <Brand footer />
          <p>Made for campus life at Covenant University, Ota, Ogun State.</p>
          <div className="hero-note"><span className="avatar-stack" aria-hidden="true"><i>CU</i><i>+</i><i>₦</i></span><span>Campus sellers<br /></span></div>
        </div>
      </footer>
    </>
  );
}
