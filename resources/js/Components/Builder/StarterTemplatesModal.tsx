import { useState } from 'react';
import TemplateThemeMiniPreview from './TemplateThemeMiniPreview';
import { STORE_STARTER_TEMPLATES, type StoreStarterTemplate } from '../../lib/storeStarterTemplates';

interface StarterTemplatesModalProps {
  embedded?: boolean;
  applyingKey?: string | null;
  startingBlank?: boolean;
  onStartBlank?: () => void;
  onApplySite: (template: StoreStarterTemplate) => void;
  onClose?: () => void;
}

type TemplateFilter = 'all' | 'retail' | 'food_services' | 'dark' | 'light';

const FILTER_OPTIONS: { key: TemplateFilter; label: string }[] = [
  { key: 'all', label: 'All (6)' },
  { key: 'retail', label: 'Retail & Drops' },
  { key: 'food_services', label: 'Food & Services' },
  { key: 'light', label: 'Light' },
  { key: 'dark', label: 'Dark' },
];

function matchesFilter(tpl: StoreStarterTemplate, filter: TemplateFilter): boolean {
  if (filter === 'all') return true;
  if (filter === 'dark') return tpl.bannerStyle === 'night';
  if (filter === 'light') return tpl.bannerStyle !== 'night';
  if (filter === 'food_services') return tpl.key === 'bites_cafe' || tpl.key === 'beauty_studio';
  if (filter === 'retail') {
    return ['campus_classic', 'streetwear_drop', 'tech_gadgets_lab', 'minimal_boutique'].includes(tpl.key);
  }
  return true;
}

export default function StarterTemplatesModal({
  embedded = false,
  applyingKey = null,
  startingBlank = false,
  onStartBlank,
  onApplySite,
  onClose,
}: StarterTemplatesModalProps) {
  const [filter, setFilter] = useState<TemplateFilter>('all');
  const [search, setSearch] = useState('');

  const q = search.trim().toLowerCase();
  const visibleTemplates = STORE_STARTER_TEMPLATES.filter((tpl) => {
    if (!matchesFilter(tpl, filter)) return false;
    if (!q) return true;
    return (
      tpl.name.toLowerCase().includes(q)
      || tpl.vibe.toLowerCase().includes(q)
      || tpl.bestFor.toLowerCase().includes(q)
      || tpl.pages.some((p) => p.title.toLowerCase().includes(q))
    );
  });

  const content = (
    <>
      <div className="builder-rail-search">
        <input
          type="search"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Search streetwear, cafe, beauty, tech..."
        />
      </div>

      <div className="builder-rail-tabs" role="tablist" aria-label="Filter site templates">
        {FILTER_OPTIONS.map((opt) => (
          <button
            key={opt.key}
            type="button"
            role="tab"
            aria-selected={filter === opt.key}
            className={filter === opt.key ? 'is-active' : ''}
            onClick={() => setFilter(opt.key)}
          >
            {opt.label}
          </button>
        ))}
      </div>

      <div className={embedded ? 'builder-rail-panel-scroll' : 'builder-palette-body'}>
        {onStartBlank && (
          <div className="builder-blank-canvas-card">
            <div className="builder-blank-canvas-head">
              <span className="builder-blank-canvas-icon" aria-hidden="true">＋</span>
              <div>
                <div className="builder-blank-canvas-title-row">
                  <strong>Start from Blank Canvas</strong>
                  <em>Draft only</em>
                </div>
                <small>
                  Build this page from scratch. Saving keeps your live shop untouched until you click Publish.
                </small>
              </div>
            </div>
            <button
              type="button"
              className="builder-blank-canvas-btn"
              disabled={Boolean(applyingKey) || startingBlank}
              onClick={() => {
                onStartBlank();
                if (!embedded) onClose?.();
              }}
            >
              {startingBlank ? 'Preparing blank draft...' : 'Start Blank Draft'}
            </button>
          </div>
        )}

        <p className="shop-editor-field-note" style={{ marginBottom: 12 }}>
          Complete multi-page websites with navigation, SEO, and matching Theme. Your products, logo, cover &amp; bio stay intact, with an automatic History backup.
        </p>

        {visibleTemplates.length === 0 ? (
          <div className="builder-v2-empty-slot">
            No site templates match &ldquo;{search}&rdquo;. Try clearing your search.
          </div>
        ) : (
          <div className={embedded ? 'builder-templates-stack' : 'builder-templates-grid'}>
            {visibleTemplates.map((tpl) => {
              const isApplying = applyingKey === tpl.key;
              return (
                <article className="builder-template-card" key={tpl.key}>
                  <TemplateThemeMiniPreview template={tpl} pageCategory="home" />

                  <div className="builder-template-body">
                    <div className="builder-template-title-row">
                      <strong>{tpl.name}</strong>
                      <span>{tpl.pages.length} Pages</span>
                    </div>
                    <small>{tpl.bestFor}</small>

                    <div className="builder-template-meta-row">
                      <em>{tpl.headingFont} + {tpl.bodyFont}</em>
                      <em>{tpl.headerVariant} nav</em>
                    </div>

                    <div className="builder-template-pages-list">
                      {tpl.pages.map((pg) => (
                        <div className="builder-template-page-chip" key={pg.slug} title={pg.summary}>
                          <b>{pg.title}</b>
                          <span>{pg.isHome ? '/' : `/p/${pg.slug}`}</span>
                        </div>
                      ))}
                    </div>

                    <div className="builder-template-actions builder-template-actions--single">
                      <button
                        type="button"
                        className="shop-editor-publish-button"
                        disabled={Boolean(applyingKey)}
                        onClick={() => {
                          onApplySite(tpl);
                          if (!embedded) onClose?.();
                        }}
                      >
                        {isApplying ? 'Applying pages...' : `Apply ${tpl.pages.length}-Page Site`}
                      </button>
                    </div>
                  </div>
                </article>
              );
            })}
          </div>
        )}
      </div>
    </>
  );

  if (embedded) {
    return <div className="builder-studio-embedded-view">{content}</div>;
  }

  return (
    <div className="builder-palette-modal-backdrop" onClick={onClose}>
      <div
        className="builder-palette-modal"
        role="dialog"
        aria-modal="true"
        aria-label="Multi-page site templates"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="builder-palette-head">
          <div>
            <small>MULTI-PAGE STOREFRONT TEMPLATES</small>
            <h3>Full-Fledged Site Templates</h3>
          </div>
          <button type="button" className="builder-modal-close" aria-label="Close templates" onClick={onClose}>
            ×
          </button>
        </div>
        {content}
      </div>
    </div>
  );
}
