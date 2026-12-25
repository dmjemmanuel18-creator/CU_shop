import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import AccessibleDialog from '../../Components/AccessibleDialog';
import Icon from '../../Components/Icon';
import PaginationControls from '../../Components/PaginationControls';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import type { PaginatedData } from '../../types';

type TicketRow = {
  id: number;
  referenceCode: string;
  userId: number | null;
  userRole: string | null;
  name: string;
  email: string;
  contactChannel: string;
  contactChannelLabel: string;
  contactHandle: string | null;
  category: string;
  categoryLabel: string;
  orderNumber: string | null;
  subject: string;
  message: string;
  status: 'open' | 'in_progress' | 'resolved' | 'closed';
  adminReply: string | null;
  repliedBy: string | null;
  repliedAt: string | null;
  createdAt: string | null;
};

type Props = {
  badges: AdminBadges;
  tickets: PaginatedData<TicketRow>;
  stats: {
    open: number;
    inProgress: number;
    resolved: number;
    total: number;
  };
  categories: { key: string; label: string }[];
  filters: {
    q: string;
    status: string;
    category: string;
  };
};

function formatDate(iso: string | null) {
  if (!iso) return '-';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '-';
  return d.toLocaleString('en-NG', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  });
}

function statusTagClass(status: string) {
  if (status === 'resolved' || status === 'closed') return 'admin-tag admin-tag--live';
  if (status === 'in_progress') return 'admin-tag trial-tag--scheduled';
  return 'admin-tag admin-tag--pending';
}

