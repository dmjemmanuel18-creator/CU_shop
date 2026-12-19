import { Link } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import { formatNaira } from '../../lib/format';

type Props = {
  badges: AdminBadges;
  kpis: {
    totalUsers: number;
    vendorsCount: number;
    suspendedUsers: number;
    activeStores: number;
    totalStores: number;
    proStores: number;
    activeProducts: number;
    totalOrders: number;
    grossSales: number;
    platformCommission: number;
    refundsTotal: number;
  };
  recentAuditLogs: {
    id: number;
    action: string;
    targetType: string;
    targetId: number;
    reason: string | null;
    actorName: string;
    createdAt: string | null;
  }[];
};

export default function Overview({ badges, kpis, recentAuditLogs }: Props) {
  return (
    <PlatformAdminLayout title="Platform overview" active="overview" badges={badges}>
      <section className="admin-stat-grid">
        <article className="admin-stat-card">
          <span className="admin-stat-icon admin-tone-green"><Icon name="wallet" size={18} /></span>
          <span className="admin-stat-label">Gross online sales</span>
          <strong>{formatNaira(kpis.grossSales)}</strong>
          <small>Commission: {formatNaira(kpis.platformCommission)} · Refunds: {formatNaira(kpis.refundsTotal)}</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-icon admin-tone-violet"><Icon name="store" size={18} /></span>
          <span className="admin-stat-label">Campus shops</span>
          <strong>{kpis.activeStores} / {kpis.totalStores}</strong>
          <small>{kpis.proStores} Pro · {badges.pendingVerifications} awaiting verification</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-icon admin-tone-amber"><Icon name="users" size={18} /></span>
          <span className="admin-stat-label">Users &amp; orders</span>
          <strong>{kpis.totalUsers} users</strong>
          <small>{kpis.vendorsCount} sellers · {kpis.totalOrders} orders · {kpis.suspendedUsers} suspended</small>
        </article>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">ACTION QUEUES</span>
            <h2>Items needing attention</h2>
          </div>
        </div>
        <div className="admin-setup-grid">
          <article className="admin-setup-card">
            <h3>Seller verifications</h3>
            <p>{badges.pendingVerifications} pending review</p>
            <Link href="/admin/verifications?status=pending" className="admin-text-link">Review verifications <Icon name="arrow-right" size={14} /></Link>
          </article>
          <article className="admin-setup-card">
            <h3>Refunds &amp; disputes</h3>
            <p>{badges.openRefunds} refund(s) · {badges.openDisputes} dispute(s)</p>
            <Link href="/admin/disputes" className="admin-text-link">Open queue <Icon name="arrow-right" size={14} /></Link>
          </article>
          <article className="admin-setup-card">
            <h3>Reports &amp; failed mail</h3>
            <p>{badges.openReports} open report(s) · {badges.failedNotifications} failed mail</p>
            <Link href="/admin/moderation" className="admin-text-link">Review moderation <Icon name="arrow-right" size={14} /></Link>
          </article>
        </div>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">AUDIT TRAIL</span>
            <h2>Recent privileged actions</h2>
          </div>
          <Link className="admin-button admin-button--outline" href="/admin/audit-logs">Full audit log</Link>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Recent privileged admin actions</caption>
            <thead>
              <tr><th scope="col">Action</th><th scope="col">Target</th><th scope="col">Actor</th><th scope="col">Reason</th></tr>
            </thead>
            <tbody>
              {recentAuditLogs.map((log) => (
                <tr key={log.id}>
                  <td><strong>{log.action}</strong></td>
                  <td>{log.targetType} #{log.targetId}</td>
                  <td>{log.actorName}</td>
                  <td>{log.reason || '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>
    </PlatformAdminLayout>
  );
}
