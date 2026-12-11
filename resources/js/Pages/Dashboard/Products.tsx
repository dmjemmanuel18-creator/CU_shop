import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import { formatNaira } from '../../lib/format';

type Product = { id: number; name: string; slug: string; description: string | null; subcategory: string | null; promoTag: string | null; price: number; stock: number; imageUrl: string | null; active: boolean };
type ProductData = { name: string; description: string; subcategory: string; promo_tag: string; price: string; stock: string; is_active: boolean; image: File | null; listing_limit?: string };
type Props = { activeStore: ActiveAdminStore; stores: AdminStore[]; products: Product[]; subcategories: string[]; billingTier: 'free' | 'paid'; listingLimit: number | null };

const initialData = (): ProductData => ({ name: '', description: '', subcategory: '', promo_tag: '', price: '', stock: '1', is_active: true, image: null });

export default function Products({ activeStore, stores, products, subcategories, billingTier, listingLimit }: Props) {
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Product | null>(null);
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState<'all' | 'active' | 'out'>('all');
  const form = useForm<ProductData>(initialData());
  const visibleProducts = useMemo(() => products.filter((item) => {
    const matchesText = `${item.name} ${item.description ?? ''} ${item.subcategory ?? ''}`.toLowerCase().includes(query.toLowerCase());
    return matchesText && (filter === 'all' || (filter === 'active' ? item.active : item.stock <= 0));
  }), [products, query, filter]);

  const openCreate = () => { setEditing(null); form.clearErrors(); form.setData(initialData()); setModalOpen(true); };
  const openEdit = (product: Product) => {
    setEditing(product); form.clearErrors(); form.setData({ name: product.name, description: product.description ?? '', subcategory: product.subcategory ?? '', promo_tag: product.promoTag ?? '', price: String(product.price), stock: String(product.stock), is_active: product.active, image: null }); setModalOpen(true);
  };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    const url = editing
      ? `/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/${editing.id}`
      : `/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products`;
    const options = { forceFormData: true, onSuccess: () => { setModalOpen(false); setEditing(null); form.reset(); }, onFinish: () => form.transform((data) => data) };
    if (editing) {
      form.transform((data) => ({ ...data, _method: 'put' }));
      form.post(url, options);
    } else form.post(url, options);
  };

  const listingLimitReached = listingLimit !== null && products.length >= listingLimit;

  return <AdminLayout title="Products" active="products" stores={stores} activeStore={activeStore} actions={<button className="admin-button admin-button--primary" onClick={openCreate} disabled={listingLimitReached}><Icon name="plus" size={17} />Add product</button>}>
    {listingLimit !== null && <div className={`seller-listing-notice${listingLimitReached ? ' is-full' : ''}`}><span><strong>{products.length} of {listingLimit} free listings used</strong><small>{listingLimitReached ? 'Upgrade to Pro to add unlimited products.' : `${listingLimit - products.length} listing${listingLimit - products.length === 1 ? '' : 's'} remaining on Free.`}</small>{form.errors.listing_limit && <small className="admin-field-error">{form.errors.listing_limit}</small>}</span>{listingLimitReached && <a className="admin-button admin-button--primary" href={`/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`}>Upgrade to Pro</a>}</div>}
    <section className="admin-stat-grid admin-stat-grid--compact"><article className="admin-stat-card"><span className="admin-stat-label">All products</span><strong>{products.length}</strong><small>In your catalog</small></article><article className="admin-stat-card"><span className="admin-stat-label">Active</span><strong>{products.filter((item) => item.active).length}</strong><small>Visible to buyers</small></article><article className="admin-stat-card"><span className="admin-stat-label">Out of stock</span><strong>{products.filter((item) => item.stock <= 0).length}</strong><small>Restock to sell again</small></article></section>
    <section className="admin-panel">
      <div className="admin-list-toolbar"><div className="admin-filter-tabs"><button className={filter === 'all' ? 'is-active' : ''} onClick={() => setFilter('all')}>All <small>{products.length}</small></button><button className={filter === 'active' ? 'is-active' : ''} onClick={() => setFilter('active')}>Active</button><button className={filter === 'out' ? 'is-active' : ''} onClick={() => setFilter('out')}>Out of stock</button></div><label className="admin-search-field"><Icon name="search" size={17} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search products" /></label></div>
      {visibleProducts.length ? <div className="admin-table-wrap"><table className="admin-table admin-product-table"><thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Inventory</th><th>Status</th><th aria-label="Actions" /></tr></thead><tbody>{visibleProducts.map((product) => <tr key={product.id}><td><div className="admin-product-name"><span className="admin-product-thumb">{product.imageUrl ? <img src={product.imageUrl} alt="" /> : <Icon name="box" size={19} />}</span><span><strong>{product.name}</strong><small>{product.description || 'No description'}</small></span></div></td><td>{product.subcategory || 'Uncategorized'}</td><td><strong>{formatNaira(product.price)}</strong></td><td><span className={product.stock <= 0 ? 'admin-stock-empty' : ''}>{product.stock} in stock</span></td><td><span className={`admin-tag ${product.active ? 'admin-tag--live' : 'admin-tag--draft'}`}>{product.active ? 'Active' : 'Paused'}</span></td><td><div className="admin-row-actions"><button aria-label={`Edit ${product.name}`} title="Edit" onClick={() => openEdit(product)}><span>✎</span></button><button aria-label={product.active ? `Pause ${product.name}` : `Activate ${product.name}`} title={product.active ? 'Pause product' : 'Activate product'} onClick={() => router.patch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/${product.id}/active`)}><span>{product.active ? 'Ⅱ' : '▶'}</span></button><button aria-label={`Delete ${product.name}`} title="Delete product" onClick={() => { if (window.confirm(`Delete “${product.name}”?`)) router.delete(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/products/${product.id}`); }}><span>×</span></button></div></td></tr>)}</tbody></table></div> : <div className="admin-empty-state"><span><Icon name="box" size={22} /></span><h3>{query || filter !== 'all' ? 'No products match' : 'Your catalog is ready for its first product'}</h3><p>{query || filter !== 'all' ? 'Try another search or filter.' : 'Add a product to start showing buyers what your shop offers.'}</p>{!query && filter === 'all' && <button className="admin-button admin-button--primary" onClick={openCreate} disabled={listingLimitReached}><Icon name="plus" size={16} />Add your first product</button>}</div>}
    </section>

    {modalOpen && <div className="admin-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setModalOpen(false); }}><section className="admin-form-dialog" role="dialog" aria-modal="true" aria-label={editing ? 'Edit product' : 'Add product'}>
      <div className="admin-dialog-heading"><div><span className="admin-eyebrow">PRODUCT CATALOG</span><h2>{editing ? 'Edit product' : 'Add a product'}</h2></div><button type="button" className="admin-dialog-close" onClick={() => setModalOpen(false)} aria-label="Close">×</button></div>
      <form onSubmit={submit} className="admin-form-grid">
        <label className="admin-field admin-field--wide">Product name<input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required maxLength={160} placeholder="e.g. Chicken wrap" />{form.errors.name && <small className="admin-field-error">{form.errors.name}</small>}</label>
        <label className="admin-field admin-field--wide">Description<textarea value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} rows={3} maxLength={1000} placeholder="What should buyers know?" />{form.errors.description && <small className="admin-field-error">{form.errors.description}</small>}</label>
        <label className="admin-field">Price (₦)<input type="number" min="0.01" step="0.01" value={form.data.price} onChange={(event) => form.setData('price', event.target.value)} required placeholder="0.00" />{form.errors.price && <small className="admin-field-error">{form.errors.price}</small>}</label>
        <label className="admin-field">Quantity in stock<input type="number" min="0" step="1" value={form.data.stock} onChange={(event) => form.setData('stock', event.target.value)} required />{form.errors.stock && <small className="admin-field-error">{form.errors.stock}</small>}</label>
        {subcategories.length > 0 && <label className="admin-field admin-field--wide">Category<select value={form.data.subcategory} onChange={(event) => form.setData('subcategory', event.target.value)}><option value="">Uncategorized</option>{subcategories.map((category) => <option key={category}>{category}</option>)}</select>{form.errors.subcategory && <small className="admin-field-error">{form.errors.subcategory}</small>}</label>}
        {billingTier === 'paid' && <label className="admin-field admin-field--wide">Promo tag (optional)<input value={form.data.promo_tag} onChange={(event) => form.setData('promo_tag', event.target.value)} maxLength={40} placeholder="e.g. New, Limited offer" />{form.errors.promo_tag && <small className="admin-field-error">{form.errors.promo_tag}</small>}</label>}
        <label className="admin-field admin-field--wide">Product image<span className="admin-file-upload"><Icon name="plus" size={17} /><span>{form.data.image?.name || 'Choose an image (optional)'}</span><input type="file" accept="image/png,image/jpeg,image/webp" onChange={(event) => form.setData('image', event.target.files?.[0] ?? null)} /></span>{form.errors.image && <small className="admin-field-error">{form.errors.image}</small>}</label>
        <label className="admin-checkbox-field admin-field--wide"><input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} /><span><strong>Show this product in my store</strong><small>You can pause it later without deleting the listing.</small></span></label>
        <div className="admin-form-actions admin-field--wide"><button type="button" className="admin-button admin-button--outline" onClick={() => setModalOpen(false)}>Cancel</button><button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>{form.processing ? 'Saving…' : editing ? 'Save changes' : 'Add product'}</button></div>
      </form>
    </section></div>}
  </AdminLayout>;
}
