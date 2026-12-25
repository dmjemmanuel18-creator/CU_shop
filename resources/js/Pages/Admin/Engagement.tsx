import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import AccessibleDialog from '../../Components/AccessibleDialog';
import type { PaginatedData } from '../../types';

type NotifRow = {
  id: number;
  userId: number;
  userName: string;
  userEmail: string;
  type: string;
  title: string;
  body: string | null;
  actionUrl: string | null;
  isRead: boolean;
};

type FavRow = {
  id: number;
  userName: string;
  userEmail: string;
  favoritableType: string;
  targetName: string;
};

type CartRow = {
  id: number;
  userName: string;
  userEmail: string;
  productName: string;
  variantName: string | null;
  sellerName: string;
  quantity: number;
};

type Props = {
  badges: AdminBadges;
  userNotifications: PaginatedData<NotifRow>;
  favorites: PaginatedData<FavRow>;
  cartItems: PaginatedData<CartRow>;
  search: string;
  notifReadFilter: string;
  favTypeFilter: string;
  userOptions: { id: number; name: string; email: string }[];
  storeOptions: { id: number; name: string }[];
  productOptions: { id: number; name: string; storeName: string }[];
};

export default function Engagement({ badges, userNotifications, favorites, cartItems, search, notifReadFilter, favTypeFilter, userOptions, storeOptions, productOptions }: Props) {
  const [query, setQuery] = useState(search);
  const [notifOpen, setNotifOpen] = useState(false);
  const [editingNotif, setEditingNotif] = useState<NotifRow | null>(null);
  const [favOpen, setFavOpen] = useState(false);
  const [cartOpen, setCartOpen] = useState(false);

  const notifForm = useForm({
    audience: 'single' as 'single' | 'all' | 'customers' | 'vendors',
    user_id: userOptions[0]?.id ? String(userOptions[0].id) : '',
    type: 'announcement',
    title: '',
    body: '',
    action_url: '',
    is_read: false,
  });

  const favForm = useForm({
    user_id: userOptions[0]?.id ? String(userOptions[0].id) : '',
    favoritable_type: 'product' as 'product' | 'store',
    favoritable_id: productOptions[0]?.id ? String(productOptions[0].id) : '',
  });

  const cartForm = useForm({
    user_id: userOptions[0]?.id ? String(userOptions[0].id) : '',
    product_id: productOptions[0]?.id ? String(productOptions[0].id) : '',
    quantity: '1',
  });

  function submitNotif(e: FormEvent) {
    e.preventDefault();
    if (editingNotif) {
      notifForm.put(`/admin/user-notifications/${editingNotif.id}`, {
        preserveScroll: true,
        onSuccess: () => { setNotifOpen(false); setEditingNotif(null); },
      });
    } else {
      notifForm.post('/admin/user-notifications', {
        preserveScroll: true,
        onSuccess: () => setNotifOpen(false),
      });
    }
  }

  return (
    <PlatformAdminLayout title="Notifications, favorites & carts" active="engagement" badges={badges}>
      <section className="admin-panel" style={{ marginBottom: 18 }}>
        <div className="admin-list-toolbar">
          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              router.get('/admin/engagement', { q: query || undefined, notif_read: notifReadFilter, fav_type: favTypeFilter }, { preserveState: true, preserveScroll: true });
            }}
          >
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search user, email, notification, or product" />
          </form>
        </div>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">IN-APP ALERTS</span><h2>User notifications ({userNotifications.total})</h2></div>
          <button type="button" className="admin-button admin-button--primary" onClick={() => { setEditingNotif(null); notifForm.reset(); setNotifOpen(true); }}>+ Send notification</button>
        </div>
        <div className="admin-filter-tabs" style={{ marginBottom: 14 }}>
          {['all', 'unread', 'read'].map((nr) => (
            <button key={nr} type="button" className={notifReadFilter === nr ? 'is-active' : ''} onClick={() => router.get('/admin/engagement', { q: query || undefined, notif_read: nr, fav_type: favTypeFilter }, { preserveState: true, preserveScroll: true })}>
              {nr}
            </button>
          ))}
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">User in-app notifications</caption>
            <thead>
              <tr><th scope="col">Recipient</th><th scope="col">Title &amp; body</th><th scope="col">Status</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {userNotifications.data.map((n) => (
                <tr key={n.id}>
                  <td><strong>{n.userName}</strong><small>{n.userEmail}</small></td>
                  <td><strong>{n.title}</strong><small>{n.body || '-'}</small></td>
                  <td><span className={`admin-tag ${n.isRead ? 'admin-tag--live' : 'admin-tag--pending'}`}>{n.isRead ? 'Read' : 'Unread'}</span></td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Edit notification ${n.title} for ${n.userName}`}
                        onClick={() => {
                          setEditingNotif(n);
                          notifForm.setData({
                            audience: 'single',
                            user_id: String(n.userId),
                            type: n.type,
                            title: n.title,
                            body: n.body ?? '',
                            action_url: n.actionUrl ?? '',
                            is_read: n.isRead,
                          });
                          setNotifOpen(true);
                        }}
                      >
                        Edit
                      </button>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Delete notification ${n.title} for ${n.userName}`} onClick={() => { if (window.confirm(`Delete notification #${n.id}?`)) router.delete(`/admin/user-notifications/${n.id}`, { preserveScroll: true }); }}>Delete</button>
                    </div>
                  </td>
                </tr>
              ))}
              {userNotifications.data.length === 0 && (
                <tr><td colSpan={4} className="text-center py-6 text-slate-500">No notifications match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={userNotifications} label="notifications" />
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">SAVED ITEMS</span><h2>User favorites ({favorites.total})</h2></div>
          <button type="button" className="admin-button admin-button--outline" onClick={() => setFavOpen(true)}>+ Add favorite</button>
        </div>
        <div className="admin-filter-tabs" style={{ marginBottom: 14 }}>
          {['all', 'product', 'store'].map((ft) => (
            <button key={ft} type="button" className={favTypeFilter === ft ? 'is-active' : ''} onClick={() => router.get('/admin/engagement', { q: query || undefined, notif_read: notifReadFilter, fav_type: ft }, { preserveState: true, preserveScroll: true })}>
              {ft === 'all' ? 'All targets' : `${ft}s`}
            </button>
          ))}
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">User saved favorites</caption>
            <thead>
              <tr><th scope="col">User</th><th scope="col">Saved item / shop</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {favorites.data.map((fav) => (
                <tr key={fav.id}>
                  <td><strong>{fav.userName}</strong><small>{fav.userEmail}</small></td>
                  <td><strong>{fav.targetName}</strong><small>{fav.favoritableType}</small></td>
                  <td className="is-right">
                    <button type="button" className="admin-button admin-button--outline" aria-label={`Delete favorite ${fav.targetName} for ${fav.userName}`} onClick={() => router.delete(`/admin/favorites/${fav.id}`, { preserveScroll: true })}>Delete</button>
                  </td>
                </tr>
              ))}
              {favorites.data.length === 0 && (
                <tr><td colSpan={3} className="text-center py-6 text-slate-500">No favorites match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={favorites} label="favorites" />
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">ACTIVE CARTS</span><h2>Server cart items ({cartItems.total})</h2></div>
          <button type="button" className="admin-button admin-button--outline" onClick={() => setCartOpen(true)}>+ Add cart item</button>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Active server cart items</caption>
            <thead>
              <tr><th scope="col">Buyer</th><th scope="col">Product</th><th scope="col">Qty</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {cartItems.data.map((c) => (
                <tr key={c.id}>
                  <td><strong>{c.userName}</strong><small>{c.userEmail}</small></td>
                  <td><strong>{c.productName}{c.variantName ? ` (${c.variantName})` : ''}</strong><small>{c.sellerName}</small></td>
                  <td>{c.quantity}</td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Increase quantity of ${c.productName} for ${c.userName}`}
                        onClick={() => router.put(`/admin/cart-items/${c.id}`, { quantity: c.quantity + 1 }, { preserveScroll: true })}
                      >
                        +1 qty
                      </button>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Remove ${c.productName} from ${c.userName}'s cart`} onClick={() => router.delete(`/admin/cart-items/${c.id}`, { preserveScroll: true })}>Remove</button>
                    </div>
                  </td>
                </tr>
              ))}
              {cartItems.data.length === 0 && (
                <tr><td colSpan={4} className="text-center py-6 text-slate-500">No cart items match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={cartItems} label="cart items" />
      </section>

      <AccessibleDialog open={notifOpen} onClose={() => setNotifOpen(false)} ariaLabel="Notification dialog">
        <div className="admin-dialog-heading">
          <div><span className="admin-eyebrow">NOTIFICATION CRUD</span><h2>{editingNotif ? `Edit notification #${editingNotif.id}` : 'Send notification'}</h2></div>
          <button type="button" className="admin-dialog-close" onClick={() => setNotifOpen(false)} aria-label="Close">×</button>
        </div>
        <form onSubmit={submitNotif} className="admin-form-grid">
          {!editingNotif && (
            <>
              <label className="admin-field">Audience<select value={notifForm.data.audience} onChange={(e) => notifForm.setData('audience', e.target.value as 'single' | 'all' | 'customers' | 'vendors')}><option value="single">Single user</option><option value="all">All active users</option><option value="customers">All buyers</option><option value="vendors">All sellers</option></select></label>
              {notifForm.data.audience === 'single' && (
                <label className="admin-field">Recipient<select value={notifForm.data.user_id} onChange={(e) => notifForm.setData('user_id', e.target.value)} required>{userOptions.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}</select></label>
              )}
            </>
          )}
          <label className="admin-field">Type<input value={notifForm.data.type} onChange={(e) => notifForm.setData('type', e.target.value)} required /></label>
          <label className="admin-field admin-field--wide">Title<input value={notifForm.data.title} onChange={(e) => notifForm.setData('title', e.target.value)} required /></label>
          <label className="admin-field admin-field--wide">Body<textarea rows={2} value={notifForm.data.body} onChange={(e) => notifForm.setData('body', e.target.value)} /></label>
          <label className="admin-field admin-field--wide">Action URL<input value={notifForm.data.action_url} onChange={(e) => notifForm.setData('action_url', e.target.value)} placeholder="/explore" /></label>
          {editingNotif && (
            <label className="admin-checkbox-field admin-field--wide"><input type="checkbox" checked={notifForm.data.is_read} onChange={(e) => notifForm.setData('is_read', e.target.checked)} /><span><strong>Marked read</strong></span></label>
          )}
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setNotifOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={notifForm.processing}>Save notification</button>
          </div>
        </form>
      </AccessibleDialog>

      <AccessibleDialog open={favOpen} onClose={() => setFavOpen(false)} ariaLabel="Add favorite">
        <div className="admin-dialog-heading"><div><span className="admin-eyebrow">FAVORITE CRUD</span><h2>Add favorite</h2></div><button type="button" className="admin-dialog-close" onClick={() => setFavOpen(false)} aria-label="Close">×</button></div>
        <form onSubmit={(e) => { e.preventDefault(); favForm.post('/admin/favorites', { preserveScroll: true, onSuccess: () => setFavOpen(false) }); }} className="admin-form-grid">
          <label className="admin-field admin-field--wide">User<select value={favForm.data.user_id} onChange={(e) => favForm.setData('user_id', e.target.value)}>{userOptions.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}</select></label>
          <label className="admin-field">Type<select value={favForm.data.favoritable_type} onChange={(e) => favForm.setData({ ...favForm.data, favoritable_type: e.target.value as 'product' | 'store', favoritable_id: e.target.value === 'store' ? String(storeOptions[0]?.id ?? '') : String(productOptions[0]?.id ?? '') })}><option value="product">product</option><option value="store">store</option></select></label>
          <label className="admin-field">Target<select value={favForm.data.favoritable_id} onChange={(e) => favForm.setData('favoritable_id', e.target.value)}>{favForm.data.favoritable_type === 'store' ? storeOptions.map((s) => <option key={s.id} value={s.id}>{s.name}</option>) : productOptions.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
          <div className="admin-form-actions admin-field--wide"><button type="submit" className="admin-button admin-button--primary" disabled={favForm.processing}>Save favorite</button></div>
        </form>
      </AccessibleDialog>

      <AccessibleDialog open={cartOpen} onClose={() => setCartOpen(false)} ariaLabel="Add cart item">
        <div className="admin-dialog-heading"><div><span className="admin-eyebrow">CART CRUD</span><h2>Add item to user cart</h2></div><button type="button" className="admin-dialog-close" onClick={() => setCartOpen(false)} aria-label="Close">×</button></div>
        <form onSubmit={(e) => { e.preventDefault(); cartForm.post('/admin/cart-items', { preserveScroll: true, onSuccess: () => setCartOpen(false) }); }} className="admin-form-grid">
          <label className="admin-field admin-field--wide">User<select value={cartForm.data.user_id} onChange={(e) => cartForm.setData('user_id', e.target.value)}>{userOptions.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}</select></label>
          <label className="admin-field">Product<select value={cartForm.data.product_id} onChange={(e) => cartForm.setData('product_id', e.target.value)}>{productOptions.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.storeName})</option>)}</select></label>
          <label className="admin-field">Quantity<input type="number" min="1" max="99" value={cartForm.data.quantity} onChange={(e) => cartForm.setData('quantity', e.target.value)} required /></label>
          <div className="admin-form-actions admin-field--wide"><button type="submit" className="admin-button admin-button--primary" disabled={cartForm.processing}>Save cart item</button></div>
        </form>
      </AccessibleDialog>
    </PlatformAdminLayout>
  );
}
