import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import AccessibleDialog from '../../Components/AccessibleDialog';

type AdminUserRow = {
  id: number;
  name: string;
  email: string;
  role: string;
  adminRole?: 'buyer' | 'seller' | 'shop_owner' | 'admin';
  studentId: string | null;
  phone: string | null;
  whatsappNumber: string | null;
  telegramHandle?: string | null;
  snapchatHandle?: string | null;
  instagramHandle?: string | null;
  tiktokHandle?: string | null;
  telegramChatId: string | null;
  campusZone: string | null;
  pickupLocation: string | null;
  billingHostel: string | null;
  billingRoom: string | null;
  sellerTier: string;
  subscriptionStatus: string | null;
  nextPaymentAt: string | null;
  directTier?: string;
  directSubscriptionStatus?: string | null;
  directNextPaymentAt?: string | null;
  directVerified?: boolean;
  emailVerified: boolean;
  isSuspended: boolean;
  suspensionReason: string | null;
  storesCount: number;
  linkedStoresCount: number;
  ordersCount: number;
};

const ROLE_LABELS: Record<string, string> = {
  all: 'All',
  buyer: 'Buyer',
  customer: 'Buyer',
  seller: 'Seller',
  shop_owner: 'Shop owner',
  vendor: 'Seller',
  admin: 'Admin',
};

function effectiveAdminRole(user: AdminUserRow): 'buyer' | 'seller' | 'shop_owner' | 'admin' {
  if (user.adminRole) return user.adminRole;
  if (user.role === 'admin') return 'admin';
  if (user.role === 'customer') return 'buyer';
  if (['basic', 'paid'].includes(user.sellerTier) || user.storesCount > 0 || user.linkedStoresCount > 0) {
    return 'shop_owner';
  }
  return 'seller';
}

function tierSummaryLabel(user: AdminUserRow): string {
  const ar = effectiveAdminRole(user);
  if (ar === 'buyer' || ar === 'admin') return '';
  const directLabel = user.directTier === 'plus'
    ? `Direct Plus${user.directVerified ? ' · Verified' : ''}`
    : 'Direct Free';
  if (ar === 'seller') return directLabel;
  const shopLabel = user.sellerTier === 'paid'
    ? 'Shop Pro'
    : user.sellerTier === 'basic'
      ? 'Shop Basic'
      : 'No shop plan';
  return user.directTier === 'plus' ? `${shopLabel} · ${directLabel}` : shopLabel;
}

type Props = {
  badges: AdminBadges;
  search: string;
  roleFilter: string;
  statusFilter: string;
  campusZones: string[];
  users: { data: AdminUserRow[]; links: { url: string | null; label: string; active: boolean }[]; last_page: number };
};

