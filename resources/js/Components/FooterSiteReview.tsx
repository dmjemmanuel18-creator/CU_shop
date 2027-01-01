import { useState } from 'react';
import type { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import Icon from './Icon';
import type { SharedProps } from '../types';

type FooterSiteReviewProps = {
  variant?: 'full' | 'compact';
  pagePath: string;
};

const RATING_LABELS: Record<number, string> = {
  1: 'Needs work',
  2: 'Fair',
  3: 'Okay',
  4: 'Very good',
  5: 'Love it!',
};

function StarIcon({ filled }: { filled: boolean }) {
  return (
    <svg
      width="18"
      height="18"
      viewBox="0 0 24 24"
      fill={filled ? 'currentColor' : 'none'}
      stroke="currentColor"
      strokeWidth="1.9"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" />
    </svg>
  );
}

export default function FooterSiteReview({ variant = 'full', pagePath }: FooterSiteReviewProps) {
  const { auth, siteReviewSummary } = usePage<SharedProps>().props;
  const [expanded, setExpanded] = useState(variant === 'full');
  const [hoveredRating, setHoveredRating] = useState(0);
  const [submitted, setSubmitted] = useState(false);

  const form = useForm({
    rating: 0,
    reviewer_name: auth.user?.name ?? '',
    message: '',
    page_url: pagePath,
  });

  const displayRating = hoveredRating || form.data.rating;
  const summaryCount = siteReviewSummary?.count ?? 0;
  const summaryAvg = siteReviewSummary?.average ?? 0;
  const summaryTone = summaryCount > 0 ? Math.min(5, Math.max(1, Math.round(summaryAvg))) : 0;

  function submit(event: FormEvent) {
    event.preventDefault();
    if (form.data.rating < 1) {
      form.setError('rating', 'Please pick a star rating from 1 to 5.');
      return;
    }

    form.transform((data) => ({
      ...data,
      page_url: pagePath,
    }));

    form.post('/site-reviews', {
      preserveScroll: true,
      onSuccess: () => {
        setSubmitted(true);
        form.reset('rating', 'message');
        form.clearErrors();
      },
      onFinish: () => form.transform((data) => data),
    });
  }

  function resetForm() {
    setSubmitted(false);
    setHoveredRating(0);
    form.clearErrors();
    form.setData({
      rating: 0,
      reviewer_name: auth.user?.name ?? '',
      message: '',
      page_url: pagePath,
    });
  }

  const renderFormContent = () => {
    if (submitted) {
      return (
        <div className="footer-review-success" role="status">
          <span className="footer-review-success-icon" aria-hidden="true">
            <Icon name="check" size={16} />
          </span>
          <div>
            <strong>Thank you for your review!</strong>
            <p>Your feedback helps us keep making Campus Store better for CU.</p>
          </div>
          <button
            type="button"
            className="footer-review-reset-btn"
            onClick={resetForm}
          >
            Write another
          </button>
        </div>
      );
    }

    return (
      <form className="footer-review-form" onSubmit={submit} noValidate>
        <div className="footer-review-rating-row" data-rating={displayRating || undefined}>
          <div
            className="footer-review-stars"
            role="radiogroup"
            aria-label="Rate your experience on Campus Store"
            onMouseLeave={() => setHoveredRating(0)}
          >
            {[1, 2, 3, 4, 5].map((star) => {
              const active = star <= displayRating;
              const selected = star === form.data.rating;
              const isTabStop = selected || (form.data.rating === 0 && star === 1);
              return (
                <button
                  key={star}
                  type="button"
                  role="radio"
                  aria-checked={selected}
                  tabIndex={isTabStop ? 0 : -1}
                  aria-label={`${star} star${star === 1 ? '' : 's'} - ${RATING_LABELS[star]}`}
                  className={`footer-review-star${active ? ' is-filled' : ''}`}
                  onMouseEnter={() => setHoveredRating(star)}
                  onFocus={() => setHoveredRating(star)}
                  onBlur={() => setHoveredRating(0)}
                  onKeyDown={(event) => {
                    let next: number | null = null;
                    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
                      next = star < 5 ? star + 1 : 1;
                    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
                      next = star > 1 ? star - 1 : 5;
                    } else if (event.key === 'Home') {
                      next = 1;
                    } else if (event.key === 'End') {
                      next = 5;
                    }
                    if (next !== null) {
                      event.preventDefault();
                      form.clearErrors('rating');
                      form.setData('rating', next);
                      const group = event.currentTarget.parentElement;
                      const buttons = group?.querySelectorAll<HTMLButtonElement>('[role="radio"]');
                      buttons?.[next - 1]?.focus();
                    }
                  }}
                  onClick={() => {
                    form.clearErrors('rating');
                    form.setData('rating', star);
                  }}
                >
                  <StarIcon filled={active} />
                </button>
              );
            })}
          </div>
          <span className="footer-review-rating-label">
            {displayRating > 0 ? RATING_LABELS[displayRating] : 'Tap to rate'}
          </span>
        </div>

        {form.errors.rating && (
          <small className="footer-review-error" role="alert">{form.errors.rating}</small>
        )}

        <div className="footer-review-inputs">
          {!auth.user && (
            <input
              type="text"
              className="footer-review-input"
              placeholder="Your name (optional)"
              maxLength={120}
              aria-label="Your name (optional)"
              value={form.data.reviewer_name}
              onChange={(e) => form.setData('reviewer_name', e.target.value)}
            />
          )}
          <textarea
            className="footer-review-textarea"
            rows={variant === 'compact' ? 2 : 3}
            maxLength={1000}
            placeholder="Share what you love about Campus Store or what we can improve…"
            aria-label="Review message"
            value={form.data.message}
            onChange={(e) => {
              form.clearErrors('message');
              form.setData('message', e.target.value);
            }}
            required
          />
        </div>

        {form.errors.message && (
          <small className="footer-review-error" role="alert">{form.errors.message}</small>
        )}

        <div className="footer-review-actions">
          <small className="footer-review-hint">
            {auth.user ? `Posting as ${auth.user.name}` : 'No account needed · stays quick & respectful'}
          </small>
          <button
            type="submit"
            className="footer-review-submit"
            disabled={form.processing}
          >
            {form.processing ? 'Sending…' : 'Submit review'}
          </button>
        </div>
      </form>
    );
  };

  if (variant === 'compact') {
    return (
      <section className={`footer-review footer-review--compact${expanded ? ' is-open' : ''}`} aria-label="Review Campus Store">
        <div className="footer-review-compact-bar">
          <div className="footer-review-compact-copy">
            <strong>Enjoying Campus Store?</strong>
            <span>
              {summaryCount > 0
                ? `${summaryAvg.toFixed(1)} ★ from ${summaryCount} campus ${summaryCount === 1 ? 'review' : 'reviews'}`
                : 'Share a quick review about the site.'}
            </span>
          </div>
          <button
            type="button"
            className="footer-review-toggle"
            aria-expanded={expanded}
            onClick={() => setExpanded((prev) => !prev)}
          >
            <Icon name="sparkles" size={14} />
            <span>{expanded ? 'Hide form' : 'Leave a review'}</span>
          </button>
        </div>
        {expanded && (
          <div className="footer-review-compact-body">
            {renderFormContent()}
          </div>
        )}
      </section>
    );
  }

  return (
    <section className="footer-review footer-review--full" aria-labelledby="footer-site-review-heading">
      <div className="footer-review-copy">
        <span className="footer-review-eyebrow">Campus Store Feedback</span>
        <h2 id="footer-site-review-heading">Review the site</h2>
        <p>
          Tell us how your experience has been.
        </p>
        {summaryCount > 0 && (
          <div className="footer-review-summary-pill" data-rating={summaryTone}>
            <span className="footer-review-summary-star" aria-hidden="true">★</span>
            <strong>{summaryAvg.toFixed(1)}</strong>
            <span>· {summaryCount} {summaryCount === 1 ? 'review' : 'reviews'}</span>
          </div>
        )}
      </div>
      <div className="footer-review-panel">
        {renderFormContent()}
      </div>
    </section>
  );
}
