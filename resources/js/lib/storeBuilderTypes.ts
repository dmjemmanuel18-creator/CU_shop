export type BuilderBreakpoint = 'desktop' | 'tablet' | 'mobile';

export type BuiltinSectionBlockType =
  | 'hero'
  | 'announcement'
  | 'shop_details'
  | 'catalog'
  | 'contact'
  | 'campus_details'
  | 'hours'
  | 'policies'
  | 'call_to_action';

export type ContainerBlockType =
  | 'section'
  | 'columns'
  | 'column'
  | 'stack'
  | 'card'
  | 'tabs'
  | 'tab_panel'
  | 'accordion'
  | 'accordion_item'
  | 'button_group';

export type AtomicBlockType =
  | 'badge'
  | 'heading'
  | 'text'
  | 'button'
  | 'image'
  | 'callout'
  | 'icon_list'
  | 'divider'
  | 'spacer';

export type CommerceBlockType =
  | 'hero_carousel'
  | 'product_showcase'
  | 'product_spotlight'
  | 'menu_board'
  | 'category_tiles'
  | 'flash_countdown'
  | 'coupon_bar'
  | 'reviews_showcase'
  | 'lookbook_gallery'
  | 'before_after'
  | 'marquee'
  | 'trust_bar';

export type SmartProductQuery =
  | 'promo_priority'
  | 'on_promo'
  | 'newest'
  | 'in_stock'
  | 'preorders'
  | 'subcategory'
  | 'price_asc'
  | 'price_desc';

export type BuilderBlockType = BuiltinSectionBlockType | ContainerBlockType | AtomicBlockType | CommerceBlockType;

export const CONTAINER_BLOCK_TYPES: ContainerBlockType[] = [
  'section',
  'columns',
  'column',
  'stack',
  'card',
  'tabs',
  'tab_panel',
  'accordion',
  'accordion_item',
  'button_group',
];

export const BUILTIN_SECTION_TYPES: BuiltinSectionBlockType[] = [
  'hero',
  'announcement',
  'shop_details',
  'catalog',
  'contact',
  'campus_details',
  'hours',
  'policies',
  'call_to_action',
];

export const COMMERCE_SECTION_TYPES: CommerceBlockType[] = [
  'hero_carousel',
  'product_showcase',
  'product_spotlight',
  'menu_board',
  'category_tiles',
  'flash_countdown',
  'coupon_bar',
  'reviews_showcase',
  'lookbook_gallery',
  'before_after',
  'marquee',
  'trust_bar',
];

export function isContainerBlock(type: BuilderBlockType): boolean {
  return (CONTAINER_BLOCK_TYPES as string[]).includes(type);
}

export function isBuiltinSectionBlock(type: BuilderBlockType): boolean {
  return (BUILTIN_SECTION_TYPES as string[]).includes(type);
}

export function isCommerceSectionBlock(type: BuilderBlockType): boolean {
  return (COMMERCE_SECTION_TYPES as string[]).includes(type);
}

export const SMART_QUERY_LABELS: Record<SmartProductQuery, string> = {
  promo_priority: 'Smart Promo Priority (Highest % OFF first)',
  on_promo: 'Active Discounts & Promos Only',
  newest: 'Newest Arrivals First',
  in_stock: 'In-Stock Ready Now',
  preorders: 'Pre-Order Drops Only',
  subcategory: 'Specific Subcategory',
  price_asc: 'Price: Lowest to Highest',
  price_desc: 'Price: Highest to Lowest',
};

export interface BlockStyleLayer {
  color?: string | null;
  backgroundColor?: string | null;
  surfaceColor?: string | null;
  textColor?: string | null;
  accentColor?: string | null;
  borderColor?: string | null;
  backgroundGradient?: string | null;
  backgroundImagePath?: string | null;
  backgroundImageUrl?: string | null;
  backgroundOverlayColor?: string | null;
  backgroundOverlayOpacity?: number | null;
  backgroundFocalX?: number | null;
  backgroundFocalY?: number | null;
  hoverBackgroundColor?: string | null;
  hoverTextColor?: string | null;
  hoverLift?: 'none' | 'subtle' | 'lift' | null;
  fontSize?: number | null;
  fontWeight?: number | null;
  fontFamily?: string | null;
  lineHeight?: number | null;
  letterSpacing?: number | null;
  wordSpacing?: number | null;
  textAlign?: 'left' | 'center' | 'right' | 'justify' | null;
  textTransform?: 'none' | 'uppercase' | 'lowercase' | 'capitalize' | null;
  textDecoration?: 'none' | 'underline' | 'line-through' | null;
  textShadow?: 'none' | 'soft' | 'strong' | null;
  borderRadius?: number | null;
  borderWidth?: number | null;
  borderStyle?: 'none' | 'solid' | 'dashed' | 'dotted' | 'double' | null;
  boxShadow?: 'none' | 'soft' | 'medium' | 'strong' | null;
  paddingTop?: number | null;
  paddingRight?: number | null;
  paddingBottom?: number | null;
  paddingLeft?: number | null;
  paddingX?: number | null;
  paddingY?: number | null;
  marginTop?: number | null;
  marginBottom?: number | null;
  marginX?: number | null;
  marginY?: number | null;
  gap?: number | null;
  columnGap?: number | null;
  rowGap?: number | null;
  width?: number | null;
  height?: number | null;
  minWidth?: number | null;
  maxWidth?: number | null;
  minHeight?: number | null;
  maxHeight?: number | null;
  opacity?: number | null;
  rotation?: number | null;
  filter?: 'none' | 'bright' | 'muted' | 'grayscale' | null;
  overflow?: 'visible' | 'hidden' | 'auto' | 'scroll' | null;
  objectFit?: 'cover' | 'contain' | 'fill' | 'none' | null;
  display?: 'block' | 'inline-block' | 'flex' | 'grid' | null;
  boxSizing?: 'border-box' | 'content-box' | null;
  flexDirection?: 'row' | 'column' | 'row-reverse' | 'column-reverse' | null;
  justifyContent?: 'flex-start' | 'center' | 'flex-end' | 'space-between' | 'space-around' | 'space-evenly' | null;
  alignItems?: 'stretch' | 'flex-start' | 'center' | 'flex-end' | 'baseline' | null;
  position?: 'flow' | 'free' | null;
  x?: number | null;
  y?: number | null;
  zIndex?: number | null;
  hidden?: boolean | null;
}

