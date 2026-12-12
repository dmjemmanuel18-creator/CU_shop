import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';

type AdminStoreRow = {
  id: number;
  name: string;
  slug: string;
  category: string;
  status: string;
  isActive: boolean;
  billingTier: string;
  verificationStatus: string;
  verificationNote: string | null;
  isSuspended: boolean;
  suspensionReason: string | null;
  ownerName: string;
  ownerEmail: string;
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

type Props = {
  badges: AdminBadges;
  search: string;
  verificationFilter: string;
  statusFilter: string;
  stores: { data: AdminStoreRow[]; links: { url: string | null; label: string; active: boolean }[]; last_page: number };
};

export default function Stores({ badges, stores, search, verificationFilter, statusFilter }: Props) {
  const [query, setQuery] = useState(search);
  const [modal, setModal] = useState<{ store: AdminStoreRow; action: 'verify' | 'reject' | 'suspend' | 'reactivate' } | null>(null);

  function filter(verification = verificationFilter, status = statusFilter, q = query) {
    router.get('/admin/stores', { verification, status, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    filter();
  }

  return (
    <PlatformAdminLayout title="Stores & verification" active="stores" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'pending', 'verified', 'rejected'].map((v) => (
              <button key={v} type="button" className={verificationFilter === v ? 'is-active' : ''} onClick={() => filter(v, statusFilter)}>{v}</button>
            ))}
            <button type="button" className={statusFilter === 'suspended' ? 'is-active' : ''} onClick={() => filter(verificationFilter, statusFilter === 'suspended' ? 'all' : 'suspended')}>Suspended</button>
          </div>
          <form className="admin-search-field" onSubmit={submitSearch}>
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search shop name, slug, or owner" />
          </form>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>Shop</th><th>Owner</th><th>Verification</th><th>Status</th><th className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {stores.data.map((store) => (
                <tr key={store.id}>
                  <td><strong>{store.name}</strong><small>/{store.slug} · {store.category} · {store.billingTier}</small></td>
                  <td><strong>{store.ownerName}</strong><small>{store.ownerEmail}</small></td>
                  <td>
                    <span className={`admin-tag ${store.verificationStatus === 'verified' ? 'admin-tag--live' : 'admin-tag--pending'}`}>{store.verificationStatus}</span>
                    {store.verificationNote && <small>{store.verificationNote}</small>}
                    {store.latestVerification && (
                      <small style={{ display: 'block', marginTop: 4 }}>
                        {store.latestVerification.method === 'student_email'
                          ? `Student email: ${store.latestVerification.studentEmail ?? '—'}`
                          : `Document: ${store.latestVerification.documentType ?? 'student_id'}`}
                        {store.latestVerification.hasDocument && (
                          <>
                            {' · '}
                            <a href={`/admin/verification-requests/${store.latestVerification.id}/document/document`} target="_blank" rel="noreferrer">View doc</a>
                          </>
                        )}
                        {store.latestVerification.hasSelfie && (
                          <>
                            {' · '}
                            <a href={`/admin/verification-requests/${store.latestVerification.id}/document/selfie`} target="_blank" rel="noreferrer">View selfie</a>
                          </>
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
                    <div className="platform-inline-actions">
                      {store.verificationStatus !== 'verified' && <button type="button" className="admin-button admin-button--primary" onClick={() => setModal({ store, action: 'verify' })}>Approve</button>}
                      {store.verificationStatus !== 'rejected' && <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ store, action: 'reject' })}>Reject</button>}
                      {store.isSuspended ? (
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ store, action: 'reactivate' })}>Reactivate</button>
                      ) : (
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setModal({ store, action: 'suspend' })}>Suspend</button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {stores.last_page > 1 && (
          <nav className="admin-pagination">
            {stores.links.map((p, i) => <Link key={i} href={p.url ?? '#'} className={`${p.active ? 'is-active' : ''}${p.url ? '' : ' is-disabled'}`}>{p.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}
          </nav>
        )}
      </section>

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
