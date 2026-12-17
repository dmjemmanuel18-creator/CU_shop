import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import OrderChatPanel, { type OrderChatMessage } from '../../Components/OrderChatPanel';
import PaginationControls from '../../Components/PaginationControls';
import AccessibleDialog from '../../Components/AccessibleDialog';
import { formatNaira } from '../../lib/format';
import type { PaginatedData } from '../../types';

type RefundRow = {
  id: number;
  orderId: number;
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
  orderId: number;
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
  refunds: PaginatedData<RefundRow>;
  disputes: PaginatedData<DisputeRow>;
  search: string;
  refundStatusFilter: string;
  disputeStatusFilter: string;
  orderOptions: { id: number; orderNumber: string; storeName: string; buyerName: string; total: number }[];
};

export default function DisputesRefunds({ badges, refunds, disputes, search, refundStatusFilter, disputeStatusFilter, orderOptions }: Props) {
  const [query, setQuery] = useState(search);
  const [refundModal, setRefundModal] = useState<{ refund: RefundRow; action: 'approve' | 'reject' } | null>(null);
  const [disputeModal, setDisputeModal] = useState<{ dispute: DisputeRow; status: 'resolved' | 'closed' } | null>(null);
  const [refundCrudOpen, setRefundCrudOpen] = useState(false);
  const [editingRefund, setEditingRefund] = useState<RefundRow | null>(null);
  const [disputeCrudOpen, setDisputeCrudOpen] = useState(false);
  const [editingDispute, setEditingDispute] = useState<DisputeRow | null>(null);

  const refundForm = useForm({
    order_id: orderOptions[0]?.id ? String(orderOptions[0].id) : '',
    amount: orderOptions[0]?.total ? String(orderOptions[0].total) : '0',
    reason: '',
    details: '',
    status: 'requested',
    review_note: '',
  });

  const disputeForm = useForm({
    order_id: orderOptions[0]?.id ? String(orderOptions[0].id) : '',
    reason: '',
    details: '',
    status: 'open',
    seller_response: '',
    admin_resolution: '',
  });

  function submitRefundCrud(e: FormEvent) {
    e.preventDefault();
    if (editingRefund) {
      refundForm.put(`/admin/refunds/${editingRefund.id}`, {
        preserveScroll: true,
        onSuccess: () => { setRefundCrudOpen(false); setEditingRefund(null); },
      });
    } else {
      refundForm.post('/admin/refunds', {
        preserveScroll: true,
        onSuccess: () => setRefundCrudOpen(false),
      });
    }
  }

  function submitDisputeCrud(e: FormEvent) {
    e.preventDefault();
    if (editingDispute) {
      disputeForm.put(`/admin/disputes/${editingDispute.id}`, {
        preserveScroll: true,
        onSuccess: () => { setDisputeCrudOpen(false); setEditingDispute(null); },
      });
    } else {
      disputeForm.post('/admin/disputes', {
        preserveScroll: true,
        onSuccess: () => setDisputeCrudOpen(false),
      });
    }
  }

  return (
    <PlatformAdminLayout title="Refunds & disputes" active="disputes" badges={badges}>
      <section className="admin-panel" style={{ marginBottom: 18 }}>
        <div className="admin-list-toolbar">
          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              router.get('/admin/disputes', { q: query || undefined, refund_status: refundStatusFilter, dispute_status: disputeStatusFilter }, { preserveState: true, preserveScroll: true });
            }}
          >
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search order #, shop, buyer, or reason" />
          </form>
        </div>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">PAYSTACK REFUNDS</span><h2>Refund requests ({refunds.total})</h2></div>
          <button
            type="button"
            className="admin-button admin-button--primary"
            onClick={() => {
              setEditingRefund(null);
              refundForm.reset();
              setRefundCrudOpen(true);
            }}
          >
            + Create refund
          </button>
        </div>
        <div className="admin-filter-tabs" style={{ marginBottom: 14 }}>
          {['all', 'requested', 'approved', 'processing', 'refunded', 'rejected', 'failed'].map((rs) => (
            <button
              key={rs}
              type="button"
              className={refundStatusFilter === rs ? 'is-active' : ''}
              onClick={() => router.get('/admin/disputes', { q: query || undefined, refund_status: rs, dispute_status: disputeStatusFilter }, { preserveState: true, preserveScroll: true })}
            >
              {rs}
            </button>
          ))}
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Refund requests</caption>
            <thead>
              <tr><th scope="col">Order</th><th scope="col">Shop / Buyer</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col" className="is-right">Amount &amp; actions</th></tr>
            </thead>
            <tbody>
              {refunds.data.map((refund) => (
                <tr key={refund.id}>
                  <td><strong>#{refund.orderNumber}</strong><small>{refund.paymentStatus}</small></td>
                  <td><strong>{refund.storeName}</strong><small>{refund.buyerName}</small></td>
                  <td><strong>{refund.reason}</strong><small>{refund.details || refund.reviewNote || '—'}</small></td>
                  <td><span className={`admin-tag admin-tag--${refund.status}`}>{refund.status}</span></td>
                  <td className="is-right">
                    <strong>{formatNaira(refund.amount)}</strong>
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end', marginTop: 6 }}>
                      {['requested', 'failed'].includes(refund.status) && (
                        <>
                          <button type="button" className="admin-button admin-button--primary" aria-label={`Approve refund for order #${refund.orderNumber}`} onClick={() => setRefundModal({ refund, action: 'approve' })}>Approve</button>
                          <button type="button" className="admin-button admin-button--outline" aria-label={`Reject refund for order #${refund.orderNumber}`} onClick={() => setRefundModal({ refund, action: 'reject' })}>Reject</button>
                        </>
                      )}
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Edit refund #${refund.id} for order #${refund.orderNumber}`}
                        onClick={() => {
                          setEditingRefund(refund);
                          refundForm.setData({
                            order_id: String(refund.orderId),
                            amount: String(refund.amount),
                            reason: refund.reason,
                            details: refund.details ?? '',
                            status: refund.status,
                            review_note: refund.reviewNote ?? '',
                          });
                          setRefundCrudOpen(true);
                        }}
                      >
                        Edit
                      </button>
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Delete refund #${refund.id} for order #${refund.orderNumber}`}
                        onClick={() => { if (window.confirm(`Delete refund #${refund.id}?`)) router.delete(`/admin/refunds/${refund.id}`, { preserveScroll: true }); }}
                      >
                        Delete
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
              {refunds.data.length === 0 && (
                <tr><td colSpan={5} className="text-center py-6 text-slate-500">No refund requests match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={refunds} label="refund requests" />
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">ORDER ISSUES</span><h2>Order disputes ({disputes.total})</h2></div>
          <button
            type="button"
            className="admin-button admin-button--primary"
            onClick={() => {
              setEditingDispute(null);
              disputeForm.reset();
              setDisputeCrudOpen(true);
            }}
          >
            + Create dispute
          </button>
        </div>
        <div className="admin-filter-tabs" style={{ marginBottom: 14 }}>
          {['all', 'open', 'investigating', 'resolved_refund', 'resolved_dismissed', 'closed'].map((ds) => (
            <button
              key={ds}
              type="button"
              className={disputeStatusFilter === ds ? 'is-active' : ''}
              onClick={() => router.get('/admin/disputes', { q: query || undefined, refund_status: refundStatusFilter, dispute_status: ds }, { preserveState: true, preserveScroll: true })}
            >
              {ds.replaceAll('_', ' ')}
            </button>
          ))}
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Order disputes</caption>
            <thead>
              <tr><th scope="col">Order</th><th scope="col">Shop / Buyer</th><th scope="col">Details</th><th scope="col">Status</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {disputes.data.map((dispute) => (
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
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      {['open', 'seller_responded'].includes(dispute.status) && (
                        <>
                          <button type="button" className="admin-button admin-button--primary" aria-label={`Resolve dispute for order #${dispute.orderNumber}`} onClick={() => setDisputeModal({ dispute, status: 'resolved' })}>Resolve</button>
                          <button type="button" className="admin-button admin-button--outline" aria-label={`Close dispute for order #${dispute.orderNumber}`} onClick={() => setDisputeModal({ dispute, status: 'closed' })}>Close</button>
                        </>
                      )}
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Edit dispute #${dispute.id} for order #${dispute.orderNumber}`}
                        onClick={() => {
                          setEditingDispute(dispute);
                          disputeForm.setData({
                            order_id: String(dispute.orderId),
                            reason: dispute.reason,
                            details: dispute.details,
                            status: dispute.status,
                            seller_response: dispute.sellerResponse ?? '',
                            admin_resolution: dispute.adminResolution ?? '',
                          });
                          setDisputeCrudOpen(true);
                        }}
                      >
                        Edit
                      </button>
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Delete dispute #${dispute.id} for order #${dispute.orderNumber}`}
                        onClick={() => { if (window.confirm(`Delete dispute #${dispute.id}?`)) router.delete(`/admin/disputes/${dispute.id}`, { preserveScroll: true }); }}
                      >
                        Delete
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
              {disputes.data.length === 0 && (
                <tr><td colSpan={5} className="text-center py-6 text-slate-500">No disputes match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={disputes} label="disputes" />
      </section>

      <AccessibleDialog
        open={refundCrudOpen}
        onClose={() => setRefundCrudOpen(false)}
        ariaLabel={editingRefund ? 'Edit refund' : 'Create refund'}
      >
        <div className="admin-dialog-heading">
          <div><span className="admin-eyebrow">REFUND CRUD</span><h2>{editingRefund ? `Edit refund #${editingRefund.id}` : 'Create refund record'}</h2></div>
          <button type="button" className="admin-dialog-close" onClick={() => setRefundCrudOpen(false)} aria-label="Close">×</button>
        </div>
        <form onSubmit={submitRefundCrud} className="admin-form-grid">
          {!editingRefund && (
            <label className="admin-field admin-field--wide">Order<select value={refundForm.data.order_id} onChange={(e) => refundForm.setData('order_id', e.target.value)} required>{orderOptions.map((o) => <option key={o.id} value={o.id}>#{o.orderNumber} · {o.storeName} ({o.buyerName})</option>)}</select></label>
          )}
          <label className="admin-field">Amount (₦)<input type="number" step="0.01" min="0.01" value={refundForm.data.amount} onChange={(e) => refundForm.setData('amount', e.target.value)} required /></label>
          <label className="admin-field">Status<select value={refundForm.data.status} onChange={(e) => refundForm.setData('status', e.target.value)}>{['requested', 'approved', 'processing', 'refunded', 'rejected', 'failed'].map((s) => <option key={s} value={s}>{s}</option>)}</select></label>
          <label className="admin-field admin-field--wide">Reason<input value={refundForm.data.reason} onChange={(e) => refundForm.setData('reason', e.target.value)} required /></label>
          <label className="admin-field admin-field--wide">Details<textarea rows={2} value={refundForm.data.details} onChange={(e) => refundForm.setData('details', e.target.value)} /></label>
          <label className="admin-field admin-field--wide">Review note<textarea rows={2} value={refundForm.data.review_note} onChange={(e) => refundForm.setData('review_note', e.target.value)} /></label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setRefundCrudOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={refundForm.processing}>Save refund</button>
          </div>
        </form>
      </AccessibleDialog>

      <AccessibleDialog
        open={disputeCrudOpen}
        onClose={() => setDisputeCrudOpen(false)}
        ariaLabel={editingDispute ? 'Edit dispute' : 'Create dispute'}
      >
        <div className="admin-dialog-heading">
          <div><span className="admin-eyebrow">DISPUTE CRUD</span><h2>{editingDispute ? `Edit dispute #${editingDispute.id}` : 'Create dispute record'}</h2></div>
          <button type="button" className="admin-dialog-close" onClick={() => setDisputeCrudOpen(false)} aria-label="Close">×</button>
        </div>
        <form onSubmit={submitDisputeCrud} className="admin-form-grid">
          {!editingDispute && (
            <label className="admin-field admin-field--wide">Order<select value={disputeForm.data.order_id} onChange={(e) => disputeForm.setData('order_id', e.target.value)} required>{orderOptions.map((o) => <option key={o.id} value={o.id}>#{o.orderNumber} · {o.storeName} ({o.buyerName})</option>)}</select></label>
          )}
          <label className="admin-field">Reason<input value={disputeForm.data.reason} onChange={(e) => disputeForm.setData('reason', e.target.value)} required /></label>
          <label className="admin-field">Status<select value={disputeForm.data.status} onChange={(e) => disputeForm.setData('status', e.target.value)}>{['open', 'seller_responded', 'resolved', 'closed'].map((s) => <option key={s} value={s}>{s}</option>)}</select></label>
          <label className="admin-field admin-field--wide">Details<textarea rows={2} value={disputeForm.data.details} onChange={(e) => disputeForm.setData('details', e.target.value)} required /></label>
          <label className="admin-field admin-field--wide">Seller response<textarea rows={2} value={disputeForm.data.seller_response} onChange={(e) => disputeForm.setData('seller_response', e.target.value)} /></label>
          <label className="admin-field admin-field--wide">Admin resolution<textarea rows={2} value={disputeForm.data.admin_resolution} onChange={(e) => disputeForm.setData('admin_resolution', e.target.value)} /></label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setDisputeCrudOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={disputeForm.processing}>Save dispute</button>
          </div>
        </form>
      </AccessibleDialog>

      <AdminReasonModal
        open={Boolean(refundModal)}
        title={refundModal ? `${refundModal.action === 'approve' ? 'Approve Paystack refund' : 'Reject refund'} for #${refundModal.refund.orderNumber}` : ''}
        description={refundModal?.action === 'approve' ? 'Initiates a Paystack refund for this order and logs the action.' : 'Declines the refund request and notifies the buyer.'}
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
        description="Your resolution message will be sent to the customer and logged."
        confirmLabel="Save decision"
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
