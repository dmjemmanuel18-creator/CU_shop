import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';

export interface StorefrontReviewItem {
  id: number;
  rating: number;
  title: string | null;
  body: string | null;
  authorName: string;
  productName?: string | null;
  verifiedPurchase?: boolean;
  sellerReply: string | null;
  createdAt?: string | null;
}

type Props = {
  actionUrl: string;
  loginRedirectUrl: string;
  targetLabel: 'shop' | 'product';
  reviews: StorefrontReviewItem[];
  ratingSummary?: { average: number; count: number };
  canReview?: boolean;
  hasReviewed?: boolean;
  isAuthenticated: boolean;
  emptyText?: string;
};

const ratingLabels: Record<number, string> = {
  5: 'Excellent',
  4: 'Good',
  3: 'Okay',
  2: 'Poor',
  1: 'Very poor',
};

function authorInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return 'B';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

export default function ReviewsSection({
  actionUrl,
  loginRedirectUrl,
  targetLabel,
  reviews,
  ratingSummary,
  canReview = false,
  hasReviewed = false,
  isAuthenticated,
  emptyText,
}: Props) {
  const [formOpen, setFormOpen] = useState(false);
  const [hoveredRating, setHoveredRating] = useState(0);
  const [starFilter, setStarFilter] = useState<number | 'all'>('all');
  const [sortBy, setSortBy] = useState<'newest' | 'highest' | 'lowest'>('newest');
  const [page, setPage] = useState(1);
  const perPage = 6;

  const form = useForm({
    rating: 5,
    title: '',
    body: '',
  });

  const count = ratingSummary?.count ?? reviews.length;
  const average = ratingSummary?.average
    ?? (reviews.length > 0
      ? Math.round((reviews.reduce((sum, item) => sum + item.rating, 0) / reviews.length) * 10) / 10
      : 0);

  const averageTone = count > 0 ? Math.min(5, Math.max(1, Math.round(average))) : 0;
  const activePickerRating = hoveredRating || form.data.rating;

  const breakdown = useMemo(() => {
    const total = Math.max(reviews.length, 1);
    return [5, 4, 3, 2, 1].map((star) => {
      const hits = reviews.filter((r) => r.rating === star).length;
      return {
        star,
        hits,
        percent: reviews.length > 0 ? Math.round((hits / total) * 100) : 0,
      };
    });
  }, [reviews]);

  const filteredReviews = useMemo(() => {
    const base = starFilter === 'all'
      ? reviews
      : reviews.filter((r) => r.rating === starFilter);

    return base.slice().sort((a, b) => {
      if (sortBy === 'highest') return b.rating - a.rating || b.id - a.id;
      if (sortBy === 'lowest') return a.rating - b.rating || b.id - a.id;
      return b.id - a.id;
    });
  }, [reviews, starFilter, sortBy]);

  const totalPages = Math.max(1, Math.ceil(filteredReviews.length / perPage));
  const safePage = Math.min(page, totalPages);
  const paginatedReviews = filteredReviews.slice((safePage - 1) * perPage, safePage * perPage);

  function submit(event: FormEvent) {
    event.preventDefault();
    form.post(actionUrl, {
      preserveScroll: true,
      onSuccess: () => {
        form.reset();
        setFormOpen(false);
      },
    });
  }

  return (
    <div className="shopfront-reviews-block">
      <div className="shopfront-reviews-summary-card">
        <div className="shopfront-reviews-score">
          <div className="shopfront-reviews-score-number">
            <strong>{count > 0 ? average.toFixed(1) : '—'}</strong>
            <span className="shopfront-reviews-stars-lg" data-rating={averageTone || undefined} aria-hidden="true">
              {'★'.repeat(Math.round(average))}{'☆'.repeat(Math.max(0, 5 - Math.round(average)))}
            </span>
            <small>
              {count > 0
                ? `Based on ${count} ${count === 1 ? 'review' : 'reviews'}`
                : (emptyText || `No ${targetLabel} reviews yet`)}
            </small>
          </div>

          {reviews.length > 0 && (
            <div className="shopfront-reviews-bars" aria-label="Rating distribution">
              {breakdown.map((row) => (
                <button
                  key={row.star}
                  type="button"
                  className={`shopfront-reviews-bar-row${starFilter === row.star ? ' is-active' : ''}`}
                  onClick={() => {
                    setStarFilter((prev) => (prev === row.star ? 'all' : row.star));
                    setPage(1);
                  }}
                >
                  <span className="shopfront-reviews-bar-label" data-rating={row.star}>{row.star} ★</span>
                  <span className="shopfront-reviews-bar-track">
                    <span className="shopfront-reviews-bar-fill" data-rating={row.star} style={{ width: `${row.percent}%` }} />
                  </span>
                  <span className="shopfront-reviews-bar-count">{row.hits}</span>
                </button>
              ))}
            </div>
          )}
        </div>

        <div className="shopfront-reviews-cta">
          {canReview && (
            <button
              type="button"
              className="button button-dark"
              onClick={() => setFormOpen((open) => !open)}
            >
              {formOpen ? 'Close review form' : `Leave a ${targetLabel} review`}
            </button>
          )}
          {hasReviewed && (
            <span className="shopfront-review-badge">You reviewed this {targetLabel}</span>
          )}
          {!isAuthenticated && (
            <Link className="button button-outline" href={`/login?redirect=${encodeURIComponent(loginRedirectUrl)}`}>
              Sign in to leave a review
            </Link>
          )}
        </div>
      </div>

      {canReview && formOpen && (
        <form className="shopfront-review-form" onSubmit={submit}>
          <div className="shopfront-review-form-header">
            <b>Rate this {targetLabel}</b>
            <span className="shopfront-review-rating-text" data-rating={activePickerRating}>
              {activePickerRating}/5 · {ratingLabels[activePickerRating] ?? ''}
            </span>
          </div>
          <div
            className="shopfront-star-picker"
            data-rating={activePickerRating}
            role="radiogroup"
            aria-label={`Rating out of 5 for this ${targetLabel}`}
            onMouseLeave={() => setHoveredRating(0)}
          >
            {[1, 2, 3, 4, 5].map((star) => (
              <button
                key={star}
                type="button"
                role="radio"
                aria-checked={form.data.rating === star}
                aria-label={`${star} ${star === 1 ? 'star' : 'stars'}`}
                className={`shopfront-star-btn${activePickerRating >= star ? ' is-filled' : ''}`}
                onMouseEnter={() => setHoveredRating(star)}
                onFocus={() => setHoveredRating(star)}
                onBlur={() => setHoveredRating(0)}
                onClick={() => form.setData('rating', star)}
              >
                ★
              </button>
            ))}
          </div>
          <input
            value={form.data.title}
            onChange={(event) => form.setData('title', event.target.value)}
            maxLength={120}
            placeholder="Review headline (optional)"
          />
          <textarea
            rows={3}
            value={form.data.body}
            onChange={(event) => form.setData('body', event.target.value)}
            maxLength={1500}
            placeholder={`Share your experience with this ${targetLabel} (optional)`}
          />
          {(form.errors.rating || form.errors.title || form.errors.body) && (
            <small className="account-field-error">
              {form.errors.rating || form.errors.title || form.errors.body}
            </small>
          )}
          <div className="shopfront-review-form-actions">
            <button type="submit" className="button button-dark" disabled={form.processing}>
              {form.processing ? 'Publishing…' : 'Publish review'}
            </button>
          </div>
        </form>
      )}

      {reviews.length > 0 ? (
        <>
          <div className="shopfront-reviews-toolbar">
            <div className="admin-filter-tabs" role="group" aria-label="Filter reviews by star rating">
              <button
                type="button"
                className={starFilter === 'all' ? 'is-active' : ''}
                onClick={() => { setStarFilter('all'); setPage(1); }}
              >
                All ({reviews.length})
              </button>
              {[5, 4, 3, 2, 1].map((s) => (
                <button
                  key={s}
                  type="button"
                  className={starFilter === s ? 'is-active' : ''}
                  onClick={() => { setStarFilter(s); setPage(1); }}
                >
                  {s} ★
                </button>
              ))}
            </div>
            <select
              aria-label="Sort reviews"
              className="admin-select-field"
              value={sortBy}
              onChange={(e) => { setSortBy(e.target.value as 'newest' | 'highest' | 'lowest'); setPage(1); }}
            >
              <option value="newest">Newest first</option>
              <option value="highest">Highest rated</option>
              <option value="lowest">Lowest rated</option>
            </select>
          </div>

          {paginatedReviews.length > 0 ? (
            <>
              <div className="shopfront-reviews-grid">
                {paginatedReviews.map((review) => (
                  <article className="shopfront-review-card" key={review.id}>
                    <div className="shopfront-review-top">
                      <div className="shopfront-review-author">
                        <span className="shopfront-review-avatar" aria-hidden="true">
                          {authorInitials(review.authorName)}
                        </span>
                        <div className="shopfront-review-author-meta">
                          <strong>{review.authorName}</strong>
                          <div className="shopfront-review-submeta">
                            {review.productName && <span>{review.productName}</span>}
                            {review.createdAt && (
                              <span>{new Date(review.createdAt).toLocaleDateString('en-NG', { month: 'short', day: 'numeric', year: 'numeric' })}</span>
                            )}
                          </div>
                        </div>
                      </div>
                      <div className="shopfront-review-rating-col">
                        <span
                          className="shopfront-review-stars"
                          data-rating={Math.min(5, Math.max(1, Math.round(review.rating)))}
                          aria-label={`${review.rating} out of 5 stars`}
                        >
                          {'★'.repeat(review.rating)}{'☆'.repeat(5 - review.rating)}
                        </span>
                        {review.verifiedPurchase && (
                          <span className="shopfront-review-badge">Verified purchase</span>
                        )}
                      </div>
                    </div>
                    {review.title && <h3 className="shopfront-review-title">{review.title}</h3>}
                    {review.body && <p className="shopfront-review-body">{review.body}</p>}
                    {review.sellerReply && (
                      <div className="shopfront-review-reply">
                        <small>Seller reply</small>
                        <p>{review.sellerReply}</p>
                      </div>
                    )}
                  </article>
                ))}
              </div>

              {totalPages > 1 && (
                <div className="campus-pagination">
                  <div className="campus-pagination__summary">
                    <span>Showing <strong>{(safePage - 1) * perPage + 1}</strong>-<strong>{Math.min(safePage * perPage, filteredReviews.length)}</strong> of <strong>{filteredReviews.length}</strong> reviews</span>
                  </div>
                  <div className="campus-pagination__controls">
                    <button type="button" className="campus-pagination__btn" disabled={safePage <= 1} onClick={() => setPage((p) => Math.max(1, p - 1))}>Previous</button>
                    <span className="campus-pagination__summary">Page <strong>{safePage}</strong> of <strong>{totalPages}</strong></span>
                    <button type="button" className="campus-pagination__btn" disabled={safePage >= totalPages} onClick={() => setPage((p) => Math.min(totalPages, p + 1))}>Next</button>
                  </div>
                </div>
              )}
            </>
          ) : (
            <div className="shopfront-reviews-empty">
              <p>No {starFilter}-star reviews yet.</p>
              <button type="button" className="button button-outline" onClick={() => { setStarFilter('all'); setPage(1); }}>
                Show all reviews
              </button>
            </div>
          )}
        </>
      ) : (
        <div className="shopfront-reviews-empty">
          <p>{emptyText || `No ${targetLabel} reviews yet. Be the first to share feedback (optional).`}</p>
        </div>
      )}
    </div>
  );
}
