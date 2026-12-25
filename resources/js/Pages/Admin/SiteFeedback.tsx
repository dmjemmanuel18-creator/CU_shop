import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import AccessibleDialog from '../../Components/AccessibleDialog';
import PaginationControls from '../../Components/PaginationControls';
import Icon from '../../Components/Icon';
import type { PaginatedData } from '../../types';

type SiteFeedbackRow = {
  id: number;
  userId: number | null;
  reviewerName: string;
  reviewerEmail: string | null;
  userRole: string | null;
  rating: number;
  message: string;
  pageUrl: string | null;
  status: 'published' | 'hidden' | string;
  adminReply?: string | null;
  repliedBy?: string | null;
  repliedAt?: string | null;
  createdAt: string | null;
};

type BreakdownRow = {
  star: number;
  count: number;
  percent: number;
};

type Props = {
  badges: AdminBadges;
  reviews: PaginatedData<SiteFeedbackRow>;
  stats: {
    total: number;
    published: number;
    hidden: number;
    average: number;
  };
  breakdown: BreakdownRow[];
  search: string;
  statusFilter: string;
  ratingFilter: string;
};

function formatDate(iso: string | null): string {
  if (!iso) return '-';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '-';
  return d.toLocaleDateString('en-NG', { day: 'numeric', month: 'short', year: 'numeric' });
}

function clampRating(rating: number): number {
  return Math.min(5, Math.max(1, Math.round(rating)));
}

function renderStars(rating: number): string {
  const filled = clampRating(rating);
  return `${'★'.repeat(filled)}${'☆'.repeat(Math.max(0, 5 - filled))}`;
}

