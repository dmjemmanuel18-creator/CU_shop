import LegalLayout, { type LegalTocItem } from '../../Components/LegalLayout';

const TOC: LegalTocItem[] = [
  { id: 'marketplace-scope', number: '01', label: 'Campus Marketplace Scope' },
  { id: 'accounts-activation', number: '02', label: 'Accounts & Activation' },
  { id: 'seller-plans-verification', number: '03', label: 'Seller Plans & Verification' },
  { id: 'pricing-payments', number: '04', label: 'Pricing, Checkout & Commissions' },
  { id: 'fulfillment-services', number: '05', label: 'Pickup, Delivery & Services' },
  { id: 'moderation-conduct', number: '06', label: 'Acceptable Use & Moderation' },
];

const HIGHLIGHTS = [
  { title: 'Student-run campus shops', detail: 'Built specifically for Covenant University buyers, student shops, and direct item sellers.' },
  { title: 'Transparent checkout', detail: 'Paystack VAT/commission splits and hall delivery fees are shown clearly before you pay.' },
  { title: 'Audited trust & safety', detail: 'Verified Pro shops complete CU email or student document checks; all moderation is logged.' },
];

export default function Terms() {
  return (
    <LegalLayout
      pageTitle="Terms of Service · Campus Store"
      active="terms"
      eyebrow="CAMPUS STORE LEGAL"
      heading="Terms of Service"
      subtitle="The ground rules for buying, selling, running a student storefront, and using Paystack checkout on Campus Store."
      summary="By creating an account, browsing, or placing an order on Campus Store, you agree to trade honestly with fellow Covenant University community members and follow our campus safety, payment, and verification rules."
      updatedLabel="Effective for Covenant University members"
      toc={TOC}
      highlights={HIGHLIGHTS}
    >
      <article className="legal-article" id="marketplace-scope">
        <span className="legal-article-num">Section 01</span>
        <h2>Campus Marketplace Scope</h2>
        <p>Campus Store provides an online storefront directory, direct item listing hub, and Paystack-powered checkout infrastructure connecting student sellers and campus buyers at Covenant University, Ota, Ogun State.</p>
        <p>Each storefront and direct listing is independently operated by its student seller. Campus Store facilitates discovery, order tracking, notifications, payment routing, and dispute mediation, while sellers remain responsible for product quality, accurate descriptions, and timely campus fulfillment.</p>
      </article>

      <article className="legal-article" id="accounts-activation">
        <span className="legal-article-num">Section 02</span>
        <h2>Accounts &amp; Activation</h2>
        <ul>
          <li>Each user may register with a valid personal or university email address and must activate their account via the email activation link before signing in.</li>
          <li>Duplicate accounts using an already-registered email address are not permitted across buyer or seller roles.</li>
          <li>You are responsible for keeping your password secure and for all activity conducted through your account (including any shared shop managers linked by platform administrators).</li>
          <li>Accounts deactivated by platform administrators are signed out immediately and restricted from ordering, selling, or password recovery until reactivated.</li>
        </ul>
      </article>

      <article className="legal-article" id="seller-plans-verification">
        <span className="legal-article-num">Section 03</span>
        <h2>Seller Plans &amp; Verification</h2>
        <p>Sellers may participate either by opening a storefront on a paid monthly subscription (Basic or Pro) or by listing individual items directly without a shop subject to direct-selling caps.</p>
        <ul>
          <li><strong>Storefront tiers:</strong> Opening and managing a branded storefront requires an active Basic or Pro subscription. Higher tiers unlock unlimited listings, full storefront visual customization, promo tags, and marketplace discovery priority.</li>
          <li><strong>Verified Seller badge:</strong> Reserved for active Pro-tier storefronts that complete student identity verification via a valid <code>@stu.cu.edu.ng</code> confirmation link or an admin-reviewed student ID document.</li>
          <li><strong>Accurate catalog listings:</strong> Sellers must represent product prices, specifications, stock counts, variants, service durations, and hall delivery terms honestly.</li>
        </ul>
      </article>

      <article className="legal-article" id="pricing-payments">
        <span className="legal-article-num">Section 04</span>
        <h2>Pricing, Checkout &amp; Commissions</h2>
        <p>All prices across Campus Store are displayed in Nigerian Naira (₦ NGN). Buyers may check out online through Paystack (when enabled by the seller) or via supported contact checkout channels (WhatsApp, Telegram, Instagram, or Snapchat).</p>
        <ul>
          <li>Online Paystack orders include the applicable platform split commission — the buyer share is clearly itemized as VAT prior to checkout and printed on your downloadable receipt, while the seller share is deducted from settlement payouts.</li>
          <li>Unpaid Paystack checkout sessions automatically expire if not completed, releasing reserved stock back to the seller.</li>
        </ul>
      </article>

      <article className="legal-article" id="fulfillment-services">
        <span className="legal-article-num">Section 05</span>
        <h2>Pickup, Delivery &amp; Bookable Services</h2>
        <p>Sellers define their supported campus pickup spots, hostel delivery zones, per-hall delivery fees, and optional free-delivery thresholds. For bookable campus services (such as tutoring, laundry, hair/makeup, or repairs), both buyer and seller should confirm the requested date, time slot, and any custom notes before fulfillment.</p>
      </article>

      <article className="legal-article" id="moderation-conduct">
        <span className="legal-article-num">Section 06</span>
        <h2>Acceptable Use &amp; Moderation</h2>
        <p>Prohibited, counterfeit, unsafe, misleading, or campus-restricted items are strictly forbidden. Platform administrators may hide listings, suspend shops, moderate abusive reviews, or deactivate accounts when rules are violated. Every moderation action is recorded in the platform audit log with an explicit reason.</p>
      </article>
    </LegalLayout>
  );
}
