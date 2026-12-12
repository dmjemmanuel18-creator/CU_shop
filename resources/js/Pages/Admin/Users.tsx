import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';

type AdminUserRow = {
  id: number;
  name: string;
  email: string;
  role: string;
  studentId: string | null;
  sellerTier: string;
  emailVerified: boolean;
  isSuspended: boolean;
  suspensionReason: string | null;
  storesCount: number;
  ordersCount: number;
};

type Props = {
  badges: AdminBadges;
  search: string;
  roleFilter: string;
  statusFilter: string;
  users: { data: AdminUserRow[]; links: { url: string | null; label: string; active: boolean }[]; last_page: number };
};

export default function Users({ badges, users, search, roleFilter, statusFilter }: Props) {
  const [query, setQuery] = useState(search);
  const [pendingAction, setPendingAction] = useState<{ user: AdminUserRow; mode: 'deactivate' | 'reactivate' | 'activate' | 'role'; nextRole?: string } | null>(null);

  function filter(nextRole = roleFilter, nextStatus = statusFilter, q = query) {
    router.get('/admin/users', { role: nextRole, status: nextStatus, q: q || undefined }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    filter();
  }

  return (
    <PlatformAdminLayout title="Users" active="users" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'customer', 'vendor', 'admin'].map((r) => (
              <button key={r} type="button" className={roleFilter === r ? 'is-active' : ''} onClick={() => filter(r, statusFilter)}>{r}</button>
            ))}
            <button type="button" className={statusFilter === 'unverified' ? 'is-active' : ''} onClick={() => filter(roleFilter, statusFilter === 'unverified' ? 'all' : 'unverified')}>Pending activation</button>
            <button type="button" className={statusFilter === 'suspended' ? 'is-active' : ''} onClick={() => filter(roleFilter, statusFilter === 'suspended' ? 'all' : 'suspended')}>Deactivated</button>
          </div>
          <form className="admin-search-field" onSubmit={submitSearch}>
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search name, email, Matric/Reg No." />
          </form>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr><th>User</th><th>Role / Tier</th><th>Activity</th><th>Status</th><th className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {users.data.map((user) => (
                <tr key={user.id}>
                  <td><strong>{user.name}</strong><small>{user.email}{user.studentId ? ` · ${user.studentId}` : ''}</small></td>
                  <td><span>{user.role}</span><small>{user.role === 'vendor' ? user.sellerTier : ''}</small></td>
                  <td>{user.storesCount} shops · {user.ordersCount} orders</td>
                  <td>
                    <span className={`admin-tag ${user.isSuspended ? 'admin-tag--cancelled' : user.emailVerified ? 'admin-tag--live' : 'admin-tag--pending'}`}>
                      {user.isSuspended ? 'Deactivated' : user.emailVerified ? 'Active' : 'Pending activation'}
                    </span>
                    {user.suspensionReason && <small>{user.suspensionReason}</small>}
                  </td>
                  <td className="is-right">
                    <div className="platform-inline-actions">
                      <select
                        aria-label={`Change role for ${user.name}`}
                        value={user.role}
                        onChange={(e) => {
                          const nextRole = e.target.value;
                          if (nextRole !== user.role) {
                            setPendingAction({ user, mode: 'role', nextRole });
                          }
                        }}
                      >
                        <option value="customer">customer</option>
                        <option value="vendor">vendor</option>
                        <option value="admin">admin</option>
                      </select>
                      {!user.isSuspended && !user.emailVerified && (
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setPendingAction({ user, mode: 'activate' })}>Activate</button>
                      )}
                      {user.isSuspended ? (
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setPendingAction({ user, mode: 'reactivate' })}>Reactivate</button>
                      ) : user.role !== 'admin' ? (
                        <button type="button" className="admin-button admin-button--outline" onClick={() => setPendingAction({ user, mode: 'deactivate' })}>Deactivate</button>
                      ) : null}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {users.last_page > 1 && (
          <nav className="admin-pagination">
            {users.links.map((p, i) => <Link key={i} href={p.url ?? '#'} className={`${p.active ? 'is-active' : ''}${p.url ? '' : ' is-disabled'}`}>{p.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</Link>)}
          </nav>
        )}
      </section>

      <AdminReasonModal
        open={Boolean(pendingAction)}
        title={
          pendingAction?.mode === 'role'
            ? `Change ${pendingAction.user.name} role to ${pendingAction.nextRole}`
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