export interface ResponsiveBlockStyle {
  base: BlockStyleLayer;
  tablet?: BlockStyleLayer;
  mobile?: BlockStyleLayer;
  hover?: BlockStyleLayer;
}

export interface BlockVisibility {
  desktop: boolean;
  tablet: boolean;
  mobile: boolean;
}

export interface IconListItem {
  id: string;
  icon: string;
  title: string;
  text: string;
}

export interface TabMetaItem {
  id: string;
  label: string;
}

export interface BuilderNode {
  id: string;
  type: BuilderBlockType;
  label?: string;
  locked?: boolean;
  visibility: BlockVisibility;
  props: Record<string, any>;
  style: ResponsiveBlockStyle;
  partStyles?: Record<string, ResponsiveBlockStyle>;
  children?: BuilderNode[];
}

export interface BuilderSticker {
  id: string;
  emoji: string | null;
  imagePath?: string | null;
  imageUrl?: string | null;
  sectionId?: string | null;
  hideOnMobile?: boolean;
  x: number;
  y: number;
  size: number;
  rotation: number;
}

export interface BuilderPageTree {
  version: 2;
  nodes: BuilderNode[];
  stickers: BuilderSticker[];
}

export interface BuilderFooterLink {
  id: string;
  type: 'social' | 'policy' | 'custom';
  label: string;
  url: string;
}

export interface BuilderNavLink {
  id: string;
  label: string;
  url: string;
}

export interface BuilderHeaderConfig {
  variant: 'classic' | 'centered' | 'minimal' | 'split';
  sticky: boolean;
  showSearch: boolean;
  showAllShopsLink: boolean;
  announcementText: string;
  announcementBg?: string | null;
  announcementTextColor?: string | null;
  navLinks: BuilderNavLink[];
}

export interface BuilderFooterColumn {
  id: string;
  heading: string;
  text: string;
  links: BuilderNavLink[];
}

export interface BuilderFooterConfig {
  layout?: 'simple' | 'columns-2' | 'columns-3' | 'columns-4';
  tagline?: string;
  showSocials?: boolean;
  showHoursSummary?: boolean;
  showPagesNav?: boolean;
  backgroundColor?: string | null;
  textColor?: string | null;
  columns?: BuilderFooterColumn[];
  copyrightText: string;
  links: BuilderFooterLink[];
}

export interface HeroCustomSlide {
  id: string;
  eyebrow: string;
  heading: string;
  description: string;
  buttonLabel: string;
  buttonUrl: string;
  imagePath?: string | null;
  imageUrl?: string | null;
}

export interface LookbookGalleryItem {
  id: string;
  imagePath: string;
  imageUrl?: string;
  caption: string;
  altText: string;
  focalX: number;
  focalY: number;
}

export interface CategoryTileItem {
  id: string;
  label: string;
  subtitle: string;
  url: string;
  imagePath?: string | null;
  imageUrl?: string | null;
}

export interface StoreActiveCoupon {
  code: string;
  type: string;
  value: number;
  minOrderAmount: number | null;
  expiresAt: string | null;
}

export interface BuilderThemeConfig {
  tagline: string;
  bio: string;
  announcementBanner: string;
  colorPreset: string | null;
  accentColor: string;
  backgroundColor: string;
  surfaceColor: string;
  textColor: string;
  mutedTextColor: string;
  borderColor: string;
  headingFont: string;
  bodyFont: string;
  bannerStyle: string;
  layoutStyle: string;
  buttonRadius: 'pill' | 'rounded' | 'sharp';
  cardStyle: 'elevated' | 'bordered' | 'flat' | 'glass';
  containerWidth: 'narrow' | 'standard' | 'wide';
  logoPath?: string | null;
  logoUrl?: string | null;
  coverImagePath?: string | null;
  coverImageUrl?: string | null;
  landingCardImagePath?: string | null;
  landingCardImageUrl?: string | null;
  header?: BuilderHeaderConfig;
  footer: BuilderFooterConfig;
}

export interface BuilderPagePayload {
  id: number;
  title: string;
  slug: string;
  isHome: boolean;
  showInNav: boolean;
  navOrder: number;
  seoTitle: string;
  seoDescription: string;
  isPublished: boolean;
  draftTree: BuilderPageTree | null;
  publishedTree: BuilderPageTree | null;
}

export interface BuilderRevisionItem {
  id: number;
  label: string;
  isPublished: boolean;
  createdAt: string | null;
}

export interface BuilderMediaAsset {
  id: number;
  path: string;
  url: string;
  filename: string;
  folder: string;
  mimeType: string;
  sizeBytes: number;
  width: number | null;
  height: number | null;
  focalX: number;
  focalY: number;
  altText: string;
  createdAt: string | null;
}

export interface BuilderMediaQuota {
  maxAssets: number;
  maxBytes: number;
  usedAssets: number;
  usedBytes: number;
}

export interface BuilderSelection {
  nodeId: string | null;
  partKey?: string | null;
  stickerId?: string | null;
}

export const BLOCK_TYPE_LABELS: Record<BuilderBlockType, string> = {
  hero: 'Shop Hero Banner',
  announcement: 'Announcement Strip',
  shop_details: 'Shop Quick Facts',
  catalog: 'Product Catalog',
  contact: 'Contact Channels',
  campus_details: 'Campus & Delivery',
  hours: 'Opening Hours',
  policies: 'Order Policies',
  call_to_action: 'Closing Call to Action',
  section: 'Custom Section',
  columns: 'Columns / Grid',
  column: 'Column Slot',
  stack: 'Flex Stack',
  card: 'Content Card',
  tabs: 'Tabs Container',
  tab_panel: 'Tab Panel',
  accordion: 'Accordion / FAQ',
  accordion_item: 'Accordion Item',
  button_group: 'Button Row',
  badge: 'Kicker Badge',
  heading: 'Heading',
  text: 'Rich Copy',
  button: 'Button',
  image: 'Image',
  callout: 'Callout Banner',
  icon_list: 'Feature / Icon List',
  divider: 'Divider Line',
  spacer: 'Vertical Spacer',
  hero_carousel: 'Smart Query Hero Carousel',
  product_showcase: 'Smart Product Carousel',
  product_spotlight: 'Single Product Spotlight',
  menu_board: 'Food & Service Menu Board',
  category_tiles: 'Category & Collection Tiles',
  flash_countdown: 'Flash Sale Countdown',
  coupon_bar: 'Click-to-Copy Coupon Strip',
  reviews_showcase: 'Verified Reviews Block',
  lookbook_gallery: 'Lookbook Gallery & Lightbox',
  before_after: 'Before / After Image Slider',
  marquee: 'Scrolling Marquee Ticker',
  trust_bar: 'Trust & Campus Stats Bar',
};

