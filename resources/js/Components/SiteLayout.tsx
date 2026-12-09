import type { PropsWithChildren } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { SharedProps } from '../types';

interface SiteLayoutProps extends PropsWithChildren {
  title: string;
}

export default function SiteLayout({ title, children }: SiteLayoutProps) {
  const { auth, flash } = usePage<SharedProps>().props;

  return (
    <>
      <Head title={title}>
        <meta name="description" content="Discover student-run stores and campus finds at Covenant University, Ota, Ogun State." />
        <meta name="theme-color" content="#f5f5ef" />
      </Head>
      <header className="site-header">
        <div className="nav-shell">
          <Link className="brand" href="/" aria-label="CU Shop home">
            <span className="brand-mark" aria-hidden="true"><span /><span /><span /></span>
            <span>cu<span className="brand-light">shop</span></span>
          </Link>
          <nav className="main-nav" aria-label="Main navigation">
            <Link href="/explore">Explore</Link>
            <Link href="/#how-it-works">How it works</Link>
          </nav>
          <div className="nav-actions">
            {auth.user ? (
              <>
                <span className="nav-user">Hi, {auth.user.name.split(' ')[0]}</span>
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
      </header>
      {flash.status && <div className="flash-message" role="status">{flash.status}</div>}
      <main>{children}</main>
      <footer className="site-footer">
        <div className="footer-shell">
          <Link className="brand brand-footer" href="/">
            <span className="brand-mark" aria-hidden="true"><span /><span /><span /></span>
            <span>cu<span className="brand-light">shop</span></span>
          </Link>
          <p>Made for campus life at Covenant University, Ota, Ogun State.</p>
          <div className="hero-note"><span className="avatar-stack" aria-hidden="true"><i>CU</i><i>+</i><i>₦</i></span><span>Campus sellers<br /></span></div>
        </div>
      </footer>
    </>
  );
}
