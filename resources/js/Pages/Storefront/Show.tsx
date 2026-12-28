import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import type {
  CSSProperties,
  DragEvent as ReactDragEvent,
  FormEvent,
  MouseEvent as ReactMouseEvent,
  PointerEvent as ReactPointerEvent,
  ReactNode,
} from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import ReviewsSection, { type StorefrontReviewItem } from '../../Components/ReviewsSection';
import type { CheckoutContactMethod } from '../../Components/StorefrontCheckout';
import SiteLayout, { type StorefrontChromeConfig } from '../../Components/SiteLayout';
import { formatDate, formatNaira, productHref } from '../../lib/format';
import { useCampusCart } from '../../lib/cart';
import { searchMatches } from '../../lib/search';
import { elementCss, type ElementAppearance } from '../../lib/storefrontElements';
import {
  BLOCK_TYPE_LABELS,
  canRemoveNode,
  duplicateNodeById,
  findNodeById,
  isBuiltinSectionBlock,
  isCommerceSectionBlock,
  isContainerBlock,
  moveSiblingOffset,
  removeNodeById,
  resolveSmartQueryProducts,
  updateNodeById,
  type BlockStyleLayer,
  type BuilderBreakpoint,
  type BuilderNode,
  type BuilderPageTree,
  type BuilderSelection,
  type BuilderSticker,
  type BuilderThemeConfig,
  type CategoryTileItem,
  type HeroCustomSlide,
  type IconListItem,
  type LookbookGalleryItem,
  type SmartProductQuery,
  type StoreActiveCoupon,
  type TabMetaItem,
} from '../../lib/storeBuilderTypes';
import { collectFontsFromBuilder, compileBuilderScopedCss } from '../../lib/storeBuilderCss';
import { buildGoogleFontsUrl, resolveFontStack } from '../../lib/storeThemeCatalog';
import type { ProductPreview, SharedProps, StorePreview } from '../../types';

interface StorefrontProps {
  editorPreview: boolean;
  previewDraft?: boolean;
  builderVersion?: number;
  v2Tree?: BuilderPageTree | null;
  themeConfig?: BuilderThemeConfig | null;
  googleFontsUrl?: string | null;
  currentPage?: {
    slug: string;
    title: string;
    isHome: boolean;
  };
  activeCoupons?: StoreActiveCoupon[];
  storefrontChrome: StorefrontChromeConfig & {
    elements: { target: string; style: Partial<ElementAppearance>; content?: string | null }[];
  };
  layout: StorefrontLayoutConfig;
  socialMeta: {
    title: string;
    description: string;
    imageUrl: string;
    url: string;
  };
  store: StorePreview & {
    isOwnStore?: boolean;
    whatsappNumber: string | null;
    tagline: string | null;
    businessType: string;
    subcategories: string[];
    colorPreset?: string | null;
    accentColor: string;
    backgroundColor: string;
    surfaceColor: string;
    textColor: string;
    mutedTextColor: string;
    borderColor: string;
    headingFont?: string;
    bodyFont?: string;
    headingFontStack?: string;
    bodyFontStack?: string;
    buttonRadius?: 'pill' | 'rounded' | 'sharp';
    cardStyle?: 'elevated' | 'bordered' | 'flat' | 'glass';
    containerWidth?: 'narrow' | 'standard' | 'wide';
    bannerStyle: string;
    layoutStyle: string;
    announcementBanner: string | null;
    instagramHandle: string | null;
    telegramHandle: string | null;
    snapchatHandle: string | null;
    tiktokHandle?: string | null;
    campusZone: string | null;
    pickupLocation: string | null;
    deliveryZones: { name: string; fee: number }[];
    offersPickup: boolean;
    offersDelivery: boolean;
    prepOrDeliveryTime: string | null;
    operatingHours: Record<string, { open: boolean; start: string; end: string }>;
    isOpenNow?: boolean;
    hoursStatusLabel?: string | null;
    acceptsWhatsappOrders: boolean;
    onlineCheckoutEnabled: boolean;
    onlineCheckoutAvailable: boolean;
    onlineCheckoutMessage: string | null;
    paystackCommissionPercentage: number;
    returnPolicy: string | null;
    orderInstructions: string | null;
  };
  products: Omit<ProductPreview, 'store'>[];
  ratingSummary?: { average: number; count: number };
  canReviewStore?: boolean;
  hasReviewedStore?: boolean;
  reviews?: StorefrontReviewItem[];
}

type StorefrontLayoutSection = {
  id: string;
  type: 'hero' | 'announcement' | 'shop_details' | 'catalog' | 'contact' | 'campus_details' | 'hours' | 'policies' | 'call_to_action' | 'custom';
  enabled: boolean;
  content: Record<string, string | null>;
  style: Record<string, string | null>;
};

type StorefrontLayoutConfig = {
  version: number;
  sections: StorefrontLayoutSection[];
  footer: { copyrightText: string; links: { id: string; type: string; label: string; url: string }[] };
  elements: { target: string; style: Partial<ElementAppearance>; content?: string | null }[];
  stickers: StoreSticker[];
};

type StoreSticker = {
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
};

type EditorStickerDrag = {
  id: string;
  mode: 'move' | 'resize' | 'rotate';
  containerEl: HTMLElement;
  startX: number;
  startY: number;
  startStickerX: number;
  startStickerY: number;
  startSize: number;
  startRotation: number;
  startAngle: number;
};

type ContactMethod = {
  key: CheckoutContactMethod['key'];
  label: 'WhatsApp' | 'Telegram' | 'Snapchat' | 'Instagram' | 'TikTok';
  href: string;
  inquiryHref: string;
};

function formatInlineText(value: string, keyPrefix: string) {
  return value.split(/(\*\*[^*]+\*\*|\*[^*]+\*)/g).map((part, index) => {
    if (part.startsWith('**') && part.endsWith('**')) return <strong key={keyPrefix + index}>{part.slice(2, -2)}</strong>;
    if (part.startsWith('*') && part.endsWith('*')) return <em key={keyPrefix + index}>{part.slice(1, -1)}</em>;
    return <Fragment key={keyPrefix + index}>{part}</Fragment>;
  });
}

function FormattedCopy({ value, style, editorTarget }: { value: string; style?: CSSProperties; editorTarget?: string }) {
  return (
    <div className="shopfront-custom-text" data-shop-editor-target={editorTarget} style={style}>
      {value.split(/\n{2,}/).map((block, blockIndex) => {
        const lines = block.split('\n');
        if (lines.every((line) => line.startsWith('- '))) {
          return (
            <ul key={blockIndex}>
              {lines.map((line, lineIndex) => (
                <li key={lineIndex}>{formatInlineText(line.slice(2), `${blockIndex}-${lineIndex}`)}</li>
              ))}
            </ul>
          );
        }
        return (
          <p key={blockIndex}>
            {lines.map((line, lineIndex) => (
              <Fragment key={lineIndex}>
                {lineIndex > 0 && <br />}
                {formatInlineText(line, `${blockIndex}-${lineIndex}`)}
              </Fragment>
            ))}
          </p>
        );
      })}
    </div>
  );
}

const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function whatsappHref(number: string, message: string) {
  const digits = number.replace(/\D/g, '');
  return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
}

function currentCampusDay() {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Africa/Lagos',
    weekday: 'long',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(new Date());
  return Object.fromEntries(parts.map(({ type, value }) => [type, value]));
}

function currentOpeningStatus(hours: StorefrontProps['store']['operatingHours']): 'Open now' | 'Closed now' | null {
  if (!Object.keys(hours).length) return null;
  const values = currentCampusDay();
  const normalized = Object.fromEntries(Object.entries(hours).map(([day, val]) => [day.toLowerCase(), val]));
  const today = normalized[values.weekday.toLowerCase()];
  if (!today?.open || !today.start || !today.end) return 'Closed now';
  const now = Number(values.hour) * 60 + Number(values.minute);
  const start = Number(today.start.slice(0, 2)) * 60 + Number(today.start.slice(3, 5));
  const end = Number(today.end.slice(0, 2)) * 60 + Number(today.end.slice(3, 5));
  const isOpen = end >= start ? now >= start && now < end : now >= start || now < end;
  return isOpen ? 'Open now' : 'Closed now';
}

function formatTime(time: string) {
  const [hourText, minute] = time.split(':');
  const hour = Number(hourText);
  const suffix = hour >= 12 ? 'pm' : 'am';
  const hour12 = hour % 12 || 12;
  return `${hour12}:${minute} ${suffix}`;
}

function addedElementTarget(sectionId: string): string {
  let hash = 2166136261;
  for (const character of `custom-element-${sectionId}`) {
    hash ^= character.charCodeAt(0);
    hash = Math.imul(hash, 16777619);
  }
  return `dom-${(hash >>> 0).toString(36)}`;
}

