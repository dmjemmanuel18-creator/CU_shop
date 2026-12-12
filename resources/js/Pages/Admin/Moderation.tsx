import { useState } from 'react';
import { router } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';

type ReportRow = {
  id: number;
  reportableType: string;
  reportableId: number;
  reason: string;
  details: string | null;
  status: string;
  resolutionNote: string | null;
  reporterName: string;
};

type ReviewRow = {
  id: number;
  rating: number;
  title: string | null;
  body: string | null;
  status: string;
  moderationReason: string | null;
  authorName: string;
  storeName: string;
  productName: string | null;
};

type Props = {
  badges: AdminBadges;
  reports: ReportRow[];
  reviews: ReviewRow[];
};

export default function Moderation({ badges, reports, reviews }: Props) {
  const [reportModal, setReportModal] = useState<{ report: ReportRow; status: 'resolved' | 'dismissed' } | null>(null);
  const [reviewModal, setReviewModal] = useState<{ review: ReviewRow; status: 'published' | 'hidden' } | null>(null);

  return (
    <PlatformAdminLayout title="Reports & review moderation" active="moderation" badges={badges}>
      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">MODERATION QUEUE</span><h2>Reported shops, products &amp; reviews ({reports.length})</h2></div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Target</th><th>Reason &amp; details</th><th>Reporter</th><th>Status</th><th className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {reports.map((report) => (
                <tr key={report.id}>
                  <td><strong>{report.reportableType} #{report.reportableId}</strong></td>
                  <td><strong>{report.reason}</strong><small>{report.details || report.resolutionNote || '—'}</small></td>
                  <td>{report.reporterName}</td>
                  <td><span className={`admin-tag ${report.status === 'open' ? 'admin-tag--pending' : 'admin-tag--live'}`}>{report.status}</span></td>
                  <td className="is-right">
                    {report.status === 'open' && (
                      <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                        <button type="button" className="admin-button admin-button--primary" onClick={() => setReportModal({ report, status: 'resolved' })}>Resolve</button>
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setReportModal({ report, status: 'dismissed' })}>Dismiss</button>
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
          <div><span className="admin-eyebrow">BUYER FEEDBACK</span><h2>Verified reviews ({reviews.length})</h2></div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Review</th><th>Shop / Product</th><th>Rating</th><th>Status</th><th className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {reviews.map((review) => (
                <tr key={review.id}>
                  <td><strong>{review.title || review.authorName}</strong><small>{review.body || 'No comment'}</small></td>
                  <td><strong>{review.storeName}</strong><small>{review.productName || 'Store review'}</small></td>
                  <td>{'★'.repeat(review.rating)}</td>
                  <td><span className={`admin-tag ${review.status === 'hidden' ? 'admin-tag--cancelled' : 'admin-tag--live'}`}>{review.status}</span>{review.moderationReason && <small>{review.moderationReason}</small>}</td>
                  <td className="is-right">
                    {review.status === 'published' ? (
                      <button type="button" className="admin-button admin-button--outline" onClick={() => setReviewModal({ review, status: 'hidden' })}>Hide review</button>
                    ) : (
                      <button type="button" className="admin-button admin-button--outline" onClick={() => setReviewModal({ review, status: 'published' })}>Restore</button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <AdminReasonModal
        open={Boolean(reportModal)}
        title={reportModal ? `${reportModal.status === 'resolved' ? 'Resolve' : 'Dismiss'} report #${reportModal.report.id}` : ''}
        description="Audit record will store your resolution note."
        confirmLabel="Confirm"
        onClose={() => setReportModal(null)}
        onConfirm={(reason) => {
          if (!reportModal) return;
          router.post(`/admin/reports/${reportModal.report.id}/resolve`, {
            status: reportModal.status,
            reason,
          }, { preserveScroll: true, onSuccess: () => setReportModal(null) });
        }}
      />

      <AdminReasonModal
        open={Boolean(reviewModal)}
        title={reviewModal ? `${reviewModal.status === 'hidden' ? 'Hide' : 'Restore'} review #${reviewModal.review.id}` : ''}
        description="Hidden reviews no longer appear on public storefronts or affect ratings."
        confirmLabel="Confirm"
        onClose={() => setReviewModal(null)}
        onConfirm={(reason) => {
          if (!reviewModal) return;
          router.post(`/admin/reviews/${reviewModal.review.id}/moderate`, {
            status: reviewModal.status,
            reason,
          }, { preserveScroll: true, onSuccess: () => setReviewModal(null) });
        }}
      />
    </PlatformAdminLayout>
  );
}
