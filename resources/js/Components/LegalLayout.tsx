import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Icon from './Icon';
import SiteLayout from './SiteLayout';

export interface LegalTocItem {
  id: string;
  number: string;
  label: string;
}

interface LegalLayoutProps extends PropsWithChildren {
  pageTitle: string;
  active: 'terms' | 'privacy' | 'refund-policy';
  eyebrow: string;
  heading: string;
  subtitle: string;
  summary: string;
  updatedLabel: string;
  toc: LegalTocItem[];
  highlights: { title: string; detail: string }[];
}

const POLICY_TABS: { key: LegalLayoutProps['active']; label: string; href: string }[] = [
  { key: 'terms', label: 'Terms of Service', href: '/terms' },
  { key: 'privacy', label: 'Privacy Policy', href: '/privacy' },
  { key: 'refund-policy', label: 'Refund & Dispute Policy', href: '/refund-policy' },
];

export default function LegalLayout({
  pageTitle,
  active,
  eyebrow,
  heading,
  subtitle,
  summary,
  updatedLabel,
  toc,
  highlights,
  children,
}: LegalLayoutProps) {
  return (
    <SiteLayout title={pageTitle} headerVariant="profile" description={subtitle}>
      <div className="legal-page-wrap">
        <section className="legal-hero">
          <div className="section-shell legal-hero-inner">
            <div className="legal-hero-copy">
              <span className="eyebrow">{eyebrow}</span>
              <h1>{heading}</h1>
              <p className="legal-hero-subtitle">{subtitle}</p>
              <div className="legal-hero-meta">
                <span className="legal-meta-pill"><Icon name="shield-check" size={14} /> {updatedLabel}</span>
                <span className="legal-meta-pill"><Icon name="map-pin" size={14} /> Covenant University, Ota</span>
              </div>
            </div>

            <nav className="legal-tab-bar" aria-label="Campus Store legal policies">
              {POLICY_TABS.map((tab) => (
                <Link
                  key={tab.key}
                  href={tab.href}
                  className={`legal-tab${active === tab.key ? ' is-active' : ''}`}
                  aria-current={active === tab.key ? 'page' : undefined}
                >
                  {tab.label}
                </Link>
              ))}
            </nav>
          </div>
        </section>

        <div className="section-shell legal-content-shell">
          <aside className="legal-sidebar" aria-label="On this page">
            <div className="legal-toc-card">
              <span className="legal-toc-title">On this page</span>
              <ol className="legal-toc-list">
                {toc.map((item) => (
                  <li key={item.id}>
                    <a href={`#${item.id}`}>
                      <span>{item.number}</span>
                      <span>{item.label}</span>
                    </a>
                  </li>
                ))}
              </ol>
            </div>

            <div className="legal-help-card">
              <span className="legal-help-icon" aria-hidden="true"><Icon name="truck" size={18} /></span>
              <h3>Need help with an order?</h3>
              <p>Check live order status, download a Paystack receipt, or open an in-app dispute directly from your order page.</p>
              <div className="legal-help-actions">
                <Link className="button button-dark" href="/track-order">Track an order</Link>
                <Link className="button button-outline" href="/orders">My orders</Link>
              </div>
            </div>
          </aside>

          <div className="legal-main">
            <div className="legal-summary-banner">
              <div className="legal-summary-lead">
                <span className="legal-summary-badge">At a glance</span>
                <p>{summary}</p>
              </div>
              <div className="legal-highlights-grid">
                {highlights.map((item, index) => (
                  <div className="legal-highlight-item" key={index}>
                    <strong>{item.title}</strong>
                    <span>{item.detail}</span>
                  </div>
                ))}
              </div>
            </div>

            <div className="legal-article-stack">
              {children}
            </div>
          </div>
        </div>
      </div>
    </SiteLayout>
  );
}
