import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import AccessibleDialog from '../../Components/AccessibleDialog';
import ShareQrCard from '../../Components/ShareQrCard';
import { formatNaira, productHref } from '../../lib/format';
import {
  PRODUCT_IMAGE_ACCEPT,
  firstProductImageError,
  formatUploadSize,
  prepareProductImage,
  prepareProductImages,
} from '../../lib/imageUpload';
import type { PaginatedData } from '../../types';

type VariantDraft = { id?: number; name: string; size: string; color: string; price: string; stock: string; low_stock_threshold: string };
type SpecificationDraft = { label: string; value: string };
type GalleryImage = { id: number; url: string; isPrimary: boolean };
type Product = { id: number; name: string; slug: string; description: string | null; specifications?: SpecificationDraft[]; usefulInfo?: string | null; subcategory: string | null; promoTag: string | null; promoPrice?: number | null; promoStartsAt?: string | null; promoEndsAt?: string | null; price: number; stock: number; lowStockThreshold?: number; moderationStatus?: string; imageUrl: string | null; images?: GalleryImage[]; isService?: boolean; serviceDurationMinutes?: number | null; requiresBookingSlot?: boolean; isPreorder?: boolean; preorderDate?: string | null; active: boolean; variants?: { id: number; name: string; size: string | null; color: string | null; price: number | null; stock: number; lowStockThreshold: number }[] };
type ProductData = { name: string; description: string; specifications: SpecificationDraft[]; useful_info: string; subcategory: string; promo_tag: string; promo_price: string; promo_starts_at: string; promo_ends_at: string; price: string; stock: string; low_stock_threshold: string; is_active: boolean; is_service: boolean; service_duration_minutes: string; requires_booking_slot: boolean; is_preorder: boolean; preorder_date: string; image: File | null; images: File[]; remove_image_ids: number[]; primary_image_id: number | null; variants: VariantDraft[]; listing_limit?: string };
type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  products: PaginatedData<Product>;
  search: string;
  statusFilter: string;
  subcategoryFilter: string;
  stats: { total: number; active: number; outOfStock: number };
  subcategories: string[];
  billingTier: 'basic' | 'paid' | 'free';
  listingLimit: number | null;
  canUsePromoTags?: boolean;
  canUsePreorder?: boolean;
  canUseQrCodes?: boolean;
};

const initialData = (): ProductData => ({ name: '', description: '', specifications: [], useful_info: '', subcategory: '', promo_tag: '', promo_price: '', promo_starts_at: '', promo_ends_at: '', price: '', stock: '1', low_stock_threshold: '5', is_active: true, is_service: false, service_duration_minutes: '60', requires_booking_slot: true, is_preorder: false, preorder_date: '', image: null, images: [], remove_image_ids: [], primary_image_id: null, variants: [] });