export default function SiteFeedback({
  badges,
  reviews,
  stats,
  breakdown,
  search,
  statusFilter,
  ratingFilter,
}: Props) {
  const [query, setQuery] = useState(search);
  const [selected, setSelected] = useState<SiteFeedbackRow | null>(null);
  const replyForm = useForm({ admin_reply: '', send_email: true });

  function openFeedback(row: SiteFeedbackRow) {
    setSelected(row);
    replyForm.clearErrors();
    replyForm.setData({
      admin_reply: row.adminReply ?? '',
      send_email: true,
    });
  }

  function submitReply(event: FormEvent) {
    event.preventDefault();
    if (!selected) return;
    replyForm.post(`/admin/site-feedback/${selected.id}/reply`, {
      preserveScroll: true,
      onSuccess: () => setSelected(null),
    });
  }

  const avgTone = stats.published > 0 ? clampRating(stats.average) : undefined;

  function applyFilters(next: { q?: string; status?: string; rating?: string }) {
    router.get('/admin/site-feedback', {
      q: (next.q ?? query) || undefined,
      status: next.status ?? statusFilter,
      rating: next.rating ?? ratingFilter,
    }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    applyFilters({ q: query });
  }

  function toggleStatus(row: SiteFeedbackRow) {
    const nextStatus = row.status === 'published' ? 'hidden' : 'published';
    router.put(`/admin/site-feedback/${row.id}`, { status: nextStatus }, { preserveScroll: true });
    if (selected?.id === row.id) {
      setSelected({ ...row, status: nextStatus });
    }
  }

  function deleteReview(row: SiteFeedbackRow) {
    if (!window.confirm(`Delete site feedback #${row.id} from ${row.reviewerName}?`)) return;
    router.delete(`/admin/site-feedback/${row.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        if (selected?.id === row.id) setSelected(null);
      },
    });
  }

  return (
    <PlatformAdminLayout title="Site feedback" active="site-feedback" badges={badges}>
      <section className="admin-stat-grid admin-stat-grid--compact" aria-label="Site feedback summary">
        <article className="admin-stat-card">
          <div className="admin-stat-icon"><Icon name="message" size={18} /></div>
          <span className="admin-stat-label">Total feedback</span>
          <strong>{stats.total}</strong>
        </article>
        <article className="admin-stat-card">
          <div className="admin-stat-icon"><Icon name="check" size={18} /></div>
          <span className="admin-stat-label">Published</span>
          <strong>{stats.published}</strong>
        </article>
        <article className="admin-stat-card">
          <div className="admin-stat-icon"><Icon name="lock" size={18} /></div>
          <span className="admin-stat-label">Hidden</span>
          <strong>{stats.hidden}</strong>
        </article>
        <article className="admin-stat-card" data-rating={avgTone}>
          <div className="admin-stat-icon"><Icon name="sparkles" size={18} /></div>
          <span className="admin-stat-label">Average rating</span>
          <strong className="admin-feedback-avg">
            {stats.published > 0 ? `${stats.average.toFixed(1)} ★` : '-'}
          </strong>
        </article>
      </section>

      {stats.total > 0 && (
        <section className="admin-panel" style={{ marginTop: 18 }}>
          <div className="admin-section-heading">
            <div>
              <span className="admin-eyebrow">RATING BREAKDOWN</span>
              <h2>Distribution by stars</h2>
            </div>
            {ratingFilter !== 'all' && (
              <button
                type="button"
                className="admin-button admin-button--outline"
                onClick={() => applyFilters({ rating: 'all' })}
              >
                Clear rating filter
              </button>
            )}
          </div>
          <div className="admin-feedback-breakdown" role="group" aria-label="Filter site feedback by rating">
            {breakdown.map((row) => {
              const isActive = ratingFilter === String(row.star);
              return (
                <button
                  key={row.star}
                  type="button"
                  className={`shopfront-reviews-bar-row${isActive ? ' is-active' : ''}`}
                  onClick={() => applyFilters({ rating: isActive ? 'all' : String(row.star) })}
                >
                  <span className="shopfront-reviews-bar-label" data-rating={row.star}>{row.star} ★</span>
                  <span className="shopfront-reviews-bar-track">
                    <span className="shopfront-reviews-bar-fill" data-rating={row.star} style={{ width: `${row.percent}%` }} />
                  </span>
                  <span className="shopfront-reviews-bar-count">{row.count} ({row.percent}%)</span>
                </button>
              );
            })}
          </div>
        </section>
      )}

      <section className="admin-panel" style={{ marginTop: 18 }}>
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'published', 'hidden'].map((s) => (
              <button
                key={s}
                type="button"
                className={statusFilter === s ? 'is-active' : ''}
                onClick={() => applyFilters({ status: s })}
              >
                {s === 'all' ? 'All statuses' : s.charAt(0).toUpperCase() + s.slice(1)}
              </button>
            ))}
          </div>
          <div className="platform-inline-actions">
            <select
              className="admin-table-select"
              aria-label="Filter by star rating"
              value={ratingFilter}
              onChange={(e) => applyFilters({ rating: e.target.value })}
            >
              <option value="all">All ratings</option>
              {[5, 4, 3, 2, 1].map((s) => (
                <option key={s} value={String(s)}>{s} {s === 1 ? 'star' : 'stars'}</option>
              ))}
            </select>
            <form className="admin-search-field" onSubmit={submitSearch}>
              <input
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder="Search reviewer, email, message, or page"
              />
            </form>
          </div>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Submitted site reviews and feedback</caption>
            <thead>
              <tr>
                <th scope="col">Reviewer</th>
                <th scope="col">Rating</th>
                <th scope="col">Feedback</th>
                <th scope="col">Page</th>
                <th scope="col">Status</th>
                <th scope="col">Submitted</th>
                <th scope="col" className="is-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              {reviews.data.map((row) => (
                <tr key={row.id}>
                  <td>
                    <strong>{row.reviewerName}</strong>
                    <small>
                      {row.reviewerEmail || (row.userId ? 'Registered user' : 'Guest')}
                      {row.userRole ? ` · ${row.userRole}` : ''}
                    </small>
                  </td>
                  <td>
                    <span className="admin-feedback-stars" data-rating={clampRating(row.rating)}>
                      {renderStars(row.rating)}
                    </span>
                    <small>{row.rating}/5</small>
                  </td>
                  <td className="admin-feedback-message-cell">
                    <p>{row.message}</p>
                    {row.adminReply && (
                      <small style={{ display: 'block', marginTop: 4, color: '#0b5d42', fontWeight: 600 }}>
                        Replied{row.repliedBy ? ` by ${row.repliedBy}` : ''}: {row.adminReply}
                      </small>
                    )}
                  </td>
                  <td>
                    <small className="admin-feedback-page">{row.pageUrl || '-'}</small>
                  </td>
                  <td>
                    <span className={`admin-tag ${row.status === 'published' ? 'admin-tag--live' : 'admin-tag--draft'}`}>
                      {row.status}
                    </span>
                  </td>
                  <td>{formatDate(row.createdAt)}</td>
                  <td className="is-right">
                    <div className="platform-inline-actions admin-table-actions">
                      <button
                        type="button"
                        className="admin-button admin-button--primary"
                        aria-label={`View and reply to feedback #${row.id} from ${row.reviewerName}`}
                        onClick={() => openFeedback(row)}
                      >
                        {row.adminReply ? 'View / Edit reply' : 'Reply'}
                      </button>
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`${row.status === 'published' ? 'Hide' : 'Publish'} feedback #${row.id}`}
                        onClick={() => toggleStatus(row)}
                      >
                        {row.status === 'published' ? 'Hide' : 'Publish'}
                      </button>
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Delete feedback #${row.id} from ${row.reviewerName}`}
                        onClick={() => deleteReview(row)}
                      >
                        Delete
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
              {reviews.data.length === 0 && (
                <tr>
                  <td colSpan={7} className="text-center py-6 text-slate-500">
                    No site feedback matches the current filter.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={reviews} label="feedback entries" />
      </section>

      <AccessibleDialog open={selected !== null} onClose={() => setSelected(null)} ariaLabel="Site feedback details">
        {selected && (
          <>
            <div className="admin-dialog-heading">
              <div>
                <span className="admin-eyebrow">SITE FEEDBACK #{selected.id}</span>
                <h2>{selected.reviewerName}</h2>
              </div>
              <button type="button" className="admin-dialog-close" onClick={() => setSelected(null)} aria-label="Close">×</button>
            </div>
            <div className="admin-feedback-detail">
              <div className="admin-feedback-detail-meta">
                <span className="admin-feedback-stars admin-feedback-stars--lg" data-rating={clampRating(selected.rating)}>
                  {renderStars(selected.rating)} ({selected.rating}/5)
                </span>
                <span className={`admin-tag ${selected.status === 'published' ? 'admin-tag--live' : 'admin-tag--draft'}`}>
                  {selected.status}
                </span>
              </div>
              <p className="admin-feedback-detail-body">{selected.message}</p>
              <dl className="admin-feedback-detail-grid">
                <div><dt>Email</dt><dd>{selected.reviewerEmail || '-'}</dd></div>
                <div><dt>Account</dt><dd>{selected.userRole ? `Registered (${selected.userRole})` : 'Guest'}</dd></div>
                <div><dt>Page URL</dt><dd>{selected.pageUrl || '-'}</dd></div>
                <div><dt>Submitted</dt><dd>{formatDate(selected.createdAt)}</dd></div>
              </dl>
              <form onSubmit={submitReply} className="admin-form-grid" style={{ marginTop: 14 }}>
                <label className="admin-field admin-field--wide">
                  Admin reply
                  <textarea
                    rows={3}
                    required
                    minLength={2}
                    value={replyForm.data.admin_reply}
                    onChange={(e) => replyForm.setData('admin_reply', e.target.value)}
                    placeholder="Write a reply to this feedback..."
                  />
                </label>
                {selected.reviewerEmail && (
                  <div className="admin-field admin-field--wide">
                    <label className="trial-checkbox">
                      <input
                        type="checkbox"
                        checked={replyForm.data.send_email}
                        onChange={(e) => replyForm.setData('send_email', e.target.checked)}
                      />
                      <span>Also email this reply to {selected.reviewerEmail}</span>
                    </label>
                  </div>
                )}
                <div className="admin-form-actions admin-field--wide">
                  <button type="button" className="admin-button admin-button--outline" onClick={() => deleteReview(selected)}>Delete</button>
                  <button type="button" className="admin-button admin-button--outline" onClick={() => toggleStatus(selected)}>
                    {selected.status === 'published' ? 'Hide' : 'Publish'}
                  </button>
                  <button type="submit" className="admin-button admin-button--primary" disabled={replyForm.processing}>
                    {replyForm.processing ? 'Sending…' : 'Send reply'}
                  </button>
                </div>
              </form>
            </div>
          </>
        )}
      </AccessibleDialog>
    </PlatformAdminLayout>
  );
}
