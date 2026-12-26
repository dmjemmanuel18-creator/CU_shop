import { formatDateTime } from '../../lib/format';
import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import PaginationControls from '../../Components/PaginationControls';
import SiteLayout from '../../Components/SiteLayout';
import type { NotificationItem, PaginatedData } from '../../types';

type Props = {
  notificationsList: PaginatedData<NotificationItem>;
  search: string;
  statusFilter: string;
};

export default function Index({ notificationsList, search, statusFilter }: Props) {
  const [query, setQuery] = useState(search);

  function applyFilters(next: { q?: string; status?: string }) {
    router.get('/notifications', {
      q: (next.q !== undefined ? next.q : query) || undefined,
      status: next.status ?? statusFilter,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  return (
    <SiteLayout title="Notifications" headerVariant="profile">
      <main className="section-shell buyer-feature-page">
        <div className="buyer-page-heading">
          <div>
            <span className="eyebrow">IN-APP UPDATES</span>
            <h1>Notifications</h1>
            <p>Order updates, booking requests, messages, and verification notices.</p>
          </div>
          <button
            type="button"
            className="button button-outline"
            onClick={() => router.post('/notifications/read-all')}
          >
            Mark all as read
          </button>
        </div>

        <div className="admin-list-toolbar" style={{ marginBottom: 18 }}>
          <div className="admin-filter-tabs">
            {['all', 'unread', 'read'].map((st) => (
              <button
                key={st}
                type="button"
                className={statusFilter === st ? 'is-active' : ''}
                onClick={() => applyFilters({ status: st })}
              >
                {st}
              </button>
            ))}
          </div>
          <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); applyFilters({ q: query }); }}>
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search notifications" />
          </form>
        </div>

        {notificationsList.data.length === 0 ? (
          <section className="campus-cart-empty">
            <h2>{search || statusFilter !== 'all' ? 'No notifications match' : 'All caught up'}</h2>
            <p>{search || statusFilter !== 'all' ? 'Try clearing your search or status filter.' : 'You have no notifications right now.'}</p>
            <Link className="button button-dark" href="/explore">Explore Campus Store</Link>
          </section>
        ) : (
          <div className="buyer-order-grid">
            {notificationsList.data.map((item) => (
              <article key={item.id} className="buyer-order-card">
                <div className="buyer-order-card-top">
                  <div>
                    <span className="buyer-order-number">{item.type}</span>
                    <h3>{item.title}</h3>
                  </div>
                  <span className={`admin-tag ${item.readAt ? 'admin-tag--draft' : 'admin-tag--live'}`}>
                    {item.readAt ? 'Read' : 'Unread'}
                  </span>
                </div>
                {item.body && <p style={{ margin: '8px 0' }}>{item.body}</p>}
                <div className="buyer-order-card-foot">
                  <small>{formatDateTime(item.createdAt, '')}</small>
                  <div className="buyer-order-card-links">
                    {!item.readAt && (
                      <button
                        type="button"
                        className="button button-outline"
                        onClick={() => router.post(`/notifications/${item.id}/read`)}
                      >
                        Mark read
                      </button>
                    )}
                    {item.actionUrl && (
                      <Link className="button button-dark" href={item.actionUrl}>Open</Link>
                    )}
                  </div>
                </div>
              </article>
            ))}
          </div>
        )}

        <PaginationControls pagination={notificationsList} label="notifications" />
      </main>
    </SiteLayout>
  );
}
