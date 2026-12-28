import { useState } from 'react';
import BlockThumbnail from './BlockThumbnail';
import {
  BUILTIN_SECTION_TYPES,
  createBlockByType,
  createColumnsBlock,
  SECTION_PRESETS,
  type BuilderBlockType,
  type BuilderNode,
} from '../../lib/storeBuilderTypes';

interface BlockPaletteProps {
  embedded?: boolean;
  existingRootTypes: BuilderBlockType[];
  targetContainerLabel: string | null;
  onClearTarget?: () => void;
  onInsertBlock: (block: BuilderNode) => void;
  onClose?: () => void;
}

const CONTAINER_ITEMS: { key: string; label: string; desc: string; build: () => BuilderNode }[] = [
  { key: 'section', label: 'Custom Section Band', desc: 'Full-width band with background color, gradient, or image', build: () => createBlockByType('section') },
  { key: 'cols-2', label: '2-Column Equal Grid', desc: 'Responsive 50 / 50 two-column layout', build: () => createColumnsBlock('2-equal') },
  { key: 'cols-60-40', label: '60 / 40 Split Grid', desc: 'Asymmetric feature column + side column', build: () => createColumnsBlock('60-40') },
  { key: 'cols-3', label: '3-Column Grid', desc: 'Three balanced columns that stack on mobile', build: () => createColumnsBlock('3-equal') },
  { key: 'cols-4', label: '4-Column Grid', desc: 'Four compact columns (2 on tablet, 1 on mobile)', build: () => createColumnsBlock('4-equal') },
  { key: 'cols-bento', label: 'Bento 3-Tile Grid', desc: '1 large feature card + 2 stacked tiles', build: () => createColumnsBlock('bento-3') },
  { key: 'stack', label: 'Flex Stack', desc: 'Row or vertical flex group with alignment & gap', build: () => createBlockByType('stack') },
  { key: 'card', label: 'Content Card', desc: 'Elevated card box holding headings, badges, images, or buttons', build: () => createBlockByType('card') },
  { key: 'tabs', label: 'Interactive Tabs', desc: 'Switchable tabbed panels for info, sizing, or delivery', build: () => createBlockByType('tabs') },
  { key: 'accordion', label: 'Accordion / FAQ', desc: 'Collapsible Q&A items buyers can expand', build: () => createBlockByType('accordion') },
  { key: 'button_group', label: 'Button Row', desc: 'Side-by-side primary and secondary action buttons', build: () => createBlockByType('button_group') },
];

const CONTENT_ITEMS: { type: BuilderBlockType; label: string; desc: string }[] = [
  { type: 'heading', label: 'Heading', desc: 'H1 - H4 display title with inline canvas editing' },
  { type: 'text', label: 'Rich Copy', desc: 'Paragraphs, bold/italic emphasis, and bullet lists' },
  { type: 'button', label: 'Action Button', desc: 'Primary, outline, soft, or ghost link button' },
  { type: 'image', label: 'Image Frame', desc: 'Media Library photo with aspect ratio & focal point' },
  { type: 'badge', label: 'Kicker Badge', desc: 'Uppercase pill or eyebrow accent label' },
  { type: 'callout', label: 'Callout Banner', desc: 'Highlighted offer box with heading, copy, and CTA' },
  { type: 'icon_list', label: 'Feature / Icon List', desc: 'Clean perks list with icons, titles, and descriptions' },
  { type: 'divider', label: 'Divider Line', desc: 'Solid, dashed, dotted, or gradient separator' },
  { type: 'spacer', label: 'Vertical Spacer', desc: 'Adjustable breathing room with canvas resize handle' },
];

