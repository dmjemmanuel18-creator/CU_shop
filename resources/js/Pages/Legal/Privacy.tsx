import LegalLayout, { type LegalTocItem } from '../../Components/LegalLayout';

const TOC: LegalTocItem[] = [
  { id: 'what-we-collect', number: '01', label: 'Information We Collect' },
  { id: 'how-we-use', number: '02', label: 'How We Use Your Data' },
  { id: 'payments-security', number: '03', label: 'Payments & Financial Data' },
  { id: 'notifications-channels', number: '04', label: 'Notifications & Messaging' },
  { id: 'verification-records', number: '05', label: 'Student Verification Records' },
  { id: 'your-controls', number: '06', label: 'Your Privacy Controls' },
];

const HIGHLIGHTS = [
  { title: 'Minimal campus data', detail: 'We collect only the details needed to fulfill orders, verify student sellers, and keep accounts secure.' },
  { title: 'Paystack handles cards', detail: 'Campus Store never stores your full card number or CVV - all card/bank payments run on Paystack.' },
  { title: 'You control alerts', detail: 'Toggle Gmail, WhatsApp, and Telegram notifications anytime from your account profile.' },
];

export default function Privacy() {
  return (
    <LegalLayout
      pageTitle="Privacy Policy · Campus Store"
      active="privacy"
      eyebrow="CAMPUS STORE LEGAL"
      heading="Privacy Policy"
      subtitle="How Campus Store collects, uses, protects, and lets you manage your account, order, and verification information."
      summary="We treat student and campus data with care. Your contact, hostel, and order details are shared only with the specific seller fulfilling your order and trusted payment infrastructure (Paystack)."
      updatedLabel="Campus Data Protection Standard"
      toc={TOC}
      highlights={HIGHLIGHTS}
    >
      <article className="legal-article" id="what-we-collect">
        <span className="legal-article-num">Section 01</span>
        <h2>Information We Collect</h2>
        <ul>
          <li><strong>Account profile:</strong> Your name, email address, password (stored as a secure one-way hash), optional phone number, and optional Matric/Reg No.</li>
          <li><strong>Campus delivery &amp; billing details:</strong> Optional hostel/hall, room number, and pickup preferences you provide during signup, profile updates, or checkout.</li>
          <li><strong>Orders &amp; activity:</strong> Cart items synced to your account, order history, receipts, service bookings, saved favorites, reviews, and in-app order chat messages.</li>
          <li><strong>Seller payout &amp; storefront info:</strong> Storefront branding, public contact handles (WhatsApp/Telegram/Instagram/Snapchat), and bank settlement subaccount details configured for Paystack payouts.</li>
        </ul>
      </article>

      <article className="legal-article" id="how-we-use">
        <span className="legal-article-num">Section 02</span>
        <h2>How We Use Your Data</h2>
        <p>We use your information strictly to operate and improve the Covenant University marketplace:</p>
        <ul>
          <li>Process orders, generate order numbers and downloadable VAT receipts, and enable guest or signed-in order tracking.</li>
          <li>Share necessary delivery details (name, phone number, pickup/hall destination, and order notes) with the seller fulfilling your purchase.</li>
          <li>Send account activation links, password recovery emails, order status alerts, and low-stock notifications.</li>
          <li>Review moderation reports, process refund requests, and resolve buyer-seller disputes with verifiable in-app evidence.</li>
        </ul>
      </article>

      <article className="legal-article" id="payments-security">
        <span className="legal-article-num">Section 03</span>
        <h2>Payments &amp; Financial Data</h2>
        <p>All online card, bank transfer, and USSD transactions are processed directly by <strong>Paystack</strong>. Campus Store stores only transaction references, payment statuses, split fee breakdowns, and seller subaccount codes needed for order confirmation, receipts, and payout reconciliation - never raw payment card numbers or PINs.</p>
      </article>

      <article className="legal-article" id="notifications-channels">
        <span className="legal-article-num">Section 04</span>
        <h2>Notifications &amp; Messaging</h2>
        <p>Campus Store delivers order updates and alerts via email (Gmail), in-app notifications, and optional WhatsApp or Telegram integrations when you provide your handle or chat ID. You can turn individual notification channels on or off at any time in your Profile settings.</p>
        <p>In-app order chat messages are visible to the buyer, the fulfilling seller, and platform administrators reviewing an open dispute or refund.</p>
      </article>

      <article className="legal-article" id="verification-records">
        <span className="legal-article-num">Section 05</span>
        <h2>Student Verification Records</h2>
        <p>When a Pro-tier seller applies for a Verified badge using a <code>@stu.cu.edu.ng</code> email or by uploading a student ID document, those verification records are used solely to confirm Covenant University affiliation. Uploaded verification documents are accessible only to authorized platform administrators and are never displayed publicly on storefronts.</p>
      </article>

      <article className="legal-article" id="your-controls">
        <span className="legal-article-num">Section 06</span>
        <h2>Your Privacy Controls</h2>
        <ul>
          <li>Update your name, contact details, hostel/room info, password, and notification preferences anytime from your Profile page.</li>
          <li>Manage or remove saved favorites and cart items directly from your account.</li>
          <li>Platform administrators protect their console access with opt-in two-factor authentication (TOTP) and audited action logs.</li>
        </ul>
      </article>
    </LegalLayout>
  );
}
