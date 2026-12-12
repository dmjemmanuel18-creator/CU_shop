import { useState } from 'react';
import { router } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import OrderChatPanel, { type OrderChatMessage } from '../../Components/OrderChatPanel';
import { formatNaira } from '../../lib/format';

type RefundRow = {
  id: number;
  orderNumber: string;
  paymentStatus: string;
  storeName: string;
  buyerName: string;
  amount: number;
  reason: string;
  details: string | null;
  status: string;
  paystackReference: string | null;
  reviewNote: string | null;
};

type DisputeRow = {
  id: number;
  orderNumber: string;
  storeName: string;
  buyerName: string;
  reason: string;
  details: string;
  status: string;
  sellerResponse: string | null;
  adminResolution: string | null;
  messages?: OrderChatMessage[];
};

type Props = {
  badges: AdminBadges;
  refunds: RefundRow[];
  disputes: DisputeRow[];
};

export default function DisputesRefunds({ badges, refunds, disputes }: Props) {
  const [refundModal, setRefundModal] = useState<{ refund: RefundRow; action: 'approve' | 'reject' } | null>(null);
  const [disputeModal, setDisputeModal] = useState<{ dispute: DisputeRow; status: 'resolved' | 'closed' } | null>(null);

  return (
    <PlatformAdminLayout title="Refunds & disputes" active="disputes" badges={badges}>
      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">PAYSTACK REFUNDS</span><h2>Refund requests ({refunds.length})</h2></div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Order</th><th>Shop / Buyer</th><th>Reason</th><th>Status</th><th className="is-right">Amount &amp; actions</th></tr>
            </thead>
            <tbody>
              {refunds.map((refund) => (
                <tr key={refund.id}>
                  <td><strong>#{refund.orderNumber}</strong><small>{refund.paymentStatus}</small></td>
                  <td><strong>{refund.storeName}</strong><small>{refund.buyerName}</small></td>
                  <td><strong>{refund.reason}</strong><small>{refund.details || refund.reviewNote || '—'}</small></td>
                  <td><span className={`admin-tag admin-tag--${refund.status}`}>{refund.status}</span></td>
                  <td className="is-right">
                    <strong>{formatNaira(refund.amount)}</strong>
                    {['requested', 'failed'].includes(refund.status) && (
                      <div className="platform-inline-actions" style={{ justifyContent: 'flex-end', marginTop: 6 }}>
                        <button type="button" className="admin-button admin-button--primary" onClick={() => setRefundModal({ refund, action: 'approve' })}>Approve refund</button>
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setRefundModal({ refund, action: 'reject' })}>Reject</button>
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">ORDER ISSUES</span><h2>Order disputes ({disputes.length})</h2></div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Order</th><th>Shop / Buyer</th><th>Details</th><th>Status</th><th className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {disputes.map((dispute) => (
                <tr key={dispute.id}>
                  <td><strong>#{dispute.orderNumber}</strong></td>
                  <td><strong>{dispute.storeName}</strong><small>{dispute.buyerName}</small></td>
                  <td>
                    <strong>{dispute.reason}</strong>
                    <small>{dispute.details}</small>
                    {dispute.sellerResponse && <small>Seller: {dispute.sellerResponse}</small>}
                    {dispute.adminResolution && <small>Resolution: {dispute.adminResolution}</small>}
                    {(dispute.messages?.length ?? 0) > 0 && (
                      <details style={{ marginTop: 8 }}>
                        <summary style={{ cursor: 'pointer', fontSize: 12.5, fontWeight: 600 }}>
                          View verified order chat ({dispute.messages?.length})
                        </summary>
                        <div style={{ marginTop: 8 }}>
                          <OrderChatPanel orderNumber={dispute.orderNumber} messages={dispute.messages ?? []} readOnly />
                        </div>
                      </details>
                    )}
                  </td>
                  <td><span className="admin-tag">{dispute.status.replaceAll('_', ' ')}</span></td>
                  <td className="is-right">
                    {['open', 'seller_responded'].includes(dispute.status) && (
                      <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                        <button type="button" className="admin-button admin-button--primary" onClick={() => setDisputeModal({ dispute, status: 'resolved' })}>Resolve</button>
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setDisputeModal({ dispute, status: 'closed' })}>Close</button>
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <AdminReasonModal
        open={Boolean(refundModal)}
        title={refundModal ? `${refundModal.action === 'approve' ? 'Approve Paystack refund' : 'Reject refund'} for #${refundModal.refund.orderNumber}` : ''}
        description={refundModal?.action === 'approve' ? 'Initiates a real Paystack refund for this order and logs the action.' : 'Declines the refund request and notifies the buyer.'}
        confirmLabel={refundModal?.action === 'approve' ? 'Confirm refund' : 'Reject refund'}
        onClose={() => setRefundModal(null)}
        onConfirm={(reason) => {
          if (!refundModal) return;
          router.post(`/admin/refunds/${refundModal.refund.id}/${refundModal.action}`, { reason }, {
            preserveScroll: true,
            onSuccess: () => setRefundModal(null),
          });
        }}
      />

      <AdminReasonModal
        open={Boolean(disputeModal)}
        title={disputeModal ? `${disputeModal.status === 'resolved' ? 'Resolve' : 'Close'} dispute #${disputeModal.dispute.id}` : ''}
        description="Resolution notes are saved to the dispute and emailed to the buyer."
        confirmLabel="Save resolution"
        onClose={() => setDisputeModal(null)}
        onConfirm={(reason) => {
          if (!disputeModal) return;
          router.post(`/admin/disputes/${disputeModal.dispute.id}/resolve`, {
            status: disputeModal.status,
            reason,
          }, { preserveScroll: true, onSuccess: () => setDisputeModal(null) });
        }}
      />
    </PlatformAdminLayout>
  );
}
