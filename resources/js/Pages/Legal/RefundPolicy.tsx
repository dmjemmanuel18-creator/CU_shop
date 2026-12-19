import LegalLayout, { type LegalTocItem } from '../../Components/LegalLayout';

const TOC: LegalTocItem[] = [
  { id: 'unpaid-cancellations', number: '01', label: 'Unpaid Contact Orders' },
  { id: 'paystack-refunds', number: '02', label: 'Paid Paystack Refunds' },
  { id: 'dispute-process', number: '03', label: 'Opening an Order Dispute' },
  { id: 'in-app-evidence', number: '04', label: 'In-App Evidence & Chat' },
  { id: 'service-bookings', number: '05', label: 'Service Bookings & Slots' },
  { id: 'timelines-payouts', number: '06', label: 'Settlement & Timelines' },
];

const HIGHLIGHTS = [
  { title: 'Instant unpaid cancel', detail: 'Pending contact orders can be cancelled before fulfillment with immediate stock restoration.' },
  { title: 'Paystack refund flow', detail: 'Submit refund requests directly on your Order Detail page for seller and admin review.' },
  { title: 'Timestamped chat', detail: 'Use in-app order chat so administrators have verifiable records if a dispute arises.' },
];

export default function RefundPolicy() {
  return (
    <LegalLayout
      pageTitle="Refund & Dispute Policy · Campus Store"
      active="refund-policy"
      eyebrow="CAMPUS STORE LEGAL"
      heading="Refund & Dispute Policy"
      subtitle="Clear, fair procedures for order cancellations, Paystack refunds, and resolving campus fulfillment issues."
      summary="Whether you checked out via Paystack or direct seller contact, Campus Store gives you structured self-service tools to cancel unpaid orders, request refunds, and escalate issues with verifiable in-app records."
      updatedLabel="Buyer & Seller Protection Guide"
      toc={TOC}
      highlights={HIGHLIGHTS}
    >
      <article className="legal-article" id="unpaid-cancellations">
        <span className="legal-article-num">Section 01</span>
        <h2>Unpaid Contact Orders</h2>
        <p>For orders placed through contact checkout (WhatsApp, Telegram, Instagram, or Snapchat) that have not yet been paid or fulfilled, buyers may cancel the order directly from their Order Detail page.</p>
        <ul>
          <li>Cancelling a pending unpaid order immediately restores reserved product or variant stock to the seller.</li>
          <li>Sellers may also cancel unconfirmed contact orders if an item becomes unavailable or the buyer does not follow through within a reasonable window.</li>
        </ul>
      </article>

      <article className="legal-article" id="paystack-refunds">
        <span className="legal-article-num">Section 02</span>
        <h2>Paid Paystack Orders &amp; Refunds</h2>
        <p>If you paid online with Paystack and did not receive your order, received a significantly different or defective item, or agreed on a cancellation with the seller, you can submit a refund request directly from your Order Detail page.</p>
        <ul>
          <li>Include a clear reason, any helpful details, and the requested refund amount (full or partial).</li>
          <li>The seller and platform administrators review refund requests alongside the order status and conversation history.</li>
          <li>Once approved, refunds are initiated back to your original payment method through Paystack and logged on your order timeline.</li>
        </ul>
      </article>

      <article className="legal-article" id="dispute-process">
        <span className="legal-article-num">Section 03</span>
        <h2>Opening an Order Dispute</h2>
        <p>If you and a seller cannot resolve a delivery delay, missing item, or quality issue directly, you can open a formal Order Dispute from the Order Detail page:</p>
        <ul>
          <li><strong>Step 1 — Report the issue:</strong> Select a clear reason and describe what happened. The seller is notified immediately.</li>
          <li><strong>Step 2 — Seller response:</strong> The seller can respond with delivery proof, replacement options, or refund agreement.</li>
          <li><strong>Step 3 — Admin resolution:</strong> Platform administrators review the dispute, chat history, and fulfillment logs to issue a binding resolution.</li>
        </ul>
      </article>

      <article className="legal-article" id="in-app-evidence">
        <span className="legal-article-num">Section 04</span>
        <h2>In-App Evidence &amp; Order Chat</h2>
        <p>We strongly encourage keeping delivery handoff confirmations, variant clarifications, and issue discussions inside the Campus Store order chat. In-app messages carry tamper-proof timestamps tied to the order number, enabling faster and fairer dispute outcomes than screenshots from external messaging apps.</p>
      </article>

      <article className="legal-article" id="service-bookings">
        <span className="legal-article-num">Section 05</span>
        <h2>Bookable Campus Services</h2>
        <p>For campus services (such as tutoring, laundry, hair/makeup, or repairs), please communicate reschedule or cancellation requests well before the booked time slot. Once a service has been satisfactorily rendered at the agreed slot, refunds apply only if the service was not delivered as agreed.</p>
      </article>

      <article className="legal-article" id="timelines-payouts">
        <span className="legal-article-num">Section 06</span>
        <h2>Processing Timelines &amp; Payouts</h2>
        <p>Once a Paystack refund is approved by a platform administrator, Paystack processes the reversal to your bank or card according to standard Nigerian banking settlement windows (typically 3-10 business days depending on your bank). Approved refunds are reflected automatically in seller payout reconciliation records.</p>
      </article>
    </LegalLayout>
  );
}
