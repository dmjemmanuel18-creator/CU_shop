import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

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
      <div className="shopfront-reviews-toolbar">
        <p className="shopfront-reviews-meta">
          {count > 0
            ? `${average} ★ average from ${count} ${count === 1 ? 'review' : 'reviews'}`
            : (emptyText || `No ${targetLabel} reviews yet. Be the first to share feedback (optional).`)}
        </p>
        <div className="shopfront-reviews-cta">
          {canReview && (
            <button
              type="button"
              className="button button-outline"
              onClick={() => setFormOpen((open) => !open)}
            >
              {formOpen ? 'Close review form' : `Leave a ${targetLabel} review`}
            </button>
          )}
          {hasReviewed && (
            <span className="shopfront-review-badge">You reviewed this {targetLabel}</span>
          )}
          {!isAuthenticated && (
            <Link className="text-link" href={`/login?redirect=${encodeURIComponent(loginRedirectUrl)}`}>
              Sign in to leave a review
            </Link>
          )}
        </div>
      </div>

      {canReview && formOpen && (
        <form className="shopfront-review-form" onSubmit={submit}>
          <div className="shopfront-review-form-header">
            <b>Rate this {targetLabel}</b>
            <span>{form.data.rating}/5 · {ratingLabels[form.data.rating] ?? ''}</span>
          </div>
          <div className="shopfront-star-picker" role="radiogroup" aria-label={`Rating out of 5 for this ${targetLabel}`}>
            {[1, 2, 3, 4, 5].map((star) => (
              <button
                key={star}
                type="button"
                role="radio"
                aria-checked={form.data.rating === star}
                aria-label={`${star} ${star === 1 ? 'star' : 'stars'}`}
                className={`shopfront-star-btn${form.data.rating >= star ? ' is-filled' : ''}`}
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

      {reviews.length > 0 && (
        <div className="shopfront-reviews-grid">
          {reviews.map((review) => (
            <article className="shopfront-review-card" key={review.id}>
              <div className="shopfront-review-top">
                <div className="shopfront-review-author">
                  <strong>{review.authorName}{review.productName ? ` · ${review.productName}` : ''}</strong>
                  {review.verifiedPurchase && (
                    <span className="shopfront-review-badge">Verified purchase</span>
                  )}
                </div>
                <span aria-label={`${review.rating} out of 5 stars`}>
                  {'★'.repeat(review.rating)}{'☆'.repeat(5 - review.rating)}
                </span>
              </div>
              {review.title && <b>{review.title}</b>}
              {review.body && <p>{review.body}</p>}
              {review.sellerReply && (
                <div className="shopfront-review-reply">
                  <small>Seller reply</small>
                  <p>{review.sellerReply}</p>
                </div>
              )}
            </article>
          ))}
        </div>
      )}
    </div>
  );
}
