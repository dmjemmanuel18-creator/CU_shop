import { Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Icon from '../../Components/Icon';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../../lib/phoneInput';
import PaginationControls from '../../Components/PaginationControls';
import ShareQrCard from '../../Components/ShareQrCard';
import AccessibleDialog from '../../Components/AccessibleDialog';
import SiteLayout from '../../Components/SiteLayout';
import { formatDate, formatNaira, formatPercent, productHref } from '../../lib/format';
import {
  PRODUCT_IMAGE_ACCEPT,
  firstProductImageError,
  formatUploadSize,
  prepareProductImage,
  prepareProductImages,
} from '../../lib/imageUpload';
import {
  DEFAULT_MAX_UPLOAD_BYTES,
  DEFAULT_MAX_UPLOAD_LABEL,
  firstVerificationError,
  formatFileSize,
  validateVerificationFile,
} from '../../lib/verificationUpload';
import type { PaginatedData, SharedProps } from '../../types';

type SpecificationDraft = { label: string; value: string };
type VariantDraft = { id?: number; name: string; size: string; color: string; price: string; stock: string; low_stock_threshold: string };
type GalleryImage = { id: number; url: string; isPrimary: boolean };

interface StandaloneProduct {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  specifications?: SpecificationDraft[];
  usefulInfo?: string | null;
  category: string;
  price: number;
  stock: number;
  lowStockThreshold: number;
  imageUrl: string | null;
  images?: GalleryImage[];
  active: boolean;
  isService?: boolean;
  serviceDurationMinutes?: number | null;
  requiresBookingSlot?: boolean;
  isPreorder?: boolean;
  preorderDate?: string | null;
  variants?: { id: number; name: string; size: string | null; color: string | null; price: number | null; stock: number; lowStockThreshold: number }[];
}

interface StandaloneBooking {
  id: number;
  productName: string;
  durationMinutes: number | null;
  buyerName: string;
  buyerPhone: string;
  buyerEmail: string | null;
  scheduledDate: string | null;
  timeSlot: string;
  locationNote: string | null;
  customRequirements: string | null;
  status: 'requested' | 'confirmed' | 'completed' | 'cancelled' | string;
  sellerNote: string | null;
}

interface StandaloneOrder {
  id: number;
  orderNumber: string;
  buyerName: string;
  buyerPhone: string;
  status: string;
  paymentStatus: string;
  paymentMethod: string;
  total: number;
  amountPaid: number;
  fulfillmentType: string;
  pickupLocation: string | null;
  hasPickupCode?: boolean;
  pickupVerifiedAt?: string | null;
  createdAt: string | null;
  items: { name: string; variantName: string | null; quantity: number; lineTotal: number }[];
}

interface PayoutSummary {
  summary: {
    grossSales: number;
    buyerVatCollected: number;
    platformCommission: number;
    sellerCommissionShare: number;
    paystackFees: number;
    refundsTotal: number;
    estimatedNetSellerPayout: number;
    commissionRate: number;
    subaccountConnected: boolean;
    bankName: string | null;
    accountLastFour: string | null;
  };
  ledger: {
    id: number;
    orderNumber: string;
    total: number;
    paymentTotal: number;
    buyerVat: number;
    sellerCommissionShare: number;
    paymentFee: number;
    status: string;
    paidAt: string | null;
  }[];
}

interface LockedStoreSummary {
  id: number;
  name: string;
  slug: string;
  hasArchivedProDesign: boolean;
}

interface DirectPlanInfo {
  tier: 'free' | 'plus';
  freeListingLimit: number;
  freeCommissionPercentage: number;
  plusCommissionPercentage: number;
  plusPrice: number;
  plusAvailable: boolean;
  verificationStatus: string;
  verified: boolean;
  grace?: {
    endsAt: string;
    daysRemaining: number;
  } | null;
}

interface DirectVerificationInfo {
  status: string;
  verified: boolean;
  eligible: boolean;
  note: string | null;
  verifiedAt: string | null;
  expiresAt?: string | null;
  isExpired?: boolean;
  defaultMatric: string;
  studentEmailDomains: string[];
  documentTypes: Record<string, string>;
  maxUploadBytes?: number;
  maxUploadLabel?: string;
  latestRequest: {
    id: number;
    method: string;
    status: string;
    studentEmail: string | null;
    documentType: string | null;
    reviewNote: string | null;
    createdAt: string | null;
  } | null;
}

interface SellingIndexProps {
  products: PaginatedData<StandaloneProduct>;
  orders: PaginatedData<StandaloneOrder>;
  bookings?: StandaloneBooking[];
  totalProductsCount: number;
  search: string;
  productStatusFilter: string;
  orderStatusFilter: string;
  listingLimit: number | null;
  canUsePreorder?: boolean;
  canUseQrCodes?: boolean;
  commissionPercentage: number;
  directPlan?: DirectPlanInfo;
  verification?: DirectVerificationInfo;
  categories: string[];
  campusZones: string[];
  hasShopAccess: boolean;
  lockedStores?: LockedStoreSummary[];
  paystackConfigured: boolean;
  paystackBanks: { name: string; code: string }[];
  payoutSummary: PayoutSummary;
  sellerSettings: {
    phone: string | null;
    whatsappNumber: string | null;
    acceptsWhatsappOrders?: boolean;
    telegramHandle?: string | null;
    instagramHandle?: string | null;
    snapchatHandle?: string | null;
    tiktokHandle?: string | null;
    acceptsOnlinePayment?: boolean;
    campusZone: string | null;
    offersPickup: boolean;
    pickupLocation: string | null;
    subaccountConnected: boolean;
    bankName: string | null;
    payoutAccountName: string | null;
    payoutAccountLastFour: string | null;
  };
}

type ProductFormData = {
  name: string;
  category: string;
  description: string;
  specifications: SpecificationDraft[];
  useful_info: string;
  price: string;
  stock: string;
  low_stock_threshold: string;
  is_active: boolean;
  is_service: boolean;
  service_duration_minutes: string;
  requires_booking_slot: boolean;
  is_preorder: boolean;
  preorder_date: string;
  image: File | null;
  images: File[];
  remove_image_ids: number[];
  primary_image_id: number | null;
  variants: VariantDraft[];
  listing_limit?: string;
};

const emptyProductForm = (defaultCategory: string): ProductFormData => ({
  name: '',
  category: defaultCategory,
  description: '',
  specifications: [],
  useful_info: '',
  price: '',
  stock: '1',
  low_stock_threshold: '5',
  is_active: true,
  is_service: false,
  service_duration_minutes: '60',
  requires_booking_slot: true,
  is_preorder: false,
  preorder_date: '',
  image: null,
  images: [],
  remove_image_ids: [],
  primary_image_id: null,
  variants: [],
});

const ORDER_STATUSES = [
  { value: 'preparing', label: 'Preparing' },
  { value: 'ready_for_pickup', label: 'Ready for pickup' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
];

export default function SellingIndex({
  products,
  orders,
  bookings = [],
  totalProductsCount,
  search,
  productStatusFilter,
  orderStatusFilter,
  listingLimit,
  canUsePreorder,
  canUseQrCodes,
  commissionPercentage,
  directPlan,
  verification,
  categories,
  campusZones,
  hasShopAccess,
  lockedStores = [],
  paystackConfigured,
  paystackBanks,
  payoutSummary,
  sellerSettings,
}: SellingIndexProps) {
  const { errors: pageErrors } = usePage<SharedProps>().props;
  const [query, setQuery] = useState(search);
  const [pickupCodes, setPickupCodes] = useState<Record<number, string>>({});
  const [pickupErrorOrderId, setPickupErrorOrderId] = useState<number | null>(null);
  const defaultCategory = categories[0] ?? 'Apparel';
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<StandaloneProduct | null>(null);
  const [qrProduct, setQrProduct] = useState<StandaloneProduct | null>(null);
  const [preparingImages, setPreparingImages] = useState(false);
  const [clientPrimaryError, setClientPrimaryError] = useState<string | null>(null);
  const [clientGalleryError, setClientGalleryError] = useState<string | null>(null);
  const productForm = useForm<ProductFormData>(emptyProductForm(defaultCategory));

  async function handlePrimaryImage(file: File | null, input: HTMLInputElement) {
    setClientPrimaryError(null);
    if (!file) {
      productForm.setData('image', null);
      return;
    }
    setPreparingImages(true);
    try {
      const result = await prepareProductImage(file);
      if (result.error) {
        setClientPrimaryError(result.error);
        productForm.setData('image', null);
        input.value = '';
      } else {
        productForm.setData('image', result.file);
      }
    } finally {
      setPreparingImages(false);
    }
  }

  async function handleGalleryImages(files: File[], input: HTMLInputElement) {
    setClientGalleryError(null);
    if (!files.length) {
      productForm.setData('images', []);
      return;
    }
    setPreparingImages(true);
    try {
      const result = await prepareProductImages(files, 6);
      if (result.error) {
        setClientGalleryError(result.error);
      }
      productForm.setData('images', result.files);
      if (!result.files.length) {
        input.value = '';
      }
    } finally {
      setPreparingImages(false);
    }
  }

  const settingsForm = useForm({
    phone: sellerSettings.phone ?? '',
    whatsapp_number: sellerSettings.whatsappNumber ?? '',
    accepts_whatsapp_orders: sellerSettings.acceptsWhatsappOrders ?? true,
    telegram_handle: sellerSettings.telegramHandle ?? '',
    instagram_handle: sellerSettings.instagramHandle ?? '',
    snapchat_handle: sellerSettings.snapchatHandle ?? '',
    tiktok_handle: sellerSettings.tiktokHandle ?? '',
    accepts_online_payment: sellerSettings.acceptsOnlinePayment ?? true,
    campus_zone: sellerSettings.campusZone ?? '',
    offers_pickup: sellerSettings.offersPickup,
    pickup_location: sellerSettings.pickupLocation ?? '',
    bank_code: '',
    account_number: '',
  });

  const documentTypes = verification?.documentTypes ?? {
    student_id: 'Student ID Card',
    course_form: 'Signed Course Registration Form',
    admission_letter: 'Admission Letter',
    fee_receipt: 'School Fees Receipt',
    other: 'Other Official Student Document',
  };
  const studentEmailDomains = verification?.studentEmailDomains ?? ['stu.cu.edu.ng'];
  const [verifyMethod, setVerifyMethod] = useState<'student_email' | 'document'>('student_email');
  const verificationForm = useForm<{
    method: 'student_email' | 'document';
    student_email: string;
    document_type: string;
    matric_number: string;
    document: File | null;
    selfie: File | null;
    verification?: string;
  }>({
    method: 'student_email',
    student_email: '',
    document_type: Object.keys(documentTypes)[0] ?? 'student_id',
    matric_number: verification?.defaultMatric ?? '',
    document: null,
    selfie: null,
  });

  const isPlusTier = directPlan?.tier === 'plus' || listingLimit === null;
  const directGrace = directPlan?.grace ?? null;
  const formattedDirectGraceEnd = directGrace?.endsAt
    ? (formatDate(directGrace.endsAt, '') || null)
    : null;
  const limitReached = listingLimit !== null && totalProductsCount >= listingLimit;
  const splitHalf = commissionPercentage / 2;

  function applyFilters(next: { q?: string; product_status?: string; order_status?: string }) {
    router.get('/sell', {
      q: (next.q !== undefined ? next.q : query) || undefined,
      product_status: next.product_status ?? productStatusFilter,
      order_status: next.order_status ?? orderStatusFilter,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  function openCreate() {
    setEditing(null);
    setClientPrimaryError(null);
    setClientGalleryError(null);
    productForm.clearErrors();
    productForm.setData(emptyProductForm(defaultCategory));
    setModalOpen(true);
  }

  function openEdit(product: StandaloneProduct) {
    setEditing(product);
    setClientPrimaryError(null);
    setClientGalleryError(null);
    productForm.clearErrors();
    productForm.setData({
      name: product.name,
      category: product.category || defaultCategory,
      description: product.description ?? '',
      specifications: (product.specifications ?? []).map((spec) => ({ label: spec.label, value: spec.value })),
      useful_info: product.usefulInfo ?? '',
      price: String(product.price),
      stock: String(product.stock),
      low_stock_threshold: String(product.lowStockThreshold ?? 5),
      is_active: product.active,
      is_service: Boolean(product.isService),
      service_duration_minutes: String(product.serviceDurationMinutes ?? 60),
      requires_booking_slot: product.requiresBookingSlot ?? true,
      is_preorder: Boolean(product.isPreorder),
      preorder_date: product.preorderDate ?? '',
      image: null,
      images: [],
      remove_image_ids: [],
      primary_image_id: product.images?.find((img) => img.isPrimary)?.id ?? null,
      variants: (product.variants ?? []).map((v) => ({
        id: v.id,
        name: v.name,
        size: v.size ?? '',
        color: v.color ?? '',
        price: v.price !== null ? String(v.price) : '',
        stock: String(v.stock),
        low_stock_threshold: String(v.lowStockThreshold ?? 5),
      })),
    });
    setModalOpen(true);
  }

  function submitProduct(event: FormEvent) {
    event.preventDefault();
    const url = editing ? `/sell/products/${editing.id}` : '/sell/products';
    const options = {
      forceFormData: true,
      onSuccess: () => {
        setModalOpen(false);
        setEditing(null);
        productForm.reset();
      },
      onFinish: () => productForm.transform((data) => data),
    };

    if (editing) {
      productForm.transform((data) => ({ ...data, _method: 'put', sync_variants: true, sync_specifications: true }));
      productForm.post(url, options);
    } else {
      productForm.post(url, options);
    }
  }

  function submitSettings(event: FormEvent) {
    event.preventDefault();
    settingsForm.put('/sell/settings', {
      preserveScroll: true,
      onSuccess: () => {
        settingsForm.setData((prev) => ({ ...prev, bank_code: '', account_number: '' }));
      },
    });
  }

  const maxUploadBytes = verification?.maxUploadBytes ?? DEFAULT_MAX_UPLOAD_BYTES;
  const maxUploadLabel = verification?.maxUploadLabel ?? DEFAULT_MAX_UPLOAD_LABEL;
  const [clientVerifyError, setClientVerifyError] = useState<string | null>(null);

  function handleVerifyFile(field: 'document' | 'selfie', file: File | null) {
    setClientVerifyError(null);
    verificationForm.clearErrors(field);
    if (!file) {
      verificationForm.setData(field, null);
      return;
    }
    const err = validateVerificationFile(file, field, maxUploadBytes, maxUploadLabel);
    if (err) {
      verificationForm.setData(field, null);
      verificationForm.setError(field, err);
      setClientVerifyError(err);
      return;
    }
    verificationForm.setData(field, file);
  }

  function submitVerification(event: FormEvent) {
    event.preventDefault();
    setClientVerifyError(null);
    if (verifyMethod === 'document') {
      if (!verificationForm.data.document) {
        const msg = 'Upload a valid student ID, course form, admission letter, or school fees receipt.';
        verificationForm.setError('document', msg);
        setClientVerifyError(msg);
        return;
      }
      const docErr = validateVerificationFile(verificationForm.data.document, 'document', maxUploadBytes, maxUploadLabel);
      if (docErr) {
        verificationForm.setError('document', docErr);
        setClientVerifyError(docErr);
        return;
      }
      if (verificationForm.data.selfie) {
        const selfieErr = validateVerificationFile(verificationForm.data.selfie, 'selfie', maxUploadBytes, maxUploadLabel);
        if (selfieErr) {
          verificationForm.setError('selfie', selfieErr);
          setClientVerifyError(selfieErr);
          return;
        }
      }
    }
    verificationForm.transform((data) => ({ ...data, method: verifyMethod }));
    verificationForm.post('/sell/verification', {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        setClientVerifyError(null);
        verificationForm.setData((prev) => ({ ...prev, document: null, selfie: null }));
      },
      onError: (errs) => {
        setClientVerifyError(firstVerificationError(errs));
      },
      onFinish: () => verificationForm.transform((data) => data),
    });
  }

  return (
    <SiteLayout title="Direct Listings" headerVariant="profile">
      <section className="account-page">
        <div className="account-shell">
          <header className="account-heading">
            <div>
              <span className="eyebrow">
                DIRECT SELLER WORKSPACE · {isPlusTier ? 'PLUS TIER' : 'FREE TIER'}
              </span>
              <h1>Sell individual items without a shop</h1>
            </div>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 10 }}>
              {isPlusTier && (
                <Link className="button button-dark" href="/direct-admin">
                  <Icon name="sparkles" size={16} />Open Direct Plus Admin
                </Link>
              )}
              {hasShopAccess ? (
                <Link className="button button-outline" href="/seller-admin">
                  <Icon name="store" size={16} />Open shop dashboard
                </Link>
              ) : lockedStores.length > 0 ? (
                <Link className="button button-outline" href={`/seller-plan?from=seller-admin&store=${encodeURIComponent(lockedStores[0].slug)}`}>
                  <Icon name="lock" size={16} />Renew plan to unlock shop
                </Link>
              ) : (
                <Link className="button button-outline" href="/seller-plan?from=register">
                  <Icon name="store" size={16} />Upgrade to a shop plan
                </Link>
              )}
              <Link className="button button-outline" href="/sell/qr-codes">
                <Icon name="qr-code" size={16} />QR codes
              </Link>
              <button type="button" className="button button-dark" onClick={openCreate} disabled={limitReached}>
                <Icon name="plus" size={16} />Add item
              </button>
            </div>
          </header>

          {directGrace && (
            <div className="admin-grace-banner" role="alert">
              <div className="admin-grace-banner-copy">
                <Icon name="lock" size={17} />
                <div>
                  <strong>
                    Missed Direct Plus payment - {directGrace.daysRemaining} {directGrace.daysRemaining === 1 ? 'day' : 'days'} remaining before reverting to Free
                  </strong>
                  <p>
                    Your Direct Plus benefits stay active
                    {formattedDirectGraceEnd ? ` until ${formattedDirectGraceEnd}` : ' for 7 days'}.
                    Renew before the grace window ends to avoid reverting to Direct Free (capped at {directPlan?.freeListingLimit ?? 10} new listings).
                  </p>
                </div>
              </div>
              <Link className="admin-button admin-button--primary" href="/seller-plan?mode=direct&from=sell">
                Renew Direct Plus
              </Link>
            </div>
          )}

          {lockedStores.length > 0 && (
            <div className="locked-shop-selling-banner" role="status">
              <div className="locked-shop-selling-copy">
                <Icon name="lock" size={18} />
                <div>
                  <strong>
                    {lockedStores.length === 1
                      ? `${lockedStores[0].name} is locked - your products remain purchasable individually`
                      : 'Your shops are locked - your products remain purchasable individually'}
                  </strong>
                  <p>
                    Because the 7-day subscription grace period ended, your storefront is hidden from buyers, while all active products from your shop continue selling below as individual listings . Renew your plan anytime to unlock your shop
                    {lockedStores.some((s) => s.hasArchivedProDesign)
                      ? ' - renewing Pro also restores all of your custom Store Editor designs.'
                      : '.'}
                  </p>
                </div>
              </div>
              <Link className="admin-button admin-button--primary" href={`/seller-plan?from=seller-admin&store=${encodeURIComponent(lockedStores[0].slug)}`}>
                Unlock shop
              </Link>
            </div>
          )}

          <div className={`seller-listing-notice${limitReached ? ' is-full' : ''}`}>
            <span>
              <strong>
                {listingLimit === null
                  ? `Direct Plus active · ${totalProductsCount} listing${totalProductsCount === 1 ? '' : 's'} (unlimited)`
                  : `Direct Free · ${totalProductsCount} of ${listingLimit} direct listings used`}
              </strong>
              <small>
                {listingLimit === null
                  ? `You enjoy unlimited direct listings, ${formatPercent(commissionPercentage)}% split commission on Paystack orders, and verification eligibility.`
                  : limitReached
                    ? `You have reached the Direct Free limit (${listingLimit} items). Upgrade to Direct Plus for unlimited listings and lower commission, or open a shop plan.`
                    : `${listingLimit - totalProductsCount} slot${listingLimit - totalProductsCount === 1 ? '' : 's'} remaining on Direct Free. Contact orders stay commission-free.`}
              </small>
              {productForm.errors.listing_limit && <small className="admin-field-error">{productForm.errors.listing_limit}</small>}
            </span>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
              <Link className="admin-button admin-button--primary" href="/seller-plan?mode=direct&from=sell">
                {isPlusTier ? 'Manage Direct Plus' : `Upgrade to Plus (₦${(directPlan?.plusPrice ?? 3000).toLocaleString('en-NG')}/mo)`}
              </Link>
              {!hasShopAccess && (
                <Link className="admin-button admin-button--outline" href="/seller-plan?mode=shop&from=sell">
                  Compare shop plans
                </Link>
              )}
            </div>
          </div>

          <div className="account-overview-stats">
            <article>
              <span>Active listings</span>
              <strong>
                {listingLimit === null
                  ? `${products.data.filter((p) => p.active).length} (Unlimited)`
                  : `${products.data.filter((p) => p.active).length} / ${listingLimit}`}
              </strong>
            </article>
            <article>
              <span>Gross online sales</span>
              <strong>{formatNaira(payoutSummary.summary.grossSales)}</strong>
            </article>
            <article>
              <span>Est. net payout</span>
              <strong>{formatNaira(payoutSummary.summary.estimatedNetSellerPayout)}</strong>
            </article>
          </div>

          <div className="account-panels">
            <section className="account-panel">
              <div className="account-panel-heading">
                <span className="account-panel-icon"><Icon name="box" size={18} /></span>
                <div>
                  <h2>Your listed items ({products.total})</h2>
                  <p>Items listed here appear across Explore and Campus Products with direct item checkout.</p>
                </div>
              </div>

              <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
                <div className="admin-filter-tabs">
                  {['all', 'active', 'inactive'].map((ps) => (
                    <button key={ps} type="button" className={productStatusFilter === ps ? 'is-active' : ''} onClick={() => applyFilters({ product_status: ps })}>
                      {ps === 'inactive' ? 'Paused' : ps}
                    </button>
                  ))}
                </div>
                <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); applyFilters({ q: query }); }}>
                  <Icon name="search" size={16} />
                  <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search listings or orders" />
                </form>
              </div>

              {products.data.length > 0 ? (
                <>
                  <div className="admin-table-wrap">
                    <table className="admin-table admin-product-table">
                      <caption className="sr-only">Direct item listings</caption>
                      <thead>
                        <tr>
                          <th scope="col">Item</th>
                          <th scope="col">Category</th>
                          <th scope="col">Price</th>
                          <th scope="col">Stock</th>
                          <th scope="col">Status</th>
                          <th scope="col" aria-label="Actions" />
                        </tr>
                      </thead>
                      <tbody>
                        {products.data.map((product) => (
                          <tr key={product.id}>
                            <td>
                              <div className="admin-product-name">
                                <span className="admin-product-thumb">
                                  {product.imageUrl ? <img src={product.imageUrl} alt="" /> : <Icon name="box" size={19} />}
                                </span>
                                <span>
                                  <strong>{product.name}</strong>
                                  <small>{product.description || 'No description'}</small>
                                </span>
                              </div>
                            </td>
                            <td>
                              {product.category}
                              {product.isService && <small className="direct-admin-submeta">Bookable service{product.serviceDurationMinutes ? ` · ${product.serviceDurationMinutes}m` : ''}</small>}
                              {product.isPreorder && <small className="direct-admin-submeta">Pre-order{product.preorderDate ? ` · ${product.preorderDate}` : ''}</small>}
                            </td>
                            <td><strong>{formatNaira(product.price)}</strong></td>
                            <td>
                              <span className={product.stock <= 0 ? 'admin-stock-empty' : ''}>
                                {product.stock} left
                              </span>
                            </td>
                            <td>
                              <span className={`admin-tag ${product.active ? 'admin-tag--live' : 'admin-tag--draft'}`}>
                                {product.active ? 'Live' : 'Paused'}
                              </span>
                            </td>
                            <td>
                              <div className="admin-row-actions">
                                <button
                                  type="button"
                                  aria-label={`QR code for ${product.name}`}
                                  title="Listing QR code"
                                  onClick={() => setQrProduct(product)}
                                >
                                  <Icon name="qr-code" size={15} />
                                </button>
                                <Link title="View public listing" aria-label={`View ${product.name}`} href={`/items/${encodeURIComponent(product.slug)}`}>
                                  <span>↗</span>
                                </Link>
                                <button type="button" aria-label={`Edit ${product.name}`} title="Edit" onClick={() => openEdit(product)}>
                                  <span>✎</span>
                                </button>
                                <button
                                  type="button"
                                  aria-label={product.active ? `Pause ${product.name}` : `Activate ${product.name}`}
                                  title={product.active ? 'Pause item' : 'Resume item'}
                                  onClick={() => router.patch(`/sell/products/${product.id}/active`, {}, { preserveScroll: true })}
                                >
                                  <span>{product.active ? 'Ⅱ' : '▶'}</span>
                                </button>
                                <button
                                  type="button"
                                  aria-label={`Delete ${product.name}`}
                                  title="Delete item"
                                  onClick={() => {
                                    if (window.confirm(`Delete “${product.name}”? Listings with order or booking history will be paused/archived instead of permanently deleted.`)) {
                                      router.delete(`/sell/products/${product.id}`, { preserveScroll: true });
                                    }
                                  }}
                                >
                                  <span>×</span>
                                </button>
                              </div>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                  <PaginationControls pagination={products} label="listings" />
                </>
              ) : (
                <div className="admin-empty-state">
                  <span><Icon name="box" size={22} /></span>
                  <h3>No direct listings yet</h3>
                  <p>
                    {listingLimit === null
                      ? 'Add unlimited individual products on Direct Plus without needing a storefront.'
                      : `Add up to ${listingLimit} individual products on Direct Free without paying for a shop subscription.`}
                  </p>
                  <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>
                    <Icon name="plus" size={16} />List your first item
                  </button>
                </div>
              )}
            </section>

            <section className="account-panel" id="payout-contact-settings">
              <div className="account-panel-heading">
                <span className="account-panel-icon"><Icon name="wallet" size={18} /></span>
                <div>
                  <h2>Contact &amp; Paystack payout details</h2>
                  <p>
                    Choose how buyers can reach you (WhatsApp, Telegram, Instagram, Snapchat, or TikTok) and link your bank account to accept online Paystack payments (with the {formatPercent(commissionPercentage)}% split commission).
                  </p>
                </div>
              </div>

              {sellerSettings.subaccountConnected ? (
                <div className="seller-listing-notice" style={{ marginBottom: 18 }}>
                  <span>
                    <strong>
                      Payout connected: {sellerSettings.bankName || 'Bank'} (••{sellerSettings.payoutAccountLastFour})
                    </strong>
                    <small>{sellerSettings.payoutAccountName || 'Verified subaccount active for online checkout'}</small>
                  </span>
                </div>
              ) : null}

              <form className="account-form-grid" onSubmit={submitSettings}>
                <label>
                  Phone number
                  <input
                    name="phone"
                    {...PHONE_INPUT_PROPS}
                    value={settingsForm.data.phone}
                    onChange={(e) => settingsForm.setData('phone', sanitizePhoneInput(e.target.value))}
                    placeholder="+234 800 000 0000"
                    maxLength={24}
                  />
                  {settingsForm.errors.phone && <small className="account-field-error">{settingsForm.errors.phone}</small>}
                </label>

                <label>
                  WhatsApp number
                  <input
                    name="whatsapp_number"
                    {...PHONE_INPUT_PROPS}
                    value={settingsForm.data.whatsapp_number}
                    onChange={(e) => settingsForm.setData('whatsapp_number', sanitizePhoneInput(e.target.value))}
                    placeholder="+234 800 000 0000"
                    maxLength={24}
                  />
                  {settingsForm.errors.whatsapp_number && <small className="account-field-error">{settingsForm.errors.whatsapp_number}</small>}
                </label>

                <label className="admin-toggle-card">
                  <span>
                    <strong>Accept WhatsApp orders</strong>
                    <small>Show WhatsApp as a contact option on your listings.</small>
                  </span>
                  <input
                    type="checkbox"
                    checked={settingsForm.data.accepts_whatsapp_orders}
                    onChange={(e) => settingsForm.setData('accepts_whatsapp_orders', e.target.checked)}
                  />
                </label>

                <label>
                  Telegram username
                  <input
                    type="text"
                    value={settingsForm.data.telegram_handle}
                    onChange={(e) => settingsForm.setData('telegram_handle', e.target.value)}
                    placeholder="@username"
                    maxLength={60}
                  />
                  {settingsForm.errors.telegram_handle && <small className="account-field-error">{settingsForm.errors.telegram_handle}</small>}
                </label>

                <label>
                  Instagram username
                  <input
                    type="text"
                    value={settingsForm.data.instagram_handle}
                    onChange={(e) => settingsForm.setData('instagram_handle', e.target.value)}
                    placeholder="@username"
                    maxLength={60}
                  />
                  {settingsForm.errors.instagram_handle && <small className="account-field-error">{settingsForm.errors.instagram_handle}</small>}
                </label>

                <label>
                  Snapchat username
                  <input
                    type="text"
                    value={settingsForm.data.snapchat_handle}
                    onChange={(e) => settingsForm.setData('snapchat_handle', e.target.value)}
                    placeholder="username"
                    maxLength={60}
                  />
                  {settingsForm.errors.snapchat_handle && <small className="account-field-error">{settingsForm.errors.snapchat_handle}</small>}
                </label>

                <label>
                  TikTok handle
                  <input
                    type="text"
                    value={settingsForm.data.tiktok_handle}
                    onChange={(e) => settingsForm.setData('tiktok_handle', e.target.value)}
                    placeholder="@username"
                    maxLength={60}
                  />
                  {settingsForm.errors.tiktok_handle && <small className="account-field-error">{settingsForm.errors.tiktok_handle}</small>}
                </label>

                <label className="admin-toggle-card">
                  <span>
                    <strong>Accept online payments (Paystack)</strong>
                    <small>Allow card, bank transfer, and USSD checkout when your payout bank is connected.</small>
                  </span>
                  <input
                    type="checkbox"
                    checked={settingsForm.data.accepts_online_payment}
                    onChange={(e) => settingsForm.setData('accepts_online_payment', e.target.checked)}
                  />
                </label>

                <label>
                  Campus zone
                  <select value={settingsForm.data.campus_zone} onChange={(e) => settingsForm.setData('campus_zone', e.target.value)}>
                    <option value="">Select campus hall / zone</option>
                    {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
                  </select>
                </label>

                <label>
                  Pickup spot
                  <select value={settingsForm.data.pickup_location} onChange={(e) => settingsForm.setData('pickup_location', e.target.value)}>
                    <option value="">Same as campus zone</option>
                    {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
                  </select>
                </label>

                {paystackConfigured && (
                  <>
                    <label>
                      Payout bank {sellerSettings.subaccountConnected ? '(leave blank to keep current)' : ''}
                      <select value={settingsForm.data.bank_code} onChange={(e) => settingsForm.setData('bank_code', e.target.value)}>
                        <option value="">Choose bank</option>
                        {paystackBanks.map((bank) => <option key={bank.code} value={bank.code}>{bank.name}</option>)}
                      </select>
                      {settingsForm.errors.bank_code && <small className="account-field-error">{settingsForm.errors.bank_code}</small>}
                    </label>

                    <label>
                      10-digit account number
                      <input
                        value={settingsForm.data.account_number}
                        onChange={(e) => settingsForm.setData('account_number', e.target.value.replace(/\D/g, '').slice(0, 10))}
                        placeholder="0123456789"
                        maxLength={10}
                      />
                      {settingsForm.errors.account_number && <small className="account-field-error">{settingsForm.errors.account_number}</small>}
                    </label>
                  </>
                )}

                <label className="remember-row" style={{ gridColumn: '1 / -1' }}>
                  <input
                    type="checkbox"
                    checked={settingsForm.data.offers_pickup}
                    onChange={(e) => settingsForm.setData('offers_pickup', e.target.checked)}
                  />
                  <span>Offer campus pickup to buyers</span>
                </label>

                <div className="account-form-actions">
                  <button className="button button-dark" type="submit" disabled={settingsForm.processing}>
                    {settingsForm.processing ? 'Saving…' : 'Save payout & contact settings'}
                  </button>
                </div>
              </form>
            </section>

            <section className="account-panel" id="seller-verification">
              <div className="account-panel-heading">
                <span className="account-panel-icon"><Icon name="shield-check" size={18} /></span>
                <div>
                  <h2>Campus seller verification</h2>
                  <p>
                    Current status: <strong style={{ textTransform: 'capitalize' }}>{verification?.status ?? (directPlan?.verificationStatus ?? 'unverified')}</strong>
                    {verification?.verified && <span className="shopfront-product-verified"> · Verified badge active</span>}
                    {verification?.note ? ` - ${verification.note}` : ''}
                  </p>
                </div>
              </div>

              {(verification?.isExpired || verification?.status === 'expired') && (
                <div className="seller-listing-notice is-full" role="alert" style={{ marginBottom: 14 }}>
                  <span>
                    <strong>Verification expired</strong>
                    <small>
                      Your 1-year seller verification expired
                      {verification?.expiresAt
                        ? ` on ${formatDate(verification.expiresAt)}`
                        : ''}
                      . Re-verify below to restore your Verified Campus Direct Seller badge.
                    </small>
                  </span>
                </div>
              )}

              {verification?.verified && verification?.expiresAt && !verification?.isExpired && (
                <p style={{ marginBottom: 12, fontSize: 12.5, color: '#55665d' }}>
                  Verified until{' '}
                  <strong>{formatDate(verification.expiresAt)}</strong>
                  {' '}· Verification lasts 1 year and will need to be renewed once it expires.
                </p>
              )}

              {!(verification?.eligible ?? isPlusTier) ? (
                <div className="seller-listing-notice is-full">
                  <span>
                    <strong>Direct Plus required for Campus Seller verification</strong>
                    <small>
                      Upgrade to Direct Plus (₦{(directPlan?.plusPrice ?? 3000).toLocaleString('en-NG')}/mo) to unlock unlimited listings, {formatPercent(directPlan?.plusCommissionPercentage ?? 15)}% split commission, and verify via your @{studentEmailDomains[0] ?? 'stu.cu.edu.ng'} student email or CU student ID for a Verified badge across the marketplace.
                    </small>
                  </span>
                  <Link className="admin-button admin-button--primary" href="/seller-plan?mode=direct&from=sell">
                    Upgrade to Direct Plus
                  </Link>
                </div>
              ) : (
                <div>
                  {verification?.latestRequest && (
                    <p style={{ marginBottom: 12, fontSize: 13 }}>
                      Latest request ({verification.latestRequest.method.replace('_', ' ')}):{' '}
                      <strong style={{ textTransform: 'capitalize' }}>{verification.latestRequest.status}</strong>
                      {verification.latestRequest.reviewNote ? ` - ${verification.latestRequest.reviewNote}` : ''}
                    </p>
                  )}

                  {verification?.verified ? (
                    <div className="seller-listing-notice">
                      <span>
                        <strong>Verified Campus Direct Seller badge is live</strong>
                        <small>Buyers see your Verified badge on all of your direct listings across Explore, All Products, item pages, and cart.</small>
                      </span>
                    </div>
                  ) : (
                    <>
                      <div className="admin-filter-tabs" style={{ marginBottom: 14 }}>
                        <button
                          type="button"
                          className={verifyMethod === 'student_email' ? 'is-active' : ''}
                          onClick={() => setVerifyMethod('student_email')}
                        >
                          Student email link
                        </button>
                        <button
                          type="button"
                          className={verifyMethod === 'document' ? 'is-active' : ''}
                          onClick={() => setVerifyMethod('document')}
                        >
                          Upload student document
                        </button>
                      </div>

                      <form onSubmit={submitVerification} className="admin-form-grid">
                        {verifyMethod === 'student_email' ? (
                          <label className="admin-field admin-field--wide">
                            Covenant University student email ({studentEmailDomains.map((d) => `@${d}`).join(', ')})
                            <input
                              type="email"
                              value={verificationForm.data.student_email}
                              onChange={(e) => verificationForm.setData('student_email', e.target.value)}
                              placeholder={`yourname@${studentEmailDomains[0] ?? 'stu.cu.edu.ng'}`}
                              required
                            />
                            {verificationForm.errors.student_email && <small className="admin-field-error">{verificationForm.errors.student_email}</small>}
                          </label>
                        ) : (
                          <>
                            <label className="admin-field">
                              Document type
                              <select
                                value={verificationForm.data.document_type}
                                onChange={(e) => verificationForm.setData('document_type', e.target.value)}
                              >
                                {Object.entries(documentTypes).map(([key, label]) => (
                                  <option key={key} value={key}>{label}</option>
                                ))}
                              </select>
                            </label>
                            <label className="admin-field">
                              Matric/Reg No. (optional)
                              <input
                                value={verificationForm.data.matric_number}
                                onChange={(e) => verificationForm.setData('matric_number', e.target.value)}
                                placeholder="25XX00000/2X0XXXX"
                              />
                            </label>
                            <label className="admin-field admin-field--wide">
                              Student document (JPG, JPEG, JFIF, PNG, WebP, or PDF, max {maxUploadLabel})
                              <input
                                type="file"
                                accept=".jpg,.jpeg,.jfif,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                                onChange={(e) => {
                                  const file = e.target.files?.[0] ?? null;
                                  handleVerifyFile('document', file);
                                  if (file && validateVerificationFile(file, 'document', maxUploadBytes, maxUploadLabel)) {
                                    e.target.value = '';
                                  }
                                }}
                                required
                              />
                              {verificationForm.data.document && (
                                <small className="direct-admin-submeta">Selected: {verificationForm.data.document.name} ({formatFileSize(verificationForm.data.document.size)})</small>
                              )}
                              {verificationForm.errors.document && <small className="admin-field-error" role="alert">{verificationForm.errors.document}</small>}
                            </label>
                            <label className="admin-field admin-field--wide">
                              Selfie holding document (optional, JPG, PNG, or WebP, max {maxUploadLabel})
                              <input
                                type="file"
                                accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp"
                                onChange={(e) => {
                                  const file = e.target.files?.[0] ?? null;
                                  handleVerifyFile('selfie', file);
                                  if (file && validateVerificationFile(file, 'selfie', maxUploadBytes, maxUploadLabel)) {
                                    e.target.value = '';
                                  }
                                }}
                              />
                              {verificationForm.data.selfie && (
                                <small className="direct-admin-submeta">Selected: {verificationForm.data.selfie.name} ({formatFileSize(verificationForm.data.selfie.size)})</small>
                              )}
                              {verificationForm.errors.selfie && <small className="admin-field-error" role="alert">{verificationForm.errors.selfie}</small>}
                            </label>
                          </>
                        )}
                        {(clientVerifyError || firstVerificationError(verificationForm.errors)) && (
                          <div className="admin-flash is-error admin-field--wide" role="alert">
                            {clientVerifyError || firstVerificationError(verificationForm.errors)}
                          </div>
                        )}
                        <div className="admin-form-actions admin-field--wide">
                          <button type="submit" className="admin-button admin-button--primary" disabled={verificationForm.processing}>
                            {verificationForm.processing
                              ? 'Submitting…'
                              : verifyMethod === 'student_email'
                                ? 'Send verification link'
                                : 'Submit for admin verification'}
                          </button>
                        </div>
                      </form>
                    </>
                  )}
                </div>
              )}
            </section>

            <section className="account-panel" id="direct-orders">
              <div className="account-panel-heading">
                <span className="account-panel-icon"><Icon name="shopping-bag" size={18} /></span>
                <div>
                  <h2>Direct orders &amp; commission ledger</h2>
                  <p>
                    Buyer VAT collected: <b>{formatNaira(payoutSummary.summary.buyerVatCollected)}</b> · Seller commission share ({formatPercent(splitHalf)}%):{' '}
                    <b>{formatNaira(payoutSummary.summary.sellerCommissionShare)}</b> · Paystack fees: <b>{formatNaira(payoutSummary.summary.paystackFees)}</b>
                  </p>
                </div>
              </div>

              <div className="admin-filter-tabs" style={{ marginBottom: 14 }}>
                {['all', 'pending', 'confirmed', 'ready', 'completed', 'cancelled'].map((os) => (
                  <button key={os} type="button" className={orderStatusFilter === os ? 'is-active' : ''} onClick={() => applyFilters({ order_status: os })}>
                    {os}
                  </button>
                ))}
              </div>

              {orders.data.length > 0 ? (
                <>
                  <div className="admin-table-wrap">
                    <table className="admin-table">
                      <caption className="sr-only">Direct item orders</caption>
                      <thead>
                        <tr>
                          <th scope="col">Order</th>
                          <th scope="col">Buyer</th>
                          <th scope="col">Items</th>
                          <th scope="col">Payment</th>
                          <th scope="col">Item total</th>
                          <th scope="col">Fulfillment</th>
                        </tr>
                      </thead>
                      <tbody>
                        {orders.data.map((order) => (
                          <tr key={order.id}>
                            <td>
                              <strong>#{order.orderNumber}</strong>
                            </td>
                            <td>
                              <div>{order.buyerName}</div>
                              <small>{order.buyerPhone}</small>
                            </td>
                            <td>
                              {order.items.map((item, idx) => (
                                <div key={idx}>
                                  {item.quantity} × {item.name}{item.variantName ? ` (${item.variantName})` : ''}
                                </div>
                              ))}
                            </td>
                            <td>
                              <span className={`admin-tag ${order.paymentStatus === 'paid' ? 'admin-tag--live' : 'admin-tag--draft'}`}>
                                {order.paymentStatus.replaceAll('_', ' ')}
                              </span>
                              {order.amountPaid > order.total && (
                                <div><small>Paid {formatNaira(order.amountPaid)}</small></div>
                              )}
                            </td>
                            <td><strong>{formatNaira(order.total)}</strong></td>
                            <td>
                              {['paid', 'contact_pending'].includes(order.paymentStatus) ? (
                                <div className="pickup-code-inline pickup-code-inline--table">
                                  {order.pickupVerifiedAt && (
                                    <span className="pickup-verified-pill"><Icon name="shield-check" size={12} /> Verified</span>
                                  )}
                                  {order.fulfillmentType === 'campus_pickup' && order.hasPickupCode && order.status !== 'completed' && (
                                    <input
                                      type="text"
                                      inputMode="numeric"
                                      maxLength={6}
                                      className="pickup-code-input"
                                      value={pickupCodes[order.id] ?? ''}
                                      onChange={(e) => setPickupCodes((prev) => ({ ...prev, [order.id]: e.target.value.replace(/\D/g, '').slice(0, 6) }))}
                                      placeholder="6-digit code"
                                      aria-label={`Optional pickup code for order ${order.orderNumber}`}
                                    />
                                  )}
                                  <select
                                    aria-label={`Update status for order ${order.orderNumber}`}
                                    value={ORDER_STATUSES.some((s) => s.value === order.status) ? order.status : 'preparing'}
                                    onChange={(e) => {
                                      const nextStatus = e.target.value;
                                      const code = (pickupCodes[order.id] ?? '').trim();
                                      setPickupErrorOrderId(order.id);
                                      router.patch(
                                        `/sell/orders/${order.id}/status`,
                                        { status: nextStatus, pickup_code: nextStatus === 'completed' && code !== '' ? code : undefined },
                                        {
                                          preserveScroll: true,
                                          onSuccess: () => {
                                            setPickupErrorOrderId(null);
                                            if (nextStatus === 'completed') setPickupCodes((prev) => ({ ...prev, [order.id]: '' }));
                                          },
                                        },
                                      );
                                    }}
                                  >
                                    {ORDER_STATUSES.map((opt) => <option key={opt.value} value={opt.value}>{opt.label}</option>)}
                                  </select>
                                  {pickupErrorOrderId === order.id && pageErrors?.pickup_code && (
                                    <small className="admin-field-error">{Array.isArray(pageErrors.pickup_code) ? pageErrors.pickup_code[0] : pageErrors.pickup_code}</small>
                                  )}
                                </div>
                              ) : (
                                <span>{order.status.replaceAll('_', ' ')}</span>
                              )}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                  <PaginationControls pagination={orders} label="orders" />
                </>
              ) : (
                <p className="shopfront-muted-note">{orderStatusFilter !== 'all' || search ? 'No orders match the current filter.' : 'No direct orders placed yet.'}</p>
              )}
            </section>

            {bookings.length > 0 && (
              <section className="admin-panel">
                <div className="admin-section-heading">
                  <div>
                    <span className="admin-eyebrow">BOOKABLE SERVICES</span>
                    <h2>Service bookings ({bookings.length})</h2>
                  </div>
                </div>
                <div className="admin-table-wrap">
                  <table className="admin-table">
                    <caption className="sr-only">Direct service bookings</caption>
                    <thead>
                      <tr>
                        <th scope="col">Service</th>
                        <th scope="col">Buyer</th>
                        <th scope="col">Requested slot</th>
                        <th scope="col">Location / Notes</th>
                        <th scope="col" className="is-right">Status</th>
                      </tr>
                    </thead>
                    <tbody>
                      {bookings.map((booking) => (
                        <tr key={booking.id}>
                          <td>
                            <strong>{booking.productName}</strong>
                            {booking.durationMinutes && <small>{booking.durationMinutes} mins</small>}
                          </td>
                          <td>
                            <strong>{booking.buyerName}</strong>
                            <small>{booking.buyerPhone}</small>
                          </td>
                          <td>
                            <strong>{booking.scheduledDate || 'TBD'}</strong>
                            <small>{booking.timeSlot}</small>
                          </td>
                          <td>
                            <span>{booking.locationNote || '-'}</span>
                            {booking.customRequirements && <small>{booking.customRequirements}</small>}
                          </td>
                          <td className="is-right">
                            <select
                              className="admin-table-select"
                              aria-label={`Update booking status for ${booking.buyerName}`}
                              value={booking.status}
                              onChange={(e) => router.patch(`/sell/bookings/${booking.id}/status`, { status: e.target.value }, { preserveScroll: true })}
                            >
                              <option value="requested">Requested</option>
                              <option value="confirmed">Confirmed</option>
                              <option value="completed">Completed</option>
                              <option value="cancelled">Cancelled</option>
                            </select>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </section>
            )}
          </div>
        </div>
      </section>

      <AccessibleDialog
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        ariaLabel={editing ? 'Edit item' : 'Add item'}
      >
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">DIRECT ITEM LISTING</span>
            <h2>{editing ? 'Edit item' : 'Add an item'}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setModalOpen(false)} aria-label="Close">×</button>
        </div>

        <form onSubmit={submitProduct} className="admin-form-grid">
          <label className="admin-field admin-field--wide">
            Item name
            <input
              value={productForm.data.name}
              onChange={(e) => productForm.setData('name', e.target.value)}
              required
              maxLength={160}
              placeholder="e.g. TI-84 Graphing Calculator"
              aria-invalid={Boolean(productForm.errors.name) || undefined}
            />
            {productForm.errors.name && <small className="admin-field-error" role="alert">{productForm.errors.name}</small>}
          </label>

          <label className="admin-field">
            Category
            <select value={productForm.data.category} onChange={(e) => productForm.setData('category', e.target.value)} required>
              {categories.map((cat) => <option key={cat} value={cat}>{cat}</option>)}
            </select>
            {productForm.errors.category && <small className="admin-field-error">{productForm.errors.category}</small>}
          </label>

          <label className="admin-field">
            Price (₦)
            <input
              type="number"
              inputMode="decimal"
              min="0.01"
              step="0.01"
              value={productForm.data.price}
              onChange={(e) => productForm.setData('price', e.target.value)}
              required
              placeholder="0.00"
              aria-invalid={Boolean(productForm.errors.price) || undefined}
            />
            {productForm.errors.price && <small className="admin-field-error" role="alert">{productForm.errors.price}</small>}
          </label>

          <label className="admin-field">
            Quantity in stock
            <input
              type="number"
              inputMode="numeric"
              min="0"
              step="1"
              value={productForm.data.stock}
              onChange={(e) => productForm.setData('stock', e.target.value)}
              required
              aria-invalid={Boolean(productForm.errors.stock) || undefined}
            />
            {productForm.errors.stock && <small className="admin-field-error" role="alert">{productForm.errors.stock}</small>}
          </label>

          <label className="admin-field">
            Low-stock alert threshold
            <input
              type="number"
              inputMode="numeric"
              min="0"
              step="1"
              value={productForm.data.low_stock_threshold}
              onChange={(e) => productForm.setData('low_stock_threshold', e.target.value)}
            />
          </label>

          <label className="admin-field admin-field--wide">
            Description
            <textarea
              rows={3}
              maxLength={1000}
              value={productForm.data.description}
              onChange={(e) => productForm.setData('description', e.target.value)}
              placeholder="Condition, pickup notes, or what is included"
            />
            {productForm.errors.description && <small className="admin-field-error">{productForm.errors.description}</small>}
          </label>

          <div className="admin-field admin-field--wide">
            <div className="admin-field-subhead">
              <span>Item specifications (optional)</span>
              <button
                type="button"
                className="admin-text-link"
                onClick={() => productForm.setData('specifications', [...productForm.data.specifications, { label: '', value: '' }])}
              >
                + Add specification
              </button>
            </div>
            {productForm.data.specifications.map((spec, idx) => (
              <div key={idx} className="admin-spec-row">
                <input
                  aria-label={`Specification ${idx + 1} label`}
                  placeholder="Spec (e.g. Condition, Brand)"
                  maxLength={60}
                  value={spec.label}
                  onChange={(e) => {
                    const next = [...productForm.data.specifications];
                    next[idx] = { ...spec, label: e.target.value };
                    productForm.setData('specifications', next);
                  }}
                />
                <input
                  aria-label={`Specification ${idx + 1} value`}
                  placeholder="Detail (e.g. Gently used)"
                  maxLength={180}
                  value={spec.value}
                  onChange={(e) => {
                    const next = [...productForm.data.specifications];
                    next[idx] = { ...spec, value: e.target.value };
                    productForm.setData('specifications', next);
                  }}
                />
                <button
                  type="button"
                  className="admin-icon-button"
                  aria-label={`Remove specification ${idx + 1}`}
                  onClick={() => productForm.setData('specifications', productForm.data.specifications.filter((_, i) => i !== idx))}
                >
                  ×
                </button>
              </div>
            ))}
          </div>

          <label className="admin-field admin-field--wide">
            Useful product info (optional)
            <textarea
              rows={2}
              maxLength={2000}
              value={productForm.data.useful_info}
              onChange={(e) => productForm.setData('useful_info', e.target.value)}
              placeholder="Pickup timing, care tips, warranty, or extra buyer details"
            />
          </label>

          <div className="admin-field admin-field--wide">
            <div className="admin-field-subhead">
              <span>Variants (optional - sizes / colours)</span>
              <button
                type="button"
                className="admin-text-link"
                onClick={() => productForm.setData('variants', [...productForm.data.variants, { name: '', size: '', color: '', price: '', stock: '5', low_stock_threshold: '3' }])}
              >
                + Add variant
              </button>
            </div>
            {productForm.data.variants.map((variant, idx) => (
              <div key={idx} className="admin-variant-row">
                <input
                  aria-label={`Variant ${idx + 1} option name`}
                  placeholder="Option name"
                  value={variant.name}
                  onChange={(e) => {
                    const next = [...productForm.data.variants];
                    next[idx] = { ...variant, name: e.target.value };
                    productForm.setData('variants', next);
                  }}
                  required
                />
                <input
                  aria-label={`Variant ${idx + 1} size`}
                  placeholder="Size"
                  value={variant.size}
                  onChange={(e) => {
                    const next = [...productForm.data.variants];
                    next[idx] = { ...variant, size: e.target.value };
                    productForm.setData('variants', next);
                  }}
                />
                <input
                  aria-label={`Variant ${idx + 1} color`}
                  placeholder="Color"
                  value={variant.color}
                  onChange={(e) => {
                    const next = [...productForm.data.variants];
                    next[idx] = { ...variant, color: e.target.value };
                    productForm.setData('variants', next);
                  }}
                />
                <input
                  aria-label={`Variant ${idx + 1} price`}
                  type="number"
                  inputMode="decimal"
                  min="0.01"
                  step="0.01"
                  placeholder="Price"
                  value={variant.price}
                  onChange={(e) => {
                    const next = [...productForm.data.variants];
                    next[idx] = { ...variant, price: e.target.value };
                    productForm.setData('variants', next);
                  }}
                />
                <input
                  aria-label={`Variant ${idx + 1} stock`}
                  type="number"
                  inputMode="numeric"
                  min="0"
                  placeholder="Stock"
                  value={variant.stock}
                  onChange={(e) => {
                    const next = [...productForm.data.variants];
                    next[idx] = { ...variant, stock: e.target.value };
                    productForm.setData('variants', next);
                  }}
                  required
                />
                <button
                  type="button"
                  className="admin-icon-button"
                  aria-label={`Remove variant ${idx + 1}`}
                  onClick={() => productForm.setData('variants', productForm.data.variants.filter((_, i) => i !== idx))}
                >
                  ×
                </button>
              </div>
            ))}
          </div>

          <label className="admin-field admin-field--wide">
            Primary image (JPG, PNG, or WebP - auto-resized)
            <span className="admin-file-upload">
              <Icon name="plus" size={17} />
              <span>{preparingImages ? 'Preparing photo…' : productForm.data.image ? `${productForm.data.image.name} (${formatUploadSize(productForm.data.image.size)})` : 'Choose cover image (optional)'}</span>
              <input type="file" accept={PRODUCT_IMAGE_ACCEPT} onChange={(e) => void handlePrimaryImage(e.target.files?.[0] ?? null, e.target)} />
            </span>
            {(clientPrimaryError || firstProductImageError(productForm.errors, 'image')) && (
              <small className="admin-field-error" role="alert">{clientPrimaryError || firstProductImageError(productForm.errors, 'image')}</small>
            )}
          </label>

          <label className="admin-field admin-field--wide">
            Additional gallery images (up to 6 - auto-resized)
            <span className="admin-file-upload">
              <Icon name="image" size={17} />
              <span>{preparingImages ? 'Preparing photos…' : productForm.data.images.length > 0 ? `${productForm.data.images.length} gallery photo(s) queued` : 'Select multiple photos (optional)'}</span>
              <input type="file" multiple accept={PRODUCT_IMAGE_ACCEPT} onChange={(e) => void handleGalleryImages(Array.from(e.target.files ?? []), e.target)} />
            </span>
            {(clientGalleryError || firstProductImageError(productForm.errors, 'images')) && (
              <small className="admin-field-error" role="alert">{clientGalleryError || firstProductImageError(productForm.errors, 'images')}</small>
            )}
          </label>

          {editing?.images && editing.images.length > 0 && (
            <div className="admin-field admin-field--wide">
              <span>Current gallery ({editing.images.length})</span>
              <div className="admin-gallery-grid">
                {editing.images.map((img, imgIdx) => {
                  const markedRemoved = productForm.data.remove_image_ids.includes(img.id);
                  const isPrimary = productForm.data.primary_image_id === img.id;
                  const photoNumber = imgIdx + 1;
                  return (
                    <div key={img.id} className={`admin-gallery-card${markedRemoved ? ' is-removed' : ''}`}>
                      <img src={img.url} alt={`Item photo ${photoNumber}${isPrimary ? ' (primary)' : ''}`} />
                      <div className="admin-gallery-actions">
                        <button type="button" aria-label={isPrimary ? `Photo ${photoNumber} is primary` : `Make photo ${photoNumber} primary`} aria-pressed={isPrimary} onClick={() => productForm.setData('primary_image_id', img.id)}>
                          {isPrimary ? 'Primary' : 'Make primary'}
                        </button>
                        <button
                          type="button"
                          aria-label={markedRemoved ? `Undo removing photo ${photoNumber}` : `Remove photo ${photoNumber}`}
                          onClick={() => productForm.setData('remove_image_ids', markedRemoved
                            ? productForm.data.remove_image_ids.filter((id) => id !== img.id)
                            : [...productForm.data.remove_image_ids, img.id])}
                        >
                          {markedRemoved ? 'Undo' : 'Remove'}
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          )}

          <label className="admin-checkbox-field admin-field--wide">
            <input
              type="checkbox"
              checked={productForm.data.is_service}
              onChange={(e) => productForm.setData('is_service', e.target.checked)}
            />
            <span>
              <strong>Bookable campus service</strong>
              <small>Allows buyers to request a date and time slot (e.g. tutoring, hair, laundry, repairs).</small>
            </span>
          </label>

          {productForm.data.is_service && (
            <label className="admin-field">
              Service duration (minutes)
              <input
                type="number"
                min="5"
                max="1440"
                value={productForm.data.service_duration_minutes}
                onChange={(e) => productForm.setData('service_duration_minutes', e.target.value)}
              />
              {productForm.errors.service_duration_minutes && <small className="admin-field-error">{productForm.errors.service_duration_minutes}</small>}
            </label>
          )}

          {(canUsePreorder ?? isPlusTier) ? (
            <>
              <label className="admin-checkbox-field admin-field--wide">
                <input
                  type="checkbox"
                  checked={productForm.data.is_preorder}
                  onChange={(e) => productForm.setData('is_preorder', e.target.checked)}
                />
                <span>
                  <strong>Pre-order listing</strong>
                  <small>Let buyers pre-order before stock arrives and show an expected release date.</small>
                </span>
              </label>
              {productForm.data.is_preorder && (
                <label className="admin-field admin-field--wide">
                  Expected release / fulfillment date
                  <input
                    type="date"
                    value={productForm.data.preorder_date}
                    onChange={(e) => productForm.setData('preorder_date', e.target.value)}
                  />
                  {productForm.errors.preorder_date && <small className="admin-field-error">{productForm.errors.preorder_date}</small>}
                </label>
              )}
            </>
          ) : (
            <div className="seller-listing-notice admin-field--wide">
              <span>
                <strong>Pre-order listings (Direct Plus feature)</strong>
                <small>Upgrade to Direct Plus to accept pre-orders with release dates.</small>
              </span>
              <Link className="admin-button admin-button--outline" href="/seller-plan?mode=direct&from=sell">Upgrade</Link>
            </div>
          )}

          <label className="admin-checkbox-field admin-field--wide">
            <input
              type="checkbox"
              checked={productForm.data.is_active}
              onChange={(e) => productForm.setData('is_active', e.target.checked)}
            />
            <span>
              <strong>List this item as live immediately</strong>
              <small>You can pause it later without losing your slot.</small>
            </span>
          </label>

          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setModalOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={productForm.processing || preparingImages}>
              {preparingImages ? 'Preparing photos…' : productForm.processing ? 'Saving…' : editing ? 'Save changes' : 'Publish item'}
            </button>
          </div>
        </form>
      </AccessibleDialog>

      <AccessibleDialog
        open={qrProduct !== null}
        onClose={() => setQrProduct(null)}
        ariaLabel={qrProduct ? `QR code for ${qrProduct.name}` : 'Listing QR code'}
      >
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">LISTING QR CODE</span>
            <h2>{qrProduct?.name}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setQrProduct(null)} aria-label="Close">×</button>
        </div>
        {qrProduct && (
          (canUseQrCodes ?? directPlan?.tier === 'plus') ? (
            <>
              <ShareQrCard
                eyebrow={qrProduct.category}
                title={qrProduct.name}
                meta={`${formatNaira(qrProduct.price)} · ${qrProduct.stock} left`}
                description="Download this listing's QR poster or copy its direct link to share on WhatsApp status or campus fliers."
                url={productHref('', qrProduct.slug, true)}
                fileSlug={`item-${qrProduct.slug}`}
              />
              <div className="share-qr-dialog-footer">
                <Link className="text-link" href="/sell/qr-codes">
                  Open all QR codes <Icon name="arrow-right" size={14} />
                </Link>
              </div>
            </>
          ) : (
            <div className="admin-empty-state">
              <span><Icon name="lock" size={22} /></span>
              <h3>QR code posters are a Direct Plus feature</h3>
              <p>Upgrade to Direct Plus to generate downloadable QR code posters for every listing and unlock unlimited items, lower commission, and verification.</p>
              <Link className="admin-button admin-button--primary" href="/seller-plan?mode=direct&from=sell">
                <Icon name="sparkles" size={16} />Upgrade to Direct Plus
              </Link>
            </div>
          )
        )}
      </AccessibleDialog>
    </SiteLayout>
  );
}

