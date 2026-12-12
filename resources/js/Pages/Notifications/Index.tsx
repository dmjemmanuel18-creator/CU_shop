import { Link, router } from '@inertiajs/react';
import SiteLayout from '../../Components/SiteLayout';
import type { NotificationItem } from '../../types';

type Props = {
  notificationsList: {
    data: NotificationItem[];
    links: { url: string | null; label: string; active: boolean }[];
    last_page: number;
  };
};

export default function Index({ notificationsList }: Props) {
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

        {notificationsList.data.length === 0 ? (
          <section className="campus-cart-empty">
            <h2>All caught up</h2>
            <p>You have no notifications right now.</p>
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
                  <small>{item.createdAt ? new Date(item.createdAt).toLocaleString('en-NG') : ''}</small>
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

        {notificationsList.last_page > 1 && (
          <nav className="admin-pagination">
            {notificationsList.links.map((link, idx) => (
              <Link
                key={idx}
                href={link.url ?? '#'}
                className={`${link.active ? 'is-active' : ''}${link.url ? '' : ' is-disabled'}`}
              >
                {link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}
              </Link>
            ))}
          </nav>
        )}
      </main>
    </SiteLayout>
  );
}
