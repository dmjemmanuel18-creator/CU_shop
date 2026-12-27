import { formatDateTime } from '../../lib/format';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import AccessibleDialog from '../../Components/AccessibleDialog';
import Icon from '../../Components/Icon';
import PaginationControls from '../../Components/PaginationControls';
import PlatformAdminLayout, { AdminReasonModal, type AdminBadges } from '../../Components/PlatformAdminLayout';
import type { PaginatedData } from '../../types';

type PlanKey = 'basic' | 'pro' | 'direct_plus';
type TargetType = 'user' | 'campaign';
type DurationUnit = 'hours' | 'days' | 'weeks' | 'months';
type TrialStatus = 'scheduled' | 'active' | 'paused' | 'ended' | 'expired';

type FreeTrialRow = {
  id: number;
  name: string;
  description: string | null;
  modalBadge: string | null;
  modalHeadline: string | null;
  modalCtaLabel: string | null;
  modalFooterNote: string | null;
  headerTagLabel: string | null;
  defaultHeaderTagLabel: string;
  resolvedHeaderTagLabel: string;
  planKey: PlanKey;
  planKeys: PlanKey[];
  planOptions: { key: PlanKey; label: string }[];
  isMultiPlan: boolean;
  planLabel: string;
  discountPercentage: number;
  isFreeTrial: boolean;
  targetType: TargetType;
  userId: number | null;
  userName: string | null;
  userEmail: string | null;
  code: string | null;
  eligibility: 'all' | 'customers' | 'existing_vendors';
  durationValue: number;
  durationUnit: DurationUnit;
  durationLabel: string;
  startsAt: string | null;
  startsAtInput: string | null;
  claimDeadlineAt: string | null;
  claimDeadlineAtInput: string | null;
  claimDeadlinePassed: boolean;
  endsAt: string | null;
  endsAtInput: string | null;
  maxUses: number | null;
  usedCount: number;
  redemptionsCount: number;
  activeRedemptionsCount: number;
  status: TrialStatus;
  effectiveStatus: TrialStatus;
  autoApplyOnSignup: boolean;
  notifyUser: boolean;
  createdBy: string;
  createdAt: string | null;
};

type RedemptionRow = {
  id: number;
  trialId: number;
  trialName: string;
  trialCode: string | null;
  trialTargetType: TargetType;
  userId: number;
  userName: string;
  userEmail: string;
  planKey: PlanKey;
  planKeys: PlanKey[];
  planOptions: { key: PlanKey; label: string }[];
  isMultiPlan: boolean;
  planLabel: string;
  discountPercentage: number;
  isFreeTrial: boolean;
  startedAt: string;
  endsAt: string;
  status: 'active' | 'expired' | 'revoked';
  isActive: boolean;
  daysRemaining: number;
};

type UserOption = {
  id: number;
  name: string;
  email: string;
  role: string;
  sellerTier: string;
  directTier: string;
};

type Props = {
  badges: AdminBadges;
  trials: PaginatedData<FreeTrialRow>;
  redemptions: PaginatedData<RedemptionRow>;
  userOptions: UserOption[];
  stats: {
    total: number;
    active: number;
    scheduled: number;
    paused: number;
    activeRedemptions: number;
    totalRedemptions: number;
  };
  filters: {
    q: string;
    plan: string;
    kind: string;
    type: string;
    status: string;
  };
};

const PLAN_LABELS: Record<PlanKey, string> = {
  basic: 'Shop Basic',
  pro: 'Shop Pro',
  direct_plus: 'Direct Plus',
};

const DURATION_PRESETS: { label: string; value: number; unit: DurationUnit }[] = [
  { label: '24 hrs', value: 24, unit: 'hours' },
  { label: '7 days', value: 7, unit: 'days' },
  { label: '14 days', value: 14, unit: 'days' },
  { label: '30 days', value: 30, unit: 'days' },
  { label: '90 days', value: 90, unit: 'days' },
];

const DISCOUNT_PRESETS: { label: string; value: number }[] = [
  { label: '20%', value: 20 },
  { label: '25%', value: 25 },
  { label: '50%', value: 50 },
  { label: '75%', value: 75 },
  { label: '100% (Free trial)', value: 100 },
];



function deriveDurationFromDates(startsAt: string, endsAt: string): { value: string; unit: DurationUnit } | null {
  if (!startsAt || !endsAt) return null;
  const startMs = new Date(startsAt).getTime();
  const endMs = new Date(endsAt).getTime();
  if (Number.isNaN(startMs) || Number.isNaN(endMs) || endMs <= startMs) return null;

  const hours = Math.max(1, Math.round((endMs - startMs) / (1000 * 60 * 60)));
  if (hours < 48) {
    return { value: String(hours), unit: 'hours' };
  }

  const days = Math.max(1, Math.round(hours / 24));
  if (days >= 28 && days <= 31) {
    return { value: '1', unit: 'months' };
  }
  if (days >= 58 && days <= 62) {
    return { value: '2', unit: 'months' };
  }
  if (days >= 88 && days <= 93) {
    return { value: '3', unit: 'months' };
  }
  if (days >= 7 && days < 28 && days % 7 === 0) {
    return { value: String(Math.round(days / 7)), unit: 'weeks' };
  }

  return { value: String(Math.min(365, days)), unit: 'days' };
}

function statusTagClass(status: string) {
  if (status === 'active') return 'admin-tag admin-tag--live';
  if (status === 'scheduled') return 'admin-tag trial-tag--scheduled';
  if (status === 'paused') return 'admin-tag admin-tag--pending';
  return 'admin-tag admin-tag--draft';
}

function planTagClass(plan: PlanKey) {
  if (plan === 'pro') return 'trial-plan-badge trial-plan-badge--pro';
  if (plan === 'direct_plus') return 'trial-plan-badge trial-plan-badge--direct';
  return 'trial-plan-badge trial-plan-badge--basic';
}