export default function Products({ activeStore, stores, products, search, statusFilter, subcategoryFilter, stats, subcategories, billingTier, listingLimit, canUsePromoTags, canUsePreorder, canUseQrCodes }: Props) {
  const qrEnabled = canUseQrCodes ?? billingTier === 'paid';
  const [modalOpen, setModalOpen] = useState(false);
  const [importModalOpen, setImportModalOpen] = useState(false);
  const [editing, setEditing] = useState<Product | null>(null);
  const [qrProduct, setQrProduct] = useState<Product | null>(null);
  const [query, setQuery] = useState(search);
  const [preparingImages, setPreparingImages] = useState(false);
  const [clientPrimaryError, setClientPrimaryError] = useState<string | null>(null);
  const [clientGalleryError, setClientGalleryError] = useState<string | null>(null);
  const form = useForm<ProductData>(initialData());
  const importForm = useForm<{ csv_file: File | null }>({ csv_file: null });

  const handlePrimaryImage = async (file: File | null, input: HTMLInputElement) => {
    setClientPrimaryError(null);
    if (!file) {
      form.setData('image', null);
      return;
    }
    setPreparingImages(true);
    try {
      const result = await prepareProductImage(file);
      if (result.error) {
        setClientPrimaryError(result.error);
        form.setData('image', null);
        input.value = '';
      } else {
        form.setData('image', result.file);
      }
    } finally {
      setPreparingImages(false);
    }
  };

  const handleGalleryImages = async (files: File[], input: HTMLInputElement) => {
    setClientGalleryError(null);
    if (!files.length) {
      form.setData('images', []);
      return;
    }
    setPreparingImages(true);
    try {
      const result = await prepareProductImages(files, 6);
      if (result.error) {
        setClientGalleryError(result.error);
      }
      form.setData('images', result.files);
      if (!result.files.length) {
        input.value = '';
      }
    } finally {
      setPreparingImages(false);
    }
  };

  function navigateFilters(next: { q?: string; status?: string; subcategory?: string }) {
    router.get('/seller-admin/products', {
      store: activeStore.slug,
      q: (next.q !== undefined ? next.q : query) || undefined,
      status: next.status ?? statusFilter,
      subcategory: next.subcategory ?? subcategoryFilter,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  const openCreate = () => { setEditing(null); setClientPrimaryError(null); setClientGalleryError(null); form.clearErrors(); form.setData(initialData()); setModalOpen(true); };
  const openEdit = (product: Product) => {
    setEditing(product);
    setClientPrimaryError(null);
    setClientGalleryError(null);
    form.clearErrors();
    form.setData({
      name: product.name,
      description: product.description ?? '',
      specifications: (product.specifications ?? []).map((spec) => ({
        label: spec.label,
        value: spec.value,
      })),
      useful_info: product.usefulInfo ?? '',
      subcategory: product.subcategory ?? '',
      promo_tag: product.promoTag ?? '',
      promo_price: product.promoPrice !== null && product.promoPrice !== undefined ? String(product.promoPrice) : '',
      promo_starts_at: product.promoStartsAt ?? '',
      promo_ends_at: product.promoEndsAt ?? '',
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
  };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    const url = editing
      ? `/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/${editing.id}`
      : `/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products`;
    const options = { forceFormData: true, onSuccess: () => { setModalOpen(false); setEditing(null); form.reset(); }, onFinish: () => form.transform((data) => data) };
    if (editing) {
      form.transform((data) => ({ ...data, _method: 'put', sync_variants: true, sync_specifications: true }));
      form.post(url, options);
    } else form.post(url, options);
  };

  const listingLimitReached = listingLimit !== null && stats.total >= listingLimit;
  const isUnpublished = !activeStore.isDemo && (!activeStore.isActive || activeStore.status !== 'active');

  return <AdminLayout
    title="Products"
    active="products"
    stores={stores}
    activeStore={activeStore}
    actions={
      <div className="platform-inline-actions">
        <a className="admin-button admin-button--outline" href={`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/export.csv`}>
          Export CSV
        </a>
        <button type="button" className="admin-button admin-button--outline" onClick={() => { importForm.reset(); importForm.clearErrors(); setImportModalOpen(true); }}>
          Import CSV
        </button>
        <Link className="admin-button admin-button--outline" href={`/seller-admin/qr-codes?store=${encodeURIComponent(activeStore.slug)}`}>
          <Icon name="qr-code" size={16} />QR codes
        </Link>
        <button className="admin-button admin-button--primary" onClick={openCreate} disabled={listingLimitReached}>
          <Icon name="plus" size={17} />Add product
        </button>
      </div>
    }
  >
    {isUnpublished && <div className="admin-unpublished-banner" role="status"><div className="admin-unpublished-banner-copy"><Icon name="sparkles" size={16} /><span><strong>Live without a shop:</strong> Active listings here publish directly to the marketplace (<code>/items/...</code>) with your plan features and QR codes. When you finish shop onboarding, they appear inside your storefront automatically.</span></div><Link className="admin-button admin-button--outline" href="/stores/create">Finish shop setup</Link></div>}
    {listingLimit !== null && <div className={`seller-listing-notice${listingLimitReached ? ' is-full' : ''}`}><span><strong>{stats.total} of {listingLimit} Basic listings used</strong><small>{listingLimitReached ? 'Upgrade to Pro to add unlimited products.' : `${listingLimit - stats.total} listing${listingLimit - stats.total === 1 ? '' : 's'} remaining on Basic.`}</small>{form.errors.listing_limit && <small className="admin-field-error">{form.errors.listing_limit}</small>}</span>{listingLimitReached && <a className="admin-button admin-button--primary" href={`/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`}>Upgrade to Pro</a>}</div>}
    <section className="admin-stat-grid admin-stat-grid--compact"><article className="admin-stat-card"><span className="admin-stat-label">All products</span><strong>{stats.total}</strong><small>In your catalog</small></article><article className="admin-stat-card"><span className="admin-stat-label">Active</span><strong>{stats.active}</strong><small>Visible to buyers</small></article><article className="admin-stat-card"><span className="admin-stat-label">Out of stock</span><strong>{stats.outOfStock}</strong><small>Restock to sell again</small></article></section>
    <section className="admin-panel">
      <div className="admin-list-toolbar">
        <div className="admin-filter-tabs">
          <button type="button" className={statusFilter === 'all' ? 'is-active' : ''} onClick={() => navigateFilters({ status: 'all' })}>All <small>{stats.total}</small></button>
          <button type="button" className={statusFilter === 'active' ? 'is-active' : ''} onClick={() => navigateFilters({ status: 'active' })}>Active</button>
          <button type="button" className={statusFilter === 'inactive' ? 'is-active' : ''} onClick={() => navigateFilters({ status: 'inactive' })}>Paused</button>
          <button type="button" className={statusFilter === 'out' ? 'is-active' : ''} onClick={() => navigateFilters({ status: 'out' })}>Out of stock</button>
        </div>
        <div className="platform-inline-actions">
          {subcategories.length > 0 && (
            <select
              value={subcategoryFilter}
              onChange={(event) => navigateFilters({ subcategory: event.target.value })}
              aria-label="Filter by subcategory"
              className="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-700"
            >
              <option value="all">All categories</option>
              {subcategories.map((sub) => (
                <option key={sub} value={sub}>{sub}</option>
              ))}
            </select>
          )}
          <form className="admin-search-field" onSubmit={(event) => { event.preventDefault(); navigateFilters({ q: query }); }}>
            <Icon name="search" size={17} />
            <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search products" />
          </form>
        </div>
      </div>
      {products.data.length ? (
        <>
          <div className="admin-table-wrap"><table className="admin-table admin-product-table"><caption className="sr-only">Store product catalog</caption><thead><tr><th scope="col">Product</th><th scope="col">Category</th><th scope="col">Price</th><th scope="col">Inventory</th><th scope="col">Status</th><th scope="col" aria-label="Actions" /></tr></thead><tbody>{products.data.map((product) => <tr key={product.id}><td><div className="admin-product-name"><span className="admin-product-thumb">{product.imageUrl ? <img src={product.imageUrl} alt="" /> : <Icon name="box" size={19} />}</span><span><strong>{product.name}</strong><small>{product.description || 'No description'}</small></span></div></td><td>{product.subcategory || 'Uncategorized'}</td><td><strong>{formatNaira(product.price)}</strong></td><td><span className={product.stock <= 0 ? 'admin-stock-empty' : ''}>{product.stock} in stock</span></td><td><span className={`admin-tag ${product.active ? 'admin-tag--live' : 'admin-tag--draft'}`}>{product.active ? 'Active' : 'Paused'}</span></td><td><div className="admin-row-actions"><button type="button" aria-label={`QR code for ${product.name}`} title="Product QR code" onClick={() => setQrProduct(product)}><Icon name="qr-code" size={15} /></button><button aria-label={`Edit ${product.name}`} title="Edit" onClick={() => openEdit(product)}><span>✎</span></button><button aria-label={product.active ? `Pause ${product.name}` : `Activate ${product.name}`} title={product.active ? 'Pause product' : 'Activate product'} onClick={() => router.patch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/${product.id}/active`)}><span>{product.active ? 'Ⅱ' : '▶'}</span></button><button aria-label={`Delete ${product.name}`} title="Delete product" onClick={() => { if (window.confirm(`Delete “${product.name}”? Products with order or booking history will be paused/archived instead of permanently deleted.`)) router.delete(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/${product.id}`); }}><span>×</span></button></div></td></tr>)}</tbody></table></div>
          <PaginationControls pagination={products} label="products" />
        </>
      ) : (
        <div className="admin-empty-state"><span><Icon name="box" size={22} /></span><h3>{search || statusFilter !== 'all' || subcategoryFilter !== 'all' ? 'No products match' : 'Your catalog is ready for its first product'}</h3><p>{search || statusFilter !== 'all' || subcategoryFilter !== 'all' ? 'Try another search or filter.' : 'Add a product to start showing buyers what your shop offers.'}</p>{!search && statusFilter === 'all' && subcategoryFilter === 'all' && <button className="admin-button admin-button--primary" onClick={openCreate} disabled={listingLimitReached}><Icon name="plus" size={16} />Add your first product</button>}</div>
      )}
    </section>

    <AccessibleDialog
      open={modalOpen}
      onClose={() => setModalOpen(false)}
      ariaLabel={editing ? 'Edit product' : 'Add product'}
    >
      <div className="admin-dialog-heading"><div><span className="admin-eyebrow">PRODUCT CATALOG</span><h2>{editing ? 'Edit product' : 'Add a product'}</h2></div><button type="button" className="admin-dialog-close" onClick={() => setModalOpen(false)} aria-label="Close">×</button></div>
      <form onSubmit={submit} className="admin-form-grid">
        <label className="admin-field admin-field--wide">Product name<input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required maxLength={160} placeholder="e.g. Chicken wrap" aria-invalid={Boolean(form.errors.name) || undefined} />{form.errors.name && <small className="admin-field-error" role="alert">{form.errors.name}</small>}</label>
        <label className="admin-field admin-field--wide">Description<textarea value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} rows={3} maxLength={1000} placeholder="What should buyers know?" aria-invalid={Boolean(form.errors.description) || undefined} />{form.errors.description && <small className="admin-field-error" role="alert">{form.errors.description}</small>}</label>
        <div className="admin-field admin-field--wide">
          <div className="admin-field-subhead">
            <span>Item specifications (optional)</span>
            <button type="button" className="admin-text-link" onClick={() => form.setData('specifications', [...form.data.specifications, { label: '', value: '' }])}>+ Add specification</button>
          </div>
          {form.data.specifications.map((spec, idx) => (
            <div key={idx} className="admin-spec-row">
              <input aria-label={`Specification ${idx + 1} label`} placeholder="Spec (e.g. Material, Brand, Size)" maxLength={60} value={spec.label} onChange={(e) => { const next = [...form.data.specifications]; next[idx] = { ...spec, label: e.target.value }; form.setData('specifications', next); }} />
              <input aria-label={`Specification ${idx + 1} value`} placeholder="Detail (e.g. 100% Cotton, Like new)" maxLength={180} value={spec.value} onChange={(e) => { const next = [...form.data.specifications]; next[idx] = { ...spec, value: e.target.value }; form.setData('specifications', next); }} />
              <button type="button" className="admin-icon-button" aria-label={`Remove specification ${idx + 1}`} onClick={() => form.setData('specifications', form.data.specifications.filter((_, i) => i !== idx))}>×</button>
            </div>
          ))}
        </div>
        <label className="admin-field admin-field--wide">Useful product info (optional)<textarea value={form.data.useful_info} onChange={(event) => form.setData('useful_info', event.target.value)} rows={2} maxLength={2000} placeholder="Care instructions, fit guide, ingredients, warranty, or collection notes" aria-invalid={Boolean(form.errors.useful_info) || undefined} />{form.errors.useful_info && <small className="admin-field-error" role="alert">{form.errors.useful_info}</small>}</label>
        <label className="admin-field">Price (₦)<input type="number" inputMode="decimal" min="0.01" step="0.01" value={form.data.price} onChange={(event) => form.setData('price', event.target.value)} required placeholder="0.00" aria-invalid={Boolean(form.errors.price) || undefined} />{form.errors.price && <small className="admin-field-error" role="alert">{form.errors.price}</small>}</label>
        <label className="admin-field">Quantity in stock<input type="number" inputMode="numeric" min="0" step="1" value={form.data.stock} onChange={(event) => form.setData('stock', event.target.value)} required aria-invalid={Boolean(form.errors.stock) || undefined} />{form.errors.stock && <small className="admin-field-error" role="alert">{form.errors.stock}</small>}</label>
        <label className="admin-field">Low-stock alert threshold<input type="number" inputMode="numeric" min="0" step="1" value={form.data.low_stock_threshold} onChange={(event) => form.setData('low_stock_threshold', event.target.value)} /></label>
        {subcategories.length > 0 && <label className="admin-field">Category<select value={form.data.subcategory} onChange={(event) => form.setData('subcategory', event.target.value)} aria-invalid={Boolean(form.errors.subcategory) || undefined}><option value="">Uncategorized</option>{subcategories.map((category) => <option key={category}>{category}</option>)}</select>{form.errors.subcategory && <small className="admin-field-error" role="alert">{form.errors.subcategory}</small>}</label>}
        {(canUsePromoTags ?? billingTier === 'paid') && (
          <>
            <label className="admin-field">Promo tag (optional)<input value={form.data.promo_tag} onChange={(event) => form.setData('promo_tag', event.target.value)} maxLength={40} placeholder="e.g. Flash Sale, New" aria-invalid={Boolean(form.errors.promo_tag) || undefined} />{form.errors.promo_tag && <small className="admin-field-error" role="alert">{form.errors.promo_tag}</small>}</label>
            <label className="admin-field">Flash sale price (₦, optional)<input type="number" inputMode="decimal" min="0.01" step="0.01" value={form.data.promo_price} onChange={(event) => form.setData('promo_price', event.target.value)} placeholder="Must be below regular price" aria-invalid={Boolean(form.errors.promo_price) || undefined} />{form.errors.promo_price && <small className="admin-field-error" role="alert">{form.errors.promo_price}</small>}</label>
            <label className="admin-field">Promo starts (optional)<input type="datetime-local" value={form.data.promo_starts_at} onChange={(event) => form.setData('promo_starts_at', event.target.value)} aria-invalid={Boolean(form.errors.promo_starts_at) || undefined} />{form.errors.promo_starts_at && <small className="admin-field-error" role="alert">{form.errors.promo_starts_at}</small>}</label>
            <label className="admin-field">Promo ends (auto-clears)<input type="datetime-local" value={form.data.promo_ends_at} onChange={(event) => form.setData('promo_ends_at', event.target.value)} aria-invalid={Boolean(form.errors.promo_ends_at) || undefined} />{form.errors.promo_ends_at && <small className="admin-field-error" role="alert">{form.errors.promo_ends_at}</small>}</label>
          </>
        )}
        <div className="admin-field admin-field--wide">
          <div className="admin-field-subhead">
            <span>Variants (optional - sizes / colours)</span>
            <button type="button" className="admin-text-link" onClick={() => form.setData('variants', [...form.data.variants, { name: '', size: '', color: '', price: '', stock: '5', low_stock_threshold: '3' }])}>+ Add variant</button>
          </div>
          {form.data.variants.map((variant, idx) => (
            <div key={idx} className="admin-variant-row">
              <input aria-label={`Variant ${idx + 1} option name`} placeholder="Option name (e.g. Black / L)" value={variant.name} onChange={(e) => { const next = [...form.data.variants]; next[idx] = { ...variant, name: e.target.value }; form.setData('variants', next); }} required />
              <input aria-label={`Variant ${idx + 1} size`} placeholder="Size" value={variant.size} onChange={(e) => { const next = [...form.data.variants]; next[idx] = { ...variant, size: e.target.value }; form.setData('variants', next); }} />
              <input aria-label={`Variant ${idx + 1} color`} placeholder="Color" value={variant.color} onChange={(e) => { const next = [...form.data.variants]; next[idx] = { ...variant, color: e.target.value }; form.setData('variants', next); }} />
              <input aria-label={`Variant ${idx + 1} price`} type="number" inputMode="decimal" min="0.01" step="0.01" placeholder="Price" value={variant.price} onChange={(e) => { const next = [...form.data.variants]; next[idx] = { ...variant, price: e.target.value }; form.setData('variants', next); }} />
              <input aria-label={`Variant ${idx + 1} stock`} type="number" inputMode="numeric" min="0" placeholder="Stock" value={variant.stock} onChange={(e) => { const next = [...form.data.variants]; next[idx] = { ...variant, stock: e.target.value }; form.setData('variants', next); }} required />
              <button type="button" className="admin-icon-button" aria-label={`Remove variant ${idx + 1}`} onClick={() => form.setData('variants', form.data.variants.filter((_, i) => i !== idx))}>×</button>
            </div>
          ))}
        </div>
        <label className="admin-field admin-field--wide">
          Primary image (JPG, PNG, or WebP - auto-resized)
          <span className="admin-file-upload">
            <Icon name="plus" size={17} />
            <span>{preparingImages ? 'Preparing photo…' : form.data.image ? `${form.data.image.name} (${formatUploadSize(form.data.image.size)})` : 'Choose cover image (optional)'}</span>
            <input type="file" accept={PRODUCT_IMAGE_ACCEPT} onChange={(event) => void handlePrimaryImage(event.target.files?.[0] ?? null, event.target)} />
          </span>
          {(clientPrimaryError || firstProductImageError(form.errors, 'image')) && (
            <small className="admin-field-error" role="alert">{clientPrimaryError || firstProductImageError(form.errors, 'image')}</small>
          )}
        </label>
        <label className="admin-field admin-field--wide">
          Additional gallery images (up to 6 - auto-resized)
          <span className="admin-file-upload">
            <Icon name="image" size={17} />
            <span>{preparingImages ? 'Preparing photos…' : form.data.images.length > 0 ? `${form.data.images.length} gallery photo(s) queued` : 'Select multiple photos (optional)'}</span>
            <input type="file" multiple accept={PRODUCT_IMAGE_ACCEPT} onChange={(event) => void handleGalleryImages(Array.from(event.target.files ?? []), event.target)} />
          </span>
          {(clientGalleryError || firstProductImageError(form.errors, 'images')) && (
            <small className="admin-field-error" role="alert">{clientGalleryError || firstProductImageError(form.errors, 'images')}</small>
          )}
        </label>
        {editing?.images && editing.images.length > 0 && (
          <div className="admin-field admin-field--wide">
            <span>Current gallery ({editing.images.length})</span>
            <div className="admin-gallery-grid">
              {editing.images.map((img, imgIdx) => {
                const markedRemoved = form.data.remove_image_ids.includes(img.id);
                const isPrimary = form.data.primary_image_id === img.id;
                const photoNumber = imgIdx + 1;
                return (
                  <div key={img.id} className={`admin-gallery-card${markedRemoved ? ' is-removed' : ''}`}>
                    <img src={img.url} alt={`Product photo ${photoNumber}${isPrimary ? ' (primary)' : ''}`} />
                    <div className="admin-gallery-actions">
                      <button type="button" aria-label={isPrimary ? `Photo ${photoNumber} is primary` : `Make photo ${photoNumber} primary`} aria-pressed={isPrimary} onClick={() => form.setData('primary_image_id', img.id)}>
                        {isPrimary ? 'Primary' : 'Make primary'}
                      </button>
                      <button
                        type="button"
                        aria-label={markedRemoved ? `Undo removing photo ${photoNumber}` : `Remove photo ${photoNumber}`}
                        onClick={() => form.setData('remove_image_ids', markedRemoved
                          ? form.data.remove_image_ids.filter((id) => id !== img.id)
                          : [...form.data.remove_image_ids, img.id])}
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
        <label className="admin-checkbox-field admin-field--wide"><input type="checkbox" checked={form.data.is_service} onChange={(event) => form.setData('is_service', event.target.checked)} /><span><strong>Bookable campus service</strong><small>Allows buyers to request a date and time slot (e.g. tutoring, hair, laundry, repairs).</small></span></label>
        {form.data.is_service && (
          <label className="admin-field">Service duration (minutes)<input type="number" min="5" max="1440" value={form.data.service_duration_minutes} onChange={(e) => form.setData('service_duration_minutes', e.target.value)} /></label>
        )}
        {(canUsePreorder ?? billingTier === 'paid') ? (
          <>
            <label className="admin-checkbox-field admin-field--wide"><input type="checkbox" checked={form.data.is_preorder} onChange={(event) => form.setData('is_preorder', event.target.checked)} /><span><strong>Pre-order listing</strong><small>Let buyers pre-order before stock arrives and show an expected release date.</small></span></label>
            {form.data.is_preorder && (
              <label className="admin-field admin-field--wide">Expected release / fulfillment date<input type="date" value={form.data.preorder_date} onChange={(e) => form.setData('preorder_date', e.target.value)} />{form.errors.preorder_date && <small className="admin-field-error">{form.errors.preorder_date}</small>}</label>
            )}
          </>
        ) : (
          <div className="seller-listing-notice admin-field--wide"><span><strong>Pre-order listings (Pro feature)</strong><small>Upgrade to Shop Pro to accept pre-orders with release dates.</small></span><button type="button" className="admin-button admin-button--outline" onClick={() => router.get(`/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`)}>Upgrade</button></div>
        )}
        <label className="admin-checkbox-field admin-field--wide"><input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} /><span><strong>Show this product in my store</strong><small>You can pause it later without deleting the listing.</small></span></label>
        <div className="admin-form-actions admin-field--wide"><button type="button" className="admin-button admin-button--outline" onClick={() => setModalOpen(false)}>Cancel</button><button type="submit" className="admin-button admin-button--primary" disabled={form.processing || preparingImages}>{preparingImages ? 'Preparing photos…' : form.processing ? 'Saving…' : editing ? 'Save changes' : 'Add product'}</button></div>
      </form>
    </AccessibleDialog>

    <AccessibleDialog
      open={importModalOpen}
      onClose={() => setImportModalOpen(false)}
      ariaLabel="Import products from CSV"
    >
      <div className="admin-dialog-heading">
        <div>
          <span className="admin-eyebrow">BULK CATALOG IMPORT</span>
          <h2>Import products via CSV</h2>
        </div>
        <button type="button" className="admin-dialog-close" onClick={() => setImportModalOpen(false)} aria-label="Close">×</button>
      </div>
      <p style={{ marginTop: 0, fontSize: 13.5, color: '#55665d' }}>
        Upload a CSV file to create new products or update existing ones (matched by <code>slug</code>). Required columns: <code>name</code>, <code>price</code>.
      </p>
      <p style={{ marginTop: 0 }}>
        <a className="text-link" href={`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/template.csv`}>
          Download sample CSV template ↗
        </a>
      </p>
      <form
        className="admin-form-grid"
        onSubmit={(e) => {
          e.preventDefault();
          importForm.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/import-csv`, {
            forceFormData: true,
            onSuccess: () => {
              setImportModalOpen(false);
              importForm.reset();
            },
          });
        }}
      >
        <label className="admin-field admin-field--wide">
          CSV file (max 2MB, up to 500 rows)
          <input
            type="file"
            accept=".csv,text/csv,text/plain"
            required
            onChange={(e) => importForm.setData('csv_file', e.target.files?.[0] ?? null)}
          />
          {importForm.errors.csv_file && <small className="admin-field-error">{importForm.errors.csv_file}</small>}
        </label>
        <div className="admin-form-actions admin-field--wide">
          <button type="button" className="admin-button admin-button--outline" onClick={() => setImportModalOpen(false)}>Cancel</button>
          <button type="submit" className="admin-button admin-button--primary" disabled={importForm.processing || !importForm.data.csv_file}>
            {importForm.processing ? 'Importing…' : 'Upload & import'}
          </button>
        </div>
      </form>
    </AccessibleDialog>

    <AccessibleDialog
      open={qrProduct !== null}
      onClose={() => setQrProduct(null)}
      ariaLabel={qrProduct ? `QR code for ${qrProduct.name}` : 'Product QR code'}
    >
      <div className="admin-dialog-heading">
        <div>
          <span className="admin-eyebrow">PRODUCT QR CODE</span>
          <h2>{qrProduct?.name}</h2>
        </div>
        <button type="button" className="admin-dialog-close" onClick={() => setQrProduct(null)} aria-label="Close">×</button>
      </div>
      {qrProduct && (
        qrEnabled ? (
          <>
            <ShareQrCard
              eyebrow={qrProduct.subcategory || activeStore.name}
              title={qrProduct.name}
              meta={`${formatNaira(qrProduct.price)} · ${qrProduct.stock} in stock`}
              description="Download this product's QR poster or copy its direct link to share on WhatsApp, flyers, or hostel boards."
              url={productHref(activeStore.slug, qrProduct.slug, isUnpublished)}
              fileSlug={`${activeStore.slug}-${qrProduct.slug}`}
            />
            <div className="share-qr-dialog-footer">
              <Link className="text-link" href={`/seller-admin/qr-codes?store=${encodeURIComponent(activeStore.slug)}`}>
                Open all QR codes <Icon name="arrow-right" size={14} />
              </Link>
            </div>
          </>
        ) : (
          <div className="admin-empty-state">
            <span><Icon name="lock" size={22} /></span>
            <h3>QR code posters are a Shop Pro feature</h3>
            <p>Upgrade {activeStore.name} to Shop Pro to generate downloadable QR code posters for your shop and every product.</p>
            <Link className="admin-button admin-button--primary" href={`/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`}>
              <Icon name="sparkles" size={16} />Upgrade to Shop Pro
            </Link>
          </div>
        )
      )}
    </AccessibleDialog>
  </AdminLayout>;
}
