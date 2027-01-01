import { Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AccessibleDialog from '../../Components/AccessibleDialog';
import DirectAdminLayout, { type DirectWorkspaceMeta } from '../../Components/DirectAdminLayout';
import Icon from '../../Components/Icon';
import PaginationControls from '../../Components/PaginationControls';
import ShareQrCard from '../../Components/ShareQrCard';
import { formatDate, formatNaira, productHref } from '../../lib/format';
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

interface DirectProduct {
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

interface DirectBooking {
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

interface PayoutBreakdown {
  grossTotal: number;
  buyerVat: number;
  sellerCommission: number;
  paymentFee: number;
  commissionRate: number;
  sellerCommissionRate?: number;
  sellerCommissionWaived?: boolean;
  estimatedNetPayout: number;
}

interface DirectOrder {
  id: number;
  orderNumber: string;
  buyerName: string;
  buyerPhone: string;
  status: string;
  paymentStatus: string;
  paymentMethod: string;
  total: number;
  amountPaid: number;
  payoutBreakdown?: PayoutBreakdown | null;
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
    estimatedPayout?: number;
    status: string;
    paidAt: string | null;
  }[];
}

interface VerificationInfo {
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

interface SellerSettings {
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
}

interface Props {
  section: 'home' | 'products' | 'qr-codes' | 'orders' | 'payouts' | 'verification' | 'settings';
  directWorkspace: DirectWorkspaceMeta;
  stats?: {
    products: number;
    activeProducts: number;
    orders: number;
    pendingOrders: number;
    paidOrders: number;
    onlineSales: number;
    estimatedNetPayout: number;
  };
  setup?: {
    hasProducts: boolean;
    isVerified: boolean;
    hasContactOrPayout: boolean;
  };
  recentOrders?: {
    id: number;
    orderNumber: string;
    buyerName: string;
    status: string;
    paymentStatus: string;
    paymentMethod: string;
    total: number;
    itemsCount: number;
    createdAt: string | null;
  }[];
  lowStockProducts?: {
    id: number;
    name: string;
    slug: string;
    stock: number;
    lowStockThreshold: number;
    price: number;
  }[];
  products?: PaginatedData<DirectProduct>;
  productStats?: { total: number; active: number; outOfStock: number };
  canUsePreorder?: boolean;
  orders?: PaginatedData<DirectOrder>;
  bookings?: DirectBooking[];
  orderStats?: { total: number; pending: number; completed: number };
  search?: string;
  productStatusFilter?: string;
  orderStatusFilter?: string;
  categories?: string[];
  campusZones?: string[];
  payoutSummary?: PayoutSummary;
  verification?: VerificationInfo;
  paystackConfigured?: boolean;
  paystackBanks?: { name: string; code: string }[];
  sellerSettings?: SellerSettings;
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

const SECTION_TITLES: Record<Props['section'], string> = {
  home: 'Home',
  products: 'Listings',
  'qr-codes': 'QR codes',
  orders: 'Orders',
  payouts: 'Payouts',
  verification: 'Verification',
  settings: 'Settings',
};

function shortDate(date: string | null) {
  return formatDate(date);
}

export default function Workspace({
  section,
  directWorkspace,
  stats,
  setup,
  recentOrders = [],
  lowStockProducts = [],
  products,
  productStats,
  canUsePreorder = true,
  orders,
  bookings = [],
  orderStats,
  search = '',
  productStatusFilter = 'all',
  orderStatusFilter = 'all',
  categories = [],
  campusZones = [],
  payoutSummary,
  verification,
  paystackConfigured = false,
  paystackBanks = [],
  sellerSettings,
}: Props) {
  const { errors: pageErrors } = usePage<SharedProps>().props;
  const [query, setQuery] = useState(search);
  const [pickupCodes, setPickupCodes] = useState<Record<number, string>>({});
  const [pickupErrorOrderId, setPickupErrorOrderId] = useState<number | null>(null);
  const defaultCategory = categories[0] ?? 'Apparel';
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<DirectProduct | null>(null);
  const [qrProduct, setQrProduct] = useState<DirectProduct | null>(null);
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
    phone: sellerSettings?.phone ?? '',
    whatsapp_number: sellerSettings?.whatsappNumber ?? '',
    accepts_whatsapp_orders: sellerSettings?.acceptsWhatsappOrders ?? true,
    telegram_handle: sellerSettings?.telegramHandle ?? '',
    instagram_handle: sellerSettings?.instagramHandle ?? '',
    snapchat_handle: sellerSettings?.snapchatHandle ?? '',
    tiktok_handle: sellerSettings?.tiktokHandle ?? '',
    accepts_online_payment: sellerSettings?.acceptsOnlinePayment ?? true,
    campus_zone: sellerSettings?.campusZone ?? '',
    offers_pickup: sellerSettings?.offersPickup ?? true,
    pickup_location: sellerSettings?.pickupLocation ?? '',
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

  function openCreate() {
    setEditing(null);
    setClientPrimaryError(null);
    setClientGalleryError(null);
    productForm.clearErrors();
    productForm.setData(emptyProductForm(defaultCategory));
    setModalOpen(true);
  }

  function openEdit(product: DirectProduct) {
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
      preserveScroll: true,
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

  const headerActions = section === 'products' ? (
    <div className="platform-inline-actions">
      <Link className="admin-button admin-button--outline" href="/direct-admin/qr-codes">
        <Icon name="qr-code" size={16} />QR codes
      </Link>
      <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>
        <Icon name="plus" size={16} />Add listing
      </button>
    </div>
  ) : section === 'qr-codes' ? (
    <Link className="admin-button admin-button--outline" href="/direct-admin/products">
      <Icon name="box" size={16} />Manage listings
    </Link>
  ) : section === 'home' ? (
    <Link className="admin-button admin-button--primary" href="/direct-admin/products">
      <Icon name="plus" size={16} />Manage listings
    </Link>
  ) : undefined;

  const checklist = setup ? [
    {
      complete: setup.hasProducts,
      number: '01',
      title: 'Add your first listing',
      copy: 'List something buyers can order directly on campus.',
      href: '/direct-admin/products',
      action: 'Add listing',
      icon: 'box' as const,
    },
    {
      complete: setup.isVerified,
      number: '02',
      title: 'Verify your seller badge',
      copy: 'Confirm your CU student status to build buyer trust.',
      href: '/direct-admin/verification',
      action: 'Verify identity',
      icon: 'shield-check' as const,
    },
    {
      complete: setup.hasContactOrPayout,
      number: '03',
      title: 'Set up how orders work',
      copy: 'Choose your buyer contact, pickup spot, and payout account.',
      href: '/direct-admin/settings',
      action: 'Review settings',
      icon: 'settings' as const,
    },
  ] : [];

  return (
    <DirectAdminLayout title={SECTION_TITLES[section]} active={section} workspace={directWorkspace} actions={headerActions}>
      {section === 'home' && stats && (
        <>
          <section className="admin-welcome-card">
            <div>
              <span className="admin-welcome-kicker">YOUR CAMPUS BUSINESS, AT A GLANCE</span>
              <h2>Welcome back, {directWorkspace.sellerName}</h2>
              <p>Manage your listings, keep orders moving and grow your campus sales.</p>
              <div className="admin-welcome-actions">
                <Link className="admin-button admin-button--light" href="/direct-admin/products"><Icon name="plus" size={17} />Add listing</Link>
                <Link className="admin-button admin-button--glass" href="/direct-admin/verification">
                  {directWorkspace.verified ? 'Verified' : 'Get verified'} <Icon name="arrow-up-right" size={16} />
                </Link>
              </div>
            </div>
            <div className="admin-welcome-mark"><img src="/images/campus-store-logo.png" alt="" /></div>
            <span className="admin-welcome-orbit admin-welcome-orbit--one" /><span className="admin-welcome-orbit admin-welcome-orbit--two" />
          </section>

          <section className="admin-stat-grid" aria-label="Dashboard overview">
            <article className="admin-stat-card">
              <span className="admin-stat-icon admin-tone-green"><Icon name="bag" size={18} /></span>
              <span className="admin-stat-label">Orders</span>
              <strong>{stats.orders}</strong>
              <small>{stats.pendingOrders} need attention</small>
            </article>
            <article className="admin-stat-card">
              <span className="admin-stat-icon admin-tone-violet"><Icon name="box" size={18} /></span>
              <span className="admin-stat-label">Listings</span>
              <strong>{stats.products}</strong>
              <small>{stats.activeProducts} active listings</small>
            </article>
            <article className="admin-stat-card">
              <span className="admin-stat-icon admin-tone-amber"><Icon name="chart" size={18} /></span>
              <span className="admin-stat-label">Online sales</span>
              <strong>{formatNaira(stats.onlineSales)}</strong>
              <small>{stats.paidOrders} paid online orders</small>
            </article>
          </section>

          {checklist.some((item) => !item.complete) && (
            <section className="admin-panel admin-setup-panel">
              <div className="admin-section-heading">
                <div><span className="admin-eyebrow">GET STARTED</span><h2>Set up your workspace</h2><p>Complete a few essentials to give buyers a better experience.</p></div>
                <span className="admin-progress-count">{checklist.filter((item) => item.complete).length} / 3 done</span>
              </div>
              <div className="admin-setup-grid">
                {checklist.map((item) => (
                  <article className={`admin-setup-card${item.complete ? ' is-complete' : ''}`} key={item.number}>
                    <div className="admin-setup-card-top">
                      <span className="admin-step-number">{item.number}</span>
                      <span className="admin-setup-icon"><Icon name={item.icon} size={19} /></span>
                      {item.complete && <span className="admin-complete-mark"><Icon name="check" size={14} /></span>}
                    </div>
                    <h3>{item.title}</h3>
                    <p>{item.copy}</p>
                    <Link href={item.href} className="admin-text-link">{item.complete ? 'Review' : item.action}<Icon name="arrow-right" size={15} /></Link>
                  </article>
                ))}
              </div>
            </section>
          )}

          {lowStockProducts.length > 0 && (
            <section className="admin-panel">
              <div className="admin-section-heading">
                <div><span className="admin-eyebrow">INVENTORY</span><h2>Low stock</h2><p>Items at or below their alert threshold.</p></div>
                <Link className="admin-button admin-button--outline" href="/direct-admin/products">Restock <Icon name="arrow-right" size={15} /></Link>
              </div>
              <div className="admin-low-stock-list">
                {lowStockProducts.map((item) => (
                  <div className="direct-admin-low-stock-row" key={item.id}>
                    <div><strong>{item.name}</strong><small>{formatNaira(item.price)}</small></div>
                    <span className="admin-tag admin-tag--pending">{item.stock} left</span>
                  </div>
                ))}
              </div>
            </section>
          )}

          <section className="admin-panel">
            <div className="admin-section-heading">
              <div><span className="admin-eyebrow">LATEST ACTIVITY</span><h2>Recent orders</h2><p>Your latest buyer orders.</p></div>
              <Link className="admin-button admin-button--outline" href="/direct-admin/orders">View all orders <Icon name="arrow-right" size={15} /></Link>
            </div>
            {recentOrders.length ? (
              <div className="admin-table-wrap">
                <table className="admin-table">
                  <caption className="sr-only">Recent direct orders</caption>
                  <thead><tr><th scope="col">Order</th><th scope="col">Buyer</th><th scope="col">Date</th><th scope="col">Payment</th><th scope="col">Status</th><th scope="col" className="is-right">Total</th></tr></thead>
                  <tbody>
                    {recentOrders.map((order) => (
                      <tr key={order.id}>
                        <td><strong>#{order.orderNumber}</strong><small>{order.itemsCount} items</small></td>
                        <td>{order.buyerName}</td>
                        <td>{shortDate(order.createdAt)}</td>
                        <td><span className={`admin-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span></td>
                        <td><span className={`admin-tag admin-tag--${order.status}`}>{order.status.replaceAll('_', ' ')}</span></td>
                        <td className="is-right"><strong>{formatNaira(order.total)}</strong></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            ) : (
              <div className="admin-empty-state">
                <span><Icon name="bag" size={22} /></span>
                <h3>No orders yet</h3>
                <p>When buyers place orders, you’ll see them here.</p>
                <Link href="/direct-admin/products" className="admin-text-link">Add your first listing <Icon name="arrow-right" size={15} /></Link>
              </div>
            )}
          </section>
        </>
      )}

      {section === 'products' && products && (
        <>
          {productStats && (
            <section className="admin-stat-grid admin-stat-grid--compact">
              <article className="admin-stat-card"><span className="admin-stat-label">All listings</span><strong>{productStats.total}</strong><small>In your catalog</small></article>
              <article className="admin-stat-card"><span className="admin-stat-label">Active</span><strong>{productStats.active}</strong><small>Visible to buyers</small></article>
              <article className="admin-stat-card"><span className="admin-stat-label">Out of stock</span><strong>{productStats.outOfStock}</strong><small>Restock to sell again</small></article>
            </section>
          )}
          <div className="admin-payout-timing-notice" role="note">
            <span className="admin-payout-timing-icon" aria-hidden="true"><Icon name="wallet" size={18} /></span>
            <div>
              <strong>Paystack payout timing (T+1 business day)</strong>
              <p>Online payments are split automatically to your bank account via Paystack, but funds are not instant - Paystack settles payouts on a <b>T+1 business day</b> schedule (excluding weekends and public holidays).</p>
            </div>
          </div>
          <section className="admin-panel">
            <div className="admin-list-toolbar">
              <div className="admin-filter-tabs">
                {['all', 'active', 'inactive'].map((ps) => (
                  <button
                    key={ps}
                    type="button"
                    className={productStatusFilter === ps ? 'is-active' : ''}
                    onClick={() => router.get('/direct-admin/products', { q: query || undefined, product_status: ps }, { preserveState: true, preserveScroll: true, replace: true })}
                  >
                    {ps === 'inactive' ? 'Paused' : ps}
                  </button>
                ))}
              </div>
              <form
                className="admin-search-field"
                onSubmit={(e) => {
                  e.preventDefault();
                  router.get('/direct-admin/products', { q: query || undefined, product_status: productStatusFilter }, { preserveState: true, preserveScroll: true, replace: true });
                }}
              >
                <Icon name="search" size={16} />
                <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search listings" />
              </form>
            </div>

            {products.data.length > 0 ? (
              <>
                <div className="admin-table-wrap">
                  <table className="admin-table admin-product-table">
                    <caption className="sr-only">Direct listings</caption>
                    <thead>
                      <tr>
                        <th scope="col">Item</th>
                        <th scope="col">Category</th>
                        <th scope="col">Price</th>
                        <th scope="col">Stock</th>
                        <th scope="col">Status</th>
                        <th scope="col" className="is-right">Actions</th>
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
                                <small>
                                  <a className="text-link" href={`/items/${encodeURIComponent(product.slug)}`} target="_blank" rel="noreferrer">View live ↗</a>
                                  {(product.variants?.length ?? 0) > 0 && ` · ${product.variants?.length} variants`}
                                </small>
                              </span>
                            </div>
                          </td>
                          <td>
                            {product.category}
                            {product.isService && <small className="direct-admin-submeta">Bookable service{product.serviceDurationMinutes ? ` · ${product.serviceDurationMinutes}m` : ''}</small>}
                            {product.isPreorder && <small className="direct-admin-submeta">Pre-order{product.preorderDate ? ` · ${product.preorderDate}` : ''}</small>}
                          </td>
                          <td><strong>{formatNaira(product.price)}</strong></td>
                          <td>{product.stock}</td>
                          <td><span className={`admin-tag ${product.active ? 'admin-tag--live' : 'admin-tag--pending'}`}>{product.active ? 'Active' : 'Paused'}</span></td>
                          <td className="is-right">
                            <div className="platform-inline-actions direct-admin-actions-end">
                              <button type="button" className="admin-button admin-button--outline" onClick={() => setQrProduct(product)}>
                                <Icon name="qr-code" size={14} />QR
                              </button>
                              <button type="button" className="admin-button admin-button--outline" onClick={() => openEdit(product)}>Edit</button>
                              <button type="button" className="admin-button admin-button--outline" onClick={() => router.patch(`/sell/products/${product.id}/active`, {}, { preserveScroll: true })}>
                                {product.active ? 'Pause' : 'Resume'}
                              </button>
                              <button
                                type="button"
                                className="admin-button admin-button--outline admin-button--danger"
                                onClick={() => { if (window.confirm(`Delete "${product.name}"? Listings with order or booking history will be paused/archived instead of permanently deleted.`)) router.delete(`/sell/products/${product.id}`, { preserveScroll: true }); }}
                              >
                                Delete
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
                <h3>No listings yet</h3>
                <p>Add an item to start selling across Campus Store.</p>
                <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>
                  <Icon name="plus" size={16} />Add listing
                </button>
              </div>
            )}
          </section>
        </>
      )}

      {section === 'qr-codes' && products && (
        <section className="admin-panel">
          <div className="admin-section-heading">
            <div>
              <span className="admin-eyebrow">LISTING QR CODES</span>
              <h2>Individual listing codes ({productStats?.total ?? products.total})</h2>
              <p>Each listing gets its own downloadable QR poster linking straight to its checkout page.</p>
            </div>
            {productStats && <span className="admin-progress-count">{productStats.active} active</span>}
          </div>

          <div className="admin-list-toolbar" style={{ marginTop: 14 }}>
            <div className="admin-filter-tabs">
              {['all', 'active', 'inactive'].map((ps) => (
                <button
                  key={ps}
                  type="button"
                  className={productStatusFilter === ps ? 'is-active' : ''}
                  onClick={() => router.get('/direct-admin/qr-codes', { q: query || undefined, product_status: ps }, { preserveState: true, preserveScroll: true, replace: true })}
                >
                  {ps === 'inactive' ? 'Paused' : ps}
                </button>
              ))}
            </div>
            <form
              className="admin-search-field"
              onSubmit={(e) => {
                e.preventDefault();
                router.get('/direct-admin/qr-codes', { q: query || undefined, product_status: productStatusFilter }, { preserveState: true, preserveScroll: true, replace: true });
              }}
            >
              <Icon name="search" size={16} />
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search listing QR codes" />
            </form>
          </div>

          {products.data.length > 0 ? (
            <>
              <div className="qr-grid">
                {products.data.map((product) => (
                  <ShareQrCard
                    key={product.id}
                    compact
                    eyebrow={product.category}
                    title={product.name}
                    meta={`${formatNaira(product.price)} · ${product.stock} in stock`}
                    badge={{ label: product.active ? 'Active' : 'Paused', tone: product.active ? 'live' : 'draft' }}
                    description=""
                    url={productHref('', product.slug, true)}
                    fileSlug={`item-${product.slug}`}
                    qrSize={132}
                  />
                ))}
              </div>
              <PaginationControls pagination={products} label="listing QR codes" />
            </>
          ) : (
            <div className="admin-empty-state">
              <span><Icon name="qr-code" size={22} /></span>
              <h3>{search || productStatusFilter !== 'all' ? 'No matching listing QR codes' : 'No listings yet'}</h3>
              <p>{search || productStatusFilter !== 'all' ? 'Try another search or status filter.' : 'Add listings to generate individual QR posters for every item.'}</p>
              <Link className="admin-button admin-button--primary" href="/direct-admin/products">
                <Icon name="plus" size={16} />Go to listings
              </Link>
            </div>
          )}
        </section>
      )}

      {section === 'orders' && orders && (
        <>
          {orderStats && (
            <section className="admin-stat-grid admin-stat-grid--compact">
              <article className="admin-stat-card"><span className="admin-stat-label">All orders</span><strong>{orderStats.total}</strong><small>Total orders</small></article>
              <article className="admin-stat-card"><span className="admin-stat-label">Open</span><strong>{orderStats.pending}</strong><small>In progress</small></article>
              <article className="admin-stat-card"><span className="admin-stat-label">Completed</span><strong>{orderStats.completed}</strong><small>Fulfilled orders</small></article>
            </section>
          )}
          <div className="admin-payout-timing-notice" role="note">
            <span className="admin-payout-timing-icon" aria-hidden="true"><Icon name="wallet" size={18} /></span>
            <div>
              <strong>Paystack payout timing (T+1 business day)</strong>
              <p>Online payments are split automatically to your bank account via Paystack, but funds are not instant - Paystack settles payouts on a <b>T+1 business day</b> schedule (excluding weekends and public holidays).</p>
            </div>
          </div>
          <section className="admin-panel">
            <div className="admin-list-toolbar">
              <div className="admin-filter-tabs">
                {['all', 'pending', 'preparing', 'ready_for_pickup', 'completed', 'cancelled'].map((os) => (
                  <button
                    key={os}
                    type="button"
                    className={orderStatusFilter === os ? 'is-active' : ''}
                    onClick={() => router.get('/direct-admin/orders', { q: query || undefined, order_status: os }, { preserveState: true, preserveScroll: true, replace: true })}
                  >
                    {os === 'all' ? 'All orders' : os.replaceAll('_', ' ')}
                  </button>
                ))}
              </div>
              <form
                className="admin-search-field"
                onSubmit={(e) => {
                  e.preventDefault();
                  router.get('/direct-admin/orders', { q: query || undefined, order_status: orderStatusFilter }, { preserveState: true, preserveScroll: true, replace: true });
                }}
              >
                <Icon name="search" size={16} />
                <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search order #, buyer, or phone" />
              </form>
            </div>

            {orders.data.length > 0 ? (
              <>
                <div className="admin-table-wrap">
                  <table className="admin-table">
                    <caption className="sr-only">Direct orders</caption>
                    <thead>
                      <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Buyer</th>
                        <th scope="col">Items</th>
                        <th scope="col">Payment</th>
                        <th scope="col">Total</th>
                        <th scope="col" className="is-right">Status</th>
                      </tr>
                    </thead>
                    <tbody>
                      {orders.data.map((order) => (
                        <tr key={order.id}>
                          <td><strong>#{order.orderNumber}</strong><small>{shortDate(order.createdAt)}</small></td>
                          <td><strong>{order.buyerName}</strong><small>{order.buyerPhone}{order.pickupLocation ? ` · ${order.pickupLocation}` : ''}</small></td>
                          <td>
                            {order.items.map((item, idx) => (
                              <div className="direct-admin-order-item" key={idx}>
                                {item.quantity}× {item.name}{item.variantName ? ` (${item.variantName})` : ''}
                              </div>
                            ))}
                          </td>
                          <td>
                            <span className={`admin-tag admin-tag--${order.paymentStatus}`}>{order.paymentStatus.replaceAll('_', ' ')}</span>
                            <small className="direct-admin-submeta">{order.paymentMethod}</small>
                          </td>
                          <td>
                            <strong>{formatNaira(order.total)}</strong>
                            {order.payoutBreakdown && (
                              <>
                                <small className="admin-order-net-sub">Net {formatNaira(order.payoutBreakdown.estimatedNetPayout)}</small>
                                <small className="direct-admin-submeta">
                                  {order.payoutBreakdown.sellerCommissionWaived
                                    ? 'Comm. waived'
                                    : `Comm. −${formatNaira(order.payoutBreakdown.sellerCommission)}`}
                                  {order.paymentStatus === 'paid' || order.payoutBreakdown.paymentFee > 0
                                    ? ` · Fee −${formatNaira(order.payoutBreakdown.paymentFee)}`
                                    : ''}
                                </small>
                              </>
                            )}
                          </td>
                          <td className="is-right">
                            {['contact_pending', 'paid'].includes(order.paymentStatus) ? (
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
                                  className="admin-select-field"
                                  value={order.status}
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
                                  {!ORDER_STATUSES.some((s) => s.value === order.status) && <option value={order.status}>{order.status.replaceAll('_', ' ')}</option>}
                                  {ORDER_STATUSES.map((st) => <option key={st.value} value={st.value}>{st.label}</option>)}
                                </select>
                                {pickupErrorOrderId === order.id && pageErrors?.pickup_code && (
                                  <small className="admin-field-error">{Array.isArray(pageErrors.pickup_code) ? pageErrors.pickup_code[0] : pageErrors.pickup_code}</small>
                                )}
                              </div>
                            ) : (
                              <span className={`admin-tag admin-tag--${order.status}`}>{order.status.replaceAll('_', ' ')}</span>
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
              <div className="admin-empty-state">
                <span><Icon name="bag" size={22} /></span>
                <h3>No orders yet</h3>
                <p>Orders from buyers checking out your listings will appear here.</p>
              </div>
            )}
          </section>

          {bookings.length > 0 && (
            <section className="admin-panel" style={{ marginTop: 18 }}>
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
        </>
      )}

      {section === 'payouts' && payoutSummary && (
        <>
          <section className="admin-stat-grid" aria-label="Payout summary">
            <article className="admin-stat-card">
              <span className="admin-stat-icon admin-tone-green"><Icon name="wallet" size={18} /></span>
              <span className="admin-stat-label">Est. net payout</span>
              <strong>{formatNaira(payoutSummary.summary.estimatedNetSellerPayout)}</strong>
              <small>{payoutSummary.summary.subaccountConnected ? `${payoutSummary.summary.bankName ?? 'Bank'} ···${payoutSummary.summary.accountLastFour ?? ''}` : 'Connect bank in Settings'}</small>
            </article>
            <article className="admin-stat-card">
              <span className="admin-stat-icon admin-tone-violet"><Icon name="chart" size={18} /></span>
              <span className="admin-stat-label">Gross online sales</span>
              <strong>{formatNaira(payoutSummary.summary.grossSales)}</strong>
              <small>Paid online orders</small>
            </article>
            <article className="admin-stat-card">
              <span className="admin-stat-icon admin-tone-amber"><Icon name="check" size={18} /></span>
              <span className="admin-stat-label">Fees &amp; refunds</span>
              <strong>{formatNaira(payoutSummary.summary.paystackFees + payoutSummary.summary.refundsTotal)}</strong>
              <small>Fees {formatNaira(payoutSummary.summary.paystackFees)}</small>
            </article>
          </section>

          {!payoutSummary.summary.subaccountConnected && (
            <div className="seller-listing-notice is-full direct-admin-notice">
              <span>
                <strong>Connect your payout bank account</strong>
                <small>Link your Nigerian bank account in Settings to accept online payments.</small>
              </span>
              <Link className="admin-button admin-button--primary" href="/direct-admin/settings">Connect bank</Link>
            </div>
          )}

          <div className="admin-payout-timing-notice" role="note">
            <span className="admin-payout-timing-icon" aria-hidden="true"><Icon name="wallet" size={18} /></span>
            <div>
              <strong>Paystack payout timing (T+1 business day)</strong>
              <p>Online payments are split automatically to your connected bank account via Paystack, but payouts are <b>not instant</b>. Paystack settles paid transactions on a <b>T+1 business day</b> cycle (excluding weekends and public holidays). Estimated net amounts appear below as soon as payment is confirmed.</p>
            </div>
          </div>

          <section className="admin-panel">
            <div className="admin-section-heading">
              <div><span className="admin-eyebrow">TRANSACTIONS</span><h2>Payout history</h2><p>Your online order payouts, commission deductions, and settlements.</p></div>
            </div>
            {payoutSummary.ledger.length > 0 ? (
              <div className="admin-table-wrap">
                <table className="admin-table">
                  <caption className="sr-only">Paystack payout history</caption>
                  <thead>
                    <tr>
                      <th scope="col">Order</th>
                      <th scope="col">Status</th>
                      <th scope="col">Gross</th>
                      <th scope="col">Seller share</th>
                      <th scope="col">Fees</th>
                      <th scope="col">Est. payout</th>
                      <th scope="col" className="is-right">Date</th>
                    </tr>
                  </thead>
                  <tbody>
                    {payoutSummary.ledger.map((row) => (
                      <tr key={row.id}>
                        <td><strong>#{row.orderNumber}</strong></td>
                        <td><span className={`admin-tag admin-tag--${row.status}`}>{row.status}</span></td>
                        <td>{formatNaira(row.total)}</td>
                        <td>{formatNaira(row.sellerCommissionShare)}</td>
                        <td>{formatNaira(row.paymentFee)}</td>
                        <td><strong>{formatNaira(row.estimatedPayout ?? Math.max(0, row.total - row.sellerCommissionShare - row.paymentFee))}</strong></td>
                        <td className="is-right">{shortDate(row.paidAt)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            ) : (
              <div className="admin-empty-state">
                <span><Icon name="wallet" size={22} /></span>
                <h3>No payouts yet</h3>
                <p>Completed online orders will appear here.</p>
              </div>
            )}
          </section>
        </>
      )}

      {section === 'verification' && verification && (
        <section className="admin-panel admin-settings-section">
          <div className="admin-settings-section-icon"><Icon name="shield-check" size={20} /></div>
          <div className="admin-settings-section-body">
            <span className="admin-eyebrow">CAMPUS TRUST BADGE</span>
            <h2>Seller verification</h2>
            <p>
              Status: <strong className="direct-admin-cap">{verification.status}</strong>
              {verification.verified && <span className="shopfront-product-verified"> · Verified</span>}
              {verification.note ? ` - ${verification.note}` : ''}
            </p>

            {(verification.isExpired || verification.status === 'expired') && (
              <div className="seller-listing-notice is-full direct-admin-notice" role="alert">
                <span>
                  <strong>Verification expired</strong>
                  <small>
                    Your 1-year seller verification expired
                    {verification.expiresAt
                      ? ` on ${formatDate(verification.expiresAt)}`
                      : ''}
                    . Re-verify below using your student email or CU student document to restore your Verified badge.
                  </small>
                </span>
              </div>
            )}

            {verification.verified && verification.expiresAt && !verification.isExpired && (
              <p className="direct-admin-verify-meta">
                Verified until{' '}
                <strong>{formatDate(verification.expiresAt)}</strong>
                {' '}· Verification lasts 1 year and will need to be renewed once it expires.
              </p>
            )}

            {verification.latestRequest && (
              <p className="direct-admin-verify-meta">
                Latest request ({verification.latestRequest.method.replace('_', ' ')}):{' '}
                <strong className="direct-admin-cap">{verification.latestRequest.status}</strong>
                {verification.latestRequest.reviewNote ? ` - ${verification.latestRequest.reviewNote}` : ''}
              </p>
            )}

            {verification.verified ? (
              <div className="seller-listing-notice direct-admin-notice">
                <span>
                  <strong>Verified badge active</strong>
                  <small>Buyers see your Verified badge on all of your listings across Campus Store.</small>
                </span>
              </div>
            ) : (
              <div className="direct-admin-verify-body">
                <div className="admin-filter-tabs direct-admin-tabs-gap">
                  <button type="button" className={verifyMethod === 'student_email' ? 'is-active' : ''} onClick={() => setVerifyMethod('student_email')}>
                    Student email link
                  </button>
                  <button type="button" className={verifyMethod === 'document' ? 'is-active' : ''} onClick={() => setVerifyMethod('document')}>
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
                        <select value={verificationForm.data.document_type} onChange={(e) => verificationForm.setData('document_type', e.target.value)}>
                          {Object.entries(documentTypes).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                        </select>
                      </label>
                      <label className="admin-field">
                        Matric/Reg No. (optional)
                        <input value={verificationForm.data.matric_number} onChange={(e) => verificationForm.setData('matric_number', e.target.value)} placeholder="25XX00000/2X0XXXX" />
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
                      {verificationForm.processing ? 'Submitting…' : verifyMethod === 'student_email' ? 'Send verification link' : 'Submit for review'}
                    </button>
                  </div>
                </form>
              </div>
            )}
          </div>
        </section>
      )}

      {section === 'settings' && sellerSettings && (
        <form onSubmit={submitSettings} className="direct-admin-settings-form">
          <section className="admin-panel admin-settings-section">
            <div className="admin-settings-section-icon"><Icon name="message" size={20} /></div>
            <div className="admin-settings-section-body">
              <span className="admin-eyebrow">BUYER CONTACT</span>
              <h2>How buyers reach you</h2>
              <p>Add your WhatsApp, Telegram, Instagram, Snapchat, TikTok, and campus pickup spot.</p>
              <div className="admin-form-grid direct-admin-form-spaced">
                <label className="admin-field">
                  Phone number
                  <input value={settingsForm.data.phone} onChange={(e) => settingsForm.setData('phone', e.target.value)} placeholder="+234 800 000 0000" />
                  {settingsForm.errors.phone && <small className="admin-field-error">{settingsForm.errors.phone}</small>}
                </label>
                <label className="admin-field">
                  WhatsApp number
                  <input value={settingsForm.data.whatsapp_number} onChange={(e) => settingsForm.setData('whatsapp_number', e.target.value)} placeholder="+234 800 000 0000" />
                  {settingsForm.errors.whatsapp_number && <small className="admin-field-error">{settingsForm.errors.whatsapp_number}</small>}
                </label>
                <label className="admin-toggle-card admin-field--wide">
                  <span><strong>Accept WhatsApp orders</strong><small>Show WhatsApp as a contact option on your listings.</small></span>
                  <input type="checkbox" checked={settingsForm.data.accepts_whatsapp_orders} onChange={(e) => settingsForm.setData('accepts_whatsapp_orders', e.target.checked)} />
                </label>
                <label className="admin-field">
                  Telegram username
                  <input value={settingsForm.data.telegram_handle} onChange={(e) => settingsForm.setData('telegram_handle', e.target.value)} placeholder="@username" maxLength={60} />
                  {settingsForm.errors.telegram_handle && <small className="admin-field-error">{settingsForm.errors.telegram_handle}</small>}
                </label>
                <label className="admin-field">
                  Instagram username
                  <input value={settingsForm.data.instagram_handle} onChange={(e) => settingsForm.setData('instagram_handle', e.target.value)} placeholder="@username" maxLength={60} />
                  {settingsForm.errors.instagram_handle && <small className="admin-field-error">{settingsForm.errors.instagram_handle}</small>}
                </label>
                <label className="admin-field">
                  Snapchat username
                  <input value={settingsForm.data.snapchat_handle} onChange={(e) => settingsForm.setData('snapchat_handle', e.target.value)} placeholder="username" maxLength={60} />
                  {settingsForm.errors.snapchat_handle && <small className="admin-field-error">{settingsForm.errors.snapchat_handle}</small>}
                </label>
                <label className="admin-field">
                  TikTok handle
                  <input value={settingsForm.data.tiktok_handle} onChange={(e) => settingsForm.setData('tiktok_handle', e.target.value)} placeholder="@username" maxLength={60} />
                  {settingsForm.errors.tiktok_handle && <small className="admin-field-error">{settingsForm.errors.tiktok_handle}</small>}
                </label>
                <label className="admin-field">
                  Campus zone / hall
                  <select value={settingsForm.data.campus_zone} onChange={(e) => settingsForm.setData('campus_zone', e.target.value)}>
                    <option value="">Select campus zone</option>
                    {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
                  </select>
                </label>
                <label className="admin-field">
                  Pickup location
                  <select value={settingsForm.data.pickup_location} onChange={(e) => settingsForm.setData('pickup_location', e.target.value)}>
                    <option value="">Same as campus zone</option>
                    {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
                  </select>
                </label>
                <label className="admin-toggle-card admin-field--wide">
                  <span><strong>Offer campus pickup</strong><small>Let buyers collect orders at your chosen campus spot.</small></span>
                  <input type="checkbox" checked={settingsForm.data.offers_pickup} onChange={(e) => settingsForm.setData('offers_pickup', e.target.checked)} />
                </label>
              </div>
            </div>
          </section>

          {paystackConfigured && (
            <section className="admin-panel admin-settings-section">
              <div className="admin-settings-section-icon"><Icon name="wallet" size={20} /></div>
              <div className="admin-settings-section-body">
                <span className="admin-eyebrow">PAYOUT ACCOUNT</span>
                <h2>Online checkout bank details</h2>
                <p>Accept card, bank transfer, and USSD payments directly to your bank account.</p>
                {sellerSettings.subaccountConnected && (
                  <div className="seller-listing-notice direct-admin-notice">
                    <span>
                      <strong>{sellerSettings.bankName || 'Connected bank'} (···{sellerSettings.payoutAccountLastFour || '****'})</strong>
                      <small>{sellerSettings.payoutAccountName || 'Payout account active'} - leave bank fields blank to keep this account.</small>
                    </span>
                  </div>
                )}
                <div className="admin-form-grid direct-admin-form-spaced">
                  <label className="admin-field">
                    Payout bank
                    <select value={settingsForm.data.bank_code} onChange={(e) => settingsForm.setData('bank_code', e.target.value)}>
                      <option value="">Choose bank</option>
                      {paystackBanks.map((bank) => <option key={bank.code} value={bank.code}>{bank.name}</option>)}
                    </select>
                    {settingsForm.errors.bank_code && <small className="admin-field-error">{settingsForm.errors.bank_code}</small>}
                  </label>
                  <label className="admin-field">
                    10-digit account number
                    <input
                      value={settingsForm.data.account_number}
                      onChange={(e) => settingsForm.setData('account_number', e.target.value.replace(/\D/g, '').slice(0, 10))}
                      placeholder="0123456789"
                      maxLength={10}
                    />
                    {settingsForm.errors.account_number && <small className="admin-field-error">{settingsForm.errors.account_number}</small>}
                  </label>
                  <label className="admin-toggle-card admin-field--wide">
                    <span><strong>Accept online payments (Paystack)</strong><small>Allow card, bank transfer, and USSD checkout when your payout bank is connected.</small></span>
                    <input type="checkbox" checked={settingsForm.data.accepts_online_payment} onChange={(e) => settingsForm.setData('accepts_online_payment', e.target.checked)} />
                  </label>
                </div>
              </div>
            </section>
          )}

          <div className="admin-form-actions">
            <button type="submit" className="admin-button admin-button--primary" disabled={settingsForm.processing}>
              {settingsForm.processing ? 'Saving…' : 'Save settings'}
            </button>
          </div>
        </form>
      )}

      <AccessibleDialog open={modalOpen} onClose={() => setModalOpen(false)} ariaLabel={editing ? 'Edit listing' : 'Add listing'}>
        <div className="admin-dialog-heading">
          <div><span className="admin-eyebrow">LISTING</span><h2>{editing ? 'Edit listing' : 'Add a new listing'}</h2></div>
          <button type="button" className="admin-dialog-close" onClick={() => setModalOpen(false)} aria-label="Close">×</button>
        </div>
        <form onSubmit={submitProduct} className="admin-form-grid">
          <label className="admin-field admin-field--wide">
            Item name
            <input value={productForm.data.name} onChange={(e) => productForm.setData('name', e.target.value)} placeholder="e.g. TI-84 Graphing Calculator" required aria-invalid={Boolean(productForm.errors.name) || undefined} />
            {productForm.errors.name && <small className="admin-field-error" role="alert">{productForm.errors.name}</small>}
          </label>
          <label className="admin-field">
            Category
            <select value={productForm.data.category} onChange={(e) => productForm.setData('category', e.target.value)}>
              {categories.map((cat) => <option key={cat} value={cat}>{cat}</option>)}
            </select>
          </label>
          <label className="admin-field">
            Price (₦)
            <input type="number" inputMode="decimal" step="0.01" min="0.01" value={productForm.data.price} onChange={(e) => productForm.setData('price', e.target.value)} required aria-invalid={Boolean(productForm.errors.price) || undefined} />
            {productForm.errors.price && <small className="admin-field-error" role="alert">{productForm.errors.price}</small>}
          </label>
          <label className="admin-field">
            Stock quantity
            <input type="number" inputMode="numeric" min="0" value={productForm.data.stock} onChange={(e) => productForm.setData('stock', e.target.value)} required />
          </label>
          <label className="admin-field">
            Low-stock alert threshold
            <input type="number" inputMode="numeric" min="0" value={productForm.data.low_stock_threshold} onChange={(e) => productForm.setData('low_stock_threshold', e.target.value)} />
          </label>
          <label className="admin-field admin-field--wide">
            Description
            <textarea rows={3} value={productForm.data.description} onChange={(e) => productForm.setData('description', e.target.value)} placeholder="Condition, details, what's included…" />
          </label>
          <label className="admin-field admin-field--wide">
            Useful info (optional)
            <textarea rows={2} value={productForm.data.useful_info} onChange={(e) => productForm.setData('useful_info', e.target.value)} placeholder="Meetup instructions, warranty, or care notes…" />
          </label>
          <label className="admin-field admin-field--wide">
            Primary photo (JPG, PNG, or WebP - auto-resized)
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
                      <img src={img.url} alt={`Listing photo ${photoNumber}${isPrimary ? ' (primary)' : ''}`} />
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
            <input type="checkbox" checked={productForm.data.is_service} onChange={(e) => productForm.setData('is_service', e.target.checked)} />
            <span><strong>Bookable campus service</strong><small>Allows buyers to request a date and time slot (e.g. tutoring, hair, laundry, repairs).</small></span>
          </label>
          {productForm.data.is_service && (
            <label className="admin-field">
              Service duration (minutes)
              <input type="number" inputMode="numeric" min="5" max="1440" value={productForm.data.service_duration_minutes} onChange={(e) => productForm.setData('service_duration_minutes', e.target.value)} />
              {productForm.errors.service_duration_minutes && <small className="admin-field-error" role="alert">{productForm.errors.service_duration_minutes}</small>}
            </label>
          )}
          {canUsePreorder && (
            <>
              <label className="admin-checkbox-field admin-field--wide">
                <input type="checkbox" checked={productForm.data.is_preorder} onChange={(e) => productForm.setData('is_preorder', e.target.checked)} />
                <span><strong>Pre-order listing</strong><small>Let buyers pre-order before stock arrives and show an expected release date.</small></span>
              </label>
              {productForm.data.is_preorder && (
                <label className="admin-field admin-field--wide">
                  Expected release / fulfillment date
                  <input type="date" value={productForm.data.preorder_date} onChange={(e) => productForm.setData('preorder_date', e.target.value)} />
                  {productForm.errors.preorder_date && <small className="admin-field-error" role="alert">{productForm.errors.preorder_date}</small>}
                </label>
              )}
            </>
          )}
          <label className="admin-checkbox-field admin-field--wide">
            <input type="checkbox" checked={productForm.data.is_active} onChange={(e) => productForm.setData('is_active', e.target.checked)} />
            <span><strong>Active on marketplace</strong><small>Pause anytime without deleting the listing.</small></span>
          </label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setModalOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={productForm.processing || preparingImages}>
              {preparingImages ? 'Preparing photos…' : productForm.processing ? 'Saving…' : editing ? 'Save changes' : 'Publish listing'}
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
          <>
            <ShareQrCard
              eyebrow={qrProduct.category}
              title={qrProduct.name}
              meta={`${formatNaira(qrProduct.price)} · ${qrProduct.stock} in stock`}
              description="Download this listing's QR poster or copy its direct link to share on WhatsApp status or campus fliers."
              url={productHref('', qrProduct.slug, true)}
              fileSlug={`item-${qrProduct.slug}`}
            />
            <div className="share-qr-dialog-footer">
              <Link className="text-link" href="/direct-admin/qr-codes">
                Open all QR codes <Icon name="arrow-right" size={14} />
              </Link>
            </div>
          </>
        )}
      </AccessibleDialog>
    </DirectAdminLayout>
  );
}
