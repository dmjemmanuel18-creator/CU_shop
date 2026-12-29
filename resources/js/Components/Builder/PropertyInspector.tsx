import { useEffect, useState } from 'react';
import ContrastGuardrail from '../ContrastGuardrail';
import StyleInfoTip from '../StyleInfoTip';
import TemplateThemeMiniPreview from './TemplateThemeMiniPreview';
import {
  BLOCK_TYPE_LABELS,
  canRemoveNode,
  createBlockByType,
  displayNameForNode,
  generateBlockId,
  isBuiltinSectionBlock,
  isCommerceSectionBlock,
  isContainerBlock,
  SMART_QUERY_LABELS,
  type BlockStyleLayer,
  type BuilderBreakpoint,
  type BuilderFooterColumn,
  type BuilderFooterLink,
  type BuilderHeaderConfig,
  type BuilderMediaAsset,
  type BuilderNode,
  type BuilderPagePayload,
  type BuilderSticker,
  type BuilderThemeConfig,
  type CategoryTileItem,
  type HeroCustomSlide,
  type IconListItem,
  type LookbookGalleryItem,
  type SmartProductQuery,
  type TabMetaItem,
} from '../../lib/storeBuilderTypes';
import {
  applyTemplateThemeTokens,
  detectPageThemeCategory,
  getPageThemesForGroup,
  PAGE_THEME_GROUPS,
  type PageThemeCategory,
  type PageThemeVariant,
} from '../../lib/storeStarterTemplates';
import type { CuratedGoogleFont, FontPairing, StarterColorPreset } from '../../lib/storeThemeCatalog';

export type InspectorTab = 'block' | 'style' | 'theme' | 'footer';

interface PropertyInspectorProps {
  mode?: 'all' | 'element' | 'theme';
  tab: InspectorTab;
  onTabChange: (tab: InspectorTab) => void;
  activeBreakpoint: BuilderBreakpoint;
  selectedNode: BuilderNode | null;
  selectedPartKey: string | null;
  onSelectPartKey: (partKey: string | null) => void;
  selectedSticker: BuilderSticker | null;
  allRootSections: BuilderNode[];
  nodes: BuilderNode[];
  isHomePage?: boolean;
  activePageSlug?: string;
  subcategories?: string[];
  storePages?: BuilderPagePayload[];
  theme: BuilderThemeConfig;
  bannerStyles: Record<string, string>;
  layoutStyles: Record<string, string>;
  colorPresets: StarterColorPreset[];
  googleFonts: CuratedGoogleFont[];
  fontPairings: FontPairing[];
  socialProfiles: BuilderFooterLink[];
  copiedStyle: BlockStyleLayer | null;
  onCopyStyle: (style: BlockStyleLayer) => void;
  onUpdateNode: (nodeId: string, updater: (node: BuilderNode) => BuilderNode) => void;
  onDuplicateNode: (nodeId: string) => void;
  onRemoveNode: (nodeId: string) => void;
  onOpenAddInside: (nodeId: string) => void;
  onUpdateSticker: (stickerId: string, patch: Partial<BuilderSticker>) => void;
  onRemoveSticker: (stickerId: string) => void;
  onUpdateTheme: (patch: Partial<BuilderThemeConfig>) => void;
  onApplyPageTheme?: (variant: PageThemeVariant) => void;
  onPickMedia: (title: string, folder: string, onPicked: (asset: BuilderMediaAsset) => void) => void;
  onUploadBrandFile: (key: 'logo' | 'cover_image' | 'landing_card_image', file: File) => void;
}

const BUILTIN_PARTS: Record<string, [string, string][]> = {
  hero: [
    ['eyebrow', 'Banner badge'],
    ['logo', 'Shop logo'],
    ['heading', 'Shop title'],
    ['tagline', 'Tagline'],
    ['bio', 'Bio text'],
    ['primary-button', 'Primary button'],
    ['secondary-button', 'Contact button'],
  ],
  announcement: [['text', 'Announcement bar']],
  shop_details: [['card', 'Facts bar']],
  catalog: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Catalog heading'],
    ['description', 'Description'],
    ['product-card', 'Product cards'],
    ['product-image', 'Product image'],
    ['product-name', 'Product title'],
    ['product-price', 'Product price'],
    ['product-button', 'Add to cart button'],
  ],
  contact: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
    ['description', 'Description'],
  ],
  campus_details: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
  ],
  hours: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
  ],
  policies: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
  ],
  call_to_action: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
    ['description', 'Description'],
    ['button', 'CTA button'],
  ],
  hero_carousel: [
    ['eyebrow', 'Kicker badge'],
    ['heading', 'Slide heading'],
    ['price', 'Slide price'],
    ['button', 'Slide button'],
  ],
  product_showcase: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
    ['product-card', 'Product cards'],
  ],
  product_spotlight: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Product title'],
    ['button', 'CTA button'],
  ],
  menu_board: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
    ['menu-card', 'Menu rows'],
  ],
  flash_countdown: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
    ['timer', 'Timer tiles'],
    ['button', 'CTA button'],
  ],
  coupon_bar: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
    ['coupon-pill', 'Coupon tickets'],
  ],
  reviews_showcase: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
    ['review-card', 'Review cards'],
  ],
  lookbook_gallery: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
  ],
  before_after: [
    ['eyebrow', 'Kicker'],
    ['heading', 'Heading'],
  ],
  trust_bar: [['badge-card', 'Trust badges']],
};

const GRADIENT_PRESETS: [string, string][] = [
  ['None', ''],
  ['Campus Emerald', 'linear-gradient(135deg, #064E3B 0%, #059669 100%)'],
  ['Midnight Slate', 'linear-gradient(135deg, #0F172A 0%, #1E293B 100%)'],
  ['Emerald & Gold', 'linear-gradient(135deg, #064E3B 0%, #78350F 100%)'],
  ['Royal Indigo', 'linear-gradient(135deg, #312E81 0%, #4F46E5 100%)'],
  ['Warm Terracotta', 'linear-gradient(135deg, #7C2D12 0%, #EA580C 100%)'],
  ['Berry Studio', 'linear-gradient(135deg, #701A75 0%, #DB2777 100%)'],
  ['Soft Sage Mist', 'linear-gradient(135deg, #ECFDF5 0%, #F8FAFC 100%)'],
  ['Warm Cream Glow', 'linear-gradient(135deg, #FFFBEB 0%, #FFF7ED 100%)'],
];

const STICKER_EMOJIS = ['✨', '🎓', '🛍️', '⭐', '💚', '🍔', '📦', '☕', '📚', '🎉', '🧸', '🛒'];

const clamp = (v: number, min: number, max: number) => Math.min(max, Math.max(min, v));
const safeUrl = (v: string) =>
  !v || v.startsWith('https://') || v.startsWith('#') || (v.startsWith('/') && !v.startsWith('//'));

function InspectorSection({
  title,
  badge,
  defaultOpen = false,
  children,
}: {
  title: string;
  badge?: string | number | null;
  defaultOpen?: boolean;
  children: React.ReactNode;
}) {
  return (
    <details className="builder-inspector-accordion" open={defaultOpen}>
      <summary className="builder-inspector-accordion-summary">
        <span>{title}</span>
        <span className="builder-inspector-accordion-meta">
          {badge !== undefined && badge !== null && badge !== '' && badge !== 0 && (
            <em className="builder-inspector-accordion-badge">{badge}</em>
          )}
          <i className="builder-inspector-accordion-chevron" aria-hidden="true">▾</i>
        </span>
      </summary>
      <div className="builder-inspector-accordion-body">{children}</div>
    </details>
  );
}

