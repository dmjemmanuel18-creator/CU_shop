import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import AccessibleDialog from '../../Components/AccessibleDialog';
import type { PaginatedData } from '../../types';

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
  storeId: number | null;
  productId: number | null;
  userId: number;
  rating: number;
  title: string | null;
  body: string | null;
  sellerReply: string | null;
  adminReply?: string | null;
  adminRepliedBy?: string | null;
  adminRepliedAt?: string | null;
  status: string;
  moderationReason: string | null;
  authorName: string;
  authorEmail?: string | null;
  storeName: string;
  productName: string | null;
};

type Props = {
  badges: AdminBadges;
  reports: PaginatedData<ReportRow>;
  reviews: PaginatedData<ReviewRow>;
  search: string;
  reportStatusFilter: string;
  reportTypeFilter: string;
  reviewStatusFilter: string;
  minRatingFilter: string;
  storeOptions: { id: number; name: string }[];
  productOptions: { id: number; storeId: number | null; name: string; storeName: string }[];
  userOptions: { id: number; name: string; email: string }[];
};

export default function Moderation({ badges, reports, reviews, search, reportStatusFilter, reportTypeFilter, reviewStatusFilter, minRatingFilter, storeOptions, productOptions, userOptions }: Props) {
  const [query, setQuery] = useState(search);
  const [reportModal, setReportModal] = useState<{ report: ReportRow; status: 'resolved' | 'dismissed' } | null>(null);
  const [reviewModal, setReviewModal] = useState<{ review: ReviewRow; status: 'published' | 'hidden' } | null>(null);
  const [reportCrudOpen, setReportCrudOpen] = useState(false);
  const [editingReport, setEditingReport] = useState<ReportRow | null>(null);
  const [reviewCrudOpen, setReviewCrudOpen] = useState(false);
  const [editingReview, setEditingReview] = useState<ReviewRow | null>(null);
  const [replyingReview, setReplyingReview] = useState<ReviewRow | null>(null);
  const reviewReplyForm = useForm({ admin_reply: '', send_email: true });

  function openReviewReply(review: ReviewRow) {
    setReplyingReview(review);
    reviewReplyForm.clearErrors();
    reviewReplyForm.setData({
      admin_reply: review.adminReply ?? '',
      send_email: true,
    });
  }

  function submitReviewReply(event: FormEvent) {
    event.preventDefault();
    if (!replyingReview) return;
    reviewReplyForm.post(`/admin/reviews/${replyingReview.id}/reply`, {
      preserveScroll: true,
      onSuccess: () => setReplyingReview(null),
    });
  }

  const reportForm = useForm({
    reportable_type: 'store',
    reportable_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '1',
    reason: '',
    details: '',
    status: 'open',
    resolution_note: '',
  });

  const reviewForm = useForm({
    store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
    product_id: '',
    user_id: userOptions[0]?.id ? String(userOptions[0].id) : '',
    rating: '5',
    title: '',
    body: '',
    seller_reply: '',
    status: 'published',
    moderation_reason: '',
  });

  function submitReportCrud(e: FormEvent) {
    e.preventDefault();
    if (editingReport) {
      reportForm.put(`/admin/reports/${editingReport.id}`, {
        preserveScroll: true,
        onSuccess: () => { setReportCrudOpen(false); setEditingReport(null); },
      });
    } else {
      reportForm.post('/admin/reports', {
        preserveScroll: true,
        onSuccess: () => setReportCrudOpen(false),
      });
    }
  }

  function submitReviewCrud(e: FormEvent) {
    e.preventDefault();
    if (editingReview) {
      reviewForm.put(`/admin/reviews/${editingReview.id}`, {
        preserveScroll: true,
        onSuccess: () => { setReviewCrudOpen(false); setEditingReview(null); },
      });
    } else {
      reviewForm.post('/admin/reviews', {
        preserveScroll: true,
        onSuccess: () => setReviewCrudOpen(false),
      });
    }
  }

  return (
    <PlatformAdminLayout title="Reports & review moderation" active="moderation" badges={badges}>
      <section className="admin-panel" style={{ marginBottom: 18 }}>
        <div className="admin-list-toolbar">
          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              router.get('/admin/moderation', { q: query || undefined, report_status: reportStatusFilter, report_type: reportTypeFilter, review_status: reviewStatusFilter, min_rating: minRatingFilter }, { preserveState: true, preserveScroll: true });
            }}
          >
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search reports, reviews, shop, or reporter" />
          </form>
        </div>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">MODERATION QUEUE</span><h2>Reported shops, products &amp; reviews ({reports.total})</h2></div>
          <button type="button" className="admin-button admin-button--primary" onClick={() => { setEditingReport(null); reportForm.reset(); setReportCrudOpen(true); }}>+ Create report</button>
        </div>
        <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
          <div className="admin-filter-tabs">
            {['all', 'open', 'reviewing', 'resolved', 'dismissed'].map((rs) => (
              <button key={rs} type="button" className={reportStatusFilter === rs ? 'is-active' : ''} onClick={() => router.get('/admin/moderation', { q: query || undefined, report_status: rs, report_type: reportTypeFilter, review_status: reviewStatusFilter, min_rating: minRatingFilter }, { preserveState: true, preserveScroll: true })}>
                {rs}
              </button>
            ))}
            {['all', 'store', 'product', 'review'].map((rt) => (
              <button key={rt} type="button" className={reportTypeFilter === rt ? 'is-active' : ''} onClick={() => router.get('/admin/moderation', { q: query || undefined, report_status: reportStatusFilter, report_type: rt, review_status: reviewStatusFilter, min_rating: minRatingFilter }, { preserveState: true, preserveScroll: true })}>
                {rt === 'all' ? 'All targets' : rt}
              </button>
            ))}
          </div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Moderation reports</caption>
            <thead>
              <tr><th scope="col">Target</th><th scope="col">Reason &amp; details</th><th scope="col">Reporter</th><th scope="col">Status</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {reports.data.map((report) => (
                <tr key={report.id}>
                  <td><strong>{report.reportableType} #{report.reportableId}</strong></td>
                  <td><strong>{report.reason}</strong><small>{report.details || report.resolutionNote || '—'}</small></td>
                  <td>{report.reporterName}</td>
                  <td><span className={`admin-tag ${report.status === 'open' ? 'admin-tag--pending' : 'admin-tag--live'}`}>{report.status}</span></td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      {report.status === 'open' && (
                        <>
                          <button type="button" className="admin-button admin-button--primary" aria-label={`Resolve report #${report.id}`} onClick={() => setReportModal({ report, status: 'resolved' })}>Resolve</button>
                          <button type="button" className="admin-button admin-button--outline" aria-label={`Dismiss report #${report.id}`} onClick={() => setReportModal({ report, status: 'dismissed' })}>Dismiss</button>
                        </>
                      )}
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Edit report #${report.id}`}
                        onClick={() => {
                          setEditingReport(report);
                          reportForm.setData({
                            reportable_type: report.reportableType,
                            reportable_id: String(report.reportableId),
                            reason: report.reason,
                            details: report.details ?? '',
                            status: report.status,
                            resolution_note: report.resolutionNote ?? '',
                          });
                          setReportCrudOpen(true);
                        }}
                      >
                        Edit
                      </button>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Delete report #${report.id}`} onClick={() => { if (window.confirm(`Delete report #${report.id}?`)) router.delete(`/admin/reports/${report.id}`, { preserveScroll: true }); }}>Delete</button>
                    </div>
                  </td>
                </tr>
              ))}
              {reports.data.length === 0 && (
                <tr><td colSpan={5} className="text-center py-6 text-slate-500">No moderation reports match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={reports} label="reports" />
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">BUYER FEEDBACK</span><h2>Reviews ({reviews.total})</h2></div>
          <button type="button" className="admin-button admin-button--primary" onClick={() => { setEditingReview(null); reviewForm.reset(); setReviewCrudOpen(true); }}>+ Create review</button>
        </div>
        <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
          <div className="admin-filter-tabs">
            {['all', 'published', 'hidden', 'flagged'].map((st) => (
              <button key={st} type="button" className={reviewStatusFilter === st ? 'is-active' : ''} onClick={() => router.get('/admin/moderation', { q: query || undefined, report_status: reportStatusFilter, report_type: reportTypeFilter, review_status: st, min_rating: minRatingFilter }, { preserveState: true, preserveScroll: true })}>
                {st}
              </button>
            ))}
            {['all', '5', '4', '3'].map((mr) => (
              <button key={mr} type="button" className={minRatingFilter === mr ? 'is-active' : ''} onClick={() => router.get('/admin/moderation', { q: query || undefined, report_status: reportStatusFilter, report_type: reportTypeFilter, review_status: reviewStatusFilter, min_rating: mr }, { preserveState: true, preserveScroll: true })}>
                {mr === 'all' ? 'All ratings' : `${mr}★+`}
              </button>
            ))}
          </div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Buyer reviews</caption>
            <thead>
              <tr><th scope="col">Review</th><th scope="col">Shop / Product</th><th scope="col">Rating</th><th scope="col">Status</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {reviews.data.map((review) => (
                <tr key={review.id}>
                  <td>
                    <strong>{review.title || review.authorName}</strong>
                    <small>{review.body || 'No comment'}</small>
                    {review.adminReply && (
                      <small style={{ display: 'block', marginTop: 4, color: '#0b5d42', fontWeight: 600 }}>
                        Admin reply{review.adminRepliedBy ? ` (${review.adminRepliedBy})` : ''}: {review.adminReply}
                      </small>
                    )}
                  </td>
                  <td><strong>{review.storeName}</strong><small>{review.productName || 'Store review'}</small></td>
                  <td>{'★'.repeat(review.rating)}</td>
                  <td><span className={`admin-tag ${review.status === 'hidden' ? 'admin-tag--cancelled' : 'admin-tag--live'}`}>{review.status}</span>{review.moderationReason && <small>{review.moderationReason}</small>}</td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end', flexWrap: 'wrap' }}>
                      <button
                        type="button"
                        className="admin-button admin-button--primary"
                        aria-label={`Reply to review #${review.id} by ${review.authorName}`}
                        onClick={() => openReviewReply(review)}
                      >
                        {review.adminReply ? 'Edit reply' : 'Reply'}
                      </button>
                      {review.status === 'published' ? (
                        <button type="button" className="admin-button admin-button--outline" aria-label={`Hide review #${review.id} by ${review.authorName}`} onClick={() => setReviewModal({ review, status: 'hidden' })}>Hide</button>
                      ) : (
                        <button type="button" className="admin-button admin-button--outline" aria-label={`Restore review #${review.id} by ${review.authorName}`} onClick={() => setReviewModal({ review, status: 'published' })}>Restore</button>
                      )}
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Edit review #${review.id} by ${review.authorName}`}
                        onClick={() => {
                          setEditingReview(review);
                          reviewForm.setData({
                            store_id: review.storeId ? String(review.storeId) : '',
                            product_id: review.productId ? String(review.productId) : '',
                            user_id: String(review.userId),
                            rating: String(review.rating),
                            title: review.title ?? '',
                            body: review.body ?? '',
                            seller_reply: review.sellerReply ?? '',
                            status: review.status,
                            moderation_reason: review.moderationReason ?? '',
                          });
                          setReviewCrudOpen(true);
                        }}
                      >
                        Edit
                      </button>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Delete review #${review.id} by ${review.authorName}`} onClick={() => { if (window.confirm(`Delete review #${review.id}?`)) router.delete(`/admin/reviews/${review.id}`, { preserveScroll: true }); }}>Delete</button>
                    </div>
                  </td>
                </tr>
              ))}
              {reviews.data.length === 0 && (
                <tr><td colSpan={5} className="text-center py-6 text-slate-500">No reviews match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={reviews} label="reviews" />
      </section>

      <AccessibleDialog
        open={reportCrudOpen}
        onClose={() => setReportCrudOpen(false)}
        ariaLabel={editingReport ? 'Edit report' : 'Create report'}
      >
        <div className="admin-dialog-heading">
          <div><span className="admin-eyebrow">REPORT CRUD</span><h2>{editingReport ? `Edit report #${editingReport.id}` : 'Create report'}</h2></div>
          <button type="button" className="admin-dialog-close" onClick={() => setReportCrudOpen(false)} aria-label="Close">×</button>
        </div>
        <form onSubmit={submitReportCrud} className="admin-form-grid">
          {!editingReport && (
            <>
              <label className="admin-field">Target type<select value={reportForm.data.reportable_type} onChange={(e) => reportForm.setData('reportable_type', e.target.value)}><option value="store">store</option><option value="product">product</option><option value="review">review</option></select></label>
              <label className="admin-field">Target ID<input type="number" min="1" value={reportForm.data.reportable_id} onChange={(e) => reportForm.setData('reportable_id', e.target.value)} required /></label>
            </>
          )}
          <label className="admin-field">Reason<input value={reportForm.data.reason} onChange={(e) => reportForm.setData('reason', e.target.value)} required /></label>
          <label className="admin-field">Status<select value={reportForm.data.status} onChange={(e) => reportForm.setData('status', e.target.value)}><option value="open">open</option><option value="resolved">resolved</option><option value="dismissed">dismissed</option></select></label>
          <label className="admin-field admin-field--wide">Details<textarea rows={2} value={reportForm.data.details} onChange={(e) => reportForm.setData('details', e.target.value)} /></label>
          <label className="admin-field admin-field--wide">Resolution note<textarea rows={2} value={reportForm.data.resolution_note} onChange={(e) => reportForm.setData('resolution_note', e.target.value)} /></label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setReportCrudOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={reportForm.processing}>Save report</button>
          </div>
        </form>
      </AccessibleDialog>

      <AccessibleDialog
        open={Boolean(replyingReview)}
        onClose={() => setReplyingReview(null)}
        ariaLabel="Reply to review"
      >
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">ADMIN REVIEW REPLY</span>
            <h2>Reply to {replyingReview?.authorName ?? 'reviewer'}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setReplyingReview(null)} aria-label="Close">×</button>
        </div>
        {replyingReview && (
          <div style={{ padding: '10px 12px', borderRadius: 10, background: '#f6faf7', border: '1px solid #dfe7e1', marginBottom: 12, fontSize: 13 }}>
            <strong>{replyingReview.storeName}{replyingReview.productName ? ` · ${replyingReview.productName}` : ''}</strong>
            <p style={{ margin: '4px 0 0', color: '#45554e' }}>{replyingReview.body || replyingReview.title || 'No review text'}</p>
          </div>
        )}
        <form onSubmit={submitReviewReply} className="admin-form-grid">
          <label className="admin-field admin-field--wide">
            Admin reply
            <textarea
              rows={3}
              required
              minLength={2}
              value={reviewReplyForm.data.admin_reply}
              onChange={(e) => reviewReplyForm.setData('admin_reply', e.target.value)}
              placeholder="Write your response to this review..."
            />
          </label>
          {replyingReview?.authorEmail && (
            <div className="admin-field admin-field--wide">
              <label className="trial-checkbox">
                <input
                  type="checkbox"
                  checked={reviewReplyForm.data.send_email}
                  onChange={(e) => reviewReplyForm.setData('send_email', e.target.checked)}
                />
                <span>Also email this reply to {replyingReview.authorEmail}</span>
              </label>
            </div>
          )}
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setReplyingReview(null)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={reviewReplyForm.processing}>
              {reviewReplyForm.processing ? 'Sending…' : 'Send reply'}
            </button>
          </div>
        </form>
      </AccessibleDialog>

      <AccessibleDialog
        open={reviewCrudOpen}
        onClose={() => setReviewCrudOpen(false)}
        ariaLabel={editingReview ? 'Edit review' : 'Create review'}
      >
        <div className="admin-dialog-heading">
          <div><span className="admin-eyebrow">REVIEW CRUD</span><h2>{editingReview ? `Edit review #${editingReview.id}` : 'Create review'}</h2></div>
          <button type="button" className="admin-dialog-close" onClick={() => setReviewCrudOpen(false)} aria-label="Close">×</button>
        </div>
        <form onSubmit={submitReviewCrud} className="admin-form-grid">
          {!editingReview && (
            <>
              <label className="admin-field">Reviewer<select value={reviewForm.data.user_id} onChange={(e) => reviewForm.setData('user_id', e.target.value)} required>{userOptions.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}</select></label>
              <label className="admin-field">Shop (optional)<select value={reviewForm.data.store_id} onChange={(e) => reviewForm.setData('store_id', e.target.value)}><option value="">None (Standalone item)</option>{storeOptions.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></label>
              <label className="admin-field admin-field--wide">Product (optional)<select value={reviewForm.data.product_id} onChange={(e) => reviewForm.setData('product_id', e.target.value)}><option value="">Whole shop review</option>{productOptions.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.storeName})</option>)}</select></label>
            </>
          )}
          <label className="admin-field">Rating (1-5)<input type="number" min="1" max="5" value={reviewForm.data.rating} onChange={(e) => reviewForm.setData('rating', e.target.value)} required /></label>
          <label className="admin-field">Status<select value={reviewForm.data.status} onChange={(e) => reviewForm.setData('status', e.target.value)}><option value="published">published</option><option value="hidden">hidden</option></select></label>
          <label className="admin-field admin-field--wide">Title<input value={reviewForm.data.title} onChange={(e) => reviewForm.setData('title', e.target.value)} /></label>
          <label className="admin-field admin-field--wide">Body<textarea rows={2} value={reviewForm.data.body} onChange={(e) => reviewForm.setData('body', e.target.value)} /></label>
          <label className="admin-field admin-field--wide">Seller reply<textarea rows={2} value={reviewForm.data.seller_reply} onChange={(e) => reviewForm.setData('seller_reply', e.target.value)} /></label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setReviewCrudOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={reviewForm.processing}>Save review</button>
          </div>
        </form>
      </AccessibleDialog>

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
