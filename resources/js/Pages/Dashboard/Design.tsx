import { useEffect, useRef, useState } from 'react';
import type { CSSProperties, FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';
import type { ActiveAdminStore, AdminStore } from '../../Components/AdminLayout';
import StyleInfoTip from '../../Components/StyleInfoTip';
import ContrastGuardrail from '../../Components/ContrastGuardrail';
import type { ElementAppearance } from '../../lib/storefrontElements';

type SectionType = 'hero' | 'announcement' | 'shop_details' | 'catalog' | 'contact' | 'campus_details' | 'hours' | 'policies' | 'call_to_action' | 'custom';
type SectionContent = Record<string, string | null> & { imagePath?: string | null; imageUrl?: string | null };
type SectionStyle = { layout: 'default' | 'wide' | 'split' | 'card'; alignment: 'left' | 'center' | 'right'; spacing: 'compact' | 'normal' | 'spacious'; backgroundColor: string | null; surfaceColor: string | null; textColor: string | null; accentColor: string | null; borderColor: string | null };
type LayoutSection = { id: string; type: SectionType; enabled: boolean; content: SectionContent; style: SectionStyle };
type FooterLink = { id: string; type: 'social' | 'policy' | 'custom'; label: string; url: string };
type StyledElement = { target: string; style: Partial<ElementAppearance>; content?: string | null };
type Sticker = { id: string; emoji: string | null; imagePath?: string | null; imageUrl?: string | null; x: number; y: number; size: number; rotation: number };
type LayoutConfig = { version: number; sections: LayoutSection[]; footer: { copyrightText: string; links: FooterLink[] }; elements: StyledElement[]; stickers: Sticker[] };
type ThemeColorKey = 'accent_color' | 'background_color' | 'surface_color' | 'text_color' | 'muted_text_color' | 'border_color';
type NumericAppearanceKey = 'x' | 'y' | 'zIndex' | 'fontSize' | 'width' | 'height' | 'minWidth' | 'maxWidth' | 'minHeight' | 'maxHeight' | 'fontWeight' | 'lineHeight' | 'letterSpacing' | 'wordSpacing' | 'borderRadius' | 'borderWidth' | 'paddingX' | 'paddingY' | 'marginX' | 'marginY' | 'gap' | 'rotation' | 'opacity';
type SelectAppearanceKey = 'fontFamily' | 'textAlign' | 'textTransform' | 'textDecoration' | 'textShadow' | 'borderStyle' | 'boxShadow' | 'overflow' | 'objectFit' | 'display' | 'boxSizing' | 'flexDirection' | 'justifyContent' | 'alignItems' | 'verticalAlign' | 'whiteSpace' | 'wordBreak' | 'textOverflow' | 'filter';
type Inspector = 'element' | 'section' | 'shop' | 'footer';
type DesignData = { tagline: string; bio: string; accent_color: string; background_color: string; surface_color: string; text_color: string; muted_text_color: string; border_color: string; banner_style: string; layout_style: string; announcement_banner: string; logo: File | null; cover_image: File | null; landing_card_image: File | null; layout_config: string; section_images: Record<string, File>; sticker_images: Record<string, File> };
type EditorSnapshot = { layout: LayoutConfig; data: DesignData; previews: Record<string, string> };
type HistoryEntry = { snapshot: EditorSnapshot; signature: string };
type EditorHistory = { past: HistoryEntry[]; future: HistoryEntry[]; present: HistoryEntry | null; lastEditAt: number };

type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  bannerStyles: Record<string, string>;
  layoutStyles: Record<string, string>;
  layout: LayoutConfig;
  socialProfiles: FooterLink[];
  sampleProducts: { name: string; price: number; imageUrl: string | null }[];
  design: { tagline: string | null; bio: string | null; accentColor: string; backgroundColor: string; surfaceColor: string; textColor: string; mutedTextColor: string; borderColor: string; bannerStyle: string; layoutStyle: string; announcementBanner: string | null; logoUrl: string | null; coverImageUrl: string | null; landingCardImageUrl: string | null };
};

