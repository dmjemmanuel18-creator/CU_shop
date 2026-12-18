import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import AccessibleDialog from '../../Components/AccessibleDialog';
import type { PaginatedData } from '../../types';

type VendorOption = {
  id: number;
  name: string;
  email: string;
  sellerTier: string;
  subscriptionStatus: string | null;
  nextPaymentAt: string | null;
  directTier?: string;
  directSubscriptionStatus?: string | null;
  directNextPaymentAt?: string | null;
};

type SubscriptionRow = {
  id: number;
  name: string;
  email: string;
  sellerTier: string;
  subscriptionStatus: string | null;
  nextPaymentAt: string | null;
  directTier?: string;
  directSubscriptionStatus?: string | null;
  directNextPaymentAt?: string | null;
  directVerified?: boolean;
};

type NotificationLogRow = {
  id: number;
  recipient: string;
  channel: string;
  eventType: string;
  subject: string | null;
  status: string;
  errorMessage: string | null;
  attempts: number;
  sentAt: string | null;
};

type Props = {
  badges: AdminBadges;
  vendorOptions: VendorOption[];
  subscriptions: PaginatedData<SubscriptionRow>;
  notifications: PaginatedData<NotificationLogRow>;
  search: string;
  tierFilter: string;
  subStatusFilter: string;
  logStatusFilter: string;
  channelFilter: string;
};

