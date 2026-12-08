export function formatNaira(value: number | string): string {
  return new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
    maximumFractionDigits: 0,
  }).format(Number(value));
}

export function storeHref(slug: string): string {
  return `/${encodeURIComponent(slug)}`;
}
