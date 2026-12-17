import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import AccessibleDialog from '../../Components/AccessibleDialog';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import { formatNaira } from '../../lib/format';
import type { PaginatedData } from '../../types';

type CouponRow = {
  id: number;
  storeId: number;
  storeName: string;
  storeSlug: string;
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
  badges: AdminBadges;
  search: string;
  statusFilter: string;
  typeFilter: string;
  storeOptions: { id: number; name: string; slug: string }[];
  coupons: PaginatedData<CouponRow>;
};

export default function Coupons({ badges, coupons, search, statusFilter, typeFilter, storeOptions }: Props) {
  const [query, setQuery] = useState(search);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<CouponRow | null>(null);

  const form = useForm({
    store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
    code: '',
    type: 'percentage' as 'percentage' | 'fixed',
    value: '10',
    min_order_amount: '',
    max_discount_amount: '',
    max_uses: '',
    starts_at: '',
    expires_at: '',
    is_active: true,
  });

  function openCreate() {
    setEditing(null);
    form.clearErrors();
    form.setData({
      store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
      code: '',
      type: 'percentage',
      value: '10',
      min_order_amount: '',
      max_discount_amount: '',
      max_uses: '',
      starts_at: '',
      expires_at: '',
      is_active: true,
    });
    setModalOpen(true);
  }

  function openEdit(c: CouponRow) {
    setEditing(c);
    form.clearErrors();
    form.setData({
      store_id: String(c.storeId),
      code: c.code,
      type: c.type,
      value: String(c.value),
      min_order_amount: c.minOrderAmount !== null ? String(c.minOrderAmount) : '',
      max_discount_amount: c.maxDiscountAmount !== null ? String(c.maxDiscountAmount) : '',
      max_uses: c.maxUses !== null ? String(c.maxUses) : '',
      starts_at: c.startsAt ?? '',
      expires_at: c.expiresAt ?? '',
      is_active: c.isActive,
    });
    setModalOpen(true);
  }

  function submitForm(e: FormEvent) {
    e.preventDefault();
    if (editing) {
      form.put(`/admin/coupons/${editing.id}`, {
        preserveScroll: true,
        onSuccess: () => { setModalOpen(false); setEditing(null); },
      });
    } else {
      form.post('/admin/coupons', {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
      });
    }
  }

  return (
    <PlatformAdminLayout title="Promo coupons" active="coupons" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'active', 'inactive'].map((st) => (
              <button key={st} type="button" className={statusFilter === st ? 'is-active' : ''} onClick={() => router.get('/admin/coupons', { q: query || undefined, status: st, type: typeFilter }, { preserveState: true, replace: true })}>
                {st}
              </button>
            ))}
            {['all', 'percentage', 'fixed'].map((tp) => (
              <button key={tp} type="button" className={typeFilter === tp ? 'is-active' : ''} onClick={() => router.get('/admin/coupons', { q: query || undefined, status: statusFilter, type: tp }, { preserveState: true, replace: true })}>
                {tp === 'all' ? 'All types' : tp}
              </button>
            ))}
          </div>
          <div className="platform-inline-actions">
            <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); router.get('/admin/coupons', { q: query || undefined, status: statusFilter, type: typeFilter }, { preserveState: true, replace: true }); }}>
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search code or shop" />
            </form>
            <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>+ Create coupon</button>
          </div>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Promo coupons</caption>
            <thead>
              <tr><th scope="col">Code</th><th scope="col">Shop</th><th scope="col">Discount</th><th scope="col">Usage</th><th scope="col">Status</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {coupons.data.map((c) => (
                <tr key={c.id}>
                  <td><strong>{c.code}</strong><small>{c.expiresAt ? `Expires ${c.expiresAt}` : 'No expiry'}</small></td>
                  <td>{c.storeName}</td>
                  <td>{c.type === 'percentage' ? `${c.value}%` : formatNaira(c.value)}</td>
                  <td>{c.usedCount}{c.maxUses ? ` / ${c.maxUses}` : ' uses'}</td>
                  <td><span className={`admin-tag ${c.isActive ? 'admin-tag--live' : 'admin-tag--draft'}`}>{c.isActive ? 'Active' : 'Paused'}</span></td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Edit coupon ${c.code}`} onClick={() => openEdit(c)}>Edit</button>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Delete coupon ${c.code}`} onClick={() => { if (window.confirm(`Delete coupon "${c.code}"?`)) router.delete(`/admin/coupons/${c.id}`, { preserveScroll: true }); }}>Delete</button>
                    </div>
                  </td>
                </tr>
              ))}
              {coupons.data.length === 0 && (
                <tr>
                  <td colSpan={6} className="text-center py-8 text-slate-500">
                    {search || statusFilter !== 'all' || typeFilter !== 'all'
                      ? 'No promo coupons match the current filter.'
                      : 'No promo coupons have been created yet. Click "+ Create coupon" to add one.'}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        <PaginationControls pagination={coupons} label="coupons" />
      </section>

      <AccessibleDialog open={modalOpen} onClose={() => setModalOpen(false)} ariaLabel={editing ? 'Edit coupon' : 'Create coupon'}>
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">COUPON CRUD</span><h2>{editing ? `Edit ${editing.code}` : 'Create coupon'}</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setModalOpen(false)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitForm} className="admin-form-grid">
              {!editing && (
                <label className="admin-field admin-field--wide">Shop<select value={form.data.store_id} onChange={(e) => form.setData('store_id', e.target.value)} required>{storeOptions.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></label>
              )}
              <label className="admin-field">Code<input value={form.data.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} required maxLength={40} />{form.errors.code && <small className="admin-field-error">{form.errors.code}</small>}</label>
              <label className="admin-field">Type<select value={form.data.type} onChange={(e) => form.setData('type', e.target.value as 'percentage' | 'fixed')}><option value="percentage">percentage (%)</option><option value="fixed">fixed (₦)</option></select></label>
              <label className="admin-field">Value<input type="number" step="0.01" min="0.01" value={form.data.value} onChange={(e) => form.setData('value', e.target.value)} required />{form.errors.value && <small className="admin-field-error">{form.errors.value}</small>}</label>
              <label className="admin-field">Min order (₦)<input type="number" step="0.01" min="0" value={form.data.min_order_amount} onChange={(e) => form.setData('min_order_amount', e.target.value)} /></label>
              <label className="admin-field">Max uses<input type="number" min="1" value={form.data.max_uses} onChange={(e) => form.setData('max_uses', e.target.value)} /></label>
              <label className="admin-field">Expires on<input type="date" value={form.data.expires_at} onChange={(e) => form.setData('expires_at', e.target.value)} /></label>
              <label className="admin-checkbox-field admin-field--wide"><input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} /><span><strong>Active</strong></span></label>
              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setModalOpen(false)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>Save coupon</button>
              </div>
            </form>
      </AccessibleDialog>
    </PlatformAdminLayout>
  );
}
