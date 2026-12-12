import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import type { ProductPreview, SharedProps } from '../types';

export interface CampusCartItem extends ProductPreview {
  quantity: number;
  variantId?: number | null;
  variantName?: string | null;
}

const CART_KEY = 'campus-store-cart-v1';
const CART_EVENT = 'campus-store-cart-updated';
let syncedForUserId: number | null = null;
let cachedCart: CampusCartItem[] | null = null;

function matchesCartLine(item: CampusCartItem, storeSlug: string, productId: number, variantId?: number | null): boolean {
  return item.store.slug === storeSlug
    && item.id === productId
    && (item.variantId ?? null) === (variantId ?? null);
}

function readCart(forceRefresh = false): CampusCartItem[] {
  if (!forceRefresh && cachedCart !== null) {
    return cachedCart;
  }

  try {
    const value: unknown = JSON.parse(window.localStorage.getItem(CART_KEY) ?? '[]');
    if (!Array.isArray(value)) {
      cachedCart = [];
      return cachedCart;
    }

    cachedCart = value.filter((item): item is CampusCartItem => Boolean(
      item && typeof item.id === 'number' && typeof item.name === 'string'
      && typeof item.slug === 'string' && typeof item.quantity === 'number'
      && item.quantity > 0 && item.store && typeof item.store.slug === 'string'
    ));
    return cachedCart;
  } catch {
    cachedCart = [];
    return cachedCart;
  }
}

function persistCart(items: CampusCartItem[]): void {
  cachedCart = items;
  window.localStorage.setItem(CART_KEY, JSON.stringify(items));
  window.dispatchEvent(new Event(CART_EVENT));
}

async function apiCartRequest(url: string, method: 'PUT' | 'POST' | 'DELETE', body?: unknown): Promise<CampusCartItem[] | null> {
  try {
    const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    const response = await fetch(url, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) return null;
    const data = await response.json();
    return Array.isArray(data.items) ? (data.items as CampusCartItem[]) : null;
  } catch {
    return null;
  }
}

export function useCampusCart() {
  const page = usePage<SharedProps>();
  const authUserId = page.props.auth?.user?.id ?? null;
  const [items, setItems] = useState<CampusCartItem[]>([]);

  useEffect(() => {
    const syncLocal = () => setItems(readCart());
    const syncStorage = (event: StorageEvent) => {
      if (event.key === null || event.key === CART_KEY) {
        setItems(readCart(true));
      }
    };
    syncLocal();
    window.addEventListener(CART_EVENT, syncLocal);
    window.addEventListener('storage', syncStorage);
    return () => {
      window.removeEventListener(CART_EVENT, syncLocal);
      window.removeEventListener('storage', syncStorage);
    };
  }, []);

  useEffect(() => {
    if (!authUserId) {
      syncedForUserId = null;
      return;
    }
    if (syncedForUserId === authUserId) {
      return;
    }
    syncedForUserId = authUserId;
    const guestItems = readCart().map((item) => ({
      id: item.id,
      variantId: item.variantId ?? null,
      quantity: item.quantity,
    }));

    void (async () => {
      try {
        const merged = guestItems.length > 0
          ? await apiCartRequest('/api/cart/merge', 'POST', { items: guestItems })
          : null;
        if (merged) {
          persistCart(merged);
          return;
        }
        const res = await fetch('/api/cart', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (res.ok) {
          const data = await res.json();
          if (Array.isArray(data.items)) {
            persistCart(data.items as CampusCartItem[]);
          }
        }
      } catch {
        // Ignore transient network errors when syncing cart in background.
      }
    })();
  }, [authUserId]);

  function updateCart(update: (current: CampusCartItem[]) => CampusCartItem[]) {
    persistCart(update(readCart()));
  }

  function addItem(
    product: ProductPreview,
    quantity = 1,
    variant?: { id: number; name: string; price?: number | null; stock: number } | null,
  ) {
    let addedQty = quantity;
    updateCart((current) => {
      const variantId = variant?.id ?? null;
      const maxStock = variant ? variant.stock : product.stock;
      const unitPrice = variant?.price !== undefined && variant?.price !== null ? variant.price : product.price;
      const existing = current.find((item) => matchesCartLine(item, product.store.slug, product.id, variantId));
      const nextQuantity = Math.min(maxStock, (existing?.quantity ?? 0) + quantity);
      if (nextQuantity <= 0) return current;
      addedQty = nextQuantity;

      const nextItem: CampusCartItem = {
        ...product,
        price: unitPrice,
        stock: maxStock,
        variantId,
        variantName: variant?.name ?? null,
        quantity: nextQuantity,
      };
      return existing
        ? current.map((item) => matchesCartLine(item, product.store.slug, product.id, variantId) ? nextItem : item)
        : [...current, nextItem];
    });

    if (authUserId) {
      void apiCartRequest('/api/cart/items', 'PUT', {
        product_id: product.id,
        variant_id: variant?.id ?? null,
        quantity: addedQty,
      });
    }
  }

  function setQuantity(storeSlug: string, productId: number, quantity: number, variantId?: number | null) {
    updateCart((current) => quantity <= 0
      ? current.filter((item) => !matchesCartLine(item, storeSlug, productId, variantId))
      : current.map((item) => matchesCartLine(item, storeSlug, productId, variantId)
        ? { ...item, quantity: Math.min(item.stock, quantity) }
        : item));

    if (authUserId) {
      void apiCartRequest('/api/cart/items', 'PUT', {
        product_id: productId,
        variant_id: variantId ?? null,
        quantity: Math.max(0, quantity),
      });
    }
  }

  function clearStore(storeSlug: string) {
    updateCart((current) => current.filter((item) => item.store.slug !== storeSlug));
    if (authUserId) {
      void apiCartRequest(`/api/cart?store_slug=${encodeURIComponent(storeSlug)}`, 'DELETE');
    }
  }

  function clearCart() {
    updateCart(() => []);
    if (authUserId) {
      void apiCartRequest('/api/cart', 'DELETE');
    }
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
