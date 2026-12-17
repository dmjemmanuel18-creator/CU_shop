import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import { formatNaira } from '../../lib/format';
import type { PaginatedData } from '../../types';

type CouponRow = {
  id: number;
  code: string;
  type: 'percentage' | 'fixed';
  value: number;
  minOrderAmount: number | null;
  maxDiscountAmount: number | null;
  maxUses: number | null;
  usedCount: number;
  startsAt: string | null;
  expiresAt: string | null;
  isActive: boolean;
};

type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  coupons: PaginatedData<CouponRow>;
  search: string;
  statusFilter: string;
  typeFilter: string;
};

export default function Coupons({ activeStore, stores, coupons, search, statusFilter, typeFilter }: Props) {
  const [query, setQuery] = useState(search);
  const form = useForm({
    code: '',
    type: 'percentage' as 'percentage' | 'fixed',
    value: '10',
    min_order_amount: '',
    max_discount_amount: '',
    max_uses: '',
    expires_at: '',
  });

  function submit(event: FormEvent) {
    event.preventDefault();
    form.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/coupons`, {
      preserveScroll: true,
      onSuccess: () => form.reset('code', 'min_order_amount', 'max_discount_amount', 'max_uses', 'expires_at'),
    });
  }

  return (
    <AdminLayout title="Promo codes" active="coupons" stores={stores} activeStore={activeStore}>
      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">PROMOTIONS &amp; DISCOUNTS</span>
            <h2>Create a promo code for {activeStore.name}</h2>
          </div>
        </div>

        <form onSubmit={submit} className="admin-form-grid">
          <label className="admin-field">
            Code
            <input
              value={form.data.code}
              onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
              placeholder="e.g. WELCOME10"
              required
            />
            {form.errors.code && <small className="admin-field-error">{form.errors.code}</small>}
          </label>
          <label className="admin-field">
            Discount type
            <select value={form.data.type} onChange={(e) => form.setData('type', e.target.value as 'percentage' | 'fixed')}>
              <option value="percentage">Percentage (%)</option>
              <option value="fixed">Fixed amount (₦)</option>
            </select>
          </label>
          <label className="admin-field">
            Discount value
            <input
              type="number"
              min="0.01"
              step="0.01"
              value={form.data.value}
              onChange={(e) => form.setData('value', e.target.value)}
              required
            />
            {form.errors.value && <small className="admin-field-error">{form.errors.value}</small>}
          </label>
          <label className="admin-field">
            Min. subtotal (₦, optional)
            <input
              type="number"
              min="0"
              step="100"
              value={form.data.min_order_amount}
              onChange={(e) => form.setData('min_order_amount', e.target.value)}
              placeholder="Optional"
            />
          </label>
          <label className="admin-field">
            Max discount cap (₦, optional)
            <input
              type="number"
              min="1"
              step="100"
              value={form.data.max_discount_amount}
              onChange={(e) => form.setData('max_discount_amount', e.target.value)}
              placeholder="For % codes"
            />
          </label>
          <label className="admin-field">
            Max uses (optional)
            <input
              type="number"
              min="1"
              value={form.data.max_uses}
              onChange={(e) => form.setData('max_uses', e.target.value)}
              placeholder="Unlimited"
            />
          </label>
          <label className="admin-field">
            Expires at (optional)
            <input
              type="datetime-local"
              value={form.data.expires_at}
              onChange={(e) => form.setData('expires_at', e.target.value)}
            />
          </label>
          <div className="admin-form-actions">
            <button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>
              {form.processing ? 'Saving…' : 'Create promo code'}
            </button>
          </div>
        </form>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">ACTIVE &amp; SAVED CODES</span>
            <h2>Store promo codes ({coupons.total})</h2>
          </div>
        </div>

        <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
          <div className="admin-filter-tabs">
            {['all', 'active', 'inactive'].map((st) => (
              <button
                key={st}
                type="button"
                className={statusFilter === st ? 'is-active' : ''}
                onClick={() => router.get('/seller-admin/coupons', { store: activeStore.slug, q: query || undefined, status: st, type: typeFilter }, { preserveState: true, preserveScroll: true })}
              >
                {st}
              </button>
            ))}
            {['all', 'percentage', 'fixed'].map((tp) => (
              <button
                key={tp}
                type="button"
                className={typeFilter === tp ? 'is-active' : ''}
                onClick={() => router.get('/seller-admin/coupons', { store: activeStore.slug, q: query || undefined, status: statusFilter, type: tp }, { preserveState: true, preserveScroll: true })}
              >
                {tp === 'all' ? 'All types' : tp}
              </button>
            ))}
          </div>
          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              router.get('/seller-admin/coupons', { store: activeStore.slug, q: query || undefined, status: statusFilter, type: typeFilter }, { preserveState: true, preserveScroll: true });
            }}
          >
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search promo code" />
          </form>
        </div>

        {coupons.data.length === 0 ? (
          <div className="admin-empty-state">
            <h3>{search || statusFilter !== 'all' || typeFilter !== 'all' ? 'No promo codes match' : 'No promo codes yet'}</h3>
            <p>{search || statusFilter !== 'all' || typeFilter !== 'all' ? 'Try another search or filter.' : 'Create a percentage or fixed Naira discount code above for buyers to enter at checkout.'}</p>
          </div>
        ) : (
          <>
          <div className="admin-table-wrap">
            <table className="admin-table">
              <caption className="sr-only">Store promo coupons</caption>
              <thead>
                <tr>
                  <th scope="col">Code</th>
                  <th scope="col">Discount</th>
                  <th scope="col">Conditions</th>
                  <th scope="col">Usage</th>
                  <th scope="col">Status</th>
                  <th scope="col" className="is-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                {coupons.data.map((coupon) => (
                  <tr key={coupon.id}>
                    <td><strong>{coupon.code}</strong></td>
                    <td>{coupon.type === 'percentage' ? `${coupon.value}% off` : formatNaira(coupon.value)}</td>
                    <td>
                      <small>
                        {coupon.minOrderAmount ? `Min ${formatNaira(coupon.minOrderAmount)}` : 'No minimum'}
                        {coupon.maxDiscountAmount ? ` · Cap ${formatNaira(coupon.maxDiscountAmount)}` : ''}
                        {coupon.expiresAt ? ` · Ends ${new Date(coupon.expiresAt).toLocaleDateString('en-NG')}` : ''}
                      </small>
                    </td>
                    <td>{coupon.usedCount}{coupon.maxUses ? ` / ${coupon.maxUses}` : ''}</td>
                    <td>
                      <span className={`admin-tag ${coupon.isActive ? 'admin-tag--live' : 'admin-tag--draft'}`}>
                        {coupon.isActive ? 'Active' : 'Paused'}
                      </span>
                    </td>
                    <td className="is-right">
                      <div className="platform-inline-actions">
                        <button
                          type="button"
                          className="admin-button admin-button--outline"
                          aria-label={`${coupon.isActive ? 'Pause' : 'Activate'} coupon ${coupon.code}`}
                          onClick={() => router.patch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/coupons/${coupon.id}/toggle`)}
                        >
                          {coupon.isActive ? 'Pause' : 'Activate'}
                        </button>
                        <button
                          type="button"
                          className="admin-button admin-button--outline"
                          aria-label={`Delete coupon ${coupon.code}`}
                          onClick={() => router.delete(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/coupons/${coupon.id}`)}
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
          <PaginationControls pagination={coupons} label="promo codes" />
          </>
        )}
      </section>
    </AdminLayout>
  );
}
