import type { PageProps as InertiaPageProps } from '@inertiajs/core';

export interface UserSummary {
  id: number;
  name: string;
  email: string;
  role: string;
  storeSlug?: string | null;
  emailVerified?: boolean;
  twoFactorEnabled?: boolean;
}

export interface NotificationItem {
  id: number;
  type: string;
  title: string;
  body: string | null;
  actionUrl: string | null;
  readAt: string | null;
  createdAt: string | null;
}

export interface SharedProps extends InertiaPageProps {
  appName: string;
  auth: { user: UserSummary | null };
  favorites?: { stores: number[]; products: number[] };
  notifications?: { unreadCount: number; recent: NotificationItem[] };
  flash: { status: string | null };
  errors?: Record<string, string | string[]>;
}

export interface StorePreview {
  id: number;
  name: string;
  slug: string;
  bio: string | null;
  category: string;
  campusZone?: string | null;
  ratingAvg?: number;
  reviewsCount?: number;
  verified: boolean;
  isStandalone?: boolean;
  billingTier?: 'basic' | 'paid' | 'free';
  productsCount: number;
  coverImageUrl?: string | null;
  landingCardImageUrl?: string | null;
  logoUrl?: string | null;
}

export interface ProductSpecification {
  label: string;
  value: string;
}

export interface ProductVariantPreview {
  id: number;
  name: string;
  size: string | null;
  color: string | null;
  price: number | null;
  stock: number;
}

export interface ProductPreview {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  specifications?: ProductSpecification[];
  usefulInfo?: string | null;
  subcategory?: string | null;
  promoTag?: string | null;
  price: number;
  stock: number;
  imageUrl: string | null;
  galleryUrls?: string[];
  isService?: boolean;
  serviceDurationMinutes?: number | null;
  requiresBookingSlot?: boolean;
  variants?: ProductVariantPreview[];
  store: Pick<StorePreview, 'name' | 'slug' | 'category' | 'verified' | 'billingTier' | 'isStandalone'>;
}
