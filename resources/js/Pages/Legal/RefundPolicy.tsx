import { Link } from '@inertiajs/react';
import SiteLayout from '../../Components/SiteLayout';

export default function RefundPolicy() {
  return (
    <SiteLayout title="Refund & Dispute Policy · Campus Store" headerVariant="profile">
      <main className="section-shell buyer-feature-page legal-page">
        <span className="eyebrow">CAMPUS STORE LEGAL</span>
        <h1>Refund &amp; Dispute Policy</h1>
        <p className="legal-updated">How cancellations, Paystack refunds, and order issues work</p>

        <section className="account-panel legal-section">
          <h2>1. Unpaid Contact Orders</h2>
          <p>Buyers may cancel pending contact-checkout orders directly from their Order Detail page before fulfillment. Cancelled orders immediately restore reserved product stock.</p>
          <h2>2. Paid Paystack Orders</h2>
          <p>For confirmed online payments, buyers can submit a refund request or open an order dispute directly inside their order page. Sellers and platform administrators review refund requests, and approved refunds are dispatched via Paystack.</p>
          <h2>3. In-App Evidence</h2>
          <p>Order conversations inside Campus Store provide verifiable timestamps and attachments for faster dispute resolution.</p>
        </section>

        <div className="legal-links">
          <Link className="text-link" href="/terms">Terms of Service</Link>
          <Link className="text-link" href="/privacy">Privacy Policy</Link>
        </div>
      </main>
    </SiteLayout>
  );
}