export default function FreeTrials({ badges, trials, redemptions, userOptions, stats, filters }: Props) {
  const [query, setQuery] = useState(filters.q);
  const [activeTab, setActiveTab] = useState<'trials' | 'redemptions'>('trials');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<FreeTrialRow | null>(null);
  const [extending, setExtending] = useState<FreeTrialRow | null>(null);
  const [statusTarget, setStatusTarget] = useState<{ trial: FreeTrialRow; nextStatus: 'active' | 'paused' | 'ended' } | null>(null);
  const [deleting, setDeleting] = useState<FreeTrialRow | null>(null);
  const [revoking, setRevoking] = useState<RedemptionRow | null>(null);
  const [userSearch, setUserSearch] = useState('');
  const [expandedDescIds, setExpandedDescIds] = useState<number[]>([]);

  function toggleDesc(id: number) {
    setExpandedDescIds((prev) => (prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]));
  }

  const createForm = useForm({
    name: '',
    description: '',
    modal_badge: '',
    modal_headline: '',
    modal_cta_label: '',
    modal_footer_note: '',
    header_tag_label: '',
    plan_key: 'pro' as PlanKey,
    applicable_plans: ['pro'] as PlanKey[],
    discount_percentage: '100',
    target_type: 'campaign' as TargetType,
    user_id: String(userOptions[0]?.id ?? ''),
    code: '',
    eligibility: 'all' as 'all' | 'customers' | 'existing_vendors',
    duration_value: '14',
    duration_unit: 'days' as DurationUnit,
    starts_at: '',
    claim_deadline_at: '',
    ends_at: '',
    max_uses: '',
    auto_apply_on_signup: true,
    notify_user: true,
    reason: '',
  });

  const editForm = useForm({
    name: '',
    description: '',
    modal_badge: '',
    modal_headline: '',
    modal_cta_label: '',
    modal_footer_note: '',
    header_tag_label: '',
    plan_key: 'pro' as PlanKey,
    applicable_plans: ['pro'] as PlanKey[],
    discount_percentage: '100',
    code: '',
    eligibility: 'all' as 'all' | 'customers' | 'existing_vendors',
    duration_value: '14',
    duration_unit: 'days' as DurationUnit,
    starts_at: '',
    claim_deadline_at: '',
    ends_at: '',
    max_uses: '',
    status: 'active' as TrialStatus,
    auto_apply_on_signup: false,
    notify_user: true,
    reason: '',
  });

  const extendForm = useForm({
    amount: '7',
    unit: 'days' as DurationUnit,
    reason: '',
  });

  const filteredUsers = useMemo(() => {
    const needle = userSearch.trim().toLowerCase();
    if (!needle) return userOptions;
    return userOptions.filter(
      (u) => u.name.toLowerCase().includes(needle) || u.email.toLowerCase().includes(needle) || u.role.toLowerCase().includes(needle),
    );
  }, [userOptions, userSearch]);

  function navigate(next: Partial<typeof filters>) {
    router.get('/admin/free-trials', {
      q: (next.q !== undefined ? next.q : query) || undefined,
      plan: next.plan ?? filters.plan,
      kind: next.kind ?? filters.kind,
      type: next.type ?? filters.type,
      status: next.status ?? filters.status,
    }, { preserveState: true, preserveScroll: true, replace: true });
  }

  function openCreate(defaultType: TargetType = 'campaign') {
    createForm.clearErrors();
    createForm.setData({
      name: '',
      description: '',
      modal_badge: '',
      modal_headline: '',
      modal_cta_label: '',
      modal_footer_note: '',
      header_tag_label: '',
      plan_key: 'pro',
      applicable_plans: ['pro'],
      discount_percentage: '100',
      target_type: defaultType,
      user_id: String(userOptions[0]?.id ?? ''),
      code: '',
      eligibility: 'all',
      duration_value: '14',
      duration_unit: 'days',
      starts_at: '',
      claim_deadline_at: '',
      ends_at: '',
      max_uses: '',
      auto_apply_on_signup: defaultType === 'campaign',
      notify_user: true,
      reason: '',
    });
    setUserSearch('');
    setCreateOpen(true);
  }

  function submitCreate(event: FormEvent) {
    event.preventDefault();
    createForm.post('/admin/free-trials', {
      preserveScroll: true,
      onSuccess: () => setCreateOpen(false),
    });
  }

  function openEdit(trial: FreeTrialRow) {
    setEditing(trial);
    editForm.clearErrors();
    editForm.setData({
      name: trial.name,
      description: trial.description ?? '',
      modal_badge: trial.modalBadge ?? '',
      modal_headline: trial.modalHeadline ?? '',
      modal_cta_label: trial.modalCtaLabel ?? '',
      modal_footer_note: trial.modalFooterNote ?? '',
      header_tag_label: trial.headerTagLabel ?? '',
      plan_key: trial.planKey,
      applicable_plans: trial.planKeys && trial.planKeys.length > 0 ? trial.planKeys : [trial.planKey],
      discount_percentage: String(trial.discountPercentage ?? 100),
      code: trial.code ?? '',
      eligibility: trial.eligibility,
      duration_value: String(trial.durationValue),
      duration_unit: trial.durationUnit,
      starts_at: trial.startsAtInput ?? '',
      claim_deadline_at: trial.claimDeadlineAtInput ?? '',
      ends_at: trial.endsAtInput ?? '',
      max_uses: trial.maxUses !== null ? String(trial.maxUses) : '',
      status: trial.status,
      auto_apply_on_signup: trial.autoApplyOnSignup,
      notify_user: trial.notifyUser,
      reason: '',
    });
  }

  function submitEdit(event: FormEvent) {
    event.preventDefault();
    if (!editing) return;
    editForm.put(`/admin/free-trials/${editing.id}`, {
      preserveScroll: true,
      onSuccess: () => setEditing(null),
    });
  }

  function openExtend(trial: FreeTrialRow) {
    setExtending(trial);
    extendForm.clearErrors();
    extendForm.setData({ amount: '7', unit: 'days', reason: '' });
  }

  function submitExtend(event: FormEvent) {
    event.preventDefault();
    if (!extending) return;
    extendForm.post(`/admin/free-trials/${extending.id}/extend`, {
      preserveScroll: true,
      onSuccess: () => setExtending(null),
    });
  }

  const createErrors = Object.values(createForm.errors);
  const editErrors = Object.values(editForm.errors);

  const createDiscount = Math.max(1, Math.min(100, Number(createForm.data.discount_percentage) || 100));
  const createIsFreeTrial = createDiscount >= 100;
  const createDefaultHeaderTag = createIsFreeTrial ? 'Free trial available' : 'Promo available';

  const editDiscount = Math.max(1, Math.min(100, Number(editForm.data.discount_percentage) || 100));
  const editIsFreeTrial = editDiscount >= 100;
  const editDefaultHeaderTag = editIsFreeTrial ? 'Free trial available' : 'Promo available';

  return (
    <PlatformAdminLayout title="Promos & free trials" active="free-trials" badges={badges}>
      <section className="admin-stat-grid">
        <article className="admin-stat-card">
          <span className="admin-stat-label">Active promos</span>
          <strong>{stats.active}</strong>
          <small>{stats.total} total configured</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Scheduled</span>
          <strong>{stats.scheduled}</strong>
          <small>Waiting for start time</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Paused</span>
          <strong>{stats.paused}</strong>
          <small>Temporarily disabled</small>
        </article>
        <article className="admin-stat-card">
          <span className="admin-stat-label">Active redemptions</span>
          <strong>{stats.activeRedemptions}</strong>
          <small>{stats.totalRedemptions} total granted/claimed</small>
        </article>
      </section>

      <section className="admin-panel">
        <div className="admin-section-heading trial-header-row">
          <div>
            <span className="admin-eyebrow">PROMO &amp; TRIAL MANAGEMENT</span>
            <h2>Promos &amp; free trials</h2>
            <p>Create percentage-based promos for Shop Basic, Shop Pro, or Direct Plus. Any promo set to 100% automatically acts as a free trial and notifies &quot;Free trial available&quot; by default (override per promo below).</p>
          </div>
          <div className="trial-header-actions">
            <button type="button" className="admin-button admin-button--outline" onClick={() => openCreate('user')}>
              <Icon name="user-plus" size={15} /> Grant to user
            </button>
            <button type="button" className="admin-button admin-button--primary" onClick={() => openCreate('campaign')}>
              <Icon name="plus" size={15} /> New promo campaign
            </button>
          </div>
        </div>

        <div className="trial-view-tabs" role="tablist" aria-label="Free trial views">
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'trials'}
            className={activeTab === 'trials' ? 'is-active' : ''}
            onClick={() => setActiveTab('trials')}
          >
            <Icon name="sparkles" size={14} /> Configured promos ({trials.total})
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'redemptions'}
            className={activeTab === 'redemptions' ? 'is-active' : ''}
            onClick={() => setActiveTab('redemptions')}
          >
            <Icon name="users" size={14} /> Redemptions ({redemptions.total})
          </button>
        </div>

        {activeTab === 'trials' ? (
          <>
            <div className="admin-list-toolbar" style={{ marginBottom: 14, flexWrap: 'wrap', gap: 10 }}>
              <div className="admin-filter-tabs">
                {(['all', 'basic', 'pro', 'direct_plus'] as const).map((plan) => (
                  <button
                    key={plan}
                    type="button"
                    className={filters.plan === plan ? 'is-active' : ''}
                    onClick={() => navigate({ plan })}
                  >
                    {plan === 'all' ? 'All plans' : PLAN_LABELS[plan]}
                  </button>
                ))}
              </div>
              <div className="admin-filter-tabs">
                {(['all', 'free_trial', 'discount'] as const).map((kind) => (
                  <button
                    key={kind}
                    type="button"
                    className={filters.kind === kind ? 'is-active' : ''}
                    onClick={() => navigate({ kind })}
                  >
                    {kind === 'all' ? 'All offers' : kind === 'free_trial' ? 'Free trials (100%)' : 'Discounts (<100%)'}
                  </button>
                ))}
              </div>
              <div className="admin-filter-tabs">
                {(['all', 'campaign', 'user'] as const).map((type) => (
                  <button
                    key={type}
                    type="button"
                    className={filters.type === type ? 'is-active' : ''}
                    onClick={() => navigate({ type })}
                  >
                    {type === 'all' ? 'All types' : type === 'campaign' ? 'Campaigns' : 'User grants'}
                  </button>
                ))}
              </div>
              <div className="admin-filter-tabs">
                {(['all', 'active', 'scheduled', 'paused', 'ended', 'expired'] as const).map((status) => (
                  <button
                    key={status}
                    type="button"
                    className={filters.status === status ? 'is-active' : ''}
                    onClick={() => navigate({ status })}
                  >
                    {status === 'all' ? 'Any status' : status}
                  </button>
                ))}
              </div>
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
                  placeholder="Search name, code, or user..."
                />
              </form>
            </div>

            {trials.data.length === 0 ? (
              <div className="trial-empty-state">
                <Icon name="clock" size={28} />
                <h3>No free trials match these filters</h3>
                <p>Create a timed campaign for new sellers or grant a direct trial to a specific student account.</p>
                <button type="button" className="admin-button admin-button--primary" onClick={() => openCreate('campaign')}>
                  <Icon name="plus" size={15} /> Create first free trial
                </button>
              </div>
            ) : (
              <div className="admin-table-wrap trial-table-wrap">
                <table className="admin-table trial-table">
                  <caption className="sr-only">Configured free trials</caption>
                  <thead>
                    <tr>
                      <th scope="col" className="trial-col-main">Trial</th>
                      <th scope="col" className="trial-col-plan">Plan</th>
                      <th scope="col" className="trial-col-timing">Duration &amp; timing</th>
                      <th scope="col" className="trial-col-usage">Usage</th>
                      <th scope="col" className="trial-col-status">Status</th>
                      <th scope="col" className="trial-col-actions is-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {trials.data.map((trial) => {
                      const pct = trial.maxUses && trial.maxUses > 0
                        ? Math.min(100, Math.round((trial.usedCount / trial.maxUses) * 100))
                        : null;
                      const isExpanded = expandedDescIds.includes(trial.id);
                      const isLongDesc = Boolean(trial.description && trial.description.length > 95);
                      return (
                        <tr key={trial.id}>
                          <td className="trial-col-main">
                            <div className="trial-cell-main">
                              <strong className="trial-cell-title">{trial.name}</strong>
                              <div className="trial-meta-chips">
                                {trial.isFreeTrial ? (
                                  <span className="trial-chip trial-chip--free">100% · Free trial</span>
                                ) : (
                                  <span className="trial-chip trial-chip--discount">{trial.discountPercentage}% off promo</span>
                                )}
                                {trial.targetType === 'user' ? (
                                  <>
                                    <span className="trial-chip">Direct grant</span>
                                    <span className="trial-chip trial-chip--muted" title={trial.userEmail ?? ''}>
                                      {trial.userName ?? 'Unknown'}{trial.userEmail ? ` · ${trial.userEmail}` : ''}
                                    </span>
                                  </>
                                ) : (
                                  <>
                                    <span className="trial-chip">Campaign</span>
                                    {trial.code ? (
                                      <code className="trial-chip trial-chip--code">{trial.code}</code>
                                    ) : (
                                      <span className="trial-chip trial-chip--open">Open offer</span>
                                    )}
                                    <span className="trial-chip trial-chip--muted">
                                      {trial.eligibility === 'all' ? 'All users' : trial.eligibility === 'customers' ? 'Customers only' : 'Existing vendors'}
                                    </span>
                                    {trial.autoApplyOnSignup && !trial.code && (
                                      <span className="trial-chip trial-chip--accent">Highlighted</span>
                                    )}
                                    {trial.claimDeadlinePassed && trial.effectiveStatus === 'active' && (
                                      <span className="trial-chip trial-chip--closed">Claims closed</span>
                                    )}
                                  </>
                                )}
                              </div>
                              {trial.description && (
                                <div className="trial-desc-wrap">
                                  <p className={`trial-desc-line${isExpanded ? ' is-expanded' : ''}`}>
                                    {trial.description}
                                  </p>
                                  {isLongDesc && (
                                    <button
                                      type="button"
                                      className="trial-desc-toggle"
                                      onClick={() => toggleDesc(trial.id)}
                                    >
                                      {isExpanded ? 'Show less' : 'Show more'}
                                    </button>
                                  )}
                                </div>
                              )}
                            </div>
                          </td>
                          <td className="trial-col-plan">
                            <div className="trial-plan-badges">
                              {(trial.planKeys && trial.planKeys.length > 0 ? trial.planKeys : [trial.planKey]).map((pk) => (
                                <span key={pk} className={planTagClass(pk)}>{PLAN_LABELS[pk]}</span>
                              ))}
                            </div>
                          </td>
                          <td className="trial-col-timing">
                            <div className="trial-timing-cell">
                              <strong>{trial.durationLabel}</strong>
                              <span className="trial-timing-row">
                                <em>Starts</em>
                                <span>{formatDateTime(trial.startsAt)}</span>
                              </span>
                              {trial.claimDeadlineAt && (
                                <span className="trial-timing-row">
                                  <em>Claim by</em>
                                  <span>{formatDateTime(trial.claimDeadlineAt)}</span>
                                </span>
                              )}
                              <span className="trial-timing-row">
                                <em>Ends</em>
                                <span>{trial.endsAt ? formatDateTime(trial.endsAt) : 'No cutoff'}</span>
                              </span>
                            </div>
                          </td>
                          <td className="trial-col-usage">
                            <div className="trial-usage-cell">
                              <strong>
                                {trial.usedCount}
                                {trial.maxUses !== null ? ` / ${trial.maxUses}` : ' claimed'}
                              </strong>
                              <small>{trial.activeRedemptionsCount} currently active</small>
                              {pct !== null && (
                                <div className="trial-progress" aria-hidden="true">
                                  <span style={{ width: `${pct}%` }} />
                                </div>
                              )}
                            </div>
                          </td>
                          <td className="trial-col-status">
                            <span className={statusTagClass(trial.effectiveStatus)}>
                              {trial.effectiveStatus}
                            </span>
                          </td>
                          <td className="trial-col-actions is-right">
                            <div className="trial-row-actions">
                              <button type="button" className="admin-button admin-button--outline" onClick={() => openEdit(trial)}>
                                Edit
                              </button>
                              <button type="button" className="admin-button admin-button--outline" onClick={() => openExtend(trial)}>
                                Extend
                              </button>
                              {trial.effectiveStatus === 'active' || trial.effectiveStatus === 'scheduled' ? (
                                <button
                                  type="button"
                                  className="admin-button admin-button--outline"
                                  onClick={() => setStatusTarget({ trial, nextStatus: 'paused' })}
                                >
                                  Pause
                                </button>
                              ) : trial.effectiveStatus === 'paused' ? (
                                <button
                                  type="button"
                                  className="admin-button admin-button--outline"
                                  onClick={() => setStatusTarget({ trial, nextStatus: 'active' })}
                                >
                                  Resume
                                </button>
                              ) : null}
                              {trial.effectiveStatus !== 'ended' && trial.effectiveStatus !== 'expired' && (
                                <button
                                  type="button"
                                  className="admin-button admin-button--outline"
                                  onClick={() => setStatusTarget({ trial, nextStatus: 'ended' })}
                                >
                                  End
                                </button>
                              )}
                              <button
                                type="button"
                                className="admin-button trial-btn-danger"
                                onClick={() => setDeleting(trial)}
                              >
                                Delete
                              </button>
                            </div>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}

            <PaginationControls pagination={trials} label="free trials" />
          </>
        ) : (
          <>
            {redemptions.data.length === 0 ? (
              <div className="trial-empty-state">
                <Icon name="users" size={28} />
                <h3>No trial redemptions yet</h3>
                <p>When you grant a user trial or a seller claims a campaign, it will appear here with exact expiry timing.</p>
              </div>
            ) : (
              <div className="admin-table-wrap trial-table-wrap">
                <table className="admin-table trial-table trial-table--redemptions">
                  <caption className="sr-only">Free trial redemptions</caption>
                  <thead>
                    <tr>
                      <th scope="col" className="trial-col-user">User</th>
                      <th scope="col" className="trial-col-main">Trial</th>
                      <th scope="col" className="trial-col-plan">Plan</th>
                      <th scope="col" className="trial-col-timing">Window</th>
                      <th scope="col" className="trial-col-status">Status</th>
                      <th scope="col" className="trial-col-actions is-right">Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    {redemptions.data.map((r) => (
                      <tr key={r.id}>
                        <td className="trial-col-user">
                          <div className="trial-cell-main">
                            <strong className="trial-cell-title">{r.userName}</strong>
                            <small className="trial-email-wrap">{r.userEmail}</small>
                          </div>
                        </td>
                        <td className="trial-col-main">
                          <div className="trial-cell-main">
                            <strong className="trial-cell-title">{r.trialName}</strong>
                            <div className="trial-meta-chips">
                              {r.isFreeTrial ? (
                                <span className="trial-chip trial-chip--free">100% · Free trial</span>
                              ) : (
                                <span className="trial-chip trial-chip--discount">{r.discountPercentage}% off</span>
                              )}
                              {r.trialCode ? (
                                <code className="trial-chip trial-chip--code">{r.trialCode}</code>
                              ) : (
                                <span className="trial-chip trial-chip--open">
                                  {r.trialTargetType === 'user' ? 'Direct grant' : 'Open offer'}
                                </span>
                              )}
                            </div>
                          </div>
                        </td>
                        <td className="trial-col-plan"><span className={planTagClass(r.planKey)}>{r.planLabel}</span></td>
                        <td className="trial-col-timing">
                          <div className="trial-timing-cell">
                            <span className="trial-timing-row">
                              <em>Start</em>
                              <span>{formatDateTime(r.startedAt)}</span>
                            </span>
                            <span className="trial-timing-row">
                              <em>End</em>
                              <span>{formatDateTime(r.endsAt)}</span>
                            </span>
                            {r.isActive && <small className="trial-days-left">{r.daysRemaining} day{r.daysRemaining === 1 ? '' : 's'} left</small>}
                          </div>
                        </td>
                        <td className="trial-col-status">
                          <span className={statusTagClass(r.isActive ? 'active' : r.status)}>
                            {r.isActive ? 'active' : r.status}
                          </span>
                        </td>
                        <td className="trial-col-actions is-right">
                          {r.isActive ? (
                            <button type="button" className="admin-button trial-btn-danger" onClick={() => setRevoking(r)}>
                              Revoke
                            </button>
                          ) : (
                            <span style={{ fontSize: 12, color: '#64748b' }}>-</span>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            <PaginationControls pagination={redemptions} label="redemptions" />
          </>
        )}
      </section>

      {/* CREATE DIALOG */}
      <AccessibleDialog open={createOpen} onClose={() => setCreateOpen(false)} ariaLabel="Create free trial">
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">NEW FREE TRIAL</span>
            <h2>{createForm.data.target_type === 'user' ? 'Grant free trial to user' : 'Create free trial campaign'}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setCreateOpen(false)} aria-label="Close">×</button>
        </div>

        {createErrors.length > 0 && (
          <div className="trial-form-errors" role="alert">
            {createErrors.map((err, idx) => <p key={idx}>{err}</p>)}
          </div>
        )}

        <form onSubmit={submitCreate} className="admin-form-grid">
          <div className="admin-field admin-field--wide">
            <span>Trial mode</span>
            <div className="trial-mode-switch">
              <button
                type="button"
                className={createForm.data.target_type === 'campaign' ? 'is-active' : ''}
                onClick={() => createForm.setData('target_type', 'campaign')}
              >
                <Icon name="sparkles" size={14} /> Open / Promo campaign
              </button>
              <button
                type="button"
                className={createForm.data.target_type === 'user' ? 'is-active' : ''}
                onClick={() => createForm.setData('target_type', 'user')}
              >
                <Icon name="user-plus" size={14} /> Direct user grant
              </button>
            </div>
          </div>

          <label className="admin-field">
            Trial name
            <input
              required
              value={createForm.data.name}
              onChange={(e) => createForm.setData('name', e.target.value)}
              placeholder={createForm.data.target_type === 'user' ? 'e.g. VIP Shop Pro trial' : 'e.g. Semester Launch Pro Trial'}
            />
          </label>

          <div className="admin-field admin-field--wide">
            <span>{createForm.data.target_type === 'user' ? 'Plan' : 'Applicable plans (select 1 or multiple)'}</span>
            <div className="trial-preset-chips" role="group" aria-label="Select applicable plans">
              {(['basic', 'pro', 'direct_plus'] as PlanKey[]).map((pk) => {
                const selected = createForm.data.applicable_plans.includes(pk);
                return (
                  <button
                    key={pk}
                    type="button"
                    aria-pressed={selected}
                    className={selected ? 'is-active' : ''}
                    onClick={() => {
                      if (createForm.data.target_type === 'user') {
                        createForm.setData((prev) => ({ ...prev, plan_key: pk, applicable_plans: [pk] }));
                        return;
                      }
                      const next = selected
                        ? createForm.data.applicable_plans.filter((item) => item !== pk)
                        : [...createForm.data.applicable_plans, pk];
                      if (next.length === 0) return;
                      createForm.setData((prev) => ({ ...prev, plan_key: next[0], applicable_plans: next }));
                    }}
                  >
                    {PLAN_LABELS[pk]}
                  </button>
                );
              })}
            </div>
            <small style={{ color: '#5a6c62' }}>
              {createForm.data.target_type === 'user'
                ? 'Direct grants apply to the single selected plan.'
                : 'Select one plan for a single-plan promo, or multiple plans so sellers can choose which plan to apply it to.'}
            </small>
          </div>

          {createForm.data.target_type === 'user' ? (
            <div className="admin-field admin-field--wide">
              <label htmlFor="trial-user-search">Select user account</label>
              <input
                id="trial-user-search"
                type="text"
                value={userSearch}
                onChange={(e) => setUserSearch(e.target.value)}
                placeholder="Filter users by name, email, or role..."
                style={{ marginBottom: 6 }}
              />
              <select
                required
                value={createForm.data.user_id}
                onChange={(e) => createForm.setData('user_id', e.target.value)}
              >
                {filteredUsers.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.name} - {u.email} ({u.role})
                  </option>
                ))}
              </select>
            </div>
          ) : (
            <>
              <label className="admin-field">
                Promo / claim code (optional)
                <input
                  value={createForm.data.code}
                  onChange={(e) => createForm.setData('code', e.target.value.toUpperCase())}
                  placeholder="Leave blank for open offer"
                />
              </label>

              <label className="admin-field">
                Eligibility
                <select
                  value={createForm.data.eligibility}
                  onChange={(e) => createForm.setData('eligibility', e.target.value as 'all' | 'customers' | 'existing_vendors')}
                >
                  <option value="all">All accounts</option>
                  <option value="customers">Customer accounts only</option>
                  <option value="existing_vendors">Existing vendors only</option>
                </select>
              </label>
            </>
          )}

          <div className="admin-field admin-field--wide">
            <span>Discount percentage</span>
            <div className="trial-preset-chips">
              {DISCOUNT_PRESETS.map((preset) => (
                <button
                  key={preset.value}
                  type="button"
                  className={Number(createForm.data.discount_percentage) === preset.value ? 'is-active' : ''}
                  onClick={() => createForm.setData('discount_percentage', String(preset.value))}
                >
                  {preset.label}
                </button>
              ))}
            </div>
          </div>

          <label className="admin-field">
            Discount value (%)
            <input
              type="number"
              min={1}
              max={100}
              required
              value={createForm.data.discount_percentage}
              onChange={(e) => createForm.setData('discount_percentage', e.target.value)}
            />
            <small style={{ color: createIsFreeTrial ? '#0b5d42' : '#8a4b08', fontWeight: 600 }}>
              {createIsFreeTrial
                ? '100% detected as a Free Trial (default tag: "Free trial available").'
                : `${createDiscount}% off discount promo (default tag: "Promo available").`}
            </small>
          </label>

          <label className="admin-field">
            Header notification text (optional)
            <input
              value={createForm.data.header_tag_label}
              onChange={(e) => createForm.setData('header_tag_label', e.target.value)}
              placeholder={createDefaultHeaderTag}
              maxLength={60}
            />
            <small style={{ color: '#5a6c62' }}>
              Leave blank to show &quot;{createDefaultHeaderTag}&quot;.
            </small>
          </label>

          <div className="admin-field admin-field--wide">
            <span>Quick duration presets</span>
            <div className="trial-preset-chips">
              {DURATION_PRESETS.map((preset) => {
                const isActive = Number(createForm.data.duration_value) === preset.value && createForm.data.duration_unit === preset.unit;
                return (
                  <button
                    key={preset.label}
                    type="button"
                    className={isActive ? 'is-active' : ''}
                    onClick={() => createForm.setData((prev) => ({
                      ...prev,
                      duration_value: String(preset.value),
                      duration_unit: preset.unit,
                    }))}
                  >
                    {preset.label}
                  </button>
                );
              })}
            </div>
          </div>

          <label className="admin-field">
            Trial duration
            <input
              type="number"
              min={1}
              max={365}
              required
              value={createForm.data.duration_value}
              onChange={(e) => createForm.setData('duration_value', e.target.value)}
            />
          </label>

          <label className="admin-field">
            Duration unit
            <select
              value={createForm.data.duration_unit}
              onChange={(e) => createForm.setData('duration_unit', e.target.value as DurationUnit)}
            >
              <option value="hours">Hours</option>
              <option value="days">Days</option>
              <option value="weeks">Weeks</option>
              <option value="months">Months</option>
            </select>
          </label>

          <label className="admin-field">
            Start date &amp; time (optional)
            <input
              type="datetime-local"
              value={createForm.data.starts_at}
              onChange={(e) => {
                const nextStart = e.target.value;
                const derived = deriveDurationFromDates(nextStart, createForm.data.ends_at);
                createForm.setData((prev) => ({
                  ...prev,
                  starts_at: nextStart,
                  ...(derived ? { duration_value: derived.value, duration_unit: derived.unit } : {}),
                }));
              }}
            />
          </label>

          <label className="admin-field">
            {createForm.data.target_type === 'user' ? 'Custom end date & time (optional)' : 'Promo end date & time (optional)'}
            <input
              type="datetime-local"
              value={createForm.data.ends_at}
              onChange={(e) => {
                const nextEnd = e.target.value;
                const derived = deriveDurationFromDates(createForm.data.starts_at, nextEnd);
                createForm.setData((prev) => ({
                  ...prev,
                  ends_at: nextEnd,
                  ...(derived ? { duration_value: derived.value, duration_unit: derived.unit } : {}),
                }));
              }}
            />
            {createForm.data.starts_at && createForm.data.ends_at && (
              <small style={{ color: '#0b5d42', fontWeight: 600 }}>
                Duration auto-calculated from start &amp; end dates.
              </small>
            )}
          </label>

          {createForm.data.target_type === 'campaign' && (
            <label className="admin-field admin-field--wide">
              Eligibility cutoff / Last date to claim (optional)
              <input
                type="datetime-local"
                value={createForm.data.claim_deadline_at}
                onChange={(e) => createForm.setData('claim_deadline_at', e.target.value)}
              />
              <small style={{ color: '#5a6c62' }}>
                After this date, new users can no longer see or claim this promo - users already on it keep access until the promo end date.
              </small>
            </label>
          )}

          {createForm.data.target_type === 'campaign' && (
            <label className="admin-field">
              Max redemptions (optional)
              <input
                type="number"
                min={1}
                max={100000}
                value={createForm.data.max_uses}
                onChange={(e) => createForm.setData('max_uses', e.target.value)}
                placeholder="Unlimited"
              />
            </label>
          )}

          <label className="admin-field admin-field--wide">
            Description / modal details (optional)
            <textarea
              rows={2}
              value={createForm.data.description}
              onChange={(e) => createForm.setData('description', e.target.value)}
              placeholder="Displayed inside the popup modal and plan offer cards."
            />
          </label>

          {createForm.data.target_type === 'campaign' && (
            <>
              <div className="admin-field admin-field--wide trial-modal-section-title">
                <span>Popup modal display details (optional overrides)</span>
              </div>
              <label className="admin-field">
                Modal top badge
                <input
                  value={createForm.data.modal_badge}
                  onChange={(e) => createForm.setData('modal_badge', e.target.value)}
                  placeholder="e.g. Platform Launch Offer"
                  maxLength={80}
                />
              </label>
              <label className="admin-field">
                Modal CTA button text (logged-in)
                <input
                  value={createForm.data.modal_cta_label}
                  onChange={(e) => createForm.setData('modal_cta_label', e.target.value)}
                  placeholder="e.g. Claim free launch access"
                  maxLength={80}
                />
              </label>
              <label className="admin-field admin-field--wide">
                Modal headline
                <input
                  value={createForm.data.modal_headline}
                  onChange={(e) => createForm.setData('modal_headline', e.target.value)}
                  placeholder="Leave blank to use duration + plan (e.g. 14 days Free Shop Pro)"
                  maxLength={160}
                />
              </label>
              <label className="admin-field admin-field--wide">
                Modal footer reassurance note
                <input
                  value={createForm.data.modal_footer_note}
                  onChange={(e) => createForm.setData('modal_footer_note', e.target.value)}
                  placeholder="e.g. No upfront charge · Cancel anytime"
                  maxLength={200}
                />
              </label>
            </>
          )}

          <div className="admin-field admin-field--wide trial-checkbox-row">
            {createForm.data.target_type === 'campaign' && (
              <label className="trial-checkbox">
                <input
                  type="checkbox"
                  checked={createForm.data.auto_apply_on_signup}
                  onChange={(e) => createForm.setData('auto_apply_on_signup', e.target.checked)}
                />
                <span>Highlight on seller plan page</span>
              </label>
            )}
            <label className="trial-checkbox">
              <input
                type="checkbox"
                checked={createForm.data.notify_user}
                onChange={(e) => createForm.setData('notify_user', e.target.checked)}
              />
              <span>Send in-app activation notification</span>
            </label>
          </div>

          <label className="admin-field admin-field--wide">
            Audit note (optional)
            <input
              value={createForm.data.reason}
              onChange={(e) => createForm.setData('reason', e.target.value)}
              placeholder="Reason recorded in admin audit log"
            />
          </label>

          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setCreateOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={createForm.processing}>
              {createForm.processing ? 'Saving...' : (createForm.data.target_type === 'user' ? 'Grant free trial' : 'Create campaign')}
            </button>
          </div>
        </form>
      </AccessibleDialog>

      {/* EDIT DIALOG */}
      <AccessibleDialog open={Boolean(editing)} onClose={() => setEditing(null)} ariaLabel="Edit free trial">
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">EDIT FREE TRIAL</span>
            <h2>{editing?.name}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setEditing(null)} aria-label="Close">×</button>
        </div>

        {editErrors.length > 0 && (
          <div className="trial-form-errors" role="alert">
            {editErrors.map((err, idx) => <p key={idx}>{err}</p>)}
          </div>
        )}

        <form onSubmit={submitEdit} className="admin-form-grid">
          <label className="admin-field">
            Trial name
            <input
              required
              value={editForm.data.name}
              onChange={(e) => editForm.setData('name', e.target.value)}
            />
          </label>

          <div className="admin-field admin-field--wide">
            <span>{editing?.targetType === 'user' ? 'Plan' : 'Applicable plans (select 1 or multiple)'}</span>
            <div className="trial-preset-chips" role="group" aria-label="Select applicable plans">
              {(['basic', 'pro', 'direct_plus'] as PlanKey[]).map((pk) => {
                const selected = editForm.data.applicable_plans.includes(pk);
                return (
                  <button
                    key={pk}
                    type="button"
                    aria-pressed={selected}
                    className={selected ? 'is-active' : ''}
                    onClick={() => {
                      if (editing?.targetType === 'user') {
                        editForm.setData((prev) => ({ ...prev, plan_key: pk, applicable_plans: [pk] }));
                        return;
                      }
                      const next = selected
                        ? editForm.data.applicable_plans.filter((item) => item !== pk)
                        : [...editForm.data.applicable_plans, pk];
                      if (next.length === 0) return;
                      editForm.setData((prev) => ({ ...prev, plan_key: next[0], applicable_plans: next }));
                    }}
                  >
                    {PLAN_LABELS[pk]}
                  </button>
                );
              })}
            </div>
          </div>

          <label className="admin-field">
            Status
            <select
              value={editForm.data.status}
              onChange={(e) => editForm.setData('status', e.target.value as TrialStatus)}
            >
              <option value="scheduled">Scheduled</option>
              <option value="active">Active</option>
              <option value="paused">Paused</option>
              <option value="ended">Ended</option>
              <option value="expired">Expired</option>
            </select>
          </label>

          {editing?.targetType === 'campaign' && (
            <>
              <label className="admin-field">
                Promo code (optional)
                <input
                  value={editForm.data.code}
                  onChange={(e) => editForm.setData('code', e.target.value.toUpperCase())}
                />
              </label>

              <label className="admin-field">
                Eligibility
                <select
                  value={editForm.data.eligibility}
                  onChange={(e) => editForm.setData('eligibility', e.target.value as 'all' | 'customers' | 'existing_vendors')}
                >
                  <option value="all">All accounts</option>
                  <option value="customers">Customer accounts only</option>
                  <option value="existing_vendors">Existing vendors only</option>
                </select>
              </label>

              <label className="admin-field">
                Max redemptions
                <input
                  type="number"
                  min={1}
                  max={100000}
                  value={editForm.data.max_uses}
                  onChange={(e) => editForm.setData('max_uses', e.target.value)}
                  placeholder="Unlimited"
                />
              </label>
            </>
          )}

          <label className="admin-field">
            Discount value (%)
            <input
              type="number"
              min={1}
              max={100}
              required
              value={editForm.data.discount_percentage}
              onChange={(e) => editForm.setData('discount_percentage', e.target.value)}
            />
            <small style={{ color: editIsFreeTrial ? '#0b5d42' : '#8a4b08', fontWeight: 600 }}>
              {editIsFreeTrial
                ? '100% detected as a Free Trial (default tag: "Free trial available").'
                : `${editDiscount}% off discount promo (default tag: "Promo available").`}
            </small>
          </label>

          <label className="admin-field">
            Header notification text (optional)
            <input
              value={editForm.data.header_tag_label}
              onChange={(e) => editForm.setData('header_tag_label', e.target.value)}
              placeholder={editDefaultHeaderTag}
              maxLength={60}
            />
            <small style={{ color: '#5a6c62' }}>
              Leave blank to show &quot;{editDefaultHeaderTag}&quot;.
            </small>
          </label>

          <label className="admin-field">
            Duration value
            <input
              type="number"
              min={1}
              max={365}
              required
              value={editForm.data.duration_value}
              onChange={(e) => editForm.setData('duration_value', e.target.value)}
            />
          </label>

          <label className="admin-field">
            Duration unit
            <select
              value={editForm.data.duration_unit}
              onChange={(e) => editForm.setData('duration_unit', e.target.value as DurationUnit)}
            >
              <option value="hours">Hours</option>
              <option value="days">Days</option>
              <option value="weeks">Weeks</option>
              <option value="months">Months</option>
            </select>
          </label>

          <label className="admin-field">
            Start date &amp; time
            <input
              type="datetime-local"
              value={editForm.data.starts_at}
              onChange={(e) => {
                const nextStart = e.target.value;
                const derived = deriveDurationFromDates(nextStart, editForm.data.ends_at);
                editForm.setData((prev) => ({
                  ...prev,
                  starts_at: nextStart,
                  ...(derived ? { duration_value: derived.value, duration_unit: derived.unit } : {}),
                }));
              }}
            />
          </label>

          <label className="admin-field">
            {editing?.targetType === 'campaign' ? 'Promo end date & time' : 'End date & time'}
            <input
              type="datetime-local"
              value={editForm.data.ends_at}
              onChange={(e) => {
                const nextEnd = e.target.value;
                const derived = deriveDurationFromDates(editForm.data.starts_at, nextEnd);
                editForm.setData((prev) => ({
                  ...prev,
                  ends_at: nextEnd,
                  ...(derived ? { duration_value: derived.value, duration_unit: derived.unit } : {}),
                }));
              }}
            />
            {editForm.data.starts_at && editForm.data.ends_at && (
              <small style={{ color: '#0b5d42', fontWeight: 600 }}>
                Duration auto-calculated from start &amp; end dates.
              </small>
            )}
          </label>

          {editing?.targetType === 'campaign' && (
            <label className="admin-field admin-field--wide">
              Eligibility cutoff / Last date to claim (optional)
              <input
                type="datetime-local"
                value={editForm.data.claim_deadline_at}
                onChange={(e) => editForm.setData('claim_deadline_at', e.target.value)}
              />
              <small style={{ color: '#5a6c62' }}>
                After this date, new users can no longer see or claim this promo - users already on it keep access until the promo end date.
              </small>
            </label>
          )}

          <label className="admin-field admin-field--wide">
            Description / modal details
            <textarea
              rows={2}
              value={editForm.data.description}
              onChange={(e) => editForm.setData('description', e.target.value)}
            />
          </label>

          {editing?.targetType === 'campaign' && (
            <>
              <div className="admin-field admin-field--wide trial-modal-section-title">
                <span>Popup modal display details (optional overrides)</span>
              </div>
              <label className="admin-field">
                Modal top badge
                <input
                  value={editForm.data.modal_badge}
                  onChange={(e) => editForm.setData('modal_badge', e.target.value)}
                  placeholder="e.g. Platform Launch Offer"
                  maxLength={80}
                />
              </label>
              <label className="admin-field">
                Modal CTA button text (logged-in)
                <input
                  value={editForm.data.modal_cta_label}
                  onChange={(e) => editForm.setData('modal_cta_label', e.target.value)}
                  placeholder="e.g. Claim free launch access"
                  maxLength={80}
                />
              </label>
              <label className="admin-field admin-field--wide">
                Modal headline
                <input
                  value={editForm.data.modal_headline}
                  onChange={(e) => editForm.setData('modal_headline', e.target.value)}
                  placeholder="Leave blank to use duration + plan (e.g. 14 days Free Shop Pro)"
                  maxLength={160}
                />
              </label>
              <label className="admin-field admin-field--wide">
                Modal footer reassurance note
                <input
                  value={editForm.data.modal_footer_note}
                  onChange={(e) => editForm.setData('modal_footer_note', e.target.value)}
                  placeholder="e.g. No upfront charge · Cancel anytime"
                  maxLength={200}
                />
              </label>
            </>
          )}

          <div className="admin-field admin-field--wide trial-checkbox-row">
            {editing?.targetType === 'campaign' && (
              <label className="trial-checkbox">
                <input
                  type="checkbox"
                  checked={editForm.data.auto_apply_on_signup}
                  onChange={(e) => editForm.setData('auto_apply_on_signup', e.target.checked)}
                />
                <span>Highlight on seller plan page</span>
              </label>
            )}
            <label className="trial-checkbox">
              <input
                type="checkbox"
                checked={editForm.data.notify_user}
                onChange={(e) => editForm.setData('notify_user', e.target.checked)}
              />
              <span>Send in-app notification</span>
            </label>
          </div>

          <label className="admin-field admin-field--wide">
            Reason for change (required for audit log)
            <textarea
              rows={2}
              required
              minLength={3}
              value={editForm.data.reason}
              onChange={(e) => editForm.setData('reason', e.target.value)}
              placeholder="Explain why this trial is being updated..."
            />
          </label>

          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setEditing(null)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={editForm.processing}>
              {editForm.processing ? 'Saving...' : 'Save changes'}
            </button>
          </div>
        </form>
      </AccessibleDialog>

      {/* EXTEND TIMING DIALOG */}
      <AccessibleDialog open={Boolean(extending)} onClose={() => setExtending(null)} ariaLabel="Extend free trial timing">
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">TIMING CONTROL</span>
            <h2>Extend “{extending?.name}”</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setExtending(null)} aria-label="Close">×</button>
        </div>
        <p className="platform-modal-desc">
          Current end time: <strong>{formatDateTime(extending?.endsAt ?? null)}</strong>. Added time stacks on top of the current expiry (or from now if already expired).
        </p>
        <form onSubmit={submitExtend} className="admin-form-grid">
          <div className="admin-field admin-field--wide">
            <span>Quick extend</span>
            <div className="trial-preset-chips">
              {DURATION_PRESETS.map((preset) => (
                <button
                  key={preset.label}
                  type="button"
                  className={Number(extendForm.data.amount) === preset.value && extendForm.data.unit === preset.unit ? 'is-active' : ''}
                  onClick={() => extendForm.setData({ ...extendForm.data, amount: String(preset.value), unit: preset.unit })}
                >
                  +{preset.label}
                </button>
              ))}
            </div>
          </div>
          <label className="admin-field">
            Add amount
            <input
              type="number"
              min={1}
              max={365}
              required
              value={extendForm.data.amount}
              onChange={(e) => extendForm.setData('amount', e.target.value)}
            />
          </label>
          <label className="admin-field">
            Unit
            <select
              value={extendForm.data.unit}
              onChange={(e) => extendForm.setData('unit', e.target.value as DurationUnit)}
            >
              <option value="hours">Hours</option>
              <option value="days">Days</option>
              <option value="weeks">Weeks</option>
              <option value="months">Months</option>
            </select>
          </label>
          <label className="admin-field admin-field--wide">
            Audit note (optional)
            <input
              value={extendForm.data.reason}
              onChange={(e) => extendForm.setData('reason', e.target.value)}
              placeholder="e.g. Extended for testing feedback"
            />
          </label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setExtending(null)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={extendForm.processing}>
              {extendForm.processing ? 'Extending...' : 'Extend trial'}
            </button>
          </div>
        </form>
      </AccessibleDialog>

      <AdminReasonModal
        open={Boolean(statusTarget)}
        title={statusTarget?.nextStatus === 'paused' ? 'Pause free trial' : statusTarget?.nextStatus === 'ended' ? 'End free trial now' : 'Resume free trial'}
        description={
          statusTarget?.nextStatus === 'ended'
            ? `Ending "${statusTarget?.trial.name ?? ''}" immediately revokes active trial access tied to this trial code.`
            : statusTarget?.nextStatus === 'paused'
              ? `Pausing "${statusTarget?.trial.name ?? ''}" stops new redemptions (and pauses direct user trial access).`
              : `Resuming "${statusTarget?.trial.name ?? ''}" reactivates this free trial.`
        }
        confirmLabel={statusTarget?.nextStatus === 'paused' ? 'Pause trial' : statusTarget?.nextStatus === 'ended' ? 'End trial' : 'Resume trial'}
        onClose={() => setStatusTarget(null)}
        onConfirm={(reason) => {
          if (!statusTarget) return;
          router.post(`/admin/free-trials/${statusTarget.trial.id}/status`, {
            status: statusTarget.nextStatus,
            reason,
          }, { preserveScroll: true, onSuccess: () => setStatusTarget(null) });
        }}
      />

      <AdminReasonModal
        open={Boolean(deleting)}
        title="Delete free trial"
        description={`Deleting "${deleting?.name}" permanently removes this trial and revokes any active user subscriptions still using its trial code.`}
        confirmLabel="Delete trial"
        onClose={() => setDeleting(null)}
        onConfirm={(reason) => {
          if (!deleting) return;
          router.delete(`/admin/free-trials/${deleting.id}`, {
            data: { reason },
            preserveScroll: true,
            onSuccess: () => setDeleting(null),
          });
        }}
      />

      <AdminReasonModal
        open={Boolean(revoking)}
        title="Revoke user trial access"
        description={`Revoke ${revoking?.userName ?? 'this user'}'s active ${revoking?.planLabel ?? ''} trial access immediately.`}
        confirmLabel="Revoke access"
        onClose={() => setRevoking(null)}
        onConfirm={(reason) => {
          if (!revoking) return;
          router.post(`/admin/free-trial-redemptions/${revoking.id}/revoke`, {
            reason,
          }, { preserveScroll: true, onSuccess: () => setRevoking(null) });
        }}
      />
    </PlatformAdminLayout>
  );
}