export function generateBlockId(prefix = 'blk'): string {
  return `${prefix}_${Math.random().toString(36).slice(2, 10)}`;
}

export function displayNameForNode(node: BuilderNode): string {
  if (node.label && node.label.trim()) return node.label.trim();
  const heading = typeof node.props?.heading === 'string' && node.props.heading.trim()
    ? node.props.heading.trim()
    : typeof node.props?.title === 'string' && node.props.title.trim()
      ? node.props.title.trim()
      : typeof node.props?.text === 'string' && node.props.text.trim() && (node.type === 'heading' || node.type === 'badge')
        ? node.props.text.trim()
        : typeof node.props?.label === 'string' && node.props.label.trim()
          ? node.props.label.trim()
          : '';
  if (heading) {
    return heading.length > 32 ? `${heading.slice(0, 29)}...` : heading;
  }
  return BLOCK_TYPE_LABELS[node.type] ?? node.type;
}

export function findNodeById(nodes: BuilderNode[], id: string | null | undefined): BuilderNode | null {
  if (!id) return null;
  for (const node of nodes) {
    if (node.id === id) return node;
    if (node.children?.length) {
      const match = findNodeById(node.children, id);
      if (match) return match;
    }
  }
  return null;
}

export function findParentNode(nodes: BuilderNode[], childId: string): BuilderNode | null {
  for (const node of nodes) {
    if (node.children?.some((child) => child.id === childId)) {
      return node;
    }
    if (node.children?.length) {
      const nested = findParentNode(node.children, childId);
      if (nested) return nested;
    }
  }
  return null;
}

export function updateNodeById(
  nodes: BuilderNode[],
  id: string,
  updater: (node: BuilderNode) => BuilderNode,
): BuilderNode[] {
  return nodes.map((node) => {
    if (node.id === id) return updater(node);
    if (node.children?.length) {
      return { ...node, children: updateNodeById(node.children, id, updater) };
    }
    return node;
  });
}

export function cloneNodeWithFreshIds(node: BuilderNode): BuilderNode {
  return {
    ...JSON.parse(JSON.stringify(node)),
    id: generateBlockId('blk'),
    locked: false,
    children: node.children ? node.children.map(cloneNodeWithFreshIds) : undefined,
  };
}

export function countCatalogBlocks(nodes: BuilderNode[]): number {
  let total = 0;
  for (const node of nodes) {
    if (
      ['catalog', 'product_showcase', 'menu_board'].includes(node.type)
      && (node.visibility.desktop || node.visibility.tablet || node.visibility.mobile)
    ) {
      total += 1;
    }
    if (node.children?.length) {
      total += countCatalogBlocks(node.children);
    }
  }
  return total;
}

export function canRemoveNode(nodes: BuilderNode[], targetId: string, isHomePage = true): boolean {
  const target = findNodeById(nodes, targetId);
  if (!target || target.locked) return false;
  if (
    isHomePage
    && ['catalog', 'product_showcase', 'menu_board'].includes(target.type)
    && countCatalogBlocks(nodes) <= 1
  ) {
    return false;
  }
  // Prevent removing the last tab_panel or last column inside a 1-item parent
  const parent = findParentNode(nodes, targetId);
  if (parent && (parent.type === 'columns' || parent.type === 'tabs') && (parent.children?.length ?? 0) <= 1) {
    return false;
  }
  return true;
}

export function removeNodeById(nodes: BuilderNode[], targetId: string, isHomePage = true): BuilderNode[] {
  if (!canRemoveNode(nodes, targetId, isHomePage)) return nodes;
  return nodes
    .filter((node) => node.id !== targetId)
    .map((node) => (node.children ? { ...node, children: removeNodeById(node.children, targetId, isHomePage) } : node));
}

export function duplicateNodeById(nodes: BuilderNode[], targetId: string): { nodes: BuilderNode[]; newId: string | null } {
  const target = findNodeById(nodes, targetId);
  if (!target) return { nodes, newId: null };
  // Built-in single-instance storefront sections (except catalog/custom blocks) can still be duplicated or kept clean:
  const cloned = cloneNodeWithFreshIds(target);
  if (cloned.label) cloned.label = `${cloned.label} (Copy)`;

  const insertAfter = (list: BuilderNode[]): BuilderNode[] => {
    const idx = list.findIndex((item) => item.id === targetId);
    if (idx >= 0) {
      const copy = [...list];
      copy.splice(idx + 1, 0, cloned);
      return copy;
    }
    return list.map((item) => (item.children ? { ...item, children: insertAfter(item.children) } : item));
  };

  return { nodes: insertAfter(nodes), newId: cloned.id };
}

export function moveSiblingOffset(nodes: BuilderNode[], targetId: string, offset: -1 | 1): BuilderNode[] {
  const idx = nodes.findIndex((item) => item.id === targetId);
  if (idx >= 0) {
    const nextIdx = idx + offset;
    if (nextIdx < 0 || nextIdx >= nodes.length) return nodes;
    const copy = [...nodes];
    [copy[idx], copy[nextIdx]] = [copy[nextIdx], copy[idx]];
    return copy;
  }
  return nodes.map((item) => (item.children ? { ...item, children: moveSiblingOffset(item.children, targetId, offset) } : item));
}

function isDescendant(node: BuilderNode, candidateId: string): boolean {
  if (node.id === candidateId) return true;
  return Boolean(node.children?.some((child) => isDescendant(child, candidateId)));
}

