import { Fragment } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import type { CSSProperties, FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';
import Icon from '../../Components/Icon';
import ReviewsSection, { type StorefrontReviewItem } from '../../Components/ReviewsSection';

import type { CheckoutContactMethod } from '../../Components/StorefrontCheckout';
import SiteLayout from '../../Components/SiteLayout';
import { formatNaira, productHref } from '../../lib/format';
import { useCampusCart } from '../../lib/cart';
import { searchMatches } from '../../lib/search';
import { elementCss, type ElementAppearance } from '../../lib/storefrontElements';
import type { ProductPreview, SharedProps, StorePreview } from '../../types';

interface StorefrontProps {
  editorPreview: boolean;
  storefrontChrome: {
    logoUrl: string | null; shopName: string; shopSlug: string; copyrightText: string;
    links: { id: string; type: string; label: string; url: string }[];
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
    accentColor: string;
    backgroundColor: string;
    surfaceColor: string;
    textColor: string;
    mutedTextColor: string;
    borderColor: string;
    bannerStyle: string;
    layoutStyle: string;
    announcementBanner: string | null;
    instagramHandle: string | null;
    telegramHandle: string | null;
    snapchatHandle: string | null;
    campusZone: string | null;
    pickupLocation: string | null;
    deliveryZones: { name: string; fee: number }[];
    offersPickup: boolean;
    offersDelivery: boolean;
    prepOrDeliveryTime: string | null;
    operatingHours: Record<string, { open: boolean; start: string; end: string }>;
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

type StoreSticker = { id: string; emoji: string | null; imagePath?: string | null; imageUrl?: string | null; x: number; y: number; size: number; rotation: number };
type EditorStickerDrag = { id: string; mode: 'move' | 'resize' | 'rotate'; startX: number; startY: number; startStickerX: number; startStickerY: number; startSize: number; startRotation: number; startAngle: number };
type EditorElementDrag = { element: HTMLElement; target: string; pointerId: number; startX: number; startY: number; width: number; height: number; boxSizing: string; moved: boolean };
type EditorSelection = { target: string | null; sectionId?: string; stickerId?: string };

type ContactMethod = {
  key: CheckoutContactMethod['key'];
  label: 'WhatsApp' | 'Telegram' | 'Snapchat' | 'Instagram';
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
  return <div className="shopfront-custom-text" data-shop-editor-target={editorTarget} style={style}>{value.split(/\n{2,}/).map((block, blockIndex) => {
    const lines = block.split('\n');
    if (lines.every((line) => line.startsWith('- '))) {
      return <ul key={blockIndex}>{lines.map((line, lineIndex) => <li key={lineIndex}>{formatInlineText(line.slice(2), blockIndex + '-' + lineIndex)}</li>)}</ul>;
    }
    return <p key={blockIndex}>{lines.map((line, lineIndex) => <Fragment key={lineIndex}>{lineIndex > 0 && <br />}{formatInlineText(line, blockIndex + '-' + lineIndex)}</Fragment>)}</p>;
  })}</div>;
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
  const normalized = Object.fromEntries(
    Object.entries(hours).map(([day, val]) => [day.toLowerCase(), val]),
  );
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

function genericEditorTarget(element: HTMLElement, root: HTMLElement): string {
  const parts: string[] = [];
  let current: HTMLElement | null = element;
  while (current && current !== root) {
    const parentElement: HTMLElement | null = current.parentElement;
    if (!parentElement) break;
    const stableKey = current.id || current.dataset.shopEditorSection;
    parts.unshift(`${current.tagName.toLowerCase()}-${stableKey || Array.prototype.indexOf.call(parentElement.children, current)}`);
    current = parentElement;
  }
  let hash = 2166136261;
  for (const character of parts.join('/')) {
    hash ^= character.charCodeAt(0);
    hash = Math.imul(hash, 16777619);
  }
  return `dom-${(hash >>> 0).toString(36)}`;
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
  const [reportOpen, setReportOpen] = useState(false);
  const [reportReason, setReportReason] = useState('');
  const [reportDetails, setReportDetails] = useState('');
  const [editorLayout, setEditorLayout] = useState<StorefrontLayoutConfig | null>(null);
  const [editorStoreOverrides, setEditorStoreOverrides] = useState<Partial<StorefrontProps['store']> | null>(null);
  const [editorSelection, setEditorSelection] = useState<EditorSelection | null>(null);
  const pageRef = useRef<HTMLDivElement | null>(null);
  const stickerDragRef = useRef<EditorStickerDrag | null>(null);
  const elementDragRef = useRef<EditorElementDrag | null>(null);
  const appliedElementStyleKeysRef = useRef(new WeakMap<HTMLElement, string[]>());
  const layout = editorLayout ?? initialLayout;
  const layoutRef = useRef(layout);
  layoutRef.current = layout;
  const store = editorStoreOverrides ? { ...initialStore, ...editorStoreOverrides } : initialStore;
  const [search, setSearch] = useState('');
  const [selectedSubcategory, setSelectedSubcategory] = useState('');
  const [sortBy, setSortBy] = useState<'featured' | 'price_asc' | 'price_desc' | 'newest'>('featured');
  const [catalogPage, setCatalogPage] = useState(1);
  const perPage = 12;
  const { items: savedCart, addItem } = useCampusCart();
  useEffect(() => {
    if (!editorPreview) return;
    const receiveEditorUpdate = (event: MessageEvent) => {
      if (event.origin !== window.location.origin || event.source !== window.parent) return;
      const message = event.data as { type?: string; layout?: StorefrontLayoutConfig; store?: Partial<StorefrontProps['store']>; selection?: EditorSelection };
      if (message.type !== 'campus-store-editor:update') return;
      if (message.layout && Array.isArray(message.layout.sections)) setEditorLayout(message.layout);
      if (message.store) setEditorStoreOverrides(message.store);
      setEditorSelection(message.selection ?? null);
    };
    window.addEventListener('message', receiveEditorUpdate);
    return () => window.removeEventListener('message', receiveEditorUpdate);
  }, [editorPreview]);
  useEffect(() => {
    const root = document.querySelector<HTMLElement>('.site-layout');
    if (!root) return;
    const needsGenericTargets = editorPreview || layout.elements.some((element) => element.target.startsWith('dom-'));
    if (!needsGenericTargets) return;
    const elements = [...root.querySelectorAll<HTMLElement>('*')];
    const styles = new Map(layout.elements.map((element) => [element.target, element.style]));
    elements.forEach((element) => {
      if (!element.dataset.shopEditorTarget) element.dataset.shopEditorTarget = genericEditorTarget(element, root);
      const target = element.dataset.shopEditorTarget;
      if (styles.get(target)?.position === 'free') element.dataset.shopEditorFree = 'true';
      else delete element.dataset.shopEditorFree;
      if (editorPreview && editorSelection?.target === target) element.dataset.shopEditorSelected = 'true';
      else delete element.dataset.shopEditorSelected;
      const oldKeys = appliedElementStyleKeysRef.current.get(element) ?? [];
      oldKeys.forEach((key) => { (element.style as unknown as Record<string, string>)[key] = ''; });
      const css = elementCss(styles.get(target));
      const newKeys: string[] = [];
      if (css) Object.entries(css).forEach(([key, value]) => {
        if (value === undefined || value === null) return;
        (element.style as unknown as Record<string, string>)[key] = String(value);
        newKeys.push(key);
      });
      appliedElementStyleKeysRef.current.set(element, newKeys);
    });
  }, [editorPreview, editorSelection, layout.sections, layout.elements]);
  useEffect(() => {
    if (!editorPreview) return;
    const onPointerDown = (event: PointerEvent) => {
      const origin = event.target;
      if (!(origin instanceof Element)) return;
      const element = origin.closest<HTMLElement>('[data-shop-editor-target]');
      const target = element?.dataset.shopEditorTarget;
      if (!element || !target || target === 'sticker') return;
      event.preventDefault();
      event.stopPropagation();
      if (window.parent !== window) window.parent.postMessage({
        type: 'campus-store-editor:select',
        target,
        sectionId: element.closest<HTMLElement>('[data-shop-editor-section]')?.dataset.shopEditorSection,
      }, window.location.origin);
      const bounds = element.getBoundingClientRect();
      elementDragRef.current = {
        element, target, pointerId: event.pointerId, startX: event.clientX, startY: event.clientY,
        width: element.offsetWidth || Math.round(bounds.width),
        height: element.offsetHeight || Math.round(bounds.height),
        boxSizing: 'border-box',
        moved: false,
      };
      element.setPointerCapture?.(event.pointerId);
    };
    const onPointerMove = (event: PointerEvent) => {
      const drag = elementDragRef.current;
      if (!drag || drag.pointerId !== event.pointerId) return;
      const deltaX = event.clientX - drag.startX;
      const deltaY = event.clientY - drag.startY;
      if (!drag.moved && Math.hypot(deltaX, deltaY) < 4) return;
      drag.moved = true;
      event.preventDefault();
      const root = document.querySelector<HTMLElement>('.site-layout');
      const rect = root?.getBoundingClientRect();
      if (!rect || !rect.width || !rect.height) return;
      const x = Math.round(Math.min(100, Math.max(0, (event.clientX - rect.left) / rect.width * 100)) * 100) / 100;
      const y = Math.round(Math.min(100, Math.max(0, (event.clientY - rect.top) / rect.height * 100)) * 100) / 100;
      const current = layoutRef.current;
      const existing = current.elements.find((item) => item.target === drag.target)?.style ?? {};
      const style = {
        ...existing, position: 'free' as const, x, y, zIndex: existing.zIndex ?? 20,
        width: drag.width, height: drag.height, boxSizing: drag.boxSizing,
      };
      const elements = current.elements.some((item) => item.target === drag.target)
        ? current.elements.map((item) => item.target === drag.target ? { ...item, style } : item)
        : [...current.elements, { target: drag.target, style }];
      const next = { ...current, elements };
      layoutRef.current = next;
      setEditorLayout(next);
    };
    const onPointerUp = (event: PointerEvent) => {
      const drag = elementDragRef.current;
      if (drag?.pointerId !== event.pointerId) return;
      elementDragRef.current = null;
      if (drag.moved && window.parent !== window) {
        window.parent.postMessage({ type: 'campus-store-editor:layout-change', layout: layoutRef.current }, window.location.origin);
      }
    };
    document.addEventListener('pointerdown', onPointerDown, true);
    window.addEventListener('pointermove', onPointerMove, true);
    window.addEventListener('pointerup', onPointerUp, true);
    window.addEventListener('pointercancel', onPointerUp, true);
    return () => {
      document.removeEventListener('pointerdown', onPointerDown, true);
      window.removeEventListener('pointermove', onPointerMove, true);
      window.removeEventListener('pointerup', onPointerUp, true);
      window.removeEventListener('pointercancel', onPointerUp, true);
    };
  }, [editorPreview]);
  const storefrontStyle = {
    '--shopfront-accent': store.accentColor, '--shopfront-background': store.backgroundColor,
    '--shopfront-surface': store.surfaceColor, '--shopfront-text': store.textColor,
    '--shopfront-muted': store.mutedTextColor, '--shopfront-border': store.borderColor,
  } as CSSProperties;
  const profileFooterLinks = initialChrome.links.filter((link) => link.id.startsWith('profile-'));
  const profileUrls = new Set(profileFooterLinks.map((link) => link.url.replace(/\/$/, '').toLowerCase()));
  const renderedChrome = {
    ...initialChrome,
    logoUrl: store.logoUrl ?? null,
    shopName: store.name,
    copyrightText: layout.footer.copyrightText || initialChrome.copyrightText,
    links: [...profileFooterLinks, ...layout.footer.links.filter((link) => !profileUrls.has(link.url.replace(/\/$/, '').toLowerCase()))],
    elements: layout.elements,
    editorMode: editorPreview,
  };
  const coverImageUrl = store.coverImageUrl || '/images/shop-placeholder.svg';
  const dayValues = currentCampusDay();
  const today = dayValues.weekday;
  const openingStatus = currentOpeningStatus(store.operatingHours);
  const cleanHandle = (handle: string) => handle.trim().replace(/^@/, '');
  const contactMethods: ContactMethod[] = [];

  if (store.acceptsWhatsappOrders && store.whatsappNumber?.trim()) {
    contactMethods.push({
      key: 'whatsapp', label: 'WhatsApp',
      href: whatsappHref(store.whatsappNumber, 'Hi! I found ' + store.name + ' on Campus Store and would love to know more.'),
      inquiryHref: whatsappHref(store.whatsappNumber, 'Hi! I found ' + store.name + ' on Campus Store. Is this item available?'),
    });
  }
  if (store.telegramHandle?.trim()) {
    const href = 'https://t.me/' + encodeURIComponent(cleanHandle(store.telegramHandle));
    contactMethods.push({ key: 'telegram', label: 'Telegram', href, inquiryHref: href });
  }
  if (store.snapchatHandle?.trim()) {
    const href = 'https://www.snapchat.com/add/' + encodeURIComponent(cleanHandle(store.snapchatHandle));
    contactMethods.push({ key: 'snapchat', label: 'Snapchat', href, inquiryHref: href });
  }
  if (store.instagramHandle?.trim()) {
    const href = 'https://www.instagram.com/' + encodeURIComponent(cleanHandle(store.instagramHandle));
    contactMethods.push({ key: 'instagram', label: 'Instagram', href, inquiryHref: href });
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
    products: 'Products', food: 'Food & snacks', services: 'Services & bookings', hybrid: 'Products & services',
  } as Record<string, string>)[store.businessType] ?? 'Campus shop';
  const isShowingPlaceholderProducts = editorPreview && products.length === 0;
  const catalogProducts: Omit<ProductPreview, 'store'>[] = isShowingPlaceholderProducts ? [
    { id: -1, name: 'Sample campus essential', slug: 'sample-campus-essential', description: 'A preview product. Add real products to replace this card.', subcategory: 'Sample', price: 4500, stock: 5, imageUrl: '/images/product-placeholder.svg' },
    { id: -2, name: 'Everyday favourite', slug: 'sample-everyday-favourite', description: 'Use these cards to preview the way your catalog can look.', subcategory: 'Sample', price: 7200, stock: 3, imageUrl: '/images/product-placeholder.svg' },
    { id: -3, name: 'Made for campus', slug: 'sample-made-for-campus', description: 'Customize the card, image, text and price styling in the editor.', subcategory: 'Sample', price: 3000, stock: 8, imageUrl: '/images/product-placeholder.svg' },
  ] : products;
  const filteredProducts = catalogProducts
    .filter((product) =>
      searchMatches(search, [product.name, product.description, product.subcategory])
      && (!selectedSubcategory || product.subcategory === selectedSubcategory))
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
  const sectionText = (section: StorefrontLayoutSection, key: string, fallback: string) => {
    const value = section.content[key];
    return typeof value === 'string' && value.trim() ? value : fallback;
  };
  const elementContent = (target: string, fallback: string) => {
    const value = layout.elements?.find((element) => element.target === target)?.content;
    return typeof value === 'string' ? value : fallback;
  };
  const sectionStyle = (section: StorefrontLayoutSection) => ({
    '--shopfront-background': section.style.backgroundColor || store.backgroundColor,
    '--shopfront-surface': section.style.surfaceColor || store.surfaceColor,
    '--shopfront-text': section.style.textColor || store.textColor,
    '--shopfront-accent': section.style.accentColor || store.accentColor,
    '--shopfront-border': section.style.borderColor || store.borderColor,
  }) as CSSProperties;
  const elementStyle = (target: string) => {
    const style = layout.elements?.find((element) => element.target === target)?.style;
    return elementCss(style);
  };
  const editorTargetProps = (target: string) => {
    const appearance = layout.elements?.find((element) => element.target === target)?.style;
    return {
      'data-shop-editor-target': editorPreview ? target : undefined,
      'data-shop-editor-selected': editorPreview && editorSelection?.target === target ? 'true' : undefined,
      'data-shop-editor-free': appearance?.position === 'free' ? 'true' : undefined,
    };
  };
  const addedElementTargetProps = (target: string) => ({
    ...editorTargetProps(target),
    'data-shop-editor-target': target,
  });
  const sendStickerSelection = (sticker: StoreSticker) => {
    if (!editorPreview || window.parent === window) return;
    window.parent.postMessage({ type: 'campus-store-editor:select', target: 'sticker', stickerId: sticker.id }, window.location.origin);
  };
  const updateEditorSticker = (id: string, changes: Partial<StoreSticker>, notifyParent = true) => {
    const current = layoutRef.current;
    const next = { ...current, stickers: current.stickers.map((sticker) => sticker.id === id ? { ...sticker, ...changes } : sticker) };
    layoutRef.current = next;
    setEditorLayout(next);
    if (notifyParent && editorPreview && window.parent !== window) window.parent.postMessage({ type: 'campus-store-editor:layout-change', layout: next }, window.location.origin);
  };
  const beginEditorStickerDrag = (event: ReactPointerEvent<HTMLElement>, sticker: StoreSticker, mode: EditorStickerDrag['mode']) => {
    if (!editorPreview) return;
    event.preventDefault(); event.stopPropagation(); sendStickerSelection(sticker);
    const canvas = pageRef.current; if (!canvas) return;
    const rect = canvas.getBoundingClientRect();
    const centerX = rect.left + sticker.x / 100 * rect.width;
    const centerY = rect.top + sticker.y / 100 * rect.height;
    stickerDragRef.current = {
      id: sticker.id, mode, startX: event.clientX, startY: event.clientY,
      startStickerX: sticker.x, startStickerY: sticker.y, startSize: sticker.size, startRotation: sticker.rotation,
      startAngle: Math.atan2(event.clientY - centerY, event.clientX - centerX) * 180 / Math.PI,
    };
    event.currentTarget.setPointerCapture(event.pointerId);
  };
  const handleEditorStickerMove = (event: ReactPointerEvent<HTMLDivElement>) => {
    const drag = stickerDragRef.current; const canvas = pageRef.current;
    if (!drag || !canvas) return;
    const rect = canvas.getBoundingClientRect();
    if (drag.mode === 'move') {
      updateEditorSticker(drag.id, {
        x: Math.min(100, Math.max(0, drag.startStickerX + (event.clientX - drag.startX) / rect.width * 100)),
        y: Math.min(100, Math.max(0, drag.startStickerY + (event.clientY - drag.startY) / rect.height * 100)),
      }, false);
      return;
    }
    if (drag.mode === 'resize') {
      const delta = Math.max(event.clientX - drag.startX, event.clientY - drag.startY);
      updateEditorSticker(drag.id, { size: Math.min(260, Math.max(24, Math.round(drag.startSize + delta))) }, false);
      return;
    }
    const sticker = layoutRef.current.stickers.find((item) => item.id === drag.id); if (!sticker) return;
    const centerX = rect.left + drag.startStickerX / 100 * rect.width;
    const centerY = rect.top + drag.startStickerY / 100 * rect.height;
    const angle = Math.atan2(event.clientY - centerY, event.clientX - centerX) * 180 / Math.PI;
    updateEditorSticker(drag.id, { rotation: Math.min(180, Math.max(-180, Math.round(drag.startRotation + angle - drag.startAngle))) }, false);
  };
  const finishEditorStickerDrag = () => {
    const drag = stickerDragRef.current;
    stickerDragRef.current = null;
    if (drag && editorPreview && window.parent !== window) window.parent.postMessage({ type: 'campus-store-editor:layout-change', layout: layoutRef.current }, window.location.origin);
  };

  function renderSection(section: StorefrontLayoutSection) {
    const heading = (fallback: string) => sectionText(section, 'heading', fallback);
    const eyebrow = (fallback: string) => sectionText(section, 'eyebrow', fallback);
    const description = (fallback: string) => sectionText(section, 'description', fallback);
    switch (section.type) {
      case 'hero':
        return <section className="shopfront-hero section-shell" aria-labelledby="shopfront-title">
          <div className={'shopfront-cover shopfront-cover--' + store.bannerStyle + ' has-image'}>
            <img className="shopfront-cover-image" src={coverImageUrl} alt="" onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/shop-placeholder.svg'; }} />
            {eyebrow('Made for campus life') && <span className="shopfront-cover-label" style={elementStyle('hero:eyebrow')} {...editorTargetProps('hero:eyebrow')}><Icon name="sparkles" size={14} />{eyebrow('Made for campus life')}</span>}
            {store.verified && <span className="shopfront-cover-verified"><Icon name="shield-check" size={14} />Verified</span>}
            {store.billingTier === 'paid' && <span className="shopfront-cover-vendor pro-vendor-badge">Top Vendor</span>}
          </div>
          <div className="shopfront-identity">
            <div className="shopfront-logo" style={elementStyle('hero:logo')} {...editorTargetProps('hero:logo')}><img src={store.logoUrl || '/images/campus-store-logo.png'} alt={store.name + ' logo'} onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/campus-store-logo.png'; }} /></div>
            <div className="shopfront-identity-copy">
              <div className="shopfront-eyebrow-row">
                <span>{store.category}</span><i />{businessTypeLabel}
                {store.hoursStatusLabel && (
                  <span className={`open-now-pill${store.isOpenNow ? ' is-open' : ' is-closed'}`}>
                    <i aria-hidden="true" />
                    {store.hoursStatusLabel}
                  </span>
                )}
              </div>
              <h1 id="shopfront-title" style={elementStyle('hero:heading')} {...editorTargetProps('hero:heading')}>{heading(store.name)}</h1>
              {store.tagline && <p className="shopfront-tagline" style={elementStyle('hero:tagline') ?? elementStyle('hero:description')} {...editorTargetProps('hero:tagline')}>{store.tagline}</p>}
              {store.bio && <p className="shopfront-description" style={elementStyle('hero:bio') ?? elementStyle('hero:description')} {...editorTargetProps('hero:bio')}>{store.bio}</p>}
              {store.subcategories.length > 0 && <div className="shopfront-tags">{store.subcategories.map((tag) => <span key={tag}>{tag}</span>)}</div>}
            </div>
            <div className="shopfront-hero-actions">
              <a className="button button-dark" style={elementStyle('hero:primary-button')} {...editorTargetProps('hero:primary-button')} href="#shopfront-products"><Icon name="shopping-bag" size={16} />{sectionText(section, 'primaryButtonLabel', 'Browse products')}</a>
              {primaryContact && <a className="button button-outline shopfront-contact-button" style={elementStyle('hero:secondary-button')} {...editorTargetProps('hero:secondary-button')} href={primaryContact.href} target="_blank" rel="noopener noreferrer"><Icon name="message" size={15} />{sectionText(section, 'secondaryButtonLabel', 'Contact seller')}</a>}
            </div>
          </div>
        </section>;
      case 'announcement': {
        const text = sectionText(section, 'text', store.announcementBanner || '');
        return text ? <div className="shopfront-announcement" style={elementStyle('announcement:text')} {...editorTargetProps('announcement:text')}><Icon name="sparkles" size={14} />{text}</div> : null;
      }
      case 'shop_details':
        return <div className="shopfront-facts" style={elementStyle('shop-details:card')} {...editorTargetProps('shop-details:card')} aria-label={heading('Shop details')}>
          {typeof section.content.heading === 'string' && section.content.heading.trim() && <h2 className="shopfront-facts-custom-heading">{section.content.heading}</h2>}
          <div className="shopfront-fact"><span className={'shopfront-fact-icon' + (openingStatus === 'Open now' ? ' is-open' : '')}><i /></span><div><small>SHOP STATUS</small><b>{openingStatus ?? 'Campus shop'}</b><span>{store.campusZone || 'Covenant University'}</span></div></div>
          <div className="shopfront-fact"><span className="shopfront-fact-icon"><Icon name="map-pin" size={17} /></span><div><small>PICKUP</small><b>{store.offersPickup ? 'Campus collection' : 'Ask the seller'}</b><span>{store.offersPickup && store.pickupLocation ? store.pickupLocation : 'Arrange a convenient spot'}</span></div></div>
          <div className="shopfront-fact"><span className="shopfront-fact-icon"><Icon name="truck" size={18} /></span><div><small>DELIVERY</small><b>{store.offersDelivery ? 'Campus delivery' : 'Pickup available'}</b><span>{store.offersDelivery ? store.deliveryZones.length + ' campus ' + (store.deliveryZones.length === 1 ? 'area' : 'areas') : 'Contact for details'}</span></div></div>
          <div className="shopfront-fact"><span className="shopfront-fact-icon"><Icon name="package" size={17} /></span><div><small>COLLECTION TIME</small><b>{store.prepOrDeliveryTime || 'Arranged with seller'}</b><span>Direct from this campus shop</span></div></div>
        </div>;
      case 'catalog':
        return <section className="shopfront-catalog section-shell" id="shopfront-products" aria-labelledby="shopfront-catalog-title">
          <div className="shopfront-catalog-heading"><div><span className="shopfront-section-kicker" style={elementStyle('catalog:eyebrow')} {...editorTargetProps('catalog:eyebrow')}>{eyebrow('The collection')}</span><h2 id="shopfront-catalog-title" style={elementStyle('catalog:heading')} {...editorTargetProps('catalog:heading')}>{heading('Find your next favourite.')}</h2><p style={elementStyle('catalog:description')} {...editorTargetProps('catalog:description')}>{description('Browse what ' + store.name + ' has available on campus.')}</p></div>
            <div className="shopfront-catalog-actions"><span className="shopfront-product-count">{catalogProducts.length}<small>{catalogProducts.length === 1 ? 'item' : 'items'}</small></span>{cartCount > 0 && <Link className="shopfront-cart-trigger" href="/cart"><Icon name="basket" size={17} /><span>{cartCount} in cart</span><b>{formatNaira(cartSubtotal)}</b></Link>}</div>
          </div>
          {isShowingPlaceholderProducts && <p className="shopfront-editor-sample-note">Sample product cards · preview only until you add products</p>}
          <div className="shopfront-catalog-controls">
            <label className="shopfront-search" htmlFor="shopfront-search-input"><Icon name="search" size={17} /><input id="shopfront-search-input" type="search" value={search} onChange={(event) => { setSearch(event.target.value); setCatalogPage(1); }} placeholder={'Search ' + store.name + '...'} /><span>Search</span></label>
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
                  onClick={() => { setSortBy(opt.value as 'featured' | 'price_asc' | 'price_desc' | 'newest'); setCatalogPage(1); }}
                >
                  {opt.label}
                </button>
              ))}
            </div>
          </div>
          {store.subcategories.length > 0 && <div className="shopfront-category-chips" aria-label="Filter products by category"><button type="button" className={!selectedSubcategory ? 'is-active' : ''} aria-pressed={!selectedSubcategory} onClick={() => { setSelectedSubcategory(''); setCatalogPage(1); }}>All products</button>{store.subcategories.map((tag) => <button type="button" className={selectedSubcategory === tag ? 'is-active' : ''} aria-pressed={selectedSubcategory === tag} onClick={() => { setSelectedSubcategory(selectedSubcategory === tag ? '' : tag); setCatalogPage(1); }} key={tag}>{tag}</button>)}</div>}
          {paginatedProducts.length > 0 ? (
            <>
              <div className={'shopfront-product-grid shopfront-product-grid--' + store.layoutStyle}>{paginatedProducts.map((product, index) => {
                const sampleSuffix = isShowingPlaceholderProducts ? `-${index + 1}` : '';
                const target = (part: string) => isShowingPlaceholderProducts ? `catalog:sample-${part}${sampleSuffix}` : `catalog:product-${part}`;
                const productName = elementContent(target('name'), product.name);
                const productDescription = elementContent(target('description'), product.description || '');
                const productCategory = elementContent(target('category'), businessTypeLabel);
                const productPrice = elementContent(target('price'), formatNaira(product.price));
                const productButton = elementContent(target('button'), 'Add to cart');
                return <article className="shopfront-product-card" style={elementStyle(target('card'))} {...editorTargetProps(target('card'))} key={product.id}>
                  <Link className="shopfront-product-media" style={elementStyle(target('image'))} {...editorTargetProps(target('image'))} href={productHref(store.slug, product.slug)} aria-label={'View ' + productName}><img src={product.imageUrl || '/images/product-placeholder.svg'} alt={product.imageUrl ? productName : 'Product placeholder for ' + productName} loading="lazy" onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/product-placeholder.svg'; }} /><span className={'shopfront-stock-badge' + (product.stock > 0 ? ' is-available' : '')}><i />{product.stock > 0 ? 'Available' : 'Check availability'}</span><span className="shopfront-product-index">{String(index + 1).padStart(2, '0')}</span></Link>
                  <div className="shopfront-product-body"><span className="shopfront-product-category" style={elementStyle(target('category'))} {...editorTargetProps(target('category'))}>{productCategory}</span>{product.promoTag && <span className="promo-tag">{product.promoTag}</span>}<h3 style={elementStyle(target('name'))} {...editorTargetProps(target('name'))}><Link href={productHref(store.slug, product.slug)}>{productName}</Link></h3>{productDescription && <p style={elementStyle(target('description'))} {...editorTargetProps(target('description'))}>{productDescription}</p>}<div className="shopfront-product-bottom"><b style={elementStyle(target('price'))} {...editorTargetProps(target('price'))}>{productPrice}</b><span>{product.stock > 0 ? product.stock + ' in stock' : 'Limited availability'}</span></div><button type="button" className="shopfront-product-cta shopfront-product-cta--add" style={elementStyle(target('button'))} {...editorTargetProps(target('button'))} onClick={() => addProductToCart(product)} disabled={Boolean(store.isOwnStore) || isShowingPlaceholderProducts || product.stock <= 0 || (cart[product.id] ?? 0) >= product.stock}><span><Icon name="shopping-bag" size={15} />{store.isOwnStore ? 'Your listing' : (product.stock <= 0 ? 'Out of stock' : productButton)}</span><Icon name="arrow-right" size={15} /></button></div>
                </article>;
              })}</div>
              {totalCatalogPages > 1 && (
                <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200/70 pt-4 text-sm text-slate-600">
                  <span>Showing {(safeCatalogPage - 1) * perPage + 1}-{Math.min(safeCatalogPage * perPage, filteredProducts.length)} of {filteredProducts.length} items</span>
                  <div className="flex items-center gap-2">
                    <button type="button" className="button button-outline" disabled={safeCatalogPage <= 1} onClick={() => setCatalogPage((p) => Math.max(1, p - 1))}>Previous</button>
                    <span>Page {safeCatalogPage} of {totalCatalogPages}</span>
                    <button type="button" className="button button-outline" disabled={safeCatalogPage >= totalCatalogPages} onClick={() => setCatalogPage((p) => Math.min(totalCatalogPages, p + 1))}>Next</button>
                  </div>
                </div>
              )}
            </>
          ) : <div className="shopfront-empty-catalog"><span><Icon name={search || selectedSubcategory ? 'search' : 'package'} size={22} /></span><h3>{search || selectedSubcategory ? 'No matching products' : 'The collection is taking shape.'}</h3><p>{search || selectedSubcategory ? 'Try a different search or choose another category.' : 'Check back soon or contact the seller to ask what is available.'}</p>{(search || selectedSubcategory) && <button type="button" onClick={() => { setSearch(''); setSelectedSubcategory(''); setCatalogPage(1); }}>Clear filters</button>}</div>}
        </section>;
      case 'contact':
        return <section className="shopfront-side-card shopfront-contact-card section-shell"><span className="shopfront-section-kicker" style={elementStyle('contact:eyebrow')} {...editorTargetProps('contact:eyebrow')}>{eyebrow('Say hello')}</span><h2 style={elementStyle('contact:heading')} {...editorTargetProps('contact:heading')}>{heading('Talk to the seller.')}</h2><p style={elementStyle('contact:description')} {...editorTargetProps('contact:description')}>{description('Questions about a product, order, or pickup? Reach out directly.')}</p><div className="shopfront-contact-list">{contactMethods.map((contact) => <a href={contact.href} target="_blank" rel="noopener noreferrer" key={contact.label}><span><Icon name="message" size={15} />{contact.label}</span><Icon name="arrow-up-right" size={15} /></a>)}</div>{!contactMethods.length && <p className="shopfront-muted-note">Seller contact details are not available right now.</p>}</section>;
      case 'campus_details':
        return <section className="shopfront-side-card section-shell"><span className="shopfront-section-kicker" style={elementStyle('campus-details:eyebrow')} {...editorTargetProps('campus-details:eyebrow')}>{eyebrow('Campus details')}</span><h2 style={elementStyle('campus-details:heading')} {...editorTargetProps('campus-details:heading')}>{heading('Close by, on campus.')}</h2>{store.campusZone && <div className="shopfront-location-line"><Icon name="map-pin" size={15} /><span>Serving <b>{store.campusZone}</b></span></div>}{store.offersPickup && store.pickupLocation && <div className="shopfront-location-line"><Icon name="shopping-bag" size={15} /><span>Pickup at <b>{store.pickupLocation}</b></span></div>}{store.offersDelivery && store.deliveryZones.length > 0 && <div className="shopfront-delivery-zones">{store.deliveryZones.map((zone) => <div key={zone.name}><span>{zone.name}</span><b>{zone.fee === 0 ? 'Free' : formatNaira(zone.fee)}</b></div>)}</div>}</section>;
      case 'hours':
        return <section className="shopfront-side-card shopfront-hours-card section-shell"><div className="shopfront-hours-heading"><div><span className="shopfront-section-kicker" style={elementStyle('hours:eyebrow')} {...editorTargetProps('hours:eyebrow')}>{eyebrow('Opening hours')}</span><h2 style={elementStyle('hours:heading')} {...editorTargetProps('hours:heading')}>{heading('Plan a visit.')}</h2></div>{openingStatus && <span className={'shopfront-hours-status' + (openingStatus === 'Open now' ? ' is-open' : '')}>{openingStatus}</span>}</div>{Object.keys(store.operatingHours).length ? <div className="shopfront-hours-list">{weekdays.map((day) => { const hours = store.operatingHours[day]; return <div className={day === today ? 'is-today' : ''} key={day}><span>{day}{day === today ? ' · Today' : ''}</span><b>{hours?.open && hours.start && hours.end ? formatTime(hours.start) + ' - ' + formatTime(hours.end) : 'Closed'}</b></div>; })}</div> : <p className="shopfront-muted-note">Hours have not been listed. Message the seller to check when they are available.</p>}</section>;
      case 'policies':
        return <section className="shopfront-side-card shopfront-policy-card section-shell"><span className="shopfront-section-kicker" style={elementStyle('policies:eyebrow')} {...editorTargetProps('policies:eyebrow')}>{eyebrow('Before you order')}</span><h2 style={elementStyle('policies:heading')} {...editorTargetProps('policies:heading')}>{heading('Good to know.')}</h2>{store.returnPolicy && <div><b>Returns & exchanges</b><p>{store.returnPolicy}</p></div>}{store.orderInstructions && <div><b>Order notes</b><p>{store.orderInstructions}</p></div>}{!store.returnPolicy && !store.orderInstructions && <p className="shopfront-muted-note">No additional order policies have been listed.</p>}</section>;
      case 'call_to_action': {
        const url = sectionText(section, 'buttonUrl', '/explore');
        const button = <><Icon name="store" size={16} />{sectionText(section, 'buttonLabel', 'Explore marketplace')}</>;
        return <section className="shopfront-bottom-cta section-shell"><div><span className="shopfront-section-kicker" style={elementStyle('call-to-action:eyebrow')} {...editorTargetProps('call-to-action:eyebrow')}>{eyebrow('Shop local at CU')}</span><h2 style={elementStyle('call-to-action:heading')} {...editorTargetProps('call-to-action:heading')}>{heading('Good finds, closer to home.')}</h2><p style={elementStyle('call-to-action:description')} {...editorTargetProps('call-to-action:description')}>{description('Explore more shops and products from the Covenant University community.')}</p></div>{url.startsWith('https://') ? <a className="button button-dark" style={elementStyle('call-to-action:button')} {...editorTargetProps('call-to-action:button')} href={url} target="_blank" rel="noopener noreferrer">{button}</a> : <Link className="button button-dark" style={elementStyle('call-to-action:button')} {...editorTargetProps('call-to-action:button')} href={url}>{button}</Link>}</section>;
      }
      case 'custom':
        if (section.id.startsWith('element-heading-')) {
          const target = addedElementTarget(section.id);
          return <h2 className="shopfront-added-element shopfront-added-heading section-shell" style={elementStyle(target)} {...addedElementTargetProps(target)}>{section.content.heading || 'Add a heading'}</h2>;
        }
        if (section.id.startsWith('element-text-')) {
          const target = addedElementTarget(section.id);
          return <div className="shopfront-added-element shopfront-added-text section-shell" style={elementStyle(target)} {...addedElementTargetProps(target)}>{section.content.description || 'Add text to this area.'}</div>;
        }
        if (section.id.startsWith('element-button-')) {
          const target = addedElementTarget(section.id);
          return <a className="button button-dark shopfront-added-element shopfront-added-button" style={elementStyle(target)} {...addedElementTargetProps(target)} href={section.content.buttonUrl || '/explore'}>{section.content.buttonLabel || 'Add button label'}<Icon name="arrow-right" size={15} /></a>;
        }
        if (section.id.startsWith('element-image-')) {
          const target = addedElementTarget(section.id);
          return section.content.imageUrl
            ? <img className="shopfront-added-element shopfront-added-image" style={elementStyle(target)} {...addedElementTargetProps(target)} src={section.content.imageUrl} alt="" loading="lazy" />
            : <div className="shopfront-added-element shopfront-added-image-placeholder section-shell" style={elementStyle(target)} {...addedElementTargetProps(target)}><Icon name="image" size={24} /><span>Choose an image in the properties panel</span></div>;
        }
        if (section.id.startsWith('element-callout-')) {
          const target = addedElementTarget(section.id);
          return <article className="shopfront-added-element shopfront-added-callout section-shell" style={elementStyle(target)} {...addedElementTargetProps(target)}><span className="shopfront-section-kicker">{section.content.eyebrow || 'Featured'}</span><h2>{section.content.heading || 'Add a callout heading'}</h2><p>{section.content.description || 'Add a short message to highlight here.'}</p><a className="button button-dark" href={section.content.buttonUrl || '/explore'}>{section.content.buttonLabel || 'Add button label'}<Icon name="arrow-right" size={15} /></a></article>;
        }
        if (section.id.startsWith('element-divider-')) {
          const target = addedElementTarget(section.id);
          return <hr className="shopfront-added-element shopfront-custom-divider section-shell" style={elementStyle(target)} {...addedElementTargetProps(target)} />;
        }
        if (section.id.startsWith('element-spacer-')) {
          const target = addedElementTarget(section.id);
          return <div className={'shopfront-added-element shopfront-custom-spacer' + (editorPreview ? ' is-editor-placeholder' : '')} style={elementStyle(target)} {...addedElementTargetProps(target)}>{editorPreview && <span>Spacer</span>}</div>;
        }
        return <article className={'shopfront-custom-content section-shell' + (section.content.imageUrl ? ' has-image' : '')}>{section.content.imageUrl && <img className="shopfront-custom-image" style={elementStyle('custom:image')} {...editorTargetProps('custom:image')} src={section.content.imageUrl} alt="" loading="lazy" />}<div className="shopfront-custom-copy">{section.content.eyebrow && <span className="shopfront-section-kicker" style={elementStyle('custom:eyebrow')} {...editorTargetProps('custom:eyebrow')}>{section.content.eyebrow}</span>}{section.content.heading && <h2 style={elementStyle('custom:heading')} {...editorTargetProps('custom:heading')}>{section.content.heading}</h2>}{section.content.description && <FormattedCopy value={section.content.description} style={elementStyle('custom:description')} editorTarget={editorPreview ? 'custom:description' : undefined} />}{section.content.buttonLabel && section.content.buttonUrl && <a className="button button-dark" style={elementStyle('custom:button')} {...editorTargetProps('custom:button')} href={section.content.buttonUrl}>{section.content.buttonLabel}<Icon name="arrow-right" size={15} /></a>}</div></article>;
      default:
        return null;
    }
  }

  const storeSaved = (favorites?.stores ?? []).includes(store.id);
  function submitStoreReport(event: FormEvent) {
    event.preventDefault();
    router.post('/reports', {
      reportable_type: 'store',
      reportable_id: store.id,
      reason: reportReason,
      details: reportDetails || undefined,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        setReportOpen(false);
        setReportReason('');
        setReportDetails('');
      },
    });
  }

  return <SiteLayout title={store.name} headerVariant="storefront" themeStyle={storefrontStyle} storefrontChrome={renderedChrome} description={socialMeta.description} ogTitle={socialMeta.title} ogImage={socialMeta.imageUrl} ogUrl={socialMeta.url}>
    <div ref={pageRef} className="shopfront-page" style={storefrontStyle}>
      <div className="shopfront-builder-flow">{layout.sections.filter((section) => section.enabled).map((section) => <div key={section.id} data-shop-editor-section={section.id} data-shop-editor-section-type={section.type} data-shop-editor-selected-section={editorPreview && editorSelection?.target === 'section' && editorSelection.sectionId === section.id ? 'true' : undefined} className={'shopfront-builder-section shopfront-builder-section--' + section.type + ' shopfront-builder-section--layout-' + (section.style.layout || 'default') + ' shopfront-builder-section--align-' + (section.style.alignment || 'left') + ' shopfront-builder-section--space-' + (section.style.spacing || 'normal')} style={sectionStyle(section)}>{renderSection(section)}</div>)}</div>
      <div className="shopfront-layout-stickers" data-shop-editor-preview={editorPreview ? 'true' : undefined} aria-hidden={!editorPreview} onPointerMove={handleEditorStickerMove} onPointerUp={finishEditorStickerDrag} onPointerCancel={finishEditorStickerDrag}>{(layout.stickers ?? []).map((sticker) => <span key={sticker.id} data-shop-editor-target="sticker" data-shop-editor-sticker-id={sticker.id} data-shop-editor-selected={editorSelection?.stickerId === sticker.id ? 'true' : undefined} className={`shopfront-layout-sticker${editorSelection?.stickerId === sticker.id ? ' is-selected' : ''}`} style={{ left: sticker.x + '%', top: sticker.y + '%', fontSize: sticker.size + 'px', width: sticker.imageUrl ? sticker.size + 'px' : undefined, height: sticker.imageUrl ? sticker.size + 'px' : undefined, transform: `translate(-50%, -50%) rotate(${sticker.rotation}deg)` }} onPointerDown={(event) => beginEditorStickerDrag(event, sticker, 'move')}>{sticker.imageUrl ? <img src={sticker.imageUrl} alt="" draggable={false} /> : sticker.emoji}{editorPreview && editorSelection?.stickerId === sticker.id && <><button type="button" className="shopfront-sticker-rotate" aria-label="Rotate sticker" onPointerDown={(event) => beginEditorStickerDrag(event, sticker, 'rotate')}>↻</button><button type="button" className="shopfront-sticker-resize" aria-label="Resize sticker" onPointerDown={(event) => beginEditorStickerDrag(event, sticker, 'resize')}>↘</button></>}</span>)}</div>

      {!editorPreview && (
        <section className="section-shell shopfront-trust-strip" aria-label="Store ratings and feedback">
          <div className="shopfront-trust-header">
            <div className="shopfront-trust-rating">
              <span className="shopfront-section-kicker">VERIFIED REVIEWS</span>
              <h2>{ratingSummary && ratingSummary.count > 0 ? `${ratingSummary.average} ★ (${ratingSummary.count} ${ratingSummary.count === 1 ? 'review' : 'reviews'})` : 'Verified campus reviews'}</h2>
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

          <ReviewsSection
            actionUrl={`/${encodeURIComponent(store.slug)}/reviews`}
            loginRedirectUrl={`/${encodeURIComponent(store.slug)}`}
            targetLabel="shop"
            reviews={reviews}
            ratingSummary={ratingSummary}
            canReview={canReviewStore}
            hasReviewed={hasReviewedStore}
            isAuthenticated={Boolean(auth.user)}
          />
        </section>
      )}
    </div>
  </SiteLayout>;
}