export default function Operations({ badges, subscriptions, notifications, vendorOptions, search, tierFilter, subStatusFilter, logStatusFilter, channelFilter }: Props) {
  const [query, setQuery] = useState(search);
  const [subModalOpen, setSubModalOpen] = useState(false);
  const [directSubModalOpen, setDirectSubModalOpen] = useState(false);
  const [selectedVendorId, setSelectedVendorId] = useState<string>(vendorOptions[0]?.id ? String(vendorOptions[0].id) : '');

  const subForm = useForm({
    seller_tier: 'basic',
    subscription_status: 'active',
    next_payment_at: '',
    reason: '',
  });

  const directSubForm = useForm({
    direct_tier: 'free',
    direct_subscription_status: 'active',
    direct_next_payment_at: '',
    reason: '',
  });

  function openSubscriptionModal(vendorId?: number) {
    const match = vendorOptions.find((v) => v.id === vendorId) ?? vendorOptions[0];
    if (!match) return;
    setSelectedVendorId(String(match.id));
    subForm.setData({
      seller_tier: match.sellerTier || 'basic',
      subscription_status: match.subscriptionStatus || 'active',
      next_payment_at: match.nextPaymentAt ?? '',
      reason: '',
    });
    setSubModalOpen(true);
  }

  function openDirectSubscriptionModal(vendorId?: number) {
    const match = vendorOptions.find((v) => v.id === vendorId) ?? vendorOptions[0];
    if (!match) return;
    setSelectedVendorId(String(match.id));
    directSubForm.setData({
      direct_tier: match.directTier || 'free',
      direct_subscription_status: match.directSubscriptionStatus || 'active',
      direct_next_payment_at: match.directNextPaymentAt ?? '',
      reason: '',
    });
    setDirectSubModalOpen(true);
  }

  function submitSubscription(e: FormEvent) {
    e.preventDefault();
    if (!selectedVendorId) return;
    subForm.put(`/admin/subscriptions/${selectedVendorId}`, {
      preserveScroll: true,
      onSuccess: () => setSubModalOpen(false),
    });
  }

  function submitDirectSubscription(e: FormEvent) {
    e.preventDefault();
    if (!selectedVendorId) return;
    directSubForm.put(`/admin/direct-subscriptions/${selectedVendorId}`, {
      preserveScroll: true,
      onSuccess: () => setDirectSubModalOpen(false),
    });
  }

  return (
    <PlatformAdminLayout title="Subscriptions & notifications" active="operations" badges={badges}>
      <section className="admin-panel" style={{ marginBottom: 18 }}>
        <div className="admin-list-toolbar">
          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              router.get('/admin/operations', { q: query || undefined, tier: tierFilter, sub_status: subStatusFilter, log_status: logStatusFilter, channel: channelFilter }, { preserveState: true, preserveScroll: true });
            }}
          >
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search seller, email, recipient, or event" />
          </form>
        </div>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">SUBSCRIPTION BILLING</span><h2>Seller subscriptions ({subscriptions.total})</h2></div>
          {vendorOptions.length > 0 && (
            <div className="platform-inline-actions">
              <button type="button" className="admin-button admin-button--outline" onClick={() => openDirectSubscriptionModal()}>Manage Direct tier</button>
              <button type="button" className="admin-button admin-button--primary" onClick={() => openSubscriptionModal()}>Assign / edit shop plan</button>
            </div>
          )}
        </div>
        <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
          <div className="admin-filter-tabs">
            {[
              { key: 'all', label: 'All' },
              { key: 'direct_free', label: 'Direct Free' },
              { key: 'direct_plus', label: 'Direct Plus' },
              { key: 'basic', label: 'Basic' },
              { key: 'paid', label: 'Pro' },
              { key: 'none', label: 'No shop plan' },
            ].map((t) => (
              <button key={t.key} type="button" className={tierFilter === t.key ? 'is-active' : ''} onClick={() => router.get('/admin/operations', { q: query || undefined, tier: t.key, sub_status: subStatusFilter, log_status: logStatusFilter, channel: channelFilter }, { preserveState: true, preserveScroll: true })}>
                {t.label}
              </button>
            ))}
            {['all', 'active', 'non_renewing', 'grace_period', 'cancelled', 'expired'].map((ss) => (
              <button key={ss} type="button" className={subStatusFilter === ss ? 'is-active' : ''} onClick={() => router.get('/admin/operations', { q: query || undefined, tier: tierFilter, sub_status: ss, log_status: logStatusFilter, channel: channelFilter }, { preserveState: true, preserveScroll: true })}>
                {ss === 'all' ? 'All statuses' : ss.replaceAll('_', ' ')}
              </button>
            ))}
          </div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Seller subscriptions</caption>
            <thead>
              <tr><th scope="col">Seller</th><th scope="col">Shop tier</th><th scope="col">Shop status</th><th scope="col">Direct tier</th><th scope="col">Next payment</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {subscriptions.data.map((sub) => (
                <tr key={sub.id}>
                  <td><strong>{sub.name}</strong><small>{sub.email}</small></td>
                  <td><span className="admin-tag">{sub.sellerTier}</span></td>
                  <td>{sub.subscriptionStatus || '—'}</td>
                  <td>
                    <span className={`admin-tag${sub.directTier === 'plus' ? ' admin-tag--live' : ''}`}>
                      {sub.directTier === 'plus' ? 'Direct Plus' : 'Direct Free'}
                      {sub.directVerified ? ' · verified' : ''}
                    </span>
                    <small style={{ display: 'block', marginTop: 2 }}>
                      {sub.directSubscriptionStatus ? sub.directSubscriptionStatus.replaceAll('_', ' ') : (sub.directTier === 'plus' ? 'active' : 'free')}
                    </small>
                  </td>
                  <td>{sub.nextPaymentAt ? new Date(sub.nextPaymentAt).toLocaleDateString('en-NG') : (sub.directNextPaymentAt ? new Date(sub.directNextPaymentAt).toLocaleDateString('en-NG') : '—')}</td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Edit direct tier for ${sub.name}`} onClick={() => openDirectSubscriptionModal(sub.id)}>Direct tier</button>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Edit subscription for ${sub.name}`} onClick={() => openSubscriptionModal(sub.id)}>Shop plan</button>
                    </div>
                  </td>
                </tr>
              ))}
              {subscriptions.data.length === 0 && (
                <tr><td colSpan={6} className="text-center py-6 text-slate-500">No subscriptions match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={subscriptions} label="subscriptions" />
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">TRANSACTIONAL DELIVERY</span><h2>Notification logs ({notifications.total})</h2></div>
        </div>
        <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
          <div className="admin-filter-tabs">
            {['all', 'sent', 'failed', 'pending'].map((ls) => (
              <button key={ls} type="button" className={logStatusFilter === ls ? 'is-active' : ''} onClick={() => router.get('/admin/operations', { q: query || undefined, tier: tierFilter, sub_status: subStatusFilter, log_status: ls, channel: channelFilter }, { preserveState: true, preserveScroll: true })}>
                {ls}
              </button>
            ))}
            {['all', 'mail', 'whatsapp', 'telegram'].map((ch) => (
              <button key={ch} type="button" className={channelFilter === ch ? 'is-active' : ''} onClick={() => router.get('/admin/operations', { q: query || undefined, tier: tierFilter, sub_status: subStatusFilter, log_status: logStatusFilter, channel: ch }, { preserveState: true, preserveScroll: true })}>
                {ch === 'all' ? 'All channels' : ch}
              </button>
            ))}
          </div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Transactional notification logs</caption>
            <thead>
              <tr><th scope="col">Recipient</th><th scope="col">Event / Subject</th><th scope="col">Status</th><th scope="col">Attempts</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {notifications.data.map((log) => (
                <tr key={log.id}>
                  <td><strong>{log.recipient}</strong><small>{log.channel}</small></td>
                  <td><strong>{log.eventType}</strong><small>{log.subject || '—'}{log.errorMessage ? ` · ${log.errorMessage}` : ''}</small></td>
                  <td><span className={`admin-tag ${log.status === 'sent' ? 'admin-tag--live' : log.status === 'failed' ? 'admin-tag--cancelled' : 'admin-tag--pending'}`}>{log.status}</span></td>
                  <td>{log.attempts}</td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      {log.status === 'failed' && (
                        <button type="button" className="admin-button admin-button--outline" aria-label={`Retry notification log #${log.id} to ${log.recipient}`} onClick={() => router.post(`/admin/notifications/${log.id}/retry`, {}, { preserveScroll: true })}>Retry</button>
                      )}
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Delete notification log #${log.id} to ${log.recipient}`} onClick={() => { if (window.confirm(`Delete log #${log.id}?`)) router.delete(`/admin/notifications/${log.id}`, { preserveScroll: true }); }}>Delete</button>
                    </div>
                  </td>
                </tr>
              ))}
              {notifications.data.length === 0 && (
                <tr><td colSpan={5} className="text-center py-6 text-slate-500">No notification logs match the current filter.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={notifications} label="notification logs" />
      </section>

      <AccessibleDialog open={subModalOpen} onClose={() => setSubModalOpen(false)} ariaLabel="Manage seller subscription">
        <div className="admin-dialog-heading">
          <div><span className="admin-eyebrow">SUBSCRIPTION CRUD</span><h2>Assign or update seller plan</h2></div>
          <button type="button" className="admin-dialog-close" onClick={() => setSubModalOpen(false)} aria-label="Close">×</button>
        </div>
        <form onSubmit={submitSubscription} className="admin-form-grid">
          <label className="admin-field admin-field--wide">
            Vendor account
            <select
              value={selectedVendorId}
              onChange={(e) => {
                setSelectedVendorId(e.target.value);
                const match = vendorOptions.find((v) => String(v.id) === e.target.value);
                if (match) {
                  subForm.setData({
                    ...subForm.data,
                    seller_tier: match.sellerTier || 'basic',
                    subscription_status: match.subscriptionStatus || 'active',
                    next_payment_at: match.nextPaymentAt ?? '',
                  });
                }
              }}
            >
              {vendorOptions.map((v) => <option key={v.id} value={v.id}>{v.name} ({v.email}) · {v.sellerTier}</option>)}
            </select>
          </label>
          <label className="admin-field">Tier<select value={subForm.data.seller_tier} onChange={(e) => subForm.setData('seller_tier', e.target.value)}><option value="none">none (No shop access)</option><option value="basic">basic</option><option value="paid">paid (Pro)</option></select></label>
          <label className="admin-field">Status<select value={subForm.data.subscription_status} onChange={(e) => subForm.setData('subscription_status', e.target.value)}><option value="active">active</option><option value="non_renewing">non_renewing</option><option value="cancelled">cancelled</option><option value="expired">expired</option></select></label>
          <label className="admin-field">Next billing / expiry<input type="date" value={subForm.data.next_payment_at} onChange={(e) => subForm.setData('next_payment_at', e.target.value)} /></label>
          <label className="admin-field admin-field--wide">Audit reason (optional)<input value={subForm.data.reason} onChange={(e) => subForm.setData('reason', e.target.value)} /></label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setSubModalOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={subForm.processing}>Save subscription</button>
          </div>
        </form>
      </AccessibleDialog>

      <AccessibleDialog open={directSubModalOpen} onClose={() => setDirectSubModalOpen(false)} ariaLabel="Manage direct seller tier">
        <div className="admin-dialog-heading">
          <div><span className="admin-eyebrow">DIRECT SELLER TIER</span><h2>Assign or update Free / Plus</h2></div>
          <button type="button" className="admin-dialog-close" onClick={() => setDirectSubModalOpen(false)} aria-label="Close">×</button>
        </div>
        <form onSubmit={submitDirectSubscription} className="admin-form-grid">
          <label className="admin-field admin-field--wide">
            Vendor account
            <select
              value={selectedVendorId}
              onChange={(e) => {
                setSelectedVendorId(e.target.value);
                const match = vendorOptions.find((v) => String(v.id) === e.target.value);
                if (match) {
                  directSubForm.setData({
                    ...directSubForm.data,
                    direct_tier: match.directTier || 'free',
                    direct_subscription_status: match.directSubscriptionStatus || 'active',
                    direct_next_payment_at: match.directNextPaymentAt ?? '',
                  });
                }
              }}
            >
              {vendorOptions.map((v) => <option key={v.id} value={v.id}>{v.name} ({v.email}) · Direct {v.directTier || 'free'}</option>)}
            </select>
          </label>
          <label className="admin-field">Direct tier<select value={directSubForm.data.direct_tier} onChange={(e) => directSubForm.setData('direct_tier', e.target.value)}><option value="free">free (10 items, 20% split)</option><option value="plus">plus (unlimited, 15% split, verified)</option></select></label>
          <label className="admin-field">Status<select value={directSubForm.data.direct_subscription_status} onChange={(e) => directSubForm.setData('direct_subscription_status', e.target.value)}><option value="active">active</option><option value="non_renewing">non_renewing</option><option value="grace_period">grace_period</option><option value="cancelled">cancelled</option><option value="expired">expired</option></select></label>
          <label className="admin-field">Next billing / expiry<input type="date" value={directSubForm.data.direct_next_payment_at} onChange={(e) => directSubForm.setData('direct_next_payment_at', e.target.value)} /></label>
          <label className="admin-field admin-field--wide">Audit reason (optional)<input value={directSubForm.data.reason} onChange={(e) => directSubForm.setData('reason', e.target.value)} /></label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setDirectSubModalOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={directSubForm.processing}>Save direct tier</button>
          </div>
        </form>
      </AccessibleDialog>
    </PlatformAdminLayout>
  );
}
