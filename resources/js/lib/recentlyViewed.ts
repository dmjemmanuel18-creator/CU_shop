import type { ProductPreview } from '../types';

const STORAGE_KEY = 'cu_campus_store_recently_viewed_v1';
const MAX_ITEMS = 10;

export function getRecentlyViewed(): ProductPreview[] {
  if (typeof window === 'undefined') return [];
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    return parsed.filter((item): item is ProductPreview => (
      item && typeof item === 'object' && typeof item.id === 'number' && typeof item.slug === 'string' && item.store && typeof item.store.slug === 'string'
    )).slice(0, MAX_ITEMS);
  } catch {
    return [];
  }
}

export function recordRecentlyViewed(product: ProductPreview): void {
  if (typeof window === 'undefined') return;
  try {
    const existing = getRecentlyViewed().filter((item) => item.id !== product.id);
    const next = [product, ...existing].slice(0, MAX_ITEMS);
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
  } catch {
    // Ignore storage quota / privacy mode errors
  }
}