export default function PropertyInspector({
  mode = 'all',
  tab,
  onTabChange,
  activeBreakpoint,
  selectedNode,
  selectedPartKey,
  onSelectPartKey,
  selectedSticker,
  allRootSections,
  nodes,
  isHomePage = true,
  activePageSlug = 'home',
  subcategories = [],
  storePages = [],
  theme,
  bannerStyles,
  layoutStyles,
  colorPresets,
  googleFonts,
  fontPairings,
  socialProfiles,
  copiedStyle,
  onCopyStyle,
  onUpdateNode,
  onDuplicateNode,
  onRemoveNode,
  onOpenAddInside,
  onUpdateSticker,
  onRemoveSticker,
  onUpdateTheme,
  onApplyPageTheme,
  onPickMedia,
  onUploadBrandFile,
}: PropertyInspectorProps) {
  const [chromeSubTab, setChromeSubTab] = useState<'header' | 'footer'>('header');
  const [pageThemeGroup, setPageThemeGroup] = useState<PageThemeCategory>(() =>
    detectPageThemeCategory(activePageSlug, isHomePage),
  );

  useEffect(() => {
    setPageThemeGroup(detectPageThemeCategory(activePageSlug, isHomePage));
  }, [activePageSlug, isHomePage]);

  const styleLayerKey = activeBreakpoint === 'desktop' ? 'base' : activeBreakpoint;

  const getActiveStyleLayer = (): BlockStyleLayer => {
    if (!selectedNode) return {};
    if (selectedPartKey) {
      return selectedNode.partStyles?.[selectedPartKey]?.[styleLayerKey] ?? {};
    }
    return selectedNode.style?.[styleLayerKey] ?? {};
  };

  const getBaseStyleLayer = (): BlockStyleLayer => {
    if (!selectedNode) return {};
    if (selectedPartKey) {
      return selectedNode.partStyles?.[selectedPartKey]?.base ?? {};
    }
    return selectedNode.style?.base ?? {};
  };

  const activeLayer = getActiveStyleLayer();
  const baseLayer = getBaseStyleLayer();
  const effectiveVal = <K extends keyof BlockStyleLayer>(key: K): BlockStyleLayer[K] =>
    activeLayer[key] !== undefined ? activeLayer[key] : baseLayer[key];

  const updateStyleField = <K extends keyof BlockStyleLayer>(key: K, value: BlockStyleLayer[K] | null) => {
    if (!selectedNode) return;
    onUpdateNode(selectedNode.id, (node) => {
      if (selectedPartKey) {
        const prevPart = node.partStyles?.[selectedPartKey] ?? { base: {} };
        const prevLayer = { ...(prevPart[styleLayerKey] ?? {}) };
        if (value === null || value === '' || value === undefined) delete prevLayer[key];
        else prevLayer[key] = value;
        return {
          ...node,
          partStyles: {
            ...(node.partStyles ?? {}),
            [selectedPartKey]: { ...prevPart, [styleLayerKey]: prevLayer },
          },
        };
      }
      const prevLayer = { ...(node.style?.[styleLayerKey] ?? {}) };
      if (value === null || value === '' || value === undefined) delete prevLayer[key];
      else prevLayer[key] = value;
      return {
        ...node,
        style: { ...node.style, [styleLayerKey]: prevLayer },
      };
    });
  };

  const resetCurrentBreakpointOverrides = () => {
    if (!selectedNode || activeBreakpoint === 'desktop') return;
    onUpdateNode(selectedNode.id, (node) => {
      if (selectedPartKey && node.partStyles?.[selectedPartKey]) {
        const nextPart = { ...node.partStyles[selectedPartKey] };
        delete nextPart[activeBreakpoint];
        return { ...node, partStyles: { ...node.partStyles, [selectedPartKey]: nextPart } };
      }
      const nextStyle = { ...node.style };
      delete nextStyle[activeBreakpoint];
      return { ...node, style: nextStyle };
    });
  };

  const pasteStyleLayer = () => {
    if (!selectedNode || !copiedStyle) return;
    onUpdateNode(selectedNode.id, (node) => {
      if (selectedPartKey) {
        const prevPart = node.partStyles?.[selectedPartKey] ?? { base: {} };
        return {
          ...node,
          partStyles: {
            ...(node.partStyles ?? {}),
            [selectedPartKey]: { ...prevPart, [styleLayerKey]: { ...copiedStyle } },
          },
        };
      }
      return {
        ...node,
        style: { ...node.style, [styleLayerKey]: { ...copiedStyle } },
      };
    });
  };

  const updateProp = (key: string, value: unknown) => {
    if (!selectedNode) return;
    onUpdateNode(selectedNode.id, (node) => ({
      ...node,
      props: { ...node.props, [key]: value },
    }));
  };

  const overrideCount = Object.keys(activeLayer).length;
  const availableParts = selectedNode ? BUILTIN_PARTS[selectedNode.type] ?? null : null;

  const showElementTabs = mode === 'all' || mode === 'element';
  const showThemeTabs = mode === 'all' || mode === 'theme';
  const effectiveTab: InspectorTab =
    mode === 'element'
      ? (tab === 'style' ? 'style' : 'block')
      : mode === 'theme'
        ? (tab === 'footer' ? 'footer' : 'theme')
        : tab;

  return (
    <div className="builder-inspector-root">
      <div
        className={`shop-editor-inspector-tabs builder-v2-inspector-tabs${mode !== 'all' ? ' is-two-col' : ''}`}
        role="tablist"
      >
        {showElementTabs && (
          <>
            <button type="button" className={effectiveTab === 'block' ? 'is-active' : ''} onClick={() => onTabChange('block')}>
              Content
            </button>
            <button type="button" className={effectiveTab === 'style' ? 'is-active' : ''} onClick={() => onTabChange('style')}>
              Style
            </button>
          </>
        )}
        {showThemeTabs && (
          <>
            <button type="button" className={effectiveTab === 'theme' ? 'is-active' : ''} onClick={() => onTabChange('theme')}>
              Themes &amp; Palettes
            </button>
            <button type="button" className={effectiveTab === 'footer' ? 'is-active' : ''} onClick={() => onTabChange('footer')}>
              Header &amp; Footer
            </button>
          </>
        )}
      </div>

      {effectiveTab === 'block' && (
        <div className="shop-editor-property-fields">
          {selectedSticker ? (
            <>
              <div className="shop-editor-sticker-preview">
                {selectedSticker.imageUrl ? (
                  <img src={selectedSticker.imageUrl} alt="Sticker preview" />
                ) : (
                  selectedSticker.emoji
                )}
              </div>
              {selectedSticker.emoji && (
                <label className="shop-editor-field">
                  Emoji sticker
                  <select
                    value={selectedSticker.emoji}
                    onChange={(e) => onUpdateSticker(selectedSticker.id, { emoji: e.target.value, imagePath: null, imageUrl: null })}
                  >
                    {STICKER_EMOJIS.map((em) => (
                      <option key={em} value={em}>{em}</option>
                    ))}
                  </select>
                </label>
              )}
              <button
                type="button"
                className="shop-editor-advanced-toggle"
                onClick={() =>
                  onPickMedia('Choose sticker image', 'stickers', (asset) =>
                    onUpdateSticker(selectedSticker.id, { emoji: null, imagePath: asset.path, imageUrl: asset.url }),
                  )
                }
              >
                Choose image from Media Library
              </button>
              <label className="shop-editor-field">
                Attach to section (keeps sticker anchored)
                <select
                  value={selectedSticker.sectionId || ''}
                  onChange={(e) => onUpdateSticker(selectedSticker.id, { sectionId: e.target.value || null })}
                >
                  <option value="">Entire page</option>
                  {allRootSections.map((sec) => (
                    <option key={sec.id} value={sec.id}>
                      {displayNameForNode(sec)}
                    </option>
                  ))}
                </select>
              </label>
              <label className="shop-editor-toggle">
                <span>
                  <b>Hide sticker on mobile</b>
                  <small>Prevents overlapping text on phones</small>
                </span>
                <input
                  type="checkbox"
                  checked={Boolean(selectedSticker.hideOnMobile)}
                  onChange={(e) => onUpdateSticker(selectedSticker.id, { hideOnMobile: e.target.checked })}
                />
              </label>
              <label className="shop-editor-field">
                <span className="shop-editor-label-row">
                  Size <span className="shop-editor-label-value">{selectedSticker.size}px</span>
                </span>
                <input
                  type="range"
                  min={24}
                  max={280}
                  value={selectedSticker.size}
                  onChange={(e) => onUpdateSticker(selectedSticker.id, { size: Number(e.target.value) })}
                />
              </label>
              <label className="shop-editor-field">
                <span className="shop-editor-label-row">
                  Rotation <span className="shop-editor-label-value">{selectedSticker.rotation}°</span>
                </span>
                <input
                  type="range"
                  min={-180}
                  max={180}
                  value={selectedSticker.rotation}
                  onChange={(e) => onUpdateSticker(selectedSticker.id, { rotation: Number(e.target.value) })}
                />
              </label>
              <div className="shop-editor-field-pair">
                <label className="shop-editor-field">
                  Horizontal (%)
                  <input
                    type="number"
                    min={0}
                    max={100}
                    value={Math.round(selectedSticker.x)}
                    onChange={(e) => onUpdateSticker(selectedSticker.id, { x: clamp(Number(e.target.value) || 0, 0, 100) })}
                  />
                </label>
                <label className="shop-editor-field">
                  Vertical (%)
                  <input
                    type="number"
                    min={0}
                    max={100}
                    value={Math.round(selectedSticker.y)}
                    onChange={(e) => onUpdateSticker(selectedSticker.id, { y: clamp(Number(e.target.value) || 0, 0, 100) })}
                  />
                </label>
              </div>
              <button type="button" className="shop-editor-danger-button" onClick={() => onRemoveSticker(selectedSticker.id)}>
                Remove sticker
              </button>
            </>
          ) : !selectedNode ? (
            <p className="shop-editor-field-note">Select any section or block in the Layer Tree or directly on the canvas to inspect and customize it.</p>
          ) : (
            <>
              <div className="builder-selected-badge-bar">
                <div>
                  <small>{BLOCK_TYPE_LABELS[selectedNode.type]}</small>
                  <strong>{displayNameForNode(selectedNode)}</strong>
                </div>
                <div className="builder-selected-quick-btns">
                  {isContainerBlock(selectedNode.type) && (
                    <button type="button" onClick={() => onOpenAddInside(selectedNode.id)} title="Add child block">
                      ＋ Child
                    </button>
                  )}
                  {!isBuiltinSectionBlock(selectedNode.type) && (
                    <button type="button" onClick={() => onDuplicateNode(selectedNode.id)} title="Duplicate (Ctrl+D)">
                      Duplicate
                    </button>
                  )}
                </div>
              </div>

              {availableParts && (
                <InspectorSection
                  title="Inner element targets"
                  badge={selectedPartKey ? '1 active' : null}
                  defaultOpen={Boolean(selectedPartKey)}
                >
                  <div className="builder-part-chips">
                    <button
                      type="button"
                      className={!selectedPartKey ? 'is-active' : ''}
                      onClick={() => onSelectPartKey(null)}
                    >
                      Whole section
                    </button>
                    {availableParts.map(([partKey, partLabel]) => {
                      const partLayers = selectedNode.partStyles?.[partKey];
                      const isPartHidden = Boolean(
                        partLayers?.[styleLayerKey]?.hidden
                        ?? (styleLayerKey !== 'base' ? partLayers?.base?.hidden : false),
                      );
                      return (
                        <button
                          key={partKey}
                          type="button"
                          className={selectedPartKey === partKey ? 'is-active' : ''}
                          onClick={() => {
                            onSelectPartKey(partKey);
                            onTabChange('style');
                          }}
                        >
                          {partLabel}{isPartHidden ? ' (Hidden)' : ''}
                        </button>
                      );
                    })}
                  </div>
                </InspectorSection>
              )}

              {/* Built-in sections, Commerce bands & Custom Section framing */}
              {(isBuiltinSectionBlock(selectedNode.type) || isCommerceSectionBlock(selectedNode.type) || selectedNode.type === 'section') && (
                <InspectorSection title="Layout & spacing" defaultOpen={false}>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Framing
                      <select
                        value={selectedNode.props.layout || 'default'}
                        onChange={(e) => updateProp('layout', e.target.value)}
                      >
                        <option value="default">Standard width</option>
                        <option value="wide">Wide</option>
                        <option value="full">Full bleed</option>
                        <option value="card">Framed card</option>
                      </select>
                    </label>
                    <label className="shop-editor-field">
                      Vertical spacing
                      <select
                        value={selectedNode.props.spacing || 'normal'}
                        onChange={(e) => updateProp('spacing', e.target.value)}
                      >
                        <option value="compact">Compact</option>
                        <option value="normal">Standard</option>
                        <option value="spacious">Spacious</option>
                      </select>
                    </label>
                  </div>
                  <label className="shop-editor-field">
                    Alignment
                    <select
                      value={selectedNode.props.alignment || 'left'}
                      onChange={(e) => updateProp('alignment', e.target.value)}
                    >
                      <option value="left">Left</option>
                      <option value="center">Center</option>
                      <option value="right">Right</option>
                    </select>
                  </label>
                </InspectorSection>
              )}

              {/* Built-in section text fields */}
              {selectedNode.type === 'hero' && (
                <div className="shop-editor-property-group">
                  <b>Hero content</b>
                  <label className="shop-editor-field">Banner badge<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading override<input value={selectedNode.props.heading ?? ''} placeholder="Defaults to shop name" onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">Primary button<input value={selectedNode.props.primaryButtonLabel ?? ''} placeholder="Browse products" onChange={(e) => updateProp('primaryButtonLabel', e.target.value)} /></label>
                  <label className="shop-editor-field">Secondary button<input value={selectedNode.props.secondaryButtonLabel ?? ''} placeholder="Contact seller" onChange={(e) => updateProp('secondaryButtonLabel', e.target.value)} /></label>
                </div>
              )}

              {selectedNode.type === 'announcement' && (
                <label className="shop-editor-field">
                  Announcement message
                  <textarea rows={3} value={selectedNode.props.text ?? ''} onChange={(e) => updateProp('text', e.target.value)} />
                </label>
              )}

              {selectedNode.type === 'shop_details' && (
                <label className="shop-editor-field">
                  Optional heading
                  <input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} />
                </label>
              )}

              {(['catalog', 'contact'] as string[]).includes(selectedNode.type) && (
                <div className="shop-editor-property-group">
                  <b>Section copy</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">Description<textarea rows={3} value={selectedNode.props.description ?? ''} onChange={(e) => updateProp('description', e.target.value)} /></label>
                </div>
              )}

              {(['campus_details', 'hours', 'policies'] as string[]).includes(selectedNode.type) && (
                <div className="shop-editor-property-group">
                  <b>Section copy</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                </div>
              )}

              {selectedNode.type === 'call_to_action' && (
                <div className="shop-editor-property-group">
                  <b>Call to action copy</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">Description<textarea rows={3} value={selectedNode.props.description ?? ''} onChange={(e) => updateProp('description', e.target.value)} /></label>
                  <label className="shop-editor-field">Button label<input value={selectedNode.props.buttonLabel ?? ''} onChange={(e) => updateProp('buttonLabel', e.target.value)} /></label>
                  <label className="shop-editor-field">
                    Button URL
                    <input value={selectedNode.props.buttonUrl ?? ''} placeholder="/explore or https://..." onChange={(e) => updateProp('buttonUrl', e.target.value)} />
                    {!safeUrl(selectedNode.props.buttonUrl ?? '') && <small className="shop-editor-error-hint">Use https://, /, or #anchor.</small>}
                  </label>
                </div>
              )}

              {/* Columns / Grid container */}
              {selectedNode.type === 'columns' && (
                <div className="shop-editor-property-group">
                  <b>Multi-column grid configuration</b>
                  <label className="shop-editor-field">
                    Column layout preset
                    <select
                      value={selectedNode.props.preset || '2-equal'}
                      onChange={(e) => {
                        const preset = e.target.value;
                        const minCols = preset === '4-equal' ? 4 : preset === '3-equal' || preset === 'bento-3' ? 3 : preset === '1-col' ? 1 : 2;
                        onUpdateNode(selectedNode.id, (node) => {
                          const existing = [...(node.children ?? [])];
                          while (existing.length < minCols) {
                            existing.push({
                              id: generateBlockId('col'),
                              type: 'column',
                              label: `Column ${existing.length + 1}`,
                              visibility: { desktop: true, tablet: true, mobile: true },
                              props: {},
                              style: { base: { paddingTop: 12, paddingBottom: 12 } },
                              children: [],
                            });
                          }
                          return { ...node, props: { ...node.props, preset }, children: existing };
                        });
                      }}
                    >
                      <option value="2-equal">2 Equal Columns (50 / 50)</option>
                      <option value="60-40">Asymmetric 60 / 40 Split</option>
                      <option value="40-60">Asymmetric 40 / 60 Split</option>
                      <option value="70-30">Editorial 70 / 30 Split</option>
                      <option value="30-70">Sidebar 30 / 70 Split</option>
                      <option value="3-equal">3 Equal Columns</option>
                      <option value="4-equal">4 Equal Columns</option>
                      <option value="bento-3">Bento Grid (1 Featured + 2 Stacked)</option>
                    </select>
                  </label>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Tablet (&lt;=1024px)
                      <select value={selectedNode.props.tabletLayout || '2-col'} onChange={(e) => updateProp('tabletLayout', e.target.value)}>
                        <option value="keep">Keep desktop columns</option>
                        <option value="2-col">Wrap to 2 columns</option>
                        <option value="stack">Stack single column</option>
                      </select>
                    </label>
                    <label className="shop-editor-field">
                      Mobile (&lt;=640px)
                      <select value={selectedNode.props.mobileLayout || 'stack'} onChange={(e) => updateProp('mobileLayout', e.target.value)}>
                        <option value="stack">Stack vertically</option>
                        <option value="reverse">Stack reversed</option>
                        <option value="2-col">2 compact columns</option>
                      </select>
                    </label>
                  </div>
                  <button
                    type="button"
                    className="shop-editor-advanced-toggle"
                    onClick={() =>
                      onUpdateNode(selectedNode.id, (node) => ({
                        ...node,
                        children: [
                          ...(node.children ?? []),
                          {
                            id: generateBlockId('col'),
                            type: 'column',
                            label: `Column ${(node.children?.length ?? 0) + 1}`,
                            visibility: { desktop: true, tablet: true, mobile: true },
                            props: {},
                            style: { base: { paddingTop: 12, paddingBottom: 12 } },
                            children: [],
                          },
                        ],
                      }))
                    }
                  >
                    ＋ Add another column slot
                  </button>
                </div>
              )}

              {/* Stack */}
              {selectedNode.type === 'stack' && (
                <div className="shop-editor-property-group">
                  <b>Flex stack flow</b>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Direction
                      <select value={selectedNode.props.direction || 'vertical'} onChange={(e) => updateProp('direction', e.target.value)}>
                        <option value="vertical">Vertical column</option>
                        <option value="horizontal">Horizontal row</option>
                      </select>
                    </label>
                    <label className="shop-editor-field">
                      Wrap items
                      <select value={selectedNode.props.wrap ? 'yes' : 'no'} onChange={(e) => updateProp('wrap', e.target.value === 'yes')}>
                        <option value="no">No wrap</option>
                        <option value="yes">Wrap onto lines</option>
                      </select>
                    </label>
                  </div>
                </div>
              )}

              {/* Tabs */}
              {selectedNode.type === 'tabs' && (
                <div className="shop-editor-property-group">
                  <b>Tabs manager</b>
                  {((selectedNode.props.tabs as TabMetaItem[] | undefined) ?? []).map((tItem, idx) => (
                    <div className="shop-editor-field-pair" key={tItem.id}>
                      <input
                        value={tItem.label}
                        onChange={(e) => {
                          const nextLabel = e.target.value;
                          onUpdateNode(selectedNode.id, (node) => {
                            const nextTabs = ((node.props.tabs as TabMetaItem[]) ?? []).map((t, i) =>
                              i === idx ? { ...t, label: nextLabel } : t,
                            );
                            const nextChildren = (node.children ?? []).map((ch, i) =>
                              i === idx ? { ...ch, label: nextLabel, props: { ...ch.props, title: nextLabel } } : ch,
                            );
                            return { ...node, props: { ...node.props, tabs: nextTabs }, children: nextChildren };
                          });
                        }}
                      />
                      <button
                        type="button"
                        className="shop-editor-danger-button"
                        disabled={((selectedNode.props.tabs as TabMetaItem[]) ?? []).length <= 1}
                        onClick={() =>
                          onUpdateNode(selectedNode.id, (node) => ({
                            ...node,
                            props: {
                              ...node.props,
                              tabs: ((node.props.tabs as TabMetaItem[]) ?? []).filter((_, i) => i !== idx),
                            },
                            children: (node.children ?? []).filter((_, i) => i !== idx),
                          }))
                        }
                      >
                        Remove
                      </button>
                    </div>
                  ))}
                  <button
                    type="button"
                    className="shop-editor-advanced-toggle"
                    onClick={() => {
                      const newTabId = generateBlockId('tab');
                      onUpdateNode(selectedNode.id, (node) => ({
                        ...node,
                        props: {
                          ...node.props,
                          tabs: [...((node.props.tabs as TabMetaItem[]) ?? []), { id: newTabId, label: 'New Tab' }],
                        },
                        children: [
                          ...(node.children ?? []),
                          {
                            id: newTabId,
                            type: 'tab_panel',
                            label: 'New Tab',
                            visibility: { desktop: true, tablet: true, mobile: true },
                            props: { title: 'New Tab' },
                            style: { base: { paddingTop: 18, paddingBottom: 18 } },
                            children: [createBlockByType('text')],
                          },
                        ],
                      }));
                    }}
                  >
                    ＋ Add tab
                  </button>
                </div>
              )}

              {/* Accordion */}
              {selectedNode.type === 'accordion' && (
                <button
                  type="button"
                  className="shop-editor-advanced-toggle"
                  onClick={() =>
                    onUpdateNode(selectedNode.id, (node) => ({
                      ...node,
                      children: [
                        ...(node.children ?? []),
                        {
                          id: generateBlockId('aci'),
                          type: 'accordion_item',
                          label: 'New FAQ Item',
                          visibility: { desktop: true, tablet: true, mobile: true },
                          props: { title: 'New question?', defaultOpen: false },
                          style: { base: {} },
                          children: [createBlockByType('text')],
                        },
                      ],
                    }))
                  }
                >
                  ＋ Add FAQ accordion item
                </button>
              )}

              {selectedNode.type === 'accordion_item' && (
                <div className="shop-editor-property-group">
                  <b>Accordion item</b>
                  <label className="shop-editor-field">
                    Question / Title
                    <input value={selectedNode.props.title ?? ''} onChange={(e) => updateProp('title', e.target.value)} />
                  </label>
                  <label className="shop-editor-toggle">
                    <span><b>Expanded by default</b></span>
                    <input type="checkbox" checked={Boolean(selectedNode.props.defaultOpen)} onChange={(e) => updateProp('defaultOpen', e.target.checked)} />
                  </label>
                </div>
              )}

              {/* Atomic blocks */}
              {selectedNode.type === 'badge' && (
                <label className="shop-editor-field">
                  Badge text
                  <input maxLength={100} value={selectedNode.props.text ?? ''} onChange={(e) => updateProp('text', e.target.value)} />
                </label>
              )}

              {selectedNode.type === 'heading' && (
                <div className="shop-editor-property-group">
                  <b>Heading</b>
                  <label className="shop-editor-field">
                    Heading text (or double-click on canvas)
                    <input maxLength={180} value={selectedNode.props.text ?? ''} onChange={(e) => updateProp('text', e.target.value)} />
                  </label>
                  <label className="shop-editor-field">
                    Heading level
                    <select value={selectedNode.props.level || 'h2'} onChange={(e) => updateProp('level', e.target.value)}>
                      <option value="h1">H1 - Display Hero</option>
                      <option value="h2">H2 - Section Title</option>
                      <option value="h3">H3 - Card / Column Title</option>
                      <option value="h4">H4 - Subtitle</option>
                    </select>
                  </label>
                </div>
              )}

              {selectedNode.type === 'text' && (
                <label className="shop-editor-field">
                  Formatted copy (**bold**, *italic*, - bullets)
                  <textarea rows={5} value={selectedNode.props.text ?? ''} onChange={(e) => updateProp('text', e.target.value)} />
                </label>
              )}

              {selectedNode.type === 'button' && (
                <div className="shop-editor-property-group">
                  <b>Button settings</b>
                  <label className="shop-editor-field">
                    Button label
                    <input maxLength={60} value={selectedNode.props.label ?? ''} onChange={(e) => updateProp('label', e.target.value)} />
                  </label>
                  <label className="shop-editor-field">
                    Destination link
                    <input value={selectedNode.props.href ?? ''} placeholder="#shopfront-products, /explore, or https://..." onChange={(e) => updateProp('href', e.target.value)} />
                    {!safeUrl(selectedNode.props.href ?? '') && <small className="shop-editor-error-hint">Use https://, /, or #anchor.</small>}
                  </label>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Button style
                      <select value={selectedNode.props.variant || 'primary'} onChange={(e) => updateProp('variant', e.target.value)}>
                        <option value="primary">Primary filled</option>
                        <option value="secondary">Dark contrast</option>
                        <option value="outline">Border outline</option>
                        <option value="soft">Soft tinted</option>
                        <option value="ghost">Minimal text</option>
                      </select>
                    </label>
                    <label className="shop-editor-field">
                      Width
                      <select value={selectedNode.props.fullWidth ? 'full' : 'auto'} onChange={(e) => updateProp('fullWidth', e.target.value === 'full')}>
                        <option value="auto">Fit label</option>
                        <option value="full">Full width</option>
                      </select>
                    </label>
                  </div>
                </div>
              )}

              {selectedNode.type === 'image' && (
                <div className="shop-editor-property-group">
                  <b>Image &amp; Media Library</b>
                  {selectedNode.props.imageUrl && (
                    <div className="builder-inspector-img-preview">
                      <img
                        src={selectedNode.props.imageUrl}
                        alt={selectedNode.props.altText || ''}
                        style={{ objectPosition: `${selectedNode.props.focalX ?? 50}% ${selectedNode.props.focalY ?? 50}%` }}
                      />
                    </div>
                  )}
                  <div className="shop-editor-field-pair">
                    <button
                      type="button"
                      className="shop-editor-advanced-toggle"
                      onClick={() =>
                        onPickMedia('Select image for block', 'gallery', (asset) =>
                          onUpdateNode(selectedNode.id, (n) => ({
                            ...n,
                            props: {
                              ...n.props,
                              imagePath: asset.path,
                              imageUrl: asset.url,
                              focalX: asset.focalX,
                              focalY: asset.focalY,
                              altText: n.props.altText || asset.altText || '',
                            },
                          })),
                        )
                      }
                    >
                      {selectedNode.props.imageUrl ? 'Replace image' : '＋ Choose image'}
                    </button>
                    {selectedNode.props.imageUrl && (
                      <button
                        type="button"
                        className="shop-editor-danger-button"
                        onClick={() =>
                          onUpdateNode(selectedNode.id, (n) => ({
                            ...n,
                            props: { ...n.props, imagePath: null, imageUrl: null },
                          }))
                        }
                      >
                        Clear
                      </button>
                    )}
                  </div>
                  <label className="shop-editor-field">
                    Aspect ratio
                    <select value={selectedNode.props.aspectRatio || 'auto'} onChange={(e) => updateProp('aspectRatio', e.target.value)}>
                      <option value="auto">Natural ratio</option>
                      <option value="1:1">1:1 Square</option>
                      <option value="4:5">4:5 Portrait</option>
                      <option value="4:3">4:3 Classic</option>
                      <option value="16:9">16:9 Widescreen</option>
                      <option value="21:9">21:9 Cinema Banner</option>
                    </select>
                  </label>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Focal X (%)
                      <input type="number" min={0} max={100} value={selectedNode.props.focalX ?? 50} onChange={(e) => updateProp('focalX', clamp(Number(e.target.value) || 0, 0, 100))} />
                    </label>
                    <label className="shop-editor-field">
                      Focal Y (%)
                      <input type="number" min={0} max={100} value={selectedNode.props.focalY ?? 50} onChange={(e) => updateProp('focalY', clamp(Number(e.target.value) || 0, 0, 100))} />
                    </label>
                  </div>
                  <label className="shop-editor-field">
                    Alt text
                    <input maxLength={180} value={selectedNode.props.altText ?? ''} onChange={(e) => updateProp('altText', e.target.value)} />
                  </label>
                  <label className="shop-editor-field">
                    Optional caption
                    <input maxLength={200} value={selectedNode.props.caption ?? ''} onChange={(e) => updateProp('caption', e.target.value)} />
                  </label>
                </div>
              )}

              {selectedNode.type === 'callout' && (
                <div className="shop-editor-property-group">
                  <b>Callout banner</b>
                  <label className="shop-editor-field">Eyebrow<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">Message<textarea rows={3} value={selectedNode.props.description ?? ''} onChange={(e) => updateProp('description', e.target.value)} /></label>
                  <label className="shop-editor-field">Button label<input value={selectedNode.props.buttonLabel ?? ''} onChange={(e) => updateProp('buttonLabel', e.target.value)} /></label>
                  <label className="shop-editor-field">Button link<input value={selectedNode.props.buttonUrl ?? ''} onChange={(e) => updateProp('buttonUrl', e.target.value)} /></label>
                </div>
              )}

              {selectedNode.type === 'icon_list' && (
                <div className="shop-editor-property-group">
                  <b>Feature list items</b>
                  {((selectedNode.props.items as IconListItem[] | undefined) ?? []).map((item, idx) => (
                    <div className="builder-icon-list-editor-card" key={item.id}>
                      <input
                        value={item.title}
                        placeholder="Feature title"
                        onChange={(e) => {
                          const next = ((selectedNode.props.items as IconListItem[]) ?? []).map((it, i) =>
                            i === idx ? { ...it, title: e.target.value } : it,
                          );
                          updateProp('items', next);
                        }}
                      />
                      <input
                        value={item.text}
                        placeholder="Supporting detail"
                        onChange={(e) => {
                          const next = ((selectedNode.props.items as IconListItem[]) ?? []).map((it, i) =>
                            i === idx ? { ...it, text: e.target.value } : it,
                          );
                          updateProp('items', next);
                        }}
                      />
                      <button
                        type="button"
                        className="shop-editor-danger-button"
                        onClick={() => {
                          const next = ((selectedNode.props.items as IconListItem[]) ?? []).filter((_, i) => i !== idx);
                          updateProp('items', next);
                        }}
                      >
                        Remove item
                      </button>
                    </div>
                  ))}
                  <button
                    type="button"
                    className="shop-editor-advanced-toggle"
                    onClick={() =>
                      updateProp('items', [
                        ...((selectedNode.props.items as IconListItem[]) ?? []),
                        { id: generateBlockId('itm'), icon: 'sparkles', title: 'New perk', text: 'Short helpful detail.' },
                      ])
                    }
                  >
                    ＋ Add list item
                  </button>
                </div>
              )}

              {selectedNode.type === 'divider' && (
                <label className="shop-editor-field">
                  Line style
                  <select value={selectedNode.props.lineStyle || 'solid'} onChange={(e) => updateProp('lineStyle', e.target.value)}>
                    <option value="solid">Solid line</option>
                    <option value="dashed">Dashed line</option>
                    <option value="dotted">Dotted line</option>
                    <option value="gradient">Fade gradient</option>
                  </select>
                </label>
              )}

              {selectedNode.type === 'spacer' && (
                <label className="shop-editor-field">
                  <span className="shop-editor-label-row">
                    Height <span className="shop-editor-label-value">{selectedNode.props.height ?? 44}px</span>
                  </span>
                  <input
                    type="range"
                    min={8}
                    max={240}
                    value={selectedNode.props.height ?? 44}
                    onChange={(e) => updateProp('height', Number(e.target.value))}
                  />
                </label>
              )}

              {/* Phase 3: Smart Query Commerce & Rich Media Blocks */}
              {selectedNode.type === 'hero_carousel' && (
                <div className="shop-editor-property-group">
                  <b>Smart Query Hero Carousel</b>
                  <label className="shop-editor-field">
                    Slide source
                    <select
                      value={selectedNode.props.mode || 'smart_products'}
                      onChange={(e) => updateProp('mode', e.target.value)}
                    >
                      <option value="smart_products">Smart Product Query (0-5 dynamic product slides)</option>
                      <option value="custom_slides">Custom Editorial Slides (manual banners)</option>
                    </select>
                  </label>

                  {(selectedNode.props.mode || 'smart_products') === 'smart_products' ? (
                    <>
                      <label className="shop-editor-field">
                        Smart product query
                        <select
                          value={selectedNode.props.smartQuery || 'promo_priority'}
                          onChange={(e) => updateProp('smartQuery', e.target.value as SmartProductQuery)}
                        >
                          {(Object.entries(SMART_QUERY_LABELS) as [SmartProductQuery, string][]).map(([qKey, qLbl]) => (
                            <option key={qKey} value={qKey}>{qLbl}</option>
                          ))}
                        </select>
                      </label>
                      {selectedNode.props.smartQuery === 'subcategory' && (
                        <label className="shop-editor-field">
                          Target subcategory
                          {subcategories.length > 0 ? (
                            <select
                              value={selectedNode.props.subcategory || ''}
                              onChange={(e) => updateProp('subcategory', e.target.value)}
                            >
                              <option value="">All subcategories</option>
                              {subcategories.map((sc) => (
                                <option key={sc} value={sc}>{sc}</option>
                              ))}
                            </select>
                          ) : (
                            <input
                              value={selectedNode.props.subcategory ?? ''}
                              placeholder="e.g. Hoodies, Snacks, Gadgets"
                              onChange={(e) => updateProp('subcategory', e.target.value)}
                            />
                          )}
                        </label>
                      )}
                      <div className="shop-editor-field-pair">
                        <label className="shop-editor-field">
                          Max slides (1-5)
                          <input
                            type="number"
                            min={1}
                            max={5}
                            value={selectedNode.props.maxSlides ?? 5}
                            onChange={(e) => updateProp('maxSlides', clamp(Number(e.target.value) || 5, 1, 5))}
                          />
                        </label>
                        <label className="shop-editor-field">
                          CTA button label
                          <input
                            value={selectedNode.props.buttonLabel ?? 'Shop Deal Now'}
                            onChange={(e) => updateProp('buttonLabel', e.target.value)}
                          />
                        </label>
                      </div>
                      <label className="shop-editor-field">
                        Default kicker badge (when not on discount)
                        <input
                          value={selectedNode.props.eyebrow ?? 'Featured Campus Deals'}
                          onChange={(e) => updateProp('eyebrow', e.target.value)}
                        />
                      </label>
                    </>
                  ) : (
                    <>
                      {((selectedNode.props.slides as HeroCustomSlide[] | undefined) ?? []).map((slide, sIdx) => (
                        <div className="builder-icon-list-editor-card" key={slide.id}>
                          <small>Slide {sIdx + 1}</small>
                          <input
                            placeholder="Eyebrow badge"
                            value={slide.eyebrow}
                            onChange={(e) => {
                              const next = ((selectedNode.props.slides as HeroCustomSlide[]) ?? []).map((s, i) =>
                                i === sIdx ? { ...s, eyebrow: e.target.value } : s,
                              );
                              updateProp('slides', next);
                            }}
                          />
                          <input
                            placeholder="Slide headline"
                            value={slide.heading}
                            onChange={(e) => {
                              const next = ((selectedNode.props.slides as HeroCustomSlide[]) ?? []).map((s, i) =>
                                i === sIdx ? { ...s, heading: e.target.value } : s,
                              );
                              updateProp('slides', next);
                            }}
                          />
                          <textarea
                            rows={2}
                            placeholder="Slide description"
                            value={slide.description}
                            onChange={(e) => {
                              const next = ((selectedNode.props.slides as HeroCustomSlide[]) ?? []).map((s, i) =>
                                i === sIdx ? { ...s, description: e.target.value } : s,
                              );
                              updateProp('slides', next);
                            }}
                          />
                          <div className="shop-editor-field-pair">
                            <input
                              placeholder="Button label"
                              value={slide.buttonLabel}
                              onChange={(e) => {
                                const next = ((selectedNode.props.slides as HeroCustomSlide[]) ?? []).map((s, i) =>
                                  i === sIdx ? { ...s, buttonLabel: e.target.value } : s,
                                );
                                updateProp('slides', next);
                              }}
                            />
                            <input
                              placeholder="#shopfront-products"
                              value={slide.buttonUrl}
                              onChange={(e) => {
                                const next = ((selectedNode.props.slides as HeroCustomSlide[]) ?? []).map((s, i) =>
                                  i === sIdx ? { ...s, buttonUrl: e.target.value } : s,
                                );
                                updateProp('slides', next);
                              }}
                            />
                          </div>
                          <div className="shop-editor-field-pair">
                            <button
                              type="button"
                              className="shop-editor-advanced-toggle"
                              onClick={() =>
                                onPickMedia('Pick slide image', 'banners', (asset) => {
                                  const next = ((selectedNode.props.slides as HeroCustomSlide[]) ?? []).map((s, i) =>
                                    i === sIdx ? { ...s, imagePath: asset.path, imageUrl: asset.url } : s,
                                  );
                                  updateProp('slides', next);
                                })
                              }
                            >
                              {slide.imageUrl ? 'Change photo' : '＋ Slide photo'}
                            </button>
                            <button
                              type="button"
                              className="shop-editor-danger-button"
                              onClick={() => {
                                const next = ((selectedNode.props.slides as HeroCustomSlide[]) ?? []).filter((_, i) => i !== sIdx);
                                updateProp('slides', next);
                              }}
                            >
                              Remove
                            </button>
                          </div>
                        </div>
                      ))}
                      <button
                        type="button"
                        className="shop-editor-advanced-toggle"
                        disabled={((selectedNode.props.slides as HeroCustomSlide[] | undefined) ?? []).length >= 6}
                        onClick={() =>
                          updateProp('slides', [
                            ...((selectedNode.props.slides as HeroCustomSlide[]) ?? []),
                            {
                              id: generateBlockId('sld'),
                              eyebrow: 'Campus Exclusive',
                              heading: 'Fresh Weekly Arrival',
                              description: 'Fast campus pickup and verified student checkout.',
                              buttonLabel: 'Browse Now',
                              buttonUrl: '#shopfront-products',
                              imagePath: null,
                              imageUrl: null,
                            },
                          ])
                        }
                      >
                        ＋ Add custom slide
                      </button>
                    </>
                  )}

                  <label className="shop-editor-toggle">
                    <span><b>Autoplay slides</b><small>Advances every 5.5 seconds (pauses on hover)</small></span>
                    <input
                      type="checkbox"
                      checked={selectedNode.props.autoplay !== false}
                      onChange={(e) => updateProp('autoplay', e.target.checked)}
                    />
                  </label>
                </div>
              )}

              {selectedNode.type === 'product_showcase' && (
                <div className="shop-editor-property-group">
                  <b>Smart Product Carousel / Grid</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">Description<textarea rows={2} value={selectedNode.props.description ?? ''} onChange={(e) => updateProp('description', e.target.value)} /></label>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Display style
                      <select
                        value={selectedNode.props.displayMode || 'carousel'}
                        onChange={(e) => updateProp('displayMode', e.target.value)}
                      >
                        <option value="carousel">Horizontal Carousel</option>
                        <option value="grid">Multi-Column Grid</option>
                      </select>
                    </label>
                    <label className="shop-editor-field">
                      Max items (2-12)
                      <input
                        type="number"
                        min={2}
                        max={12}
                        value={selectedNode.props.limit ?? 8}
                        onChange={(e) => updateProp('limit', clamp(Number(e.target.value) || 8, 2, 12))}
                      />
                    </label>
                  </div>
                  {selectedNode.props.displayMode === 'grid' && (
                    <label className="shop-editor-field">
                      Grid columns (Desktop)
                      <select
                        value={selectedNode.props.columns ?? 4}
                        onChange={(e) => updateProp('columns', Number(e.target.value))}
                      >
                        <option value={2}>2 Columns</option>
                        <option value={3}>3 Columns</option>
                        <option value={4}>4 Columns</option>
                      </select>
                    </label>
                  )}
                  <label className="shop-editor-field">
                    Smart product query
                    <select
                      value={selectedNode.props.smartQuery || 'promo_priority'}
                      onChange={(e) => updateProp('smartQuery', e.target.value as SmartProductQuery)}
                    >
                      {(Object.entries(SMART_QUERY_LABELS) as [SmartProductQuery, string][]).map(([qKey, qLbl]) => (
                        <option key={qKey} value={qKey}>{qLbl}</option>
                      ))}
                    </select>
                  </label>
                  {selectedNode.props.smartQuery === 'subcategory' && (
                    <label className="shop-editor-field">
                      Subcategory filter
                      {subcategories.length > 0 ? (
                        <select
                          value={selectedNode.props.subcategory || ''}
                          onChange={(e) => updateProp('subcategory', e.target.value)}
                        >
                          <option value="">All subcategories</option>
                          {subcategories.map((sc) => (
                            <option key={sc} value={sc}>{sc}</option>
                          ))}
                        </select>
                      ) : (
                        <input
                          value={selectedNode.props.subcategory ?? ''}
                          placeholder="e.g. Hoodies, Drinks, Accessories"
                          onChange={(e) => updateProp('subcategory', e.target.value)}
                        />
                      )}
                    </label>
                  )}
                </div>
              )}

              {selectedNode.type === 'product_spotlight' && (
                <div className="shop-editor-property-group">
                  <b>Single Product Spotlight</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">
                    Auto-select rule
                    <select
                      value={selectedNode.props.smartQuery || 'promo_priority'}
                      onChange={(e) => updateProp('smartQuery', e.target.value as SmartProductQuery)}
                    >
                      {(Object.entries(SMART_QUERY_LABELS) as [SmartProductQuery, string][]).map(([qKey, qLbl]) => (
                        <option key={qKey} value={qKey}>{qLbl}</option>
                      ))}
                    </select>
                  </label>
                  <label className="shop-editor-field">
                    Specific product ID override (optional)
                    <input
                      type="number"
                      min={1}
                      value={selectedNode.props.productId ?? ''}
                      placeholder="Leave blank to use Smart Query rule"
                      onChange={(e) => updateProp('productId', e.target.value === '' ? null : Number(e.target.value))}
                    />
                  </label>
                  <label className="shop-editor-field">Button label<input value={selectedNode.props.buttonLabel ?? 'Add to Cart'} onChange={(e) => updateProp('buttonLabel', e.target.value)} /></label>
                </div>
              )}

              {selectedNode.type === 'menu_board' && (
                <div className="shop-editor-property-group">
                  <b>Food &amp; Service Menu Board</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">Description<textarea rows={2} value={selectedNode.props.description ?? ''} onChange={(e) => updateProp('description', e.target.value)} /></label>
                  <label className="shop-editor-field">
                    Smart query sort / filter
                    <select
                      value={selectedNode.props.smartQuery || 'promo_priority'}
                      onChange={(e) => updateProp('smartQuery', e.target.value as SmartProductQuery)}
                    >
                      {(Object.entries(SMART_QUERY_LABELS) as [SmartProductQuery, string][]).map(([qKey, qLbl]) => (
                        <option key={qKey} value={qKey}>{qLbl}</option>
                      ))}
                    </select>
                  </label>
                  {selectedNode.props.smartQuery === 'subcategory' && (
                    <label className="shop-editor-field">
                      Menu category filter
                      {subcategories.length > 0 ? (
                        <select
                          value={selectedNode.props.subcategory || ''}
                          onChange={(e) => updateProp('subcategory', e.target.value)}
                        >
                          <option value="">All items</option>
                          {subcategories.map((sc) => (
                            <option key={sc} value={sc}>{sc}</option>
                          ))}
                        </select>
                      ) : (
                        <input value={selectedNode.props.subcategory ?? ''} onChange={(e) => updateProp('subcategory', e.target.value)} />
                      )}
                    </label>
                  )}
                  <label className="shop-editor-field">
                    Max menu rows (4-36)
                    <input
                      type="number"
                      min={4}
                      max={36}
                      value={selectedNode.props.limit ?? 16}
                      onChange={(e) => updateProp('limit', clamp(Number(e.target.value) || 16, 4, 36))}
                    />
                  </label>
                  <label className="shop-editor-toggle">
                    <span><b>Show quick + Add button</b></span>
                    <input
                      type="checkbox"
                      checked={selectedNode.props.showAddButton !== false}
                      onChange={(e) => updateProp('showAddButton', e.target.checked)}
                    />
                  </label>
                </div>
              )}

              {selectedNode.type === 'category_tiles' && (
                <div className="shop-editor-property-group">
                  <b>Category &amp; Collection Tiles</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">
                    Tiles source
                    <select
                      value={selectedNode.props.mode || 'auto'}
                      onChange={(e) => updateProp('mode', e.target.value)}
                    >
                      <option value="auto">Auto-generate from product subcategories</option>
                      <option value="custom">Custom collection tiles</option>
                    </select>
                  </label>
                  {selectedNode.props.mode === 'custom' && (
                    <>
                      {((selectedNode.props.tiles as CategoryTileItem[] | undefined) ?? []).map((tile, tIdx) => (
                        <div className="builder-icon-list-editor-card" key={tile.id}>
                          <input
                            placeholder="Collection title"
                            value={tile.label}
                            onChange={(e) => {
                              const next = ((selectedNode.props.tiles as CategoryTileItem[]) ?? []).map((t, i) =>
                                i === tIdx ? { ...t, label: e.target.value } : t,
                              );
                              updateProp('tiles', next);
                            }}
                          />
                          <input
                            placeholder="Subtitle (e.g. 12 items)"
                            value={tile.subtitle}
                            onChange={(e) => {
                              const next = ((selectedNode.props.tiles as CategoryTileItem[]) ?? []).map((t, i) =>
                                i === tIdx ? { ...t, subtitle: e.target.value } : t,
                              );
                              updateProp('tiles', next);
                            }}
                          />
                          <input
                            placeholder="Destination URL (#shopfront-products)"
                            value={tile.url}
                            onChange={(e) => {
                              const next = ((selectedNode.props.tiles as CategoryTileItem[]) ?? []).map((t, i) =>
                                i === tIdx ? { ...t, url: e.target.value } : t,
                              );
                              updateProp('tiles', next);
                            }}
                          />
                          <div className="shop-editor-field-pair">
                            <button
                              type="button"
                              className="shop-editor-advanced-toggle"
                              onClick={() =>
                                onPickMedia('Select tile image', 'gallery', (asset) => {
                                  const next = ((selectedNode.props.tiles as CategoryTileItem[]) ?? []).map((t, i) =>
                                    i === tIdx ? { ...t, imagePath: asset.path, imageUrl: asset.url } : t,
                                  );
                                  updateProp('tiles', next);
                                })
                              }
                            >
                              {tile.imageUrl ? 'Change image' : '＋ Tile image'}
                            </button>
                            <button
                              type="button"
                              className="shop-editor-danger-button"
                              onClick={() => {
                                const next = ((selectedNode.props.tiles as CategoryTileItem[]) ?? []).filter((_, i) => i !== tIdx);
                                updateProp('tiles', next);
                              }}
                            >
                              Remove
                            </button>
                          </div>
                        </div>
                      ))}
                      <button
                        type="button"
                        className="shop-editor-advanced-toggle"
                        onClick={() =>
                          updateProp('tiles', [
                            ...((selectedNode.props.tiles as CategoryTileItem[]) ?? []),
                            {
                              id: generateBlockId('til'),
                              label: 'New Collection',
                              subtitle: 'Explore items',
                              url: '#shopfront-products',
                              imagePath: null,
                              imageUrl: null,
                            },
                          ])
                        }
                      >
                        ＋ Add collection tile
                      </button>
                    </>
                  )}
                </div>
              )}

              {selectedNode.type === 'flash_countdown' && (
                <div className="shop-editor-property-group">
                  <b>Flash Sale Countdown</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">Description<textarea rows={2} value={selectedNode.props.description ?? ''} onChange={(e) => updateProp('description', e.target.value)} /></label>
                  <label className="shop-editor-field">
                    Sale end date &amp; time
                    <input
                      type="datetime-local"
                      value={selectedNode.props.targetDate ?? ''}
                      onChange={(e) => updateProp('targetDate', e.target.value)}
                    />
                    <small className="shop-editor-field-note">
                      Leave blank to automatically count down to your earliest active product promo end date.
                    </small>
                  </label>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">Button label<input value={selectedNode.props.buttonLabel ?? 'Claim Flash Deal'} onChange={(e) => updateProp('buttonLabel', e.target.value)} /></label>
                    <label className="shop-editor-field">Button URL<input value={selectedNode.props.buttonUrl ?? '#shopfront-products'} onChange={(e) => updateProp('buttonUrl', e.target.value)} /></label>
                  </div>
                </div>
              )}

              {selectedNode.type === 'coupon_bar' && (
                <div className="shop-editor-property-group">
                  <b>Click-to-Copy Coupon Strip</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <label className="shop-editor-field">
                    Coupon source
                    <select
                      value={selectedNode.props.mode || 'auto'}
                      onChange={(e) => updateProp('mode', e.target.value)}
                    >
                      <option value="auto">Auto-sync active shop coupons</option>
                      <option value="custom">Custom voucher code</option>
                    </select>
                  </label>
                  {selectedNode.props.mode === 'custom' && (
                    <div className="shop-editor-field-pair">
                      <label className="shop-editor-field">
                        Coupon code
                        <input
                          maxLength={40}
                          placeholder="CAMPUS10"
                          value={selectedNode.props.couponCode ?? ''}
                          onChange={(e) => updateProp('couponCode', e.target.value.toUpperCase())}
                        />
                      </label>
                      <label className="shop-editor-field">
                        Offer label
                        <input
                          maxLength={90}
                          placeholder="10% OFF orders above ₦5,000"
                          value={selectedNode.props.discountLabel ?? ''}
                          onChange={(e) => updateProp('discountLabel', e.target.value)}
                        />
                      </label>
                    </div>
                  )}
                </div>
              )}

              {selectedNode.type === 'reviews_showcase' && (
                <div className="shop-editor-property-group">
                  <b>Verified Reviews Block</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Layout style
                      <select
                        value={selectedNode.props.displayMode || 'grid'}
                        onChange={(e) => updateProp('displayMode', e.target.value)}
                      >
                        <option value="grid">3-Card Grid</option>
                        <option value="carousel">Horizontal Carousel</option>
                        <option value="summary">Compact Rating Summary</option>
                      </select>
                    </label>
                    <label className="shop-editor-field">
                      Max reviews (3-12)
                      <input
                        type="number"
                        min={3}
                        max={12}
                        value={selectedNode.props.limit ?? 6}
                        onChange={(e) => updateProp('limit', clamp(Number(e.target.value) || 6, 3, 12))}
                      />
                    </label>
                  </div>
                </div>
              )}

              {selectedNode.type === 'lookbook_gallery' && (
                <div className="shop-editor-property-group">
                  <b>Lookbook Gallery &amp; Lightbox</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Gallery layout
                      <select
                        value={selectedNode.props.displayMode || 'grid'}
                        onChange={(e) => updateProp('displayMode', e.target.value)}
                      >
                        <option value="grid">Clean Grid</option>
                        <option value="masonry">Editorial Masonry</option>
                        <option value="carousel">Filmstrip Carousel</option>
                      </select>
                    </label>
                    <label className="shop-editor-field">
                      Columns
                      <select
                        value={selectedNode.props.columns ?? 3}
                        onChange={(e) => updateProp('columns', Number(e.target.value))}
                      >
                        <option value={2}>2 Columns</option>
                        <option value={3}>3 Columns</option>
                        <option value={4}>4 Columns</option>
                      </select>
                    </label>
                  </div>

                  {((selectedNode.props.images as LookbookGalleryItem[] | undefined) ?? []).map((img, gIdx) => (
                    <div className="builder-icon-list-editor-card" key={img.id}>
                      <div className="shop-editor-image-row">
                        {img.imageUrl && <img src={img.imageUrl} alt={img.altText || ''} />}
                        <input
                          placeholder="Photo caption (optional)"
                          value={img.caption}
                          onChange={(e) => {
                            const next = ((selectedNode.props.images as LookbookGalleryItem[]) ?? []).map((it, i) =>
                              i === gIdx ? { ...it, caption: e.target.value } : it,
                            );
                            updateProp('images', next);
                          }}
                        />
                        <button
                          type="button"
                          className="shop-editor-danger-button"
                          onClick={() => {
                            const next = ((selectedNode.props.images as LookbookGalleryItem[]) ?? []).filter((_, i) => i !== gIdx);
                            updateProp('images', next);
                          }}
                        >
                          ×
                        </button>
                      </div>
                    </div>
                  ))}

                  <button
                    type="button"
                    className="shop-editor-advanced-toggle"
                    onClick={() =>
                      onPickMedia('Add photo to Lookbook Gallery', 'gallery', (asset) => {
                        updateProp('images', [
                          ...((selectedNode.props.images as LookbookGalleryItem[]) ?? []),
                          {
                            id: generateBlockId('gal'),
                            imagePath: asset.path,
                            imageUrl: asset.url,
                            caption: '',
                            altText: asset.altText || '',
                            focalX: asset.focalX ?? 50,
                            focalY: asset.focalY ?? 50,
                          },
                        ]);
                      })
                    }
                  >
                    ＋ Add photo from Media Library
                  </button>
                </div>
              )}

              {selectedNode.type === 'before_after' && (
                <div className="shop-editor-property-group">
                  <b>Before / After Comparison Slider</b>
                  <label className="shop-editor-field">Small label<input value={selectedNode.props.eyebrow ?? ''} onChange={(e) => updateProp('eyebrow', e.target.value)} /></label>
                  <label className="shop-editor-field">Heading<input value={selectedNode.props.heading ?? ''} onChange={(e) => updateProp('heading', e.target.value)} /></label>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">Before label<input value={selectedNode.props.beforeLabel ?? 'Before'} onChange={(e) => updateProp('beforeLabel', e.target.value)} /></label>
                    <label className="shop-editor-field">After label<input value={selectedNode.props.afterLabel ?? 'After'} onChange={(e) => updateProp('afterLabel', e.target.value)} /></label>
                  </div>
                  <div className="shop-editor-field-pair">
                    <button
                      type="button"
                      className="shop-editor-advanced-toggle"
                      onClick={() =>
                        onPickMedia('Select Before image', 'gallery', (asset) =>
                          onUpdateNode(selectedNode.id, (n) => ({
                            ...n,
                            props: { ...n.props, beforeImagePath: asset.path, beforeImageUrl: asset.url },
                          })),
                        )
                      }
                    >
                      {selectedNode.props.beforeImageUrl ? 'Change Before' : '＋ Before Photo'}
                    </button>
                    <button
                      type="button"
                      className="shop-editor-advanced-toggle"
                      onClick={() =>
                        onPickMedia('Select After image', 'gallery', (asset) =>
                          onUpdateNode(selectedNode.id, (n) => ({
                            ...n,
                            props: { ...n.props, afterImagePath: asset.path, afterImageUrl: asset.url },
                          })),
                        )
                      }
                    >
                      {selectedNode.props.afterImageUrl ? 'Change After' : '＋ After Photo'}
                    </button>
                  </div>
                  <label className="shop-editor-field">
                    <span className="shop-editor-label-row">
                      Starting handle position <span className="shop-editor-label-value">{selectedNode.props.initialPosition ?? 50}%</span>
                    </span>
                    <input
                      type="range"
                      min={10}
                      max={90}
                      value={selectedNode.props.initialPosition ?? 50}
                      onChange={(e) => updateProp('initialPosition', Number(e.target.value))}
                    />
                  </label>
                </div>
              )}

              {selectedNode.type === 'marquee' && (
                <div className="shop-editor-property-group">
                  <b>Scrolling Marquee Ticker</b>
                  {((selectedNode.props.marqueeItems as string[] | undefined) ?? []).map((phrase, mIdx) => (
                    <div className="shop-editor-field-pair" key={mIdx}>
                      <input
                        value={phrase}
                        placeholder="Ticker phrase"
                        onChange={(e) => {
                          const next = ((selectedNode.props.marqueeItems as string[]) ?? []).map((p, i) =>
                            i === mIdx ? e.target.value : p,
                          );
                          updateProp('marqueeItems', next);
                        }}
                      />
                      <button
                        type="button"
                        className="shop-editor-danger-button"
                        disabled={((selectedNode.props.marqueeItems as string[]) ?? []).length <= 1}
                        onClick={() => {
                          const next = ((selectedNode.props.marqueeItems as string[]) ?? []).filter((_, i) => i !== mIdx);
                          updateProp('marqueeItems', next);
                        }}
                      >
                        ×
                      </button>
                    </div>
                  ))}
                  <button
                    type="button"
                    className="shop-editor-advanced-toggle"
                    onClick={() =>
                      updateProp('marqueeItems', [
                        ...((selectedNode.props.marqueeItems as string[]) ?? []),
                        'SAME-DAY CAMPUS PICKUP',
                      ])
                    }
                  >
                    ＋ Add ticker phrase
                  </button>
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Separator
                      <input
                        maxLength={8}
                        value={selectedNode.props.separator ?? '✦'}
                        onChange={(e) => updateProp('separator', e.target.value)}
                      />
                    </label>
                    <label className="shop-editor-field">
                      Loop speed (s)
                      <input
                        type="number"
                        min={12}
                        max={60}
                        value={selectedNode.props.speed ?? 26}
                        onChange={(e) => updateProp('speed', clamp(Number(e.target.value) || 26, 12, 60))}
                      />
                    </label>
                  </div>
                </div>
              )}

              {selectedNode.type === 'trust_bar' && (
                <div className="shop-editor-property-group">
                  <b>Trust &amp; Campus Stats Badges</b>
                  {((selectedNode.props.items as IconListItem[] | undefined) ?? []).map((item, idx) => (
                    <div className="builder-icon-list-editor-card" key={item.id}>
                      <input
                        value={item.title}
                        placeholder="Stat or badge title"
                        onChange={(e) => {
                          const next = ((selectedNode.props.items as IconListItem[]) ?? []).map((it, i) =>
                            i === idx ? { ...it, title: e.target.value } : it,
                          );
                          updateProp('items', next);
                        }}
                      />
                      <input
                        value={item.text}
                        placeholder="Short subtext"
                        onChange={(e) => {
                          const next = ((selectedNode.props.items as IconListItem[]) ?? []).map((it, i) =>
                            i === idx ? { ...it, text: e.target.value } : it,
                          );
                          updateProp('items', next);
                        }}
                      />
                      <button
                        type="button"
                        className="shop-editor-danger-button"
                        onClick={() => {
                          const next = ((selectedNode.props.items as IconListItem[]) ?? []).filter((_, i) => i !== idx);
                          updateProp('items', next);
                        }}
                      >
                        Remove badge
                      </button>
                    </div>
                  ))}
                  <button
                    type="button"
                    className="shop-editor-advanced-toggle"
                    onClick={() =>
                      updateProp('items', [
                        ...((selectedNode.props.items as IconListItem[]) ?? []),
                        { id: generateBlockId('trb'), icon: 'shield', title: 'Verified Campus Seller', text: 'Fast student support' },
                      ])
                    }
                  >
                    ＋ Add trust badge
                  </button>
                </div>
              )}

              {/* Layer label & responsive visibility folded into one tidy section */}
              <InspectorSection
                title="Layer & device visibility"
                badge={!selectedNode.visibility.desktop || !selectedNode.visibility.tablet || !selectedNode.visibility.mobile ? 'Custom' : null}
                defaultOpen={false}
              >
                <label className="shop-editor-field">
                  Layer label
                  <input
                    maxLength={60}
                    value={selectedNode.label ?? ''}
                    placeholder={BLOCK_TYPE_LABELS[selectedNode.type]}
                    onChange={(e) => onUpdateNode(selectedNode.id, (n) => ({ ...n, label: e.target.value }))}
                  />
                </label>
                <div className="builder-device-vis-row">
                  {(['desktop', 'tablet', 'mobile'] as BuilderBreakpoint[]).map((bp) => (
                    <label key={bp} className={`builder-device-vis-chip${selectedNode.visibility[bp] ? ' is-on' : ''}`}>
                      <input
                        type="checkbox"
                        disabled={isHomePage && selectedNode.type === 'catalog' && bp === 'desktop'}
                        checked={selectedNode.visibility[bp]}
                        onChange={(e) =>
                          onUpdateNode(selectedNode.id, (n) => ({
                            ...n,
                            visibility: { ...n.visibility, [bp]: e.target.checked },
                          }))
                        }
                      />
                      <span>{bp.charAt(0).toUpperCase() + bp.slice(1)}</span>
                    </label>
                  ))}
                </div>
              </InspectorSection>

              {canRemoveNode(nodes, selectedNode.id, isHomePage) && (
                <button type="button" className="shop-editor-danger-button" onClick={() => onRemoveNode(selectedNode.id)}>
                  Delete {BLOCK_TYPE_LABELS[selectedNode.type].toLowerCase()}
                </button>
              )}
            </>
          )}
        </div>
      )}

      {effectiveTab === 'style' && (
        <div className="shop-editor-property-fields">
          {!selectedNode ? (
            <p className="shop-editor-field-note">Select a block on the canvas or in the Layer Tree to customize its responsive styles.</p>
          ) : (
            <>
              <div className="builder-breakpoint-banner">
                <div>
                  <strong>
                    Editing: {activeBreakpoint.toUpperCase()}
                    {selectedPartKey ? ` · ${selectedPartKey}` : ''}
                  </strong>
                  <small>
                    {activeBreakpoint === 'desktop'
                      ? 'Base styles cascade to Tablet & Mobile unless overridden.'
                      : `${overrideCount} override${overrideCount === 1 ? '' : 's'} on ${activeBreakpoint}.`}
                  </small>
                </div>
                <div className="builder-style-clip-actions">
                  <button type="button" onClick={() => onCopyStyle({ ...baseLayer, ...activeLayer })} title="Copy style">
                    Copy
                  </button>
                  <button type="button" disabled={!copiedStyle} onClick={pasteStyleLayer} title="Paste style">
                    Paste
                  </button>
                  {activeBreakpoint !== 'desktop' && overrideCount > 0 && (
                    <button type="button" onClick={resetCurrentBreakpointOverrides} title="Clear breakpoint overrides">
                      Reset
                    </button>
                  )}
                </div>
              </div>

              {/* 1. Colors & Backgrounds */}
              <InspectorSection
                title="Colors & Background"
                badge={[effectiveVal('color') || effectiveVal('textColor'), effectiveVal('backgroundColor'), effectiveVal('backgroundGradient'), effectiveVal('backgroundImageUrl')].filter(Boolean).length || null}
                defaultOpen
              >
                <label className="shop-editor-color-field">
                  <span className="shop-editor-label-row">Text color</span>
                  <input
                    type="color"
                    value={effectiveVal('color') || effectiveVal('textColor') || theme.textColor}
                    onChange={(e) => updateStyleField('color', e.target.value)}
                  />
                  <button type="button" onClick={() => { updateStyleField('color', null); updateStyleField('textColor', null); }}>
                    Reset
                  </button>
                </label>

                <label className="shop-editor-color-field">
                  <span className="shop-editor-label-row">Background fill</span>
                  <input
                    type="color"
                    value={effectiveVal('backgroundColor') || theme.backgroundColor}
                    onChange={(e) => updateStyleField('backgroundColor', e.target.value)}
                  />
                  <button type="button" onClick={() => updateStyleField('backgroundColor', null)}>Reset</button>
                </label>

                <label className="shop-editor-field">
                  Gradient preset
                  <select
                    value={effectiveVal('backgroundGradient') || ''}
                    onChange={(e) => updateStyleField('backgroundGradient', e.target.value || null)}
                  >
                    {GRADIENT_PRESETS.map(([lbl, grad]) => (
                      <option key={lbl} value={grad}>{lbl}</option>
                    ))}
                  </select>
                </label>

                <div className="shop-editor-field">
                  <span>Background image</span>
                  <div className="shop-editor-field-pair">
                    <button
                      type="button"
                      className="shop-editor-advanced-toggle"
                      onClick={() =>
                        onPickMedia('Select background image', 'banners', (asset) => {
                          onUpdateNode(selectedNode.id, (node) => {
                            const nextLayer: BlockStyleLayer = {
                              ...(node.style?.[styleLayerKey] ?? {}),
                              backgroundImagePath: asset.path,
                              backgroundImageUrl: asset.url,
                              backgroundFocalX: asset.focalX,
                              backgroundFocalY: asset.focalY,
                              backgroundOverlayOpacity: node.style?.[styleLayerKey]?.backgroundOverlayOpacity ?? 45,
                            };
                            return { ...node, style: { ...node.style, [styleLayerKey]: nextLayer } };
                          });
                        })
                      }
                    >
                      {effectiveVal('backgroundImageUrl') ? 'Change BG image' : '＋ Pick BG image'}
                    </button>
                    {effectiveVal('backgroundImageUrl') && (
                      <button
                        type="button"
                        className="shop-editor-danger-button"
                        onClick={() =>
                          onUpdateNode(selectedNode.id, (node) => {
                            const nextLayer = { ...(node.style?.[styleLayerKey] ?? {}) };
                            delete nextLayer.backgroundImagePath;
                            delete nextLayer.backgroundImageUrl;
                            return { ...node, style: { ...node.style, [styleLayerKey]: nextLayer } };
                          })
                        }
                      >
                        Remove
                      </button>
                    )}
                  </div>
                </div>

                {effectiveVal('backgroundImageUrl') && (
                  <label className="shop-editor-field">
                    <span className="shop-editor-label-row">
                      Dark overlay ({effectiveVal('backgroundOverlayOpacity') ?? 45}%)
                    </span>
                    <input
                      type="range"
                      min={0}
                      max={90}
                      value={effectiveVal('backgroundOverlayOpacity') ?? 45}
                      onChange={(e) => updateStyleField('backgroundOverlayOpacity', Number(e.target.value))}
                    />
                  </label>
                )}

                {(effectiveVal('color') || effectiveVal('backgroundColor')) && (
                  <ContrastGuardrail
                    heading="Readability check"
                    pairs={[
                      {
                        label: 'Text / Fill',
                        fg: effectiveVal('color') || effectiveVal('textColor') || theme.textColor,
                        bg: effectiveVal('backgroundColor') || theme.surfaceColor,
                        onFix: (suggested) => updateStyleField('color', suggested),
                      },
                    ]}
                  />
                )}
              </InspectorSection>

              {/* 2. Typography */}
              <InspectorSection
                title="Typography"
                badge={[effectiveVal('fontFamily'), effectiveVal('fontSize'), effectiveVal('fontWeight'), effectiveVal('textAlign'), effectiveVal('textTransform')].filter(Boolean).length || null}
                defaultOpen={['heading', 'text', 'button', 'badge'].includes(selectedNode.type)}
              >
                <label className="shop-editor-field">
                  Font family
                  <select
                    value={effectiveVal('fontFamily') || ''}
                    onChange={(e) => updateStyleField('fontFamily', e.target.value || null)}
                  >
                    <option value="">Inherit theme font</option>
                    {googleFonts.map((f) => (
                      <option key={f.name} value={f.name}>{f.name} ({f.category})</option>
                    ))}
                  </select>
                </label>

                <div className="shop-editor-field-pair">
                  <label className="shop-editor-field">
                    Size (px)
                    <input
                      type="number"
                      min={10}
                      max={140}
                      value={effectiveVal('fontSize') ?? ''}
                      placeholder="Auto"
                      onChange={(e) => updateStyleField('fontSize', e.target.value === '' ? null : clamp(Number(e.target.value), 10, 140))}
                    />
                  </label>
                  <label className="shop-editor-field">
                    Weight
                    <select
                      value={effectiveVal('fontWeight') ?? ''}
                      onChange={(e) => updateStyleField('fontWeight', e.target.value === '' ? null : Number(e.target.value))}
                    >
                      <option value="">Default</option>
                      {[400, 500, 600, 700, 800].map((w) => (
                        <option key={w} value={w}>{w}</option>
                      ))}
                    </select>
                  </label>
                </div>

                <div className="shop-editor-field-pair">
                  <label className="shop-editor-field">
                    Align
                    <select
                      value={effectiveVal('textAlign') || ''}
                      onChange={(e) => updateStyleField('textAlign', (e.target.value || null) as BlockStyleLayer['textAlign'])}
                    >
                      <option value="">Default</option>
                      <option value="left">Left</option>
                      <option value="center">Center</option>
                      <option value="right">Right</option>
                    </select>
                  </label>
                  <label className="shop-editor-field">
                    Case
                    <select
                      value={effectiveVal('textTransform') || ''}
                      onChange={(e) => updateStyleField('textTransform', (e.target.value || null) as BlockStyleLayer['textTransform'])}
                    >
                      <option value="">Normal</option>
                      <option value="uppercase">UPPERCASE</option>
                      <option value="capitalize">Capitalize</option>
                    </select>
                  </label>
                </div>
              </InspectorSection>

              {/* 3. Spacing */}
              <InspectorSection
                title="Spacing (Padding & Margin)"
                badge={[effectiveVal('paddingTop'), effectiveVal('paddingBottom'), effectiveVal('paddingLeft'), effectiveVal('paddingRight'), effectiveVal('marginTop'), effectiveVal('marginBottom')].filter((v) => v !== undefined && v !== null).length || null}
                defaultOpen={false}
              >
                <div className="builder-box-model">
                  <div className="builder-box-row">
                    <label>Pad Top<input type="number" min={0} max={240} value={effectiveVal('paddingTop') ?? ''} placeholder="-" onChange={(e) => updateStyleField('paddingTop', e.target.value === '' ? null : clamp(Number(e.target.value), 0, 240))} /></label>
                    <label>Pad Bottom<input type="number" min={0} max={240} value={effectiveVal('paddingBottom') ?? ''} placeholder="-" onChange={(e) => updateStyleField('paddingBottom', e.target.value === '' ? null : clamp(Number(e.target.value), 0, 240))} /></label>
                  </div>
                  <div className="builder-box-row">
                    <label>Pad Left<input type="number" min={0} max={240} value={effectiveVal('paddingLeft') ?? ''} placeholder="-" onChange={(e) => updateStyleField('paddingLeft', e.target.value === '' ? null : clamp(Number(e.target.value), 0, 240))} /></label>
                    <label>Pad Right<input type="number" min={0} max={240} value={effectiveVal('paddingRight') ?? ''} placeholder="-" onChange={(e) => updateStyleField('paddingRight', e.target.value === '' ? null : clamp(Number(e.target.value), 0, 240))} /></label>
                  </div>
                  <div className="builder-box-row">
                    <label>Margin Top<input type="number" min={0} max={240} value={effectiveVal('marginTop') ?? ''} placeholder="-" onChange={(e) => updateStyleField('marginTop', e.target.value === '' ? null : clamp(Number(e.target.value), 0, 240))} /></label>
                    <label>Margin Bottom<input type="number" min={0} max={240} value={effectiveVal('marginBottom') ?? ''} placeholder="-" onChange={(e) => updateStyleField('marginBottom', e.target.value === '' ? null : clamp(Number(e.target.value), 0, 240))} /></label>
                  </div>
                </div>
              </InspectorSection>

              {/* 4. Borders, Corners & Shadow */}
              <InspectorSection
                title="Borders, Corners & Shadow"
                badge={[effectiveVal('borderRadius'), effectiveVal('boxShadow'), effectiveVal('borderWidth'), effectiveVal('hoverLift')].filter((v) => v !== undefined && v !== null).length || null}
                defaultOpen={false}
              >
                <div className="shop-editor-field-pair">
                  <label className="shop-editor-field">
                    Radius (px)
                    <input
                      type="number"
                      min={0}
                      max={160}
                      value={effectiveVal('borderRadius') ?? ''}
                      placeholder="Auto"
                      onChange={(e) => updateStyleField('borderRadius', e.target.value === '' ? null : clamp(Number(e.target.value), 0, 160))}
                    />
                  </label>
                  <label className="shop-editor-field">
                    Shadow
                    <select
                      value={effectiveVal('boxShadow') || ''}
                      onChange={(e) => updateStyleField('boxShadow', (e.target.value || null) as BlockStyleLayer['boxShadow'])}
                    >
                      <option value="">Default</option>
                      <option value="none">None</option>
                      <option value="soft">Soft</option>
                      <option value="medium">Medium</option>
                      <option value="strong">Strong</option>
                    </select>
                  </label>
                </div>

                <div className="shop-editor-field-pair">
                  <label className="shop-editor-field">
                    Border (px)
                    <input
                      type="number"
                      min={0}
                      max={20}
                      value={effectiveVal('borderWidth') ?? ''}
                      placeholder="0"
                      onChange={(e) => {
                        const val = e.target.value === '' ? null : clamp(Number(e.target.value), 0, 20);
                        updateStyleField('borderWidth', val);
                        if (val && !effectiveVal('borderStyle')) updateStyleField('borderStyle', 'solid');
                      }}
                    />
                  </label>
                  <label className="shop-editor-field">
                    Hover lift
                    <select
                      value={effectiveVal('hoverLift') || ''}
                      onChange={(e) => updateStyleField('hoverLift', (e.target.value || null) as BlockStyleLayer['hoverLift'])}
                    >
                      <option value="">None</option>
                      <option value="subtle">Subtle (-2px)</option>
                      <option value="lift">Card lift (-5px)</option>
                    </select>
                  </label>
                </div>
              </InspectorSection>

              {/* 5. Placement, Dimensions & Visibility */}
              <InspectorSection
                title="Placement, Size & Effects"
                badge={[effectiveVal('position') === 'free', effectiveVal('hidden'), effectiveVal('maxWidth'), effectiveVal('minHeight'), effectiveVal('gap'), effectiveVal('opacity') !== undefined && effectiveVal('opacity') !== 100].filter(Boolean).length || null}
                defaultOpen={effectiveVal('position') === 'free' || Boolean(selectedPartKey && effectiveVal('hidden'))}
              >
                {selectedPartKey && (
                  <label className="shop-editor-toggle">
                    <span>
                      <b>Hide &ldquo;{selectedPartKey}&rdquo;</b>
                      <small>On {activeBreakpoint} view</small>
                    </span>
                    <input
                      type="checkbox"
                      checked={Boolean(effectiveVal('hidden'))}
                      onChange={(e) => updateStyleField('hidden', e.target.checked ? true : false)}
                    />
                  </label>
                )}
                <label className="shop-editor-toggle">
                  <span>
                    <b>Free placement</b>
                    <small>Drag on canvas or nudge with arrows</small>
                  </span>
                  <input
                    type="checkbox"
                    checked={effectiveVal('position') === 'free'}
                    onChange={(e) => {
                      if (e.target.checked) {
                        updateStyleField('position', 'free');
                        if (effectiveVal('x') === undefined || effectiveVal('x') === null) updateStyleField('x', 50);
                        if (effectiveVal('y') === undefined || effectiveVal('y') === null) updateStyleField('y', 50);
                        if (effectiveVal('zIndex') === undefined || effectiveVal('zIndex') === null) updateStyleField('zIndex', 25);
                      } else {
                        updateStyleField('position', 'flow');
                        updateStyleField('x', null);
                        updateStyleField('y', null);
                        updateStyleField('zIndex', null);
                      }
                    }}
                  />
                </label>
                {effectiveVal('position') === 'free' && (
                  <div className="shop-editor-field-pair">
                    <label className="shop-editor-field">
                      Horizontal X (%)
                      <input
                        type="number"
                        min={0}
                        max={100}
                        step={0.5}
                        value={effectiveVal('x') ?? 50}
                        onChange={(e) => updateStyleField('x', clamp(Number(e.target.value) || 0, 0, 100))}
                      />
                    </label>
                    <label className="shop-editor-field">
                      Vertical Y (%)
                      <input
                        type="number"
                        min={0}
                        max={100}
                        step={0.5}
                        value={effectiveVal('y') ?? 50}
                        onChange={(e) => updateStyleField('y', clamp(Number(e.target.value) || 0, 0, 100))}
                      />
                    </label>
                  </div>
                )}
                <div className="shop-editor-field-pair">
                  <label className="shop-editor-field">
                    Max width (px)
                    <input
                      type="number"
                      min={80}
                      max={2000}
                      value={effectiveVal('maxWidth') ?? ''}
                      placeholder="Auto"
                      onChange={(e) => updateStyleField('maxWidth', e.target.value === '' ? null : clamp(Number(e.target.value), 80, 2000))}
                    />
                  </label>
                  <label className="shop-editor-field">
                    Min height (px)
                    <input
                      type="number"
                      min={20}
                      max={2000}
                      value={effectiveVal('minHeight') ?? ''}
                      placeholder="Auto"
                      onChange={(e) => updateStyleField('minHeight', e.target.value === '' ? null : clamp(Number(e.target.value), 20, 2000))}
                    />
                  </label>
                </div>
                <div className="shop-editor-field-pair">
                  <label className="shop-editor-field">
                    Child gap (px)
                    <input
                      type="number"
                      min={0}
                      max={140}
                      value={effectiveVal('gap') ?? ''}
                      placeholder="Auto"
                      onChange={(e) => updateStyleField('gap', e.target.value === '' ? null : clamp(Number(e.target.value), 0, 140))}
                    />
                  </label>
                  <label className="shop-editor-field">
                    Opacity (%)
                    <input
                      type="number"
                      min={10}
                      max={100}
                      value={effectiveVal('opacity') ?? 100}
                      onChange={(e) => updateStyleField('opacity', clamp(Number(e.target.value) || 100, 10, 100))}
                    />
                  </label>
                </div>
              </InspectorSection>
            </>
          )}
        </div>
      )}

      {effectiveTab === 'theme' && (
        <div className="shop-editor-property-fields">
          <div className="shop-editor-property-group" style={{ borderTop: 0, paddingTop: 0 }}>
            <b>Page themes (grouped by page type)</b>
            <small className="shop-editor-field-note">
              Each page type has tailored layouts following its parent theme&apos;s colors, Google Fonts, and card styling.
            </small>

            <div className="builder-page-theme-tabs" role="tablist" aria-label="Filter themes by page type">
              {PAGE_THEME_GROUPS.map((grp) => (
                <button
                  key={grp.key}
                  type="button"
                  role="tab"
                  aria-selected={pageThemeGroup === grp.key}
                  className={pageThemeGroup === grp.key ? 'is-active' : ''}
                  onClick={() => setPageThemeGroup(grp.key)}
                >
                  {grp.label}
                </button>
              ))}
            </div>

            <div className="builder-design-themes-grid builder-design-themes-grid--page">
              {getPageThemesForGroup(pageThemeGroup).map((variant) => {
                const designTheme = variant.theme;
                const isActive =
                  theme.colorPreset === designTheme.colorPreset
                  && theme.headingFont === designTheme.headingFont
                  && theme.bodyFont === designTheme.bodyFont;
                return (
                  <div
                    key={variant.id}
                    className={`builder-design-theme-card builder-design-theme-card--page${isActive ? ' is-active' : ''}`}
                  >
                    <TemplateThemeMiniPreview template={designTheme} pageCategory={pageThemeGroup} compact />
                    <div className="builder-design-theme-title-line">
                      <strong>{designTheme.name}</strong>
                      <em>{variant.layoutBadge}</em>
                    </div>
                    <small>{variant.description}</small>
                    <div className="builder-design-theme-actions">
                      <button
                        type="button"
                        className="builder-theme-apply-page-btn"
                        onClick={() => {
                          if (onApplyPageTheme) {
                            onApplyPageTheme(variant);
                          } else {
                            onUpdateTheme(applyTemplateThemeTokens(designTheme, theme));
                          }
                        }}
                      >
                        Apply {PAGE_THEME_GROUPS.find((g) => g.key === pageThemeGroup)?.label} layout
                      </button>
                      <button
                        type="button"
                        className="builder-theme-style-only-btn"
                        title="Apply only this theme's colors, fonts & header/footer style without changing your blocks"
                        onClick={() => onUpdateTheme(applyTemplateThemeTokens(designTheme, theme))}
                      >
                        Style only
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>

          <div className="shop-editor-property-group">
            <b>Color palettes</b>
            <div className="builder-theme-preset-chips">
              {colorPresets.map((preset) => {
                const active = theme.colorPreset === preset.key;
                return (
                  <button
                    key={preset.key}
                    type="button"
                    className={`builder-theme-preset-chip${active ? ' is-active' : ''}`}
                    onClick={() =>
                      onUpdateTheme({
                        colorPreset: preset.key,
                        accentColor: preset.accent_color,
                        backgroundColor: preset.background_color,
                        surfaceColor: preset.surface_color,
                        textColor: preset.text_color,
                        mutedTextColor: preset.muted_text_color,
                        borderColor: preset.border_color,
                      })
                    }
                  >
                    <div className="builder-palette-swatches" aria-hidden="true">
                      <span style={{ background: preset.accent_color }} />
                      <span style={{ background: preset.background_color }} />
                      <span style={{ background: preset.surface_color }} />
                      <span style={{ background: preset.text_color }} />
                    </div>
                    <b>{preset.label}</b>
                  </button>
                );
              })}
            </div>
          </div>

          <div className="shop-editor-property-group">
            <b>Custom color tokens</b>
            {([
              ['accentColor', 'Primary accent'],
              ['backgroundColor', 'Page background'],
              ['surfaceColor', 'Card surface'],
              ['textColor', 'Heading & main text'],
              ['mutedTextColor', 'Secondary text'],
              ['borderColor', 'Borders & dividers'],
            ] as [keyof Pick<BuilderThemeConfig, 'accentColor' | 'backgroundColor' | 'surfaceColor' | 'textColor' | 'mutedTextColor' | 'borderColor'>, string][]).map(([key, label]) => (
              <label className="shop-editor-color-field" key={key}>
                <span className="shop-editor-label-row">{label}</span>
                <input
                  type="color"
                  value={theme[key]}
                  onChange={(e) => onUpdateTheme({ [key]: e.target.value.toUpperCase(), colorPreset: null })}
                />
                <input
                  className="shop-editor-hex-input"
                  value={theme[key]}
                  onChange={(e) => onUpdateTheme({ [key]: e.target.value, colorPreset: null })}
                />
              </label>
            ))}
            <ContrastGuardrail
              heading="Theme contrast check"
              pairs={[
                { label: 'Main text / Page', fg: theme.textColor, bg: theme.backgroundColor, onFix: (s) => onUpdateTheme({ textColor: s }) },
                { label: 'Main text / Cards', fg: theme.textColor, bg: theme.surfaceColor, onFix: (s) => onUpdateTheme({ textColor: s }) },
                { label: 'Muted text / Cards', fg: theme.mutedTextColor, bg: theme.surfaceColor, onFix: (s) => onUpdateTheme({ mutedTextColor: s }) },
              ]}
            />
          </div>

          <div className="shop-editor-property-group">
            <b>Google Fonts &amp; pairings</b>
            <label className="shop-editor-field">
              Quick font pairing
              <select
                value={fontPairings.find((p) => p.headingFont === theme.headingFont && p.bodyFont === theme.bodyFont)?.key || ''}
                onChange={(e) => {
                  const found = fontPairings.find((p) => p.key === e.target.value);
                  if (found) onUpdateTheme({ headingFont: found.headingFont, bodyFont: found.bodyFont });
                }}
              >
                <option value="">Custom font combination</option>
                {fontPairings.map((p) => (
                  <option key={p.key} value={p.key}>
                    {p.label} ({p.headingFont} + {p.bodyFont})
                  </option>
                ))}
              </select>
            </label>
            <label className="shop-editor-field">
              Heading font
              <select value={theme.headingFont} onChange={(e) => onUpdateTheme({ headingFont: e.target.value })}>
                {googleFonts.map((f) => (
                  <option key={f.name} value={f.name}>{f.name} ({f.category})</option>
                ))}
              </select>
            </label>
            <label className="shop-editor-field">
              Body font
              <select value={theme.bodyFont} onChange={(e) => onUpdateTheme({ bodyFont: e.target.value })}>
                {googleFonts.map((f) => (
                  <option key={f.name} value={f.name}>{f.name} ({f.category})</option>
                ))}
              </select>
            </label>
          </div>

          <div className="shop-editor-property-group">
            <b>Global component tokens</b>
            <div className="shop-editor-field-pair">
              <label className="shop-editor-field">
                Button shape
                <select value={theme.buttonRadius} onChange={(e) => onUpdateTheme({ buttonRadius: e.target.value as BuilderThemeConfig['buttonRadius'] })}>
                  <option value="pill">Pill</option>
                  <option value="rounded">Rounded</option>
                  <option value="sharp">Sharp</option>
                </select>
              </label>
              <label className="shop-editor-field">
                Card surface style
                <select value={theme.cardStyle} onChange={(e) => onUpdateTheme({ cardStyle: e.target.value as BuilderThemeConfig['cardStyle'] })}>
                  <option value="elevated">Elevated shadow</option>
                  <option value="bordered">Clean border</option>
                  <option value="flat">Minimal flat</option>
                  <option value="glass">Frosted glass</option>
                </select>
              </label>
            </div>
            <div className="shop-editor-field-pair">
              <label className="shop-editor-field">
                Banner style
                <select value={theme.bannerStyle} onChange={(e) => onUpdateTheme({ bannerStyle: e.target.value })}>
                  {Object.entries(bannerStyles).map(([k, lbl]) => (
                    <option key={k} value={k}>{lbl}</option>
                  ))}
                </select>
              </label>
              <label className="shop-editor-field">
                Catalog grid
                <select value={theme.layoutStyle} onChange={(e) => onUpdateTheme({ layoutStyle: e.target.value })}>
                  {Object.entries(layoutStyles).map(([k, lbl]) => (
                    <option key={k} value={k}>{lbl}</option>
                  ))}
                </select>
              </label>
            </div>
          </div>

          <div className="shop-editor-property-group">
            <b>Brand identity &amp; images</b>
            <label className="shop-editor-field">
              Shop tagline <StyleInfoTip label="Tagline" text="Short subtitle displayed below your shop title in the hero section." />
              <input maxLength={100} value={theme.tagline} onChange={(e) => onUpdateTheme({ tagline: e.target.value })} />
            </label>
            <label className="shop-editor-field">
              About your shop
              <textarea rows={3} maxLength={500} value={theme.bio} onChange={(e) => onUpdateTheme({ bio: e.target.value })} />
            </label>

            {([
              ['logo', 'Shop logo', theme.logoUrl, 'logos', 'logoPath', 'logoUrl', 'Shown on your storefront and shop cards.'],
              ['cover_image', 'Hero cover banner', theme.coverImageUrl, 'banners', 'coverImagePath', 'coverImageUrl', 'Large banner shown inside your shop above the logo.'],
              ['landing_card_image', 'Shop card image (Explore, All Shops & Landing)', theme.landingCardImageUrl, 'banners', 'landingCardImagePath', 'landingCardImageUrl', 'Optional. Leave blank to reuse your Hero cover banner.'],
            ] as const).map(([fileKey, label, currentUrl, folder, pathProp, urlProp, hint]) => (
              <div className="shop-editor-field" key={fileKey}>
                <span>{label}</span>
                <small style={{ color: '#64748b', fontSize: 12 }}>{hint}</small>
                <div className="shop-editor-image-row">
                  {currentUrl && <img src={currentUrl} alt="" />}
                  <button
                    type="button"
                    className="shop-editor-upload"
                    onClick={() =>
                      onPickMedia(`Select ${label.toLowerCase()}`, folder, (asset) =>
                        onUpdateTheme({ [pathProp]: asset.path, [urlProp]: asset.url } as Partial<BuilderThemeConfig>),
                      )
                    }
                  >
                    Media Library
                  </button>
                  <label className="shop-editor-upload">
                    <span>Upload</span>
                    <input
                      type="file"
                      accept="image/png,image/jpeg,image/webp"
                      onChange={(e) => {
                        const file = e.target.files?.[0];
                        if (file) onUploadBrandFile(fileKey, file);
                        e.currentTarget.value = '';
                      }}
                    />
                  </label>
                  {currentUrl && (
                    <button
                      type="button"
                      className="shop-editor-upload"
                      onClick={() =>
                        onUpdateTheme({ [pathProp]: null, [urlProp]: null } as Partial<BuilderThemeConfig>)
                      }
                    >
                      {fileKey === 'landing_card_image' ? 'Use banner' : 'Remove'}
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {effectiveTab === 'footer' && (() => {
        const currentHeader: BuilderHeaderConfig = theme.header ?? {
          variant: 'classic',
          sticky: true,
          showSearch: true,
          showAllShopsLink: true,
          announcementText: '',
          announcementBg: null,
          announcementTextColor: null,
          navLinks: [],
        };
        const updateHeader = (patch: Partial<BuilderHeaderConfig>) =>
          onUpdateTheme({ header: { ...currentHeader, ...patch } });
        const navPages = storePages.filter((p) => p.showInNav);

        return (
          <div className="shop-editor-property-fields">
            <div className="builder-chrome-subtabs" role="tablist">
              <button
                type="button"
                className={chromeSubTab === 'header' ? 'is-active' : ''}
                onClick={() => setChromeSubTab('header')}
              >
                Store Header
              </button>
              <button
                type="button"
                className={chromeSubTab === 'footer' ? 'is-active' : ''}
                onClick={() => setChromeSubTab('footer')}
              >
                Store Footer
              </button>
            </div>

            {chromeSubTab === 'header' ? (
              <>
                <div className="shop-editor-property-group" style={{ borderTop: 0, paddingTop: 0 }}>
                  <b>Header preset</b>
                  <div className="builder-header-preset-grid" role="radiogroup" aria-label="Header layout preset">
                    {(
                      [
                        { id: 'classic', label: 'Classic', hint: 'Brand left, nav beside' },
                        { id: 'centered', label: 'Centered', hint: 'Brand center, nav below' },
                        { id: 'split', label: 'Split', hint: 'Accent bar, center badge' },
                        { id: 'minimal', label: 'Minimal', hint: 'Compact ghost bar' },
                      ] as const
                    ).map((preset) => (
                      <button
                        key={preset.id}
                        type="button"
                        role="radio"
                        aria-checked={currentHeader.variant === preset.id}
                        className={`builder-header-preset-card${currentHeader.variant === preset.id ? ' is-active' : ''}`}
                        onClick={() => updateHeader({ variant: preset.id })}
                      >
                        <span className={`builder-header-preset-wire is-${preset.id}`} aria-hidden="true">
                          <i className="wire-logo" />
                          <span className="wire-nav"><b /><b /><b /></span>
                          <i className="wire-cta" />
                        </span>
                        <strong>{preset.label}</strong>
                        <small>{preset.hint}</small>
                      </button>
                    ))}
                  </div>

                  <label className="shop-editor-toggle">
                    <span><b>Sticky header</b><small>Stays pinned at top while scrolling</small></span>
                    <input
                      type="checkbox"
                      checked={currentHeader.sticky !== false}
                      onChange={(e) => updateHeader({ sticky: e.target.checked })}
                    />
                  </label>

                  <label className="shop-editor-toggle">
                    <span><b>Show Browse / Search jump</b><small>Quick button to jump to product search</small></span>
                    <input
                      type="checkbox"
                      checked={currentHeader.showSearch !== false}
                      onChange={(e) => updateHeader({ showSearch: e.target.checked })}
                    />
                  </label>

                  <label className="shop-editor-toggle">
                    <span><b>Show &ldquo;All shops&rdquo; link</b><small>Link back to Campus Store directory</small></span>
                    <input
                      type="checkbox"
                      checked={currentHeader.showAllShopsLink !== false}
                      onChange={(e) => updateHeader({ showAllShopsLink: e.target.checked })}
                    />
                  </label>
                </div>

                <div className="shop-editor-property-group">
                  <b>Top announcement strip (above header)</b>
                  <label className="shop-editor-field">
                    Strip text (leave blank to hide)
                    <input
                      maxLength={180}
                      placeholder="e.g. Free Hall Delivery on orders above ₦5,000!"
                      value={currentHeader.announcementText ?? ''}
                      onChange={(e) => updateHeader({ announcementText: e.target.value })}
                    />
                  </label>
                  {currentHeader.announcementText?.trim() ? (
                    <>
                      <label className="shop-editor-color-field">
                        <span className="shop-editor-label-row">Strip background</span>
                        <input
                          type="color"
                          value={currentHeader.announcementBg || theme.accentColor}
                          onChange={(e) => updateHeader({ announcementBg: e.target.value })}
                        />
                        <button type="button" onClick={() => updateHeader({ announcementBg: null })}>Reset</button>
                      </label>
                      <label className="shop-editor-color-field">
                        <span className="shop-editor-label-row">Strip text color</span>
                        <input
                          type="color"
                          value={currentHeader.announcementTextColor || '#FFFFFF'}
                          onChange={(e) => updateHeader({ announcementTextColor: e.target.value })}
                        />
                        <button type="button" onClick={() => updateHeader({ announcementTextColor: null })}>Reset</button>
                      </label>
                    </>
                  ) : null}
                </div>

                <div className="shop-editor-property-group">
                  <b>Navigation links</b>
                  {navPages.length > 0 && (
                    <div className="shop-editor-profile-summary">
                      <b>Automatic store pages ({navPages.length})</b>
                      <small>Managed from the Pages switcher in the top toolbar.</small>
                      {navPages.map((pg) => (
                        <span key={pg.id}>{pg.title}</span>
                      ))}
                    </div>
                  )}

                  {currentHeader.navLinks.map((lnk) => (
                    <div className="shop-editor-footer-link" key={lnk.id}>
                      <label className="shop-editor-field">
                        Label
                        <input
                          maxLength={40}
                          value={lnk.label}
                          onChange={(e) =>
                            updateHeader({
                              navLinks: currentHeader.navLinks.map((n) =>
                                n.id === lnk.id ? { ...n, label: e.target.value } : n,
                              ),
                            })
                          }
                        />
                      </label>
                      <label className="shop-editor-field">
                        URL
                        <input
                          maxLength={300}
                          placeholder="#shopfront-products or /..."
                          value={lnk.url}
                          onChange={(e) =>
                            updateHeader({
                              navLinks: currentHeader.navLinks.map((n) =>
                                n.id === lnk.id ? { ...n, url: e.target.value } : n,
                              ),
                            })
                          }
                        />
                      </label>
                      <button
                        type="button"
                        aria-label="Remove header link"
                        onClick={() =>
                          updateHeader({
                            navLinks: currentHeader.navLinks.filter((n) => n.id !== lnk.id),
                          })
                        }
                      >
                        ×
                      </button>
                    </div>
                  ))}
                  <button
                    type="button"
                    className="shop-editor-add-link"
                    disabled={currentHeader.navLinks.length >= 6}
                    onClick={() =>
                      updateHeader({
                        navLinks: [
                          ...currentHeader.navLinks,
                          { id: generateBlockId('nav'), label: 'Deals', url: '#shopfront-products' },
                        ],
                      })
                    }
                  >
                    ＋ Add custom header link
                  </button>
                </div>
              </>
            ) : (
              <>
                <div className="shop-editor-property-group" style={{ borderTop: 0, paddingTop: 0 }}>
                  <b>Footer layout &amp; colors</b>
                  <label className="shop-editor-field">
                    Footer layout
                    <select
                      value={theme.footer.layout || 'simple'}
                      onChange={(e) =>
                        onUpdateTheme({
                          footer: {
                            ...theme.footer,
                            layout: e.target.value as BuilderThemeConfig['footer']['layout'],
                          },
                        })
                      }
                    >
                      <option value="simple">Simple Single Bar</option>
                      <option value="columns-2">2-Column Editorial Footer</option>
                      <option value="columns-3">3-Column Storefront Footer</option>
                      <option value="columns-4">4-Column Full Directory Footer</option>
                    </select>
                  </label>

                  {(theme.footer.layout && theme.footer.layout !== 'simple') && (
                    <>
                      <label className="shop-editor-field">
                        Footer brand blurb / tagline
                        <textarea
                          rows={2}
                          maxLength={220}
                          placeholder={theme.tagline || 'Short closing message under your shop name'}
                          value={theme.footer.tagline ?? ''}
                          onChange={(e) =>
                            onUpdateTheme({ footer: { ...theme.footer, tagline: e.target.value } })
                          }
                        />
                      </label>
                      <label className="shop-editor-toggle">
                        <span><b>Include Store Pages column</b></span>
                        <input
                          type="checkbox"
                          checked={theme.footer.showPagesNav !== false}
                          onChange={(e) =>
                            onUpdateTheme({ footer: { ...theme.footer, showPagesNav: e.target.checked } })
                          }
                        />
                      </label>
                      <label className="shop-editor-toggle">
                        <span><b>Include Campus Pickup &amp; Hours column</b></span>
                        <input
                          type="checkbox"
                          checked={theme.footer.showHoursSummary !== false}
                          onChange={(e) =>
                            onUpdateTheme({ footer: { ...theme.footer, showHoursSummary: e.target.checked } })
                          }
                        />
                      </label>
                    </>
                  )}

                  <label className="shop-editor-toggle">
                    <span><b>Show synced social channels</b></span>
                    <input
                      type="checkbox"
                      checked={theme.footer.showSocials !== false}
                      onChange={(e) =>
                        onUpdateTheme({ footer: { ...theme.footer, showSocials: e.target.checked } })
                      }
                    />
                  </label>

                  <label className="shop-editor-color-field">
                    <span className="shop-editor-label-row">Footer background</span>
                    <input
                      type="color"
                      value={theme.footer.backgroundColor || theme.surfaceColor}
                      onChange={(e) =>
                        onUpdateTheme({ footer: { ...theme.footer, backgroundColor: e.target.value } })
                      }
                    />
                    <button
                      type="button"
                      onClick={() => onUpdateTheme({ footer: { ...theme.footer, backgroundColor: null } })}
                    >
                      Reset
                    </button>
                  </label>

                  <label className="shop-editor-color-field">
                    <span className="shop-editor-label-row">Footer text color</span>
                    <input
                      type="color"
                      value={theme.footer.textColor || theme.textColor}
                      onChange={(e) =>
                        onUpdateTheme({ footer: { ...theme.footer, textColor: e.target.value } })
                      }
                    />
                    <button
                      type="button"
                      onClick={() => onUpdateTheme({ footer: { ...theme.footer, textColor: null } })}
                    >
                      Reset
                    </button>
                  </label>
                </div>

                {(theme.footer.layout && theme.footer.layout !== 'simple') && (
                  <div className="shop-editor-property-group">
                    <b>Custom footer columns</b>
                    {(theme.footer.columns ?? []).map((col, cIdx) => (
                      <div className="builder-icon-list-editor-card" key={col.id}>
                        <input
                          placeholder="Column heading"
                          value={col.heading}
                          onChange={(e) => {
                            const nextCols = (theme.footer.columns ?? []).map((c, i) =>
                              i === cIdx ? { ...c, heading: e.target.value } : c,
                            );
                            onUpdateTheme({ footer: { ...theme.footer, columns: nextCols } });
                          }}
                        />
                        <textarea
                          rows={2}
                          placeholder="Optional column paragraph"
                          value={col.text}
                          onChange={(e) => {
                            const nextCols = (theme.footer.columns ?? []).map((c, i) =>
                              i === cIdx ? { ...c, text: e.target.value } : c,
                            );
                            onUpdateTheme({ footer: { ...theme.footer, columns: nextCols } });
                          }}
                        />
                        {col.links.map((cl, lIdx) => (
                          <div className="shop-editor-field-pair" key={cl.id}>
                            <input
                              placeholder="Link label"
                              value={cl.label}
                              onChange={(e) => {
                                const nextCols = (theme.footer.columns ?? []).map((c, i) =>
                                  i === cIdx
                                    ? {
                                        ...c,
                                        links: c.links.map((l, j) => (j === lIdx ? { ...l, label: e.target.value } : l)),
                                      }
                                    : c,
                                );
                                onUpdateTheme({ footer: { ...theme.footer, columns: nextCols } });
                              }}
                            />
                            <input
                              placeholder="URL"
                              value={cl.url}
                              onChange={(e) => {
                                const nextCols = (theme.footer.columns ?? []).map((c, i) =>
                                  i === cIdx
                                    ? {
                                        ...c,
                                        links: c.links.map((l, j) => (j === lIdx ? { ...l, url: e.target.value } : l)),
                                      }
                                    : c,
                                );
                                onUpdateTheme({ footer: { ...theme.footer, columns: nextCols } });
                              }}
                            />
                          </div>
                        ))}
                        <div className="shop-editor-field-pair">
                          <button
                            type="button"
                            className="shop-editor-advanced-toggle"
                            onClick={() => {
                              const nextCols: BuilderFooterColumn[] = (theme.footer.columns ?? []).map((c, i) =>
                                i === cIdx
                                  ? {
                                      ...c,
                                      links: [
                                        ...c.links,
                                        { id: generateBlockId('flk'), label: 'Catalog', url: '#shopfront-products' },
                                      ],
                                    }
                                  : c,
                              );
                              onUpdateTheme({ footer: { ...theme.footer, columns: nextCols } });
                            }}
                          >
                            ＋ Add link
                          </button>
                          <button
                            type="button"
                            className="shop-editor-danger-button"
                            onClick={() => {
                              const nextCols = (theme.footer.columns ?? []).filter((_, i) => i !== cIdx);
                              onUpdateTheme({ footer: { ...theme.footer, columns: nextCols } });
                            }}
                          >
                            Remove column
                          </button>
                        </div>
                      </div>
                    ))}
                    <button
                      type="button"
                      className="shop-editor-advanced-toggle"
                      disabled={(theme.footer.columns ?? []).length >= 3}
                      onClick={() =>
                        onUpdateTheme({
                          footer: {
                            ...theme.footer,
                            columns: [
                              ...(theme.footer.columns ?? []),
                              {
                                id: generateBlockId('fcol'),
                                heading: 'Quick Links',
                                text: '',
                                links: [{ id: generateBlockId('flk'), label: 'Shop Deals', url: '#shopfront-products' }],
                              },
                            ],
                          },
                        })
                      }
                    >
                      ＋ Add custom footer column
                    </button>
                  </div>
                )}

                <label className="shop-editor-field">
                  Copyright line
                  <input
                    maxLength={180}
                    value={theme.footer.copyrightText}
                    placeholder={`© ${new Date().getFullYear()} Campus Store`}
                    onChange={(e) =>
                      onUpdateTheme({ footer: { ...theme.footer, copyrightText: e.target.value } })
                    }
                  />
                </label>

                {socialProfiles.filter((s) => s.url).length > 0 && (
                  <div className="shop-editor-profile-summary">
                    <b>Synced social channels</b>
                    <small>Automatically linked from your shop settings.</small>
                    {socialProfiles.filter((s) => s.url).map((p) => (
                      <span key={p.id}>{p.label}</span>
                    ))}
                  </div>
                )}

                <div className="shop-editor-property-group">
                  <b>Bottom bar links</b>
                  {theme.footer.links.map((link) => (
                    <div className="shop-editor-footer-link" key={link.id}>
                      <label className="shop-editor-field">
                        Type
                        <select
                          value={link.type}
                          onChange={(e) =>
                            onUpdateTheme({
                              footer: {
                                ...theme.footer,
                                links: theme.footer.links.map((l) =>
                                  l.id === link.id ? { ...l, type: e.target.value as BuilderFooterLink['type'] } : l,
                                ),
                              },
                            })
                          }
                        >
                          <option value="custom">Link</option>
                          <option value="policy">Policy</option>
                          <option value="social">Social</option>
                        </select>
                      </label>
                      <label className="shop-editor-field">
                        Label
                        <input
                          maxLength={60}
                          value={link.label}
                          onChange={(e) =>
                            onUpdateTheme({
                              footer: {
                                ...theme.footer,
                                links: theme.footer.links.map((l) => (l.id === link.id ? { ...l, label: e.target.value } : l)),
                              },
                            })
                          }
                        />
                      </label>
                      <label className="shop-editor-field">
                        URL
                        <input
                          maxLength={300}
                          value={link.url}
                          placeholder="/explore or https://..."
                          onChange={(e) =>
                            onUpdateTheme({
                              footer: {
                                ...theme.footer,
                                links: theme.footer.links.map((l) => (l.id === link.id ? { ...l, url: e.target.value } : l)),
                              },
                            })
                          }
                        />
                      </label>
                      <button
                        type="button"
                        aria-label="Remove footer link"
                        onClick={() =>
                          onUpdateTheme({
                            footer: {
                              ...theme.footer,
                              links: theme.footer.links.filter((l) => l.id !== link.id),
                            },
                          })
                        }
                      >
                        ×
                      </button>
                    </div>
                  ))}
                  <button
                    type="button"
                    className="shop-editor-add-link"
                    onClick={() =>
                      onUpdateTheme({
                        footer: {
                          ...theme.footer,
                          links: [
                            ...theme.footer.links,
                            { id: generateBlockId('lnk'), type: 'custom', label: 'Explore campus', url: '/explore' },
                          ],
                        },
                      })
                    }
                  >
                    ＋ Add footer link
                  </button>
                </div>
              </>
            )}
          </div>
        );
      })()}
    </div>
  );
}
