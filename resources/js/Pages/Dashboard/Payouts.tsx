import { router } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import { formatDate, formatNaira } from '../../lib/format';

type SettlementRow = {
  id: number;
  settlementId: string;
  status: string;
  currency: string;
  totalAmount: number;
  totalFees: number;
  totalProcessed: number;
  settlementDate: string | null;
};

type ChargebackRow = {
  id: number;
  disputeId: string;
  paymentReference: string | null;
  amount: number;
  status: string;
  reason: string | null;
  dueAt: string | null;
};

type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  summary: {
    grossSales: number;
    buyerVatCollected: number;
    platformCommission: number;
    sellerCommissionShare: number;
    paystackFees: number;
    refundsTotal: number;
    estimatedNetSellerPayout: number;
    commissionRate: number;
    subaccountConnected: boolean;
    bankName: string | null;
    accountLastFour: string | null;
    providerSettlementAvailable: boolean;
    providerSettlementNote: string;
  };
  ledger: {
    id: number;
    orderNumber: string;
    paymentStatus: string;
    paymentReference: string | null;
    grossTotal: number;
    buyerVat: number;
    sellerCommission: number;
    paymentFee: number;
    estimatedPayout: number;
    paidAt: string | null;
  }[];
  settlements?: SettlementRow[];
  chargebacks?: ChargebackRow[];
};

