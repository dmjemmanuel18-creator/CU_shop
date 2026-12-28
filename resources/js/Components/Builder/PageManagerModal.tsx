import { useEffect, useState } from 'react';
import type { BuilderPagePayload } from '../../lib/storeBuilderTypes';

interface PageManagerModalProps {
  storeSlug: string;
  storeName: string;
  csrfToken: string;
  pages: BuilderPagePayload[];
  activePageSlug: string;
  maxPages?: number;
  onSwitchPage: (page: BuilderPagePayload) => void;
  onPagesChange: (pages: BuilderPagePayload[], updatedPage?: BuilderPagePayload) => void;
  onToast: (kind: 'success' | 'error', message: string) => void;
  onClose: () => void;
}

type PageStarterKey = 'about' | 'menu' | 'faq' | 'lookbook' | 'blank';

const STARTER_OPTIONS: { key: PageStarterKey; label: string; hint: string }[] = [
  { key: 'about', label: 'About & Story', hint: 'Brand story, trust badges, and campus pickup info' },
  { key: 'menu', label: 'Menu & Price List', hint: 'Compact food, café, or service menu board' },
  { key: 'faq', label: 'FAQ & Policies', hint: 'Expandable customer FAQ accordion + policies' },
  { key: 'lookbook', label: 'Lookbook & Gallery', hint: 'Visual editorial gallery + product carousel' },
  { key: 'blank', label: 'Clean Starter Section', hint: 'Single custom section ready for your blocks' },
];

function slugifyInput(value: string): string {
  return value
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9\s-]/g, '')
    .replace(/\s+/g, '-')
    .replace(/-+/g, '-')
    .replace(/^-|-$/g, '')
    .slice(0, 60);
}