export function moveNodeInTree(
  nodes: BuilderNode[],
  draggedId: string,
  targetId: string,
  placement: 'before' | 'after' | 'inside',
): BuilderNode[] {
  if (draggedId === targetId) return nodes;
  const dragged = findNodeById(nodes, draggedId);
  const target = findNodeById(nodes, targetId);
  if (!dragged || !target || dragged.locked) return nodes;
  if (isDescendant(dragged, targetId)) return nodes;

  // Built-in top-level sections stay at root level unless placed before/after another root node
  if (isBuiltinSectionBlock(dragged.type) && placement === 'inside') {
    return nodes;
  }

  // Extract dragged without catalog-guard blocking
  const strip = (list: BuilderNode[]): BuilderNode[] =>
    list
      .filter((n) => n.id !== draggedId)
      .map((n) => (n.children ? { ...n, children: strip(n.children) } : n));

  const withoutDragged = strip(nodes);

  if (placement === 'inside' && isContainerBlock(target.type)) {
    return updateNodeById(withoutDragged, targetId, (container) => ({
      ...container,
      children: [...(container.children ?? []), dragged],
    }));
  }

  const insertRelative = (list: BuilderNode[]): BuilderNode[] => {
    const idx = list.findIndex((item) => item.id === targetId);
    if (idx >= 0) {
      const copy = [...list];
      copy.splice(placement === 'before' ? idx : idx + 1, 0, dragged);
      return copy;
    }
    return list.map((item) => (item.children ? { ...item, children: insertRelative(item.children) } : item));
  };

  return insertRelative(withoutDragged);
}

export function insertBlockSmart(
  nodes: BuilderNode[],
  newBlock: BuilderNode,
  selectedId: string | null,
): BuilderNode[] {
  // Built-in sections, commerce section bands, or top-level section bands always insert at root after the root ancestor of selectedId
  if (isBuiltinSectionBlock(newBlock.type) || isCommerceSectionBlock(newBlock.type) || newBlock.type === 'section') {
    if (!selectedId) return [...nodes, newBlock];
    const rootIdx = nodes.findIndex((root) => isDescendant(root, selectedId));
    if (rootIdx >= 0) {
      const copy = [...nodes];
      copy.splice(rootIdx + 1, 0, newBlock);
      return copy;
    }
    return [...nodes, newBlock];
  }

  if (selectedId) {
    const selected = findNodeById(nodes, selectedId);
    // If a container that accepts general children is selected, append directly inside it!
    if (
      selected
      && ['section', 'column', 'stack', 'card', 'tab_panel', 'accordion_item', 'button_group'].includes(selected.type)
      && (selected.type !== 'button_group' || newBlock.type === 'button')
    ) {
      return updateNodeById(nodes, selected.id, (container) => ({
        ...container,
        children: [...(container.children ?? []), newBlock],
      }));
    }

    // If an atomic block inside a container is selected, insert right after it inside the same container!
    const parent = findParentNode(nodes, selectedId);
    if (parent && ['section', 'column', 'stack', 'card', 'tab_panel', 'accordion_item'].includes(parent.type)) {
      return updateNodeById(nodes, parent.id, (container) => {
        const list = [...(container.children ?? [])];
        const idx = list.findIndex((c) => c.id === selectedId);
        list.splice(idx >= 0 ? idx + 1 : list.length, 0, newBlock);
        return { ...container, children: list };
      });
    }
  }

  // Otherwise wrap atomic/container block cleanly inside a new root `section` so spacing and container width work automatically!
  const wrapperSection: BuilderNode = {
    id: generateBlockId('sec'),
    type: 'section',
    label: `${BLOCK_TYPE_LABELS[newBlock.type]} Section`,
    visibility: { desktop: true, tablet: true, mobile: true },
    props: { layout: 'default', alignment: 'left', spacing: 'normal' },
    style: { base: {} },
    children: [newBlock],
  };

  return insertBlockSmart(nodes, wrapperSection, selectedId);
}

const defaultVisibility = (): BlockVisibility => ({ desktop: true, tablet: true, mobile: true });

export function createColumnsBlock(
  preset: '2-equal' | '3-equal' | '4-equal' | '60-40' | '40-60' | 'bento-3' = '2-equal',
): BuilderNode {
  const count = preset === '4-equal' ? 4 : preset === '3-equal' || preset === 'bento-3' ? 3 : 2;
  const cols: BuilderNode[] = Array.from({ length: count }, (_, index) => ({
    id: generateBlockId('col'),
    type: 'column',
    label: `Column ${index + 1}`,
    visibility: defaultVisibility(),
    props: {},
    style: { base: { paddingTop: 12, paddingBottom: 12 } },
    children: [
      {
        id: generateBlockId('blk'),
        type: 'heading',
        visibility: defaultVisibility(),
        props: { text: `Column ${index + 1} heading`, level: 'h3' },
        style: { base: {} },
      },
      {
        id: generateBlockId('blk'),
        type: 'text',
        visibility: defaultVisibility(),
        props: { text: 'Double-click to edit this column copy or drop images, cards, and buttons inside.' },
        style: { base: {} },
      },
    ],
  }));

  return {
    id: generateBlockId('cols'),
    type: 'columns',
    label: preset === 'bento-3' ? 'Bento 3-Card Grid' : `${count}-Column Grid`,
    visibility: defaultVisibility(),
    props: { preset, mobileLayout: 'stack', tabletLayout: '2-col' },
    style: { base: { gap: 24 } },
    children: cols,
  };
}