export default function Payouts({ activeStore, stores, summary, ledger, settlements = [], chargebacks = [] }: Props) {
  const storeSlug = encodeURIComponent(activeStore.slug);

  return (
    <AdminLayout
      title="Payouts"
      active="payouts"
      stores={stores}
      activeStore={activeStore}
      actions={
        <div className="platform-inline-actions">
          <button
            type="button"
            className="admin-button admin-button--outline"
            onClick={() => router.post(`/seller-admin/stores/${storeSlug}/payouts/sync`)}
          >
            Sync settlements
          </button>
          <a className="admin-button admin-button--outline" href={`/seller-admin/stores/${storeSlug}/export/payouts.csv`}>
            Export CSV
          </a>
          <a className="admin-button admin-button--primary" href={`/seller-admin/stores/${storeSlug}/payouts/statement`} target="_blank" rel="noreferrer">
            Print statement
          </a>
        </div>
      }
    >
      <section className="admin-stat-grid">
        <article className="admin-stat-card">
          <span className="admin-stat-icon admin-tone-green"><Icon name="wallet" size={18} /></span>
          <span className="admin-stat-label">Estimated net payout</span>
          <strong>{formatNaira(summary.estimatedNetSellerPayout)}</strong>
          <small>After seller commission &amp; fees</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-icon admin-tone-amber"><Icon name="chart" size={18} /></span>
          <span className="admin-stat-label">Gross online sales</span>
          <strong>{formatNaira(summary.grossSales)}</strong>
          <small>VAT collected: {formatNaira(summary.buyerVatCollected)}</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-icon admin-tone-violet"><Icon name="bag" size={18} /></span>
          <span className="admin-stat-label">Deductions &amp; refunds</span>
          <strong>{formatNaira(summary.sellerCommissionShare + summary.paystackFees + summary.refundsTotal)}</strong>
          <small>Seller commission {formatNaira(summary.sellerCommissionShare)} · Fees {formatNaira(summary.paystackFees)}</small>
        </article>
      </section>

      <div className="admin-payout-timing-notice" role="note">
        <span className="admin-payout-timing-icon" aria-hidden="true"><Icon name="wallet" size={18} /></span>
        <div>
          <strong>Paystack payout timing (T+1 business day)</strong>
          <p>Online payments are split automatically to your connected bank account via Paystack, but payouts are <b>not instant</b>. Paystack settles paid transactions on a <b>T+1 business day</b> cycle (excluding weekends and public holidays). Estimated net amounts appear below immediately after payment is confirmed.</p>
        </div>
      </div>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">PAYOUT ACCOUNT &amp; RECONCILIATION</span>
            <h2>{summary.subaccountConnected ? `${summary.bankName ?? 'Bank'} (•••• ${summary.accountLastFour ?? '0000'})` : 'No payout subaccount connected'}</h2>
            <p>{summary.providerSettlementNote}</p>
          </div>
          <span className="admin-tag">{summary.commissionRate}% tier commission</span>
        </div>

        {ledger.length === 0 ? (
          <div className="admin-empty-state">
            <span><Icon name="wallet" size={22} /></span>
            <h3>No online payout transactions yet</h3>
            <p>Completed Paystack orders for {activeStore.name} will appear in this reconciliation ledger.</p>
          </div>
        ) : (
          <div className="admin-table-wrap">
            <table className="admin-table">
              <caption className="sr-only">Online payout reconciliation ledger</caption>
              <thead>
                <tr>
                  <th scope="col">Order</th>
                  <th scope="col">Status</th>
                  <th scope="col">Gross</th>
                  <th scope="col">Buyer VAT</th>
                  <th scope="col">Seller share</th>
                  <th scope="col">Fees</th>
                  <th scope="col" className="is-right">Est. payout</th>
                </tr>
              </thead>
              <tbody>
                {ledger.map((row) => (
                  <tr key={row.id}>
                    <td>
                      <strong>#{row.orderNumber}</strong>
                      <small>{row.paymentReference || '-'}</small>
                    </td>
                    <td><span className={`admin-tag admin-tag--${row.paymentStatus}`}>{row.paymentStatus.replaceAll('_', ' ')}</span></td>
                    <td>{formatNaira(row.grossTotal)}</td>
                    <td>{formatNaira(row.buyerVat)}</td>
                    <td>{formatNaira(row.sellerCommission)}</td>
                    <td>{formatNaira(row.paymentFee)}</td>
                    <td className="is-right"><strong>{formatNaira(row.estimatedPayout)}</strong></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      {settlements.length > 0 && (
        <section className="admin-panel">
          <div className="admin-section-heading">
            <div>
              <span className="admin-eyebrow">PAYSTACK BANK SETTLEMENTS</span>
              <h2>Synced settlement batches ({settlements.length})</h2>
            </div>
          </div>
          <div className="admin-table-wrap">
            <table className="admin-table">
              <caption className="sr-only">Synced Paystack settlement batches</caption>
              <thead>
                <tr>
                  <th scope="col">Batch ID</th>
                  <th scope="col">Status</th>
                  <th scope="col">Total processed</th>
                  <th scope="col">Fees</th>
                  <th scope="col" className="is-right">Net settled</th>
                </tr>
              </thead>
              <tbody>
                {settlements.map((batch) => (
                  <tr key={batch.id}>
                    <td>
                      <strong>#{batch.settlementId}</strong>
                      <small>{formatDate(batch.settlementDate)}</small>
                    </td>
                    <td><span className="admin-tag admin-tag--live">{batch.status}</span></td>
                    <td>{formatNaira(batch.totalProcessed)}</td>
                    <td>{formatNaira(batch.totalFees)}</td>
                    <td className="is-right"><strong>{formatNaira(batch.totalAmount)}</strong></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}

      {chargebacks.length > 0 && (
        <section className="admin-panel">
          <div className="admin-section-heading">
            <div>
              <span className="admin-eyebrow">BANK DISPUTES</span>
              <h2>Paystack chargebacks ({chargebacks.length})</h2>
            </div>
          </div>
          <div className="admin-table-wrap">
            <table className="admin-table">
              <caption className="sr-only">Paystack chargebacks</caption>
              <thead>
                <tr>
                  <th scope="col">Dispute ID</th>
                  <th scope="col">Reference</th>
                  <th scope="col">Status</th>
                  <th scope="col">Reason</th>
                  <th scope="col" className="is-right">Amount</th>
                </tr>
              </thead>
              <tbody>
                {chargebacks.map((item) => (
                  <tr key={item.id}>
                    <td><strong>{item.disputeId}</strong></td>
                    <td>{item.paymentReference || '-'}</td>
                    <td><span className="admin-tag admin-tag--pending">{item.status}</span></td>
                    <td>{item.reason || '-'}</td>
                    <td className="is-right"><strong>{formatNaira(item.amount)}</strong></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}
    </AdminLayout>
  );
}
