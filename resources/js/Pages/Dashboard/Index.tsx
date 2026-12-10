import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira } from '../../lib/format';

interface DashboardStore {
  id: number;
  name: string;
  slug: string;
  tagline?: string | null;
  subcategories?: string[];
}

interface DashboardProduct {
  id: number;
  name: string;
  description: string | null;
  subcategory: string | null;
  price: number;
  stock: number;
  imageUrl: string | null;
  active: boolean;
}

interface DashboardProps {
  stores: DashboardStore[];
  activeStore: DashboardStore;
  products: DashboardProduct[];
  recentOrdersCount: number;
}

export default function Index({ stores, activeStore, products, recentOrdersCount }: DashboardProps) {
  const form = useForm({
    name: '',
    description: '',
    subcategory: '',
    price: '',
    stock: '1',
    image: null as File | null,
  });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    form.post(`/dashboard/stores/${encodeURIComponent(activeStore.slug)}/products`);
  }

  function renderSubcategoryField(id: string) {
    if (!activeStore.subcategories?.length) return null;

    return <>
      <label className="dashboard-product-field" htmlFor={id}>Product category
        <select id={id} value={form.data.subcategory} onChange={(event) => form.setData('subcategory', event.target.value)}>
          <option value="">Uncategorized</option>
          {activeStore.subcategories.map((subcategory) => <option value={subcategory} key={subcategory}>{subcategory}</option>)}
        </select>
      </label>
      {form.errors.subcategory && <small className="field-error">{form.errors.subcategory}</small>}
    </>;
  }

  return (
    <SiteLayout title="Seller dashboard" headerVariant="dashboard">
      <section className="seller-dashboard-page">
        <div className="seller-dashboard-shell">
          <div className="seller-dashboard-heading">
            <div><span className="eyebrow">SELLER DASHBOARD</span><h1>Welcome to {activeStore.name}</h1><p>{activeStore.tagline || 'Your campus shop is ready for its next find.'}</p></div>
            <Link className="button button-outline" href={`/${encodeURIComponent(activeStore.slug)}`}><Icon name="store" size={15} />View shop</Link>
          </div>

          {stores.length > 1 && <nav className="seller-dashboard-stores" aria-label="Your shops">{stores.map((store) => <Link className={store.slug === activeStore.slug ? 'is-current' : ''} href={`/dashboard?store=${encodeURIComponent(store.slug)}`} key={store.id}>{store.name}</Link>)}</nav>}

          {products.length === 0 ? <div className="first-product-layout">
            <div className="first-product-prompt"><span className="dashboard-prompt-icon"><Icon name="package" size={22} /></span><span className="eyebrow">YOUR SHOP IS LIVE</span><h2>Add your first product</h2><p>Give buyers something to discover. Add the first item to your catalog and your shop is ready to share.</p><div className="dashboard-next-step"><b><span>01</span> Your next step</b><span>Add a name, price, and available stock. You can edit the listing at any time.</span></div></div>
            <form className="dashboard-product-form dashboard-product-form-first" onSubmit={submit}>
              <div className="dashboard-product-form-heading"><div><span className="eyebrow">ADD TO YOUR CATALOG</span><h3>Product details</h3></div><span className="dashboard-product-step">01</span></div>
              {form.hasErrors && <div className="form-alert" role="alert">Please check the product details below.</div>}
              <label className="dashboard-product-field" htmlFor="product-name">Product name<input id="product-name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} placeholder="e.g. Vintage CU varsity jacket" required /></label>
              {form.errors.name && <small className="field-error">{form.errors.name}</small>}
              <div className="dashboard-product-form-grid dashboard-first-product-pricing">
                <label htmlFor="product-price">Price in naira<input id="product-price" type="number" min="0.01" step="0.01" value={form.data.price} onChange={(event) => form.setData('price', event.target.value)} placeholder="₦ 2,500" required /></label>
                <label htmlFor="product-stock">Available stock<input id="product-stock" type="number" min="0" step="1" value={form.data.stock} onChange={(event) => form.setData('stock', event.target.value)} placeholder="1" required /></label>
              </div>
              {form.errors.price && <small className="field-error">{form.errors.price}</small>}
              {form.errors.stock && <small className="field-error">{form.errors.stock}</small>}
              {renderSubcategoryField('product-subcategory-first')}
              <label className="dashboard-product-field" htmlFor="product-description">Description <span>(optional)</span><textarea id="product-description" rows={3} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} placeholder="A few details to help students choose." /></label>
              <label className="dashboard-product-image-field" htmlFor="product-image"><span><b>Product photo <small>(optional)</small></b><small>Choose a clear image to help students see what you’re selling.</small></span><input id="product-image" type="file" accept="image/*" onChange={(event) => form.setData('image', event.currentTarget.files?.[0] ?? null)} /></label>
              {form.errors.image && <small className="field-error">{form.errors.image}</small>}
              <button className="button button-dark auth-submit" type="submit" disabled={form.processing}>{form.processing ? 'Adding product…' : 'Add product'} <Icon name="arrow-right" size={15} /></button>
            </form>
          </div> : <>
            <div className="dashboard-stat-row"><div><span>Products</span><b>{products.length}</b></div><div><span>In stock</span><b>{products.filter((product) => product.stock > 0 && product.active).length}</b></div><div><span>Orders</span><b>{recentOrdersCount}</b></div></div>
            <div className="dashboard-section-heading"><div><span className="eyebrow">YOUR CATALOG</span><h2>Products</h2></div><a href="#add-product" className="text-link">Add another product <Icon name="arrow-right" size={13} /></a></div>
            <div className="dashboard-product-list">{products.map((product) => <article key={product.id}><div className="dashboard-product-thumb"><img src={product.imageUrl || '/images/product-placeholder.svg'} alt={product.imageUrl ? '' : `Product placeholder for ${product.name}`} onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/product-placeholder.svg'; }} /></div><div className="dashboard-product-copy"><b>{product.name}</b><small>{product.subcategory ? `${product.subcategory} · ` : ''}{product.description || (product.stock > 0 ? `${product.stock} available` : 'Out of stock')}</small></div><strong>{formatNaira(product.price)}</strong></article>)}</div>
            <form id="add-product" className="dashboard-product-form dashboard-product-form-inline" onSubmit={submit}>
              <h3>Add a product</h3>
              <div className="dashboard-product-form-grid"><label>Product name<input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required /></label><label>Price (₦)<input type="number" min="0.01" step="0.01" value={form.data.price} onChange={(event) => form.setData('price', event.target.value)} required /></label><label>Stock<input type="number" min="0" value={form.data.stock} onChange={(event) => form.setData('stock', event.target.value)} required /></label></div>
              {renderSubcategoryField('product-subcategory-inline')}
              {form.hasErrors && <div className="form-alert" role="alert">Please check the product details.</div>}
              <label>Description<textarea rows={2} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} /></label>
              <button className="button button-dark" type="submit" disabled={form.processing}>{form.processing ? 'Adding…' : 'Add product'} <Icon name="arrow-right" size={14} /></button>
            </form>
          </>}
        </div>
      </section>
    </SiteLayout>
  );
}
