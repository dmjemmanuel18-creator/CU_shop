import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import type { PaginatedData } from '../../types';

type LinkedAccount = {
  id: number;
  name: string;
  email: string;
  accessRole: 'owner' | 'manager' | string;
  emailVerified: boolean;
  isSuspended: boolean;
};

type AdminStoreRow = {
  id: number;
  name: string;
  slug: string;
  tagline: string | null;
  bio: string | null;
  category: string;
  businessType: string;
  campusZone: string | null;
  whatsappNumber: string;
  telegramHandle: string | null;
  instagramHandle: string | null;
  snapchatHandle: string | null;
  offersPickup: boolean;
  offersDelivery: boolean;
  pickupLocation: string | null;
  prepTime: string | null;
  operatingHours: string | null;
  accentColor: string;
  announcementBanner: string | null;
  returnPolicy: string | null;
  orderInstructions: string | null;
  status: string;
  isActive: boolean;
  billingTier: string;
  verificationStatus: string;
  verificationNote: string | null;
  isSuspended: boolean;
  suspensionReason: string | null;
  ownerId: number;
  ownerName: string;
  ownerEmail: string;
  linkedAccounts: LinkedAccount[];
  productsCount: number;
  ordersCount: number;
  latestVerification?: {
    id: number;
    method: string;
    status: string;
    studentEmail: string | null;
    documentType: string | null;
    hasDocument: boolean;
    hasSelfie: boolean;
    createdAt: string | null;
  } | null;
};

type VerificationRow = {
  id: number;
  storeId: number;
  storeName: string;
  storeSlug: string;
  userName: string;
  userEmail: string;
  method: string;
  status: string;
  studentEmail: string | null;
  documentType: string | null;
  matricNumber: string | null;
  reviewNote: string | null;
  hasDocument: boolean;
  hasSelfie: boolean;
};

type UserOption = { id: number; name: string; email: string; role: string };
type StoreOption = { id: number; name: string; slug: string };

type Props = {
  badges: AdminBadges;
  search: string;
  verificationFilter: string;
  statusFilter: string;
  vrSearch: string;
  vrStatusFilter: string;
  vrMethodFilter: string;
  categories: string[];
  campusZones: string[];
  businessTypes: Record<string, string>;
  userOptions: UserOption[];
  storeOptions: StoreOption[];
  verificationRequests: PaginatedData<VerificationRow>;
  stores: PaginatedData<AdminStoreRow>;
};

function generateStrongPassword(): string {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$';
  return Array.from({ length: 12 }, () => chars[Math.floor(Math.random() * chars.length)]).join('');
}