const COMMERCE_ITEMS: { type: BuilderBlockType; label: string; desc: string }[] = [
  { type: 'hero_carousel', label: 'Smart Query Hero Carousel', desc: 'Dynamic 1-5 slide hero prioritizing % OFF discounts (or custom slides)' },
  { type: 'product_showcase', label: 'Smart Product Carousel', desc: 'Auto-curated horizontal carousel or grid (Discounts, Newest, Subcategory)' },
  { type: 'product_spotlight', label: 'Single Product Spotlight', desc: 'Editorial feature card with live price, discount & Add to Cart' },
  { type: 'menu_board', label: 'Food & Service Menu Board', desc: 'Compact 2-column menu with thumbnails, prep/duration tags & quick-add' },
  { type: 'category_tiles', label: 'Category & Collection Tiles', desc: 'Visual subcategory tiles that filter your catalog on click' },
  { type: 'flash_countdown', label: 'Flash Sale Countdown', desc: 'Live ticking Days/Hours/Mins/Secs timer tied to active promos' },
  { type: 'coupon_bar', label: 'Click-to-Copy Coupon Strip', desc: 'Pulls active store voucher codes with 1-tap copy for checkout' },
  { type: 'reviews_showcase', label: 'Verified Reviews Block', desc: 'Buyer star ratings & reviews as a swipeable carousel or grid' },
  { type: 'lookbook_gallery', label: 'Lookbook Gallery & Lightbox', desc: 'Multi-photo grid or carousel with click-to-zoom lightbox' },
  { type: 'before_after', label: 'Before / After Image Slider', desc: 'Interactive drag comparison slider for transformations & services' },
  { type: 'marquee', label: 'Scrolling Marquee Ticker', desc: 'Continuous announcement strip for drops, delivery & perks' },
  { type: 'trust_bar', label: 'Trust & Campus Stats Bar', desc: '4-badge strip highlighting verification, delivery & secure checkout' },
];

const STOREFRONT_ITEMS: { type: BuilderBlockType; label: string; desc: string }[] = [
  { type: 'hero', label: 'Shop Hero Banner', desc: 'Cover banner, shop logo, bio, and action buttons' },
  { type: 'announcement', label: 'Announcement Strip', desc: 'Top notice, flash deal, or availability update' },
  { type: 'shop_details', label: 'Shop Quick Facts', desc: 'Live open status, pickup, delivery, and prep time' },
  { type: 'catalog', label: 'Product Catalog', desc: 'Live searchable, filterable product grid & cart actions' },
  { type: 'contact', label: 'Contact Channels', desc: 'WhatsApp, Telegram, Instagram, and Snapchat links' },
  { type: 'campus_details', label: 'Campus & Delivery', desc: 'Campus zone, pickup spot, and delivery fee list' },
  { type: 'hours', label: 'Opening Hours', desc: 'Weekly schedule with live Open / Closed badge' },
  { type: 'policies', label: 'Order Policies', desc: 'Return policy and buyer order instructions' },
  { type: 'call_to_action', label: 'Closing Call to Action', desc: 'Bottom banner with link button' },
];

