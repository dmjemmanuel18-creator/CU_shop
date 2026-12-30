import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { PRODUCT_IMAGE_ACCEPT } from '../../lib/imageUpload';
import AccessibleDialog from '../../Components/AccessibleDialog';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import { formatNaira } from '../../lib/format';

type SpecDraft = { label: string; value: string };
type VariantDraft = { id?: number; name: string; size: string; color: string; price: string; stock: string; low_stock_threshold: string };

type ProductRow = {
  id: number;
  name: string;
  description: string | null;
  specifications: SpecDraft[];
  usefulInfo: string | null;
  category: string | null;
  subcategory: string | null;
  promoTag: string | null;
  price: number;
  stock: number;
  lowStockThreshold: number;
  isActive: boolean;
  isService: boolean;
  serviceDurationMinutes: number | null;
  requiresBookingSlot: boolean;
  isPreorder?: boolean;
  preorderDate?: string | null;
  moderationStatus: string;
  moderationReason: string | null;
  variantsCount: number;
  isStandalone: boolean;
  storeId: number | null;
  userId: number | null;
  storeName: string;
  storeSlug: string;
  variants: { id: number; name: string; size: string | null; color: string | null; price: number | null; stock: number; lowStockThreshold: number }[];
};

type Props = {
  badges: AdminBadges;
  search: string;
  moderationFilter: string;
  categories: string[];
  storeOptions: { id: number; name: string; slug: string; userId: number }[];
  vendorOptions: { id: number; name: string; email: string }[];
  products: { data: ProductRow[]; links: { url: string | null; label: string; active: boolean }[]; last_page: number };
};