export default function Stores({
  badges,
  stores,
  search,
  verificationFilter,
  statusFilter,
  vrSearch,
  vrStatusFilter,
  vrMethodFilter,
  categories,
  campusZones,
  businessTypes,
  userOptions,
  storeOptions,
  verificationRequests,
}: Props) {
  const [query, setQuery] = useState(search);
  const [vrQuery, setVrQuery] = useState(vrSearch);
  const [modal, setModal] = useState<{ store: AdminStoreRow; action: 'verify' | 'reject' | 'suspend' | 'reactivate' } | null>(null);
  const [storeDialogOpen, setStoreDialogOpen] = useState(false);
  const [editingStore, setEditingStore] = useState<AdminStoreRow | null>(null);
  const [accessStore, setAccessStore] = useState<AdminStoreRow | null>(null);
  const [vrDialogOpen, setVrDialogOpen] = useState(false);
  const [editingVr, setEditingVr] = useState<VerificationRow | null>(null);
  const [resetTargetUser, setResetTargetUser] = useState<LinkedAccount | null>(null);
  const [resetPassword, setResetPassword] = useState('');

  const storeForm = useForm({
    owner_mode: 'create' as 'existing' | 'create',
    owner_user_id: '',
    owner_name: '',
    owner_email: '',
    owner_password: '',
    grant_shop_access: true,
    name: '',
    slug: '',
    tagline: '',
    bio: '',
    category: categories[0] ?? 'Apparel',
    business_type: 'products',
    campus_zone: '',
    whatsapp_number: '',
    telegram_handle: '',
    instagram_handle: '',
    snapchat_handle: '',
    offers_pickup: true,
    offers_delivery: false,
    pickup_location: '',
    prep_or_delivery_time: '',
    operating_hours: '',
    accent_color: '#059669',
    announcement_banner: '',
    return_policy: '',
    order_instructions: '',
    billing_tier: 'basic',
    status: 'active',
    is_active: true,
    verification_status: 'verified',
    verification_note: '',
  });

  const accessForm = useForm({
    mode: 'create' as 'create' | 'link',
    user_id: '',
    name: '',
    email: '',
    password: '',
    new_password: '',
    access_role: 'manager' as 'owner' | 'manager',
    grant_shop_access: true,
  });

  const vrForm = useForm({
    store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
    method: 'student_email',
    status: 'pending',
    student_email: '',
    document_type: 'student_id',
    matric_number: '',
    review_note: '',
  });

  function filter(verification = verificationFilter, status = statusFilter, q = query) {
    router.get('/admin/stores', { verification, status, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    filter();
  }

  function openCreateStore() {
    setEditingStore(null);
    storeForm.clearErrors();
    storeForm.setData({
      owner_mode: 'create',
      owner_user_id: userOptions[0]?.id ? String(userOptions[0].id) : '',
      owner_name: '',
      owner_email: '',
      owner_password: generateStrongPassword(),
      grant_shop_access: true,
      name: '',
      slug: '',
      tagline: '',
      bio: '',
      category: categories[0] ?? 'Apparel',
      business_type: 'products',
      campus_zone: '',
      whatsapp_number: '',
      telegram_handle: '',
      instagram_handle: '',
      snapchat_handle: '',
      offers_pickup: true,
      offers_delivery: false,
      pickup_location: '',
      prep_or_delivery_time: '',
      operating_hours: '',
      accent_color: '#059669',
      announcement_banner: '',
      return_policy: '',
      order_instructions: '',
      billing_tier: 'basic',
      status: 'active',
      is_active: true,
      verification_status: 'verified',
      verification_note: '',
    });
    setStoreDialogOpen(true);
  }

  function openEditStore(store: AdminStoreRow) {
    setEditingStore(store);
    storeForm.clearErrors();
    storeForm.setData({
      owner_mode: 'existing',
      owner_user_id: String(store.ownerId),
      owner_name: store.ownerName,
      owner_email: store.ownerEmail,
      owner_password: '',
      grant_shop_access: true,
      name: store.name,
      slug: store.slug,
      tagline: store.tagline ?? '',
      bio: store.bio ?? '',
      category: store.category,
      business_type: store.businessType || 'products',
      campus_zone: store.campusZone ?? '',
      whatsapp_number: store.whatsappNumber,
      telegram_handle: store.telegramHandle ?? '',
      instagram_handle: store.instagramHandle ?? '',
      snapchat_handle: store.snapchatHandle ?? '',
      offers_pickup: store.offersPickup,
      offers_delivery: store.offersDelivery,
      pickup_location: store.pickupLocation ?? '',
      prep_or_delivery_time: store.prepTime ?? '',
      operating_hours: store.operatingHours ?? '',
      accent_color: store.accentColor || '#059669',
      announcement_banner: store.announcementBanner ?? '',
      return_policy: store.returnPolicy ?? '',
      order_instructions: store.orderInstructions ?? '',
      billing_tier: store.billingTier === 'paid' ? 'paid' : 'basic',
      status: store.status,
      is_active: store.isActive,
      verification_status: store.verificationStatus,
      verification_note: store.verificationNote ?? '',
    });
    setStoreDialogOpen(true);
  }

  function submitStore(e: FormEvent) {
    e.preventDefault();
    if (editingStore) {
      storeForm.put(`/admin/stores/${encodeURIComponent(editingStore.slug)}`, {
        preserveScroll: true,
        onSuccess: () => {
          setStoreDialogOpen(false);
          setEditingStore(null);
        },
      });
    } else {
      storeForm.post('/admin/stores', {
        preserveScroll: true,
        onSuccess: () => {
          setStoreDialogOpen(false);
        },
      });
    }
  }

  function openAccessModal(store: AdminStoreRow) {
    setAccessStore(store);
    setResetTargetUser(null);
    setResetPassword('');
    accessForm.clearErrors();
    accessForm.setData({
      mode: 'create',
      user_id: '',
      name: '',
      email: '',
      password: generateStrongPassword(),
      new_password: '',
      access_role: 'manager',
      grant_shop_access: true,
    });
  }

  function submitAccessGrant(e: FormEvent) {
    e.preventDefault();
    if (!accessStore) return;
    accessForm.post(`/admin/stores/${encodeURIComponent(accessStore.slug)}/access`, {
      preserveScroll: true,
      onSuccess: () => {
        setAccessStore(null);
      },
    });
  }

  function openCreateVr() {
    setEditingVr(null);
    vrForm.clearErrors();
    vrForm.setData({
      store_id: storeOptions[0]?.id ? String(storeOptions[0].id) : '',
      method: 'student_email',
      status: 'pending',
      student_email: '',
      document_type: 'student_id',
      matric_number: '',
      review_note: '',
    });
    setVrDialogOpen(true);
  }

  function openEditVr(vr: VerificationRow) {
    setEditingVr(vr);
    vrForm.clearErrors();
    vrForm.setData({
      store_id: String(vr.storeId),
      method: vr.method,
      status: vr.status,
      student_email: vr.studentEmail ?? '',
      document_type: vr.documentType ?? 'student_id',
      matric_number: vr.matricNumber ?? '',
      review_note: vr.reviewNote ?? '',
    });
    setVrDialogOpen(true);
  }

  function submitVr(e: FormEvent) {
    e.preventDefault();
    if (editingVr) {
      vrForm.put(`/admin/verification-requests/${editingVr.id}`, {
        preserveScroll: true,
        onSuccess: () => {
          setVrDialogOpen(false);
          setEditingVr(null);
        },
      });
    } else {
      vrForm.post('/admin/verification-requests', {
        preserveScroll: true,
        onSuccess: () => setVrDialogOpen(false),
      });
    }
  }

  return (
    <PlatformAdminLayout title="Stores & Gmail logins" active="stores" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'pending', 'verified', 'rejected'].map((v) => (
              <button key={v} type="button" className={verificationFilter === v ? 'is-active' : ''} onClick={() => filter(v, statusFilter)}>{v}</button>
            ))}
            <button type="button" className={statusFilter === 'suspended' ? 'is-active' : ''} onClick={() => filter(verificationFilter, statusFilter === 'suspended' ? 'all' : 'suspended')}>Suspended</button>
          </div>
          <div className="platform-inline-actions">
            <form className="admin-search-field" onSubmit={submitSearch}>
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search shop, slug, or linked Gmail" />
            </form>
            <button type="button" className="admin-button admin-button--primary" onClick={openCreateStore}>+ Create shop</button>
          </div>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Shop</th><th>Linked Gmail logins</th><th>Verification</th><th>Status</th><th className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {stores.data.map((store) => (
                <tr key={store.id}>
                  <td>
                    <strong>{store.name}</strong>
                    <small>/{store.slug} · {store.category} · {store.billingTier} ({store.productsCount} items)</small>
                  </td>
                  <td>
                    <strong>{store.ownerName}</strong>
                    <small>{store.ownerEmail} (owner)</small>
                    {store.linkedAccounts.filter((acc) => acc.accessRole !== 'owner').map((acc) => (
                      <small key={acc.id} style={{ display: 'block' }}>+ {acc.email} ({acc.accessRole})</small>
                    ))}
                  </td>
                  <td>
                    <span className={`admin-tag ${store.verificationStatus === 'verified' ? 'admin-tag--live' : 'admin-tag--pending'}`}>{store.verificationStatus}</span>
                    {store.verificationNote && <small>{store.verificationNote}</small>}
                    {store.latestVerification && (
                      <small style={{ display: 'block', marginTop: 4 }}>
                        {store.latestVerification.method === 'student_email'
                          ? `Student email: ${store.latestVerification.studentEmail ?? '—'}`
                          : `Document: ${store.latestVerification.documentType ?? 'student_id'}`}
                        {store.latestVerification.hasDocument && (
                          <> · <a href={`/admin/verification-requests/${store.latestVerification.id}/document/document`} target="_blank" rel="noreferrer">View doc</a></>
                        )}
                        {store.latestVerification.hasSelfie && (
                          <> · <a href={`/admin/verification-requests/${store.latestVerification.id}/document/selfie`} target="_blank" rel="noreferrer">View selfie</a></>
                        )}
                      </small>
                    )}
                  </td>
                  <td>
                    <span className={`admin-tag ${store.isSuspended ? 'admin-tag--cancelled' : store.isActive ? 'admin-tag--live' : 'admin-tag--draft'}`}>
                      {store.isSuspended ? 'Suspended' : store.isActive ? store.status : 'Inactive'}
                    </span>
                    {store.suspensionReason && <small>{store.suspensionReason}</small>}
                  </td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button type="button" className="admin-button admin-button--primary" onClick={() => openAccessModal(store)}>Gmail access</button>
                      <button type="button" className="admin-button admin-button--outline" onClick={() => openEditStore(store)}>Edit</button>
                      {store.verificationStatus !== 'verified' && <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ store, action: 'verify' })}>Approve</button>}
                      {store.verificationStatus !== 'rejected' && <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ store, action: 'reject' })}>Reject</button>}
                      {store.isSuspended ? (
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ store, action: 'reactivate' })}>Reactivate</button>
                      ) : (
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ store, action: 'suspend' })}>Suspend</button>
                      )}
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        onClick={() => {
                          if (window.confirm(`Delete shop "${store.name}" permanently?`)) {
                            router.delete(`/admin/stores/${encodeURIComponent(store.slug)}`, { preserveScroll: true });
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

        <PaginationControls pagination={stores} label="shops" />
      </section>

      <section className="admin-panel" style={{ marginTop: 18 }}>
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">VERIFICATION RECORDS</span>
            <h2>Verification requests ({verificationRequests.total})</h2>
          </div>
          <button type="button" className="admin-button admin-button--outline" onClick={openCreateVr}>+ Add verification record</button>
        </div>
        <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
          <div className="admin-filter-tabs">
            {['all', 'pending', 'approved', 'rejected'].map((vs) => (
              <button
                key={vs}
                type="button"
                className={vrStatusFilter === vs ? 'is-active' : ''}
                onClick={() => router.get('/admin/stores', { q: query || undefined, verification: verificationFilter, status: statusFilter, vr_q: vrQuery || undefined, vr_status: vs, vr_method: vrMethodFilter }, { preserveState: true, preserveScroll: true })}
              >
                {vs}
              </button>
            ))}
            {['all', 'student_email', 'document'].map((vm) => (
              <button
                key={vm}
                type="button"
                className={vrMethodFilter === vm ? 'is-active' : ''}
                onClick={() => router.get('/admin/stores', { q: query || undefined, verification: verificationFilter, status: statusFilter, vr_q: vrQuery || undefined, vr_status: vrStatusFilter, vr_method: vm }, { preserveState: true, preserveScroll: true })}
              >
                {vm === 'all' ? 'All methods' : vm.replace('_', ' ')}
              </button>
            ))}
          </div>
          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              router.get('/admin/stores', { q: query || undefined, verification: verificationFilter, status: statusFilter, vr_q: vrQuery || undefined, vr_status: vrStatusFilter, vr_method: vrMethodFilter }, { preserveState: true, preserveScroll: true });
            }}
          >
            <input value={vrQuery} onChange={(e) => setVrQuery(e.target.value)} placeholder="Search shop, email, or matric" />
          </form>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Shop</th><th>Method &amp; details</th><th>Status</th><th className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {verificationRequests.data.map((vr) => (
                <tr key={vr.id}>
                  <td><strong>{vr.storeName}</strong><small>{vr.userEmail}</small></td>
                  <td>
                    <span>{vr.method}</span>
                    <small>{vr.studentEmail || vr.matricNumber || vr.documentType || '—'}</small>
                  </td>
                  <td><span className={`admin-tag ${vr.status === 'approved' ? 'admin-tag--live' : vr.status === 'rejected' ? 'admin-tag--cancelled' : 'admin-tag--pending'}`}>{vr.status}</span>{vr.reviewNote && <small>{vr.reviewNote}</small>}</td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button type="button" className="admin-button admin-button--outline" onClick={() => openEditVr(vr)}>Edit</button>
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        onClick={() => {
                          if (window.confirm(`Delete verification request #${vr.id}?`)) {
                            router.delete(`/admin/verification-requests/${vr.id}`, { preserveScroll: true });
                          }
                        }}
                      >
                        Delete
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
              {verificationRequests.data.length === 0 && (
                <tr><td colSpan={4} className="text-center py-6 text-slate-500">No verification requests match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={verificationRequests} label="verification requests" />
      </section>

      {storeDialogOpen && (
        <div className="admin-dialog-backdrop" role="presentation" onMouseDown={(e) => { if (e.target === e.currentTarget) setStoreDialogOpen(false); }}>
          <section className="admin-form-dialog" role="dialog" aria-modal="true" aria-label={editingStore ? 'Edit shop' : 'Create shop'}>
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">SHOP MANAGEMENT</span><h2>{editingStore ? `Edit ${editingStore.name}` : 'Create shop & assign owner'}</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setStoreDialogOpen(false)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitStore} className="admin-form-grid">
              {!editingStore && (
                <>
                  <label className="admin-field admin-field--wide">
                    Owner assignment
                    <select value={storeForm.data.owner_mode} onChange={(e) => storeForm.setData('owner_mode', e.target.value as 'existing' | 'create')}>
                      <option value="create">Create a new Gmail + password login for this shop</option>
                      <option value="existing">Link an existing user account</option>
                    </select>
                  </label>
                  {storeForm.data.owner_mode === 'create' ? (
                    <>
                      <label className="admin-field">Owner full name<input value={storeForm.data.owner_name} onChange={(e) => storeForm.setData('owner_name', e.target.value)} required /></label>
                      <label className="admin-field">Owner Gmail / email<input type="email" value={storeForm.data.owner_email} onChange={(e) => storeForm.setData('owner_email', e.target.value)} required />{storeForm.errors.owner_email && <small className="admin-field-error">{storeForm.errors.owner_email}</small>}</label>
                      <label className="admin-field admin-field--wide">
                        Login password
                        <span style={{ display: 'flex', gap: 8 }}>
                          <input value={storeForm.data.owner_password} onChange={(e) => storeForm.setData('owner_password', e.target.value)} required minLength={8} style={{ flex: 1 }} />
                          <button type="button" className="admin-button admin-button--outline" onClick={() => storeForm.setData('owner_password', generateStrongPassword())}>Generate</button>
                        </span>
                      </label>
                    </>
                  ) : (
                    <label className="admin-field admin-field--wide">
                      Existing user
                      <select value={storeForm.data.owner_user_id} onChange={(e) => storeForm.setData('owner_user_id', e.target.value)}>
                        <option value="">Choose user account</option>
                        {userOptions.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}
                      </select>
                      {storeForm.errors.owner_email && <small className="admin-field-error">{storeForm.errors.owner_email}</small>}
                    </label>
                  )}
                </>
              )}

              <label className="admin-field">Shop name<input value={storeForm.data.name} onChange={(e) => storeForm.setData('name', e.target.value)} required />{storeForm.errors.name && <small className="admin-field-error">{storeForm.errors.name}</small>}</label>
              <label className="admin-field">URL slug<input value={storeForm.data.slug} onChange={(e) => storeForm.setData('slug', e.target.value)} placeholder="auto-from-name" required={Boolean(editingStore)} />{storeForm.errors.slug && <small className="admin-field-error">{storeForm.errors.slug}</small>}</label>
              <label className="admin-field">Category<select value={storeForm.data.category} onChange={(e) => storeForm.setData('category', e.target.value)}>{categories.map((c) => <option key={c} value={c}>{c}</option>)}</select></label>
              <label className="admin-field">Business type<select value={storeForm.data.business_type} onChange={(e) => storeForm.setData('business_type', e.target.value)}>{Object.entries(businessTypes).map(([k, label]) => <option key={k} value={k}>{label}</option>)}</select></label>
              <label className="admin-field">WhatsApp number<input value={storeForm.data.whatsapp_number} onChange={(e) => storeForm.setData('whatsapp_number', e.target.value)} required placeholder="+2348000000000" /></label>
              <label className="admin-field">Campus zone<select value={storeForm.data.campus_zone} onChange={(e) => storeForm.setData('campus_zone', e.target.value)}><option value="">Select zone</option>{campusZones.map((z) => <option key={z} value={z}>{z}</option>)}</select></label>
              <label className="admin-field">Plan tier<select value={storeForm.data.billing_tier} onChange={(e) => storeForm.setData('billing_tier', e.target.value)}><option value="basic">Basic</option><option value="paid">Pro (paid)</option></select></label>
              <label className="admin-field">Status<select value={storeForm.data.status} onChange={(e) => storeForm.setData('status', e.target.value)}><option value="active">Active</option><option value="draft">Draft</option></select></label>
              <label className="admin-field">Verification<select value={storeForm.data.verification_status} onChange={(e) => storeForm.setData('verification_status', e.target.value)}><option value="verified">Verified</option><option value="pending">Pending</option><option value="rejected">Rejected</option></select></label>
              <label className="admin-field">Accent color<input type="color" value={storeForm.data.accent_color} onChange={(e) => storeForm.setData('accent_color', e.target.value)} /></label>
              <label className="admin-field admin-field--wide">Tagline<input value={storeForm.data.tagline} onChange={(e) => storeForm.setData('tagline', e.target.value)} /></label>
              <label className="admin-field admin-field--wide">Bio<textarea rows={2} value={storeForm.data.bio} onChange={(e) => storeForm.setData('bio', e.target.value)} /></label>
              <label className="admin-checkbox-field"><input type="checkbox" checked={storeForm.data.is_active} onChange={(e) => storeForm.setData('is_active', e.target.checked)} /><span><strong>Publicly active</strong></span></label>
              <label className="admin-checkbox-field"><input type="checkbox" checked={storeForm.data.offers_pickup} onChange={(e) => storeForm.setData('offers_pickup', e.target.checked)} /><span><strong>Campus pickup</strong></span></label>

              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setStoreDialogOpen(false)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={storeForm.processing}>{storeForm.processing ? 'Saving…' : editingStore ? 'Save shop' : 'Create shop'}</button>
              </div>
            </form>
          </section>
        </div>
      )}

      {accessStore && (
        <div className="admin-dialog-backdrop" role="presentation" onMouseDown={(e) => { if (e.target === e.currentTarget) setAccessStore(null); }}>
          <section className="admin-form-dialog" role="dialog" aria-modal="true" aria-label={`Gmail access for ${accessStore.name}`}>
            <div className="admin-dialog-heading">
              <div>
                <span className="admin-eyebrow">GMAIL ACCESS &amp; CREDENTIALS</span>
                <h2>{accessStore.name}</h2>
              </div>
              <button type="button" className="admin-dialog-close" onClick={() => setAccessStore(null)} aria-label="Close">×</button>
            </div>

            <div style={{ marginBottom: 16 }}>
              <strong style={{ fontSize: 13 }}>Currently linked accounts</strong>
              <div style={{ display: 'grid', gap: 8, marginTop: 8 }}>
                {accessStore.linkedAccounts.map((acc) => (
                  <div key={acc.id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 10, padding: 10, borderRadius: 10, border: '1px solid #e2e8f0' }}>
                    <div>
                      <strong>{acc.name}</strong> <span className="admin-tag">{acc.accessRole}</span>
                      <div><small>{acc.email}</small></div>
                    </div>
                    <div className="platform-inline-actions">
                      <button type="button" className="admin-button admin-button--outline" onClick={() => { setResetTargetUser(acc); setResetPassword(generateStrongPassword()); }}>Reset password</button>
                      {acc.accessRole !== 'owner' && (
                        <>
                          <button
                            type="button"
                            className="admin-button admin-button--outline"
                            onClick={() => router.put(`/admin/stores/${encodeURIComponent(accessStore.slug)}/access/${acc.id}`, { access_role: 'owner' }, { preserveScroll: true, onSuccess: () => setAccessStore(null) })}
                          >
                            Make owner
                          </button>
                          <button
                            type="button"
                            className="admin-button admin-button--outline"
                            onClick={() => router.delete(`/admin/stores/${encodeURIComponent(accessStore.slug)}/access/${acc.id}`, { preserveScroll: true, onSuccess: () => setAccessStore(null) })}
                          >
                            Unlink
                          </button>
                        </>
                      )}
                    </div>
                  </div>
                ))}
              </div>
            </div>

            {resetTargetUser && (
              <div style={{ marginBottom: 16, padding: 12, borderRadius: 10, background: '#f8fafc', border: '1px solid #cbd5e1' }}>
                <strong style={{ fontSize: 13 }}>Set new login password for {resetTargetUser.email}</strong>
                <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
                  <input value={resetPassword} onChange={(e) => setResetPassword(e.target.value)} minLength={8} style={{ flex: 1 }} />
                  <button
                    type="button"
                    className="admin-button admin-button--primary"
                    onClick={() => router.put(`/admin/stores/${encodeURIComponent(accessStore.slug)}/access/${resetTargetUser.id}`, { access_role: resetTargetUser.accessRole, new_password: resetPassword }, { preserveScroll: true, onSuccess: () => setAccessStore(null) })}
                  >
                    Save password
                  </button>
                </div>
              </div>
            )}

            <form onSubmit={submitAccessGrant} className="admin-form-grid">
              <label className="admin-field admin-field--wide">
                Provisioning mode
                <select value={accessForm.data.mode} onChange={(e) => accessForm.setData('mode', e.target.value as 'create' | 'link')}>
                  <option value="create">Create a brand-new Gmail + password login for this shop</option>
                  <option value="link">Link an existing Gmail/account (with optional password reset)</option>
                </select>
              </label>

              {accessForm.data.mode === 'create' ? (
                <>
                  <label className="admin-field">Full name<input value={accessForm.data.name} onChange={(e) => accessForm.setData('name', e.target.value)} required /></label>
                  <label className="admin-field">Gmail / email<input type="email" value={accessForm.data.email} onChange={(e) => accessForm.setData('email', e.target.value)} required />{accessForm.errors.email && <small className="admin-field-error">{accessForm.errors.email}</small>}</label>
                  <label className="admin-field admin-field--wide">
                    Login password (min 8 chars)
                    <span style={{ display: 'flex', gap: 8 }}>
                      <input value={accessForm.data.password} onChange={(e) => accessForm.setData('password', e.target.value)} required minLength={8} style={{ flex: 1 }} />
                      <button type="button" className="admin-button admin-button--outline" onClick={() => accessForm.setData('password', generateStrongPassword())}>Generate</button>
                    </span>
                  </label>
                </>
              ) : (
                <>
                  <label className="admin-field admin-field--wide">
                    Select existing account
                    <select value={accessForm.data.user_id} onChange={(e) => accessForm.setData('user_id', e.target.value)}>
                      <option value="">Or type email below</option>
                      {userOptions.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}
                    </select>
                  </label>
                  <label className="admin-field">Or lookup by email<input type="email" value={accessForm.data.email} onChange={(e) => accessForm.setData('email', e.target.value)} />{accessForm.errors.email && <small className="admin-field-error">{accessForm.errors.email}</small>}</label>
                  <label className="admin-field">Optional new password<input value={accessForm.data.new_password} onChange={(e) => accessForm.setData('new_password', e.target.value)} minLength={8} placeholder="Leave blank to keep existing" /></label>
                </>
              )}

              <label className="admin-field">
                Shop role
                <select value={accessForm.data.access_role} onChange={(e) => accessForm.setData('access_role', e.target.value as 'owner' | 'manager')}>
                  <option value="manager">Shop Manager (shared dashboard login)</option>
                  <option value="owner">Primary Owner (transfers ownership)</option>
                </select>
              </label>

              <label className="admin-checkbox-field admin-field--wide">
                <input type="checkbox" checked={accessForm.data.grant_shop_access} onChange={(e) => accessForm.setData('grant_shop_access', e.target.checked)} />
                <span><strong>Activate shop access &amp; email</strong><small>Ensures this account is verified and unlocked for seller admin immediately.</small></span>
              </label>

              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setAccessStore(null)}>Close</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={accessForm.processing}>{accessForm.processing ? 'Saving…' : 'Grant login access'}</button>
              </div>
            </form>
          </section>
        </div>
      )}

      {vrDialogOpen && (
        <div className="admin-dialog-backdrop" role="presentation" onMouseDown={(e) => { if (e.target === e.currentTarget) setVrDialogOpen(false); }}>
          <section className="admin-form-dialog" role="dialog" aria-modal="true" aria-label="Verification record">
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">VERIFICATION CRUD</span><h2>{editingVr ? `Edit verification #${editingVr.id}` : 'Add verification record'}</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setVrDialogOpen(false)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitVr} className="admin-form-grid">
              {!editingVr && (
                <>
                  <label className="admin-field">Shop<select value={vrForm.data.store_id} onChange={(e) => vrForm.setData('store_id', e.target.value)} required>{storeOptions.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></label>
                  <label className="admin-field">Method<select value={vrForm.data.method} onChange={(e) => vrForm.setData('method', e.target.value)}><option value="student_email">student_email</option><option value="document">document</option></select></label>
                </>
              )}
              <label className="admin-field">Status<select value={vrForm.data.status} onChange={(e) => vrForm.setData('status', e.target.value)}><option value="pending">pending</option><option value="approved">approved</option><option value="rejected">rejected</option></select></label>
              <label className="admin-field">Student email<input type="email" value={vrForm.data.student_email} onChange={(e) => vrForm.setData('student_email', e.target.value)} /></label>
              <label className="admin-field">Document type<input value={vrForm.data.document_type} onChange={(e) => vrForm.setData('document_type', e.target.value)} /></label>
              <label className="admin-field">Matric/Reg No.<input value={vrForm.data.matric_number} onChange={(e) => vrForm.setData('matric_number', e.target.value)} placeholder="25XX00000/2X0XXXX" /></label>
              <label className="admin-field admin-field--wide">Review note<textarea rows={2} value={vrForm.data.review_note} onChange={(e) => vrForm.setData('review_note', e.target.value)} /></label>
              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setVrDialogOpen(false)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={vrForm.processing}>Save record</button>
              </div>
            </form>
          </section>
        </div>
      )}

      <AdminReasonModal
        open={Boolean(modal)}
        title={modal ? `${modal.action.toUpperCase()}: ${modal.store.name}` : ''}
        description="This moderation action will be recorded in the platform audit log."
        confirmLabel={modal ? `Confirm ${modal.action}` : 'Confirm'}
        onClose={() => setModal(null)}
        onConfirm={(reason) => {
          if (!modal) return;
          const slug = encodeURIComponent(modal.store.slug);
          if (modal.action === 'verify' || modal.action === 'reject') {
            router.post(`/admin/stores/${slug}/verify`, {
              verification_status: modal.action === 'verify' ? 'verified' : 'rejected',
              reason,
            }, { preserveScroll: true, onSuccess: () => setModal(null) });
            return;
          }
          router.post(`/admin/stores/${slug}/${modal.action}`, { reason }, {
            preserveScroll: true,
            onSuccess: () => setModal(null),
          });
        }}
      />
    </PlatformAdminLayout>
  );
}
