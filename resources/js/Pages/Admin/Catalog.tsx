import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import { formatNaira } from '../../lib/format';

type ProductRow = {
  id: number;
  name: string;
  price: number;
  stock: number;
  lowStockThreshold: number;
  isActive: boolean;
  moderationStatus: string;
  moderationReason: string | null;
  variantsCount: number;
  storeName: string;
  storeSlug: string;
};

type Props = {
  badges: AdminBadges;
  search: string;
  moderationFilter: string;
  products: { data: ProductRow[]; links: { url: string | null; label: string; active: boolean }[]; last_page: number };
};

export default function Catalog({ badges, products, search, moderationFilter }: Props) {
  const [query, setQuery] = useState(search);
  const [modal, setModal] = useState<{ product: ProductRow; status: 'approved' | 'flagged' | 'hidden' } | null>(null);

  function filter(mod = moderationFilter, q = query) {
    router.get('/admin/catalog', { moderation: mod, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    filter();
  }

  return (
    <PlatformAdminLayout title="Catalog moderation" active="catalog" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'approved', 'flagged', 'hidden', 'low_stock'].map((m) => (
              <button key={m} type="button" className={moderationFilter === m ? 'is-active' : ''} onClick={() => filter(m)}>{m.replaceAll('_', ' ')}</button>
            ))}
          </div>
          <form className="admin-search-field" onSubmit={submitSearch}>
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search products or stores" />
          </form>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Product</th><th>Shop</th><th>Price / Stock</th><th>Moderation</th><th className="is-right">Actions</th></tr>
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
                    <div className="platform-inline-actions">
                      {product.moderationStatus !== 'approved' && <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ product, status: 'approved' })}>Approve</button>}
                      {product.moderationStatus !== 'flagged' && <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ product, status: 'flagged' })}>Flag</button>}
                      {product.moderationStatus !== 'hidden' && <button type="button" className="admin-button admin-button--primary" onClick={() => setModal({ product, status: 'hidden' })}>Hide</button>}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {products.last_page > 1 && (
          <nav className="admin-pagination">
            {products.links.map((p, i) => <Link key={i} href={p.url ?? '#'} className={`${p.active ? 'is-active' : ''}${p.url ? '' : ' is-disabled'}`}>{p.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}
          </nav>
        )}
      </section>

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
