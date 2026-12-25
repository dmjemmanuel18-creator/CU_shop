import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import AccessibleDialog from '../../Components/AccessibleDialog';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import type { PaginatedData } from '../../types';

type PlanBenefitRow = {
  id: number;
  key: string;
  name: string;
  description: string | null;
  valueType: 'boolean' | 'number' | 'text';
  freeValue: string | null;
  paidValue: string | null;
  sortOrder: number;
  isActive: boolean;
  isCustomized: boolean;
  isCore: boolean;
};

type OverrideRow = {
  id: number;
  storeId: number;
  storeName: string;
  storeSlug: string;
  storeTier: string;
  benefitId: number;
  benefitKey: string;
  benefitName: string;
  value: string;
  note: string | null;
  grantedBy: string;
  expiresAt: string | null;
  isExpired: boolean;
};

type StoreOption = {
  id: number;
  name: string;
  slug: string;
  billingTier: string;
};

type Props = {
  badges: AdminBadges;
  benefits: PaginatedData<PlanBenefitRow>;
  benefitOptions: { id: number; key: string; name: string; valueType: string }[];
  overrides: PaginatedData<OverrideRow>;
  stores: StoreOption[];
  search: string;
  valueTypeFilter: string;
  benefitStatusFilter: string;
  overrideStatusFilter: string;
};

