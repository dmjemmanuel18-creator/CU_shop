import { router } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';

type Props = {
  badges: AdminBadges;
  subscriptions: {
    id: number;
    name: string;
    email: string;
    sellerTier: string;
    subscriptionStatus: string | null;
    nextPaymentAt: string | null;
  }[];
  notifications: {
    id: number;
    recipient: string;
    channel: string;
    eventType: string;
    subject: string | null;
    status: string;
    errorMessage: string | null;
    attempts: number;
    sentAt: string | null;
  }[];
};

export default function Operations({ badges, subscriptions, notifications }: Props) {
  return (
    <PlatformAdminLayout title="Subscriptions & notifications" active="operations" badges={badges}>
      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">SUBSCRIPTION BILLING</span><h2>Seller subscriptions ({subscriptions.length})</h2></div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Seller</th><th>Tier</th><th>Status</th><th>Next payment</th></tr>
            </thead>
            <tbody>
              {subscriptions.map((sub) => (
                <tr key={sub.id}>
                  <td><strong>{sub.name}</strong><small>{sub.email}</small></td>
                  <td><span className="admin-tag">{sub.sellerTier}</span></td>
                  <td>{sub.subscriptionStatus || '—'}</td>
                  <td>{sub.nextPaymentAt ? new Date(sub.nextPaymentAt).toLocaleDateString('en-NG') : '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">TRANSACTIONAL DELIVERY</span><h2>Notification logs ({notifications.length})</h2></div>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Recipient</th><th>Event / Subject</th><th>Status</th><th>Attempts</th><th className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {notifications.map((log) => (
                <tr key={log.id}>
                  <td><strong>{log.recipient}</strong><small>{log.channel}</small></td>
                  <td><strong>{log.eventType}</strong><small>{log.subject || '—'}{log.errorMessage ? ` · ${log.errorMessage}` : ''}</small></td>
                  <td><span className={`admin-tag ${log.status === 'sent' ? 'admin-tag--live' : log.status === 'failed' ? 'admin-tag--cancelled' : 'admin-tag--pending'}`}>{log.status}</span></td>
                  <td>{log.attempts}</td>
                  <td className="is-right">
                    {log.status === 'failed' && (
                      <button type="button" className="admin-button admin-button--outline" onClick={() => router.post(`/admin/notifications/${log.id}/retry`, {}, { preserveScroll: true })}>Retry</button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>
    </PlatformAdminLayout>
  );
}
