import { useEffect, useState } from 'react';
import type { ProductPreview } from '../types';

export interface CampusCartItem extends ProductPreview {
  quantity: number;
}

const CART_KEY = 'campus-store-cart-v1';
const CART_EVENT = 'campus-store-cart-updated';

function readCart(): CampusCartItem[] {
  try {
    const value: unknown = JSON.parse(window.localStorage.getItem(CART_KEY) ?? '[]');
    if (!Array.isArray(value)) return [];

    return value.filter((item): item is CampusCartItem => Boolean(
      item && typeof item.id === 'number' && typeof item.name === 'string'
      && typeof item.slug === 'string' && typeof item.quantity === 'number'
      && item.quantity > 0 && item.store && typeof item.store.slug === 'string'
    ));
  } catch {
    return [];
  }
}

function persistCart(items: CampusCartItem[]): void {
  window.localStorage.setItem(CART_KEY, JSON.stringify(items));
  window.dispatchEvent(new Event(CART_EVENT));
}

export function useCampusCart() {
  const [items, setItems] = useState<CampusCartItem[]>([]);

  useEffect(() => {
    const sync = () => setItems(readCart());
    sync();
    window.addEventListener(CART_EVENT, sync);
    window.addEventListener('storage', sync);
    return () => {
      window.removeEventListener(CART_EVENT, sync);
      window.removeEventListener('storage', sync);
    };
  }, []);

  function updateCart(update: (current: CampusCartItem[]) => CampusCartItem[]) {
    const next = update(readCart());
    persistCart(next);
    setItems(next);
  }

  function addItem(product: ProductPreview, quantity = 1) {
    updateCart((current) => {
      const existing = current.find((item) => item.id === product.id && item.store.slug === product.store.slug);
      const nextQuantity = Math.min(product.stock, (existing?.quantity ?? 0) + quantity);
      if (nextQuantity <= 0) return current;

      const nextItem: CampusCartItem = { ...product, quantity: nextQuantity };
      return existing
        ? current.map((item) => item.id === product.id && item.store.slug === product.store.slug ? nextItem : item)
        : [...current, nextItem];
    });
  }

  function setQuantity(storeSlug: string, productId: number, quantity: number) {
    updateCart((current) => quantity <= 0
      ? current.filter((item) => !(item.id === productId && item.store.slug === storeSlug))
      : current.map((item) => item.id === productId && item.store.slug === storeSlug
        ? { ...item, quantity: Math.min(item.stock, quantity) }
        : item));
  }

  function clearStore(storeSlug: string) {
    updateCart((current) => current.filter((item) => item.store.slug !== storeSlug));
  }

  function clearCart() {
    updateCart(() => []);
  }

  return {
    items,
    count: items.reduce((total, item) => total + item.quantity, 0),
    addItem,
    setQuantity,
    clearStore,
    clearCart,
  };
}
