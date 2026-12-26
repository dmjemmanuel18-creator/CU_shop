const nairaFormatter = new Intl.NumberFormat('en-NG', {
  style: 'currency',
  currency: 'NGN',
  maximumFractionDigits: 0,
});

export function formatNaira(value: number | string): string {
  return nairaFormatter.format(Number(value));
}

export function formatPercent(value: number): string {
  return Number.isInteger(value) ? String(value) : String(Number(value.toFixed(2)));
}

function parseDateValue(value: string | number | Date | null | undefined): Date | null {
  if (value === null || value === undefined || value === '') return null;
  if (value instanceof Date) {
    return Number.isNaN(value.getTime()) ? null : value;
  }
  if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value.trim())) {
    const parsed = new Date(`${value.trim()}T00:00:00`);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
  }
  const parsed = new Date(value);
  return Number.isNaN(parsed.getTime()) ? null : parsed;
}

const dateFormatter = new Intl.DateTimeFormat('en-GB', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
});

const dateTimeFormatter = new Intl.DateTimeFormat('en-GB', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
});

const dateTimeLagosFormatter = new Intl.DateTimeFormat('en-GB', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
  timeZone: 'Africa/Lagos',
});

export function formatDate(value: string | number | Date | null | undefined, fallback = '-'): string {
  const date = parseDateValue(value);
  return date ? dateFormatter.format(date) : fallback;
}

export function formatDateTime(value: string | number | Date | null | undefined, fallback = '-'): string {
  const date = parseDateValue(value);
  return date ? dateTimeFormatter.format(date) : fallback;
}

export function formatDateTimeLagos(value: string | number | Date | null | undefined, fallback = '-'): string {
  const date = parseDateValue(value);
  return date ? dateTimeLagosFormatter.format(date) : fallback;
}

export function storeHref(slug: string): string {
  return `/${encodeURIComponent(slug)}`;
}

export function productHref(storeSlug: string, productSlug: string, isStandalone = false): string {
  if (isStandalone) {
    return `/items/${encodeURIComponent(productSlug)}`;
  }

  return `${storeHref(storeSlug)}/products/${encodeURIComponent(productSlug)}`;
}

export function checkoutHref(storeSlug: string, isStandalone = false, productSlug?: string): string {
  if (isStandalone && productSlug) {
    return `/items/${encodeURIComponent(productSlug)}/checkout`;
  }

  return `${storeHref(storeSlug)}/checkout`;
}