export default function Show({
  editorPreview,
  previewDraft = false,
  builderVersion = 1,
  v2Tree: initialV2Tree = null,
  themeConfig: initialThemeConfig = null,
  googleFontsUrl: serverGoogleFontsUrl = null,
  currentPage,
  activeCoupons = [],
  store: initialStore,
  products,
  socialMeta,
  layout: initialLayout,
  storefrontChrome: initialChrome,
  ratingSummary,
  canReviewStore = false,
  hasReviewedStore = false,
  reviews = [],
}: StorefrontProps) {
  const { auth, favorites } = usePage<SharedProps>().props;
  const isHomePage = currentPage?.isHome ?? true;
  const [reportOpen, setReportOpen] = useState(false);
  const [reportReason, setReportReason] = useState('');
  const [reportDetails, setReportDetails] = useState('');

  // v2 Live Builder State
  const [liveV2Tree, setLiveV2Tree] = useState<BuilderPageTree | null>(initialV2Tree);
  const [liveTheme, setLiveTheme] = useState<BuilderThemeConfig | null>(initialThemeConfig);
  const [v2Selection, setV2Selection] = useState<BuilderSelection>({ nodeId: null });
  const [activeBreakpoint, setActiveBreakpoint] = useState<BuilderBreakpoint>('desktop');
  const [inlineEditKey, setInlineEditKey] = useState<string | null>(null);
  const [dragBlockId, setDragBlockId] = useState<string | null>(null);
  const [dropIndicator, setDropIndicator] = useState<{ targetId: string; placement: 'before' | 'after' | 'inside' } | null>(null);
  const [activeTabByBlock, setActiveTabByBlock] = useState<Record<string, number>>({});
  const [openAccordions, setOpenAccordions] = useState<Record<string, boolean>>({});
  const [heroSlideIdxByBlock, setHeroSlideIdxByBlock] = useState<Record<string, number>>({});
  const [hoveredHeroId, setHoveredHeroId] = useState<string | null>(null);
  const [copiedCoupon, setCopiedCoupon] = useState<string | null>(null);
  const [countdownNow, setCountdownNow] = useState<number>(() => Date.now());
  const [beforeAfterPosByBlock, setBeforeAfterPosByBlock] = useState<Record<string, { value: number; initial: number }>>({});
  const baDragRef = useRef<{ nodeId: string; startX: number; moved: boolean; lastPct: number } | null>(null);
  const [lightboxState, setLightboxState] = useState<{
    images: { url: string; caption?: string; alt?: string }[];
    index: number;
  } | null>(null);
  const [quickbarPos, setQuickbarPos] = useState<{ top: number; left: number; visible: boolean }>({
    top: 0,
    left: 0,
    visible: false,
  });

  const carouselTrackRefs = useRef<Record<string, HTMLDivElement | null>>({});

  const pageRef = useRef<HTMLDivElement | null>(null);
  const stickerDragRef = useRef<EditorStickerDrag | null>(null);
  const freeDragRef = useRef<{
    nodeId: string;
    partKey: string | null;
    layerKey: 'base' | 'tablet' | 'mobile';
    containerEl: HTMLElement;
    startX: number;
    startY: number;
    originX: number;
    originY: number;
    moved: boolean;
  } | null>(null);
  const spacerResizeRef = useRef<{ nodeId: string; startY: number; startHeight: number } | null>(null);

  const isV2Mode = Boolean((builderVersion >= 2 || liveV2Tree) && (liveV2Tree ?? initialV2Tree));
  const v2Tree = liveV2Tree ?? initialV2Tree;
  const v2TreeRef = useRef(v2Tree);
  v2TreeRef.current = v2Tree;

  const store = useMemo(() => {
    if (!liveTheme) return initialStore;
    return {
      ...initialStore,
      tagline: liveTheme.tagline,
      bio: liveTheme.bio,
      announcementBanner: liveTheme.announcementBanner,
      accentColor: liveTheme.accentColor,
      colorPreset: liveTheme.colorPreset ?? null,
      backgroundColor: liveTheme.backgroundColor,
      surfaceColor: liveTheme.surfaceColor,
      textColor: liveTheme.textColor,
      mutedTextColor: liveTheme.mutedTextColor,
      borderColor: liveTheme.borderColor,
      headingFont: liveTheme.headingFont,
      bodyFont: liveTheme.bodyFont,
      headingFontStack: resolveFontStack(liveTheme.headingFont, "'Manrope', sans-serif"),
      bodyFontStack: resolveFontStack(liveTheme.bodyFont, "'DM Sans', sans-serif"),
      buttonRadius: liveTheme.buttonRadius,
      cardStyle: liveTheme.cardStyle,
      containerWidth: liveTheme.containerWidth,
      bannerStyle: liveTheme.bannerStyle,
      layoutStyle: liveTheme.layoutStyle,
      logoUrl: liveTheme.logoUrl ?? initialStore.logoUrl,
      coverImageUrl: liveTheme.coverImageUrl ?? initialStore.coverImageUrl,
    };
  }, [initialStore, liveTheme]);

  // Listen for v2 live updates from Builder parent iframe
  useEffect(() => {
    if (!editorPreview) return;
    const onMessage = (event: MessageEvent) => {
      if (event.origin !== window.location.origin || event.source !== window.parent) return;
      const msg = event.data as {
        type?: string;
        tree?: BuilderPageTree;
        theme?: BuilderThemeConfig;
        breakpoint?: BuilderBreakpoint;
        selection?: BuilderSelection;
      };
      if (msg.type === 'campus-store-builder:v2-update') {
        if (msg.tree && Array.isArray(msg.tree.nodes)) setLiveV2Tree(msg.tree);
        if (msg.theme) setLiveTheme(msg.theme);
        if (msg.breakpoint) setActiveBreakpoint(msg.breakpoint);
        if (msg.selection) setV2Selection(msg.selection);
      }
    };
    window.addEventListener('message', onMessage);
    return () => window.removeEventListener('message', onMessage);
  }, [editorPreview]);

  // Global spacer resize mouse listeners in editorPreview
  useEffect(() => {
    if (!editorPreview) return;
    const onMove = (e: PointerEvent) => {
      const active = spacerResizeRef.current;
      const currTree = v2TreeRef.current;
      if (!active || !currTree) return;
      const nextHeight = Math.max(8, Math.min(240, Math.round(active.startHeight + (e.clientY - active.startY))));
      const nextTree: BuilderPageTree = {
        ...currTree,
        nodes: updateNodeById(currTree.nodes, active.nodeId, (n) => ({
          ...n,
          props: { ...n.props, height: nextHeight },
        })),
      };
      v2TreeRef.current = nextTree;
      setLiveV2Tree(nextTree);
    };
    const onUp = () => {
      if (!spacerResizeRef.current) return;
      spacerResizeRef.current = null;
      if (v2TreeRef.current && window.parent !== window) {
        window.parent.postMessage(
          { type: 'campus-store-builder:v2-tree-change', tree: v2TreeRef.current },
          window.location.origin,
        );
      }
    };
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
    return () => {
      window.removeEventListener('pointermove', onMove);
      window.removeEventListener('pointerup', onUp);
    };
  }, [editorPreview]);

  const [search, setSearch] = useState('');
  const [selectedSubcategory, setSelectedSubcategory] = useState('');
  const [sortBy, setSortBy] = useState<'featured' | 'price_asc' | 'price_desc' | 'newest'>('featured');
  const [catalogPage, setCatalogPage] = useState(1);
  const perPage = 12;
  const { items: savedCart, addItem } = useCampusCart();

  // Dynamic Google Fonts URL (works on BOTH Basic and Pro v2!)
  const dynamicGoogleFontsUrl = useMemo(() => {
    const candidates = [
      store.headingFont,
      store.bodyFont,
      ...collectFontsFromBuilder(v2Tree, liveTheme),
    ];
    return buildGoogleFontsUrl(candidates) ?? serverGoogleFontsUrl;
  }, [store.headingFont, store.bodyFont, v2Tree, liveTheme, serverGoogleFontsUrl]);

  // Scoped Responsive CSS for v2 Builder
  const compiledScopedCss = useMemo(() => {
    const effectiveTheme: Partial<BuilderThemeConfig> = liveTheme ?? {
      headingFont: store.headingFont || 'Manrope',
      bodyFont: store.bodyFont || 'DM Sans',
      buttonRadius: store.buttonRadius || 'pill',
      cardStyle: store.cardStyle || 'elevated',
      containerWidth: store.containerWidth || 'standard',
    };
    return compileBuilderScopedCss(v2Tree, effectiveTheme, editorPreview, activeBreakpoint);
  }, [v2Tree, liveTheme, store.headingFont, store.bodyFont, store.buttonRadius, store.cardStyle, store.containerWidth, editorPreview, activeBreakpoint]);

  // Measure and position the floating overlay Quick Toolbar above any selected block, inner element, or sticker
  useEffect(() => {
    if (!editorPreview || !isV2Mode) {
      setQuickbarPos((p) => (p.visible ? { ...p, visible: false } : p));
      return;
    }

    const updateRect = () => {
      const pageEl = pageRef.current;
      if (!pageEl) return;

      let targetEl: HTMLElement | null = null;
      if (v2Selection.stickerId) {
        targetEl = pageEl.querySelector<HTMLElement>(`[data-shop-editor-sticker-id="${v2Selection.stickerId}"]`);
      } else if (v2Selection.nodeId && v2Selection.partKey) {
        targetEl = pageEl.querySelector<HTMLElement>(
          `[data-blk="${v2Selection.nodeId}"] [data-part="${v2Selection.partKey}"]`,
        );
      } else if (v2Selection.nodeId) {
        targetEl = pageEl.querySelector<HTMLElement>(`[data-blk="${v2Selection.nodeId}"]`);
      }

      if (!targetEl) {
        setQuickbarPos((p) => (p.visible ? { ...p, visible: false } : p));
        return;
      }

      const pageRect = pageEl.getBoundingClientRect();
      const targetRect = targetEl.getBoundingClientRect();
      if (targetRect.width === 0 && targetRect.height === 0) {
        setQuickbarPos((p) => (p.visible ? { ...p, visible: false } : p));
        return;
      }

      const rawTop = targetRect.top - pageRect.top - 40;
      const top = Math.max(8, rawTop < 8 ? targetRect.top - pageRect.top + 6 : rawTop);
      const maxLeft = Math.max(8, pageRect.width - 330);
      const preferredLeft = targetRect.right - pageRect.left - 310;
      const left = Math.max(8, Math.min(maxLeft, preferredLeft));
      setQuickbarPos({ top, left, visible: true });
    };

    const rafId = window.requestAnimationFrame(updateRect);
    window.addEventListener('resize', updateRect);
    window.addEventListener('scroll', updateRect, true);
    return () => {
      window.cancelAnimationFrame(rafId);
      window.removeEventListener('resize', updateRect);
      window.removeEventListener('scroll', updateRect, true);
    };
  }, [editorPreview, isV2Mode, v2Selection, v2Tree, activeBreakpoint]);

  // Direct pointer dragging for Free-Placed blocks & inner elements
  useEffect(() => {
    if (!editorPreview || !isV2Mode) return;
    const onMove = (e: PointerEvent) => {
      const drag = freeDragRef.current;
      const currTree = v2TreeRef.current;
      if (!drag || !currTree) return;
      const dx = e.clientX - drag.startX;
      const dy = e.clientY - drag.startY;
      if (!drag.moved && Math.hypot(dx, dy) < 3) return;
      drag.moved = true;
      const rect = drag.containerEl.getBoundingClientRect();
      const nextX = Math.round(Math.max(0, Math.min(100, drag.originX + (dx / Math.max(rect.width, 1)) * 100)) * 100) / 100;
      const nextY = Math.round(Math.max(0, Math.min(100, drag.originY + (dy / Math.max(rect.height, 1)) * 100)) * 100) / 100;

      const nextTree: BuilderPageTree = {
        ...currTree,
        nodes: updateNodeById(currTree.nodes, drag.nodeId, (node) => {
          if (drag.partKey) {
            const prevPart = node.partStyles?.[drag.partKey] ?? { base: {} };
            const prevLayer = { ...(prevPart[drag.layerKey] ?? {}) };
            return {
              ...node,
              partStyles: {
                ...(node.partStyles ?? {}),
                [drag.partKey]: { ...prevPart, [drag.layerKey]: { ...prevLayer, position: 'free', x: nextX, y: nextY } },
              },
            };
          }
          const prevLayer = { ...(node.style?.[drag.layerKey] ?? {}) };
          return {
            ...node,
            style: { ...node.style, [drag.layerKey]: { ...prevLayer, position: 'free', x: nextX, y: nextY } },
          };
        }),
      };
      v2TreeRef.current = nextTree;
      setLiveV2Tree(nextTree);
    };

    const onUp = () => {
      const drag = freeDragRef.current;
      freeDragRef.current = null;
      if (drag?.moved && v2TreeRef.current && window.parent !== window) {
        window.parent.postMessage({ type: 'campus-store-builder:v2-tree-change', tree: v2TreeRef.current }, window.location.origin);
      }
    };

    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
    window.addEventListener('pointercancel', onUp);
    return () => {
      window.removeEventListener('pointermove', onMove);
      window.removeEventListener('pointerup', onUp);
      window.removeEventListener('pointercancel', onUp);
    };
  }, [editorPreview, isV2Mode]);

  const headingFontStack = store.headingFontStack || resolveFontStack(store.headingFont, "'Manrope', sans-serif");
  const bodyFontStack = store.bodyFontStack || resolveFontStack(store.bodyFont, "'DM Sans', sans-serif");

  const buttonRadiusCss =
    store.buttonRadius === 'sharp' ? '6px' : store.buttonRadius === 'rounded' ? '12px' : '999px';
  const logoRadiusCss =
    store.buttonRadius === 'sharp' ? '6px' : store.buttonRadius === 'rounded' ? '11px' : '14px';

  const storefrontStyle = {
    '--shopfront-accent': store.accentColor,
    '--shopfront-background': store.backgroundColor,
    '--shopfront-surface': store.surfaceColor,
    '--shopfront-text': store.textColor,
    '--shopfront-muted': store.mutedTextColor,
    '--shopfront-border': store.borderColor,
    '--shopfront-btn-radius': buttonRadiusCss,
    '--shopfront-logo-radius': logoRadiusCss,
    '--display': headingFontStack,
    '--sans': bodyFontStack,
    fontFamily: bodyFontStack,
  } as CSSProperties;

  const profileFooterLinks = initialChrome.links.filter((link) => link.id.startsWith('profile-'));
  const profileUrls = new Set(profileFooterLinks.map((link) => link.url.replace(/\/$/, '').toLowerCase()));
  const activeFooterSource = liveTheme?.footer ?? initialLayout.footer;
  const showFooterSocials = liveTheme?.footer
    ? liveTheme.footer.showSocials !== false
    : initialChrome.footerConfig?.showSocials !== false;
  const renderedChrome: StorefrontChromeConfig & {
    elements: { target: string; style: Partial<ElementAppearance>; content?: string | null }[];
  } = {
    ...initialChrome,
    logoUrl: store.logoUrl ?? null,
    shopName: store.name,
    header: liveTheme?.header ?? initialChrome.header,
    footerConfig: liveTheme?.footer
      ? {
          layout: liveTheme.footer.layout ?? 'simple',
          tagline: liveTheme.footer.tagline ?? store.tagline ?? '',
          showSocials: showFooterSocials,
          showHoursSummary: liveTheme.footer.showHoursSummary !== false,
          showPagesNav: liveTheme.footer.showPagesNav !== false,
          backgroundColor: liveTheme.footer.backgroundColor ?? null,
          textColor: liveTheme.footer.textColor ?? null,
          columns: liveTheme.footer.columns ?? [],
        }
      : initialChrome.footerConfig,
    copyrightText: activeFooterSource.copyrightText || initialChrome.copyrightText,
    links: [
      ...(showFooterSocials ? profileFooterLinks : []),
      ...(activeFooterSource.links ?? []).filter((link) => !profileUrls.has(link.url.replace(/\/$/, '').toLowerCase())),
    ],
    elements: initialLayout.elements,
    editorMode: editorPreview,
    v2BuilderMode: isV2Mode,
  };

  const coverImageUrl = store.coverImageUrl || '/images/shop-placeholder.svg';
  const dayValues = currentCampusDay();
  const today = dayValues.weekday;
  const openingStatus = currentOpeningStatus(store.operatingHours);
  const cleanHandle = (handle: string) => handle.trim().replace(/^@/, '');
  const contactMethods: ContactMethod[] = [];

  if (store.acceptsWhatsappOrders && store.whatsappNumber?.trim()) {
    contactMethods.push({
      key: 'whatsapp',
      label: 'WhatsApp',
      href: whatsappHref(store.whatsappNumber, `Hi! I found ${store.name} on Campus Store and would love to know more.`),
      inquiryHref: whatsappHref(store.whatsappNumber, `Hi! I found ${store.name} on Campus Store. Is this item available?`),
    });
  }
  if (store.telegramHandle?.trim()) {
    const href = `https://t.me/${encodeURIComponent(cleanHandle(store.telegramHandle))}`;
    contactMethods.push({ key: 'telegram', label: 'Telegram', href, inquiryHref: href });
  }
  if (store.snapchatHandle?.trim()) {
    const href = `https://www.snapchat.com/add/${encodeURIComponent(cleanHandle(store.snapchatHandle))}`;
    contactMethods.push({ key: 'snapchat', label: 'Snapchat', href, inquiryHref: href });
  }
  if (store.instagramHandle?.trim()) {
    const href = `https://www.instagram.com/${encodeURIComponent(cleanHandle(store.instagramHandle))}`;
    contactMethods.push({ key: 'instagram', label: 'Instagram', href, inquiryHref: href });
  }
  if (store.tiktokHandle?.trim()) {
    const href = `https://www.tiktok.com/@${encodeURIComponent(cleanHandle(store.tiktokHandle))}`;
    contactMethods.push({ key: 'tiktok', label: 'TikTok', href, inquiryHref: href });
  }

  const primaryContact = contactMethods[0];
  const storeCart = savedCart.filter((item) => item.store.slug === store.slug);
  const cart = Object.fromEntries(storeCart.map((item) => [item.id, item.quantity]));
  const cartCount = storeCart.reduce((count, item) => count + item.quantity, 0);
  const cartSubtotal = storeCart.reduce((total, item) => total + item.price * item.quantity, 0);

  function addProductToCart(product: Omit<ProductPreview, 'store'>) {
    if (store.isOwnStore) return;
    addItem({ ...product, store: { name: store.name, slug: store.slug, category: store.category, verified: store.verified } });
  }

  const businessTypeLabel = ({
    products: 'Products',
    food: 'Food & snacks',
    services: 'Services & bookings',
    hybrid: 'Products & services',
  } as Record<string, string>)[store.businessType] ?? 'Campus shop';

  const isShowingPlaceholderProducts = editorPreview && products.length === 0;
  const catalogProducts: Omit<ProductPreview, 'store'>[] = isShowingPlaceholderProducts
    ? [
        {
          id: -1,
          name: 'Sample campus essential',
          slug: 'sample-campus-essential',
          description: 'A preview product with active promo pricing. Add real products to replace this card.',
          subcategory: 'Featured',
          promoTag: '25% OFF DROP',
          price: 4500,
          originalPrice: 6000,
          stock: 5,
          imageUrl: '/images/product-placeholder.svg',
        },
        {
          id: -2,
          name: 'Everyday favourite',
          slug: 'sample-everyday-favourite',
          description: 'Smart Query carousels automatically prioritize discounted items first.',
          subcategory: 'Essentials',
          promoTag: 'STUDENT DEAL',
          price: 7200,
          originalPrice: 9000,
          stock: 3,
          imageUrl: '/images/product-placeholder.svg',
        },
        {
          id: -3,
          name: 'Made for campus',
          slug: 'sample-made-for-campus',
          description: 'Customize card, image, text and price styling in the Website Builder.',
          subcategory: 'Essentials',
          price: 3000,
          stock: 8,
          imageUrl: '/images/product-placeholder.svg',
        },
      ]
    : products;

  // Check for active Phase 3 dynamic timers, carousels, and review blocks in v2Tree
  const treeFeatureFlags = useMemo(() => {
    let hasCountdown = false;
    let hasReviewsBlock = false;
    const autoplayCarousels: { id: string; count: number }[] = [];

    const walk = (nodes: BuilderNode[]) => {
      for (const n of nodes) {
        const visibleAny = n.visibility.desktop || n.visibility.tablet || n.visibility.mobile;
        if (!visibleAny) continue;
        if (n.type === 'flash_countdown') hasCountdown = true;
        if (n.type === 'reviews_showcase') hasReviewsBlock = true;
        if (n.type === 'hero_carousel' && n.props?.autoplay !== false) {
          const count = (n.props?.mode || 'smart_products') === 'custom_slides'
            ? ((n.props?.slides as HeroCustomSlide[] | undefined)?.length ?? 0)
            : resolveSmartQueryProducts(
                catalogProducts,
                (n.props?.smartQuery as SmartProductQuery) || 'promo_priority',
                { subcategory: n.props?.subcategory, limit: Math.min(5, Number(n.props?.maxSlides ?? 5)) },
              ).length;
          if (count > 1) autoplayCarousels.push({ id: n.id, count });
        }
        if (n.children?.length) walk(n.children);
      }
    };

    if (isV2Mode && v2Tree?.nodes) walk(v2Tree.nodes);
    return { hasCountdown, hasReviewsBlock, autoplayCarousels };
  }, [isV2Mode, v2Tree, catalogProducts]);

  useEffect(() => {
    if (!treeFeatureFlags.hasCountdown) return;
    const timer = window.setInterval(() => setCountdownNow(Date.now()), 1000);
    return () => window.clearInterval(timer);
  }, [treeFeatureFlags.hasCountdown]);

  useEffect(() => {
    if (!treeFeatureFlags.autoplayCarousels.length || inlineEditKey) return;
    const timer = window.setInterval(() => {
      setHeroSlideIdxByBlock((prev) => {
        const next = { ...prev };
        for (const item of treeFeatureFlags.autoplayCarousels) {
          if (hoveredHeroId === item.id) continue;
          next[item.id] = ((prev[item.id] ?? 0) + 1) % item.count;
        }
        return next;
      });
    }, 5500);
    return () => window.clearInterval(timer);
  }, [treeFeatureFlags.autoplayCarousels, hoveredHeroId, inlineEditKey]);

  useEffect(() => {
    if (!lightboxState) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setLightboxState(null);
      else if (e.key === 'ArrowRight') {
        setLightboxState((curr) =>
          curr ? { ...curr, index: (curr.index + 1) % curr.images.length } : null,
        );
      } else if (e.key === 'ArrowLeft') {
        setLightboxState((curr) =>
          curr ? { ...curr, index: (curr.index - 1 + curr.images.length) % curr.images.length } : null,
        );
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [lightboxState]);

  const filteredProducts = catalogProducts
    .filter(
      (product) =>
        searchMatches(search, [product.name, product.description, product.subcategory])
        && (!selectedSubcategory || product.subcategory === selectedSubcategory),
    )
    .slice()
    .sort((a, b) => {
      if (sortBy === 'price_asc') return a.price - b.price;
      if (sortBy === 'price_desc') return b.price - a.price;
      if (sortBy === 'newest') return b.id - a.id;
      return 0;
    });

  const totalCatalogPages = Math.max(1, Math.ceil(filteredProducts.length / perPage));
  const safeCatalogPage = Math.min(catalogPage, totalCatalogPages);
  const paginatedProducts = filteredProducts.slice((safeCatalogPage - 1) * perPage, safeCatalogPage * perPage);

  // =========================================================================
  // v2 Canvas Direct Manipulation Helpers (Zero-Lag Optimistic Local Updates)
  // =========================================================================
  const layerKeyForBreakpoint = (bp: BuilderBreakpoint): 'base' | 'tablet' | 'mobile' =>
    bp === 'desktop' ? 'base' : bp;

  const getEffectiveTargetStyle = (node: BuilderNode, partKey: string | null): BlockStyleLayer => {
    const layers = partKey ? node.partStyles?.[partKey] : node.style;
    if (!layers) return {};
    if (activeBreakpoint === 'desktop') return { ...(layers.base ?? {}) };
    if (activeBreakpoint === 'tablet') return { ...(layers.base ?? {}), ...(layers.tablet ?? {}) };
    return { ...(layers.base ?? {}), ...(layers.tablet ?? {}), ...(layers.mobile ?? {}) };
  };

  const patchTargetStyleOptimistic = (
    nodeId: string,
    partKey: string | null,
    patch: Partial<BlockStyleLayer>,
  ) => {
    const curr = v2TreeRef.current;
    if (!curr) return;
    const layerKey = layerKeyForBreakpoint(activeBreakpoint);
    const nextTree: BuilderPageTree = {
      ...curr,
      nodes: updateNodeById(curr.nodes, nodeId, (node) => {
        if (partKey) {
          const prevPart = node.partStyles?.[partKey] ?? { base: {} };
          const prevLayer: BlockStyleLayer = { ...(prevPart[layerKey] ?? {}) };
          for (const [k, v] of Object.entries(patch)) {
            if (v === undefined || v === null) delete (prevLayer as Record<string, unknown>)[k];
            else (prevLayer as Record<string, unknown>)[k] = v;
          }
          return {
            ...node,
            partStyles: {
              ...(node.partStyles ?? {}),
              [partKey]: { ...prevPart, [layerKey]: prevLayer },
            },
          };
        }
        const prevLayer: BlockStyleLayer = { ...(node.style?.[layerKey] ?? {}) };
        for (const [k, v] of Object.entries(patch)) {
          if (v === undefined || v === null) delete (prevLayer as Record<string, unknown>)[k];
          else (prevLayer as Record<string, unknown>)[k] = v;
        }
        return {
          ...node,
          style: { ...node.style, [layerKey]: prevLayer },
        };
      }),
    };
    postTreeChangeV2(nextTree);
  };

  const postSelectV2 = (nodeId: string | null, partKey: string | null = null, stickerId: string | null = null) => {
    if (!editorPreview) return;
    // Optimistically update local selection immediately so quickbar moves on the very first frame!
    setV2Selection({ nodeId, partKey, stickerId });
    if (window.parent !== window) {
      window.parent.postMessage(
        { type: 'campus-store-builder:v2-select', nodeId, partKey, stickerId },
        window.location.origin,
      );
    }
  };

  const postTreeChangeV2 = (nextTree: BuilderPageTree) => {
    v2TreeRef.current = nextTree;
    setLiveV2Tree(nextTree);
    if (editorPreview && window.parent !== window) {
      window.parent.postMessage({ type: 'campus-store-builder:v2-tree-change', tree: nextTree }, window.location.origin);
    }
  };

  const postQuickAction = (nodeId: string, action: string, partKey: string | null = null) => {
    if (!editorPreview || window.parent === window) return;
    window.parent.postMessage({ type: 'campus-store-builder:v2-action', nodeId, partKey, action }, window.location.origin);
  };

  const resolveSelectedDomElement = (): HTMLElement | null => {
    const pageEl = pageRef.current;
    if (!pageEl) return null;
    if (v2Selection.stickerId) {
      return pageEl.querySelector<HTMLElement>(`[data-shop-editor-sticker-id="${v2Selection.stickerId}"]`);
    }
    if (v2Selection.nodeId && v2Selection.partKey) {
      return pageEl.querySelector<HTMLElement>(`[data-blk="${v2Selection.nodeId}"] [data-part="${v2Selection.partKey}"]`);
    }
    if (v2Selection.nodeId) {
      return pageEl.querySelector<HTMLElement>(`[data-blk="${v2Selection.nodeId}"]`);
    }
    return null;
  };

  const handleToggleFreePlacement = (node: BuilderNode, partKey: string | null) => {
    const eff = getEffectiveTargetStyle(node, partKey);
    if (eff.position === 'free') {
      patchTargetStyleOptimistic(node.id, partKey, { position: 'flow', x: null, y: null, zIndex: null });
      return;
    }
    const el = resolveSelectedDomElement();
    const container = (el?.offsetParent as HTMLElement | null) ?? pageRef.current;
    let x = 50;
    let y = 50;
    if (el && container) {
      const cRect = container.getBoundingClientRect();
      const eRect = el.getBoundingClientRect();
      if (cRect.width > 0 && cRect.height > 0) {
        x = Math.round(Math.max(0, Math.min(100, ((eRect.left + eRect.width / 2 - cRect.left) / cRect.width) * 100)) * 100) / 100;
        y = Math.round(Math.max(0, Math.min(100, ((eRect.top + eRect.height / 2 - cRect.top) / cRect.height) * 100)) * 100) / 100;
      }
    }
    patchTargetStyleOptimistic(node.id, partKey, { position: 'free', x, y, zIndex: eff.zIndex ?? 25 });
  };

  const handleQuickMoveVertical = (deltaSign: -1 | 1, shiftKey: boolean) => {
    const curr = v2TreeRef.current;
    if (!curr) return;
    const stepPx = shiftKey ? 2 : 10;

    // 1. Sticker: move Y by exact pixels
    if (v2Selection.stickerId) {
      const sticker = (curr.stickers ?? []).find((s) => s.id === v2Selection.stickerId);
      if (!sticker) return;
      const container =
        (sticker.sectionId ? document.querySelector<HTMLElement>(`[data-blk="${sticker.sectionId}"]`) : null)
        ?? pageRef.current;
      const h = Math.max(container?.getBoundingClientRect().height ?? 600, 100);
      const nextY = Math.round(Math.max(0, Math.min(100, sticker.y + ((deltaSign * stepPx) / h) * 100)) * 100) / 100;
      updateV2Sticker(sticker.id, { y: nextY }, true);
      return;
    }

    if (!v2Selection.nodeId) return;
    const node = findNodeById(curr.nodes, v2Selection.nodeId);
    if (!node) return;
    const partKey = v2Selection.partKey ?? null;
    const eff = getEffectiveTargetStyle(node, partKey);

    // 2. Free-placed block OR free-placed inner element -> move exact pixels up/down!
    if (eff.position === 'free') {
      const el = resolveSelectedDomElement();
      const container = (el?.offsetParent as HTMLElement | null) ?? pageRef.current;
      const h = Math.max(container?.getBoundingClientRect().height ?? 600, 100);
      const currentY = eff.y ?? 50;
      const nextY = Math.round(Math.max(0, Math.min(100, currentY + ((deltaSign * stepPx) / h) * 100)) * 100) / 100;
      patchTargetStyleOptimistic(node.id, partKey, { position: 'free', x: eff.x ?? 50, y: nextY });
      return;
    }

    // 3. Flow inner element -> nudge marginTop up/down by pixels!
    if (partKey) {
      const currentMt = eff.marginTop ?? 0;
      const nextMt = Math.max(-240, Math.min(240, currentMt + deltaSign * stepPx));
      patchTargetStyleOptimistic(node.id, partKey, { marginTop: nextMt });
      return;
    }

    // 4. Flow block -> reorder among siblings optimistically (zero lag!)
    const nextTree: BuilderPageTree = {
      ...curr,
      nodes: moveSiblingOffset(curr.nodes, node.id, deltaSign),
    };
    postTreeChangeV2(nextTree);
  };

  const handleQuickHide = () => {
    const curr = v2TreeRef.current;
    if (!curr) return;

    if (v2Selection.stickerId) {
      const st = (curr.stickers ?? []).find((s) => s.id === v2Selection.stickerId);
      if (st) updateV2Sticker(st.id, { hideOnMobile: !st.hideOnMobile }, true);
      return;
    }

    if (!v2Selection.nodeId) return;
    const node = findNodeById(curr.nodes, v2Selection.nodeId);
    if (!node) return;

    // Inner element -> hide that specific element on active breakpoint!
    if (v2Selection.partKey) {
      patchTargetStyleOptimistic(node.id, v2Selection.partKey, { hidden: true });
      postSelectV2(node.id, null);
      if (window.parent !== window) {
        window.parent.postMessage(
          { type: 'campus-store-builder:v2-toast', message: `Hidden "${v2Selection.partKey}" on ${activeBreakpoint}. Re-enable anytime in the Block inspector.` },
          window.location.origin,
        );
      }
      return;
    }

    // Block -> toggle visibility[activeBreakpoint] immediately!
    if (isHomePage && node.type === 'catalog') return;
    const nextVis = !node.visibility[activeBreakpoint];
    const nextTree: BuilderPageTree = {
      ...curr,
      nodes: updateNodeById(curr.nodes, node.id, (n) => ({
        ...n,
        visibility: { ...n.visibility, [activeBreakpoint]: nextVis },
      })),
    };
    postTreeChangeV2(nextTree);
    if (!nextVis) {
      postSelectV2(null, null);
      if (window.parent !== window) {
        window.parent.postMessage(
          { type: 'campus-store-builder:v2-toast', message: `Hidden on ${activeBreakpoint}. Re-enable anytime in the Layer Tree.` },
          window.location.origin,
        );
      }
    }
  };

  const handleQuickDuplicate = () => {
    const curr = v2TreeRef.current;
    if (!curr || !v2Selection.nodeId || v2Selection.partKey) return;
    const { nodes: nextNodes, newId } = duplicateNodeById(curr.nodes, v2Selection.nodeId);
    postTreeChangeV2({ ...curr, nodes: nextNodes });
    if (newId) postSelectV2(newId, null);
  };

  const handleQuickDelete = () => {
    const curr = v2TreeRef.current;
    if (!curr) return;
    if (v2Selection.stickerId) {
      postTreeChangeV2({
        ...curr,
        stickers: (curr.stickers ?? []).filter((s) => s.id !== v2Selection.stickerId),
      });
      postSelectV2(null, null, null);
      return;
    }
    if (!v2Selection.nodeId || v2Selection.partKey) return;
    if (!canRemoveNode(curr.nodes, v2Selection.nodeId, isHomePage)) return;
    const nextNodes = removeNodeById(curr.nodes, v2Selection.nodeId, isHomePage);
    postTreeChangeV2({ ...curr, nodes: nextNodes });
    postSelectV2(nextNodes[0]?.id ?? null, null);
  };

  const beginFreeElementDrag = (e: ReactPointerEvent<HTMLElement>, node: BuilderNode, partKey: string | null) => {
    if (!editorPreview) return;
    const eff = getEffectiveTargetStyle(node, partKey);
    if (eff.position !== 'free') return;
    e.stopPropagation();
    const container = (e.currentTarget.offsetParent as HTMLElement | null) ?? pageRef.current;
    if (!container) return;
    freeDragRef.current = {
      nodeId: node.id,
      partKey,
      layerKey: layerKeyForBreakpoint(activeBreakpoint),
      containerEl: container,
      startX: e.clientX,
      startY: e.clientY,
      originX: eff.x ?? 50,
      originY: eff.y ?? 50,
      moved: false,
    };
  };

  const commitInlinePropEdit = (nodeId: string, propKey: string, nextValue: string) => {
    setInlineEditKey(null);
    if (!v2TreeRef.current) return;
    const nextTree: BuilderPageTree = {
      ...v2TreeRef.current,
      nodes: updateNodeById(v2TreeRef.current.nodes, nodeId, (node) => ({
        ...node,
        props: { ...node.props, [propKey]: nextValue },
      })),
    };
    postTreeChangeV2(nextTree);
  };

  const inlineEditableProps = (nodeId: string, propKey: string, multiline = false) => {
    if (!editorPreview) return {};
    const editId = `${nodeId}:${propKey}`;
    const isEditing = inlineEditKey === editId;
    return {
      contentEditable: isEditing ? true : undefined,
      suppressContentEditableWarning: true,
      'data-inline-editing': isEditing ? 'true' : undefined,
      onDoubleClick: (e: ReactMouseEvent<HTMLElement>) => {
        e.preventDefault();
        e.stopPropagation();
        setInlineEditKey(editId);
        const el = e.currentTarget;
        window.setTimeout(() => {
          el.focus();
        }, 15);
      },
      onBlur: (e: React.FocusEvent<HTMLElement>) => {
        if (inlineEditKey === editId) {
          commitInlinePropEdit(nodeId, propKey, e.currentTarget.innerText.trim());
        }
      },
      onKeyDown: (e: React.KeyboardEvent<HTMLElement>) => {
        if (!multiline && e.key === 'Enter') {
          e.preventDefault();
          e.currentTarget.blur();
        } else if (e.key === 'Escape') {
          setInlineEditKey(null);
          e.currentTarget.blur();
        }
      },
    };
  };

  // Sticker drag / rotate / resize (supports both section-anchored and page-level stickers!)
  const updateV2Sticker = (stickerId: string, patch: Partial<BuilderSticker>, notify = true) => {
    const curr = v2TreeRef.current;
    if (!curr) return;
    const nextTree: BuilderPageTree = {
      ...curr,
      stickers: (curr.stickers ?? []).map((s) => (s.id === stickerId ? { ...s, ...patch } : s)),
    };
    v2TreeRef.current = nextTree;
    setLiveV2Tree(nextTree);
    if (notify && editorPreview && window.parent !== window) {
      window.parent.postMessage({ type: 'campus-store-builder:v2-tree-change', tree: nextTree }, window.location.origin);
    }
  };

  const beginStickerDrag = (
    event: ReactPointerEvent<HTMLElement>,
    sticker: StoreSticker,
    mode: EditorStickerDrag['mode'],
  ) => {
    if (!editorPreview) return;
    event.preventDefault();
    event.stopPropagation();
    if (isV2Mode) {
      postSelectV2(null, null, sticker.id);
    } else if (window.parent !== window) {
      window.parent.postMessage(
        { type: 'campus-store-editor:select', target: 'sticker', stickerId: sticker.id },
        window.location.origin,
      );
    }
    const containerEl =
      (sticker.sectionId
        ? document.querySelector<HTMLElement>(`[data-blk="${sticker.sectionId}"]`)
        : null)
      ?? pageRef.current;
    if (!containerEl) return;
    const rect = containerEl.getBoundingClientRect();
    const centerX = rect.left + (sticker.x / 100) * rect.width;
    const centerY = rect.top + (sticker.y / 100) * rect.height;
    stickerDragRef.current = {
      id: sticker.id,
      mode,
      containerEl,
      startX: event.clientX,
      startY: event.clientY,
      startStickerX: sticker.x,
      startStickerY: sticker.y,
      startSize: sticker.size,
      startRotation: sticker.rotation,
      startAngle: (Math.atan2(event.clientY - centerY, event.clientX - centerX) * 180) / Math.PI,
    };
    event.currentTarget.setPointerCapture(event.pointerId);
  };

  const handleStickerPointerMove = (event: ReactPointerEvent<HTMLElement>) => {
    const drag = stickerDragRef.current;
    if (!drag) return;
    const rect = drag.containerEl.getBoundingClientRect();
    if (drag.mode === 'move') {
      updateV2Sticker(
        drag.id,
        {
          x: Math.min(100, Math.max(0, drag.startStickerX + ((event.clientX - drag.startX) / Math.max(rect.width, 1)) * 100)),
          y: Math.min(100, Math.max(0, drag.startStickerY + ((event.clientY - drag.startY) / Math.max(rect.height, 1)) * 100)),
        },
        false,
      );
      return;
    }
    if (drag.mode === 'resize') {
      const delta = Math.max(event.clientX - drag.startX, event.clientY - drag.startY);
      updateV2Sticker(drag.id, { size: Math.min(280, Math.max(24, Math.round(drag.startSize + delta))) }, false);
      return;
    }
    const centerX = rect.left + (drag.startStickerX / 100) * rect.width;
    const centerY = rect.top + (drag.startStickerY / 100) * rect.height;
    const angle = (Math.atan2(event.clientY - centerY, event.clientX - centerX) * 180) / Math.PI;
    updateV2Sticker(
      drag.id,
      { rotation: Math.min(180, Math.max(-180, Math.round(drag.startRotation + angle - drag.startAngle))) },
      false,
    );
  };

  const finishStickerPointerDrag = () => {
    const drag = stickerDragRef.current;
    stickerDragRef.current = null;
    if (drag && v2TreeRef.current && editorPreview && window.parent !== window) {
      window.parent.postMessage({ type: 'campus-store-builder:v2-tree-change', tree: v2TreeRef.current }, window.location.origin);
    }
  };

  const renderStickerLayer = (stickersList: StoreSticker[]) => {
    if (!stickersList.length) return null;
    return (
      <div
        className="shopfront-layout-stickers"
        data-shop-editor-preview={editorPreview ? 'true' : undefined}
        aria-hidden={!editorPreview}
        onPointerMove={handleStickerPointerMove}
        onPointerUp={finishStickerPointerDrag}
        onPointerCancel={finishStickerPointerDrag}
      >
        {stickersList.map((sticker) => {
          const selected = editorPreview && v2Selection.stickerId === sticker.id;
          return (
            <span
              key={sticker.id}
              data-shop-editor-target="sticker"
              data-shop-editor-sticker-id={sticker.id}
              data-shop-editor-selected={selected ? 'true' : undefined}
              className={`shopfront-layout-sticker${selected ? ' is-selected' : ''}${sticker.hideOnMobile ? ' is-hidden-mobile' : ''}`}
              style={{
                left: `${sticker.x}%`,
                top: `${sticker.y}%`,
                fontSize: `${sticker.size}px`,
                width: sticker.imageUrl ? `${sticker.size}px` : undefined,
                height: sticker.imageUrl ? `${sticker.size}px` : undefined,
                transform: `translate(-50%, -50%) rotate(${sticker.rotation}deg)`,
              }}
              onPointerDown={(e) => beginStickerDrag(e, sticker, 'move')}
            >
              {sticker.imageUrl ? <img src={sticker.imageUrl} alt="" draggable={false} /> : sticker.emoji}
              {selected && (
                <>
                  <button
                    type="button"
                    className="shopfront-sticker-rotate"
                    aria-label="Rotate sticker"
                    onPointerDown={(e) => beginStickerDrag(e, sticker, 'rotate')}
                  >
                    ↻
                  </button>
                  <button
                    type="button"
                    className="shopfront-sticker-resize"
                    aria-label="Resize sticker"
                    onPointerDown={(e) => beginStickerDrag(e, sticker, 'resize')}
                  >
                    ↘
                  </button>
                </>
              )}
            </span>
          );
        })}
      </div>
    );
  };

  // =========================================================================
  // Phase 3: Smart Query Commerce & Rich Media Block Renderer
  // =========================================================================
  function renderV2CommerceContent(node: BuilderNode): ReactNode {
    const pText = (key: string, fallback: string) => {
      const val = node.props?.[key];
      return typeof val === 'string' && val.trim() ? val : fallback;
    };
    const partClick = (partKey: string) =>
      editorPreview
        ? {
            'data-part': partKey,
            'data-part-selected': v2Selection.nodeId === node.id && v2Selection.partKey === partKey ? 'true' : undefined,
            onPointerDown: (e: ReactPointerEvent<HTMLElement>) => beginFreeElementDrag(e, node, partKey),
            onClick: (e: ReactMouseEvent) => {
              e.preventDefault();
              e.stopPropagation();
              postSelectV2(node.id, partKey);
            },
          }
        : { 'data-part': partKey };

    switch (node.type) {
      case 'hero_carousel': {
        const mode = node.props?.mode || 'smart_products';
        const hasCustomBlockBg = Boolean(
          node.style?.base?.backgroundColor
          || node.style?.base?.backgroundGradient
          || node.style?.base?.backgroundImageUrl,
        );
        const isDefaultTheme =
          (!store.colorPreset || store.colorPreset === 'campus_emerald')
          && ['#059669', '#087451', '#047857'].includes((store.accentColor || '').toLowerCase())
          && ['#f8fafc', '#fffefa', '#ffffff', '#f5f5ef'].includes((store.backgroundColor || '').toLowerCase());
        const useSampleScheme = isDefaultTheme && !hasCustomBlockBg;

        if (mode === 'custom_slides') {
          const customSlides = ((node.props?.slides as HeroCustomSlide[] | undefined) ?? []).filter(
            (s) => s.heading || s.description || s.imageUrl,
          );
          if (!customSlides.length) {
            return editorPreview ? (
              <section className="section-shell">
                <div className="builder-v2-empty-slot">Add slides to your Hero Carousel in the Block inspector</div>
              </section>
            ) : null;
          }
          const activeIdx = (heroSlideIdxByBlock[node.id] ?? 0) % customSlides.length;
          const slide = customSlides[activeIdx];
          return (
            <section
              className="section-shell builder-v3-hero-carousel"
              onMouseEnter={() => setHoveredHeroId(node.id)}
              onMouseLeave={() => setHoveredHeroId((curr) => (curr === node.id ? null : curr))}
            >
              <div className={`builder-v3-hero-frame${useSampleScheme ? ' is-sample-emerald' : ''}`}>
                <div className="builder-v3-hero-copy">
                  {slide.eyebrow && (
                    <span className="builder-v3-kicker-pill" {...partClick('eyebrow')}>
                      <Icon name="sparkles" size={13} />
                      {slide.eyebrow}
                    </span>
                  )}
                  <h2 {...partClick('heading')}>{slide.heading || store.name}</h2>
                  {slide.description && <p>{slide.description}</p>}
                  <div className="builder-v3-hero-ctas">
                    <a
                      className="button button-dark"
                      href={editorPreview ? '#' : slide.buttonUrl || '#shopfront-products'}
                      {...partClick('button')}
                    >
                      <span>{slide.buttonLabel || 'Shop Now'}</span>
                      <Icon name="arrow-right" size={15} />
                    </a>
                  </div>
                </div>
                <div className="builder-v3-hero-visual">
                  <img
                    src={slide.imageUrl || coverImageUrl}
                    alt={slide.heading || store.name}
                    onError={(e) => {
                      e.currentTarget.onerror = null;
                      e.currentTarget.src = '/images/shop-placeholder.svg';
                    }}
                  />
                </div>
              </div>
              {customSlides.length > 1 && (
                <div className="builder-v3-carousel-nav">
                  <div className="builder-v3-dots" role="tablist" aria-label="Hero slides">
                    {customSlides.map((s, idx) => (
                      <button
                        key={s.id}
                        type="button"
                        aria-label={`Slide ${idx + 1}`}
                        className={idx === activeIdx ? 'is-active' : ''}
                        onClick={() => setHeroSlideIdxByBlock((prev) => ({ ...prev, [node.id]: idx }))}
                      />
                    ))}
                  </div>
                  <div className="builder-v3-arrows">
                    <span>
                      {String(activeIdx + 1).padStart(2, '0')} / {String(customSlides.length).padStart(2, '0')}
                    </span>
                    <button
                      type="button"
                      aria-label="Previous slide"
                      onClick={() =>
                        setHeroSlideIdxByBlock((prev) => ({
                          ...prev,
                          [node.id]: (activeIdx - 1 + customSlides.length) % customSlides.length,
                        }))
                      }
                    >
                      ←
                    </button>
                    <button
                      type="button"
                      aria-label="Next slide"
                      onClick={() =>
                        setHeroSlideIdxByBlock((prev) => ({
                          ...prev,
                          [node.id]: (activeIdx + 1) % customSlides.length,
                        }))
                      }
                    >
                      →
                    </button>
                  </div>
                </div>
              )}
            </section>
          );
        }

        // Smart Product Query mode (0..5 dynamic slides prioritizing discounts)
        const maxSlides = Math.max(1, Math.min(5, Number(node.props?.maxSlides ?? 5)));
        const smartQuery = ((node.props?.smartQuery as SmartProductQuery) || 'promo_priority');
        const smartSlides = resolveSmartQueryProducts(catalogProducts, smartQuery, {
          subcategory: node.props?.subcategory,
          limit: maxSlides,
        });

        if (!smartSlides.length) {
          return editorPreview ? (
            <section className="section-shell">
              <div className="builder-v2-empty-slot">
                No products match this Smart Query yet · add products or adjust the Smart Query filter
              </div>
            </section>
          ) : null;
        }

        const activeIdx = (heroSlideIdxByBlock[node.id] ?? 0) % smartSlides.length;
        const activeEntry = smartSlides[activeIdx];
        const item = activeEntry.product;

        return (
          <section
            className="section-shell builder-v3-hero-carousel"
            aria-label={`${store.name} featured product carousel`}
            onMouseEnter={() => setHoveredHeroId(node.id)}
            onMouseLeave={() => setHoveredHeroId((curr) => (curr === node.id ? null : curr))}
          >
            <div className={`builder-v3-hero-frame${activeEntry.hasPromo ? ' is-promo-slide' : ''}${useSampleScheme ? ' is-sample-emerald' : ''}`}>
              <div className="builder-v3-hero-copy">
                <div className="builder-v3-hero-badges">
                  {activeEntry.hasDiscount ? (
                    <span className="builder-v3-promo-pill" {...partClick('eyebrow')}>
                      <Icon name="sparkles" size={13} />
                      SAVE {activeEntry.discountPercent}% OFF
                    </span>
                  ) : (
                    <span className="builder-v3-kicker-pill" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                      <Icon name="sparkles" size={13} />
                      {pText('eyebrow', 'Featured Campus Pick')}
                    </span>
                  )}
                  {item.promoTag && <span className="builder-v3-promo-tag">{item.promoTag}</span>}
                  {item.subcategory && <span className="builder-v3-subcat-tag">{item.subcategory}</span>}
                </div>

                <h2 {...partClick('heading')}>
                  <Link href={editorPreview ? '#' : productHref(store.slug, item.slug)}>{item.name}</Link>
                </h2>

                {item.description && (
                  <p>{item.description.length > 155 ? `${item.description.slice(0, 152)}...` : item.description}</p>
                )}

                <div className="builder-v3-price-row" {...partClick('price')}>
                  <strong>{formatNaira(item.price)}</strong>
                  {activeEntry.hasDiscount && item.originalPrice ? (
                    <>
                      <s>{formatNaira(item.originalPrice)}</s>
                      <em className="builder-v3-save-chip">Save {formatNaira(activeEntry.savingsAmount)}</em>
                    </>
                  ) : null}
                </div>

                <div className="builder-v3-hero-ctas">
                  <Link
                    className="button button-dark"
                    href={editorPreview ? '#' : productHref(store.slug, item.slug)}
                    {...partClick('button')}
                  >
                    <Icon name="shopping-bag" size={16} />
                    <span {...inlineEditableProps(node.id, 'buttonLabel')}>{pText('buttonLabel', 'Shop Deal Now')}</span>
                  </Link>
                  <button
                    type="button"
                    className="button button-outline"
                    disabled={!editorPreview && (Boolean(store.isOwnStore) || item.stock <= 0 || (cart[item.id] ?? 0) >= item.stock)}
                    onClick={(e) => {
                      if (editorPreview) {
                        e.preventDefault();
                        return;
                      }
                      addProductToCart(item);
                    }}
                  >
                    {store.isOwnStore && !editorPreview ? 'Your item' : item.stock <= 0 ? 'Out of stock' : '+ Quick Add'}
                  </button>
                </div>
              </div>

              <Link
                className="builder-v3-hero-visual"
                href={editorPreview ? '#' : productHref(store.slug, item.slug)}
                aria-label={`View ${item.name}`}
              >
                <img
                  src={item.imageUrl || '/images/product-placeholder.svg'}
                  alt={item.name}
                  onError={(e) => {
                    e.currentTarget.onerror = null;
                    e.currentTarget.src = '/images/product-placeholder.svg';
                  }}
                />
                {activeEntry.hasDiscount && (
                  <span className="builder-v3-discount-seal">-{activeEntry.discountPercent}%</span>
                )}
              </Link>
            </div>

            {smartSlides.length > 1 && (
              <div className="builder-v3-carousel-nav">
                <div className="builder-v3-dots" role="tablist" aria-label="Featured products">
                  {smartSlides.map((entry, idx) => (
                    <button
                      key={entry.product.id}
                      type="button"
                      aria-label={`Show ${entry.product.name}`}
                      className={idx === activeIdx ? 'is-active' : ''}
                      onClick={() => setHeroSlideIdxByBlock((prev) => ({ ...prev, [node.id]: idx }))}
                    />
                  ))}
                </div>
                <div className="builder-v3-arrows">
                  <span>
                    {String(activeIdx + 1).padStart(2, '0')} / {String(smartSlides.length).padStart(2, '0')}
                  </span>
                  <button
                    type="button"
                    aria-label="Previous item"
                    onClick={() =>
                      setHeroSlideIdxByBlock((prev) => ({
                        ...prev,
                        [node.id]: (activeIdx - 1 + smartSlides.length) % smartSlides.length,
                      }))
                    }
                  >
                    ←
                  </button>
                  <button
                    type="button"
                    aria-label="Next item"
                    onClick={() =>
                      setHeroSlideIdxByBlock((prev) => ({
                        ...prev,
                        [node.id]: (activeIdx + 1) % smartSlides.length,
                      }))
                    }
                  >
                    →
                  </button>
                </div>
              </div>
            )}
          </section>
        );
      }

      case 'product_showcase': {
        const displayMode = node.props?.displayMode === 'grid' ? 'grid' : 'carousel';
        const limit = Math.max(2, Math.min(12, Number(node.props?.limit ?? 8)));
        const cols = Math.max(2, Math.min(4, Number(node.props?.columns ?? 4)));
        const smartQuery = ((node.props?.smartQuery as SmartProductQuery) || 'promo_priority');
        const entries = resolveSmartQueryProducts(catalogProducts, smartQuery, {
          subcategory: node.props?.subcategory,
          limit,
        });

        if (!entries.length) {
          return editorPreview ? (
            <section className="section-shell">
              <div className="builder-v2-empty-slot">No products match this Smart Product Carousel filter yet</div>
            </section>
          ) : null;
        }

        const scrollCarousel = (dir: -1 | 1) => {
          const track = carouselTrackRefs.current[node.id];
          if (!track) return;
          track.scrollBy({ left: dir * Math.max(260, track.clientWidth * 0.72), behavior: 'smooth' });
        };

        return (
          <section className="section-shell builder-v3-showcase">
            <div className="builder-v3-section-head">
              <div>
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'Hot Campus Picks')}
                </span>
                <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', 'Trending & Discounted Finds')}
                </h2>
                {typeof node.props?.description === 'string' && node.props.description.trim() && (
                  <p {...inlineEditableProps(node.id, 'description', true)}>{node.props.description}</p>
                )}
              </div>
              {displayMode === 'carousel' && entries.length > 2 && (
                <div className="builder-v3-arrows">
                  <button type="button" aria-label="Scroll products left" onClick={() => scrollCarousel(-1)}>←</button>
                  <button type="button" aria-label="Scroll products right" onClick={() => scrollCarousel(1)}>→</button>
                </div>
              )}
            </div>

            <div
              ref={(el) => {
                carouselTrackRefs.current[node.id] = el;
              }}
              className={
                displayMode === 'carousel'
                  ? 'builder-v3-showcase-track'
                  : `builder-v3-showcase-grid builder-v3-showcase-grid--${cols}`
              }
            >
              {entries.map((entry) => {
                const item = entry.product;
                return (
                  <article
                    key={item.id}
                    className={`shopfront-product-card builder-v3-smart-card${entry.hasPromo ? ' is-promo-card' : ''}`}
                    {...partClick('product-card')}
                  >
                    <Link
                      className="shopfront-product-media"
                      href={editorPreview ? '#' : productHref(store.slug, item.slug)}
                      aria-label={`View ${item.name}`}
                    >
                      <img
                        src={item.imageUrl || '/images/product-placeholder.svg'}
                        alt={item.name}
                        loading="lazy"
                        onError={(e) => {
                          e.currentTarget.onerror = null;
                          e.currentTarget.src = '/images/product-placeholder.svg';
                        }}
                      />
                      {entry.hasDiscount ? (
                        <span className="builder-v3-card-promo-badge">-{entry.discountPercent}% OFF</span>
                      ) : item.promoTag ? (
                        <span className="builder-v3-card-promo-badge">{item.promoTag}</span>
                      ) : null}
                    </Link>

                    <div className="shopfront-product-body">
                      {item.subcategory && <span className="shopfront-product-category">{item.subcategory}</span>}
                      <h3>
                        <Link href={editorPreview ? '#' : productHref(store.slug, item.slug)}>{item.name}</Link>
                      </h3>
                      <div className="builder-v3-card-pricing">
                        <b>{formatNaira(item.price)}</b>
                        {entry.hasDiscount && item.originalPrice ? <s>{formatNaira(item.originalPrice)}</s> : null}
                      </div>
                      <button
                        type="button"
                        className="shopfront-product-cta shopfront-product-cta--add"
                        disabled={!editorPreview && (Boolean(store.isOwnStore) || item.stock <= 0 || (cart[item.id] ?? 0) >= item.stock)}
                        onClick={(e) => {
                          if (editorPreview) {
                            e.preventDefault();
                            return;
                          }
                          addProductToCart(item);
                        }}
                      >
                        <span>
                          <Icon name="shopping-bag" size={14} />
                          {store.isOwnStore && !editorPreview ? 'Your listing' : item.stock <= 0 ? 'Out of stock' : 'Add to cart'}
                        </span>
                        <Icon name="arrow-right" size={14} />
                      </button>
                    </div>
                  </article>
                );
              })}
            </div>
          </section>
        );
      }

      case 'product_spotlight': {
        const overrideId = node.props?.productId ? Number(node.props.productId) : null;
        const smartQuery = ((node.props?.smartQuery as SmartProductQuery) || 'promo_priority');
        const allResolved = resolveSmartQueryProducts(catalogProducts, smartQuery, { limit: 48 });
        const chosen = (overrideId ? allResolved.find((e) => e.product.id === overrideId) : null) ?? allResolved[0] ?? null;

        if (!chosen) {
          return editorPreview ? (
            <section className="section-shell">
              <div className="builder-v2-empty-slot">Add a product to preview Single Product Spotlight</div>
            </section>
          ) : null;
        }

        const item = chosen.product;
        return (
          <section className="section-shell builder-v3-spotlight">
            <div className={`builder-v3-spotlight-card${chosen.hasPromo ? ' is-promo-card' : ''}`}>
              <Link
                className="builder-v3-spotlight-media"
                href={editorPreview ? '#' : productHref(store.slug, item.slug)}
              >
                <img
                  src={item.imageUrl || '/images/product-placeholder.svg'}
                  alt={item.name}
                  onError={(e) => {
                    e.currentTarget.onerror = null;
                    e.currentTarget.src = '/images/product-placeholder.svg';
                  }}
                />
                {chosen.hasDiscount && <span className="builder-v3-discount-seal">-{chosen.discountPercent}%</span>}
              </Link>
              <div className="builder-v3-spotlight-copy">
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'Spotlight Feature')}
                </span>
                <h2 {...partClick('heading')}>
                  <Link href={editorPreview ? '#' : productHref(store.slug, item.slug)}>{item.name}</Link>
                </h2>
                {item.promoTag && <span className="promo-tag" style={{ width: 'fit-content' }}>{item.promoTag}</span>}
                {item.description && <p>{item.description}</p>}
                <div className="builder-v3-price-row">
                  <strong>{formatNaira(item.price)}</strong>
                  {chosen.hasDiscount && item.originalPrice ? (
                    <>
                      <s>{formatNaira(item.originalPrice)}</s>
                      <em className="builder-v3-save-chip">Save {formatNaira(chosen.savingsAmount)}</em>
                    </>
                  ) : null}
                </div>
                <div className="builder-v3-hero-ctas">
                  <button
                    type="button"
                    className="button button-dark"
                    {...partClick('button')}
                    disabled={!editorPreview && (Boolean(store.isOwnStore) || item.stock <= 0 || (cart[item.id] ?? 0) >= item.stock)}
                    onClick={(e) => {
                      if (editorPreview) {
                        e.preventDefault();
                        return;
                      }
                      addProductToCart(item);
                    }}
                  >
                    <Icon name="shopping-bag" size={16} />
                    <span>{pText('buttonLabel', 'Add to Cart')}</span>
                  </button>
                  <Link className="button button-outline" href={editorPreview ? '#' : productHref(store.slug, item.slug)}>
                    View details
                  </Link>
                </div>
              </div>
            </div>
          </section>
        );
      }

      case 'menu_board': {
        const limit = Math.max(4, Math.min(36, Number(node.props?.limit ?? 16)));
        const smartQuery = ((node.props?.smartQuery as SmartProductQuery) || 'promo_priority');
        const showAdd = node.props?.showAddButton !== false;
        const entries = resolveSmartQueryProducts(catalogProducts, smartQuery, {
          subcategory: node.props?.subcategory,
          limit,
        });

        if (!entries.length && !editorPreview) return null;

        return (
          <section className="section-shell builder-v3-menu-board" id={!isHomePage ? 'shopfront-products' : undefined}>
            <div className="builder-v3-section-head">
              <div>
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'Fresh Menu & Services')}
                </span>
                <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', "Today's Menu & Rates")}
                </h2>
                {typeof node.props?.description === 'string' && node.props.description.trim() && (
                  <p {...inlineEditableProps(node.id, 'description', true)}>{node.props.description}</p>
                )}
              </div>
            </div>

            {entries.length > 0 ? (
              <div className="builder-v3-menu-grid">
                {entries.map((entry) => {
                  const item = entry.product;
                  return (
                    <article
                      key={item.id}
                      className={`builder-v3-menu-row${entry.hasPromo ? ' is-promo-row' : ''}`}
                      {...partClick('menu-card')}
                    >
                      <Link className="builder-v3-menu-thumb" href={editorPreview ? '#' : productHref(store.slug, item.slug)}>
                        <img
                          src={item.imageUrl || '/images/product-placeholder.svg'}
                          alt={item.name}
                          loading="lazy"
                          onError={(e) => {
                            e.currentTarget.onerror = null;
                            e.currentTarget.src = '/images/product-placeholder.svg';
                          }}
                        />
                      </Link>
                      <div className="builder-v3-menu-info">
                        <div className="builder-v3-menu-title-line">
                          <h3>
                            <Link href={editorPreview ? '#' : productHref(store.slug, item.slug)}>{item.name}</Link>
                          </h3>
                          <span className="builder-v3-menu-leader" aria-hidden="true" />
                          <div className="builder-v3-menu-price">
                            {entry.hasDiscount && item.originalPrice ? <s>{formatNaira(item.originalPrice)}</s> : null}
                            <b>{formatNaira(item.price)}</b>
                          </div>
                        </div>
                        {item.description && (
                          <p>{item.description.length > 95 ? `${item.description.slice(0, 92)}...` : item.description}</p>
                        )}
                        <div className="builder-v3-menu-tags">
                          {entry.hasDiscount && <em className="is-deal">-{entry.discountPercent}% OFF</em>}
                          {item.promoTag && <em className="is-deal">{item.promoTag}</em>}
                          {item.serviceDurationMinutes ? <em>{item.serviceDurationMinutes} mins</em> : null}
                          {item.subcategory && <em>{item.subcategory}</em>}
                        </div>
                      </div>
                      {showAdd && (
                        <button
                          type="button"
                          className="builder-v3-menu-add"
                          disabled={!editorPreview && (Boolean(store.isOwnStore) || item.stock <= 0 || (cart[item.id] ?? 0) >= item.stock)}
                          onClick={(e) => {
                            if (editorPreview) {
                              e.preventDefault();
                              return;
                            }
                            addProductToCart(item);
                          }}
                        >
                          {item.stock <= 0 ? 'Sold' : '+ Add'}
                        </button>
                      )}
                    </article>
                  );
                })}
              </div>
            ) : (
              <div className="builder-v2-empty-slot">Add products or services to populate your Menu Board</div>
            )}
          </section>
        );
      }

      case 'category_tiles': {
        const mode = node.props?.mode === 'custom' ? 'custom' : 'auto';
        const customTiles = (node.props?.tiles as CategoryTileItem[] | undefined) ?? [];

        const autoTiles: { id: string; label: string; subtitle: string; imageUrl: string | null; subcat: string }[] = (() => {
          const names = store.subcategories.length
            ? store.subcategories
            : Array.from(new Set(catalogProducts.map((p) => p.subcategory).filter((v): v is string => Boolean(v && v.trim()))));
          return names.slice(0, 8).map((sc) => {
            const matches = catalogProducts.filter((p) => p.subcategory === sc);
            return {
              id: `auto_${sc}`,
              label: sc,
              subtitle: `${matches.length} ${matches.length === 1 ? 'item' : 'items'}`,
              imageUrl: matches.find((m) => m.imageUrl)?.imageUrl ?? null,
              subcat: sc,
            };
          });
        })();

        if (mode === 'auto' && !autoTiles.length && !editorPreview) return null;
        if (mode === 'custom' && !customTiles.length && !editorPreview) return null;

        return (
          <section className="section-shell builder-v3-category-tiles">
            <div className="builder-v3-section-head">
              <div>
                <span className="shopfront-section-kicker" {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'Browse by Category')}
                </span>
                <h2 {...inlineEditableProps(node.id, 'heading')}>{pText('heading', 'Shop Collections')}</h2>
              </div>
            </div>

            <div className="builder-v3-tiles-grid">
              {mode === 'custom'
                ? customTiles.map((tile) => (
                    <a
                      key={tile.id}
                      href={editorPreview ? '#' : tile.url || '#shopfront-products'}
                      className="builder-v3-tile-card"
                    >
                      {tile.imageUrl && <img src={tile.imageUrl} alt={tile.label} loading="lazy" />}
                      <div className="builder-v3-tile-overlay">
                        <strong>{tile.label}</strong>
                        {tile.subtitle && <span>{tile.subtitle}</span>}
                      </div>
                    </a>
                  ))
                : autoTiles.length > 0
                  ? autoTiles.map((tile) => (
                      <a
                        key={tile.id}
                        href="#shopfront-products"
                        className="builder-v3-tile-card"
                        onClick={(e) => {
                          if (editorPreview) {
                            e.preventDefault();
                            return;
                          }
                          setSelectedSubcategory(tile.subcat);
                          setCatalogPage(1);
                        }}
                      >
                        {tile.imageUrl && <img src={tile.imageUrl} alt={tile.label} loading="lazy" />}
                        <div className="builder-v3-tile-overlay">
                          <strong>{tile.label}</strong>
                          <span>{tile.subtitle}</span>
                        </div>
                      </a>
                    ))
                  : (
                    <div className="builder-v2-empty-slot">
                      Add subcategories to your products or switch to Custom collection tiles
                    </div>
                  )}
            </div>
          </section>
        );
      }

      case 'flash_countdown': {
        const rawTarget = typeof node.props?.targetDate === 'string' && node.props.targetDate.trim()
          ? node.props.targetDate.trim()
          : null;
        const earliestProductPromo = products
          .map((p) => p.promoEndsAt)
          .filter((d): d is string => Boolean(d))
          .map((d) => new Date(d).getTime())
          .filter((ts) => !Number.isNaN(ts) && ts > countdownNow)
          .sort((a, b) => a - b)[0];

        const targetTs = rawTarget
          ? new Date(rawTarget).getTime()
          : earliestProductPromo ?? (editorPreview ? countdownNow + 1000 * 60 * 60 * 36 : NaN);

        if ((Number.isNaN(targetTs) || targetTs <= countdownNow) && !editorPreview) {
          return null;
        }

        const remainingSec = Math.max(0, Math.floor(((Number.isNaN(targetTs) ? countdownNow : targetTs) - countdownNow) / 1000));
        const days = Math.floor(remainingSec / 86400);
        const hours = Math.floor((remainingSec % 86400) / 3600);
        const mins = Math.floor((remainingSec % 3600) / 60);
        const secs = remainingSec % 60;
        const btnUrl = pText('buttonUrl', '#shopfront-products');

        return (
          <section className="section-shell builder-v3-countdown">
            <div className="builder-v3-countdown-card">
              <div className="builder-v3-countdown-copy">
                <span className="builder-v3-promo-pill" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  <Icon name="sparkles" size={13} />
                  {pText('eyebrow', 'Limited Campus Offer')}
                </span>
                <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', 'Flash Drop Ends Soon')}
                </h2>
                {typeof node.props?.description === 'string' && node.props.description.trim() && (
                  <p {...inlineEditableProps(node.id, 'description', true)}>{node.props.description}</p>
                )}
                {!Number.isNaN(targetTs) && (
                  <small className="builder-v3-countdown-end-note">
                    Offer valid until {formatDate(new Date(targetTs))}
                  </small>
                )}
              </div>

              <div className="builder-v3-timer-tiles" {...partClick('timer')} aria-label="Time remaining">
                <div><b>{String(days).padStart(2, '0')}</b><small>DAYS</small></div>
                <div><b>{String(hours).padStart(2, '0')}</b><small>HRS</small></div>
                <div><b>{String(mins).padStart(2, '0')}</b><small>MIN</small></div>
                <div><b>{String(secs).padStart(2, '0')}</b><small>SEC</small></div>
              </div>

              <a className="button button-dark" href={editorPreview ? '#' : btnUrl} {...partClick('button')}>
                <span {...inlineEditableProps(node.id, 'buttonLabel')}>{pText('buttonLabel', 'Claim Flash Deal')}</span>
                <Icon name="arrow-right" size={15} />
              </a>
            </div>
          </section>
        );
      }

      case 'coupon_bar': {
        const mode = node.props?.mode === 'custom' ? 'custom' : 'auto';
        const tickets: { code: string; label: string; sub?: string }[] =
          mode === 'custom'
            ? (node.props?.couponCode
                ? [
                    {
                      code: String(node.props.couponCode).toUpperCase(),
                      label: pText('discountLabel', 'Special Student Voucher'),
                    },
                  ]
                : [])
            : activeCoupons.map((c) => ({
                code: c.code,
                label: c.type === 'percentage' ? `${c.value}% OFF` : `${formatNaira(c.value)} OFF`,
                sub: [
                  c.minOrderAmount ? `Min. ${formatNaira(c.minOrderAmount)}` : null,
                  c.expiresAt ? `Ends ${formatDate(c.expiresAt)}` : null,
                ]
                  .filter(Boolean)
                  .join(' · '),
              }));

        const displayTickets =
          tickets.length > 0
            ? tickets
            : editorPreview
              ? [{ code: 'CAMPUS10', label: '10% OFF Preview Voucher', sub: 'Create real coupons in Seller Dashboard' }]
              : [];

        if (!displayTickets.length) return null;

        return (
          <section className="section-shell builder-v3-coupons">
            <div className="builder-v3-coupons-wrap">
              <div className="builder-v3-coupons-head">
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'Student Perks')}
                </span>
                <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', 'Tap to copy an active checkout coupon')}
                </h2>
              </div>

              <div className="builder-v3-coupon-grid">
                {displayTickets.map((tk) => {
                  const isCopied = copiedCoupon === tk.code;
                  return (
                    <button
                      key={tk.code}
                      type="button"
                      className={`builder-v3-coupon-ticket${isCopied ? ' is-copied' : ''}`}
                      {...partClick('coupon-pill')}
                      onClick={(e) => {
                        if (editorPreview) {
                          e.preventDefault();
                          return;
                        }
                        void navigator.clipboard?.writeText(tk.code);
                        setCopiedCoupon(tk.code);
                        window.setTimeout(() => {
                          setCopiedCoupon((curr) => (curr === tk.code ? null : curr));
                        }, 2400);
                      }}
                    >
                      <div className="builder-v3-coupon-offer">
                        <strong>{tk.label}</strong>
                        {tk.sub && <small>{tk.sub}</small>}
                      </div>
                      <div className="builder-v3-coupon-code">
                        <code>{tk.code}</code>
                        <span>{isCopied ? 'Copied!' : 'Copy'}</span>
                      </div>
                    </button>
                  );
                })}
              </div>
            </div>
          </section>
        );
      }

      case 'reviews_showcase': {
        const displayMode = (['grid', 'carousel', 'summary'].includes(node.props?.displayMode)
          ? node.props.displayMode
          : 'grid') as 'grid' | 'carousel' | 'summary';
        const limit = Math.max(3, Math.min(12, Number(node.props?.limit ?? 6)));

        const sampleReviews: StorefrontReviewItem[] = [
          {
            id: -1,
            rating: 5,
            title: 'Fast hall pickup!',
            body: 'Picked up right on time between lectures and the quality matched the photos.',
            authorName: 'Tolu A. (Preview)',
            verifiedPurchase: true,
            sellerReply: null,
            createdAt: new Date().toISOString(),
          },
          {
            id: -2,
            rating: 5,
            title: 'Best value on campus',
            body: 'Super smooth Paystack checkout and quick WhatsApp updates.',
            authorName: 'Chisom K. (Preview)',
            verifiedPurchase: true,
            sellerReply: null,
            createdAt: new Date().toISOString(),
          },
          {
            id: -3,
            rating: 5,
            title: 'Highly recommend',
            body: 'Friendly student seller, neat packaging, will definitely order again.',
            authorName: 'Daniel O. (Preview)',
            verifiedPurchase: true,
            sellerReply: null,
            createdAt: new Date().toISOString(),
          },
        ];

        const shownReviews = (reviews.length > 0 ? reviews : editorPreview ? sampleReviews : []).slice(0, limit);
        if (!shownReviews.length && !editorPreview) return null;

        const avg = ratingSummary && ratingSummary.count > 0 ? ratingSummary.average : 5.0;
        const totalCount = ratingSummary && ratingSummary.count > 0 ? ratingSummary.count : shownReviews.length;

        return (
          <section className="section-shell builder-v3-reviews">
            <div className="builder-v3-section-head">
              <div>
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'Verified Campus Buyers')}
                </span>
                <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', 'What Students Are Saying')}
                </h2>
              </div>
              <div className="builder-v3-rating-pill">
                <b>{avg} ★</b>
                <span>{totalCount} {totalCount === 1 ? 'review' : 'reviews'}</span>
              </div>
            </div>

            {displayMode !== 'summary' && (
              <div className={displayMode === 'carousel' ? 'builder-v3-reviews-track' : 'builder-v3-reviews-grid'}>
                {shownReviews.map((rev) => (
                  <article className="builder-v3-review-card" key={rev.id} {...partClick('review-card')}>
                    <div className="builder-v3-review-stars" aria-label={`${rev.rating} out of 5 stars`}>
                      {'★'.repeat(Math.max(1, Math.min(5, rev.rating)))}
                      {'☆'.repeat(Math.max(0, 5 - rev.rating))}
                    </div>
                    {rev.title && <h3>{rev.title}</h3>}
                    {rev.body && <p>{rev.body}</p>}
                    <div className="builder-v3-review-meta">
                      <strong>{rev.authorName}</strong>
                      <span>
                        {rev.verifiedPurchase ? 'Verified buyer' : 'Campus shopper'}
                        {rev.createdAt ? ` · ${formatDate(rev.createdAt)}` : ''}
                      </span>
                    </div>
                    {rev.sellerReply && (
                      <div className="builder-v3-review-reply">
                        <small>Reply from {store.name}</small>
                        <p>{rev.sellerReply}</p>
                      </div>
                    )}
                  </article>
                ))}
              </div>
            )}
          </section>
        );
      }

      case 'lookbook_gallery': {
        const displayMode = (['grid', 'masonry', 'carousel'].includes(node.props?.displayMode)
          ? node.props.displayMode
          : 'grid') as 'grid' | 'masonry' | 'carousel';
        const cols = Math.max(2, Math.min(4, Number(node.props?.columns ?? 3)));
        const uploadedImages = ((node.props?.images as LookbookGalleryItem[] | undefined) ?? []).filter((img) => Boolean(img.imageUrl));
        const fallbackPreviewImages: { id: string; url: string; caption: string; alt: string; fx: number; fy: number }[] =
          editorPreview && uploadedImages.length === 0
            ? [
                { id: 'prev_1', url: coverImageUrl, caption: 'Select block to add photos from Media Library', alt: '', fx: 50, fy: 50 },
                ...catalogProducts.slice(0, 2).map((p, idx) => ({
                  id: `prev_p_${idx}`,
                  url: p.imageUrl || '/images/product-placeholder.svg',
                  caption: p.name,
                  alt: p.name,
                  fx: 50,
                  fy: 50,
                })),
              ]
            : uploadedImages.map((img) => ({
                id: img.id,
                url: img.imageUrl!,
                caption: img.caption,
                alt: img.altText || img.caption || store.name,
                fx: img.focalX ?? 50,
                fy: img.focalY ?? 50,
              }));

        if (!fallbackPreviewImages.length) return null;

        return (
          <section className="section-shell builder-v3-lookbook">
            <div className="builder-v3-section-head">
              <div>
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'Lookbook & Gallery')}
                </span>
                <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', 'Seen Around Campus')}
                </h2>
              </div>
            </div>

            <div className={`builder-v3-lookbook-${displayMode} builder-v3-lookbook-cols-${cols}`}>
              {fallbackPreviewImages.map((img, idx) => (
                <figure
                  key={img.id}
                  className="builder-v3-lookbook-item"
                  onClick={() => {
                    if (editorPreview) return;
                    setLightboxState({
                      images: fallbackPreviewImages.map((it) => ({ url: it.url, caption: it.caption, alt: it.alt })),
                      index: idx,
                    });
                  }}
                >
                  <img
                    src={img.url}
                    alt={img.alt}
                    loading="lazy"
                    style={{ objectPosition: `${img.fx}% ${img.fy}%` }}
                    onError={(e) => {
                      e.currentTarget.onerror = null;
                      e.currentTarget.src = '/images/shop-placeholder.svg';
                    }}
                  />
                  {img.caption && <figcaption>{img.caption}</figcaption>}
                </figure>
              ))}
            </div>
          </section>
        );
      }

      case 'before_after': {
        const beforeUrl = (node.props?.beforeImageUrl as string | undefined) || '/images/shop-placeholder.svg';
        const afterUrl = (node.props?.afterImageUrl as string | undefined) || coverImageUrl;
        const hasRealImages = Boolean(node.props?.beforeImageUrl && node.props?.afterImageUrl);
        if (!hasRealImages && !editorPreview) return null;

        const configuredInitial = Math.max(5, Math.min(95, Number(node.props?.initialPosition ?? 50)));
        const savedPos = beforeAfterPosByBlock[node.id];
        const pos = savedPos && savedPos.initial === configuredInitial ? savedPos.value : configuredInitial;
        const setSliderPct = (pct: number) => {
          const clamped = Math.max(5, Math.min(95, Math.round(pct * 10) / 10));
          setBeforeAfterPosByBlock((prev) => ({
            ...prev,
            [node.id]: { value: clamped, initial: configuredInitial },
          }));
        };
        const updateSliderFromClientX = (clientX: number, rect: DOMRect) => {
          const pct = ((clientX - rect.left) / Math.max(rect.width, 1)) * 100;
          setSliderPct(pct);
        };

        return (
          <section className="section-shell builder-v3-before-after">
            <div className="builder-v3-section-head">
              <div>
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'Transformation')}
                </span>
                <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', 'Before & After')}
                </h2>
              </div>
            </div>

            <div
              className="builder-v3-ba-stage"
              onPointerDown={(e) => {
                if (e.button !== 0) return;
                e.stopPropagation();
                e.currentTarget.setPointerCapture(e.pointerId);
                baDragRef.current = { nodeId: node.id, startX: e.clientX, moved: false, lastPct: pos };
                if (!editorPreview) {
                  updateSliderFromClientX(e.clientX, e.currentTarget.getBoundingClientRect());
                }
              }}
              onPointerMove={(e) => {
                const drag = baDragRef.current;
                if (!drag || drag.nodeId !== node.id || !e.currentTarget.hasPointerCapture(e.pointerId)) return;
                if (!drag.moved && Math.abs(e.clientX - drag.startX) >= 4) {
                  drag.moved = true;
                }
                if (drag.moved || !editorPreview) {
                  const rect = e.currentTarget.getBoundingClientRect();
                  const pct = Math.max(5, Math.min(95, Math.round((((e.clientX - rect.left) / Math.max(rect.width, 1)) * 100) * 10) / 10));
                  drag.lastPct = pct;
                  setSliderPct(pct);
                }
              }}
              onPointerUp={(e) => {
                const drag = baDragRef.current;
                if (e.currentTarget.hasPointerCapture(e.pointerId)) {
                  e.currentTarget.releasePointerCapture(e.pointerId);
                }
                if (!drag || drag.nodeId !== node.id) return;
                if (editorPreview) {
                  if (drag.moved) {
                    const nextInitial = Math.max(10, Math.min(90, Math.round(drag.lastPct)));
                    const currTree = v2TreeRef.current;
                    if (currTree) {
                      const nextTree: BuilderPageTree = {
                        ...currTree,
                        nodes: updateNodeById(currTree.nodes, node.id, (n) => ({
                          ...n,
                          props: { ...n.props, initialPosition: nextInitial },
                        })),
                      };
                      setBeforeAfterPosByBlock((prev) => ({
                        ...prev,
                        [node.id]: { value: nextInitial, initial: nextInitial },
                      }));
                      postTreeChangeV2(nextTree);
                    }
                  } else {
                    postSelectV2(node.id, null);
                  }
                }
              }}
              onPointerCancel={(e) => {
                if (e.currentTarget.hasPointerCapture(e.pointerId)) {
                  e.currentTarget.releasePointerCapture(e.pointerId);
                }
                baDragRef.current = null;
              }}
              onClick={(e) => {
                // Handled cleanly in onPointerUp so dragging never pops open the Inspector
                if (editorPreview) {
                  e.stopPropagation();
                }
              }}
            >
              <img className="builder-v3-ba-after" src={afterUrl} alt={pText('afterLabel', 'After')} draggable={false} />
              <div
                className={`builder-v3-ba-before-clip${!hasRealImages ? ' is-placeholder' : ''}`}
                style={{ clipPath: `inset(0 ${100 - pos}% 0 0)` }}
              >
                <img src={beforeUrl} alt={pText('beforeLabel', 'Before')} draggable={false} />
              </div>
              <span className="builder-v3-ba-label is-before">{pText('beforeLabel', 'Before')}</span>
              <span className="builder-v3-ba-label is-after">{pText('afterLabel', 'After')}</span>
              <div className="builder-v3-ba-handle" style={{ left: `${pos}%` }} aria-hidden="true">
                <span>↔</span>
              </div>
              {!editorPreview && (
                <input
                  type="range"
                  className="builder-v3-ba-range"
                  min={5}
                  max={95}
                  step={0.5}
                  value={pos}
                  aria-label="Compare before and after"
                  onClick={(e) => e.stopPropagation()}
                  onPointerDown={(e) => e.stopPropagation()}
                  onChange={(e) => setSliderPct(Number(e.target.value))}
                />
              )}
            </div>
          </section>
        );
      }

      case 'marquee': {
        const phrases = ((node.props?.marqueeItems as string[] | undefined) ?? []).filter((p) => Boolean(p && p.trim()));
        if (!phrases.length) return null;
        const sep = pText('separator', '✦');
        const speed = Math.max(12, Math.min(60, Number(node.props?.speed ?? 26)));

        return (
          <div
            className="builder-v3-marquee"
            style={{ '--marquee-duration': `${speed}s` } as CSSProperties}
          >
            <div className="builder-v3-marquee-track">
              {[0, 1].map((dup) => (
                <div className="builder-v3-marquee-group" aria-hidden={dup === 1} key={dup}>
                  {phrases.map((phrase, idx) => (
                    <span key={`${dup}-${idx}`}>
                      <b>{phrase}</b>
                      <i aria-hidden="true">{sep}</i>
                    </span>
                  ))}
                </div>
              ))}
            </div>
          </div>
        );
      }

      case 'trust_bar': {
        const items = (node.props?.items as IconListItem[] | undefined) ?? [];
        if (!items.length) return null;
        return (
          <section className="section-shell builder-v3-trust-bar">
            <div className="builder-v3-trust-grid">
              {items.map((item) => (
                <div className="builder-v3-trust-item" key={item.id} {...partClick('badge-card')}>
                  <span className="builder-v3-trust-icon">
                    <Icon name="shield-check" size={18} />
                  </span>
                  <div>
                    <strong>{item.title}</strong>
                    {item.text && <span>{item.text}</span>}
                  </div>
                </div>
              ))}
            </div>
          </section>
        );
      }

      default:
        return null;
    }
  }

  // =========================================================================
  // v2 Recursive Node Renderer
  // =========================================================================
  function renderV2BuiltinContent(node: BuilderNode) {
    const pText = (key: string, fallback: string) => {
      const val = node.props?.[key];
      return typeof val === 'string' && val.trim() ? val : fallback;
    };
    const partClick = (partKey: string) =>
      editorPreview
        ? {
            'data-part': partKey,
            'data-part-selected': v2Selection.nodeId === node.id && v2Selection.partKey === partKey ? 'true' : undefined,
            onPointerDown: (e: ReactPointerEvent<HTMLElement>) => beginFreeElementDrag(e, node, partKey),
            onClick: (e: ReactMouseEvent) => {
              e.preventDefault();
              e.stopPropagation();
              postSelectV2(node.id, partKey);
            },
          }
        : { 'data-part': partKey };

    switch (node.type) {
      case 'hero':
        return (
          <section className="shopfront-hero section-shell" aria-labelledby="shopfront-title">
            <div className={`shopfront-cover shopfront-cover--${store.bannerStyle} has-image`}>
              <img
                className="shopfront-cover-image"
                src={coverImageUrl}
                alt=""
                onError={(e) => {
                  e.currentTarget.onerror = null;
                  e.currentTarget.src = '/images/shop-placeholder.svg';
                }}
              />
              {pText('eyebrow', 'Made for campus life') && (
                <span className="shopfront-cover-label" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  <Icon name="sparkles" size={14} />
                  {pText('eyebrow', 'Made for campus life')}
                </span>
              )}
              {store.verified && (
                <span className="shopfront-cover-verified">
                  <Icon name="shield-check" size={14} />
                  Verified
                </span>
              )}
              {store.billingTier === 'paid' && <span className="shopfront-cover-vendor pro-vendor-badge">Top Vendor</span>}
            </div>
            <div className="shopfront-identity">
              <div className="shopfront-logo" {...partClick('logo')}>
                <img
                  src={store.logoUrl || '/images/campus-store-logo.png'}
                  alt={`${store.name} logo`}
                  onError={(e) => {
                    e.currentTarget.onerror = null;
                    e.currentTarget.src = '/images/campus-store-logo.png';
                  }}
                />
              </div>
              <div className="shopfront-identity-copy">
                <div className="shopfront-eyebrow-row">
                  <span>{store.category}</span>
                  <i />
                  {businessTypeLabel}
                  {store.hoursStatusLabel && (
                    <span className={`open-now-pill${store.isOpenNow ? ' is-open' : ' is-closed'}`}>
                      <i aria-hidden="true" />
                      {store.hoursStatusLabel}
                    </span>
                  )}
                </div>
                <h1 id="shopfront-title" {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', store.name)}
                </h1>
                {store.tagline && (
                  <p className="shopfront-tagline" {...partClick('tagline')}>
                    {store.tagline}
                  </p>
                )}
                {store.bio && (
                  <p className="shopfront-description" {...partClick('bio')}>
                    {store.bio}
                  </p>
                )}
                {store.subcategories.length > 0 && (
                  <div className="shopfront-tags">
                    {store.subcategories.map((tag) => (
                      <span key={tag}>{tag}</span>
                    ))}
                  </div>
                )}
              </div>
              <div className="shopfront-hero-actions">
                <a
                  className="button button-dark"
                  href="#shopfront-products"
                  {...partClick('primary-button')}
                  {...inlineEditableProps(node.id, 'primaryButtonLabel')}
                >
                  <Icon name="shopping-bag" size={16} />
                  {pText('primaryButtonLabel', 'Browse products')}
                </a>
                {primaryContact && (
                  <a
                    className="button button-outline shopfront-contact-button"
                    href={primaryContact.href}
                    target="_blank"
                    rel="noopener noreferrer"
                    {...partClick('secondary-button')}
                    {...inlineEditableProps(node.id, 'secondaryButtonLabel')}
                  >
                    <Icon name="message" size={15} />
                    {pText('secondaryButtonLabel', 'Contact seller')}
                  </a>
                )}
              </div>
            </div>
          </section>
        );
      case 'announcement': {
        const text = pText('text', store.announcementBanner || '');
        if (!text && !editorPreview) return null;
        return (
          <div className="shopfront-announcement" {...partClick('text')} {...inlineEditableProps(node.id, 'text')}>
            <Icon name="sparkles" size={14} />
            {text || 'Double-click to add an announcement banner'}
          </div>
        );
      }
      case 'shop_details':
        return (
          <div className="shopfront-facts" {...partClick('card')} aria-label={pText('heading', 'Shop details')}>
            {typeof node.props?.heading === 'string' && node.props.heading.trim() && (
              <h2 className="shopfront-facts-custom-heading" {...inlineEditableProps(node.id, 'heading')}>
                {node.props.heading}
              </h2>
            )}
            <div className="shopfront-fact">
              <span className={`shopfront-fact-icon${openingStatus === 'Open now' ? ' is-open' : ''}`}><i /></span>
              <div><small>SHOP STATUS</small><b>{openingStatus ?? 'Campus shop'}</b><span>{store.campusZone || 'Covenant University'}</span></div>
            </div>
            <div className="shopfront-fact">
              <span className="shopfront-fact-icon"><Icon name="map-pin" size={17} /></span>
              <div><small>PICKUP</small><b>{store.offersPickup ? 'Campus collection' : 'Ask the seller'}</b><span>{store.offersPickup && store.pickupLocation ? store.pickupLocation : 'Arrange a convenient spot'}</span></div>
            </div>
            <div className="shopfront-fact">
              <span className="shopfront-fact-icon"><Icon name="truck" size={18} /></span>
              <div><small>DELIVERY</small><b>{store.offersDelivery ? 'Campus delivery' : 'Pickup available'}</b><span>{store.offersDelivery ? `${store.deliveryZones.length} campus ${store.deliveryZones.length === 1 ? 'area' : 'areas'}` : 'Contact for details'}</span></div>
            </div>
            <div className="shopfront-fact">
              <span className="shopfront-fact-icon"><Icon name="package" size={17} /></span>
              <div><small>COLLECTION TIME</small><b>{store.prepOrDeliveryTime || 'Arranged with seller'}</b><span>Direct from this campus shop</span></div>
            </div>
          </div>
        );
      case 'catalog': {
        const sampleOverrides = (node.props?.sampleOverrides ?? {}) as Record<string, string>;
        return (
          <section className="shopfront-catalog section-shell" id="shopfront-products" aria-labelledby={`catalog-title-${node.id}`}>
            <div className="shopfront-catalog-heading">
              <div>
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>
                  {pText('eyebrow', 'The collection')}
                </span>
                <h2 id={`catalog-title-${node.id}`} {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>
                  {pText('heading', 'Find your next favourite.')}
                </h2>
                <p {...partClick('description')} {...inlineEditableProps(node.id, 'description', true)}>
                  {pText('description', `Browse what ${store.name} has available on campus.`)}
                </p>
              </div>
              <div className="shopfront-catalog-actions">
                <span className="shopfront-product-count">
                  {catalogProducts.length}
                  <small>{catalogProducts.length === 1 ? 'item' : 'items'}</small>
                </span>
                {cartCount > 0 && (
                  <Link className="shopfront-cart-trigger" href="/cart">
                    <Icon name="basket" size={17} />
                    <span>{cartCount} in cart</span>
                    <b>{formatNaira(cartSubtotal)}</b>
                  </Link>
                )}
              </div>
            </div>

            {isShowingPlaceholderProducts && (
              <p className="shopfront-editor-sample-note">Sample product cards · preview only until you add products</p>
            )}

            <div className="shopfront-catalog-controls">
              <label className="shopfront-search" htmlFor={`search-${node.id}`}>
                <Icon name="search" size={17} />
                <input
                  id={`search-${node.id}`}
                  type="search"
                  value={search}
                  onChange={(e) => {
                    setSearch(e.target.value);
                    setCatalogPage(1);
                  }}
                  placeholder={`Search ${store.name}...`}
                />
                <span>Search</span>
              </label>
              <div className="shopfront-category-chips" role="group" aria-label="Sort products" style={{ margin: 0 }}>
                {[
                  { value: 'featured', label: 'Featured' },
                  { value: 'price_asc', label: 'Price: Low to High' },
                  { value: 'price_desc', label: 'Price: High to Low' },
                  { value: 'newest', label: 'Newest' },
                ].map((opt) => (
                  <button
                    key={opt.value}
                    type="button"
                    className={sortBy === opt.value ? 'is-active' : ''}
                    aria-pressed={sortBy === opt.value}
                    onClick={() => {
                      setSortBy(opt.value as typeof sortBy);
                      setCatalogPage(1);
                    }}
                  >
                    {opt.label}
                  </button>
                ))}
              </div>
            </div>

            {store.subcategories.length > 0 && (
              <div className="shopfront-category-chips" aria-label="Filter products by category">
                <button
                  type="button"
                  className={!selectedSubcategory ? 'is-active' : ''}
                  aria-pressed={!selectedSubcategory}
                  onClick={() => {
                    setSelectedSubcategory('');
                    setCatalogPage(1);
                  }}
                >
                  All products
                </button>
                {store.subcategories.map((tag) => (
                  <button
                    type="button"
                    className={selectedSubcategory === tag ? 'is-active' : ''}
                    aria-pressed={selectedSubcategory === tag}
                    onClick={() => {
                      setSelectedSubcategory(selectedSubcategory === tag ? '' : tag);
                      setCatalogPage(1);
                    }}
                    key={tag}
                  >
                    {tag}
                  </button>
                ))}
              </div>
            )}

            {paginatedProducts.length > 0 ? (
              <>
                <div className={`shopfront-product-grid shopfront-product-grid--${store.layoutStyle}`}>
                  {paginatedProducts.map((product, index) => {
                    const sIdx = index + 1;
                    const pName = isShowingPlaceholderProducts ? sampleOverrides[`sample-name-${sIdx}`] || product.name : product.name;
                    const pDesc = isShowingPlaceholderProducts ? sampleOverrides[`sample-description-${sIdx}`] || product.description || '' : product.description || '';
                    const pCat = isShowingPlaceholderProducts ? sampleOverrides[`sample-category-${sIdx}`] || businessTypeLabel : businessTypeLabel;
                    const pPrice = isShowingPlaceholderProducts ? sampleOverrides[`sample-price-${sIdx}`] || formatNaira(product.price) : formatNaira(product.price);
                    const pBtn = isShowingPlaceholderProducts ? sampleOverrides[`sample-button-${sIdx}`] || 'Add to cart' : 'Add to cart';

                    return (
                      <article className="shopfront-product-card" {...partClick('product-card')} key={product.id}>
                        <Link
                          className="shopfront-product-media"
                          {...partClick('product-image')}
                          href={editorPreview ? '#' : productHref(store.slug, product.slug)}
                          aria-label={`View ${pName}`}
                        >
                          <img
                            src={product.imageUrl || '/images/product-placeholder.svg'}
                            alt={product.imageUrl ? pName : `Product placeholder for ${pName}`}
                            loading="lazy"
                            onError={(e) => {
                              e.currentTarget.onerror = null;
                              e.currentTarget.src = '/images/product-placeholder.svg';
                            }}
                          />
                          <span className={`shopfront-stock-badge${product.stock > 0 ? ' is-available' : ''}`}>
                            <i />
                            {product.stock > 0 ? 'Available' : 'Check availability'}
                          </span>
                          <span className="shopfront-product-index">{String(index + 1).padStart(2, '0')}</span>
                        </Link>
                        <div className="shopfront-product-body">
                          <span className="shopfront-product-category">{pCat}</span>
                          {product.promoTag && <span className="promo-tag">{product.promoTag}</span>}
                          <h3 {...partClick('product-name')}>
                            <Link href={editorPreview ? '#' : productHref(store.slug, product.slug)}>{pName}</Link>
                          </h3>
                          {pDesc && <p>{pDesc}</p>}
                          <div className="shopfront-product-bottom">
                            <b {...partClick('product-price')}>{pPrice}</b>
                            <span>{product.stock > 0 ? `${product.stock} in stock` : 'Limited availability'}</span>
                          </div>
                          <button
                            type="button"
                            className="shopfront-product-cta shopfront-product-cta--add"
                            {...partClick('product-button')}
                            onClick={(e) => {
                              if (editorPreview) {
                                e.preventDefault();
                                e.stopPropagation();
                                postSelectV2(node.id, 'product-button');
                                return;
                              }
                              addProductToCart(product);
                            }}
                            disabled={!editorPreview && (Boolean(store.isOwnStore) || product.stock <= 0 || (cart[product.id] ?? 0) >= product.stock)}
                          >
                            <span>
                              <Icon name="shopping-bag" size={15} />
                              {store.isOwnStore && !editorPreview ? 'Your listing' : product.stock <= 0 ? 'Out of stock' : pBtn}
                            </span>
                            <Icon name="arrow-right" size={15} />
                          </button>
                        </div>
                      </article>
                    );
                  })}
                </div>
                {totalCatalogPages > 1 && (
                  <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200/70 pt-4 text-sm text-slate-600">
                    <span>
                      Showing {(safeCatalogPage - 1) * perPage + 1}-{Math.min(safeCatalogPage * perPage, filteredProducts.length)} of {filteredProducts.length} items
                    </span>
                    <div className="flex items-center gap-2">
                      <button type="button" className="button button-outline" disabled={safeCatalogPage <= 1} onClick={() => setCatalogPage((p) => Math.max(1, p - 1))}>
                        Previous
                      </button>
                      <span>Page {safeCatalogPage} of {totalCatalogPages}</span>
                      <button type="button" className="button button-outline" disabled={safeCatalogPage >= totalCatalogPages} onClick={() => setCatalogPage((p) => Math.min(totalCatalogPages, p + 1))}>
                        Next
                      </button>
                    </div>
                  </div>
                )}
              </>
            ) : (
              <div className="shopfront-empty-catalog">
                <span><Icon name={search || selectedSubcategory ? 'search' : 'package'} size={22} /></span>
                <h3>{search || selectedSubcategory ? 'No matching products' : 'The collection is taking shape.'}</h3>
                <p>{search || selectedSubcategory ? 'Try a different search or choose another category.' : 'Check back soon or contact the seller to ask what is available.'}</p>
                {(search || selectedSubcategory) && (
                  <button type="button" onClick={() => { setSearch(''); setSelectedSubcategory(''); setCatalogPage(1); }}>
                    Clear filters
                  </button>
                )}
              </div>
            )}
          </section>
        );
      }
      case 'contact':
        return (
          <section className="shopfront-side-card shopfront-contact-card section-shell">
            <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>{pText('eyebrow', 'Say hello')}</span>
            <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>{pText('heading', 'Talk to the seller.')}</h2>
            <p {...partClick('description')} {...inlineEditableProps(node.id, 'description', true)}>{pText('description', 'Questions about a product, order, or pickup? Reach out directly.')}</p>
            <div className="shopfront-contact-list">
              {contactMethods.map((contact) => (
                <a href={contact.href} target="_blank" rel="noopener noreferrer" key={contact.label}>
                  <span><Icon name="message" size={15} />{contact.label}</span>
                  <Icon name="arrow-up-right" size={15} />
                </a>
              ))}
            </div>
            {!contactMethods.length && <p className="shopfront-muted-note">Seller contact details are not available right now.</p>}
          </section>
        );
      case 'campus_details':
        return (
          <section className="shopfront-side-card section-shell">
            <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>{pText('eyebrow', 'Campus details')}</span>
            <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>{pText('heading', 'Close by, on campus.')}</h2>
            {store.campusZone && <div className="shopfront-location-line"><Icon name="map-pin" size={15} /><span>Serving <b>{store.campusZone}</b></span></div>}
            {store.offersPickup && store.pickupLocation && <div className="shopfront-location-line"><Icon name="shopping-bag" size={15} /><span>Pickup at <b>{store.pickupLocation}</b></span></div>}
            {store.offersDelivery && store.deliveryZones.length > 0 && (
              <div className="shopfront-delivery-zones">
                {store.deliveryZones.map((zone) => (
                  <div key={zone.name}><span>{zone.name}</span><b>{zone.fee === 0 ? 'Free' : formatNaira(zone.fee)}</b></div>
                ))}
              </div>
            )}
          </section>
        );
      case 'hours':
        return (
          <section className="shopfront-side-card shopfront-hours-card section-shell">
            <div className="shopfront-hours-heading">
              <div>
                <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>{pText('eyebrow', 'Opening hours')}</span>
                <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>{pText('heading', 'Plan a visit.')}</h2>
              </div>
              {openingStatus && <span className={`shopfront-hours-status${openingStatus === 'Open now' ? ' is-open' : ''}`}>{openingStatus}</span>}
            </div>
            {Object.keys(store.operatingHours).length ? (
              <div className="shopfront-hours-list">
                {weekdays.map((day) => {
                  const hours = store.operatingHours[day];
                  return (
                    <div className={day === today ? 'is-today' : ''} key={day}>
                      <span>{day}{day === today ? ' · Today' : ''}</span>
                      <b>{hours?.open && hours.start && hours.end ? `${formatTime(hours.start)} - ${formatTime(hours.end)}` : 'Closed'}</b>
                    </div>
                  );
                })}
              </div>
            ) : (
              <p className="shopfront-muted-note">Hours have not been listed. Message the seller to check when they are available.</p>
            )}
          </section>
        );
      case 'policies':
        return (
          <section className="shopfront-side-card shopfront-policy-card section-shell">
            <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>{pText('eyebrow', 'Before you order')}</span>
            <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>{pText('heading', 'Good to know.')}</h2>
            {store.returnPolicy && <div><b>Returns &amp; exchanges</b><p>{store.returnPolicy}</p></div>}
            {store.orderInstructions && <div><b>Order notes</b><p>{store.orderInstructions}</p></div>}
            {!store.returnPolicy && !store.orderInstructions && <p className="shopfront-muted-note">No additional order policies have been listed.</p>}
          </section>
        );
      case 'call_to_action': {
        const url = pText('buttonUrl', '/explore');
        const btnInner = <><Icon name="store" size={16} />{pText('buttonLabel', 'Explore marketplace')}</>;
        return (
          <section className="shopfront-bottom-cta section-shell">
            <div>
              <span className="shopfront-section-kicker" {...partClick('eyebrow')} {...inlineEditableProps(node.id, 'eyebrow')}>{pText('eyebrow', 'Shop local at CU')}</span>
              <h2 {...partClick('heading')} {...inlineEditableProps(node.id, 'heading')}>{pText('heading', 'Good finds, closer to home.')}</h2>
              <p {...partClick('description')} {...inlineEditableProps(node.id, 'description', true)}>{pText('description', 'Explore more shops and products from the Covenant University community.')}</p>
            </div>
            {url.startsWith('https://') || editorPreview ? (
              <a
                className="button button-dark"
                href={editorPreview ? '#' : url}
                target={editorPreview ? undefined : '_blank'}
                rel={editorPreview ? undefined : 'noopener noreferrer'}
                {...partClick('button')}
                {...inlineEditableProps(node.id, 'buttonLabel')}
              >
                {btnInner}
              </a>
            ) : (
              <Link className="button button-dark" href={url} {...partClick('button')}>
                {btnInner}
              </Link>
            )}
          </section>
        );
      }
      default:
        return null;
    }
  }

  function renderV2Node(node: BuilderNode, depth = 0): ReactNode {
    const isSelected = editorPreview && v2Selection.nodeId === node.id;
    const isDropTarget = editorPreview && dropIndicator?.targetId === node.id ? dropIndicator.placement : null;
    const sectionStickers = depth === 0 && v2Tree?.stickers
      ? v2Tree.stickers.filter((s) => s.sectionId === node.id)
      : [];

    const onNodeClick = (e: ReactMouseEvent<HTMLElement>) => {
      if (!editorPreview) return;
      const target = e.target as HTMLElement;
      if (target.isContentEditable || target.closest('[data-inline-editing="true"]')) return;
      if (target.closest('.builder-canvas-quickbar')) return;
      // Allow interactive tab buttons & accordion headers to still toggle while selecting!
      e.stopPropagation();
      if (target.closest('a[href]')) e.preventDefault();
      postSelectV2(node.id, null);
    };

    const onDragOverNode = (e: ReactDragEvent<HTMLElement>) => {
      if (!editorPreview || !dragBlockId || dragBlockId === node.id) return;
      e.preventDefault();
      e.stopPropagation();
      const rect = e.currentTarget.getBoundingClientRect();
      const ratio = (e.clientY - rect.top) / Math.max(rect.height, 1);
      let placement: 'before' | 'after' | 'inside' = ratio < 0.35 ? 'before' : 'after';
      if (isContainerBlock(node.type) && ratio >= 0.25 && ratio <= 0.75) {
        placement = 'inside';
      }
      setDropIndicator({ targetId: node.id, placement });
    };

    const onDropOnNode = (e: ReactDragEvent<HTMLElement>) => {
      if (!editorPreview || !dragBlockId) return;
      e.preventDefault();
      e.stopPropagation();
      if (dropIndicator && dropIndicator.targetId === node.id && window.parent !== window) {
        window.parent.postMessage(
          {
            type: 'campus-store-builder:v2-dnd',
            draggedId: dragBlockId,
            targetId: node.id,
            placement: dropIndicator.placement,
          },
          window.location.origin,
        );
      }
      setDragBlockId(null);
      setDropIndicator(null);
    };

    const quickToolbar = null;

    const commonWrapperProps = {
      'data-blk': node.id,
      'data-blk-type': node.type,
      'data-blk-selected': isSelected && !v2Selection.partKey ? 'true' : undefined,
      'data-blk-drop': isDropTarget || undefined,
      onPointerDown: (e: ReactPointerEvent<HTMLElement>) => beginFreeElementDrag(e, node, null),
      onClick: onNodeClick,
      onDragOver: onDragOverNode,
      onDrop: onDropOnNode,
    };

    // 1. Built-in Storefront Sections & Phase 3 Commerce / Rich Media Sections
    if (isBuiltinSectionBlock(node.type) || isCommerceSectionBlock(node.type)) {
      const renderedSection = isBuiltinSectionBlock(node.type)
        ? renderV2BuiltinContent(node)
        : renderV2CommerceContent(node);
      if (renderedSection === null && !editorPreview) {
        return null;
      }
      const layout = node.props?.layout || 'default';
      const align = node.props?.alignment || 'left';
      const space = node.props?.spacing || 'normal';
      return (
        <div
          key={node.id}
          {...commonWrapperProps}
          className={`shopfront-builder-section builder-v2-node shopfront-builder-section--${node.type} shopfront-builder-section--layout-${layout} shopfront-builder-section--align-${align} shopfront-builder-section--space-${space}`}
        >
          {quickToolbar}
          {renderedSection}
          {renderStickerLayer(sectionStickers)}
        </div>
      );
    }

    // 2. Structural Containers
    if (node.type === 'section') {
      const layout = node.props?.layout || 'default';
      const align = node.props?.alignment || 'left';
      const space = node.props?.spacing || 'normal';
      return (
        <section
          key={node.id}
          {...commonWrapperProps}
          className={`shopfront-builder-section builder-v2-node builder-v2-section shopfront-builder-section--layout-${layout} shopfront-builder-section--align-${align} shopfront-builder-section--space-${space}`}
        >
          {quickToolbar}
          <div className={layout === 'full' ? 'builder-v2-inner-full' : 'section-shell builder-v2-section-inner'}>
            {node.children?.length ? (
              node.children.map((child) => renderV2Node(child, depth + 1))
            ) : editorPreview ? (
              <div className="builder-v2-empty-slot">Empty section · click ＋ to add columns, cards, text, or images</div>
            ) : null}
          </div>
          {renderStickerLayer(sectionStickers)}
        </section>
      );
    }

    if (node.type === 'columns') {
      const preset = node.props?.preset || '2-equal';
      const mob = node.props?.mobileLayout || 'stack';
      const tab = node.props?.tabletLayout || '2-col';
      return (
        <div
          key={node.id}
          {...commonWrapperProps}
          className={`builder-v2-node builder-v2-columns builder-v2-columns--${preset} builder-v2-columns--tab-${tab} builder-v2-columns--mob-${mob}`}
        >
          {quickToolbar}
          {(node.children ?? []).map((child) => renderV2Node(child, depth + 1))}
        </div>
      );
    }

    if (node.type === 'column') {
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-column">
          {quickToolbar}
          {node.children?.length ? (
            node.children.map((child) => renderV2Node(child, depth + 1))
          ) : editorPreview ? (
            <div className="builder-v2-empty-slot">Empty column · drop or add blocks here</div>
          ) : null}
        </div>
      );
    }

    if (node.type === 'stack') {
      const dir = node.props?.direction === 'horizontal' ? 'row' : 'column';
      const wrap = node.props?.wrap ? ' is-wrap' : '';
      return (
        <div key={node.id} {...commonWrapperProps} className={`builder-v2-node builder-v2-stack builder-v2-stack--${dir}${wrap}`}>
          {quickToolbar}
          {node.children?.length ? (
            node.children.map((child) => renderV2Node(child, depth + 1))
          ) : editorPreview ? (
            <div className="builder-v2-empty-slot">Empty flex stack</div>
          ) : null}
        </div>
      );
    }

    if (node.type === 'card') {
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-card">
          {quickToolbar}
          {node.children?.length ? (
            node.children.map((child) => renderV2Node(child, depth + 1))
          ) : editorPreview ? (
            <div className="builder-v2-empty-slot">Empty card · add headings, text, or buttons</div>
          ) : null}
        </div>
      );
    }

    if (node.type === 'tabs') {
      const tabsMeta = ((node.props?.tabs as TabMetaItem[] | undefined) ?? []);
      const panels = node.children ?? [];
      const activeIdx = Math.min(activeTabByBlock[node.id] ?? 0, Math.max(0, panels.length - 1));
      const activePanel = panels[activeIdx];
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-tabs">
          {quickToolbar}
          <div className="builder-v2-tab-bar" role="tablist">
            {tabsMeta.map((tabItem, idx) => (
              <button
                key={tabItem.id}
                type="button"
                role="tab"
                aria-selected={activeIdx === idx}
                className={activeIdx === idx ? 'is-active' : ''}
                onClick={(e) => {
                  e.stopPropagation();
                  setActiveTabByBlock((prev) => ({ ...prev, [node.id]: idx }));
                  if (editorPreview) postSelectV2(panels[idx]?.id ?? node.id, null);
                }}
              >
                {tabItem.label}
              </button>
            ))}
          </div>
          {activePanel && renderV2Node(activePanel, depth + 1)}
        </div>
      );
    }

    if (node.type === 'tab_panel') {
      return (
        <div key={node.id} {...commonWrapperProps} role="tabpanel" className="builder-v2-node builder-v2-tab-panel">
          {quickToolbar}
          {node.children?.length ? (
            node.children.map((child) => renderV2Node(child, depth + 1))
          ) : editorPreview ? (
            <div className="builder-v2-empty-slot">Empty tab panel · add content blocks</div>
          ) : null}
        </div>
      );
    }

    if (node.type === 'accordion') {
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-accordion">
          {quickToolbar}
          {(node.children ?? []).map((child) => renderV2Node(child, depth + 1))}
        </div>
      );
    }

    if (node.type === 'accordion_item') {
      const isOpen = openAccordions[node.id] ?? Boolean(node.props?.defaultOpen);
      return (
        <div key={node.id} {...commonWrapperProps} className={`builder-v2-node builder-v2-accordion-item${isOpen ? ' is-open' : ''}`}>
          {quickToolbar}
          <button
            type="button"
            className="builder-v2-accordion-trigger"
            aria-expanded={isOpen}
            onClick={(e) => {
              e.stopPropagation();
              setOpenAccordions((prev) => ({ ...prev, [node.id]: !isOpen }));
              if (editorPreview) postSelectV2(node.id, null);
            }}
          >
            <span {...inlineEditableProps(node.id, 'title')}>{node.props?.title || 'Question'}</span>
            <i aria-hidden="true">{isOpen ? '−' : '+'}</i>
          </button>
          {isOpen && (
            <div className="builder-v2-accordion-body">
              {(node.children ?? []).map((child) => renderV2Node(child, depth + 1))}
            </div>
          )}
        </div>
      );
    }

    if (node.type === 'button_group') {
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-button-group">
          {quickToolbar}
          {(node.children ?? []).map((child) => renderV2Node(child, depth + 1))}
        </div>
      );
    }

    // 3. Atomic Blocks
    if (node.type === 'badge') {
      return (
        <span key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-badge">
          {quickToolbar}
          <Icon name="sparkles" size={13} />
          <em style={{ fontStyle: 'normal' }} {...inlineEditableProps(node.id, 'text')}>
            {node.props?.text || 'FEATURED'}
          </em>
        </span>
      );
    }

    if (node.type === 'heading') {
      const Tag = (['h1', 'h2', 'h3', 'h4'].includes(node.props?.level) ? node.props.level : 'h2') as 'h1' | 'h2' | 'h3' | 'h4';
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-heading-wrap">
          {quickToolbar}
          <Tag className={`builder-v2-heading builder-v2-heading--${Tag}`} {...inlineEditableProps(node.id, 'text')}>
            {node.props?.text || 'Heading'}
          </Tag>
        </div>
      );
    }

    if (node.type === 'text') {
      const rawText = typeof node.props?.text === 'string' ? node.props.text : 'Add your copy here.';
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-text-wrap">
          {quickToolbar}
          {inlineEditKey === `${node.id}:text` ? (
            <div className="shopfront-custom-text" {...inlineEditableProps(node.id, 'text', true)}>
              {rawText}
            </div>
          ) : (
            <div onDoubleClick={inlineEditableProps(node.id, 'text', true).onDoubleClick}>
              <FormattedCopy value={rawText} />
            </div>
          )}
        </div>
      );
    }

    if (node.type === 'button') {
      const variant = node.props?.variant || 'primary';
      const href = typeof node.props?.href === 'string' && node.props.href ? node.props.href : '#shopfront-products';
      const fullW = node.props?.fullWidth ? ' is-full' : '';
      const labelText = node.props?.label || 'Learn more';
      return (
        <div key={node.id} {...commonWrapperProps} className={`builder-v2-node builder-v2-btn-wrap${fullW}`}>
          {quickToolbar}
          <a
            href={editorPreview ? '#' : href}
            target={!editorPreview && href.startsWith('https://') ? '_blank' : undefined}
            rel={!editorPreview && href.startsWith('https://') ? 'noopener noreferrer' : undefined}
            className={`builder-v2-btn builder-v2-btn--${variant}${fullW}`}
          >
            <span {...inlineEditableProps(node.id, 'label')}>{labelText}</span>
            <Icon name="arrow-right" size={15} />
          </a>
        </div>
      );
    }

    if (node.type === 'image') {
      const imgUrl = node.props?.imageUrl as string | null | undefined;
      const ratio = node.props?.aspectRatio || 'auto';
      const ratioCss = ratio === 'auto' ? undefined : ratio.replace(':', ' / ');
      const fx = node.props?.focalX ?? 50;
      const fy = node.props?.focalY ?? 50;
      return (
        <figure key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-image-figure">
          {quickToolbar}
          {imgUrl ? (
            <img
              src={imgUrl}
              alt={node.props?.altText || ''}
              loading="lazy"
              style={{
                aspectRatio: ratioCss,
                objectPosition: `${fx}% ${fy}%`,
                objectFit: ratioCss ? 'cover' : undefined,
              }}
            />
          ) : editorPreview ? (
            <div className="shopfront-added-image-placeholder" style={{ aspectRatio: ratioCss }}>
              <Icon name="image" size={24} />
              <span>Select block to pick or upload an image from Media Library</span>
            </div>
          ) : null}
          {node.props?.caption && <figcaption>{node.props.caption}</figcaption>}
        </figure>
      );
    }

    if (node.type === 'callout') {
      const btnUrl = node.props?.buttonUrl || '#shopfront-products';
      return (
        <article key={node.id} {...commonWrapperProps} className="builder-v2-node shopfront-added-callout">
          {quickToolbar}
          {node.props?.eyebrow && (
            <span className="shopfront-section-kicker" {...inlineEditableProps(node.id, 'eyebrow')}>
              {node.props.eyebrow}
            </span>
          )}
          <h2 {...inlineEditableProps(node.id, 'heading')}>{node.props?.heading || 'Callout headline'}</h2>
          {node.props?.description && (
            <p {...inlineEditableProps(node.id, 'description', true)}>{node.props.description}</p>
          )}
          {node.props?.buttonLabel && (
            <a className="button button-dark" href={editorPreview ? '#' : btnUrl} style={{ width: 'fit-content' }}>
              <span {...inlineEditableProps(node.id, 'buttonLabel')}>{node.props.buttonLabel}</span>
              <Icon name="arrow-right" size={15} />
            </a>
          )}
        </article>
      );
    }

    if (node.type === 'icon_list') {
      const items = (node.props?.items as IconListItem[] | undefined) ?? [];
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-icon-list">
          {quickToolbar}
          {items.map((it) => (
            <div className="builder-v2-icon-list-row" key={it.id}>
              <span className="builder-v2-icon-dot"><Icon name="sparkles" size={16} /></span>
              <div>
                <strong>{it.title}</strong>
                {it.text && <p>{it.text}</p>}
              </div>
            </div>
          ))}
        </div>
      );
    }

    if (node.type === 'divider') {
      const lineStyle = node.props?.lineStyle || 'solid';
      return (
        <div key={node.id} {...commonWrapperProps} className="builder-v2-node builder-v2-divider-wrap">
          {quickToolbar}
          <hr className={`builder-v2-divider builder-v2-divider--${lineStyle}`} />
        </div>
      );
    }

    if (node.type === 'spacer') {
      const h = Number(node.props?.height ?? 44);
      return (
        <div
          key={node.id}
          {...commonWrapperProps}
          className={`builder-v2-node shopfront-custom-spacer${editorPreview ? ' is-editor-placeholder' : ''}`}
          style={{ height: `${h}px` }}
        >
          {quickToolbar}
          {editorPreview && (
            <>
              <span>Spacer · {h}px</span>
              <button
                type="button"
                className="builder-spacer-resize-handle"
                title="Drag to resize spacer height"
                onPointerDown={(e) => {
                  e.preventDefault();
                  e.stopPropagation();
                  spacerResizeRef.current = { nodeId: node.id, startY: e.clientY, startHeight: h };
                }}
              >
                ═
              </button>
            </>
          )}
        </div>
      );
    }

    return null;
  }

  // =========================================================================
  // Legacy v1 Renderer (Basic shops & unmigrated v1 Pro shops)
  // =========================================================================
  const sectionText = (section: StorefrontLayoutSection, key: string, fallback: string) => {
    const value = section.content[key];
    return typeof value === 'string' && value.trim() ? value : fallback;
  };
  const elementStyle = (target: string) => elementCss(initialLayout.elements?.find((el) => el.target === target)?.style);
  const sectionStyle = (section: StorefrontLayoutSection) =>
    ({
      '--shopfront-background': section.style.backgroundColor || store.backgroundColor,
      '--shopfront-surface': section.style.surfaceColor || store.surfaceColor,
      '--shopfront-text': section.style.textColor || store.textColor,
      '--shopfront-accent': section.style.accentColor || store.accentColor,
      '--shopfront-border': section.style.borderColor || store.borderColor,
    }) as CSSProperties;

  function renderLegacyV1Section(section: StorefrontLayoutSection) {
    const heading = (fallback: string) => sectionText(section, 'heading', fallback);
    const eyebrow = (fallback: string) => sectionText(section, 'eyebrow', fallback);
    const description = (fallback: string) => sectionText(section, 'description', fallback);
    switch (section.type) {
      case 'hero':
        return (
          <section className="shopfront-hero section-shell" aria-labelledby="shopfront-title">
            <div className={`shopfront-cover shopfront-cover--${store.bannerStyle} has-image`}>
              <img className="shopfront-cover-image" src={coverImageUrl} alt="" onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/shop-placeholder.svg'; }} />
              {eyebrow('Made for campus life') && <span className="shopfront-cover-label" style={elementStyle('hero:eyebrow')}><Icon name="sparkles" size={14} />{eyebrow('Made for campus life')}</span>}
              {store.verified && <span className="shopfront-cover-verified"><Icon name="shield-check" size={14} />Verified</span>}
              {store.billingTier === 'paid' && <span className="shopfront-cover-vendor pro-vendor-badge">Top Vendor</span>}
            </div>
            <div className="shopfront-identity">
              <div className="shopfront-logo" style={elementStyle('hero:logo')}><img src={store.logoUrl || '/images/campus-store-logo.png'} alt={`${store.name} logo`} onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/campus-store-logo.png'; }} /></div>
              <div className="shopfront-identity-copy">
                <div className="shopfront-eyebrow-row">
                  <span>{store.category}</span><i />{businessTypeLabel}
                  {store.hoursStatusLabel && <span className={`open-now-pill${store.isOpenNow ? ' is-open' : ' is-closed'}`}><i aria-hidden="true" />{store.hoursStatusLabel}</span>}
                </div>
                <h1 id="shopfront-title" style={elementStyle('hero:heading')}>{heading(store.name)}</h1>
                {store.tagline && <p className="shopfront-tagline" style={elementStyle('hero:tagline') ?? elementStyle('hero:description')}>{store.tagline}</p>}
                {store.bio && <p className="shopfront-description" style={elementStyle('hero:bio') ?? elementStyle('hero:description')}>{store.bio}</p>}
                {store.subcategories.length > 0 && <div className="shopfront-tags">{store.subcategories.map((tag) => <span key={tag}>{tag}</span>)}</div>}
              </div>
              <div className="shopfront-hero-actions">
                <a className="button button-dark" style={elementStyle('hero:primary-button')} href="#shopfront-products"><Icon name="shopping-bag" size={16} />{sectionText(section, 'primaryButtonLabel', 'Browse products')}</a>
                {primaryContact && <a className="button button-outline shopfront-contact-button" style={elementStyle('hero:secondary-button')} href={primaryContact.href} target="_blank" rel="noopener noreferrer"><Icon name="message" size={15} />{sectionText(section, 'secondaryButtonLabel', 'Contact seller')}</a>}
              </div>
            </div>
          </section>
        );
      case 'announcement': {
        const text = sectionText(section, 'text', store.announcementBanner || '');
        return text ? <div className="shopfront-announcement" style={elementStyle('announcement:text')}><Icon name="sparkles" size={14} />{text}</div> : null;
      }
      case 'shop_details':
        return renderV2BuiltinContent({ id: section.id, type: 'shop_details', visibility: { desktop: true, tablet: true, mobile: true }, props: section.content, style: { base: {} } });
      case 'catalog':
        return renderV2BuiltinContent({ id: section.id, type: 'catalog', visibility: { desktop: true, tablet: true, mobile: true }, props: section.content, style: { base: {} } });
      case 'contact':
        return <section className="shopfront-side-card shopfront-contact-card section-shell"><span className="shopfront-section-kicker" style={elementStyle('contact:eyebrow')}>{eyebrow('Say hello')}</span><h2 style={elementStyle('contact:heading')}>{heading('Talk to the seller.')}</h2><p style={elementStyle('contact:description')}>{description('Questions about a product, order, or pickup? Reach out directly.')}</p><div className="shopfront-contact-list">{contactMethods.map((contact) => <a href={contact.href} target="_blank" rel="noopener noreferrer" key={contact.label}><span><Icon name="message" size={15} />{contact.label}</span><Icon name="arrow-up-right" size={15} /></a>)}</div>{!contactMethods.length && <p className="shopfront-muted-note">Seller contact details are not available right now.</p>}</section>;
      case 'campus_details':
        return renderV2BuiltinContent({ id: section.id, type: 'campus_details', visibility: { desktop: true, tablet: true, mobile: true }, props: section.content, style: { base: {} } });
      case 'hours':
        return renderV2BuiltinContent({ id: section.id, type: 'hours', visibility: { desktop: true, tablet: true, mobile: true }, props: section.content, style: { base: {} } });
      case 'policies':
        return renderV2BuiltinContent({ id: section.id, type: 'policies', visibility: { desktop: true, tablet: true, mobile: true }, props: section.content, style: { base: {} } });
      case 'call_to_action': {
        const url = sectionText(section, 'buttonUrl', '/explore');
        const button = <><Icon name="store" size={16} />{sectionText(section, 'buttonLabel', 'Explore marketplace')}</>;
        return <section className="shopfront-bottom-cta section-shell"><div><span className="shopfront-section-kicker" style={elementStyle('call-to-action:eyebrow')}>{eyebrow('Shop local at CU')}</span><h2 style={elementStyle('call-to-action:heading')}>{heading('Good finds, closer to home.')}</h2><p style={elementStyle('call-to-action:description')}>{description('Explore more shops and products from the Covenant University community.')}</p></div>{url.startsWith('https://') ? <a className="button button-dark" style={elementStyle('call-to-action:button')} href={url} target="_blank" rel="noopener noreferrer">{button}</a> : <Link className="button button-dark" style={elementStyle('call-to-action:button')} href={url}>{button}</Link>}</section>;
      }
      case 'custom': {
        if (section.id.startsWith('element-heading-')) return <h2 className="shopfront-added-element shopfront-added-heading section-shell" style={elementStyle(addedElementTarget(section.id))}>{section.content.heading || 'Add a heading'}</h2>;
        if (section.id.startsWith('element-text-')) return <div className="shopfront-added-element shopfront-added-text section-shell" style={elementStyle(addedElementTarget(section.id))}>{section.content.description || 'Add text to this area.'}</div>;
        if (section.id.startsWith('element-button-')) return <a className="button button-dark shopfront-added-element shopfront-added-button" style={elementStyle(addedElementTarget(section.id))} href={section.content.buttonUrl || '/explore'}>{section.content.buttonLabel || 'Add button label'}<Icon name="arrow-right" size={15} /></a>;
        if (section.id.startsWith('element-image-')) return section.content.imageUrl ? <img className="shopfront-added-element shopfront-added-image" style={elementStyle(addedElementTarget(section.id))} src={section.content.imageUrl} alt="" loading="lazy" /> : null;
        if (section.id.startsWith('element-callout-')) return <article className="shopfront-added-element shopfront-added-callout section-shell" style={elementStyle(addedElementTarget(section.id))}><span className="shopfront-section-kicker">{section.content.eyebrow || 'Featured'}</span><h2>{section.content.heading || 'Add a callout heading'}</h2><p>{section.content.description || 'Add a short message to highlight here.'}</p><a className="button button-dark" href={section.content.buttonUrl || '/explore'}>{section.content.buttonLabel || 'Add button label'}<Icon name="arrow-right" size={15} /></a></article>;
        if (section.id.startsWith('element-divider-')) return <hr className="shopfront-added-element shopfront-custom-divider section-shell" style={elementStyle(addedElementTarget(section.id))} />;
        if (section.id.startsWith('element-spacer-')) return <div className="shopfront-added-element shopfront-custom-spacer" style={elementStyle(addedElementTarget(section.id))} />;
        return <article className={`shopfront-custom-content section-shell${section.content.imageUrl ? ' has-image' : ''}`}>{section.content.imageUrl && <img className="shopfront-custom-image" style={elementStyle('custom:image')} src={section.content.imageUrl} alt="" loading="lazy" />}<div className="shopfront-custom-copy">{section.content.eyebrow && <span className="shopfront-section-kicker" style={elementStyle('custom:eyebrow')}>{section.content.eyebrow}</span>}{section.content.heading && <h2 style={elementStyle('custom:heading')}>{section.content.heading}</h2>}{section.content.description && <FormattedCopy value={section.content.description} style={elementStyle('custom:description')} />}{section.content.buttonLabel && section.content.buttonUrl && <a className="button button-dark" style={elementStyle('custom:button')} href={section.content.buttonUrl}>{section.content.buttonLabel}<Icon name="arrow-right" size={15} /></a>}</div></article>;
      }
      default:
        return null;
    }
  }

  const storeSaved = (favorites?.stores ?? []).includes(store.id);
  function submitStoreReport(event: FormEvent) {
    event.preventDefault();
    router.post(
      '/reports',
      {
        reportable_type: 'store',
        reportable_id: store.id,
        reason: reportReason,
        details: reportDetails || undefined,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setReportOpen(false);
          setReportReason('');
          setReportDetails('');
        },
      },
    );
  }

  const pageLevelStickers = isV2Mode
    ? (v2Tree?.stickers ?? []).filter((s) => !s.sectionId)
    : (initialLayout.stickers ?? []);

  const renderFloatingQuickbar = () => {
    if (!editorPreview || !isV2Mode || !v2Tree || !quickbarPos.visible) return null;

    if (v2Selection.stickerId) {
      const sticker = (v2Tree.stickers ?? []).find((s) => s.id === v2Selection.stickerId);
      if (!sticker) return null;
      return (
        <div
          className="builder-canvas-quickbar builder-canvas-quickbar--overlay"
          style={{ top: `${quickbarPos.top}px`, left: `${quickbarPos.left}px` }}
          onClick={(e) => e.stopPropagation()}
        >
          <span className="builder-canvas-drag-pill">✦ Sticker (Free)</span>
          <button type="button" title="Move up 10px (Shift: 2px)" onClick={(e) => handleQuickMoveVertical(-1, e.shiftKey)}>↑</button>
          <button type="button" title="Move down 10px (Shift: 2px)" onClick={(e) => handleQuickMoveVertical(1, e.shiftKey)}>↓</button>
          <button type="button" title={sticker.hideOnMobile ? 'Show on mobile' : 'Hide on mobile'} onClick={handleQuickHide}>👁</button>
          <button type="button" className="is-danger" title="Delete sticker" onClick={handleQuickDelete}>×</button>
        </div>
      );
    }

    if (!v2Selection.nodeId) return null;
    const selectedNode = findNodeById(v2Tree.nodes, v2Selection.nodeId);
    if (!selectedNode) return null;
    const partKey = v2Selection.partKey ?? null;
    const effStyle = getEffectiveTargetStyle(selectedNode, partKey);
    const isFree = effStyle.position === 'free';
    const label = partKey
      ? `${BLOCK_TYPE_LABELS[selectedNode.type]} · ${partKey}`
      : BLOCK_TYPE_LABELS[selectedNode.type];
    const arrowUpTitle = isFree
      ? 'Move up 10px (Shift: 2px)'
      : partKey
        ? 'Nudge element up 10px (Shift: 2px)'
        : 'Move block up';
    const arrowDownTitle = isFree
      ? 'Move down 10px (Shift: 2px)'
      : partKey
        ? 'Nudge element down 10px (Shift: 2px)'
        : 'Move block down';

    return (
      <div
        className="builder-canvas-quickbar builder-canvas-quickbar--overlay"
        style={{ top: `${quickbarPos.top}px`, left: `${quickbarPos.left}px` }}
        onClick={(e) => e.stopPropagation()}
      >
        <span
          className="builder-canvas-drag-pill"
          draggable={!partKey && !selectedNode.locked}
          title={partKey ? 'Selected inner element' : 'Drag onto any section or container to reorder'}
          onDragStart={(e) => {
            if (partKey) return;
            e.stopPropagation();
            setDragBlockId(selectedNode.id);
            e.dataTransfer.effectAllowed = 'move';
          }}
          onDragEnd={() => {
            setDragBlockId(null);
            setDropIndicator(null);
          }}
        >
          {partKey ? '◈' : '⠿'} {label}{isFree ? ' · Free' : ''}
        </span>
        <button type="button" title={arrowUpTitle} onClick={(e) => handleQuickMoveVertical(-1, e.shiftKey)}>↑</button>
        <button type="button" title={arrowDownTitle} onClick={(e) => handleQuickMoveVertical(1, e.shiftKey)}>↓</button>
        <button
          type="button"
          className={isFree ? 'is-active' : ''}
          title={isFree ? 'Return to normal flow' : 'Enable free placement (drag & pixel nudge)'}
          onClick={() => handleToggleFreePlacement(selectedNode, partKey)}
        >
          ✥
        </button>
        {!partKey && isContainerBlock(selectedNode.type) && (
          <button type="button" title="Add block inside" onClick={() => postQuickAction(selectedNode.id, 'add-inside')}>＋</button>
        )}
        <button type="button" title="Style element" onClick={() => postQuickAction(selectedNode.id, 'edit-style', partKey)}>✎</button>
        {!partKey && !isBuiltinSectionBlock(selectedNode.type) && (
          <button type="button" title="Duplicate" onClick={handleQuickDuplicate}>⧉</button>
        )}
        {(partKey || !isHomePage || selectedNode.type !== 'catalog') && (
          <button type="button" title={`Hide on ${activeBreakpoint}`} onClick={handleQuickHide}>👁</button>
        )}
        {!partKey && canRemoveNode(v2Tree.nodes, selectedNode.id, isHomePage) && (
          <button type="button" className="is-danger" title="Delete block" onClick={handleQuickDelete}>×</button>
        )}
      </div>
    );
  };

  return (
    <SiteLayout
      title={store.name}
      headerVariant="storefront"
      themeStyle={storefrontStyle}
      storefrontChrome={renderedChrome}
      description={socialMeta.description}
      ogTitle={socialMeta.title}
      ogImage={socialMeta.imageUrl}
      ogUrl={socialMeta.url}
    >
      {dynamicGoogleFontsUrl && (
        <Head>
          <link rel="stylesheet" href={dynamicGoogleFontsUrl} />
        </Head>
      )}
      {compiledScopedCss && <style dangerouslySetInnerHTML={{ __html: compiledScopedCss }} />}

      {previewDraft && (
        <div className="builder-draft-preview-banner">
          <span>
            Previewing Unpublished Storefront Draft{currentPage && !currentPage.isHome ? ` · ${currentPage.title}` : ''}
          </span>
          <a
            href={`/seller-admin/design?store=${encodeURIComponent(store.slug)}${currentPage && !currentPage.isHome ? `&page=${encodeURIComponent(currentPage.slug)}` : ''}`}
          >
            Return to Website Builder
          </a>
        </div>
      )}

      <div ref={pageRef} className={`shopfront-page${editorPreview ? ' is-builder-canvas' : ''}`} style={storefrontStyle}>
        {isV2Mode && v2Tree ? (
          <div className="shopfront-builder-flow builder-v2-flow">
            {v2Tree.nodes.length === 0 && editorPreview ? (
              <div className="builder-blank-canvas-stage">
                <div className="builder-blank-canvas-stage-card">
                  <span className="builder-blank-canvas-stage-badge">Blank Canvas Draft</span>
                  <h2>Start building from scratch</h2>
                  <p>
                    Your live storefront stays untouched when you save until you click Publish. Add your first section or block below to begin.
                  </p>
                  <button
                    type="button"
                    className="builder-blank-canvas-stage-cta"
                    onClick={() => {
                      if (window.parent !== window) {
                        window.parent.postMessage({ type: 'campus-store-builder:open-add' }, window.location.origin);
                      }
                    }}
                  >
                    ＋ Add First Block
                  </button>
                </div>
              </div>
            ) : (
              v2Tree.nodes.map((node) => renderV2Node(node, 0))
            )}
          </div>
        ) : (
          <div className="shopfront-builder-flow">
            {initialLayout.sections
              .filter((section) => section.enabled)
              .map((section) => (
                <div
                  key={section.id}
                  className={`shopfront-builder-section shopfront-builder-section--${section.type} shopfront-builder-section--layout-${section.style.layout || 'default'} shopfront-builder-section--align-${section.style.alignment || 'left'} shopfront-builder-section--space-${section.style.spacing || 'normal'}`}
                  style={sectionStyle(section)}
                >
                  {renderLegacyV1Section(section)}
                </div>
              ))}
          </div>
        )}

        {renderStickerLayer(pageLevelStickers)}
        {renderFloatingQuickbar()}

        {!editorPreview && (
          <section className="section-shell shopfront-trust-strip" aria-label="Store ratings and feedback">
            <div className="shopfront-trust-header">
              <div className="shopfront-trust-rating">
                <span className="shopfront-section-kicker">VERIFIED REVIEWS</span>
                <h2>
                  {ratingSummary && ratingSummary.count > 0
                    ? `${ratingSummary.average} ★ (${ratingSummary.count} ${ratingSummary.count === 1 ? 'review' : 'reviews'})`
                    : 'Verified campus reviews'}
                </h2>
              </div>
              <div className="shopfront-trust-actions">
                {auth.user && (
                  <button
                    type="button"
                    className={`shopfront-fav-button${storeSaved ? ' is-saved' : ''}`}
                    aria-pressed={storeSaved}
                    onClick={() => router.post(`/favorites/stores/${encodeURIComponent(store.slug)}`, {}, { preserveScroll: true })}
                  >
                    <svg viewBox="0 0 24 24" width="15" height="15" fill={storeSaved ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="2" aria-hidden="true">
                      <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z" />
                    </svg>
                    <span>{storeSaved ? 'Saved shop' : 'Save shop'}</span>
                  </button>
                )}
                <button
                  type="button"
                  className={`shopfront-report-trigger${reportOpen ? ' is-open' : ''}`}
                  aria-expanded={reportOpen}
                  onClick={() => setReportOpen((v) => !v)}
                >
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                    <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z" />
                    <line x1="4" y1="22" x2="4" y2="15" />
                  </svg>
                  <span>{reportOpen ? 'Close report' : 'Report shop'}</span>
                </button>
              </div>
            </div>

            {reportOpen && (
              <form className="shopfront-report-form" onSubmit={submitStoreReport}>
                <div className="shopfront-report-form-head">
                  <b>Report {store.name}</b>
                  <small>Tell our moderation team what looks wrong. Reports are reviewed privately.</small>
                </div>
                <input value={reportReason} onChange={(e) => setReportReason(e.target.value)} placeholder="Reason for reporting this shop" required />
                <textarea rows={2} value={reportDetails} onChange={(e) => setReportDetails(e.target.value)} placeholder="Details (optional)" />
                <div className="shopfront-report-form-actions">
                  <button type="submit" className="button button-dark">Submit report</button>
                  <button type="button" className="button button-outline" onClick={() => setReportOpen(false)}>Cancel</button>
                </div>
              </form>
            )}

            {(!treeFeatureFlags.hasReviewsBlock || canReviewStore || hasReviewedStore) && (
              <ReviewsSection
                actionUrl={`/${encodeURIComponent(store.slug)}/reviews`}
                loginRedirectUrl={`/${encodeURIComponent(store.slug)}`}
                targetLabel="shop"
                reviews={treeFeatureFlags.hasReviewsBlock ? [] : reviews}
                ratingSummary={ratingSummary}
                canReview={canReviewStore}
                hasReviewed={hasReviewedStore}
                isAuthenticated={Boolean(auth.user)}
              />
            )}
          </section>
        )}
      </div>

      {lightboxState && lightboxState.images[lightboxState.index] && (
        <div className="builder-v3-lightbox" role="dialog" aria-modal="true" onClick={() => setLightboxState(null)}>
          <button
            type="button"
            className="builder-v3-lightbox-close"
            aria-label="Close photo viewer"
            onClick={() => setLightboxState(null)}
          >
            ×
          </button>
          {lightboxState.images.length > 1 && (
            <button
              type="button"
              className="builder-v3-lightbox-nav is-prev"
              aria-label="Previous photo"
              onClick={(e) => {
                e.stopPropagation();
                setLightboxState((curr) =>
                  curr ? { ...curr, index: (curr.index - 1 + curr.images.length) % curr.images.length } : null,
                );
              }}
            >
              ←
            </button>
          )}
          <figure className="builder-v3-lightbox-figure" onClick={(e) => e.stopPropagation()}>
            <img
              src={lightboxState.images[lightboxState.index].url}
              alt={lightboxState.images[lightboxState.index].alt || ''}
            />
            {lightboxState.images[lightboxState.index].caption && (
              <figcaption>{lightboxState.images[lightboxState.index].caption}</figcaption>
            )}
          </figure>
          {lightboxState.images.length > 1 && (
            <button
              type="button"
              className="builder-v3-lightbox-nav is-next"
              aria-label="Next photo"
              onClick={(e) => {
                e.stopPropagation();
                setLightboxState((curr) =>
                  curr ? { ...curr, index: (curr.index + 1) % curr.images.length } : null,
                );
              }}
            >
              →
            </button>
          )}
        </div>
      )}
    </SiteLayout>
  );
}