const sectionCatalog: { type: SectionType; label: string; description: string }[] = [
  { type: 'hero', label: 'Shop introduction', description: 'Banner, identity and action buttons' },
  { type: 'announcement', label: 'Announcement', description: 'A notice, offer or availability update' },
  { type: 'shop_details', label: 'Shop details', description: 'Status, pickup, delivery and collection time' },
  { type: 'catalog', label: 'Product catalog', description: 'Live products, search and cart actions' },
  { type: 'contact', label: 'Contact seller', description: 'Buyer contact channels' },
  { type: 'campus_details', label: 'Campus details', description: 'Location and fulfillment information' },
  { type: 'hours', label: 'Opening hours', description: 'Availability by day' },
  { type: 'policies', label: 'Order policies', description: 'Returns and buyer instructions' },
  { type: 'call_to_action', label: 'Closing call to action', description: 'A final marketplace link' },
  { type: 'custom', label: 'Custom content', description: 'Text, image and optional button' },
];
const elementCatalog: { type: 'heading' | 'text' | 'button' | 'image' | 'callout' | 'divider' | 'spacer'; label: string; description: string }[] = [
  { type: 'heading', label: 'Heading', description: 'Add a heading to your shop' },
  { type: 'text', label: 'Text', description: 'Add a paragraph of text' },
  { type: 'button', label: 'Button', description: 'Add a link button' },
  { type: 'image', label: 'Image', description: 'Add an image to your shop' },
  { type: 'callout', label: 'Callout', description: 'Add a highlighted message and button' },
  { type: 'divider', label: 'Divider', description: 'Separate content with a line' },
  { type: 'spacer', label: 'Spacer', description: 'Add vertical breathing room' },
];
const sectionTitles = Object.fromEntries(sectionCatalog.map((item) => [item.type, item.label])) as Record<SectionType, string>;
const sectionDisplayLabel = (section: LayoutSection) => section.content.heading || (
  section.id.startsWith('element-text-') ? 'Text element'
    : section.id.startsWith('element-button-') ? 'Button element'
      : section.id.startsWith('element-image-') ? 'Image element'
        : section.id.startsWith('element-callout-') ? 'Callout element'
          : section.id.startsWith('element-divider-') ? 'Divider element'
            : section.id.startsWith('element-spacer-') ? 'Spacer element'
        : sectionTitles[section.type]
);
const addedElementTarget = (sectionId: string) => {
  let hash = 2166136261;
  for (const character of `custom-element-${sectionId}`) {
    hash ^= character.charCodeAt(0);
    hash = Math.imul(hash, 16777619);
  }
  return `dom-${(hash >>> 0).toString(36)}`;
};
const stickerOptions = ['✨', '🎓', '🛍️', '⭐', '💚', '🍔', '📦', '☕', '📚', '🎉', '🧸', '🛒'];
const elementLabels: Record<string, string> = {
  'header:brand': 'Shop header', 'hero:eyebrow': 'Hero label', 'hero:heading': 'Shop heading', 'hero:description': 'Shop description', 'hero:tagline': 'Shop tagline', 'hero:bio': 'About the shop', 'hero:logo': 'Shop logo',
  'hero:primary-button': 'Browse button', 'hero:secondary-button': 'Contact button', 'announcement:text': 'Announcement', 'shop-details:card': 'Shop details card',
  'catalog:eyebrow': 'Catalog label', 'catalog:heading': 'Catalog heading', 'catalog:description': 'Catalog description', 'catalog:product-card': 'Product card',
  'catalog:product-image': 'Product image', 'catalog:product-category': 'Product category', 'catalog:product-description': 'Product description', 'catalog:product-button': 'Product button',
  'catalog:product-name': 'Product name', 'catalog:product-price': 'Product price', 'contact:eyebrow': 'Contact label', 'contact:heading': 'Contact heading',
  'contact:description': 'Contact description', 'campus-details:eyebrow': 'Campus label', 'campus-details:heading': 'Campus heading', 'hours:eyebrow': 'Hours label',
  'hours:heading': 'Hours heading', 'policies:eyebrow': 'Policies label', 'policies:heading': 'Policies heading', 'call-to-action:eyebrow': 'Closing label',
  'call-to-action:heading': 'Closing heading', 'call-to-action:description': 'Closing description', 'call-to-action:button': 'Closing button',
  'custom:eyebrow': 'Custom label', 'custom:heading': 'Custom heading', 'custom:description': 'Custom text', 'custom:image': 'Custom image',
  'custom:button': 'Custom button', 'footer:brand': 'Footer brand', 'footer:links': 'Footer links', 'footer:copyright': 'Copyright line',
};
const numericAppearanceFields: { key: NumericAppearanceKey; label: string; min: number; max: number; step?: number; help: string }[] = [
  { key: 'width', label: 'Width (px)', min: 1, max: 2000, help: 'Sets a fixed width for this element in pixels. Leave blank to keep the theme default.' },
  { key: 'height', label: 'Height (px)', min: 1, max: 2000, help: 'Sets a fixed height for this element in pixels. Leave blank to keep the theme default.' },
  { key: 'minWidth', label: 'Minimum width (px)', min: 1, max: 2000, help: 'Prevents this element from shrinking narrower than this width in pixels.' },
  { key: 'maxWidth', label: 'Maximum width (px)', min: 1, max: 2000, help: 'Prevents this element from growing wider than this width in pixels.' },
  { key: 'minHeight', label: 'Minimum height (px)', min: 1, max: 2000, help: 'Sets the shortest height this element can have in pixels.' },
  { key: 'maxHeight', label: 'Maximum height (px)', min: 1, max: 2000, help: 'Caps how tall this element can grow in pixels.' },
  { key: 'fontSize', label: 'Font size (px)', min: 8, max: 160, help: 'Controls how large the text appears in pixels.' },
  { key: 'fontWeight', label: 'Font weight', min: 300, max: 900, step: 100, help: 'Adjusts text thickness from light (300) to extra-bold (900).' },
  { key: 'lineHeight', label: 'Line height', min: 0.8, max: 3.5, step: 0.1, help: 'Sets vertical space between lines of text. For example, 1.5 means 150% of the font size.' },
  { key: 'letterSpacing', label: 'Letter spacing (px)', min: -5, max: 30, step: 0.5, help: 'Adjusts horizontal space between individual letters. Negative values tighten spacing.' },
  { key: 'wordSpacing', label: 'Word spacing (px)', min: -5, max: 50, step: 0.5, help: 'Adjusts horizontal space between words in a line of text.' },
  { key: 'borderRadius', label: 'Corner radius (px)', min: 0, max: 120, help: 'Rounds the corners of this element. Higher values create pill or circular shapes.' },
  { key: 'borderWidth', label: 'Border width (px)', min: 0, max: 20, help: 'Sets border thickness in pixels. Pair with a Border style other than None to make it visible.' },
  { key: 'paddingX', label: 'Horizontal padding (px)', min: 0, max: 160, help: 'Adds inner breathing room between the content and the left/right edges.' },
  { key: 'paddingY', label: 'Vertical padding (px)', min: 0, max: 160, help: 'Adds inner breathing room between the content and the top/bottom edges.' },
  { key: 'marginX', label: 'Horizontal margin (px)', min: 0, max: 160, help: 'Adds outer spacing to the left and right sides outside the element border.' },
  { key: 'marginY', label: 'Vertical margin (px)', min: 0, max: 160, help: 'Adds outer spacing above and below the element outside its border.' },
  { key: 'gap', label: 'Child gap (px)', min: 0, max: 120, help: 'Sets even spacing between child items inside a Flex or Grid container.' },
  { key: 'rotation', label: 'Rotation (degrees)', min: -180, max: 180, help: 'Tilts the element clockwise (positive) or counter-clockwise (negative) in degrees.' },
];
const appearanceChoices: { key: SelectAppearanceKey; label: string; options: [string, string][]; help: string }[] = [
  { key: 'fontFamily', label: 'Font family', options: [['', 'Theme font'], ['Inter, sans-serif', 'Inter'], ['Arial, sans-serif', 'Arial'], ['Georgia, serif', 'Georgia'], ['system-ui, sans-serif', 'System']], help: 'Chooses the typeface for text inside this element, or inherits your theme font.' },
  { key: 'textAlign', label: 'Text alignment', options: [['left', 'Left'], ['center', 'Center'], ['right', 'Right'], ['justify', 'Justified']], help: 'Aligns lines of text to the left, center, right, or stretched across both edges.' },
  { key: 'textTransform', label: 'Text case', options: [['none', 'Original'], ['uppercase', 'Uppercase'], ['lowercase', 'Lowercase'], ['capitalize', 'Capitalize']], help: 'Changes letter casing automatically without rewriting the underlying text.' },
  { key: 'textDecoration', label: 'Text decoration', options: [['none', 'None'], ['underline', 'Underline'], ['line-through', 'Strike through']], help: 'Adds an underline or strikethrough line across the text.' },
  { key: 'textShadow', label: 'Text shadow', options: [['none', 'None'], ['soft', 'Soft'], ['strong', 'Strong']], help: 'Adds a subtle or strong drop shadow behind text to improve contrast on images.' },
  { key: 'borderStyle', label: 'Border style', options: [['none', 'None'], ['solid', 'Solid'], ['dashed', 'Dashed'], ['dotted', 'Dotted'], ['double', 'Double']], help: 'Selects the line pattern drawn around the border (Solid, Dashed, Dotted, or Double).' },
  { key: 'boxShadow', label: 'Box shadow', options: [['none', 'None'], ['soft', 'Soft'], ['medium', 'Medium'], ['strong', 'Strong']], help: 'Adds depth beneath the element using a soft, medium, or strong drop shadow.' },
  { key: 'overflow', label: 'Overflow', options: [['visible', 'Visible'], ['hidden', 'Hidden'], ['auto', 'Auto scroll'], ['scroll', 'Scroll']], help: 'Controls what happens when content is larger than the element box: spill out, clip, or scroll.' },
  { key: 'objectFit', label: 'Image fit', options: [['cover', 'Cover'], ['contain', 'Contain'], ['fill', 'Fill'], ['none', 'Original size']], help: 'Controls how an image fills fixed dimensions. Cover fills and crops; Contain fits the whole image.' },
  { key: 'display', label: 'Display', options: [['block', 'Block'], ['inline-block', 'Inline block'], ['flex', 'Flex'], ['grid', 'Grid']], help: 'Sets the layout mode: Block stacks vertically, Inline block sits inline, Flex and Grid arrange children.' },
  { key: 'boxSizing', label: 'Box sizing', options: [['border-box', 'Border box'], ['content-box', 'Content box']], help: 'Border box keeps padding and borders inside width/height; Content box adds them outside.' },
  { key: 'flexDirection', label: 'Flex direction', options: [['row', 'Row'], ['column', 'Column'], ['row-reverse', 'Row reverse'], ['column-reverse', 'Column reverse']], help: 'Sets whether children inside a Flex container line up horizontally (row) or vertically (column).' },
  { key: 'justifyContent', label: 'Justify content', options: [['flex-start', 'Start'], ['center', 'Center'], ['flex-end', 'End'], ['space-between', 'Space between'], ['space-around', 'Space around'], ['space-evenly', 'Space evenly']], help: 'Distributes child items along the main axis of a Flex or Grid container.' },
  { key: 'alignItems', label: 'Align items', options: [['stretch', 'Stretch'], ['flex-start', 'Start'], ['center', 'Center'], ['flex-end', 'End'], ['baseline', 'Baseline']], help: 'Aligns child items along the cross axis (perpendicular to direction) inside Flex or Grid.' },
  { key: 'verticalAlign', label: 'Vertical alignment', options: [['baseline', 'Baseline'], ['top', 'Top'], ['middle', 'Middle'], ['bottom', 'Bottom']], help: 'Aligns inline elements vertically relative to surrounding text.' },
  { key: 'whiteSpace', label: 'White space', options: [['normal', 'Normal'], ['nowrap', 'No wrap'], ['pre-wrap', 'Preserve and wrap'], ['pre', 'Preserve']], help: 'Controls line wrapping and whether extra spaces or line breaks are preserved.' },
  { key: 'wordBreak', label: 'Word breaking', options: [['normal', 'Normal'], ['break-word', 'Break long words'], ['keep-all', 'Keep words together']], help: 'Controls whether very long words can split onto a new line to avoid overflow.' },
  { key: 'textOverflow', label: 'Text overflow', options: [['clip', 'Clip'], ['ellipsis', 'Ellipsis']], help: 'Controls whether overflowing single-line text is cut off or ends with “…” (Ellipsis).' },
  { key: 'filter', label: 'Visual filter', options: [['none', 'None'], ['bright', 'Bright'], ['muted', 'Muted'], ['grayscale', 'Grayscale']], help: 'Applies a visual effect to this element (brighter, muted colors, or black and white).' },
];
const sectionStyleHelp: Record<'layout' | 'alignment' | 'spacing' | 'backgroundColor' | 'surfaceColor' | 'textColor' | 'accentColor' | 'borderColor', string> = {
  layout: 'Chooses the section framing: Standard width, Wide, Split two-column (custom sections), or Framed card.',
  alignment: 'Aligns headings, text, and inline elements inside this section left, center, or right.',
  spacing: 'Controls the vertical breathing room above and below this section (Compact, Standard, or Spacious).',
  backgroundColor: 'Fills the background across the full section band, overriding the page background.',
  surfaceColor: 'Sets the fill color of cards and inner panels inside this section.',
  textColor: 'Overrides the default text color for content inside this section.',
  accentColor: 'Overrides the highlight color used for buttons, badges, and active accents in this section.',
  borderColor: 'Sets the color of borders and divider lines inside this section.',
};
const shopStyleHelp: Record<'banner_style' | 'layout_style' | ThemeColorKey, string> = {
  banner_style: 'Chooses the visual layout and header presentation for your shop banner.',
  layout_style: 'Chooses how product cards are arranged and framed across your catalog grid.',
  accent_color: 'Primary highlight color for buttons, links, active chips, and badges across your shop.',
  background_color: 'Default background color behind the entire storefront page.',
  surface_color: 'Default fill color for product cards, info panels, and elevated boxes.',
  text_color: 'Primary color used for headings, product titles, and body copy.',
  muted_text_color: 'Softer color used for captions, secondary labels, and helper notes.',
  border_color: 'Default color for card outlines, form inputs, and section dividers.',
};
const sampleContentDefaults: Record<string, string> = {
  'catalog:sample-name-1': 'Sample campus essential', 'catalog:sample-name-2': 'Everyday favourite', 'catalog:sample-name-3': 'Made for campus',
  'catalog:sample-description-1': 'A preview product. Add real products to replace this card.', 'catalog:sample-description-2': 'Use these cards to preview the way your catalog can look.', 'catalog:sample-description-3': 'Customize the card, image, text and price styling in the editor.',
  'catalog:sample-price-1': '₦4,500', 'catalog:sample-price-2': '₦7,200', 'catalog:sample-price-3': '₦3,000',
  'catalog:sample-category-1': 'Products', 'catalog:sample-category-2': 'Products', 'catalog:sample-category-3': 'Products',
  'catalog:sample-button-1': 'Add to cart', 'catalog:sample-button-2': 'Add to cart', 'catalog:sample-button-3': 'Add to cart',
};
const fieldsBySection: Record<SectionType, { key: string; label: string; multiline?: boolean; placeholder?: string }[]> = {
  hero: [{ key: 'eyebrow', label: 'Banner label' }, { key: 'heading', label: 'Shop heading' }, { key: 'primaryButtonLabel', label: 'Browse button label' }, { key: 'secondaryButtonLabel', label: 'Contact button label' }],
  announcement: [{ key: 'text', label: 'Announcement', multiline: true }],
  shop_details: [{ key: 'heading', label: 'Optional heading' }],
  catalog: [{ key: 'eyebrow', label: 'Small label' }, { key: 'heading', label: 'Section heading' }, { key: 'description', label: 'Description', multiline: true }],
  contact: [{ key: 'eyebrow', label: 'Small label' }, { key: 'heading', label: 'Section heading' }, { key: 'description', label: 'Description', multiline: true }],
  campus_details: [{ key: 'eyebrow', label: 'Small label' }, { key: 'heading', label: 'Section heading' }],
  hours: [{ key: 'eyebrow', label: 'Small label' }, { key: 'heading', label: 'Section heading' }],
  policies: [{ key: 'eyebrow', label: 'Small label' }, { key: 'heading', label: 'Section heading' }],
  call_to_action: [{ key: 'eyebrow', label: 'Small label' }, { key: 'heading', label: 'Section heading' }, { key: 'description', label: 'Description', multiline: true }, { key: 'buttonLabel', label: 'Button label' }, { key: 'buttonUrl', label: 'Button URL' }],
  custom: [{ key: 'eyebrow', label: 'Small label' }, { key: 'heading', label: 'Heading' }, { key: 'description', label: 'Formatted text', multiline: true, placeholder: 'Write paragraphs separated by a blank line.' }, { key: 'buttonLabel', label: 'Optional button label' }, { key: 'buttonUrl', label: 'Button URL', placeholder: 'https://example.com or /page' }],
};
const blankSectionStyle = (): SectionStyle => ({ layout: 'default', alignment: 'left', spacing: 'normal', backgroundColor: null, surfaceColor: null, textColor: null, accentColor: null, borderColor: null });
const blankElementStyle = (): ElementAppearance => ({
  color: null, backgroundColor: null, borderColor: null, fontSize: null, borderRadius: null, paddingX: null, paddingY: null, opacity: null,
  position: 'flow', x: null, y: null, zIndex: null, width: null, height: null, minWidth: null, maxWidth: null, minHeight: null, maxHeight: null,
  fontFamily: null, fontWeight: null, lineHeight: null, letterSpacing: null, wordSpacing: null, textAlign: null, textTransform: null, textDecoration: null, textShadow: null,
  borderWidth: null, borderStyle: null, boxShadow: null, marginX: null, marginY: null, gap: null, rotation: null, overflow: null, objectFit: null, display: null, boxSizing: null,
  flexDirection: null, justifyContent: null, alignItems: null, verticalAlign: null, whiteSpace: null, wordBreak: null, textOverflow: null, filter: null,
});
const newSection = (type: SectionType, id: string = type): LayoutSection => ({ id, type, enabled: true, content: {}, style: blankSectionStyle() });
const safeLink = (value: string) => value.startsWith('https://') || (value.startsWith('/') && !value.startsWith('//'));
const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value));