export default function BlockPalette({
  embedded = false,
  existingRootTypes,
  targetContainerLabel,
  onClearTarget,
  onInsertBlock,
  onClose,
}: BlockPaletteProps) {
  const [search, setSearch] = useState('');
  const [tab, setTab] = useState<'commerce' | 'presets' | 'layout' | 'content' | 'storefront'>('commerce');

  const q = search.trim().toLowerCase();
  const matches = (label: string, desc: string) =>
    !q || label.toLowerCase().includes(q) || desc.toLowerCase().includes(q);

  const handleInsert = (block: BuilderNode) => {
    onInsertBlock(block);
    if (!embedded) onClose?.();
  };

  const innerContent = (
    <>
      {embedded && targetContainerLabel && (
        <div className="builder-insert-target-pill">
          <span>
            Inserting into <b>{targetContainerLabel}</b>
          </span>
          {onClearTarget && (
            <button type="button" onClick={onClearTarget} aria-label="Insert at page level instead" title="Insert at page level instead">
              ×
            </button>
          )}
        </div>
      )}

      <div className={embedded ? 'builder-rail-search' : 'builder-palette-search'}>
        <input
          type="search"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Search carousels, grids, FAQ, buttons..."
          autoFocus={!embedded}
        />
      </div>

      {!q && (
        <div className={embedded ? 'builder-rail-tabs' : 'builder-palette-tabs'} role="tablist">
          <button type="button" className={tab === 'commerce' ? 'is-active' : ''} onClick={() => setTab('commerce')}>
            Commerce
          </button>
          <button type="button" className={tab === 'presets' ? 'is-active' : ''} onClick={() => setTab('presets')}>
            Presets
          </button>
          <button type="button" className={tab === 'layout' ? 'is-active' : ''} onClick={() => setTab('layout')}>
            Grids
          </button>
          <button type="button" className={tab === 'content' ? 'is-active' : ''} onClick={() => setTab('content')}>
            Content
          </button>
          <button type="button" className={tab === 'storefront' ? 'is-active' : ''} onClick={() => setTab('storefront')}>
            Shop
          </button>
        </div>
      )}

      <div className={embedded ? 'builder-rail-panel-scroll' : 'builder-palette-body'}>
        {(q || tab === 'commerce') && (
          <div className="builder-palette-group">
            {q && <h4>Smart Carousels, Commerce &amp; Media</h4>}
            <div className={embedded ? 'builder-palette-grid builder-palette-grid--rail' : 'builder-palette-grid'}>
              {COMMERCE_ITEMS.filter((item) => matches(item.label, item.desc)).map((item) => (
                <button
                  key={item.type}
                  type="button"
                  className="builder-palette-card is-preset"
                  onClick={() => handleInsert(createBlockByType(item.type))}
                >
                  <BlockThumbnail id={item.type} />
                  <strong>{item.label}</strong>
                  <small>{item.desc}</small>
                </button>
              ))}
            </div>
          </div>
        )}
        {(q || tab === 'presets') && (
          <div className="builder-palette-group">
            {q && <h4>Ready-to-Use Section Presets</h4>}
            <div className={embedded ? 'builder-palette-grid builder-palette-grid--rail' : 'builder-palette-grid'}>
              {SECTION_PRESETS.filter((p) => matches(p.label, p.description)).map((preset) => (
                <button
                  key={preset.key}
                  type="button"
                  className="builder-palette-card is-preset"
                  onClick={() => handleInsert(preset.build())}
                >
                  <BlockThumbnail id={preset.key} />
                  <strong>{preset.label}</strong>
                  <small>{preset.description}</small>
                </button>
              ))}
            </div>
          </div>
        )}

        {(q || tab === 'layout') && (
          <div className="builder-palette-group">
            {q && <h4>Layout Containers &amp; Multi-Column Grids</h4>}
            <div className={embedded ? 'builder-palette-grid builder-palette-grid--rail' : 'builder-palette-grid'}>
              {CONTAINER_ITEMS.filter((item) => matches(item.label, item.desc)).map((item) => (
                <button
                  key={item.key}
                  type="button"
                  className="builder-palette-card"
                  onClick={() => handleInsert(item.build())}
                >
                  <BlockThumbnail id={item.key} />
                  <strong>{item.label}</strong>
                  <small>{item.desc}</small>
                </button>
              ))}
            </div>
          </div>
        )}

        {(q || tab === 'content') && (
          <div className="builder-palette-group">
            {q && <h4>Content &amp; Media Blocks</h4>}
            <div className={embedded ? 'builder-palette-grid builder-palette-grid--rail' : 'builder-palette-grid'}>
              {CONTENT_ITEMS.filter((item) => matches(item.label, item.desc)).map((item) => (
                <button
                  key={item.type}
                  type="button"
                  className="builder-palette-card"
                  onClick={() => handleInsert(createBlockByType(item.type))}
                >
                  <BlockThumbnail id={item.type} />
                  <strong>{item.label}</strong>
                  <small>{item.desc}</small>
                </button>
              ))}
            </div>
          </div>
        )}

        {(q || tab === 'storefront') && (
          <div className="builder-palette-group">
            {q && <h4>Live Storefront Sections</h4>}
            <div className={embedded ? 'builder-palette-grid builder-palette-grid--rail' : 'builder-palette-grid'}>
              {STOREFRONT_ITEMS.filter((item) => matches(item.label, item.desc)).map((item) => {
                const alreadyAdded =
                  (BUILTIN_SECTION_TYPES as string[]).includes(item.type)
                  && item.type !== 'catalog'
                  && existingRootTypes.includes(item.type);
                return (
                  <button
                    key={item.type}
                    type="button"
                    className="builder-palette-card"
                    disabled={alreadyAdded}
                    onClick={() => handleInsert(createBlockByType(item.type))}
                  >
                    <BlockThumbnail id={item.type} />
                    <strong>{item.label}</strong>
                    <small>{alreadyAdded ? 'Already on this page' : item.desc}</small>
                  </button>
                );
              })}
            </div>
          </div>
        )}
      </div>
    </>
  );

  if (embedded) {
    return <div className="builder-studio-embedded-view">{innerContent}</div>;
  }

  return (
    <div className="builder-palette-modal-backdrop" onClick={onClose}>
      <div
        className="builder-palette-modal"
        role="dialog"
        aria-modal="true"
        aria-label="Add block or section"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="builder-palette-head">
          <div>
            <small>BLOCK &amp; SECTION LIBRARY</small>
            <h3>{targetContainerLabel ? `Insert into "${targetContainerLabel}"` : 'Add to storefront'}</h3>
          </div>
          <button type="button" className="builder-modal-close" aria-label="Close block library" onClick={onClose}>
            ×
          </button>
        </div>
        {innerContent}
      </div>
    </div>
  );
}
