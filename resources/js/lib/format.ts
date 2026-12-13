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