export function createBlockByType(type: BuilderBlockType): BuilderNode {
  switch (type) {
    case 'section':
      return {
        id: generateBlockId('sec'),
        type: 'section',
        label: 'Custom Section',
        visibility: defaultVisibility(),
        props: { layout: 'default', alignment: 'left', spacing: 'normal' },
        style: { base: { paddingTop: 32, paddingBottom: 32 } },
        children: [
          {
            id: generateBlockId('blk'),
            type: 'heading',
            visibility: defaultVisibility(),
            props: { text: 'Tell your campus story', level: 'h2' },
            style: { base: {} },
          },
          {
            id: generateBlockId('blk'),
            type: 'text',
            visibility: defaultVisibility(),
            props: { text: 'Add columns, images, cards, tabs, or buttons inside this section.' },
            style: { base: {} },
          },
        ],
      };
    case 'columns':
      return createColumnsBlock('2-equal');
    case 'stack':
      return {
        id: generateBlockId('stk'),
        type: 'stack',
        label: 'Flex Stack',
        visibility: defaultVisibility(),
        props: { direction: 'vertical', wrap: false },
        style: { base: { gap: 14 } },
        children: [
          {
            id: generateBlockId('blk'),
            type: 'heading',
            visibility: defaultVisibility(),
            props: { text: 'Stacked content group', level: 'h3' },
            style: { base: {} },
          },
        ],
      };
    case 'card':
      return {
        id: generateBlockId('crd'),
        type: 'card',
        label: 'Content Card',
        visibility: defaultVisibility(),
        props: { variant: 'card' },
        style: { base: { paddingTop: 24, paddingRight: 24, paddingBottom: 24, paddingLeft: 24, borderRadius: 18, boxShadow: 'soft' } },
        children: [
          {
            id: generateBlockId('blk'),
            type: 'badge',
            visibility: defaultVisibility(),
            props: { text: 'HIGHLIGHT' },
            style: { base: {} },
          },
          {
            id: generateBlockId('blk'),
            type: 'heading',
            visibility: defaultVisibility(),
            props: { text: 'Card headline', level: 'h3' },
            style: { base: {} },
          },
          {
            id: generateBlockId('blk'),
            type: 'text',
            visibility: defaultVisibility(),
            props: { text: 'Spotlight a service, pickup perk, or product story inside an elevated card.' },
            style: { base: {} },
          },
        ],
      };
    case 'tabs': {
      const tab1Id = generateBlockId('tab');
      const tab2Id = generateBlockId('tab');
      return {
        id: generateBlockId('tabs'),
        type: 'tabs',
        label: 'Interactive Tabs',
        visibility: defaultVisibility(),
        props: {
          tabs: [
            { id: tab1Id, label: 'How Ordering Works' },
            { id: tab2Id, label: 'Hall Delivery & Pickup' },
          ],
        },
        style: { base: {} },
        children: [
          {
            id: tab1Id,
            type: 'tab_panel',
            label: 'How Ordering Works',
            visibility: defaultVisibility(),
            props: { title: 'How Ordering Works' },
            style: { base: { paddingTop: 18, paddingBottom: 18 } },
            children: [
              {
                id: generateBlockId('blk'),
                type: 'text',
                visibility: defaultVisibility(),
                props: { text: 'Place your order online or via WhatsApp and get instant confirmation.' },
                style: { base: {} },
              },
            ],
          },
          {
            id: tab2Id,
            type: 'tab_panel',
            label: 'Hall Delivery & Pickup',
            visibility: defaultVisibility(),
            props: { title: 'Hall Delivery & Pickup' },
            style: { base: { paddingTop: 18, paddingBottom: 18 } },
            children: [
              {
                id: generateBlockId('blk'),
                type: 'text',
                visibility: defaultVisibility(),
                props: { text: 'Fast drop-offs across all Covenant University halls of residence.' },
                style: { base: {} },
              },
            ],
          },
        ],
      };
    }
    case 'accordion':
      return {
        id: generateBlockId('acc'),
        type: 'accordion',
        label: 'FAQ Accordion',
        visibility: defaultVisibility(),
        props: {},
        style: { base: {} },
        children: [
          {
            id: generateBlockId('aci'),
            type: 'accordion_item',
            label: 'FAQ Question 1',
            visibility: defaultVisibility(),
            props: { title: 'How fast is campus delivery?', defaultOpen: true },
            style: { base: {} },
            children: [
              {
                id: generateBlockId('blk'),
                type: 'text',
                visibility: defaultVisibility(),
                props: { text: 'Same-day delivery to all student halls when ordered during opening hours.' },
                style: { base: {} },
              },
            ],
          },
          {
            id: generateBlockId('aci'),
            type: 'accordion_item',
            label: 'FAQ Question 2',
            visibility: defaultVisibility(),
            props: { title: 'Can I pick up my order in person?', defaultOpen: false },
            style: { base: {} },
            children: [
              {
                id: generateBlockId('blk'),
                type: 'text',
                visibility: defaultVisibility(),
                props: { text: 'Yes! Choose campus pickup at checkout and we will coordinate the exact spot.' },
                style: { base: {} },
              },
            ],
          },
        ],
      };
    case 'button_group':
      return {
        id: generateBlockId('btng'),
        type: 'button_group',
        label: 'Button Group',
        visibility: defaultVisibility(),
        props: {},
        style: { base: { gap: 12 } },
        children: [
          {
            id: generateBlockId('btn'),
            type: 'button',
            visibility: defaultVisibility(),
            props: { label: 'Shop collection', href: '#shopfront-products', variant: 'primary' },
            style: { base: {} },
          },
          {
            id: generateBlockId('btn'),
            type: 'button',
            visibility: defaultVisibility(),
            props: { label: 'Explore marketplace', href: '/explore', variant: 'outline' },
            style: { base: {} },
          },
        ],
      };
    case 'badge':
      return {
        id: generateBlockId('blk'),
        type: 'badge',
        visibility: defaultVisibility(),
        props: { text: 'NEW ON CAMPUS', icon: 'sparkles' },
        style: { base: {} },
      };
    case 'heading':
      return {
        id: generateBlockId('blk'),
        type: 'heading',
        visibility: defaultVisibility(),
        props: { text: 'Fresh campus drops', level: 'h2' },
        style: { base: {} },
      };
    case 'text':
      return {
        id: generateBlockId('blk'),
        type: 'text',
        visibility: defaultVisibility(),
        props: { text: 'Write clear, friendly copy about your products, turnaround time, or campus story. Use **bold** or *italic* formatting anytime.' },
        style: { base: {} },
      };
    case 'button':
      return {
        id: generateBlockId('blk'),
        type: 'button',
        visibility: defaultVisibility(),
        props: { label: 'Browse products', href: '#shopfront-products', variant: 'primary' },
        style: { base: {} },
      };
    case 'image':
      return {
        id: generateBlockId('blk'),
        type: 'image',
        visibility: defaultVisibility(),
        props: { imagePath: null, imageUrl: null, aspectRatio: '16:9', focalX: 50, focalY: 50, altText: '', caption: '' },
        style: { base: { borderRadius: 18 } },
      };
    case 'callout':
      return {
        id: generateBlockId('blk'),
        type: 'callout',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'LIMITED OFFER',
          heading: 'Weekend campus special',
          description: 'Highlight an upcoming drop, bundle discount, or free hall delivery threshold.',
          buttonLabel: 'Shop now',
          buttonUrl: '#shopfront-products',
        },
        style: { base: { borderRadius: 20 } },
      };
    case 'icon_list':
      return {
        id: generateBlockId('blk'),
        type: 'icon_list',
        label: 'Feature Perks List',
        visibility: defaultVisibility(),
        props: {
          items: [
            { id: generateBlockId('itm'), icon: 'shield-check', title: 'Student-verified quality', text: 'Checked and packed right here on campus.' },
            { id: generateBlockId('itm'), icon: 'truck', title: 'Fast hall drop-offs', text: 'Convenient pickup or hall delivery slots.' },
            { id: generateBlockId('itm'), icon: 'sparkles', title: 'Secure checkout', text: 'Pay online via Paystack or order on WhatsApp.' },
          ],
        },
        style: { base: {} },
      };
    case 'divider':
      return {
        id: generateBlockId('blk'),
        type: 'divider',
        visibility: defaultVisibility(),
        props: { lineStyle: 'solid' },
        style: { base: {} },
      };
    case 'spacer':
      return {
        id: generateBlockId('blk'),
        type: 'spacer',
        visibility: defaultVisibility(),
        props: { height: 44 },
        style: { base: {} },
      };
    case 'hero_carousel':
      return {
        id: generateBlockId('hcar'),
        type: 'hero_carousel',
        label: 'Smart Query Hero Carousel',
        visibility: defaultVisibility(),
        props: {
          mode: 'smart_products',
          smartQuery: 'promo_priority',
          subcategory: '',
          maxSlides: 5,
          autoplay: true,
          eyebrow: 'FEATURED DROP',
          buttonLabel: 'Shop deal',
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'product_showcase':
      return {
        id: generateBlockId('pshw'),
        type: 'product_showcase',
        label: 'Smart Product Carousel',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'SPOTLIGHT PICKS',
          heading: 'Trending & Discounted Deals',
          description: 'Automatically curated from live inventory, prioritizing active discounts.',
          displayMode: 'carousel',
          smartQuery: 'promo_priority',
          subcategory: '',
          limit: 6,
          columns: 3,
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'product_spotlight':
      return {
        id: generateBlockId('pspt'),
        type: 'product_spotlight',
        label: 'Product Spotlight',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'EDITOR PICK',
          productId: 0,
          smartQuery: 'promo_priority',
          buttonLabel: 'Add to cart',
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'menu_board':
      return {
        id: generateBlockId('menu'),
        type: 'menu_board',
        label: 'Menu & Services Board',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'MENU & RATES',
          heading: 'Freshly Prepared & Ready to Order',
          description: 'Quick-add items and services straight to your campus order.',
          smartQuery: 'promo_priority',
          subcategory: '',
          limit: 12,
          showAddButton: true,
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'category_tiles':
      return {
        id: generateBlockId('cats'),
        type: 'category_tiles',
        label: 'Category Tiles',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'BROWSE BY COLLECTION',
          heading: 'Shop by Category',
          mode: 'auto',
          tiles: [],
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'flash_countdown':
      return {
        id: generateBlockId('cntd'),
        type: 'flash_countdown',
        label: 'Flash Sale Countdown',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'LIMITED-TIME CAMPUS DROP',
          heading: 'Flash deal ends soon - grab yours before time runs out',
          description: 'Discounted prices update automatically at checkout.',
          targetDate: '',
          buttonLabel: 'Shop promo items',
          buttonUrl: '#shopfront-products',
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'coupon_bar':
      return {
        id: generateBlockId('cpn'),
        type: 'coupon_bar',
        label: 'Coupon Promo Strip',
        visibility: defaultVisibility(),
        props: {
          mode: 'auto',
          eyebrow: 'CAMPUS VOUCHER',
          heading: 'Tap to copy your store discount code for checkout',
          couponCode: '',
          discountLabel: '',
          layout: 'default',
          spacing: 'compact',
        },
        style: { base: {} },
      };
    case 'reviews_showcase':
      return {
        id: generateBlockId('revs'),
        type: 'reviews_showcase',
        label: 'Verified Reviews',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'STUDENT FEEDBACK',
          heading: 'What campus buyers are saying',
          displayMode: 'carousel',
          limit: 6,
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'lookbook_gallery':
      return {
        id: generateBlockId('gal'),
        type: 'lookbook_gallery',
        label: 'Lookbook Gallery',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'LOOKBOOK',
          heading: 'Inside the Collection',
          displayMode: 'grid',
          columns: 3,
          images: [],
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'before_after':
      return {
        id: generateBlockId('ba'),
        type: 'before_after',
        label: 'Before / After Slider',
        visibility: defaultVisibility(),
        props: {
          eyebrow: 'TRANSFORMATION',
          heading: 'Drag to compare Before & After',
          beforeLabel: 'Before',
          afterLabel: 'After',
          beforeImagePath: null,
          afterImagePath: null,
          initialPosition: 50,
          layout: 'default',
          spacing: 'normal',
        },
        style: { base: {} },
      };
    case 'marquee':
      return {
        id: generateBlockId('mrq'),
        type: 'marquee',
        label: 'Scrolling Marquee Ticker',
        visibility: defaultVisibility(),
        props: {
          marqueeItems: [
            'SAME-DAY HALL DELIVERY',
            'PAYSTACK VERIFIED CHECKOUT',
            'STUDENT DISCOUNTS LIVE',
            'CAMPUS PICKUP AVAILABLE',
          ],
          separator: '✦',
          speed: 28,
          layout: 'full',
          spacing: 'compact',
        },
        style: { base: {} },
      };
    case 'trust_bar':
      return {
        id: generateBlockId('trst'),
        type: 'trust_bar',
        label: 'Trust & Stats Bar',
        visibility: defaultVisibility(),
        props: {
          items: [
            { id: generateBlockId('tr'), icon: 'shield-check', title: 'Campus Verified', text: 'Trusted student-run storefront' },
            { id: generateBlockId('tr'), icon: 'truck', title: 'Hall Delivery & Pickup', text: 'Serving all CU residence halls' },
            { id: generateBlockId('tr'), icon: 'lock', title: 'Secure Checkout', text: 'Paystack & direct seller chat' },
            { id: generateBlockId('tr'), icon: 'sparkles', title: 'Fresh Drops', text: 'Updated live as stock arrives' },
          ],
          layout: 'default',
          spacing: 'compact',
        },
        style: { base: {} },
      };
    default:
      return {
        id: type,
        type,
        visibility: defaultVisibility(),
        props: { layout: 'default', alignment: 'left', spacing: 'normal' },
        style: { base: {} },
      };
  }
}

export interface SectionPresetDefinition {
  key: string;
  label: string;
  description: string;
  build: () => BuilderNode;
}

export const SECTION_PRESETS: SectionPresetDefinition[] = [
  {
    key: 'split_story',
    label: '60/40 Split Story & Image',
    description: 'Two-column editorial feature with badge, heading, text, CTA, and media slot',
    build: () => ({
      id: generateBlockId('sec'),
      type: 'section',
      label: 'Split Brand Story',
      visibility: defaultVisibility(),
      props: { layout: 'default', alignment: 'left', spacing: 'spacious' },
      style: { base: {} },
      children: [
        {
          id: generateBlockId('cols'),
          type: 'columns',
          label: '60/40 Split Columns',
          visibility: defaultVisibility(),
          props: { preset: '60-40', mobileLayout: 'stack', tabletLayout: '2-col' },
          style: { base: { gap: 32, alignItems: 'center' } },
          children: [
            {
              id: generateBlockId('col'),
              type: 'column',
              label: 'Story Copy',
              visibility: defaultVisibility(),
              props: {},
              style: { base: {} },
              children: [
                { id: generateBlockId('blk'), type: 'badge', visibility: defaultVisibility(), props: { text: 'OUR CRAFT', icon: 'sparkles' }, style: { base: {} } },
                { id: generateBlockId('blk'), type: 'heading', visibility: defaultVisibility(), props: { text: 'Designed for campus everyday life.', level: 'h2' }, style: { base: { marginTop: 10 } } },
                { id: generateBlockId('blk'), type: 'text', visibility: defaultVisibility(), props: { text: 'Share what makes your products or services special, how orders are prepared, and why students love shopping with you.' }, style: { base: { marginTop: 12 } } },
                { id: generateBlockId('blk'), type: 'button', visibility: defaultVisibility(), props: { label: 'Explore collection', href: '#shopfront-products', variant: 'primary' }, style: { base: { marginTop: 18 } } },
              ],
            },
            {
              id: generateBlockId('col'),
              type: 'column',
              label: 'Feature Image',
              visibility: defaultVisibility(),
              props: {},
              style: { base: {} },
              children: [
                { id: generateBlockId('blk'), type: 'image', visibility: defaultVisibility(), props: { imagePath: null, aspectRatio: '4:5', focalX: 50, focalY: 50 }, style: { base: { borderRadius: 22 } } },
              ],
            },
          ],
        },
      ],
    }),
  },
  {
    key: 'value_props_3col',
    label: '3-Column Value Perks',
    description: 'Three elevated cards highlighting your delivery, quality, and campus perks',
    build: () => ({
      id: generateBlockId('sec'),
      type: 'section',
      label: '3-Card Value Perks',
      visibility: defaultVisibility(),
      props: { layout: 'default', alignment: 'left', spacing: 'normal' },
      style: { base: {} },
      children: [
        {
          id: generateBlockId('cols'),
          type: 'columns',
          label: '3-Column Cards',
          visibility: defaultVisibility(),
          props: { preset: '3-equal', mobileLayout: 'stack', tabletLayout: '2-col' },
          style: { base: { gap: 20 } },
          children: [
            ['FAST PICKUP', 'Ready when you are', 'Convenient hall collection points between classes.'],
            ['STUDENT PRICING', 'Fair campus rates', 'Transparent prices and exclusive bundle deals.'],
            ['TRUSTED SELLER', 'Direct chat support', 'Quick updates from checkout right to delivery.'],
          ].map(([tag, title, copy], i) => ({
            id: generateBlockId('col'),
            type: 'column',
            label: `Perk Column ${i + 1}`,
            visibility: defaultVisibility(),
            props: {},
            style: { base: {} },
            children: [
              {
                id: generateBlockId('crd'),
                type: 'card',
                label: title,
                visibility: defaultVisibility(),
                props: { variant: 'card' },
                style: { base: { paddingTop: 22, paddingRight: 22, paddingBottom: 22, paddingLeft: 22, borderRadius: 18, boxShadow: 'soft' } },
                children: [
                  { id: generateBlockId('blk'), type: 'badge', visibility: defaultVisibility(), props: { text: tag }, style: { base: {} } },
                  { id: generateBlockId('blk'), type: 'heading', visibility: defaultVisibility(), props: { text: title, level: 'h3' }, style: { base: { marginTop: 10 } } },
                  { id: generateBlockId('blk'), type: 'text', visibility: defaultVisibility(), props: { text: copy }, style: { base: { marginTop: 8 } } },
                ],
              },
            ],
          })),
        },
      ],
    }),
  },
  {
    key: 'bento_showcase',
    label: 'Bento 3-Tile Showcase',
    description: 'Asymmetric Bento grid with one large feature card and two stacked side tiles',
    build: () => ({
      id: generateBlockId('sec'),
      type: 'section',
      label: 'Bento Showcase',
      visibility: defaultVisibility(),
      props: { layout: 'default', alignment: 'left', spacing: 'normal' },
      style: { base: {} },
      children: [createColumnsBlock('bento-3')],
    }),
  },
  {
    key: 'faq_section',
    label: 'FAQ & Ordering Guide',
    description: 'Centered heading paired with an interactive collapsible FAQ accordion',
    build: () => ({
      id: generateBlockId('sec'),
      type: 'section',
      label: 'FAQ Section',
      visibility: defaultVisibility(),
      props: { layout: 'default', alignment: 'left', spacing: 'normal' },
      style: { base: {} },
      children: [
        { id: generateBlockId('blk'), type: 'badge', visibility: defaultVisibility(), props: { text: 'FREQUENT QUESTIONS' }, style: { base: {} } },
        { id: generateBlockId('blk'), type: 'heading', visibility: defaultVisibility(), props: { text: 'Everything you need to know before ordering.', level: 'h2' }, style: { base: { marginTop: 8, marginBottom: 18 } } },
        createBlockByType('accordion'),
      ],
    }),
  },
  {
    key: 'gradient_promo_banner',
    label: 'Gradient Spotlight Banner',
    description: 'Bold gradient band with headline, offer details, and high-contrast button',
    build: () => ({
      id: generateBlockId('sec'),
      type: 'section',
      label: 'Gradient Promo Band',
      visibility: defaultVisibility(),
      props: { layout: 'card', alignment: 'center', spacing: 'spacious' },
      style: {
        base: {
          backgroundGradient: 'linear-gradient(135deg, #064E3B 0%, #0F172A 100%)',
          textColor: '#FFFFFF',
          paddingTop: 44,
          paddingBottom: 44,
          paddingLeft: 28,
          paddingRight: 28,
          borderRadius: 24,
        },
      },
      children: [
        {
          id: generateBlockId('stk'),
          type: 'stack',
          label: 'Banner Content',
          visibility: defaultVisibility(),
          props: { direction: 'vertical' },
          style: { base: { alignItems: 'center', textAlign: 'center', gap: 12 } },
          children: [
            { id: generateBlockId('blk'), type: 'badge', visibility: defaultVisibility(), props: { text: 'CAMPUS DROP', icon: 'sparkles' }, style: { base: { color: '#FDE047' } } },
            { id: generateBlockId('blk'), type: 'heading', visibility: defaultVisibility(), props: { text: 'New semester collection is now live.', level: 'h2' }, style: { base: { color: '#FFFFFF' } } },
            { id: generateBlockId('blk'), type: 'text', visibility: defaultVisibility(), props: { text: 'Limited quantities available for instant campus pickup and hall delivery.' }, style: { base: { color: '#E2E8F0', maxWidth: 560 } } },
            { id: generateBlockId('blk'), type: 'button', visibility: defaultVisibility(), props: { label: 'Shop the drop', href: '#shopfront-products', variant: 'primary' }, style: { base: { backgroundColor: '#FBBF24', color: '#1C1917', marginTop: 8 } } },
          ],
        },
      ],
    }),
  },
];


export interface SmartQueryProductLike {
  id: number;
  name: string;
  slug: string;
  description?: string | null;
  subcategory?: string | null;
  promoTag?: string | null;
  promoEndsAt?: string | null;
  price: number;
  originalPrice?: number | null;
  stock: number;
  imageUrl?: string | null;
  isPreorder?: boolean;
  isService?: boolean;
  serviceDurationMinutes?: number | null;
}

export interface EnrichedSmartProduct<T extends SmartQueryProductLike> {
  product: T;
  hasDiscount: boolean;
  discountPercent: number;
  savingsAmount: number;
  hasPromo: boolean;
}

/**
 * Shared Smart Query engine powering Smart Query Hero Carousels, Product Showcases,
 * Single Product Spotlights, and Menu Boards.
 */
export function resolveSmartQueryProducts<T extends SmartQueryProductLike>(
  allProducts: T[],
  query: SmartProductQuery = 'promo_priority',
  options: { subcategory?: string; limit?: number } = {},
): EnrichedSmartProduct<T>[] {
  const limit = Math.max(1, Math.min(48, options.limit ?? 6));
  const subcat = (options.subcategory ?? '').trim().toLowerCase();

  const enriched: EnrichedSmartProduct<T>[] = allProducts.map((product) => {
    const base = typeof product.originalPrice === 'number' && product.originalPrice > product.price
      ? product.originalPrice
      : product.price;
    const hasDiscount = base > 0 && product.price < base;
    const discountPercent = hasDiscount
      ? Math.max(1, Math.min(99, Math.round((1 - product.price / base) * 100)))
      : 0;
    const savingsAmount = hasDiscount ? Math.round((base - product.price) * 100) / 100 : 0;
    const hasPromo = hasDiscount || Boolean(product.promoTag && product.promoTag.trim());
    return { product, hasDiscount, discountPercent, savingsAmount, hasPromo };
  });

  let filtered = enriched;
  if (query === 'on_promo') {
    filtered = enriched.filter((e) => e.hasPromo);
  } else if (query === 'in_stock') {
    filtered = enriched.filter((e) => e.product.stock > 0);
  } else if (query === 'preorders') {
    filtered = enriched.filter((e) => Boolean(e.product.isPreorder));
  } else if (query === 'subcategory' && subcat) {
    filtered = enriched.filter((e) => (e.product.subcategory ?? '').trim().toLowerCase() === subcat);
  }

  // If subcategory filter was also supplied alongside another smartQuery, apply it cleanly
  if (query !== 'subcategory' && subcat) {
    filtered = filtered.filter((e) => (e.product.subcategory ?? '').trim().toLowerCase() === subcat);
  }

  const sorted = [...filtered].sort((a, b) => {
    if (query === 'price_asc') return a.product.price - b.product.price;
    if (query === 'price_desc') return b.product.price - a.product.price;
    if (query === 'newest') return b.product.id - a.product.id;

    // Default & promo_priority: highest discount % OFF first, then promoTag, then in-stock, then newest
    if (a.hasDiscount !== b.hasDiscount) return b.hasDiscount ? 1 : -1;
    if (a.discountPercent !== b.discountPercent) return b.discountPercent - a.discountPercent;
    if (a.hasPromo !== b.hasPromo) return b.hasPromo ? 1 : -1;
    if ((a.product.stock > 0) !== (b.product.stock > 0)) return b.product.stock > 0 ? 1 : -1;
    return b.product.id - a.product.id;
  });

  return sorted.slice(0, limit);
}