export default function Design({ activeStore, bannerStyles, layoutStyles, layout: initialLayout, socialProfiles, design }: Props) {
  const savedLayout: LayoutConfig = { ...initialLayout, elements: initialLayout.elements ?? [], stickers: initialLayout.stickers ?? [] };
  const [layout, setLayout] = useState(savedLayout);
  const [selectedId, setSelectedId] = useState(savedLayout.sections[0]?.id ?? 'hero');
  const [selectedElement, setSelectedElement] = useState<string | null>(null);
  const [selectedStickerId, setSelectedStickerId] = useState<string | null>(null);
  const [inspector, setInspector] = useState<Inspector>('section');
  const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
  const [sectionMenuOpen, setSectionMenuOpen] = useState(false);
  const [elementMenuOpen, setElementMenuOpen] = useState(false);
  const [advancedPropertiesOpen, setAdvancedPropertiesOpen] = useState(false);
  const [stickerMenuOpen, setStickerMenuOpen] = useState(false);
  const [previews, setPreviews] = useState<Record<string, string>>({});
  const [compactStructureOpen, setCompactStructureOpen] = useState(false);
  const [compactPropertiesOpen, setCompactPropertiesOpen] = useState(false);
  const previewFrameRef = useRef<HTMLIFrameElement | null>(null);
  const elementMenuRef = useRef<HTMLDivElement | null>(null);
  const stickerMenuRef = useRef<HTMLDivElement | null>(null);
  const sectionMenuRef = useRef<HTMLDivElement | null>(null);
  const sectionsTriggerRef = useRef<HTMLButtonElement | null>(null);
  const propertiesTriggerRef = useRef<HTMLButtonElement | null>(null);
  const wasCompactStructureOpenRef = useRef(false);
  const wasCompactPropertiesOpenRef = useRef(false);
  const form = useForm<DesignData>({
    tagline: design.tagline ?? '', bio: design.bio ?? '', accent_color: design.accentColor, background_color: design.backgroundColor,
    surface_color: design.surfaceColor, text_color: design.textColor, muted_text_color: design.mutedTextColor, border_color: design.borderColor,
    banner_style: design.bannerStyle, layout_style: design.layoutStyle, announcement_banner: design.announcementBanner ?? '',
    logo: null, cover_image: null, landing_card_image: null, layout_config: JSON.stringify(savedLayout), section_images: {}, sticker_images: {},
  });
  const [historyAvailability, setHistoryAvailability] = useState({ canUndo: false, canRedo: false });
  const historyRef = useRef<EditorHistory>({ past: [], future: [], present: null, lastEditAt: 0 });
  const previewUrlsRef = useRef(new Set<string>());
  const selected = layout.sections.find((section) => section.id === selectedId) ?? layout.sections[0];
  const selectedSticker = layout.stickers.find((sticker) => sticker.id === selectedStickerId);
  const selectedElementAppearance = { ...blankElementStyle(), ...layout.elements.find((element) => element.target === selectedElement)?.style };
  const selectedElementContent = selectedElement ? layout.elements.find((element) => element.target === selectedElement)?.content ?? sampleContentDefaults[selectedElement] ?? '' : '';
  const selectedElementContentEditable = selectedElement ? /^catalog:sample-(?:name|description|price|category|button)-[1-3]$/.test(selectedElement) : false;
  const formErrors = form.errors as Record<string, string | undefined>;
  const formErrorList = Object.entries(formErrors).filter(([, message]) => Boolean(message));
  const createPreviewUrl = (file: File) => {
    const url = URL.createObjectURL(file);
    previewUrlsRef.current.add(url);
    return url;
  };
  const fileSignature = (file: File | null | undefined) => file ? `${file.name}:${file.size}:${file.lastModified}` : null;
  const snapshotSignature = (snapshot: EditorSnapshot) => JSON.stringify({
    layout: snapshot.layout,
    data: {
      ...snapshot.data,
      logo: fileSignature(snapshot.data.logo),
      cover_image: fileSignature(snapshot.data.cover_image),
      landing_card_image: fileSignature(snapshot.data.landing_card_image),
      section_images: Object.fromEntries(Object.entries(snapshot.data.section_images).map(([key, file]) => [key, fileSignature(file)])),
      sticker_images: Object.fromEntries(Object.entries(snapshot.data.sticker_images).map(([key, file]) => [key, fileSignature(file)])),
    },
    previews: snapshot.previews,
  });
  const captureSnapshot = (): EditorSnapshot => ({
    layout: JSON.parse(JSON.stringify(layout)) as LayoutConfig,
    data: { ...form.data, section_images: { ...form.data.section_images }, sticker_images: { ...form.data.sticker_images } },
    previews: { ...previews },
  });
  const restoreSnapshot = (snapshot: EditorSnapshot) => {
    setLayout(snapshot.layout);
    form.setData(snapshot.data);
    setPreviews(snapshot.previews);
  };
  const undo = () => {
    const history = historyRef.current;
    const previous = history.past[history.past.length - 1];
    if (!previous || !history.present) return;
    historyRef.current = {
      past: history.past.slice(0, -1), future: [history.present, ...history.future], present: previous, lastEditAt: 0,
    };
    restoreSnapshot(previous.snapshot);
    setHistoryAvailability({ canUndo: history.past.length > 1, canRedo: true });
  };
  const redo = () => {
    const history = historyRef.current;
    const next = history.future[0];
    if (!next || !history.present) return;
    const past = [...history.past, history.present].slice(-80);
    historyRef.current = { past, future: history.future.slice(1), present: next, lastEditAt: 0 };
    restoreSnapshot(next.snapshot);
    setHistoryAvailability({ canUndo: true, canRedo: history.future.length > 1 });
  };
  const setLayoutConfig = (next: LayoutConfig) => {
    setLayout(next);
    const persisted = {
      ...next,
      sections: next.sections.map(({ content, ...section }) => {
        const { imageUrl: _imageUrl, ...savedContent } = content;
        return { ...section, content: savedContent };
      }),
      elements: next.elements.map((element) => ({
        target: element.target,
        ...(element.content !== undefined ? { content: element.content } : {}),
        style: Object.fromEntries(Object.entries(element.style).filter(([key, value]) => value !== null && value !== undefined && !(key === 'position' && value === 'flow'))),
      })),
      stickers: next.stickers.map(({ imageUrl: _imageUrl, ...sticker }) => sticker),
    };
    form.setData('layout_config', JSON.stringify(persisted));
  };
  const updateSection = (id: string, update: (section: LayoutSection) => LayoutSection) => setLayoutConfig({ ...layout, sections: layout.sections.map((section) => section.id === id ? update(section) : section) });
  const updateContent = (id: string, key: string, value: string) => updateSection(id, (section) => ({ ...section, content: { ...section.content, [key]: value } }));
  const updateSectionStyle = (id: string, key: keyof SectionStyle, value: string | null) => updateSection(id, (section) => ({ ...section, style: { ...section.style, [key]: value } }));
  const updateElementAppearance = (target: string, changes: Partial<ElementAppearance>) => {
    const current = layout.elements.find((element) => element.target === target)?.style ?? blankElementStyle();
    const style = { ...current, ...changes };
    const elements = layout.elements.some((element) => element.target === target)
      ? layout.elements.map((element) => element.target === target ? { ...element, style } : element)
      : [...layout.elements, { target, style }];
    setLayoutConfig({ ...layout, elements });
  };
  const updateElementContent = (target: string, content: string) => {
    const current = layout.elements.find((element) => element.target === target);
    const nextElement: StyledElement = { target, style: current?.style ?? blankElementStyle(), content };
    const elements = current
      ? layout.elements.map((element) => element.target === target ? nextElement : element)
      : [...layout.elements, nextElement];
    setLayoutConfig({ ...layout, elements });
  };
  const updateElementStyle = (target: string, key: keyof ElementAppearance, value: string | number | null) => updateElementAppearance(target, { [key]: value } as Partial<ElementAppearance>);
  const previewElementGeometry = (target: string) => {
    const document = previewFrameRef.current?.contentDocument;
    const root = document?.querySelector<HTMLElement>('.site-layout');
    const element = [...(document?.querySelectorAll<HTMLElement>('[data-shop-editor-target]') ?? [])].find((item) => item.dataset.shopEditorTarget === target);
    const rootRect = root?.getBoundingClientRect();
    const elementRect = element?.getBoundingClientRect();
    if (!element || !rootRect || !elementRect || !rootRect.width || !rootRect.height) return { x: 50, y: 50, width: 240, height: 56, boxSizing: 'border-box' };
    return {
      x: Math.round(Math.min(100, Math.max(0, (elementRect.left + elementRect.width / 2 - rootRect.left) / rootRect.width * 100)) * 100) / 100,
      y: Math.round(Math.min(100, Math.max(0, (elementRect.top + elementRect.height / 2 - rootRect.top) / rootRect.height * 100)) * 100) / 100,
      width: element.offsetWidth || Math.round(elementRect.width),
      height: element.offsetHeight || Math.round(elementRect.height),
      boxSizing: 'border-box',
    };
  };
  const toggleElementFreePosition = (target: string, free: boolean) => {
    const current = layout.elements.find((element) => element.target === target)?.style ?? blankElementStyle();
    const geometry = previewElementGeometry(target);
    updateElementAppearance(target, free
      ? { position: 'free', ...geometry, zIndex: current.zIndex ?? 20 }
      : { position: 'flow', x: null, y: null, zIndex: null });
  };
  const updateSticker = (id: string, changes: Partial<Sticker>) => setLayoutConfig({ ...layout, stickers: layout.stickers.map((sticker) => sticker.id === id ? { ...sticker, ...changes } : sticker) });
  const addSection = (type: SectionType) => {
    if (layout.sections.length >= 24) return;
    if (type !== 'custom' && layout.sections.some((section) => section.type === type)) return;
    const id = type === 'custom' ? `custom-${Math.random().toString(36).slice(2, 9)}` : type;
    const section = newSection(type, id);
    setLayoutConfig({ ...layout, sections: [...layout.sections, section] });
    setSelectedId(id); setSelectedElement(null); setSelectedStickerId(null); setInspector('section'); setSectionMenuOpen(false); setElementMenuOpen(false); setCompactStructureOpen(false); setAdvancedPropertiesOpen(false);
  };
  const addElement = (type: (typeof elementCatalog)[number]['type']) => {
    if (layout.sections.length >= 24) return;
    const id = `element-${type}-${Math.random().toString(36).slice(2, 9)}`;
    const content: SectionContent = type === 'heading'
      ? { heading: 'New heading' }
      : type === 'text'
        ? { description: 'Add your text here.' }
        : type === 'button'
          ? { buttonLabel: 'Learn more', buttonUrl: '/explore' }
          : type === 'callout'
            ? { eyebrow: 'Featured', heading: 'Your message', description: 'Add more details here.', buttonLabel: 'Learn more', buttonUrl: '/explore' }
          : {};
    const section: LayoutSection = { ...newSection('custom', id), content };
    setLayoutConfig({ ...layout, sections: [...layout.sections, section] });
    setSelectedId(id);
    setSelectedElement(addedElementTarget(id));
    setSelectedStickerId(null);
    setInspector('element');
    setSectionMenuOpen(false);
    setElementMenuOpen(false);
    setCompactStructureOpen(false);
    setAdvancedPropertiesOpen(false);
    if (window.matchMedia('(max-width: 1220px)').matches) setCompactPropertiesOpen(true);
  };
  const removeSection = (id: string) => {
    const section = layout.sections.find((item) => item.id === id);
    if (!section || section.type === 'catalog') return;
    const sections = layout.sections.filter((item) => item.id !== id);
    setLayoutConfig({ ...layout, sections });
    if (selectedId === id) { setSelectedId(sections.find((item) => item.type === 'catalog')?.id ?? sections[0]?.id ?? ''); setSelectedElement(null); }
    if (form.data.section_images[id]) { const files = { ...form.data.section_images }; delete files[id]; form.setData('section_images', files); }
  };
  const moveSection = (id: string, offset: -1 | 1) => {
    const index = layout.sections.findIndex((section) => section.id === id); const target = index + offset;
    if (index < 0 || target < 0 || target >= layout.sections.length) return;
    const sections = [...layout.sections]; [sections[index], sections[target]] = [sections[target], sections[index]];
    setLayoutConfig({ ...layout, sections });
  };
  const addFooterLink = () => setLayoutConfig({ ...layout, footer: { ...layout.footer, links: [...layout.footer.links, { id: `link-${Math.random().toString(36).slice(2, 9)}`, type: 'custom', label: '', url: '' }] } });
  const updateFooterLink = (id: string, key: keyof FooterLink, value: string) => setLayoutConfig({ ...layout, footer: { ...layout.footer, links: layout.footer.links.map((link) => link.id === id ? { ...link, [key]: value } : link) } });
  const removeFooterLink = (id: string) => setLayoutConfig({ ...layout, footer: { ...layout.footer, links: layout.footer.links.filter((link) => link.id !== id) } });
  const updateFilePreview = (key: 'logo' | 'cover_image' | 'landing_card_image', file?: File) => {
    const preview = file ? createPreviewUrl(file) : '';
    setPreviews((current) => ({ ...current, [key]: preview })); form.setData(key, file ?? null);
  };
  const updateSectionImage = (id: string, file?: File) => {
    const preview = file ? createPreviewUrl(file) : '';
    setPreviews((current) => ({ ...current, [id]: preview }));
    const files = { ...form.data.section_images }; if (file) files[id] = file; else delete files[id]; form.setData('section_images', files);
    if (!file) updateSection(id, (section) => ({ ...section, content: { ...section.content, imagePath: null, imageUrl: null } }));
  };
  const addSticker = (emoji: string) => {
    const sticker: Sticker = { id: `sticker-${Math.random().toString(36).slice(2, 10)}`, emoji, imagePath: null, x: 52, y: 28, size: 70, rotation: -8 };
    setLayoutConfig({ ...layout, stickers: [...layout.stickers, sticker] });
    setSelectedStickerId(sticker.id); setSelectedElement(null); setInspector('element'); setStickerMenuOpen(false);
  };
  const addCustomSticker = (file: File) => {
    const id = `custom-sticker-${Math.random().toString(36).slice(2, 9)}`;
    const previewKey = `sticker-image:${id}`;
    const sticker: Sticker = { id, emoji: null, imagePath: null, x: 52, y: 28, size: 100, rotation: 0 };
    const preview = createPreviewUrl(file);
    setPreviews((current) => ({ ...current, [previewKey]: preview }));
    form.setData('sticker_images', { ...form.data.sticker_images, [id]: file });
    setLayoutConfig({ ...layout, stickers: [...layout.stickers, sticker] });
    setSelectedStickerId(id); setSelectedElement(null); setInspector('element'); setStickerMenuOpen(false);
  };
  const removeSticker = (id: string) => {
    const files = { ...form.data.sticker_images }; delete files[id]; form.setData('sticker_images', files);
    setLayoutConfig({ ...layout, stickers: layout.stickers.filter((sticker) => sticker.id !== id) }); setSelectedStickerId(null);
  };
  const elementContentBinding = (target: string): { sectionId?: string; key: string; designField?: 'tagline' | 'bio' } | null => {
    const addedSection = layout.sections.find((item) => item.id === selectedId);
    if (addedSection?.id.startsWith('element-') && addedElementTarget(addedSection.id) === target) {
      if (addedSection.id.startsWith('element-heading-')) return { sectionId: addedSection.id, key: 'heading' };
      if (addedSection.id.startsWith('element-text-')) return { sectionId: addedSection.id, key: 'description' };
      if (addedSection.id.startsWith('element-button-')) return { sectionId: addedSection.id, key: 'buttonLabel' };
      if (addedSection.id.startsWith('element-callout-')) return { sectionId: addedSection.id, key: 'heading' };
    }
    if (target === 'hero:tagline') return { key: 'tagline', designField: 'tagline' };
    if (target === 'hero:bio') return { key: 'bio', designField: 'bio' };
    const [type, field] = target.split(':');
    const key = field === 'heading' || field === 'eyebrow' || field === 'description' ? field
      : field === 'primary-button' ? 'primaryButtonLabel'
        : field === 'secondary-button' ? 'secondaryButtonLabel'
          : field === 'button' ? 'buttonLabel'
            : type === 'announcement' ? 'text' : '';
    if (!key) return null;
    const section = layout.sections.find((item) => item.type === type || (type === 'custom' && item.type === 'custom' && item.id === selectedId));
    return section ? { sectionId: section.id, key } : null;
  };
  const submit = (event: FormEvent) => { event.preventDefault(); form.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/design`, { forceFormData: true, preserveScroll: true }); };
  const globalStyle = {
    '--shopfront-accent': form.data.accent_color, '--shopfront-background': form.data.background_color,
    '--shopfront-surface': form.data.surface_color, '--shopfront-text': form.data.text_color,
    '--shopfront-muted': form.data.muted_text_color, '--shopfront-border': form.data.border_color,
  } as CSSProperties;
  const addableSections = sectionCatalog.filter((item) => item.type === 'custom' || !layout.sections.some((section) => section.type === item.type));
  const currentBinding = selectedElement ? elementContentBinding(selectedElement) : null;
  const currentBindingText = currentBinding?.designField
    ? form.data[currentBinding.designField]
    : currentBinding?.sectionId
      ? layout.sections.find((section) => section.id === currentBinding.sectionId)?.content[currentBinding.key] || ''
      : '';
  const updateCurrentBinding = (value: string) => {
    if (currentBinding?.designField === 'tagline') form.setData('tagline', value);
    else if (currentBinding?.designField === 'bio') form.setData('bio', value);
    else if (currentBinding?.sectionId) updateContent(currentBinding.sectionId, currentBinding.key, value);
  };
  useEffect(() => {
    const snapshot = captureSnapshot();
    const signature = snapshotSignature(snapshot);
    const history = historyRef.current;
    if (!history.present) {
      historyRef.current = { ...history, present: { snapshot, signature } };
      setHistoryAvailability({ canUndo: false, canRedo: false });
      return;
    }
    if (history.present.signature === signature) return;
    const now = Date.now();
    const past = now - history.lastEditAt > 650
      ? [...history.past, history.present].slice(-80)
      : history.past;
    historyRef.current = { past, future: [], present: { snapshot, signature }, lastEditAt: now };
    setHistoryAvailability({ canUndo: past.length > 0, canRedo: false });
  }, [layout, form.data, previews]);
  useEffect(() => () => {
    previewUrlsRef.current.forEach((url) => URL.revokeObjectURL(url));
    previewUrlsRef.current.clear();
  }, []);
  useEffect(() => {
    const handleHistoryShortcut = (event: KeyboardEvent) => {
      if (!(event.ctrlKey || event.metaKey)) return;
      const target = event.target;
      if (target instanceof HTMLElement && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName))) return;
      const key = event.key.toLowerCase();
      if (key === 'z') {
        event.preventDefault();
        if (event.shiftKey) redo(); else undo();
      } else if (key === 'y') {
        event.preventDefault();
        redo();
      }
    };
    window.addEventListener('keydown', handleHistoryShortcut);
    return () => window.removeEventListener('keydown', handleHistoryShortcut);
  }, [undo, redo]);
  const syncLivePreview = () => {
    const frame = previewFrameRef.current?.contentWindow;
    if (!frame || typeof window === 'undefined') return;
    const previewLayout = {
      ...layout,
      sections: layout.sections.map((section) => previews[section.id]
        ? { ...section, content: { ...section.content, imageUrl: previews[section.id] } }
        : section),
      stickers: layout.stickers.map((sticker) => previews[`sticker-image:${sticker.id}`]
        ? { ...sticker, imageUrl: previews[`sticker-image:${sticker.id}`] }
        : sticker),
    };
    frame.postMessage({
      type: 'campus-store-editor:update',
      layout: previewLayout,
      store: {
        tagline: form.data.tagline,
        bio: form.data.bio,
        accentColor: form.data.accent_color,
        backgroundColor: form.data.background_color,
        surfaceColor: form.data.surface_color,
        textColor: form.data.text_color,
        mutedTextColor: form.data.muted_text_color,
        borderColor: form.data.border_color,
        bannerStyle: form.data.banner_style,
        layoutStyle: form.data.layout_style,
        announcementBanner: form.data.announcement_banner,
        logoUrl: previews.logo || design.logoUrl,
        coverImageUrl: previews.cover_image || design.coverImageUrl,
      },
      selection: {
        target: selectedStickerId ? 'sticker' : selectedElement || (inspector === 'section' ? 'section' : null),
        sectionId: selectedId,
        stickerId: selectedStickerId,
      },
    }, window.location.origin);
  };
  useEffect(() => {
    syncLivePreview();
  }, [layout, previews, form.data.tagline, form.data.bio, form.data.accent_color, form.data.background_color, form.data.surface_color, form.data.text_color, form.data.muted_text_color, form.data.border_color, form.data.banner_style, form.data.layout_style, form.data.announcement_banner, selectedId, selectedElement, selectedStickerId, inspector]);
  useEffect(() => {
    const receiveLivePreview = (event: MessageEvent) => {
      if (event.origin !== window.location.origin || event.source !== previewFrameRef.current?.contentWindow) return;
      const message = event.data as { type?: string; target?: string; sectionId?: string; stickerId?: string; layout?: LayoutConfig };
      if (message.type === 'campus-store-editor:layout-change' && message.layout && Array.isArray(message.layout.sections)) {
        setLayoutConfig(message.layout);
        return;
      }
      if (message.type !== 'campus-store-editor:select') return;
      if (message.sectionId) setSelectedId(message.sectionId);
      setCompactStructureOpen(false);
      setAdvancedPropertiesOpen(false);
      if (message.target === 'section') {
        setSelectedElement(null); setSelectedStickerId(null); setInspector('section');
      } else if (message.target === 'sticker' && message.stickerId) {
        setSelectedElement(null); setSelectedStickerId(message.stickerId); setInspector('element');
      } else if (message.target) {
        setSelectedElement(message.target); setSelectedStickerId(null); setInspector('element');
      }
      if (window.matchMedia('(max-width: 1220px)').matches) setCompactPropertiesOpen(true);
    };
    window.addEventListener('message', receiveLivePreview);
    return () => window.removeEventListener('message', receiveLivePreview);
  }, [activeStore.slug, layout]);

  useEffect(() => {
    if (!elementMenuOpen && !stickerMenuOpen && !sectionMenuOpen && !compactStructureOpen && !compactPropertiesOpen) return;
    const onPointerDown = (event: MouseEvent) => {
      const target = event.target as Node;
      if (elementMenuOpen && elementMenuRef.current && !elementMenuRef.current.contains(target)) setElementMenuOpen(false);
      if (stickerMenuOpen && stickerMenuRef.current && !stickerMenuRef.current.contains(target)) setStickerMenuOpen(false);
      if (sectionMenuOpen && sectionMenuRef.current && !sectionMenuRef.current.contains(target)) setSectionMenuOpen(false);
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return;
      if (elementMenuOpen) setElementMenuOpen(false);
      if (stickerMenuOpen) setStickerMenuOpen(false);
      if (sectionMenuOpen) setSectionMenuOpen(false);
      if (compactStructureOpen) setCompactStructureOpen(false);
      if (compactPropertiesOpen) setCompactPropertiesOpen(false);
    };
    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [elementMenuOpen, stickerMenuOpen, sectionMenuOpen, compactStructureOpen, compactPropertiesOpen]);

  useEffect(() => {
    if (compactStructureOpen) {
      wasCompactStructureOpenRef.current = true;
    } else if (wasCompactStructureOpenRef.current) {
      wasCompactStructureOpenRef.current = false;
      sectionsTriggerRef.current?.focus();
    }
  }, [compactStructureOpen]);

  useEffect(() => {
    if (compactPropertiesOpen) {
      wasCompactPropertiesOpenRef.current = true;
    } else if (wasCompactPropertiesOpenRef.current) {
      wasCompactPropertiesOpenRef.current = false;
      propertiesTriggerRef.current?.focus();
    }
  }, [compactPropertiesOpen]);

  const inspectorClass = `shop-editor-inspector-drawer${compactPropertiesOpen ? ' is-open' : ''}`;
  const structureClass = `shop-editor-structure-drawer${compactStructureOpen ? ' is-open' : ''}`;

  return <div className="shop-editor-shell" style={globalStyle}>
    <a className="skip-link" href="#main-content">Skip to storefront preview</a>
    <Head title={`Shop editor · ${activeStore.name}`}><meta name="theme-color" content={form.data.background_color} /></Head>
    <form className="shop-editor-form" onSubmit={submit}>
      <header className="shop-editor-toolbar">
        <a className="shop-editor-back" href={`/seller-admin?store=${encodeURIComponent(activeStore.slug)}`} title="Back to seller workspace"><span aria-hidden="true">←</span><span>Workspace</span></a>
        <div className="shop-editor-toolbar-brand">{design.logoUrl ? <img src={previews.logo || design.logoUrl} alt="" /> : <span aria-hidden="true">{activeStore.name.slice(0, 1).toUpperCase()}</span>}<div><b>{activeStore.name}</b><small>Shop editor</small></div></div>
        <div className="shop-editor-toolbar-tools"><div className="shop-editor-toolbar-element-menu-wrap" ref={elementMenuRef}><button type="button" aria-label="Add element" aria-expanded={elementMenuOpen} disabled={layout.sections.length >= 24} onClick={() => setElementMenuOpen(!elementMenuOpen)}><span aria-hidden="true">＋</span><span>Add element</span></button>{elementMenuOpen && <div className="shop-editor-add-menu">{elementCatalog.map((item) => <button type="button" key={item.type} onClick={() => addElement(item.type)}><b>{item.label}</b><small>{item.description}</small></button>)}</div>}</div><div className="shop-editor-device-switch" role="group" aria-label="Preview viewport"><button type="button" className={device === 'desktop' ? 'is-active' : ''} aria-pressed={device === 'desktop'} onClick={() => setDevice('desktop')}>Desktop</button><button type="button" className={device === 'mobile' ? 'is-active' : ''} aria-pressed={device === 'mobile'} onClick={() => setDevice('mobile')}>Mobile</button></div><div className="shop-editor-sticker-menu-wrap" ref={stickerMenuRef}><button type="button" aria-expanded={stickerMenuOpen} onClick={() => setStickerMenuOpen(!stickerMenuOpen)}><span aria-hidden="true">✦</span><span>Add sticker</span></button>{stickerMenuOpen && <div className="shop-editor-sticker-menu"><b>Choose a sticker</b><div>{stickerOptions.map((emoji) => <button type="button" key={emoji} aria-label={`Add ${emoji} sticker`} onClick={() => addSticker(emoji)}>{emoji}</button>)}</div><label className="shop-editor-custom-sticker-upload"><span aria-hidden="true">＋</span><b>Upload custom sticker</b><small>PNG, JPG or WebP · up to 2 MB</small><input type="file" accept="image/png,image/jpeg,image/webp" onChange={(event) => { const file = event.currentTarget.files?.[0]; if (file) addCustomSticker(file); event.currentTarget.value = ''; }} /></label></div>}</div></div>
        <div className="shop-editor-toolbar-actions"><div className="shop-editor-history-actions"><button type="button" onClick={undo} disabled={!historyAvailability.canUndo} title="Undo (Ctrl+Z)" aria-label="Undo"><span aria-hidden="true">↶</span><span>Undo</span></button><button type="button" onClick={redo} disabled={!historyAvailability.canRedo} title="Redo (Ctrl+Shift+Z)" aria-label="Redo"><span aria-hidden="true">↷</span><span>Redo</span></button></div><a className="shop-editor-live-link" href={`/${encodeURIComponent(activeStore.slug)}`} target="_blank" rel="noreferrer">View live shop <span aria-hidden="true">↗</span></a><button className="shop-editor-publish-button" type="submit" disabled={form.processing}>{form.processing ? 'Publishing…' : 'Publish'}</button></div>
      </header>
      {formErrorList.length > 0 && <div className="shop-editor-form-errors" role="alert">{formErrorList.map(([key, message]) => <p key={key}>{message}</p>)}</div>}
      {form.wasSuccessful && <div className="shop-editor-form-success" role="status">Your shop changes are live.</div>}
      {compactStructureOpen && <button type="button" className="shop-editor-section-backdrop" aria-label="Close section manager" onClick={() => setCompactStructureOpen(false)} />}
      <div className={`shop-editor-workspace${compactStructureOpen || compactPropertiesOpen ? ' has-open-drawer' : ''}`}>
        <aside className={`shop-editor-side-panel shop-editor-structure ${structureClass}`} role={compactStructureOpen ? 'dialog' : undefined} aria-label="Page sections" aria-modal={compactStructureOpen || undefined}>
          <div className="shop-editor-panel-heading"><div><small>PAGE SECTIONS</small><h2>Storefront</h2></div><span>{layout.sections.length}</span><button type="button" aria-label="Close section manager" onClick={() => setCompactStructureOpen(false)}><span aria-hidden="true">×</span></button></div>
          <div className="shop-editor-section-list">{layout.sections.map((section, index) => {
            const label = sectionDisplayLabel(section);
            return <div className={`shop-editor-section-row${section.id === selectedId && inspector === 'section' ? ' is-selected' : ''}${!section.enabled ? ' is-hidden' : ''}`} key={section.id}><button type="button" className="shop-editor-section-open" onClick={() => { setSelectedId(section.id); setSelectedElement(null); setSelectedStickerId(null); setInspector('section'); setAdvancedPropertiesOpen(false); setCompactStructureOpen(false); }}><span className="shop-editor-section-number">{String(index + 1).padStart(2, '0')}</span><span><b>{label}</b><small>{section.enabled ? sectionTitles[section.type] : 'Hidden'}</small></span></button><div className="shop-editor-section-tools"><button type="button" onClick={() => moveSection(section.id, -1)} disabled={index === 0} aria-label={`Move ${label} up`}><span aria-hidden="true">↑</span></button><button type="button" onClick={() => moveSection(section.id, 1)} disabled={index === layout.sections.length - 1} aria-label={`Move ${label} down`}><span aria-hidden="true">↓</span></button><button type="button" onClick={() => updateSection(section.id, (item) => ({ ...item, enabled: !item.enabled }))} disabled={section.type === 'catalog'} aria-label={section.enabled ? `Hide ${label}` : `Show ${label}`}><span aria-hidden="true">{section.enabled ? '◉' : '○'}</span></button></div></div>;
          })}</div>
          <div className="shop-editor-add-section" ref={sectionMenuRef}><button type="button" aria-expanded={sectionMenuOpen} disabled={layout.sections.length >= 24} onClick={() => { setSectionMenuOpen(!sectionMenuOpen); setElementMenuOpen(false); }}><span aria-hidden="true">＋</span> Add section</button>{sectionMenuOpen && <div className="shop-editor-add-menu">{addableSections.map((item) => <button type="button" key={item.type} onClick={() => addSection(item.type)}><b>{item.label}</b><small>{item.description}</small></button>)}</div>}</div>
          <p className="shop-editor-panel-note">Click a section to edit it. Select an element on the canvas to adjust its style.</p>
        </aside>

        <main id="main-content" tabIndex={-1} className="shop-editor-canvas-panel">
          <div className="shop-editor-canvas-heading"><div><span>LIVE STOREFRONT PREVIEW</span><b>{device === 'desktop' ? 'Desktop view' : 'Mobile view'}</b></div><div className="shop-editor-canvas-heading-actions"><button ref={sectionsTriggerRef} type="button" aria-label="Open section manager" aria-expanded={compactStructureOpen} onClick={() => { setCompactStructureOpen(!compactStructureOpen); setCompactPropertiesOpen(false); setElementMenuOpen(false); }}><span aria-hidden="true">☷</span><span>Sections</span></button><button ref={propertiesTriggerRef} type="button" aria-label="Open properties" aria-expanded={compactPropertiesOpen} onClick={() => { setCompactPropertiesOpen(!compactPropertiesOpen); setCompactStructureOpen(false); setElementMenuOpen(false); }}><span aria-hidden="true">⚙</span><span>Properties</span></button></div><small>The preview uses your real shop page</small></div>
          <div className="shop-editor-canvas-viewport">
            <iframe ref={previewFrameRef} title={`${activeStore.name} storefront preview`} className={`shop-editor-preview-frame shop-editor-preview-frame--${device}`} src={`/${encodeURIComponent(activeStore.slug)}?shop_editor_preview=1`} onLoad={syncLivePreview} />
          </div>
        </main>

        <aside className={`shop-editor-side-panel shop-editor-properties ${inspectorClass}`} role={compactPropertiesOpen ? 'dialog' : undefined} aria-label="Element and shop properties" aria-modal={compactPropertiesOpen || undefined}>
          <div className="shop-editor-panel-heading"><div><small>PROPERTIES</small><h2>{selectedSticker ? 'Sticker' : inspector === 'element' && selectedElement ? elementLabels[selectedElement] || (selectedElement.startsWith('catalog:sample-') ? 'Sample product element' : 'Element') : inspector === 'section' ? selected ? sectionDisplayLabel(selected) : sectionTitles.hero : inspector === 'shop' ? 'Shop appearance' : 'Shop footer'}</h2></div><button type="button" aria-label="Close properties" onClick={() => setCompactPropertiesOpen(false)}><span aria-hidden="true">×</span></button></div>
          <div className="shop-editor-inspector-tabs"><button type="button" className={inspector === 'section' ? 'is-active' : ''} onClick={() => { setInspector('section'); setSelectedElement(null); setSelectedStickerId(null); }}>Section</button><button type="button" className={inspector === 'shop' ? 'is-active' : ''} onClick={() => { setInspector('shop'); setSelectedElement(null); setSelectedStickerId(null); }}>Shop</button><button type="button" className={inspector === 'footer' ? 'is-active' : ''} onClick={() => { setInspector('footer'); setSelectedElement(null); setSelectedStickerId(null); }}>Footer</button></div>

          {selectedSticker ? <div className="shop-editor-property-fields">
            <div className="shop-editor-sticker-preview">{selectedSticker.imageUrl || previews[`sticker-image:${selectedSticker.id}`] ? <img src={previews[`sticker-image:${selectedSticker.id}`] || selectedSticker.imageUrl || ''} alt="Selected custom sticker" /> : selectedSticker.emoji}</div>
            {selectedSticker.emoji ? <label className="shop-editor-field">Sticker <select value={selectedSticker.emoji} onChange={(event) => updateSticker(selectedSticker.id, { emoji: event.target.value })}>{stickerOptions.map((emoji) => <option key={emoji} value={emoji}>{emoji}</option>)}</select></label> : <p className="shop-editor-field-note">Custom image sticker</p>}
            <label className="shop-editor-field"><span className="shop-editor-label-row">Size <StyleInfoTip label="Size" text="Scales the sticker width and height in pixels." /><span className="shop-editor-label-value">{selectedSticker.size}px</span></span><input type="range" min="24" max="260" value={selectedSticker.size} onChange={(event) => updateSticker(selectedSticker.id, { size: Number(event.target.value) })} /><input type="number" min="24" max="260" value={selectedSticker.size} onChange={(event) => updateSticker(selectedSticker.id, { size: clamp(Number(event.target.value) || 24, 24, 260) })} /></label>
            <label className="shop-editor-field"><span className="shop-editor-label-row">Rotation <StyleInfoTip label="Rotation" text="Tilts the sticker clockwise (positive) or counter-clockwise (negative) in degrees." /><span className="shop-editor-label-value">{selectedSticker.rotation}°</span></span><input type="range" min="-180" max="180" value={selectedSticker.rotation} onChange={(event) => updateSticker(selectedSticker.id, { rotation: Number(event.target.value) })} /><input type="number" min="-180" max="180" value={selectedSticker.rotation} onChange={(event) => updateSticker(selectedSticker.id, { rotation: clamp(Number(event.target.value) || 0, -180, 180) })} /></label>
            <div className="shop-editor-field-pair"><label className="shop-editor-field"><span className="shop-editor-label-row">Horizontal position (%) <StyleInfoTip label="Horizontal position" text="Places the sticker from the left edge (0%) to the right edge (100%) of the storefront." /></span><input type="number" min="0" max="100" value={Math.round(selectedSticker.x)} onChange={(event) => updateSticker(selectedSticker.id, { x: clamp(Number(event.target.value) || 0, 0, 100) })} /></label><label className="shop-editor-field"><span className="shop-editor-label-row">Vertical position (%) <StyleInfoTip label="Vertical position" text="Places the sticker from the top edge (0%) to the bottom edge (100%) of the storefront." /></span><input type="number" min="0" max="100" value={Math.round(selectedSticker.y)} onChange={(event) => updateSticker(selectedSticker.id, { y: clamp(Number(event.target.value) || 0, 0, 100) })} /></label></div>
            <p className="shop-editor-field-note">Drag the sticker to move it. Drag the curved handle to rotate, or the corner handle to resize.</p><button className="shop-editor-danger-button" type="button" onClick={() => removeSticker(selectedSticker.id)}>Remove sticker</button>
          </div> : inspector === 'element' && selectedElement ? <div className="shop-editor-property-fields">
            <p className="shop-editor-field-note">Changes apply to this element on the published shop too.</p>
            {currentBinding && <label className="shop-editor-field">Text{currentBinding.key === 'description' || currentBinding.key === 'text' || currentBinding.key === 'bio' ? <textarea rows={4} value={currentBindingText} onChange={(event) => updateCurrentBinding(event.target.value)} /> : <input value={currentBindingText} onChange={(event) => updateCurrentBinding(event.target.value)} />}</label>}
            {selected && selected.id.startsWith('element-image-') && <div className="shop-editor-field">Image<div className="shop-editor-image-row">{(previews[selected.id] || selected.content.imageUrl) && <img src={previews[selected.id] || selected.content.imageUrl || ''} alt="Added image preview" />}<label className="shop-editor-upload"><span>＋ Choose image</span><input type="file" accept="image/png,image/jpeg,image/webp" onChange={(event) => updateSectionImage(selected.id, event.target.files?.[0])} /></label>{(selected.content.imagePath || previews[selected.id]) && <button type="button" onClick={() => updateSectionImage(selected.id)}>Remove</button>}</div>{formErrors[`section_images.${selected.id}`] && <small className="shop-editor-error-hint">{formErrors[`section_images.${selected.id}`]}</small>}</div>}
            {selected && (selected.id.startsWith('element-button-') || selected.id.startsWith('element-callout-')) && <label className="shop-editor-field">Button URL<input maxLength={500} value={selected.content.buttonUrl || ''} placeholder="https://example.com or /page" onChange={(event) => updateContent(selected.id, 'buttonUrl', event.target.value)} />{selected.content.buttonUrl && !safeLink(selected.content.buttonUrl) && <small className="shop-editor-error-hint">Use https:// or a local path beginning with /.</small>}</label>}
            {selected && selected.id.startsWith('element-callout-') && <>
              <label className="shop-editor-field">Label<input maxLength={80} value={selected.content.eyebrow || ''} onChange={(event) => updateContent(selected.id, 'eyebrow', event.target.value)} /></label>
              <label className="shop-editor-field">Message<textarea rows={4} maxLength={600} value={selected.content.description || ''} onChange={(event) => updateContent(selected.id, 'description', event.target.value)} /></label>
              <label className="shop-editor-field">Button label<input maxLength={40} value={selected.content.buttonLabel || ''} onChange={(event) => updateContent(selected.id, 'buttonLabel', event.target.value)} /></label>
            </>}
            {selectedElementContentEditable && <label className="shop-editor-field">Sample content{selectedElement.endsWith('description-1') || selectedElement.endsWith('description-2') || selectedElement.endsWith('description-3') ? <textarea rows={3} maxLength={240} value={selectedElementContent} onChange={(event) => updateElementContent(selectedElement, event.target.value)} /> : <input maxLength={80} value={selectedElementContent} onChange={(event) => updateElementContent(selectedElement, event.target.value)} />}<small>Preview-only content. Real products use details from your product catalog.</small></label>}
            <div className="shop-editor-property-group"><b>Basic properties</b>
              <label className="shop-editor-color-field"><span className="shop-editor-label-row">Text color <StyleInfoTip label="Text color" text="Sets the foreground color for text and icons inside this element." /></span><input type="color" value={selectedElementAppearance.color || form.data.text_color} onChange={(event) => updateElementStyle(selectedElement, 'color', event.target.value)} /><button type="button" onClick={() => updateElementStyle(selectedElement, 'color', null)}>Reset</button></label>
              {numericAppearanceFields.filter((field) => ['fontSize', 'fontWeight'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><input type="number" min={field.min} max={field.max} step={field.step} value={selectedElementAppearance[field.key] ?? ''} placeholder="Theme default" onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value === '' ? null : clamp(Number(event.target.value), field.min, field.max))} /></label>)}
              {appearanceChoices.filter((field) => field.key === 'textAlign').map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><select value={selectedElementAppearance[field.key] || ''} onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value || null)}><option value="">Theme default</option>{field.options.map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select></label>)}
              <div className="shop-editor-field-pair">{numericAppearanceFields.filter((field) => ['width', 'height'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><input type="number" min={field.min} max={field.max} value={selectedElementAppearance[field.key] ?? ''} placeholder="Theme default" onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value === '' ? null : clamp(Number(event.target.value), field.min, field.max))} /></label>)}</div>
              <label className="shop-editor-color-field"><span className="shop-editor-label-row">Background <StyleInfoTip label="Background" text="Fills the area behind this element with a solid background color." /></span><input type="color" value={selectedElementAppearance.backgroundColor || form.data.surface_color} onChange={(event) => updateElementStyle(selectedElement, 'backgroundColor', event.target.value)} /><button type="button" onClick={() => updateElementStyle(selectedElement, 'backgroundColor', null)}>Reset</button></label>
              {(selectedElementAppearance.color || selectedElementAppearance.backgroundColor) && (
                <ContrastGuardrail
                  heading="Element contrast"
                  pairs={[
                    {
                      label: 'Element text / fill',
                      fg: selectedElementAppearance.color || selected?.style.textColor || form.data.text_color,
                      bg: selectedElementAppearance.backgroundColor || selected?.style.surfaceColor || selected?.style.backgroundColor || form.data.surface_color,
                      onFix: (suggested) => updateElementStyle(selectedElement, 'color', suggested),
                    },
                  ]}
                />
              )}
              <label className="shop-editor-color-field"><span className="shop-editor-label-row">Border color <StyleInfoTip label="Border color" text="Sets the color of this element’s border (pair with Border width and Border style)." /></span><input type="color" value={selectedElementAppearance.borderColor || form.data.border_color} onChange={(event) => updateElementStyle(selectedElement, 'borderColor', event.target.value)} /><button type="button" onClick={() => updateElementStyle(selectedElement, 'borderColor', null)}>Reset</button></label>
              {numericAppearanceFields.filter((field) => ['borderRadius', 'paddingX', 'paddingY'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><input type="number" min={field.min} max={field.max} step={field.step} value={selectedElementAppearance[field.key] ?? ''} placeholder="Theme default" onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value === '' ? null : clamp(Number(event.target.value), field.min, field.max))} /></label>)}
              <label className="shop-editor-field"><span className="shop-editor-label-row">Opacity (%) <StyleInfoTip label="Opacity" text="Controls transparency from faint (10%) to completely solid (100%)." /><span className="shop-editor-label-value">{selectedElementAppearance.opacity ?? 100}%</span></span><input type="range" min="10" max="100" value={selectedElementAppearance.opacity ?? 100} onChange={(event) => updateElementStyle(selectedElement, 'opacity', Number(event.target.value))} /></label>
            </div>
            <button type="button" className="shop-editor-advanced-toggle" aria-expanded={advancedPropertiesOpen} aria-controls="shop-editor-advanced-properties" onClick={() => setAdvancedPropertiesOpen(!advancedPropertiesOpen)}>{advancedPropertiesOpen ? 'Hide advanced properties' : 'Show advanced properties'}</button>
            {advancedPropertiesOpen && <div id="shop-editor-advanced-properties">
            <div className="shop-editor-property-group"><b>Position & flow</b>
              <label className="shop-editor-toggle"><span><b className="shop-editor-label-row">Free position anywhere <StyleInfoTip label="Free position anywhere" text="Detaches this element from normal section flow so you can drag and place it anywhere on the shop page." /></b><small>Drag this item across the full shop page.</small></span><input type="checkbox" checked={selectedElementAppearance.position === 'free'} onChange={(event) => toggleElementFreePosition(selectedElement, event.target.checked)} /></label>
              {selectedElementAppearance.position === 'free' && <>
                <div className="shop-editor-field-pair"><label className="shop-editor-field"><span className="shop-editor-label-row">Horizontal position (%) <StyleInfoTip label="Horizontal position" text="Horizontal placement from the left edge as a percentage of the full storefront width." /></span><input type="number" min="0" max="100" step="0.1" value={selectedElementAppearance.x ?? 50} onChange={(event) => updateElementStyle(selectedElement, 'x', clamp(Number(event.target.value) || 0, 0, 100))} /></label><label className="shop-editor-field"><span className="shop-editor-label-row">Vertical position (%) <StyleInfoTip label="Vertical position" text="Vertical placement from the top edge as a percentage of the full storefront height." /></span><input type="number" min="0" max="100" step="0.1" value={selectedElementAppearance.y ?? 50} onChange={(event) => updateElementStyle(selectedElement, 'y', clamp(Number(event.target.value) || 0, 0, 100))} /></label></div>
                <label className="shop-editor-field"><span className="shop-editor-label-row">Layer order <StyleInfoTip label="Layer order" text="Controls stacking order when elements overlap. Higher numbers sit in front of lower ones." /></span><input type="number" min="0" max="1000" value={selectedElementAppearance.zIndex ?? 20} onChange={(event) => updateElementStyle(selectedElement, 'zIndex', clamp(Number(event.target.value) || 0, 0, 1000))} /></label>
                <p className="shop-editor-field-note">When free positioned, its coordinates are measured against the entire storefront. Drag the selected item in the preview to move it.</p>
              </>}
            </div>
            <div className="shop-editor-property-group"><b>Size & layout</b>
              {numericAppearanceFields.filter((field) => ['minWidth', 'maxWidth', 'minHeight', 'maxHeight'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><input type="number" min={field.min} max={field.max} value={selectedElementAppearance[field.key] ?? ''} placeholder="Theme default" onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value === '' ? null : clamp(Number(event.target.value), field.min, field.max))} /></label>)}
              {appearanceChoices.filter((field) => ['display', 'overflow', 'boxSizing', 'flexDirection', 'justifyContent', 'alignItems'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><select value={selectedElementAppearance[field.key] || ''} onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value || null)}><option value="">Theme default</option>{field.options.map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select></label>)}
              {numericAppearanceFields.filter((field) => field.key === 'gap').map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><input type="number" min={field.min} max={field.max} value={selectedElementAppearance[field.key] ?? ''} placeholder="Theme default" onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value === '' ? null : clamp(Number(event.target.value), field.min, field.max))} /></label>)}
            </div>
            <div className="shop-editor-property-group"><b>Typography</b>
              {appearanceChoices.filter((field) => ['fontFamily', 'textTransform', 'textDecoration', 'textShadow', 'whiteSpace', 'wordBreak', 'textOverflow', 'verticalAlign'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><select value={selectedElementAppearance[field.key] || ''} onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value || null)}><option value="">Theme default</option>{field.options.map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select></label>)}
              {numericAppearanceFields.filter((field) => ['lineHeight', 'letterSpacing', 'wordSpacing'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><input type="number" min={field.min} max={field.max} step={field.step} value={selectedElementAppearance[field.key] ?? ''} placeholder="Theme default" onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value === '' ? null : clamp(Number(event.target.value), field.min, field.max))} /></label>)}
            </div>
            <div className="shop-editor-property-group"><b>Surface & detail</b>
              {appearanceChoices.filter((field) => ['borderStyle', 'boxShadow', 'objectFit', 'filter'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><select value={selectedElementAppearance[field.key] || ''} onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value || null)}><option value="">Theme default</option>{field.options.map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select></label>)}
              {numericAppearanceFields.filter((field) => ['borderWidth', 'marginX', 'marginY', 'rotation'].includes(field.key)).map((field) => <label className="shop-editor-field" key={field.key}><span className="shop-editor-label-row">{field.label} <StyleInfoTip label={field.label} text={field.help} /></span><input type="number" min={field.min} max={field.max} step={field.step} value={selectedElementAppearance[field.key] ?? ''} placeholder="Theme default" onChange={(event) => updateElementStyle(selectedElement, field.key, event.target.value === '' ? null : clamp(Number(event.target.value), field.min, field.max))} /></label>)}
            </div>
            </div>}
          </div> : inspector === 'section' && selected ? <div className="shop-editor-property-fields">
            <label className="shop-editor-toggle"><span><b>Show this section</b><small>Hidden sections stay in the structure.</small></span><input type="checkbox" checked={selected.enabled} disabled={selected.type === 'catalog'} onChange={(event) => updateSection(selected.id, (section) => ({ ...section, enabled: event.target.checked }))} /></label>
            {fieldsBySection[selected.type].map((field) => <label className="shop-editor-field" key={field.key}>{field.label}{field.multiline ? <textarea rows={4} maxLength={600} value={selected.content[field.key] || ''} placeholder={field.placeholder} onChange={(event) => updateContent(selected.id, field.key, event.target.value)} /> : <input maxLength={field.key.toLowerCase().includes('url') ? 500 : 140} value={selected.content[field.key] || ''} placeholder={field.placeholder} onChange={(event) => updateContent(selected.id, field.key, event.target.value)} />}{field.key.toLowerCase().includes('url') && selected.content[field.key] && !safeLink(selected.content[field.key] || '') && <small className="shop-editor-error-hint">Use https:// or a local path beginning with /.</small>}</label>)}
            {selected.type === 'custom' && <div className="shop-editor-field">Section image{selected.id.startsWith('element-image-') && !selected.content.imagePath && !previews[selected.id] && <p className="shop-editor-field-note">Choose an image here to add it to your shop.</p>}<div className="shop-editor-image-row">{(previews[selected.id] || selected.content.imageUrl) && <img src={previews[selected.id] || selected.content.imageUrl || ''} alt="Custom content preview" />}<label className="shop-editor-upload"><span>＋ Choose image</span><input type="file" accept="image/png,image/jpeg,image/webp" onChange={(event) => updateSectionImage(selected.id, event.target.files?.[0])} /></label>{(selected.content.imagePath || previews[selected.id]) && <button type="button" onClick={() => updateSectionImage(selected.id)}>Remove</button>}</div>{formErrors[`section_images.${selected.id}`] && <small className="shop-editor-error-hint">{formErrors[`section_images.${selected.id}`]}</small>}</div>}
            <div className="shop-editor-property-group"><b>Layout and spacing</b><label className="shop-editor-field"><span className="shop-editor-label-row">Preset <StyleInfoTip label="Preset" text={sectionStyleHelp.layout} /></span><select value={selected.style.layout} onChange={(event) => updateSectionStyle(selected.id, 'layout', event.target.value as SectionStyle['layout'])}><option value="default">Standard</option><option value="wide">Wide</option>{selected.type === 'custom' && <option value="split">Split content</option>}<option value="card">Framed card</option></select></label><label className="shop-editor-field"><span className="shop-editor-label-row">Alignment <StyleInfoTip label="Alignment" text={sectionStyleHelp.alignment} /></span><select value={selected.style.alignment} onChange={(event) => updateSectionStyle(selected.id, 'alignment', event.target.value as SectionStyle['alignment'])}><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></label><label className="shop-editor-field"><span className="shop-editor-label-row">Spacing <StyleInfoTip label="Spacing" text={sectionStyleHelp.spacing} /></span><select value={selected.style.spacing} onChange={(event) => updateSectionStyle(selected.id, 'spacing', event.target.value as SectionStyle['spacing'])}><option value="compact">Compact</option><option value="normal">Standard</option><option value="spacious">Spacious</option></select></label></div>
            <div className="shop-editor-property-group"><b>Section colors</b>{([['backgroundColor', 'Background', form.data.background_color], ['surfaceColor', 'Card surface', form.data.surface_color], ['textColor', 'Text', form.data.text_color], ['accentColor', 'Accent', form.data.accent_color], ['borderColor', 'Border', form.data.border_color]] as [Exclude<keyof SectionStyle, 'layout' | 'alignment' | 'spacing'>, string, string][]).map(([key, label, fallback]) => <label className="shop-editor-color-field" key={key}><span className="shop-editor-label-row">{label} <StyleInfoTip label={label} text={sectionStyleHelp[key]} /></span><input type="color" value={selected.style[key] || fallback} onChange={(event) => updateSectionStyle(selected.id, key, event.target.value)} /><button type="button" onClick={() => updateSectionStyle(selected.id, key, null)}>Reset</button></label>)}
              <ContrastGuardrail
                heading="Section contrast"
                pairs={[
                  {
                    label: 'Text on background',
                    fg: selected.style.textColor || form.data.text_color,
                    bg: selected.style.backgroundColor || form.data.background_color,
                    onFix: (suggested) => updateSectionStyle(selected.id, 'textColor', suggested),
                  },
                  {
                    label: 'Text on card surface',
                    fg: selected.style.textColor || form.data.text_color,
                    bg: selected.style.surfaceColor || form.data.surface_color,
                    onFix: (suggested) => updateSectionStyle(selected.id, 'textColor', suggested),
                  },
                ]}
              />
            </div>
            <button type="button" className="shop-editor-danger-button" disabled={selected.type === 'catalog'} onClick={() => removeSection(selected.id)}>Remove section</button>
          </div> : inspector === 'shop' ? <div className="shop-editor-property-fields">
            <label className="shop-editor-field">Shop tagline<input maxLength={100} value={form.data.tagline} onChange={(event) => form.setData('tagline', event.target.value)} /></label><label className="shop-editor-field">About your shop<textarea rows={4} maxLength={500} value={form.data.bio} onChange={(event) => form.setData('bio', event.target.value)} /></label>
            <label className="shop-editor-field"><span className="shop-editor-label-row">Banner style <StyleInfoTip label="Banner style" text={shopStyleHelp.banner_style} /></span><select value={form.data.banner_style} onChange={(event) => form.setData('banner_style', event.target.value)}>{Object.entries(bannerStyles).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label><label className="shop-editor-field"><span className="shop-editor-label-row">Product card layout <StyleInfoTip label="Product card layout" text={shopStyleHelp.layout_style} /></span><select value={form.data.layout_style} onChange={(event) => form.setData('layout_style', event.target.value)}>{Object.entries(layoutStyles).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>
            <div className="shop-editor-property-group"><b>Brand images</b>{([['logo', 'Shop logo', design.logoUrl], ['cover_image', 'Shop banner image', design.coverImageUrl], ['landing_card_image', 'Marketplace card image', design.landingCardImageUrl]] as ['logo' | 'cover_image' | 'landing_card_image', string, string | null][]).map(([key, label, current]) => <div className="shop-editor-field" key={key}>{label}<div className="shop-editor-image-row">{(previews[key] || current) && <img src={previews[key] || current || ''} alt="" />}<label className="shop-editor-upload"><span>{form.data[key]?.name || 'Choose image'}</span><input type="file" accept="image/png,image/jpeg,image/webp" onChange={(event) => updateFilePreview(key, event.target.files?.[0])} /></label></div></div>)}</div>
            <div className="shop-editor-property-group"><b>Shop color profile</b>{([['accent_color', 'Accent'], ['background_color', 'Page background'], ['surface_color', 'Cards and surfaces'], ['text_color', 'Main text'], ['muted_text_color', 'Secondary text'], ['border_color', 'Borders']] as [ThemeColorKey, string][]).map(([key, label]) => <label className="shop-editor-color-field" key={key}><span className="shop-editor-label-row">{label} <StyleInfoTip label={label} text={shopStyleHelp[key]} /></span><input type="color" value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} /><input className="shop-editor-hex-input" value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} /></label>)}
              <ContrastGuardrail
                heading="Theme contrast check"
                pairs={[
                  {
                    label: 'Main text / Page',
                    fg: form.data.text_color,
                    bg: form.data.background_color,
                    onFix: (suggested) => form.setData('text_color', suggested),
                  },
                  {
                    label: 'Main text / Cards',
                    fg: form.data.text_color,
                    bg: form.data.surface_color,
                    onFix: (suggested) => form.setData('text_color', suggested),
                  },
                  {
                    label: 'Muted text / Cards',
                    fg: form.data.muted_text_color,
                    bg: form.data.surface_color,
                    onFix: (suggested) => form.setData('muted_text_color', suggested),
                  },
                  {
                    label: 'White text / Accent',
                    fg: '#ffffff',
                    bg: form.data.accent_color,
                  },
                ]}
              />
            </div>
          </div> : <div className="shop-editor-property-fields">
            <label className="shop-editor-field">Copyright line<input maxLength={180} value={layout.footer.copyrightText} placeholder={`© ${new Date().getFullYear()} ${activeStore.name}`} onChange={(event) => setLayoutConfig({ ...layout, footer: { ...layout.footer, copyrightText: event.target.value } })} /></label>
            {socialProfiles.length > 0 && <div className="shop-editor-profile-summary"><b>Profiles from shop settings</b><small>These update automatically with your contact details.</small>{socialProfiles.map((profile) => <span key={profile.id}>{profile.label}</span>)}</div>}
            {layout.footer.links.map((link, index) => <div className="shop-editor-footer-link" key={link.id}><label className="shop-editor-field">Type<select value={link.type} onChange={(event) => updateFooterLink(link.id, 'type', event.target.value)}><option value="social">Social</option><option value="policy">Policy</option><option value="custom">Other</option></select></label><label className="shop-editor-field">Label<input maxLength={40} value={link.label} onChange={(event) => updateFooterLink(link.id, 'label', event.target.value)} placeholder="Privacy policy" /></label><label className="shop-editor-field">URL<input maxLength={500} value={link.url} onChange={(event) => updateFooterLink(link.id, 'url', event.target.value)} placeholder="https://example.com or /policy" />{formErrors[`footer.links.${index}.url`] && <small className="shop-editor-error-hint">{formErrors[`footer.links.${index}.url`]}</small>}</label><button type="button" onClick={() => removeFooterLink(link.id)} aria-label={`Remove ${link.label}`}>×</button></div>)}
            <button type="button" className="shop-editor-add-link" onClick={addFooterLink}>＋ Add social or policy link</button>
          </div>}
        </aside>
      </div>
    </form>
  </div>;
}
