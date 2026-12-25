import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import AccessibleDialog from '../../Components/AccessibleDialog';
import PaginationControls from '../../Components/PaginationControls';
import Icon from '../../Components/Icon';
import type { PaginatedData } from '../../types';

type VerificationRow = {
  id: number;
  storeId: number | null;
  isDirect: boolean;
  storeName: string;
  storeSlug: string;
  userName: string;
  userEmail: string;
  method: 'student_email' | 'document' | string;
  status: 'pending' | 'approved' | 'rejected' | 'superseded' | string;
  studentEmail: string | null;
  documentType: string | null;
  documentTypeLabel: string | null;
  matricNumber: string | null;
  reviewNote: string | null;
  hasDocument: boolean;
  documentExists: boolean;
  documentIsPdf: boolean;
  documentUrl: string | null;
  hasSelfie: boolean;
  selfieExists: boolean;
  selfieUrl: string | null;
  createdAt: string | null;
  reviewedAt: string | null;
};

type StoreOption = { id: number; name: string; slug: string };
type UserOption = { id: number; name: string; email: string };

type Props = {
  badges: AdminBadges;
  verificationRequests: PaginatedData<VerificationRow>;
  stats: {
    pending: number;
    approved: number;
    documents: number;
  };
  search: string;
  statusFilter: string;
  methodFilter: string;
  scopeFilter: string;
  documentTypes: Record<string, string>;
  storeOptions: StoreOption[];
  userOptions: UserOption[];
};

function formatDate(iso: string | null): string {
  if (!iso) return '-';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '-';
  return d.toLocaleDateString('en-NG', { day: 'numeric', month: 'short', year: 'numeric' });
}

function statusTagClass(status: string): string {
  if (status === 'approved') return 'admin-tag--live';
  if (status === 'rejected') return 'admin-tag--cancelled';
  if (status === 'superseded') return 'admin-tag--draft';
  return 'admin-tag--pending';
}

