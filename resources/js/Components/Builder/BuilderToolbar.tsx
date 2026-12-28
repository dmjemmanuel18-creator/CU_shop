import type { ActiveAdminStore } from '../AdminLayout';
import type { BuilderBreakpoint, BuilderPagePayload } from '../../lib/storeBuilderTypes';

export type DraftSaveState = 'idle' | 'dirty' | 'saving' | 'saved' | 'error';

interface BuilderToolbarProps {
  activeStore: ActiveAdminStore;
  logoUrl: string | null;
  pages: BuilderPagePayload[];
  activePage: BuilderPagePayload;
  onSelectPage: (pageSlug: string) => void;
  onOpenPageManager: () => void;
  device: BuilderBreakpoint;
  onDeviceChange: (device: BuilderBreakpoint) => void;
  zoom: 100 | 85 | 75;
  onZoomChange: (zoom: 100 | 85 | 75) => void;
  canUndo: boolean;
  canRedo: boolean;
  onUndo: () => void;
  onRedo: () => void;
  onOpenPalette: () => void;
  onOpenRevisions: () => void;
  saveState: DraftSaveState;
  hasUnpublishedChanges: boolean;
  publishing: boolean;
  onSaveDraftNow: () => void;
  onPublish: () => void;
}

export default function BuilderToolbar({
  activeStore,
  logoUrl,
  pages,
  activePage,
  onSelectPage,
  onOpenPageManager,
  device,
  onDeviceChange,
  zoom,
  onZoomChange,
  canUndo,
  canRedo,
  onUndo,
  onRedo,
  onOpenPalette,
  onOpenRevisions,
  saveState,
  hasUnpublishedChanges,
  publishing,
  onSaveDraftNow,
  onPublish,
}: BuilderToolbarProps) {
  const statusLabel = (() => {
    if (saveState === 'saving') return 'Saving...';
    if (saveState === 'error') return 'Save error';
    if (hasUnpublishedChanges || saveState === 'dirty') return 'Draft';
    return 'Live';
  })();

  const previewHref = activePage.isHome
    ? `/${encodeURIComponent(activeStore.slug)}?preview_draft=1`
    : `/${encodeURIComponent(activeStore.slug)}/p/${encodeURIComponent(activePage.slug)}?preview_draft=1`;

  return (
    <header className="builder-v2-toolbar">
      <div className="builder-v2-toolbar-left">
        <a
          className="shop-editor-back builder-v2-back"
          href={`/seller-admin?store=${encodeURIComponent(activeStore.slug)}`}
          title="Back to seller workspace"
        >
          <span aria-hidden="true">←</span>
          <span className="builder-v2-hide-lg">Workspace</span>
        </a>

        <div className="builder-v2-brand">
          {logoUrl ? (
            <img src={logoUrl} alt="" />
          ) : (
            <span className="builder-v2-brand-initial" aria-hidden="true">
              {activeStore.name.slice(0, 1).toUpperCase()}
            </span>
          )}
          <div className="builder-v2-brand-copy">
            <b title={activeStore.name}>{activeStore.name}</b>
            <small className={`builder-v2-status-dot is-${saveState}${hasUnpublishedChanges ? ' is-unpublished' : ''}`}>
              <i aria-hidden="true" />
              {statusLabel}
            </small>
          </div>
        </div>

        <div className="builder-v2-page-switcher">
          <select
            aria-label="Active storefront page"
            value={activePage.slug}
            onChange={(e) => {
              if (e.target.value === '__manage__') {
                onOpenPageManager();
                return;
              }
              onSelectPage(e.target.value);
            }}
          >
            {pages.map((p) => (
              <option key={p.id} value={p.slug}>
                {p.isHome ? `Home (${p.title})` : `/${p.slug} - ${p.title}`}
              </option>
            ))}
            <option value="__manage__">＋ Manage pages ({pages.length}/8)...</option>
          </select>
          <button
            type="button"
            className="builder-v2-pages-gear"
            onClick={onOpenPageManager}
            title="Manage pages, navigation order, and per-page SEO"
          >
            Pages
          </button>
        </div>
      </div>

      <div className="builder-v2-toolbar-center">
        <button
          type="button"
          className="builder-v2-tool-btn builder-v2-tool-btn--accent"
          onClick={onOpenPalette}
          title="Add section, carousel, container, or block"
        >
          <span aria-hidden="true">＋</span>
          <span>Add</span>
        </button>

        <div className="shop-editor-device-switch builder-v2-device-switch" role="group" aria-label="Preview breakpoint">
          <button
            type="button"
            className={device === 'desktop' ? 'is-active' : ''}
            aria-pressed={device === 'desktop'}
            onClick={() => onDeviceChange('desktop')}
            title="Desktop preview"
          >
            Desktop
          </button>
          <button
            type="button"
            className={device === 'tablet' ? 'is-active' : ''}
            aria-pressed={device === 'tablet'}
            onClick={() => onDeviceChange('tablet')}
            title="Tablet preview (768px)"
          >
            Tablet
          </button>
          <button
            type="button"
            className={device === 'mobile' ? 'is-active' : ''}
            aria-pressed={device === 'mobile'}
            onClick={() => onDeviceChange('mobile')}
            title="Mobile preview (390px)"
          >
            Mobile
          </button>
        </div>

        <select
          aria-label="Canvas zoom"
          className="builder-v2-zoom-select"
          value={zoom}
          onChange={(e) => onZoomChange(Number(e.target.value) as 100 | 85 | 75)}
        >
          <option value={100}>100%</option>
          <option value={85}>85%</option>
          <option value={75}>75%</option>
        </select>
      </div>

      <div className="builder-v2-toolbar-right">
        <div className="shop-editor-history-actions builder-v2-history-group">
          <button type="button" onClick={onUndo} disabled={!canUndo} title="Undo (Ctrl+Z)" aria-label="Undo">
            <span aria-hidden="true">↶</span>
          </button>
          <button type="button" onClick={onRedo} disabled={!canRedo} title="Redo (Ctrl+Shift+Z)" aria-label="Redo">
            <span aria-hidden="true">↷</span>
          </button>
        </div>

        <button type="button" className="builder-v2-tool-btn" onClick={onOpenRevisions} title="Version history and checkpoints">
          <span aria-hidden="true">◷</span>
          <span className="builder-v2-hide-lg">History</span>
        </button>

        <button
          type="button"
          className="builder-v2-draft-btn"
          onClick={onSaveDraftNow}
          disabled={saveState === 'saving'}
          title="Save draft (Ctrl+S)"
        >
          Save
        </button>

        <a
          className="builder-v2-preview-link"
          href={previewHref}
          target="_blank"
          rel="noreferrer"
          title="Preview saved draft of this page in a new tab"
        >
          <span className="builder-v2-hide-md">Preview</span>
          <span aria-hidden="true">↗</span>
        </a>

        <button
          className="shop-editor-publish-button builder-v2-publish-btn"
          type="button"
          disabled={publishing}
          onClick={onPublish}
        >
          {publishing ? 'Publishing...' : 'Publish'}
        </button>
      </div>
    </header>
  );
}