export default function PageManagerModal({
  storeSlug,
  storeName,
  csrfToken,
  pages,
  activePageSlug,
  maxPages = 8,
  onSwitchPage,
  onPagesChange,
  onToast,
  onClose,
}: PageManagerModalProps) {
  const [mode, setMode] = useState<'edit' | 'create'>('edit');
  const [selectedId, setSelectedId] = useState<number>(() => {
    const active = pages.find((p) => p.slug === activePageSlug);
    return active?.id ?? pages[0]?.id ?? 0;
  });
  const [busy, setBusy] = useState(false);

  // Edit form state
  const selectedPage = pages.find((p) => p.id === selectedId) ?? pages[0] ?? null;
  const [editTitle, setEditTitle] = useState(selectedPage?.title ?? '');
  const [editSlug, setEditSlug] = useState(selectedPage?.slug ?? '');
  const [editShowInNav, setEditShowInNav] = useState(selectedPage?.showInNav ?? true);
  const [editSeoTitle, setEditSeoTitle] = useState(selectedPage?.seoTitle ?? '');
  const [editSeoDesc, setEditSeoDesc] = useState(selectedPage?.seoDescription ?? '');

  // Create form state
  const [newTitle, setNewTitle] = useState('');
  const [newSlug, setNewSlug] = useState('');
  const [newTemplate, setNewTemplate] = useState<PageStarterKey>('about');
  const [duplicateFromId, setDuplicateFromId] = useState<string>('');
  const [newShowInNav, setNewShowInNav] = useState(true);

  useEffect(() => {
    if (!selectedPage) return;
    setEditTitle(selectedPage.title);
    setEditSlug(selectedPage.slug);
    setEditShowInNav(selectedPage.showInNav);
    setEditSeoTitle(selectedPage.seoTitle ?? '');
    setEditSeoDesc(selectedPage.seoDescription ?? '');
  }, [selectedPage?.id]);

  const canCreateMore = pages.length < maxPages;

  const handleCreatePage = async () => {
    if (!newTitle.trim()) {
      onToast('error', 'Enter a page title first.');
      return;
    }
    setBusy(true);
    try {
      const payload: Record<string, unknown> = {
        title: newTitle.trim(),
        show_in_nav: newShowInNav,
        template: newTemplate,
      };
      const cleanedSlug = slugifyInput(newSlug);
      if (cleanedSlug) payload.slug = cleanedSlug;
      if (duplicateFromId) payload.duplicate_from_id = Number(duplicateFromId);

      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(storeSlug)}/builder/pages`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify(payload),
      });
      const data = await res.json();
      if (!res.ok || !data.page) {
        const firstErr = data?.errors ? Object.values(data.errors as Record<string, string[]>)[0]?.[0] : data?.message;
        onToast('error', firstErr || 'Could not create page.');
        return;
      }
      const created = data.page as BuilderPagePayload;
      const nextPages = (data.pages as BuilderPagePayload[]) ?? [...pages, created];
      onPagesChange(nextPages, created);
      onSwitchPage(created);
      onToast('success', `Created "${created.title}" page. You are now editing it on the canvas.`);
      onClose();
    } catch {
      onToast('error', 'Network error while creating page.');
    } finally {
      setBusy(false);
    }
  };

  const handleSavePageSettings = async () => {
    if (!selectedPage) return;
    if (!editTitle.trim()) {
      onToast('error', 'Page title cannot be empty.');
      return;
    }
    setBusy(true);
    try {
      const payload: Record<string, unknown> = {
        title: editTitle.trim(),
        show_in_nav: editShowInNav,
        seo_title: editSeoTitle.trim() || null,
        seo_description: editSeoDesc.trim() || null,
      };
      if (!selectedPage.isHome) {
        const cleaned = slugifyInput(editSlug);
        if (cleaned) payload.slug = cleaned;
      }

      const res = await fetch(
        `/seller-admin/stores/${encodeURIComponent(storeSlug)}/builder/pages/${selectedPage.id}`,
        {
          method: 'PATCH',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
          },
          credentials: 'same-origin',
          body: JSON.stringify(payload),
        },
      );
      const data = await res.json();
      if (!res.ok || !data.page) {
        const firstErr = data?.errors ? Object.values(data.errors as Record<string, string[]>)[0]?.[0] : data?.message;
        onToast('error', firstErr || 'Could not update page settings.');
        return;
      }
      const updated = data.page as BuilderPagePayload;
      const nextPages = (data.pages as BuilderPagePayload[]) ?? pages.map((p) => (p.id === updated.id ? updated : p));
      onPagesChange(nextPages, updated);
      onToast('success', `Saved settings & SEO for "${updated.title}".`);
    } catch {
      onToast('error', 'Network error while saving page settings.');
    } finally {
      setBusy(false);
    }
  };

  const handleReorder = async (index: number, offset: -1 | 1) => {
    const nextIdx = index + offset;
    if (nextIdx < 0 || nextIdx >= pages.length) return;
    const reordered = [...pages];
    [reordered[index], reordered[nextIdx]] = [reordered[nextIdx], reordered[index]];
    onPagesChange(reordered);

    try {
      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(storeSlug)}/builder/pages/reorder`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify({ page_ids: reordered.map((p) => p.id) }),
      });
      const data = await res.json();
      if (res.ok && data.pages) {
        onPagesChange(data.pages as BuilderPagePayload[]);
      }
    } catch {
      // Optimistic order remains in UI
    }
  };

  const handleDeletePage = async (target: BuilderPagePayload) => {
    if (target.isHome) return;
    setBusy(true);
    try {
      const res = await fetch(
        `/seller-admin/stores/${encodeURIComponent(storeSlug)}/builder/pages/${target.id}`,
        {
          method: 'DELETE',
          headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
          },
          credentials: 'same-origin',
        },
      );
      const data = await res.json();
      if (!res.ok) {
        onToast('error', data?.message || 'Could not delete page.');
        return;
      }
      const nextPages = (data.pages as BuilderPagePayload[]) ?? pages.filter((p) => p.id !== target.id);
      onPagesChange(nextPages);
      const home = nextPages.find((p) => p.isHome) ?? nextPages[0];
      if (home) {
        setSelectedId(home.id);
        if (target.slug === activePageSlug) {
          onSwitchPage(home);
        }
      }
      onToast('success', `Deleted page "${target.title}".`);
    } catch {
      onToast('error', 'Network error while deleting page.');
    } finally {
      setBusy(false);
    }
  };

  const previewUrlPath = selectedPage?.isHome
    ? `/${storeSlug}`
    : `/${storeSlug}/p/${slugifyInput(editSlug) || selectedPage?.slug || 'page'}`;

  return (
    <div className="builder-palette-modal-backdrop" onClick={onClose}>
      <div
        className="builder-page-manager-modal"
        role="dialog"
        aria-modal="true"
        aria-label="Storefront Pages and SEO Manager"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="builder-palette-head">
          <div>
            <small>
              MULTI-PAGE STOREFRONT ({pages.length} / {maxPages} PAGES)
            </small>
            <h3>Pages, Navigation &amp; SEO Manager</h3>
          </div>
          <button type="button" className="builder-modal-close" aria-label="Close page manager" onClick={onClose}>
            ×
          </button>
        </div>

        <div className="builder-page-manager-body">
          {/* Left column: pages list */}
          <div className="builder-page-list-pane">
            <div className="builder-page-list-head">
              <b>Store pages</b>
              <button
                type="button"
                className="builder-v2-tool-btn builder-v2-tool-btn--accent"
                disabled={!canCreateMore || busy}
                onClick={() => setMode('create')}
              >
                ＋ New Page
              </button>
            </div>

            <div className="builder-page-list">
              {pages.map((p, idx) => {
                const isSelected = mode === 'edit' && selectedPage?.id === p.id;
                const isEditingOnCanvas = p.slug === activePageSlug;
                return (
                  <div
                    key={p.id}
                    className={`builder-page-row${isSelected ? ' is-selected' : ''}`}
                    onClick={() => {
                      setSelectedId(p.id);
                      setMode('edit');
                    }}
                  >
                    <div className="builder-page-row-main">
                      <div className="builder-page-row-title">
                        <strong>{p.title}</strong>
                        {p.isHome && <span className="builder-page-pill is-home">Home</span>}
                        {isEditingOnCanvas && <span className="builder-page-pill is-active">On Canvas</span>}
                        {p.showInNav && <span className="builder-page-pill">In Nav</span>}
                        {!p.isPublished && !p.isHome && <span className="builder-page-pill is-draft">Draft</span>}
                      </div>
                      <small>{p.isHome ? `/${storeSlug}` : `/${storeSlug}/p/${p.slug}`}</small>
                    </div>

                    <div className="builder-page-row-actions" onClick={(e) => e.stopPropagation()}>
                      <button
                        type="button"
                        disabled={idx === 0 || busy}
                        title="Move earlier in navigation"
                        onClick={() => void handleReorder(idx, -1)}
                      >
                        ↑
                      </button>
                      <button
                        type="button"
                        disabled={idx === pages.length - 1 || busy}
                        title="Move later in navigation"
                        onClick={() => void handleReorder(idx, 1)}
                      >
                        ↓
                      </button>
                      <button
                        type="button"
                        className="is-canvas-btn"
                        disabled={isEditingOnCanvas}
                        onClick={() => {
                          onSwitchPage(p);
                          onClose();
                        }}
                      >
                        {isEditingOnCanvas ? 'Active' : 'Edit'}
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>

            {!canCreateMore && (
              <p className="shop-editor-field-note">
                Maximum of {maxPages} pages reached. Delete an unused sub-page to create another.
              </p>
            )}
          </div>

          {/* Right column: create or edit SEO/settings */}
          <div className="builder-page-detail-pane">
            {mode === 'create' ? (
              <div className="shop-editor-property-fields">
                <div className="builder-selected-badge-bar">
                  <div>
                    <small>CREATE SUB-PAGE</small>
                    <strong>Add a new page to {storeName}</strong>
                  </div>
                  <button type="button" className="builder-v2-draft-btn" onClick={() => setMode('edit')}>
                    Cancel
                  </button>
                </div>

                <label className="shop-editor-field">
                  Page title
                  <input
                    maxLength={100}
                    placeholder="e.g. About Us, Menu, FAQ, Lookbook"
                    value={newTitle}
                    onChange={(e) => {
                      setNewTitle(e.target.value);
                      if (!newSlug || newSlug === slugifyInput(newTitle)) {
                        setNewSlug(slugifyInput(e.target.value));
                      }
                    }}
                  />
                </label>

                <label className="shop-editor-field">
                  URL slug
                  <input
                    maxLength={60}
                    placeholder="about-us"
                    value={newSlug}
                    onChange={(e) => setNewSlug(slugifyInput(e.target.value))}
                  />
                  <small className="shop-editor-field-note">
                    Public URL: /{storeSlug}/p/{newSlug || slugifyInput(newTitle) || 'new-page'} (goes live when you click Publish)
                  </small>
                </label>

                <label className="shop-editor-field">
                  Starter page layout
                  <select
                    value={duplicateFromId ? `__dup_${duplicateFromId}` : newTemplate}
                    onChange={(e) => {
                      const val = e.target.value;
                      if (val.startsWith('__dup_')) {
                        setDuplicateFromId(val.replace('__dup_', ''));
                      } else {
                        setDuplicateFromId('');
                        setNewTemplate(val as PageStarterKey);
                      }
                    }}
                  >
                    <optgroup label="Starter Page Layouts">
                      {STARTER_OPTIONS.map((opt) => (
                        <option key={opt.key} value={opt.key}>
                          {opt.label} - {opt.hint}
                        </option>
                      ))}
                    </optgroup>
                    <optgroup label="Duplicate Existing Page">
                      {pages.map((p) => (
                        <option key={p.id} value={`__dup_${p.id}`}>
                          Copy layout from: {p.title}
                        </option>
                      ))}
                    </optgroup>
                  </select>
                </label>

                <label className="shop-editor-toggle">
                  <span>
                    <b>Show in storefront header &amp; footer navigation</b>
                    <small>Visitors can click directly to this page from your shop nav bar.</small>
                  </span>
                  <input
                    type="checkbox"
                    checked={newShowInNav}
                    onChange={(e) => setNewShowInNav(e.target.checked)}
                  />
                </label>

                <button
                  type="button"
                  className="shop-editor-publish-button"
                  disabled={busy || !newTitle.trim()}
                  onClick={() => void handleCreatePage()}
                >
                  {busy ? 'Creating page...' : 'Create & Open on Canvas'}
                </button>
              </div>
            ) : selectedPage ? (
              <div className="shop-editor-property-fields">
                <div className="builder-selected-badge-bar">
                  <div>
                    <small>{selectedPage.isHome ? 'HOME PAGE' : 'SUB-PAGE SETTINGS & SEO'}</small>
                    <strong>{selectedPage.title}</strong>
                  </div>
                  {selectedPage.slug !== activePageSlug && (
                    <button
                      type="button"
                      className="builder-v2-tool-btn builder-v2-tool-btn--accent"
                      onClick={() => {
                        onSwitchPage(selectedPage);
                        onClose();
                      }}
                    >
                      Edit on Canvas
                    </button>
                  )}
                </div>

                <div className="shop-editor-field-pair">
                  <label className="shop-editor-field">
                    Navigation title
                    <input
                      maxLength={100}
                      value={editTitle}
                      onChange={(e) => setEditTitle(e.target.value)}
                    />
                  </label>
                  <label className="shop-editor-field">
                    URL slug
                    <input
                      maxLength={60}
                      value={selectedPage.isHome ? 'home' : editSlug}
                      disabled={selectedPage.isHome}
                      onChange={(e) => setEditSlug(slugifyInput(e.target.value))}
                    />
                  </label>
                </div>

                <label className="shop-editor-toggle">
                  <span>
                    <b>Show in storefront navigation</b>
                    <small>Displays link in your shop header and multi-column footer.</small>
                  </span>
                  <input
                    type="checkbox"
                    checked={editShowInNav}
                    onChange={(e) => setEditShowInNav(e.target.checked)}
                  />
                </label>

                <div className="shop-editor-property-group">
                  <b>Search &amp; Social Share Metadata (SEO)</b>
                  <label className="shop-editor-field">
                    <span className="shop-editor-label-row">
                      SEO title <span className="shop-editor-label-value">{editSeoTitle.length}/120</span>
                    </span>
                    <input
                      maxLength={120}
                      placeholder={`${editTitle || selectedPage.title} · ${storeName}`}
                      value={editSeoTitle}
                      onChange={(e) => setEditSeoTitle(e.target.value)}
                    />
                  </label>
                  <label className="shop-editor-field">
                    <span className="shop-editor-label-row">
                      SEO meta description <span className="shop-editor-label-value">{editSeoDesc.length}/260</span>
                    </span>
                    <textarea
                      rows={3}
                      maxLength={260}
                      placeholder={`Explore ${editTitle || selectedPage.title} at ${storeName} on Campus Store.`}
                      value={editSeoDesc}
                      onChange={(e) => setEditSeoDesc(e.target.value)}
                    />
                  </label>

                  <div className="builder-seo-preview">
                    <small>LIVE SEARCH &amp; WHATSAPP SHARE PREVIEW</small>
                    <strong>{editSeoTitle.trim() || `${editTitle || selectedPage.title} · ${storeName}`}</strong>
                    <span>campusstore.com.ng{previewUrlPath}</span>
                    <p>
                      {editSeoDesc.trim()
                        || `Visit ${storeName} on Campus Store to browse ${editTitle || selectedPage.title}, student deals, and campus pickup options.`}
                    </p>
                  </div>
                </div>

                <div className="builder-page-detail-footer">
                  <button
                    type="button"
                    className="shop-editor-publish-button"
                    disabled={busy}
                    onClick={() => void handleSavePageSettings()}
                  >
                    {busy ? 'Saving...' : 'Save Page & SEO Settings'}
                  </button>

                  {!selectedPage.isHome && (
                    <button
                      type="button"
                      className="shop-editor-danger-button"
                      disabled={busy}
                      onClick={() => void handleDeletePage(selectedPage)}
                    >
                      Delete Page
                    </button>
                  )}
                </div>
              </div>
            ) : null}
          </div>
        </div>
      </div>
    </div>
  );
}