export default function Catalog({ badges, products, search, moderationFilter, categories, storeOptions, vendorOptions }: Props) {
  const [query, setQuery] = useState(search);
  const [modal, setModal] = useState<{ product: ProductRow; status: 'approved' | 'flagged' | 'hidden' } | null>(null);
  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<ProductRow | null>(null);

  const form = useForm({
    listing_type: 'store' as 'store' | 'standalone',
    store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
    user_id: vendorOptions[0]?.id ? String(vendorOptions[0].id) : '',
    name: '',
    description: '',
    specifications: [] as SpecDraft[],
    useful_info: '',
    category: categories[0] ?? 'Apparel',
    subcategory: '',
    promo_tag: '',
    price: '',
    stock: '1',
    low_stock_threshold: '5',
    is_active: true,
    is_service: false,
    service_duration_minutes: '60',
    requires_booking_slot: true,
    is_preorder: false,
    preorder_date: '',
    moderation_status: 'approved' as 'approved' | 'flagged' | 'hidden',
    moderation_reason: '',
    image: null as File | null,
    variants: [] as VariantDraft[],
  });

  function filter(mod = moderationFilter, q = query) {
    router.get('/admin/catalog', { moderation: mod, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    filter();
  }

  function openCreate() {
    setEditing(null);
    form.clearErrors();
    form.setData({
      listing_type: storeOptions.length > 0 ? 'store' : 'standalone',
      store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
      user_id: vendorOptions[0]?.id ? String(vendorOptions[0].id) : '',
      name: '',
      description: '',
      specifications: [],
      useful_info: '',
      category: categories[0] ?? 'Apparel',
      subcategory: '',
      promo_tag: '',
      price: '',
      stock: '1',
      low_stock_threshold: '5',
      is_active: true,
      is_service: false,
      service_duration_minutes: '60',
      requires_booking_slot: true,
      is_preorder: false,
      preorder_date: '',
      moderation_status: 'approved',
      moderation_reason: '',
      image: null,
      variants: [],
    });
    setFormOpen(true);
  }

  function openEdit(product: ProductRow) {
    setEditing(product);
    form.clearErrors();
    form.setData({
      listing_type: product.isStandalone ? 'standalone' : 'store',
      store_id: product.storeId ? String(product.storeId) : '',
      user_id: product.userId ? String(product.userId) : '',
      name: product.name,
      description: product.description ?? '',
      specifications: product.specifications ?? [],
      useful_info: product.usefulInfo ?? '',
      category: product.category ?? (categories[0] ?? 'Apparel'),
      subcategory: product.subcategory ?? '',
      promo_tag: product.promoTag ?? '',
      price: String(product.price),
      stock: String(product.stock),
      low_stock_threshold: String(product.lowStockThreshold),
      is_active: product.isActive,
      is_service: product.isService,
      service_duration_minutes: String(product.serviceDurationMinutes ?? 60),
      requires_booking_slot: product.requiresBookingSlot,
      is_preorder: Boolean(product.isPreorder),
      preorder_date: product.preorderDate ?? '',
      moderation_status: (product.moderationStatus as 'approved' | 'flagged' | 'hidden') || 'approved',
      moderation_reason: product.moderationReason ?? '',
      image: null,
      variants: product.variants.map((v) => ({
        id: v.id,
        name: v.name,
        size: v.size ?? '',
        color: v.color ?? '',
        price: v.price !== null ? String(v.price) : '',
        stock: String(v.stock),
        low_stock_threshold: String(v.lowStockThreshold ?? 5),
      })),
    });
    setFormOpen(true);
  }

  function submitForm(e: FormEvent) {
    e.preventDefault();
    const url = editing ? `/admin/products/${editing.id}` : '/admin/products';
    const options = {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        setFormOpen(false);
        setEditing(null);
        form.reset();
      },
      onFinish: () => form.transform((d) => d),
    };
    if (editing) {
      form.transform((d) => ({ ...d, _method: 'put' }));
      form.post(url, options);
    } else {
      form.post(url, options);
    }
  }

  return (
    <PlatformAdminLayout title="Catalog & product CRUD" active="catalog" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'approved', 'flagged', 'hidden', 'low_stock'].map((m) => (
              <button key={m} type="button" className={moderationFilter === m ? 'is-active' : ''} onClick={() => filter(m)}>{m.replaceAll('_', ' ')}</button>
            ))}
          </div>
          <div className="platform-inline-actions">
            <form className="admin-search-field" onSubmit={submitSearch}>
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search products, stores, or sellers" />
            </form>
            <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>+ Create product</button>
          </div>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Marketplace product catalog</caption>
            <thead>
              <tr><th scope="col">Product</th><th scope="col">Seller</th><th scope="col">Price / Stock</th><th scope="col">Moderation</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {products.data.map((product) => (
                <tr key={product.id}>
                  <td><strong>{product.name}</strong><small>{product.variantsCount > 0 ? `${product.variantsCount} variants` : 'Simple listing'}</small></td>
                  <td>{product.storeName}</td>
                  <td><strong>{formatNaira(product.price)}</strong><small>{product.stock} in stock (alert ≤ {product.lowStockThreshold})</small></td>
                  <td>
                    <span className={`admin-tag ${product.moderationStatus === 'hidden' ? 'admin-tag--cancelled' : product.moderationStatus === 'flagged' ? 'admin-tag--pending' : 'admin-tag--live'}`}>
                      {product.moderationStatus}
                    </span>
                    {product.moderationReason && <small>{product.moderationReason}</small>}
                  </td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Edit ${product.name}`} onClick={() => openEdit(product)}>Edit</button>
                      {product.moderationStatus !== 'approved' && <button type="button" className="admin-button admin-button--outline" aria-label={`Approve ${product.name}`} onClick={() => setModal({ product, status: 'approved' })}>Approve</button>}
                      {product.moderationStatus !== 'flagged' && <button type="button" className="admin-button admin-button--outline" aria-label={`Flag ${product.name}`} onClick={() => setModal({ product, status: 'flagged' })}>Flag</button>}
                      {product.moderationStatus !== 'hidden' && <button type="button" className="admin-button admin-button--outline" aria-label={`Hide ${product.name}`} onClick={() => setModal({ product, status: 'hidden' })}>Hide</button>}
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Delete ${product.name}`}
                        onClick={() => {
                          if (window.confirm(`Delete product "${product.name}"?`)) {
                            router.delete(`/admin/products/${product.id}`, { preserveScroll: true });
                          }
                        }}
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

        {products.last_page > 1 && (
          <nav className="admin-pagination" aria-label="Catalog pages">
            {products.links.map((p, i) => <Link key={i} href={p.url ?? '#'} aria-current={p.active ? 'page' : undefined} className={`${p.active ? 'is-active' : ''}${p.url ? '' : ' is-disabled'}`}>{p.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}
          </nav>
        )}
      </section>

      <AccessibleDialog open={formOpen} onClose={() => setFormOpen(false)} ariaLabel={editing ? 'Edit product' : 'Create product'}>
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">PRODUCT CRUD</span><h2>{editing ? `Edit ${editing.name}` : 'Create product'}</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setFormOpen(false)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitForm} className="admin-form-grid">
              {!editing && (
                <>
                  <label className="admin-field">
                    Listing type
                    <select value={form.data.listing_type} onChange={(e) => form.setData('listing_type', e.target.value as 'store' | 'standalone')}>
                      <option value="store">Shop product</option>
                      <option value="standalone">Standalone (No shop)</option>
                    </select>
                  </label>
                  {form.data.listing_type === 'store' ? (
                    <label className="admin-field">
                      Shop
                      <select value={form.data.store_id} onChange={(e) => form.setData('store_id', e.target.value)} required>
                        {storeOptions.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                      </select>
                    </label>
                  ) : (
                    <label className="admin-field">
                      Seller account
                      <select value={form.data.user_id} onChange={(e) => form.setData('user_id', e.target.value)} required>
                        {vendorOptions.map((v) => <option key={v.id} value={v.id}>{v.name} ({v.email})</option>)}
                      </select>
                    </label>
                  )}
                </>
              )}

              <label className="admin-field admin-field--wide">Name<input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required /></label>
              <label className="admin-field">Price (₦)<input type="number" min="0.01" step="0.01" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} required /></label>
              <label className="admin-field">Stock<input type="number" min="0" value={form.data.stock} onChange={(e) => form.setData('stock', e.target.value)} required /></label>
              <label className="admin-field">Low stock threshold<input type="number" min="0" value={form.data.low_stock_threshold} onChange={(e) => form.setData('low_stock_threshold', e.target.value)} /></label>
              <label className="admin-field">Moderation<select value={form.data.moderation_status} onChange={(e) => form.setData('moderation_status', e.target.value as 'approved' | 'flagged' | 'hidden')}><option value="approved">approved</option><option value="flagged">flagged</option><option value="hidden">hidden</option></select></label>

              {form.data.listing_type === 'standalone' ? (
                <label className="admin-field">Category<select value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>{categories.map((c) => <option key={c} value={c}>{c}</option>)}</select></label>
              ) : (
                <label className="admin-field">Subcategory<input value={form.data.subcategory} onChange={(e) => form.setData('subcategory', e.target.value)} /></label>
              )}
              <label className="admin-field">Promo tag<input value={form.data.promo_tag} onChange={(e) => form.setData('promo_tag', e.target.value)} /></label>
              <label className="admin-field admin-field--wide">Description<textarea rows={2} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></label>
              <label className="admin-field admin-field--wide">Useful info<textarea rows={2} value={form.data.useful_info} onChange={(e) => form.setData('useful_info', e.target.value)} /></label>

              <div className="admin-field admin-field--wide">
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 }}>
                  <span>Specifications</span>
                  <button type="button" className="admin-text-link" onClick={() => form.setData('specifications', [...form.data.specifications, { label: '', value: '' }])}>+ Add spec</button>
                </div>
                {form.data.specifications.map((spec, idx) => (
                  <div key={idx} className="admin-spec-row">
                    <input placeholder="Label" value={spec.label} onChange={(e) => { const n = [...form.data.specifications]; n[idx] = { ...spec, label: e.target.value }; form.setData('specifications', n); }} />
                    <input placeholder="Value" value={spec.value} onChange={(e) => { const n = [...form.data.specifications]; n[idx] = { ...spec, value: e.target.value }; form.setData('specifications', n); }} />
                    <button type="button" className="admin-icon-button" onClick={() => form.setData('specifications', form.data.specifications.filter((_, i) => i !== idx))}>×</button>
                  </div>
                ))}
              </div>

              <div className="admin-field admin-field--wide">
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 }}>
                  <span>Variants</span>
                  <button type="button" className="admin-text-link" onClick={() => form.setData('variants', [...form.data.variants, { name: '', size: '', color: '', price: '', stock: '5', low_stock_threshold: '3' }])}>+ Add variant</button>
                </div>
                {form.data.variants.map((variant, idx) => (
                  <div key={idx} className="admin-variant-row">
                    <input placeholder="Name" value={variant.name} onChange={(e) => { const n = [...form.data.variants]; n[idx] = { ...variant, name: e.target.value }; form.setData('variants', n); }} required />
                    <input placeholder="Size" value={variant.size} onChange={(e) => { const n = [...form.data.variants]; n[idx] = { ...variant, size: e.target.value }; form.setData('variants', n); }} />
                    <input placeholder="Color" value={variant.color} onChange={(e) => { const n = [...form.data.variants]; n[idx] = { ...variant, color: e.target.value }; form.setData('variants', n); }} />
                    <input type="number" step="0.01" placeholder="Price" value={variant.price} onChange={(e) => { const n = [...form.data.variants]; n[idx] = { ...variant, price: e.target.value }; form.setData('variants', n); }} />
                    <input type="number" placeholder="Stock" value={variant.stock} onChange={(e) => { const n = [...form.data.variants]; n[idx] = { ...variant, stock: e.target.value }; form.setData('variants', n); }} required />
                    <button type="button" className="admin-icon-button" onClick={() => form.setData('variants', form.data.variants.filter((_, i) => i !== idx))}>×</button>
                  </div>
                ))}
              </div>

              <label className="admin-field admin-field--wide">Image upload<input type="file" accept={PRODUCT_IMAGE_ACCEPT} onChange={(e) => form.setData('image', e.target.files?.[0] ?? null)} /></label>
              <label className="admin-checkbox-field"><input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} /><span><strong>Active</strong></span></label>
              <label className="admin-checkbox-field"><input type="checkbox" checked={form.data.is_service} onChange={(e) => form.setData('is_service', e.target.checked)} /><span><strong>Bookable service</strong></span></label>
              <label className="admin-checkbox-field"><input type="checkbox" checked={form.data.is_preorder} onChange={(e) => form.setData('is_preorder', e.target.checked)} /><span><strong>Pre-order listing</strong></span></label>
              {form.data.is_preorder && (
                <label className="admin-field admin-field--wide">Pre-order release date<input type="date" value={form.data.preorder_date} onChange={(e) => form.setData('preorder_date', e.target.value)} /></label>
              )}

              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setFormOpen(false)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>Save product</button>
              </div>
            </form>
      </AccessibleDialog>

      <AdminReasonModal
        open={Boolean(modal)}
        title={modal ? `Mark "${modal.product.name}" as ${modal.status}` : ''}
        description="Hidden listings are deactivated and excluded from public storefronts and marketplace search."
        confirmLabel="Save moderation"
        onClose={() => setModal(null)}
        onConfirm={(reason) => {
          if (!modal) return;
          router.post(`/admin/products/${modal.product.id}/moderate`, {
            moderation_status: modal.status,
            reason,
          }, { preserveScroll: true, onSuccess: () => setModal(null) });
        }}
      />
    </PlatformAdminLayout>
  );
}