export default function Verifications({
  badges,
  verificationRequests,
  stats,
  search,
  statusFilter,
  methodFilter,
  scopeFilter,
  documentTypes,
  storeOptions,
  userOptions,
}: Props) {
  const [query, setQuery] = useState(search);
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editingVr, setEditingVr] = useState<VerificationRow | null>(null);
  const [previewTarget, setPreviewTarget] = useState<{
    row: VerificationRow;
    fileType: 'document' | 'selfie';
    url: string;
    isPdf: boolean;
    exists: boolean;
  } | null>(null);

  const form = useForm({
    target_type: 'store' as 'store' | 'direct',
    store_id: storeOptions[0] ? String(storeOptions[0].id) : '',
    user_id: userOptions[0] ? String(userOptions[0].id) : '',
    method: 'document',
    status: 'pending',
    student_email: '',
    document_type: Object.keys(documentTypes)[0] ?? 'student_id',
    matric_number: '',
    review_note: '',
  });

  function applyFilters(next: { q?: string; status?: string; method?: string; scope?: string }) {
    router.get('/admin/verifications', {
      q: (next.q ?? query) || undefined,
      status: next.status ?? statusFilter,
      method: next.method ?? methodFilter,
      scope: next.scope ?? scopeFilter,
    }, { preserveState: true, replace: true });
  }

  function submitSearch(e: FormEvent) {
    e.preventDefault();
    applyFilters({ q: query });
  }

  function openCreate() {
    setEditingVr(null);
    form.clearErrors();
    form.setData({
      target_type: 'store',
      store_id: storeOptions[0] ? String(storeOptions[0].id) : '',
      user_id: userOptions[0] ? String(userOptions[0].id) : '',
      method: 'document',
      status: 'pending',
      student_email: '',
      document_type: Object.keys(documentTypes)[0] ?? 'student_id',
      matric_number: '',
      review_note: '',
    });
    setDialogOpen(true);
  }

  function openEdit(vr: VerificationRow, presetStatus?: 'approved' | 'rejected') {
    setEditingVr(vr);
    form.clearErrors();
    form.setData({
      target_type: vr.isDirect ? 'direct' : 'store',
      store_id: vr.storeId ? String(vr.storeId) : '',
      user_id: '',
      method: vr.method,
      status: presetStatus ?? (vr.status === 'superseded' ? 'pending' : vr.status),
      student_email: vr.studentEmail ?? '',
      document_type: vr.documentType ?? (Object.keys(documentTypes)[0] ?? 'student_id'),
      matric_number: vr.matricNumber ?? '',
      review_note: vr.reviewNote ?? '',
    });
    setDialogOpen(true);
  }

  function submitForm(e: FormEvent) {
    e.preventDefault();
    if (editingVr) {
      form.put(`/admin/verification-requests/${editingVr.id}`, {
        preserveScroll: true,
        onSuccess: () => {
          setDialogOpen(false);
          setEditingVr(null);
        },
      });
      return;
    }

    form.post('/admin/verification-requests', {
      preserveScroll: true,
      onSuccess: () => {
        setDialogOpen(false);
      },
    });
  }

  function openPreview(row: VerificationRow, fileType: 'document' | 'selfie') {
    const url = fileType === 'document' ? row.documentUrl : row.selfieUrl;
    if (!url) return;
    setPreviewTarget({
      row,
      fileType,
      url,
      isPdf: fileType === 'document' ? row.documentIsPdf : false,
      exists: fileType === 'document' ? row.documentExists : row.selfieExists,
    });
  }

  return (
    <PlatformAdminLayout title="Verifications" active="verifications" badges={badges}>
      <section className="admin-stat-grid admin-stat-grid--compact" aria-label="Verification summary">
        <article className="admin-stat-card">
          <div className="admin-stat-icon"><Icon name="shield-check" size={18} /></div>
          <span className="admin-stat-label">Pending review</span>
          <strong>{stats.pending}</strong>
        </article>
        <article className="admin-stat-card">
          <div className="admin-stat-icon"><Icon name="check" size={18} /></div>
          <span className="admin-stat-label">Approved</span>
          <strong>{stats.approved}</strong>
        </article>
        <article className="admin-stat-card">
          <div className="admin-stat-icon"><Icon name="image" size={18} /></div>
          <span className="admin-stat-label">Document uploads</span>
          <strong>{stats.documents}</strong>
        </article>
      </section>

      <section className="admin-panel" style={{ marginTop: 18 }}>
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'pending', 'approved', 'rejected', 'superseded'].map((s) => (
              <button
                key={s}
                type="button"
                className={statusFilter === s ? 'is-active' : ''}
                onClick={() => applyFilters({ status: s })}
              >
                {s === 'all' ? 'All statuses' : s.charAt(0).toUpperCase() + s.slice(1)}
              </button>
            ))}
          </div>
          <div className="platform-inline-actions">
            <select
              className="admin-table-select"
              aria-label="Filter by seller type"
              value={scopeFilter}
              onChange={(e) => applyFilters({ scope: e.target.value })}
            >
              <option value="all">All sellers</option>
              <option value="store">Shops</option>
              <option value="direct">Direct sellers</option>
            </select>
            <select
              className="admin-table-select"
              aria-label="Filter by verification method"
              value={methodFilter}
              onChange={(e) => applyFilters({ method: e.target.value })}
            >
              <option value="all">All methods</option>
              <option value="document">Document upload</option>
              <option value="student_email">Student email</option>
            </select>
            <form className="admin-search-field" onSubmit={submitSearch}>
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search shop, email, or matric" />
            </form>
            <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>+ Add record</button>
          </div>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Seller and shop verification requests</caption>
            <thead>
              <tr>
                <th scope="col">Seller / Shop</th>
                <th scope="col">Method &amp; details</th>
                <th scope="col">Submitted files</th>
                <th scope="col">Status</th>
                <th scope="col">Submitted</th>
                <th scope="col" className="is-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              {verificationRequests.data.map((vr) => (
                <tr key={vr.id}>
                  <td>
                    <strong>{vr.storeName}</strong>
                    <small>{vr.userEmail}{vr.matricNumber ? ` · ${vr.matricNumber}` : ''}</small>
                  </td>
                  <td>
                    <span className="direct-admin-cap">{vr.method.replaceAll('_', ' ')}</span>
                    <small>{vr.method === 'student_email' ? (vr.studentEmail || '-') : (vr.documentTypeLabel || 'Student document')}</small>
                  </td>
                  <td>
                    {vr.method === 'document' ? (
                      <div className="admin-verification-files">
                        {vr.hasDocument ? (
                          <button
                            type="button"
                            className="admin-button admin-button--outline admin-verification-file-btn"
                            onClick={() => openPreview(vr, 'document')}
                          >
                            <Icon name="image" size={14} />
                            <span>{vr.documentExists ? (vr.documentIsPdf ? 'View PDF' : 'View doc') : 'Missing file'}</span>
                          </button>
                        ) : (
                          <small>No document</small>
                        )}
                        {vr.hasSelfie && (
                          <button
                            type="button"
                            className="admin-button admin-button--outline admin-verification-file-btn"
                            onClick={() => openPreview(vr, 'selfie')}
                          >
                            <Icon name="user" size={14} />
                            <span>{vr.selfieExists ? 'View selfie' : 'Missing selfie'}</span>
                          </button>
                        )}
                      </div>
                    ) : (
                      <small>Email confirmation</small>
                    )}
                  </td>
                  <td>
                    <span className={`admin-tag ${statusTagClass(vr.status)}`}>{vr.status}</span>
                    {vr.reviewNote && <small>{vr.reviewNote}</small>}
                  </td>
                  <td>{formatDate(vr.createdAt)}</td>
                  <td className="is-right">
                    <div className="platform-inline-actions admin-table-actions">
                      {vr.status !== 'approved' && (
                        <button
                          type="button"
                          className="admin-button admin-button--outline"
                          aria-label={`Approve verification #${vr.id} for ${vr.storeName}`}
                          onClick={() => openEdit(vr, 'approved')}
                        >
                          Approve
                        </button>
                      )}
                      {vr.status !== 'rejected' && (
                        <button
                          type="button"
                          className="admin-button admin-button--outline admin-button--danger"
                          aria-label={`Reject verification #${vr.id} for ${vr.storeName}`}
                          onClick={() => openEdit(vr, 'rejected')}
                        >
                          Reject
                        </button>
                      )}
                      <button
                        type="button"
                        className="admin-button admin-button--outline"
                        aria-label={`Edit verification #${vr.id} for ${vr.storeName}`}
                        onClick={() => openEdit(vr)}
                      >
                        Edit
                      </button>
                      <button
                        type="button"
                        className="admin-button admin-button--outline admin-button--danger"
                        aria-label={`Delete verification #${vr.id} for ${vr.storeName}`}
                        onClick={() => {
                          if (window.confirm(`Delete verification request #${vr.id} for ${vr.storeName}?`)) {
                            router.delete(`/admin/verification-requests/${vr.id}`, { preserveScroll: true });
                          }
                        }}
                      >
                        Delete
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
              {verificationRequests.data.length === 0 && (
                <tr>
                  <td colSpan={6} className="admin-table-empty">No verification requests match the current filter.</td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={verificationRequests} label="verification requests" />
      </section>

      <AccessibleDialog
        open={dialogOpen}
        onClose={() => setDialogOpen(false)}
        ariaLabel={editingVr ? `Review verification #${editingVr.id}` : 'Add verification record'}
        dialogStyle={{ maxWidth: editingVr?.hasDocument ? 760 : 560 }}
      >
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">VERIFICATION REVIEW</span>
            <h2>{editingVr ? `Review #${editingVr.id} · ${editingVr.storeName}` : 'Add verification record'}</h2>
          </div>
          <button type="button" className="admin-dialog-close" onClick={() => setDialogOpen(false)} aria-label="Close">×</button>
        </div>

        {editingVr && editingVr.method === 'document' && (editingVr.hasDocument || editingVr.hasSelfie) && (
          <div className="admin-verification-review-media">
            {editingVr.hasDocument && (
              <div className="admin-verification-media-card">
                <div className="admin-verification-media-head">
                  <strong>{editingVr.documentTypeLabel || 'Student document'}</strong>
                  {editingVr.documentUrl && editingVr.documentExists && (
                    <div className="platform-inline-actions">
                      <a className="admin-text-link" href={editingVr.documentUrl} target="_blank" rel="noreferrer">Open</a>
                      <a className="admin-text-link" href={`${editingVr.documentUrl}?download=1`}>Download</a>
                    </div>
                  )}
                </div>
                {editingVr.documentExists && editingVr.documentUrl ? (
                  editingVr.documentIsPdf ? (
                    <iframe src={editingVr.documentUrl} title={`Document for ${editingVr.storeName}`} className="admin-verification-preview-frame" />
                  ) : (
                    <img src={editingVr.documentUrl} alt={`Submitted verification document for ${editingVr.storeName}`} className="admin-verification-preview-img" />
                  )
                ) : (
                  <p className="admin-verification-missing">Document file is missing from server storage.</p>
                )}
              </div>
            )}
            {editingVr.hasSelfie && (
              <div className="admin-verification-media-card">
                <div className="admin-verification-media-head">
                  <strong>Selfie holding document</strong>
                  {editingVr.selfieUrl && editingVr.selfieExists && (
                    <div className="platform-inline-actions">
                      <a className="admin-text-link" href={editingVr.selfieUrl} target="_blank" rel="noreferrer">Open</a>
                      <a className="admin-text-link" href={`${editingVr.selfieUrl}?download=1`}>Download</a>
                    </div>
                  )}
                </div>
                {editingVr.selfieExists && editingVr.selfieUrl ? (
                  <img src={editingVr.selfieUrl} alt={`Selfie verification photo for ${editingVr.storeName}`} className="admin-verification-preview-img" />
                ) : (
                  <p className="admin-verification-missing">Selfie file is missing from server storage.</p>
                )}
              </div>
            )}
          </div>
        )}

        <form onSubmit={submitForm} className="admin-form-grid">
          {!editingVr && (
            <>
              <label className="admin-field">
                Seller type
                <select value={form.data.target_type} onChange={(e) => form.setData('target_type', e.target.value as 'store' | 'direct')}>
                  <option value="store">Shop</option>
                  <option value="direct">Direct seller</option>
                </select>
              </label>
              {form.data.target_type === 'store' ? (
                <label className="admin-field">
                  Shop
                  <select value={form.data.store_id} onChange={(e) => form.setData('store_id', e.target.value)} required>
                    {storeOptions.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                  </select>
                  {form.errors.store_id && <small className="admin-field-error">{form.errors.store_id}</small>}
                </label>
              ) : (
                <label className="admin-field">
                  Direct seller
                  <select value={form.data.user_id} onChange={(e) => form.setData('user_id', e.target.value)} required>
                    {userOptions.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}
                  </select>
                  {form.errors.user_id && <small className="admin-field-error">{form.errors.user_id}</small>}
                </label>
              )}
              <label className="admin-field">
                Method
                <select value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>
                  <option value="document">Document upload</option>
                  <option value="student_email">Student email</option>
                </select>
              </label>
            </>
          )}
          <label className="admin-field">
            Decision / Status
            <select value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
              <option value="pending">Pending</option>
              <option value="approved">Approved</option>
              <option value="rejected">Rejected</option>
            </select>
          </label>
          <label className="admin-field">
            Student email
            <input type="email" value={form.data.student_email} onChange={(e) => form.setData('student_email', e.target.value)} placeholder="name@stu.cu.edu.ng" />
          </label>
          <label className="admin-field">
            Document type
            <select value={form.data.document_type} onChange={(e) => form.setData('document_type', e.target.value)}>
              {Object.entries(documentTypes).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
            </select>
          </label>
          <label className="admin-field">
            Matric/Reg No.
            <input value={form.data.matric_number} onChange={(e) => form.setData('matric_number', e.target.value)} placeholder="25XX00000/2X0XXXX" />
          </label>
          <label className="admin-field admin-field--wide">
            Review note
            <textarea rows={2} value={form.data.review_note} onChange={(e) => form.setData('review_note', e.target.value)} placeholder="Optional feedback shown to the seller" />
          </label>
          <div className="admin-form-actions admin-field--wide">
            <button type="button" className="admin-button admin-button--outline" onClick={() => setDialogOpen(false)}>Cancel</button>
            <button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>
              {form.processing ? 'Saving…' : editingVr ? 'Save decision' : 'Save record'}
            </button>
          </div>
        </form>
      </AccessibleDialog>

      <AccessibleDialog
        open={Boolean(previewTarget)}
        onClose={() => setPreviewTarget(null)}
        ariaLabel="Verification document preview"
        dialogStyle={{ maxWidth: 860 }}
      >
        {previewTarget && (
          <>
            <div className="admin-dialog-heading">
              <div>
                <span className="admin-eyebrow">{previewTarget.fileType === 'selfie' ? 'SELFIE VERIFICATION' : 'SUBMITTED DOCUMENT'}</span>
                <h2>{previewTarget.row.storeName}</h2>
              </div>
              <button type="button" className="admin-dialog-close" onClick={() => setPreviewTarget(null)} aria-label="Close">×</button>
            </div>
            <div className="admin-verification-modal-body">
              {previewTarget.exists ? (
                previewTarget.isPdf ? (
                  <iframe
                    src={previewTarget.url}
                    title={`Verification PDF for ${previewTarget.row.storeName}`}
                    className="admin-verification-preview-frame admin-verification-preview-frame--lg"
                  />
                ) : (
                  <img
                    src={previewTarget.url}
                    alt={`Verification ${previewTarget.fileType} for ${previewTarget.row.storeName}`}
                    className="admin-verification-preview-img admin-verification-preview-img--lg"
                  />
                )
              ) : (
                <p className="admin-verification-missing">This file is no longer available on the server.</p>
              )}
            </div>
            <div className="admin-form-actions" style={{ marginTop: 14, justifyContent: 'space-between' }}>
              <div className="platform-inline-actions">
                {previewTarget.exists && (
                  <>
                    <a href={previewTarget.url} target="_blank" rel="noreferrer" className="admin-button admin-button--outline">Open in new tab</a>
                    <a href={`${previewTarget.url}?download=1`} className="admin-button admin-button--outline">Download</a>
                  </>
                )}
              </div>
              <div className="platform-inline-actions">
                <button
                  type="button"
                  className="admin-button admin-button--primary"
                  onClick={() => {
                    const targetRow = previewTarget.row;
                    setPreviewTarget(null);
                    openEdit(targetRow, 'approved');
                  }}
                >
                  Review &amp; decide
                </button>
                <button type="button" className="admin-button admin-button--outline" onClick={() => setPreviewTarget(null)}>Close</button>
              </div>
            </div>
          </>
        )}
      </AccessibleDialog>
    </PlatformAdminLayout>
  );
}