export default function AdminSupport({ badges, tickets, stats, categories, filters }: Props) {
  const [query, setQuery] = useState(filters.q);
  const [replying, setReplying] = useState<TicketRow | null>(null);
  const [deleting, setDeleting] = useState<TicketRow | null>(null);

  const replyForm = useForm({
    status: 'resolved' as 'open' | 'in_progress' | 'resolved' | 'closed',
    admin_reply: '',
    send_email: true,
  });

  function navigate(next: Partial<typeof filters>) {
    router.get('/admin/support', {
      q: (next.q !== undefined ? next.q : query) || undefined,
      status: next.status ?? filters.status,
      category: next.category ?? filters.category,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  function openReply(ticket: TicketRow) {
    setReplying(ticket);
    replyForm.clearErrors();
    replyForm.setData({
      status: ticket.status === 'open' ? 'resolved' : ticket.status,
      admin_reply: ticket.adminReply ?? '',
      send_email: true,
    });
  }

  function submitReply(event: FormEvent) {
    event.preventDefault();
    if (!replying) return;
    replyForm.put(`/admin/support/${replying.id}`, {
      preserveScroll: true,
      onSuccess: () => setReplying(null),
    });
  }

  return (
    <PlatformAdminLayout title="Support inbox" active="support" badges={badges}>
      <section className="admin-stat-grid">
        <article className="admin-stat-card">
          <span className="admin-stat-label">Open requests</span>
          <strong>{stats.open}</strong>
          <small>Needs attention</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">In progress</span>
          <strong>{stats.inProgress}</strong>
          <small>Being handled</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Resolved</span>
          <strong>{stats.resolved}</strong>
          <small>Answered &amp; closed</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Total messages</span>
          <strong>{stats.total}</strong>
          <small>All time</small>
        </article>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">STUDENT &amp; SELLER HELP DESK</span>
            <h2>Support inbox ({tickets.total})</h2>
            <p>Read messages submitted from /support, update status, and send replies directly by email and in-app notification.</p>
          </div>
        </div>

        <div className="admin-list-toolbar" style={{ marginBottom: 14, flexWrap: 'wrap', gap: 10 }}>
          <div className="admin-filter-tabs">
            {(['all', 'open', 'in_progress', 'resolved', 'closed'] as const).map((status) => (
              <button
                key={status}
                type="button"
                className={filters.status === status ? 'is-active' : ''}
                onClick={() => navigate({ status })}
              >
                {status === 'all' ? 'All statuses' : status.replace('_', ' ')}
              </button>
            ))}
          </div>

          <select
            value={filters.category}
            onChange={(e) => navigate({ category: e.target.value })}
            aria-label="Filter by topic"
            style={{ minHeight: 36, padding: '0 12px', borderRadius: 9, border: '1px solid #d5e0d8', background: '#fff', fontSize: 13 }}
          >
            <option value="all">All topics</option>
            {categories.map((cat) => (
              <option key={cat.key} value={cat.key}>{cat.label}</option>
            ))}
          </select>

          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              navigate({ q: query });
            }}
          >
            <input
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Search ref, name, email, or order..."
            />
          </form>
        </div>

        {tickets.data.length === 0 ? (
          <div className="trial-empty-state">
            <Icon name="message" size={28} />
            <h3>No support messages yet</h3>
            <p>When buyers or sellers submit questions on /support, they will appear here ready for reply.</p>
          </div>
        ) : (
          <div className="admin-table-wrap trial-table-wrap">
            <table className="admin-table trial-table">
              <caption className="sr-only">Incoming support messages</caption>
              <thead>
                <tr>
                  <th scope="col" className="trial-col-main">Message</th>
                  <th scope="col" className="trial-col-user">From</th>
                  <th scope="col" className="trial-col-plan">Topic</th>
                  <th scope="col" className="trial-col-status">Status</th>
                  <th scope="col" className="trial-col-actions is-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                {tickets.data.map((ticket) => (
                  <tr key={ticket.id}>
                    <td className="trial-col-main">
                      <div className="trial-cell-main">
                        <div className="trial-meta-chips">
                          <code className="trial-chip trial-chip--code">{ticket.referenceCode}</code>
                          {ticket.orderNumber && <span className="trial-chip">Order {ticket.orderNumber}</span>}
                          <span className="trial-chip trial-chip--muted">{formatDate(ticket.createdAt)}</span>
                        </div>
                        <strong className="trial-cell-title">{ticket.subject}</strong>
                        <p className="trial-desc-line">{ticket.message}</p>
                        {ticket.adminReply && (
                          <small style={{ color: '#0b5d42', fontWeight: 600 }}>
                            Replied by {ticket.repliedBy ?? 'Admin'} · {formatDate(ticket.repliedAt)}
                          </small>
                        )}
                      </div>
                    </td>
                    <td className="trial-col-user">
                      <div className="trial-cell-main">
                        <strong className="trial-cell-title">{ticket.name}</strong>
                        <small className="trial-email-wrap">{ticket.email}</small>
                        <small className="trial-email-wrap">
                          {ticket.contactChannelLabel}{ticket.contactHandle ? `: ${ticket.contactHandle}` : ''}
                        </small>
                      </div>
                    </td>
                    <td className="trial-col-plan">
                      <span className="trial-chip">{ticket.categoryLabel}</span>
                    </td>
                    <td className="trial-col-status">
                      <span className={statusTagClass(ticket.status)}>
                        {ticket.status.replace('_', ' ')}
                      </span>
                    </td>
                    <td className="trial-col-actions is-right">
                      <div className="trial-row-actions">
                        <button type="button" className="admin-button admin-button--primary" onClick={() => openReply(ticket)}>
                          View &amp; reply
                        </button>
                        <button type="button" className="admin-button trial-btn-danger" onClick={() => setDeleting(ticket)}>
                          Delete
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        <PaginationControls pagination={tickets} label="support messages" />
      </section>

      <AccessibleDialog open={Boolean(replying)} onClose={() => setReplying(null)} ariaLabel="Reply to support request">
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">SUPPORT REQUEST · {replying?.referenceCode}</span>
            <h2>{replying?.subject}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setReplying(null)} aria-label="Close">×</button>
        </div>

        {replying && (
          <div style={{ padding: '12px 14px', borderRadius: 12, background: '#f6faf7', border: '1px solid #dfe7e1', marginBottom: 14, display: 'grid', gap: 6, fontSize: 13 }}>
            <div>
              <strong>{replying.name}</strong> ({replying.email}) · Preferred: <strong>{replying.contactChannelLabel}</strong>
              {replying.contactHandle ? ` (${replying.contactHandle})` : ''}
            </div>
            {replying.orderNumber && <div>Order number: <strong>{replying.orderNumber}</strong></div>}
            <p style={{ margin: '4px 0 0', whiteSpace: 'pre-wrap', color: '#273a31', lineHeight: 1.55 }}>{replying.message}</p>
          </div>
        )}

        <form onSubmit={submitReply} className="admin-form-grid">
          <label className="admin-field admin-field--wide">
            Status
            <select
              value={replyForm.data.status}
              onChange={(e) => replyForm.setData('status', e.target.value as 'open' | 'in_progress' | 'resolved' | 'closed')}
            >
              <option value="open">Open</option>
              <option value="in_progress">In progress</option>
              <option value="resolved">Resolved</option>
              <option value="closed">Closed</option>
            </select>
          </label>
          <label className="admin-field admin-field--wide">
            Reply message
            <textarea
              rows={4}
              value={replyForm.data.admin_reply}
              onChange={(e) => replyForm.setData('admin_reply', e.target.value)}
              placeholder="Write a helpful reply to send to the student/seller..."
            />
          </label>
          <div className="admin-field admin-field--wide">
            <label className="trial-checkbox">
              <input
                type="checkbox"
                checked={replyForm.data.send_email}
                onChange={(e) => replyForm.setData('send_email', e.target.checked)}
              />
              <span>Also email this reply to {replying?.email}</span>
            </label>
          </div>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setReplying(null)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={replyForm.processing}>
              {replyForm.processing ? 'Saving...' : 'Save & send reply'}
            </button>
          </div>
        </form>
      </AccessibleDialog>

      <AdminReasonModal
        open={Boolean(deleting)}
        title="Delete support request"
        description={`Permanently delete support request ${deleting?.referenceCode ?? ''} from ${deleting?.email ?? ''}.`}
        confirmLabel="Delete request"
        onClose={() => setDeleting(null)}
        onConfirm={(reason) => {
          if (!deleting) return;
          router.delete(`/admin/support/${deleting.id}`, {
            data: { reason },
            preserveScroll: true,
            onSuccess: () => setDeleting(null),
          });
        }}
      />
    </PlatformAdminLayout>
  );
}
