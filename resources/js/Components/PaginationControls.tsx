import { router } from '@inertiajs/react';
import type { PaginatedData } from '../types';

type Props = {
  pagination: Pick<
    PaginatedData<unknown>,
    'current_page' | 'last_page' | 'total' | 'from' | 'to' | 'prev_page_url' | 'next_page_url' | 'links'
  >;
  label?: string;
  onNavigate?: (url: string) => void;
  className?: string;
};

function cleanLinkLabel(label: string): string {
  return label
    .replace(/&laquo;|&raquo;/g, '')
    .replace(/Previous|Next/gi, '')
    .trim();
}

export default function PaginationControls({
  pagination,
  label = 'items',
  onNavigate,
  className = '',
}: Props) {
  const { current_page, last_page, total, from, to, prev_page_url, next_page_url, links } = pagination;

  if (total === 0 && last_page <= 1) {
    return null;
  }

  function visit(url: string | null) {
    if (!url) return;
    if (onNavigate) {
      onNavigate(url);
      return;
    }
    router.visit(url, { preserveScroll: true, preserveState: true });
  }

  const pageLinks = (links ?? []).filter((link) => {
    const cleaned = cleanLinkLabel(link.label);
    return cleaned !== '' && (cleaned === '...' || /^\d+$/.test(cleaned));
  });

  return (
    <nav aria-label={`${label} pagination`} className={`campus-pagination ${className}`.trim()}>
      <div className="campus-pagination__summary">
        {from != null && to != null ? (
          <span>
            Showing <strong>{from}</strong>–<strong>{to}</strong> of <strong>{total}</strong> {label}
          </span>
        ) : (
          <span>
            Page <strong>{current_page}</strong> of <strong>{last_page}</strong> ({total} {label})
          </span>
        )}
      </div>

      {last_page > 1 && (
        <div className="campus-pagination__controls">
          <button
            type="button"
            disabled={!prev_page_url}
            onClick={() => visit(prev_page_url)}
            className="campus-pagination__btn"
          >
            Previous
          </button>

          {pageLinks.length > 0 && (
            <div className="campus-pagination__pages">
              {pageLinks.map((link, idx) => {
                const text = cleanLinkLabel(link.label);
                if (text === '...') {
                  return (
                    <span key={`dots-${idx}`} className="campus-pagination__dots" aria-hidden="true">
                      …
                    </span>
                  );
                }
                return (
                  <button
                    key={`${text}-${idx}`}
                    type="button"
                    disabled={!link.url || link.active}
                    aria-current={link.active ? 'page' : undefined}
                    aria-label={`Page ${text}`}
                    onClick={() => visit(link.url)}
                    className={`campus-pagination__btn campus-pagination__page${link.active ? ' is-active' : ''}`}
                  >
                    {text}
                  </button>
                );
              })}
            </div>
          )}

          <button
            type="button"
            disabled={!next_page_url}
            onClick={() => visit(next_page_url)}
            className="campus-pagination__btn"
          >
            Next
          </button>
        </div>
      )}
    </nav>
  );
}
