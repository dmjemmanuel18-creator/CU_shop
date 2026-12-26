import { formatDateTime } from '../../lib/format';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';

type LogRow = {
  id: number;
  action: string;
  targetType: string;
  targetId: number;
  reason: string | null;
  ipAddress: string | null;
  actorName: string;
  actorEmail: string;
  createdAt: string | null;
};

type Props = {
  badges: AdminBadges;
  actionFilter: string;
  logs: { data: LogRow[]; links: { url: string | null; label: string; active: boolean }[]; last_page: number };
};

export default function AuditLogs({ badges, logs, actionFilter }: Props) {
  const [query, setQuery] = useState(actionFilter);

  function submit(e: FormEvent) {
    e.preventDefault();
    router.get('/admin/audit-logs', { action: query || undefined }, { preserveState: true, replace: true });
  }

  return (
    <PlatformAdminLayout title="Audit logs" active="audit" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-section-heading" style={{ marginBottom: 0 }}>
            <div><span className="admin-eyebrow">APPEND-ONLY SECURITY TRAIL</span><h2>Privileged actions</h2></div>
          </div>
          <div className="platform-inline-actions">
            <a className="admin-button admin-button--outline" href="/admin/export/audit-logs.csv">Export CSV</a>
            <form className="admin-search-field" onSubmit={submit}>
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Filter by action (e.g. store.suspended)" />
            </form>
          </div>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Platform administration audit logs</caption>
            <thead>
              <tr><th scope="col">Action</th><th scope="col">Target</th><th scope="col">Actor</th><th scope="col">Reason</th><th scope="col">Timestamp</th></tr>
            </thead>
            <tbody>
              {logs.data.map((log) => (
                <tr key={log.id}>
                  <td><strong>{log.action}</strong><small>{log.ipAddress || 'CLI'}</small></td>
                  <td>{log.targetType} #{log.targetId}</td>
                  <td><strong>{log.actorName}</strong><small>{log.actorEmail}</small></td>
                  <td>{log.reason || '-'}</td>
                  <td>{formatDateTime(log.createdAt)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {logs.last_page > 1 && (
          <nav className="admin-pagination" aria-label="Audit log pages">
            {logs.links.map((p, i) => <Link key={i} href={p.url ?? '#'} aria-current={p.active ? 'page' : undefined} className={`${p.active ? 'is-active' : ''}${p.url ? '' : ' is-disabled'}`}>{p.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}
          </nav>
        )}
      </section>
    </PlatformAdminLayout>
  );
}
