import type { PageProps as InertiaPageProps } from '@inertiajs/core';

export interface UserSummary {
  id: number;
  name: string;
  email: string;
  role: string;
  storeSlug?: string | null;
}

export interface SharedProps extends InertiaPageProps {
  appName: string;
  auth: { user: UserSummary | null };
  flash: { status: string | null };
  errors?: Record<string, string | string[]>;
}

export interface StorePreview {
  id: number;
  name: string;
  slug: string;
  bio: string | null;
  category: string;
  verified: boolean;
  billingTier?: 'free' | 'paid';
  productsCount: number;
  coverImageUrl?: string | null;
  landingCardImageUrl?: string | null;
  logoUrl?: string | null;
}

export interface ProductPreview {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  subcategory?: string | null;
  promoTag?: string | null;
  price: number;
  stock: number;
  imageUrl: string | null;
  store: Pick<StorePreview, 'name' | 'slug' | 'category' | 'verified' | 'billingTier'>;
}
