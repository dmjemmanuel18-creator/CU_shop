import type { PageProps as InertiaPageProps } from '@inertiajs/core';

export interface UserSummary {
  id: number;
  name: string;
  email: string;
  role: string;
  storeSlug?: string | null;
  storeIsPublished?: boolean;
  hasActiveShopPlan?: boolean;
  hasLockedStore?: boolean;
  hasDirectPlus?: boolean;
  inGracePeriod?: boolean;
  emailVerified?: boolean;
  twoFactorEnabled?: boolean;
  hasCommissionFreeWeek?: boolean;
  contactDefaults?: {
    phone: string;
    preferredChannel: 'whatsapp' | 'telegram' | 'snapchat' | 'instagram' | 'tiktok';
    preferredHandle: string;
    billingHostel: string;
    billingRoom: string;
  };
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

export interface ProvisionedCredentialsFlash {
  email: string;
  password: string;
  storeName: string;
  storeSlug: string;
  role: string;
  loginUrl: string;
}

export interface PromoTrialBannerOffer {
  id: number;
  kind: 'open' | 'promo_code';
  name: string;
  description: string | null;
  modalBadge: string | null;
  modalHeadline: string | null;
  modalCtaLabel: string | null;
  modalFooterNote: string | null;
  headerTagLabel?: string | null;
  planKey: 'basic' | 'pro' | 'direct_plus';
  planKeys?: ('basic' | 'pro' | 'direct_plus')[];
  planOptions?: { key: 'basic' | 'pro' | 'direct_plus'; label: string }[];
  isMultiPlan?: boolean;
  planLabel: string;
  discountPercentage?: number;
  isFreeTrial?: boolean;
  durationLabel: string;
  code: string | null;
  startsAt: string | null;
  claimDeadlineAt?: string | null;
  endsAt: string | null;
  maxUses: number | null;
  usedCount: number;
  spotsLeft: number | null;
  claimUrl: string;
}

export interface SharedProps extends InertiaPageProps {
  appName: string;
  auth: { user: UserSummary | null };
  favorites?: { stores: number[]; products: number[] };
  notifications?: { unreadCount: number; recent: NotificationItem[] };
  flash: {
    status: string | null;
    provisionedCredentials?: ProvisionedCredentialsFlash | null;
  };
  siteReviewSummary?: { count: number; average: number };
  promoTrialBanners?: {
    openOffer: PromoTrialBannerOffer | null;
    promoCodeOffer: PromoTrialBannerOffer | null;
  };
  paystackTestMode?: boolean;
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
  bannerStyle?: string | null;
  accentColor?: string | null;
  logoUrl?: string | null;
  isOpenNow?: boolean;
  hoursStatusLabel?: string | null;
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

export interface PaginationLink {
  url: string | null;
  label: string;
  active: boolean;
}

export interface PaginatedData<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page?: number;
  total: number;
  from?: number | null;
  to?: number | null;
  prev_page_url: string | null;
  next_page_url: string | null;
  links?: PaginationLink[];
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
  originalPrice?: number | null;
  promoEndsAt?: string | null;
  stock: number;
  imageUrl: string | null;
  galleryUrls?: string[];
  isService?: boolean;
  serviceDurationMinutes?: number | null;
  requiresBookingSlot?: boolean;
  isPreorder?: boolean;
  preorderDate?: string | null;
  variants?: ProductVariantPreview[];
  store: Pick<StorePreview, 'name' | 'slug' | 'category' | 'verified' | 'billingTier' | 'isStandalone'> & {
    sellerProfileSlug?: string | null;
  };
}