export default function Benefits({ badges, benefits, benefitOptions, overrides, stores, search, valueTypeFilter, benefitStatusFilter, overrideStatusFilter }: Props) {
  const [query, setQuery] = useState(search);
  const [editing, setEditing] = useState<PlanBenefitRow | null>(null);
  const [deletingBenefit, setDeletingBenefit] = useState<PlanBenefitRow | null>(null);
  const [deletingOverride, setDeletingOverride] = useState<OverrideRow | null>(null);

  const createForm = useForm({
    key: '',
    name: '',
    description: '',
    value_type: 'boolean' as 'boolean' | 'number' | 'text',
    free_value: 'false',
    paid_value: 'true',
    sort_order: '20',
    is_active: true,
    reason: '',
  });

  const editForm = useForm({
    name: '',
    description: '',
    value_type: 'boolean' as 'boolean' | 'number' | 'text',
    free_value: '',
    paid_value: '',
    sort_order: '0',
    is_active: true,
    reason: '',
  });

  const overrideForm = useForm({
    store_id: String(stores[0]?.id ?? ''),
    plan_benefit_id: String(benefitOptions[0]?.id ?? ''),
    value: 'true',
    expires_at: '',
    note: '',
    reason: '',
  });

  function submitCreate(event: FormEvent) {
    event.preventDefault();
    createForm.post('/admin/benefits', {
      preserveScroll: true,
      onSuccess: () => createForm.reset('key', 'name', 'description', 'reason'),
    });
  }

  function openEdit(benefit: PlanBenefitRow) {
    setEditing(benefit);
    editForm.clearErrors();
    editForm.setData({
      name: benefit.name,
      description: benefit.description ?? '',
      value_type: benefit.valueType,
      free_value: benefit.freeValue ?? '',
      paid_value: benefit.paidValue ?? '',
      sort_order: String(benefit.sortOrder),
      is_active: benefit.isActive,
      reason: '',
    });
  }

  function submitEdit(event: FormEvent) {
    event.preventDefault();
    if (!editing) return;
    editForm.put(`/admin/benefits/${editing.id}`, {
      preserveScroll: true,
      onSuccess: () => setEditing(null),
    });
  }

  function submitOverride(event: FormEvent) {
    event.preventDefault();
    overrideForm.post('/admin/store-benefits', {
      preserveScroll: true,
      onSuccess: () => overrideForm.reset('note', 'reason', 'expires_at'),
    });
  }

  return (
    <PlatformAdminLayout title="Plan benefits" active="benefits" badges={badges}>
      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">GLOBAL TIER BENEFITS</span>
            <h2>Basic &amp; Pro plan benefits ({benefits.total})</h2>
            <p>Manage what Basic and Pro shops receive across the marketplace, or add new perks.</p>
          </div>
        </div>

        <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
          <div className="admin-filter-tabs">
            {['all', 'boolean', 'number', 'text'].map((vt) => (
              <button key={vt} type="button" className={valueTypeFilter === vt ? 'is-active' : ''} onClick={() => router.get('/admin/benefits', { q: query || undefined, value_type: vt, benefit_status: benefitStatusFilter, override_status: overrideStatusFilter }, { preserveState: true, preserveScroll: true })}>
                {vt === 'all' ? 'All types' : vt}
              </button>
            ))}
            {['all', 'active', 'inactive'].map((bs) => (
              <button key={bs} type="button" className={benefitStatusFilter === bs ? 'is-active' : ''} onClick={() => router.get('/admin/benefits', { q: query || undefined, value_type: valueTypeFilter, benefit_status: bs, override_status: overrideStatusFilter }, { preserveState: true, preserveScroll: true })}>
                {bs}
              </button>
            ))}
          </div>
          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              router.get('/admin/benefits', { q: query || undefined, value_type: valueTypeFilter, benefit_status: benefitStatusFilter, override_status: overrideStatusFilter }, { preserveState: true, preserveScroll: true });
            }}
          >
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search benefit, key, or shop" />
          </form>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Subscription plan benefits</caption>
            <thead>
              <tr>
                <th scope="col">Benefit</th>
                <th scope="col">Type</th>
                <th scope="col">Basic tier</th>
                <th scope="col">Pro tier</th>
                <th scope="col">Status</th>
                <th scope="col" className="is-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              {benefits.data.map((benefit) => (
                <tr key={benefit.id}>
                  <td>
                    <strong>{benefit.name}</strong>
                    <small><code>{benefit.key}</code>{benefit.description ? ` · ${benefit.description}` : ''}</small>
                  </td>
                  <td>{benefit.valueType}</td>
                  <td><code>{benefit.freeValue || '-'}</code></td>
                  <td><code>{benefit.paidValue || '-'}</code></td>
                  <td>
                    <span className={`admin-tag ${benefit.isActive ? 'admin-tag--live' : 'admin-tag--draft'}`}>
                      {benefit.isActive ? 'Active' : 'Inactive'}
                    </span>
                  </td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Edit benefit ${benefit.name}`} onClick={() => openEdit(benefit)}>Edit</button>
                      {!benefit.isCore && (
                        <button type="button" className="admin-button admin-button--outline" aria-label={`Delete benefit ${benefit.name}`} onClick={() => setDeletingBenefit(benefit)}>Delete</button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
              {benefits.data.length === 0 && (
                <tr><td colSpan={6} className="text-center py-6 text-slate-500">No plan benefits match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={benefits} label="benefits" />
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">ADD PLAN BENEFIT</span>
            <h2>Create a new subscription benefit</h2>
          </div>
        </div>

        <form onSubmit={submitCreate} className="admin-form-grid">
          <label className="admin-field">
            Unique key (snake_case)
            <input value={createForm.data.key} onChange={(e) => createForm.setData('key', e.target.value)} placeholder="e.g. priority_support" required />
            {createForm.errors.key && <small className="admin-field-error">{createForm.errors.key}</small>}
          </label>
          <label className="admin-field">
            Display name
            <input value={createForm.data.name} onChange={(e) => createForm.setData('name', e.target.value)} placeholder="e.g. Priority campus support" required />
            {createForm.errors.name && <small className="admin-field-error">{createForm.errors.name}</small>}
          </label>
          <label className="admin-field">
            Value type
            <select value={createForm.data.value_type} onChange={(e) => createForm.setData('value_type', e.target.value as 'boolean' | 'number' | 'text')}>
              <option value="boolean">Boolean (true / false)</option>
              <option value="number">Number (or unlimited)</option>
              <option value="text">Text</option>
            </select>
          </label>
          <label className="admin-field">
            Basic tier value
            <input value={createForm.data.free_value} onChange={(e) => createForm.setData('free_value', e.target.value)} placeholder="false / 10 / Standard" />
          </label>
          <label className="admin-field">
            Pro tier value
            <input value={createForm.data.paid_value} onChange={(e) => createForm.setData('paid_value', e.target.value)} placeholder="true / unlimited / Priority" />
          </label>
          <label className="admin-field">
            Sort order
            <input type="number" min="0" value={createForm.data.sort_order} onChange={(e) => createForm.setData('sort_order', e.target.value)} />
          </label>
          <label className="admin-field admin-field--wide">
            Description (optional)
            <input value={createForm.data.description} onChange={(e) => createForm.setData('description', e.target.value)} placeholder="Shown in admin and plan comparison" />
          </label>
          <label className="admin-field admin-field--wide">
            Audit reason
            <input value={createForm.data.reason} onChange={(e) => createForm.setData('reason', e.target.value)} placeholder="Why is this benefit being added?" minLength={3} required />
            {createForm.errors.reason && <small className="admin-field-error">{createForm.errors.reason}</small>}
          </label>
          <div className="admin-form-actions admin-field--wide">
            <button type="submit" className="admin-button admin-button--primary" disabled={createForm.processing}>
              {createForm.processing ? 'Saving…' : 'Create benefit'}
            </button>
          </div>
        </form>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">SHOP-SPECIFIC OVERRIDES</span>
            <h2>Grant or override benefits for specific shops ({overrides.total})</h2>
            <p>Give individual shops custom listing limits, lower commission rates, or Pro perks regardless of billing tier.</p>
          </div>
        </div>

        <form onSubmit={submitOverride} className="admin-form-grid" style={{ marginBottom: 20 }}>
          <label className="admin-field">
            Shop
            <select value={overrideForm.data.store_id} onChange={(e) => overrideForm.setData('store_id', e.target.value)} required>
              {stores.map((store) => (
                <option key={store.id} value={store.id}>{store.name} (/{store.slug} · {store.billingTier})</option>
              ))}
            </select>
          </label>
          <label className="admin-field">
            Benefit
            <select value={overrideForm.data.plan_benefit_id} onChange={(e) => overrideForm.setData('plan_benefit_id', e.target.value)} required>
              {benefitOptions.map((benefit) => (
                <option key={benefit.id} value={benefit.id}>{benefit.name} ({benefit.valueType})</option>
              ))}
            </select>
          </label>
          <label className="admin-field">
            Override value
            <input value={overrideForm.data.value} onChange={(e) => overrideForm.setData('value', e.target.value)} placeholder="true / 50 / unlimited / 5" required />
          </label>
          <label className="admin-field">
            Expires at (optional)
            <input type="datetime-local" value={overrideForm.data.expires_at} onChange={(e) => overrideForm.setData('expires_at', e.target.value)} />
          </label>
          <label className="admin-field">
            Note (optional)
            <input value={overrideForm.data.note} onChange={(e) => overrideForm.setData('note', e.target.value)} placeholder="e.g. Campus launch partner" />
          </label>
          <label className="admin-field">
            Audit reason
            <input value={overrideForm.data.reason} onChange={(e) => overrideForm.setData('reason', e.target.value)} placeholder="Why grant this override?" minLength={3} required />
          </label>
          <div className="admin-form-actions admin-field--wide">
            <button type="submit" className="admin-button admin-button--primary" disabled={overrideForm.processing || stores.length === 0}>
              Save shop override
            </button>
          </div>
        </form>

        <div className="admin-filter-tabs" style={{ marginBottom: 14 }}>
          {['all', 'active', 'expired'].map((os) => (
            <button key={os} type="button" className={overrideStatusFilter === os ? 'is-active' : ''} onClick={() => router.get('/admin/benefits', { q: query || undefined, value_type: valueTypeFilter, benefit_status: benefitStatusFilter, override_status: os }, { preserveState: true, preserveScroll: true })}>
              {os}
            </button>
          ))}
        </div>
        {overrides.data.length > 0 && (
          <div className="admin-table-wrap">
            <table className="admin-table">
              <caption className="sr-only">Per-shop benefit overrides</caption>
              <thead>
                <tr>
                  <th scope="col">Shop</th>
                  <th scope="col">Benefit</th>
                  <th scope="col">Override value</th>
                  <th scope="col">Expires / Note</th>
                  <th scope="col" className="is-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                {overrides.data.map((item) => (
                  <tr key={item.id}>
                    <td><strong>{item.storeName}</strong><small>/{item.storeSlug} · {item.storeTier}</small></td>
                    <td><strong>{item.benefitName}</strong><small><code>{item.benefitKey}</code></small></td>
                    <td><code>{item.value}</code></td>
                    <td>
                      <small>
                        {item.expiresAt ? (item.isExpired ? `Expired ${new Date(item.expiresAt).toLocaleDateString('en-NG')}` : `Until ${new Date(item.expiresAt).toLocaleDateString('en-NG')}`) : 'No expiry'}
                        {item.note ? ` · ${item.note}` : ''}
                      </small>
                    </td>
                    <td className="is-right">
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Remove ${item.benefitName} override for ${item.storeName}`} onClick={() => setDeletingOverride(item)}>Remove</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <PaginationControls pagination={overrides} label="overrides" />
      </section>

      {editing && (
        <AccessibleDialog open={Boolean(editing)} onClose={() => setEditing(null)} ariaLabel={`Edit ${editing.name}`}>
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">{editing.key}</span><h2>Edit plan benefit</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setEditing(null)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitEdit} className="admin-form-grid">
              <label className="admin-field admin-field--wide">
                Display name
                <input value={editForm.data.name} onChange={(e) => editForm.setData('name', e.target.value)} required />
              </label>
              <label className="admin-field admin-field--wide">
                Description
                <input value={editForm.data.description} onChange={(e) => editForm.setData('description', e.target.value)} />
              </label>
              <label className="admin-field">
                Basic tier value
                <input value={editForm.data.free_value} onChange={(e) => editForm.setData('free_value', e.target.value)} />
              </label>
              <label className="admin-field">
                Pro tier value
                <input value={editForm.data.paid_value} onChange={(e) => editForm.setData('paid_value', e.target.value)} />
              </label>
              <label className="admin-field">
                Sort order
                <input type="number" min="0" value={editForm.data.sort_order} onChange={(e) => editForm.setData('sort_order', e.target.value)} />
              </label>
              <label className="admin-checkbox-field">
                <input type="checkbox" checked={editForm.data.is_active} onChange={(e) => editForm.setData('is_active', e.target.checked)} />
                <span>Active</span>
              </label>
              <label className="admin-field admin-field--wide">
                Audit reason
                <input value={editForm.data.reason} onChange={(e) => editForm.setData('reason', e.target.value)} minLength={3} required placeholder="Explain this change..." />
              </label>
              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setEditing(null)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={editForm.processing}>Save changes</button>
              </div>
            </form>
        </AccessibleDialog>
      )}

      <AdminReasonModal
        open={Boolean(deletingBenefit)}
        title={deletingBenefit ? `Delete "${deletingBenefit.name}"` : ''}
        description="Removes this custom plan benefit and any shop overrides tied to it."
        confirmLabel="Delete benefit"
        onClose={() => setDeletingBenefit(null)}
        onConfirm={(reason) => {
          if (!deletingBenefit) return;
          router.delete(`/admin/benefits/${deletingBenefit.id}`, {
            data: { reason },
            preserveScroll: true,
            onSuccess: () => setDeletingBenefit(null),
          });
        }}
      />

      <AdminReasonModal
        open={Boolean(deletingOverride)}
        title={deletingOverride ? `Remove "${deletingOverride.benefitName}" override for ${deletingOverride.storeName}` : ''}
        description="This shop will revert to its default Basic/Pro plan benefit value."
        confirmLabel="Remove override"
        onClose={() => setDeletingOverride(null)}
        onConfirm={(reason) => {
          if (!deletingOverride) return;
          router.delete(`/admin/store-benefits/${deletingOverride.id}`, {
            data: { reason },
            preserveScroll: true,
            onSuccess: () => setDeletingOverride(null),
          });
        }}
      />
    </PlatformAdminLayout>
  );
}
