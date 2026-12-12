import { Link } from '@inertiajs/react';
import SiteLayout from '../../Components/SiteLayout';

export default function Terms() {
  return (
    <SiteLayout title="Terms of Service · Campus Store" headerVariant="profile">
      <main className="section-shell buyer-feature-page legal-page">
        <span className="eyebrow">CAMPUS STORE LEGAL</span>
        <h1>Terms of Service</h1>
        <p className="legal-updated">Effective for Covenant University Marketplace members</p>

        <section className="account-panel legal-section">
          <h2>1. Campus Marketplace Scope</h2>
          <p>Campus Store provides an online storefront directory and Paystack-powered checkout infrastructure connecting student sellers and campus buyers at Covenant University, Ota.</p>
          <h2>2. Seller Responsibilities</h2>
          <p>Sellers must represent products, service durations, stock levels, and hall delivery terms honestly. Verified badges are reserved for Pro-tier storefronts that complete student email (@stu.cu.edu.ng) or student document verification.</p>
          <h2>3. Acceptable Use &amp; Moderation</h2>
          <p>Prohibited, counterfeit, or hazardous items may be hidden or suspended by platform administrators with an audited moderation notice.</p>
        </section>

        <div className="legal-links">
          <Link className="text-link" href="/privacy">Privacy Policy</Link>
          <Link className="text-link" href="/refund-policy">Refund &amp; Dispute Policy</Link>
        </div>
      </main>
    </SiteLayout>
  );
}
