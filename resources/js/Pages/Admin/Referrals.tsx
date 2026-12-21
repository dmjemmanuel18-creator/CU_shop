import { useState } from 'react';
import { router } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import PaginationControls from '../../Components/PaginationControls';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import type { PaginatedData } from '../../types';

interface ReferralRow {
  id: number;
  codeUsed: string;
  status: string;
  rewardType: string | null;
  rewardNote: string | null;
  createdAt: string | null;
  rewardedAt: string | null;
  referrer: { id: number; name: string; email: string; role: string } | null;
  referredUser: { id: number; name: string; email: string; role: string; emailVerified: boolean } | null;
}

interface AmbassadorRow {
  id: number;
  name: string;
  email: string;
  code: string | null;
  totalReferrals: number;
  rewardedReferrals: number;
  commissionFreeUntil: string | null;
  nextSubscriptionDiscountPercent: number;
}

interface Props {
  badges: AdminBadges;
  referrals: PaginatedData<ReferralRow>;
  topAmbassadors: AmbassadorRow[];
  stats: {
    total: number;
    rewarded: number;
    pending: number;
    commissionFreeRewards: number;
    subscriptionDiscountRewards: number;
  };
  search: string;
  statusFilter: string;
}

export default function Referrals({ badges, referrals, topAmbassadors, stats, search, statusFilter }: Props) {
  const [query, setQuery] = useState(search);

  function navigate(next: { q?: string; status?: string }) {
    router.get('/admin/referrals', {
      q: (next.q !== undefined ? next.q : query) || undefined,
      status: next.status ?? statusFilter,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  return (
    <PlatformAdminLayout title="Referrals & Ambassadors" active="referrals" badges={badges}>
      <section className="admin-stat-grid">
        <article className="admin-stat-card">
          <span className="admin-stat-label">Total referrals</span>
          <strong>{stats.total}</strong>
          <small>{stats.pending} pending verification</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Rewarded</span>
          <strong>{stats.rewarded}</strong>
          <small>Verified &amp; credited</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Commission-free weeks</span>
          <strong>{stats.commissionFreeRewards}</strong>
          <small>Buyers &amp; Direct Free</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">50% subscription credits</span>
          <strong>{stats.subscriptionDiscountRewards}</strong>
          <small>Paid plan members</small>
        </article>
      </section>

      {topAmbassadors.length > 0 && (
        <section className="admin-panel" style={{ marginBottom: 18 }}>
          <div className="admin-section-heading">
            <div>
              <span className="admin-eyebrow">CAMPUS AMBASSADORS</span>
              <h2>Top referrers</h2>
            </div>
          </div>
          <div className="admin-table-wrap">
            <table className="admin-table">
              <caption className="sr-only">Top campus referral ambassadors</caption>
              <thead>
                <tr>
                  <th scope="col">Ambassador</th>
                  <th scope="col">Code</th>
                  <th scope="col">Invited</th>
                  <th scope="col">Rewarded</th>
                  <th scope="col">Active perk</th>
                </tr>
              </thead>
              <tbody>
                {topAmbassadors.map((amb) => (
                  <tr key={amb.id}>
                    <td>
                      <strong>{amb.name}</strong>
                      <small>{amb.email}</small>
                    </td>
                    <td><code>{amb.code || '—'}</code></td>
                    <td><strong>{amb.totalReferrals}</strong></td>
                    <td><strong>{amb.rewardedReferrals}</strong></td>
                    <td>
                      {amb.nextSubscriptionDiscountPercent > 0 ? (
                        <span className="admin-tag admin-tag--live">{amb.nextSubscriptionDiscountPercent}% off next plan</span>
                      ) : amb.commissionFreeUntil ? (
                        <span className="admin-tag admin-tag--live">
                          Fee-free until {new Date(amb.commissionFreeUntil).toLocaleDateString('en-NG', { day: 'numeric', month: 'short' })}
                        </span>
                      ) : (
                        <span className="admin-muted-note">—</span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}

      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'pending', 'rewarded'].map((st) => (
              <button key={st} type="button" className={statusFilter === st ? 'is-active' : ''} onClick={() => navigate({ status: st })}>
                {st}
              </button>
            ))}
          </div>
          <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); navigate({ q: query }); }}>
            <Icon name="search" size={16} />
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search code, referrer, or signup" />
          </form>
        </div>

        {referrals.data.length > 0 ? (
          <>
            <div className="admin-table-wrap">
              <table className="admin-table">
                <caption className="sr-only">Referral history</caption>
                <thead>
                  <tr>
                    <th scope="col">Referrer</th>
                    <th scope="col">Referred student</th>
                    <th scope="col">Code</th>
                    <th scope="col">Status</th>
                    <th scope="col">Reward</th>
                    <th scope="col" className="is-right">Action</th>
                  </tr>
                </thead>
                <tbody>
                  {referrals.data.map((ref) => (
                    <tr key={ref.id}>
                      <td>
                        <strong>{ref.referrer?.name ?? 'Unknown'}</strong>
                        <small>{ref.referrer?.email ?? ''}</small>
                      </td>
                      <td>
                        <strong>{ref.referredUser?.name ?? 'Unknown'}</strong>
                        <small>{ref.referredUser?.email ?? ''}{ref.referredUser?.emailVerified ? ' · Verified' : ' · Unverified'}</small>
                      </td>
                      <td><code>{ref.codeUsed}</code></td>
                      <td>
                        <span className={`admin-tag ${ref.status === 'rewarded' ? 'admin-tag--live' : 'admin-tag--pending'}`}>
                          {ref.status}
                        </span>
                      </td>
                      <td>
                        <small>{ref.rewardNote || 'Waiting for verification'}</small>
                      </td>
                      <td className="is-right">
                        <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                          {ref.status !== 'rewarded' ? (
                            <button
                              type="button"
                              className="admin-button admin-button--primary"
                              onClick={() => router.post(`/admin/referrals/${ref.id}/reward`, {}, { preserveScroll: true })}
                            >
                              Grant reward
                            </button>
                          ) : (
                            <span className="admin-muted-note">Credited</span>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <PaginationControls pagination={referrals} label="referrals" />
          </>
        ) : (
          <div className="admin-empty-state">
            <span><Icon name="user-plus" size={22} /></span>
            <h3>No referrals yet</h3>
            <p>When students sign up with a friend’s referral link, attribution and rewards will appear here.</p>
          </div>
        )}
      </section>
    </PlatformAdminLayout>
  );
}
