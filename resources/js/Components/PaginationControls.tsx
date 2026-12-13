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
    <div
      className={`mt-4 flex flex-col gap-2.5 border-t border-slate-200/80 pt-3 text-xs text-slate-600 sm:flex-row sm:items-center sm:justify-between ${className}`}
    >
      <div>
        {from != null && to != null ? (
          <span>
            Showing <strong className="font-semibold text-slate-900">{from}</strong>–
            <strong className="font-semibold text-slate-900">{to}</strong> of{' '}
            <strong className="font-semibold text-slate-900">{total}</strong> {label}
          </span>
        ) : (
          <span>
            Page <strong className="font-semibold text-slate-900">{current_page}</strong> of{' '}
            <strong className="font-semibold text-slate-900">{last_page}</strong> ({total} {label})
          </span>
        )}
      </div>

      {last_page > 1 && (
        <div className="flex flex-wrap items-center gap-1.5">
          <button
            type="button"
            disabled={!prev_page_url}
            onClick={() => visit(prev_page_url)}
            className="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 font-medium text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-45"
          >
            Previous
          </button>

          {pageLinks.length > 0 && (
            <div className="hidden items-center gap-1 sm:flex">
              {pageLinks.map((link, idx) => {
                const text = cleanLinkLabel(link.label);
                if (text === '...') {
                  return (
                    <span key={`dots-${idx}`} className="px-1.5 text-slate-400">
                      …
                    </span>
                  );
                }
                return (
                  <button
                    key={`${text}-${idx}`}
                    type="button"
                    disabled={!link.url || link.active}
                    onClick={() => visit(link.url)}
                    className={`min-w-[2rem] rounded-lg px-2 py-1.5 font-medium transition ${
                      link.active
                        ? 'bg-slate-900 text-white'
                        : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                    }`}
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
            className="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 font-medium text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-45"
          >
            Next
          </button>
        </div>
      )}
    </div>
  );
}