export default function Users({ badges, users, search, roleFilter, statusFilter, campusZones }: Props) {
  const [query, setQuery] = useState(search);
  const [pendingAction, setPendingAction] = useState<{ user: AdminUserRow; mode: 'deactivate' | 'reactivate' | 'activate' | 'role'; nextRole?: string } | null>(null);
  const [formModalOpen, setFormModalOpen] = useState(false);
  const [editingUser, setEditingUser] = useState<AdminUserRow | null>(null);

  const form = useForm({
    name: '',
    email: '',
    password: '',
    role: 'buyer',
    student_id: '',
    phone: '',
    whatsapp_number: '',
    telegram_handle: '',
    snapchat_handle: '',
    instagram_handle: '',
    tiktok_handle: '',
    telegram_chat_id: '',
    campus_zone: '',
    pickup_location: '',
    billing_hostel: '',
    billing_room: '',
    seller_tier: 'none',
    subscription_status: 'active',
    next_payment_at: '',
    direct_tier: 'free',
    direct_subscription_status: 'active',
    direct_next_payment_at: '',
    subscription_days: '30',
    mark_verified: true,
    email_verified: true,
  });

  function filter(nextRole = roleFilter, nextStatus = statusFilter, q = query) {
    router.get('/admin/users', { role: nextRole, status: nextStatus, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    filter();
  }

  function openCreate() {
    setEditingUser(null);
    form.clearErrors();
    form.setData({
      name: '',
      email: '',
      password: '',
      role: 'seller',
      student_id: '',
      phone: '',
      whatsapp_number: '',
      telegram_handle: '',
      snapchat_handle: '',
      instagram_handle: '',
      telegram_chat_id: '',
      campus_zone: '',
      pickup_location: '',
      billing_hostel: '',
      billing_room: '',
      seller_tier: 'none',
      subscription_status: 'active',
      next_payment_at: '',
      direct_tier: 'free',
      direct_subscription_status: 'active',
      direct_next_payment_at: '',
      subscription_days: '30',
      mark_verified: true,
      email_verified: true,
    });
    setFormModalOpen(true);
  }

  function openEdit(user: AdminUserRow) {
    const ar = effectiveAdminRole(user);
    setEditingUser(user);
    form.clearErrors();
    form.setData({
      name: user.name,
      email: user.email,
      password: '',
      role: ar,
      student_id: user.studentId ?? '',
      phone: user.phone ?? '',
      whatsapp_number: user.whatsappNumber ?? '',
      telegram_handle: user.telegramHandle ?? '',
      snapchat_handle: user.snapchatHandle ?? '',
      instagram_handle: user.instagramHandle ?? '',
      tiktok_handle: user.tiktokHandle ?? '',
      telegram_chat_id: user.telegramChatId ?? '',
      campus_zone: user.campusZone ?? '',
      pickup_location: user.pickupLocation ?? '',
      billing_hostel: user.billingHostel ?? '',
      billing_room: user.billingRoom ?? '',
      seller_tier: ar === 'seller' ? 'none' : (user.sellerTier || 'none'),
      subscription_status: user.subscriptionStatus || 'active',
      next_payment_at: user.nextPaymentAt ?? '',
      direct_tier: user.directTier === 'plus' ? 'plus' : 'free',
      direct_subscription_status: user.directSubscriptionStatus || 'active',
      direct_next_payment_at: user.directNextPaymentAt ?? '',
      subscription_days: '30',
      mark_verified: user.emailVerified,
      email_verified: user.emailVerified,
    });
    setFormModalOpen(true);
  }

  function submitForm(e: FormEvent) {
    e.preventDefault();
    if (editingUser) {
      form.put(`/admin/users/${editingUser.id}`, {
        preserveScroll: true,
        onSuccess: () => {
          setFormModalOpen(false);
          setEditingUser(null);
        },
      });
    } else {
      form.post('/admin/users', {
        preserveScroll: true,
        onSuccess: () => {
          setFormModalOpen(false);
          form.reset();
        },
      });
    }
  }

  return (
    <PlatformAdminLayout title="Users" active="users" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'buyer', 'seller', 'shop_owner', 'admin'].map((r) => (
              <button key={r} type="button" className={roleFilter === r ? 'is-active' : ''} onClick={() => filter(r, statusFilter)}>{ROLE_LABELS[r] ?? r}</button>
            ))}
            <button type="button" className={statusFilter === 'unverified' ? 'is-active' : ''} onClick={() => filter(roleFilter, statusFilter === 'unverified' ? 'all' : 'unverified')}>Pending activation</button>
            <button type="button" className={statusFilter === 'suspended' ? 'is-active' : ''} onClick={() => filter(roleFilter, statusFilter === 'suspended' ? 'all' : 'suspended')}>Deactivated</button>
          </div>
          <div className="platform-inline-actions">
            <form className="admin-search-field" onSubmit={submitSearch}>
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search name, email, Matric/Reg No." />
            </form>
            <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>+ Create user</button>
          </div>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Platform user accounts</caption>
            <thead>
              <tr><th scope="col">User</th><th scope="col">Role / Tier</th><th scope="col">Activity</th><th scope="col">Status</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {users.data.map((user) => {
                const ar = effectiveAdminRole(user);
                const tierText = tierSummaryLabel(user);
                return (
                <tr key={user.id}>
                  <td><strong>{user.name}</strong><small>{user.email}{user.studentId ? ` · ${user.studentId}` : ''}</small></td>
                  <td><span>{ROLE_LABELS[ar] ?? ar}</span>{tierText && <small>{tierText}</small>}</td>
                  <td>{user.storesCount} owned · {user.linkedStoresCount} linked · {user.ordersCount} orders</td>
                  <td>
                    <span className={`admin-tag ${user.isSuspended ? 'admin-tag--cancelled' : user.emailVerified ? 'admin-tag--live' : 'admin-tag--pending'}`}>
                      {user.isSuspended ? 'Deactivated' : user.emailVerified ? 'Active' : 'Pending activation'}
                    </span>
                    {user.suspensionReason && <small>{user.suspensionReason}</small>}
                  </td>
                  <td className="is-right">
                    <div className="platform-inline-actions admin-table-actions">
                      <select
                        className="admin-table-select"
                        aria-label={`Change role for ${user.name}`}
                        value={ar}
                        onChange={(e) => {
                          const nextRole = e.target.value;
                          if (nextRole !== ar) {
                            setPendingAction({ user, mode: 'role', nextRole });
                          }
                        }}
                      >
                        <option value="buyer">Buyer</option>
                        <option value="seller">Seller</option>
                        <option value="shop_owner">Shop owner</option>
                        <option value="admin">Admin</option>
                      </select>
                      <span className="admin-table-actions-divider" aria-hidden="true" />
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Edit user ${user.name}`} onClick={() => openEdit(user)}>Edit</button>
                      {!user.isSuspended && !user.emailVerified && (
                        <button type="button" className="admin-button admin-button--outline" aria-label={`Activate ${user.name}`} onClick={() => setPendingAction({ user, mode: 'activate' })}>Activate</button>
                      )}
                      {user.isSuspended ? (
                        <button type="button" className="admin-button admin-button--outline" aria-label={`Reactivate ${user.name}`} onClick={() => setPendingAction({ user, mode: 'reactivate' })}>Reactivate</button>
                      ) : user.role !== 'admin' ? (
                        <button type="button" className="admin-button admin-button--outline admin-button--danger" aria-label={`Deactivate ${user.name}`} onClick={() => setPendingAction({ user, mode: 'deactivate' })}>Deactivate</button>
                      ) : null}
                      {user.role !== 'admin' && (
                        <button
                          type="button"
                          className="admin-button admin-button--outline admin-button--danger"
                          aria-label={`Delete user ${user.name}`}
                          onClick={() => {
                            if (window.confirm(`Delete user "${user.email}" permanently?`)) {
                              router.delete(`/admin/users/${user.id}`, { preserveScroll: true });
                            }
                          }}
                        >
                          Delete
                        </button>
                      )}
                    </div>
                  </td>
                </tr>
                );
              })}
            </tbody>
          </table>
        </div>

        {users.last_page > 1 && (
          <nav className="admin-pagination" aria-label="User pages">
            {users.links.map((p, i) => <Link key={i} href={p.url ?? '#'} aria-current={p.active ? 'page' : undefined} className={`${p.active ? 'is-active' : ''}${p.url ? '' : ' is-disabled'}`}>{p.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}
          </nav>
        )}
      </section>

      <AccessibleDialog
        open={formModalOpen}
        onClose={() => setFormModalOpen(false)}
        ariaLabel={editingUser ? 'Edit user' : 'Create user'}
      >
        <div className="admin-dialog-heading">
              <div>
                <span className="admin-eyebrow">USER ACCOUNT CRUD</span>
                <h2>{editingUser ? `Edit ${editingUser.name}` : 'Create user account'}</h2>
              </div>
              <button type="button" className="admin-dialog-close" onClick={() => setFormModalOpen(false)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitForm} className="admin-form-grid">
              <label className="admin-field">
                Full name
                <input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                {form.errors.name && <small className="admin-field-error">{form.errors.name}</small>}
              </label>
              <label className="admin-field">
                Email / Gmail
                <input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} required />
                {form.errors.email && <small className="admin-field-error">{form.errors.email}</small>}
              </label>
              <label className="admin-field">
                {editingUser ? 'New password (optional)' : 'Password (min 8 chars)'}
                <input type="password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} required={!editingUser} minLength={8} />
                {form.errors.password && <small className="admin-field-error">{form.errors.password}</small>}
              </label>
              <label className="admin-field">
                Role
                <select
                  value={form.data.role}
                  onChange={(e) => {
                    const nextRole = e.target.value;
                    form.setData((current) => ({
                      ...current,
                      role: nextRole,
                      seller_tier: nextRole === 'shop_owner'
                        ? (['basic', 'paid'].includes(current.seller_tier) ? current.seller_tier : 'basic')
                        : 'none',
                      direct_tier: nextRole === 'buyer' || nextRole === 'admin' ? 'free' : current.direct_tier,
                    }));
                  }}
                >
                  <option value="buyer">Buyer</option>
                  <option value="seller">Seller (Direct · No shop)</option>
                  <option value="shop_owner">Shop owner</option>
                  <option value="admin">Platform Admin</option>
                </select>
                {form.errors.role && <small className="admin-field-error">{form.errors.role}</small>}
              </label>
              <label className="admin-field">
                Matric/Reg No.
                <input value={form.data.student_id} onChange={(e) => form.setData('student_id', e.target.value)} placeholder="25XX00000/2X0XXXX" />
                {form.errors.student_id && <small className="admin-field-error">{form.errors.student_id}</small>}
              </label>
              <label className="admin-field">
                Phone
                <input value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
              </label>
              <label className="admin-field">
                WhatsApp
                <input value={form.data.whatsapp_number} onChange={(e) => form.setData('whatsapp_number', e.target.value)} />
              </label>
              <label className="admin-field">
                Telegram handle
                <input value={form.data.telegram_handle} onChange={(e) => form.setData('telegram_handle', e.target.value)} placeholder="@username" />
              </label>
              <label className="admin-field">
                Snapchat username
                <input value={form.data.snapchat_handle} onChange={(e) => form.setData('snapchat_handle', e.target.value)} placeholder="username" />
              </label>
              <label className="admin-field">
                Instagram handle
                <input value={form.data.instagram_handle} onChange={(e) => form.setData('instagram_handle', e.target.value)} placeholder="@username" />
              </label>
              <label className="admin-field">
                TikTok handle
                <input value={form.data.tiktok_handle} onChange={(e) => form.setData('tiktok_handle', e.target.value)} placeholder="@username" />
              </label>
              <label className="admin-field">
                Telegram chat ID
                <input value={form.data.telegram_chat_id} onChange={(e) => form.setData('telegram_chat_id', e.target.value)} />
              </label>
              <label className="admin-field">
                Hostel / billing hall
                <select value={form.data.billing_hostel} onChange={(e) => form.setData('billing_hostel', e.target.value)}>
                  <option value="">None</option>
                  {campusZones.map((z) => <option key={z} value={z}>{z}</option>)}
                </select>
              </label>
              <label className="admin-field">
                Billing room
                <input value={form.data.billing_room} onChange={(e) => form.setData('billing_room', e.target.value)} />
              </label>
              {form.data.role === 'seller' && (
                <>
                  <label className="admin-field">
                    Direct seller tier
                    <select value={form.data.direct_tier} onChange={(e) => form.setData('direct_tier', e.target.value)}>
                      <option value="free">Direct Free (10 items, 20% split)</option>
                      <option value="plus">Direct Plus (Unlimited, 15% split, verified)</option>
                    </select>
                  </label>
                  {editingUser ? (
                    <>
                      <label className="admin-field">
                        Direct subscription status
                        <select value={form.data.direct_subscription_status} onChange={(e) => form.setData('direct_subscription_status', e.target.value)}>
                          <option value="active">active</option>
                          <option value="non_renewing">non_renewing</option>
                          <option value="grace_period">grace_period</option>
                          <option value="cancelled">cancelled</option>
                          <option value="expired">expired</option>
                        </select>
                      </label>
                      <label className="admin-field">
                        Direct next payment / expiry
                        <input type="date" value={form.data.direct_next_payment_at} onChange={(e) => form.setData('direct_next_payment_at', e.target.value)} />
                      </label>
                    </>
                  ) : (
                    <label className="admin-field">
                      Active days (if Direct Plus)
                      <input type="number" min="1" max="3650" value={form.data.subscription_days} onChange={(e) => form.setData('subscription_days', e.target.value)} />
                    </label>
                  )}
                </>
              )}
              {form.data.role === 'shop_owner' && (
                <>
                  <label className="admin-field">
                    Shop tier
                    <select value={form.data.seller_tier} onChange={(e) => form.setData('seller_tier', e.target.value)}>
                      <option value="basic">Shop Basic (₦2,500/mo)</option>
                      <option value="paid">Shop Pro (₦5,000/mo)</option>
                      <option value="none">None (Locked / no shop plan)</option>
                    </select>
                  </label>
                  <label className="admin-field">
                    Direct seller tier
                    <select value={form.data.direct_tier} onChange={(e) => form.setData('direct_tier', e.target.value)}>
                      <option value="free">Direct Free (10 items, 20% split)</option>
                      <option value="plus">Direct Plus (Unlimited, 15% split, verified)</option>
                    </select>
                  </label>
                  {editingUser ? (
                    <>
                      <label className="admin-field">
                        Shop subscription status
                        <select value={form.data.subscription_status} onChange={(e) => form.setData('subscription_status', e.target.value)}>
                          <option value="active">active</option>
                          <option value="non_renewing">non_renewing</option>
                          <option value="grace_period">grace_period</option>
                          <option value="cancelled">cancelled</option>
                          <option value="expired">expired</option>
                        </select>
                      </label>
                      <label className="admin-field">
                        Shop next payment / expiry
                        <input type="date" value={form.data.next_payment_at} onChange={(e) => form.setData('next_payment_at', e.target.value)} />
                      </label>
                    </>
                  ) : (
                    <label className="admin-field">
                      Active days (Basic / Pro / Plus)
                      <input type="number" min="1" max="3650" value={form.data.subscription_days} onChange={(e) => form.setData('subscription_days', e.target.value)} />
                    </label>
                  )}
                </>
              )}
              <label className="admin-checkbox-field admin-field--wide">
                <input
                  type="checkbox"
                  checked={editingUser ? form.data.email_verified : form.data.mark_verified}
                  onChange={(e) => {
                    if (editingUser) form.setData('email_verified', e.target.checked);
                    else form.setData('mark_verified', e.target.checked);
                  }}
                />
                <span><strong>Email verified / activated</strong><small>Allows immediate login without email activation link.</small></span>
              </label>
              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setFormModalOpen(false)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>{form.processing ? 'Saving…' : editingUser ? 'Save user' : 'Create user'}</button>
              </div>
            </form>
      </AccessibleDialog>

      <AdminReasonModal
        open={Boolean(pendingAction)}
        title={
          pendingAction?.mode === 'role'
            ? `Change ${pendingAction.user.name} role to ${ROLE_LABELS[pendingAction.nextRole ?? ''] ?? pendingAction.nextRole}`
            : pendingAction?.mode === 'deactivate'
              ? `Deactivate ${pendingAction.user.name}`
              : pendingAction?.mode === 'activate'
                ? `Activate ${pendingAction.user.name}`
                : `Reactivate ${pendingAction?.user.name ?? ''}`
        }
        description={
          pendingAction?.mode === 'role'
            ? 'Updates platform privileges and records the change in the audit log.'
            : pendingAction?.mode === 'deactivate'
              ? 'Deactivated accounts are immediately signed out across all sessions, blocked from logging in or resetting passwords, and all of their storefronts and listings are disabled.'
              : pendingAction?.mode === 'activate'
                ? 'Marks this account as email-verified so the user can sign in.'
                : 'Restores account access and any stores automatically disabled during deactivation.'
        }
        confirmLabel={
          pendingAction?.mode === 'role'
            ? 'Update role'
            : pendingAction?.mode === 'deactivate'
              ? 'Deactivate account'
              : pendingAction?.mode === 'activate'
                ? 'Activate account'
                : 'Reactivate account'
        }
        onClose={() => setPendingAction(null)}
        onConfirm={(reason) => {
          if (!pendingAction) return;
          if (pendingAction.mode === 'role') {
            router.post(`/admin/users/${pendingAction.user.id}/role`, { role: pendingAction.nextRole, reason }, {
              preserveScroll: true,
              onSuccess: () => setPendingAction(null),
            });
            return;
          }
          router.post(`/admin/users/${pendingAction.user.id}/${pendingAction.mode}`, { reason }, {
            preserveScroll: true,
            onSuccess: () => setPendingAction(null),
          });
        }}
      />
    </PlatformAdminLayout>
  );
}
