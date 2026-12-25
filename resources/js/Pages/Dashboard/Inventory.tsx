import { Fragment, useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { router } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import type { PaginatedData } from '../../types';

type VariantRow = {
  id: number;
  name: string;
  sku: string | null;
  size: string | null;
  color: string | null;
  stock: number;
  lowStockThreshold: number;
  active: boolean;
};

type InventoryItem = {
  id: number;
  name: string;
  stock: number;
  lowStockThreshold: number;
  active: boolean;
  imageUrl: string | null;
  variants: VariantRow[];
};

type AlertRow = {
  productId: number;
  variantId: number | null;
  name: string;
  stock: number;
  threshold: number;
};

type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  filter: string;
  search: string;
  items: PaginatedData<InventoryItem>;
  lowStockAlerts: AlertRow[];
};

export default function Inventory({ activeStore, stores, filter, search, items, lowStockAlerts }: Props) {
  const [query, setQuery] = useState(search);
  const [productStock, setProductStock] = useState<Record<number, { stock: number; threshold: number }>>(() =>
    Object.fromEntries(items.data.map((item) => [item.id, { stock: item.stock, threshold: item.lowStockThreshold }])),
  );
  const [variantStock, setVariantStock] = useState<Record<number, { stock: number; threshold: number }>>(() =>
    Object.fromEntries(
      items.data.flatMap((item) => item.variants.map((v) => [v.id, { stock: v.stock, threshold: v.lowStockThreshold }])),
    ),
  );
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setProductStock(Object.fromEntries(items.data.map((item) => [item.id, { stock: item.stock, threshold: item.lowStockThreshold }])));
    setVariantStock(Object.fromEntries(items.data.flatMap((item) => item.variants.map((v) => [v.id, { stock: v.stock, threshold: v.lowStockThreshold }]))));
  }, [items]);

  function saveBulk(event: FormEvent) {
    event.preventDefault();
    setSaving(true);
    router.post(
      `/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/inventory/bulk`,
      {
        products: Object.entries(productStock).map(([id, val]) => ({
          id: Number(id),
          stock: val.stock,
          low_stock_threshold: val.threshold,
        })),
        variants: Object.entries(variantStock).map(([id, val]) => ({
          id: Number(id),
          stock: val.stock,
          low_stock_threshold: val.threshold,
        })),
      },
      {
        preserveScroll: true,
        onFinish: () => setSaving(false),
      },
    );
  }

  const navigateFilter = (nextFilter: string, nextQuery = query) =>
    router.get('/seller-admin/inventory', { store: activeStore.slug, filter: nextFilter, q: nextQuery || undefined }, { preserveState: true, replace: true });

  return (
    <AdminLayout title="Inventory" active="inventory" stores={stores} activeStore={activeStore}>
      {lowStockAlerts.length > 0 && (
        <div className="seller-listing-notice is-full" role="status">
          <span>
            <strong>{lowStockAlerts.length} low-stock {lowStockAlerts.length === 1 ? 'item' : 'items'}</strong>
            <small>{lowStockAlerts.map((a) => `${a.name} (${a.stock})`).slice(0, 4).join(' · ')}</small>
          </span>
          <button type="button" className="admin-button admin-button--outline" onClick={() => navigateFilter('low_stock')}>
            Show low stock
          </button>
        </div>
      )}

      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            <button type="button" className={filter === 'all' ? 'is-active' : ''} onClick={() => navigateFilter('all')}>All items</button>
            <button type="button" className={filter === 'low_stock' ? 'is-active' : ''} onClick={() => navigateFilter('low_stock')}>Low stock ({lowStockAlerts.length})</button>
          </div>
          <div className="platform-inline-actions">
            <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); navigateFilter(filter, query); }}>
              <Icon name="search" size={17} />
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search product or variant" />
            </form>
            <button type="button" className="admin-button admin-button--primary" onClick={saveBulk} disabled={saving}>
              {saving ? 'Saving…' : 'Save bulk inventory'}
            </button>
          </div>
        </div>

        {items.data.length === 0 ? (
          <div className="admin-empty-state">
            <span><Icon name="package" size={22} /></span>
            <h3>No inventory items match</h3>
            <p>Add products or clear the low-stock filter.</p>
          </div>
        ) : (
          <>
            <form onSubmit={saveBulk} className="admin-table-wrap">
              <table className="admin-table">
                <caption className="sr-only">Product and variant inventory levels</caption>
                <thead>
                  <tr>
                    <th scope="col">Product / Variant</th>
                    <th scope="col">Stock</th>
                    <th scope="col">Low-stock alert threshold</th>
                    <th scope="col">Status</th>
                  </tr>
                </thead>
                <tbody>
                  {items.data.map((item) => {
                  const hasVariants = item.variants.length > 0;
                  const state = productStock[item.id] ?? { stock: item.stock, threshold: item.lowStockThreshold };

                  return (
                    <Fragment key={item.id}>
                      <tr key={`p-${item.id}`}>
                        <td>
                          <strong>{item.name}</strong>
                          <small>{hasVariants ? `${item.variants.length} variants (auto-summed)` : 'Simple product'}</small>
                        </td>
                        <td>
                          <input
                            type="number"
                            min={0}
                            disabled={hasVariants}
                            aria-label={`Stock for ${item.name}`}
                            value={state.stock}
                            onChange={(e) => setProductStock((prev) => ({ ...prev, [item.id]: { ...state, stock: Number(e.target.value) } }))}
                            className="admin-inventory-input"
                          />
                        </td>
                        <td>
                          <input
                            type="number"
                            min={0}
                            aria-label={`Low-stock threshold for ${item.name}`}
                            value={state.threshold}
                            onChange={(e) => setProductStock((prev) => ({ ...prev, [item.id]: { ...state, threshold: Number(e.target.value) } }))}
                            className="admin-inventory-input"
                          />
                        </td>
                        <td>
                          <span className={`admin-tag ${state.stock <= state.threshold ? 'admin-tag--pending' : 'admin-tag--live'}`}>
                            {state.stock <= state.threshold ? 'Low stock' : 'Healthy'}
                          </span>
                        </td>
                      </tr>
                      {item.variants.map((variant) => {
                        const vState = variantStock[variant.id] ?? { stock: variant.stock, threshold: variant.lowStockThreshold };
                        return (
                          <tr key={`v-${variant.id}`}>
                            <td className="admin-inventory-variant-cell">
                              <strong>↳ {variant.name}</strong>
                              <small>{[variant.size, variant.color, variant.sku].filter(Boolean).join(' · ') || 'Variant'}</small>
                            </td>
                            <td>
                              <input
                                type="number"
                                min={0}
                                aria-label={`Stock for ${item.name} - ${variant.name}`}
                                value={vState.stock}
                                onChange={(e) => setVariantStock((prev) => ({ ...prev, [variant.id]: { ...vState, stock: Number(e.target.value) } }))}
                                className="admin-inventory-input"
                              />
                            </td>
                            <td>
                              <input
                                type="number"
                                min={0}
                                aria-label={`Low-stock threshold for ${item.name} - ${variant.name}`}
                                value={vState.threshold}
                                onChange={(e) => setVariantStock((prev) => ({ ...prev, [variant.id]: { ...vState, threshold: Number(e.target.value) } }))}
                                className="admin-inventory-input"
                              />
                            </td>
                            <td>
                              <span className={`admin-tag ${vState.stock <= vState.threshold ? 'admin-tag--pending' : 'admin-tag--live'}`}>
                                {vState.stock <= vState.threshold ? 'Low stock' : 'Healthy'}
                              </span>
                            </td>
                          </tr>
                        );
                      })}
                    </Fragment>
                  );
                })}
              </tbody>
            </table>
          </form>
          <PaginationControls pagination={items} label="inventory items" />
          </>
        )}
      </section>
    </AdminLayout>
  );
}
