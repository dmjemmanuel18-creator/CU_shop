import { useCallback, useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { Head } from '@inertiajs/react';
import type { ActiveAdminStore, AdminStore } from '../../Components/AdminLayout';
import BuilderToolbar, { type DraftSaveState } from '../../Components/Builder/BuilderToolbar';
import LayerTree from '../../Components/Builder/LayerTree';
import BlockPalette from '../../Components/Builder/BlockPalette';
import MediaLibraryModal from '../../Components/Builder/MediaLibraryModal';
import PageManagerModal from '../../Components/Builder/PageManagerModal';
import RevisionHistoryModal from '../../Components/Builder/RevisionHistoryModal';
import StarterTemplatesModal from '../../Components/Builder/StarterTemplatesModal';
import PropertyInspector, { type InspectorTab } from '../../Components/Builder/PropertyInspector';
import { applyTemplateThemeTokens, type PageThemeVariant, type StoreStarterTemplate } from '../../lib/storeStarterTemplates';
import {
  canRemoveNode,
  displayNameForNode,
  duplicateNodeById,
  findNodeById,
  findParentNode,
  generateBlockId,
  insertBlockSmart,
  moveNodeInTree,
  moveSiblingOffset,
  removeNodeById,
  updateNodeById,
  type BlockStyleLayer,
  type BuilderBreakpoint,
  type BuilderFooterLink,
  type BuilderMediaAsset,
  type BuilderMediaQuota,
  type BuilderNode,
  type BuilderPagePayload,
  type BuilderPageTree,
  type BuilderRevisionItem,
  type BuilderSticker,
  type BuilderThemeConfig,
} from '../../lib/storeBuilderTypes';
import type { CuratedGoogleFont, FontPairing, StarterColorPreset } from '../../lib/storeThemeCatalog';

interface DesignProps {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  builderVersion?: number;
  pages?: BuilderPagePayload[];
  activePage: BuilderPagePayload;
  draftTheme: BuilderThemeConfig;
  hasUnpublishedChanges?: boolean;
  draftSavedAt?: string | null;
  publishedAt?: string | null;
  revisions?: BuilderRevisionItem[];
  mediaAssets?: BuilderMediaAsset[];
  mediaQuota?: BuilderMediaQuota;
  mediaFolders?: Record<string, string>;
  colorPresets?: StarterColorPreset[];
  googleFonts?: CuratedGoogleFont[];
  fontPairings?: FontPairing[];
  bannerStyles: Record<string, string>;
  layoutStyles: Record<string, string>;
  socialProfiles: BuilderFooterLink[];
  subcategories?: string[];
}

interface BuilderSnapshot {
  tree: BuilderPageTree;
  theme: BuilderThemeConfig;
}

interface HistoryEntry {
  snapshot: BuilderSnapshot;
  signature: string;
}

const STICKER_EMOJIS = ['✨', '🎓', '🛍️', '⭐', '💚', '🍔', '📦', '☕', '📚', '🎉', '🧸', '🛒'];

function readCsrfToken(): string {
  if (typeof document === 'undefined') return '';
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

function stripTransientUrlsFromTree(tree: BuilderPageTree): BuilderPageTree {
  const cleanNode = (node: BuilderNode): BuilderNode => {
    const nextProps = { ...node.props };
    delete nextProps.imageUrl;
    delete nextProps.beforeImageUrl;
    delete nextProps.afterImageUrl;
    if (Array.isArray(nextProps.slides)) {
      nextProps.slides = nextProps.slides.map((s: Record<string, unknown>) => {
        const copy = { ...s };
        delete copy.imageUrl;
        return copy;
      });
    }
    if (Array.isArray(nextProps.images)) {
      nextProps.images = nextProps.images.map((img: Record<string, unknown>) => {
        const copy = { ...img };
        delete copy.imageUrl;
        return copy;
      });
    }
    if (Array.isArray(nextProps.tiles)) {
      nextProps.tiles = nextProps.tiles.map((t: Record<string, unknown>) => {
        const copy = { ...t };
        delete copy.imageUrl;
        return copy;
      });
    }

    const nextStyle = { ...node.style, base: { ...(node.style?.base ?? {}) } };
    delete nextStyle.base.backgroundImageUrl;
    if (nextStyle.tablet) {
      nextStyle.tablet = { ...nextStyle.tablet };
      delete nextStyle.tablet.backgroundImageUrl;
    }
    if (nextStyle.mobile) {
      nextStyle.mobile = { ...nextStyle.mobile };
      delete nextStyle.mobile.backgroundImageUrl;
    }

    return {
      ...node,
      props: nextProps,
      style: nextStyle,
      children: node.children ? node.children.map(cleanNode) : undefined,
    };
  };

  return {
    version: 2,
    nodes: tree.nodes.map(cleanNode),
    stickers: (tree.stickers ?? []).map(({ imageUrl: _url, ...st }) => st),
  };
}

export default function Design({
  activeStore,
  pages: initialPages = [],
  activePage,
  draftTheme: initialTheme,
  hasUnpublishedChanges: initialUnpublished = false,
  revisions: initialRevisions = [],
  mediaAssets: initialMediaAssets = [],
  mediaQuota: initialQuota = { maxAssets: 50, maxBytes: 52428800, usedAssets: 0, usedBytes: 0 },
  mediaFolders = { general: 'General', banners: 'Banners & Covers', gallery: 'Gallery & Lookbook', stickers: 'Stickers & Badges', logos: 'Brand & Logos' },
  colorPresets = [],
  googleFonts = [],
  fontPairings = [],
  bannerStyles,
  layoutStyles,
  socialProfiles,
  subcategories = [],
}: DesignProps) {
  const initialTree: BuilderPageTree = activePage?.draftTree ?? activePage?.publishedTree ?? {
    version: 2,
    nodes: [],
    stickers: [],
  };

  const [pages, setPages] = useState<BuilderPagePayload[]>(() =>
    initialPages.length > 0 ? initialPages : [activePage],
  );
  const [currentPage, setCurrentPage] = useState<BuilderPagePayload>(activePage);
  const [tree, setTree] = useState<BuilderPageTree>(initialTree);
  const [theme, setTheme] = useState<BuilderThemeConfig>(initialTheme);
  const [selectedNodeId, setSelectedNodeId] = useState<string | null>(initialTree.nodes[0]?.id ?? null);
  const [selectedPartKey, setSelectedPartKey] = useState<string | null>(null);
  const [selectedStickerId, setSelectedStickerId] = useState<string | null>(null);
  const [inspectorTab, setInspectorTab] = useState<InspectorTab>('block');
  const [themePanelTab, setThemePanelTab] = useState<InspectorTab>('theme');
  const [device, setDevice] = useState<BuilderBreakpoint>('desktop');
  const [zoom, setZoom] = useState<100 | 85 | 75>(100);

  // Studio Left Rail flow: Templates -> Theme (+ Layers utility); Add lives in the header
  const [activeRailPanel, setActiveRailPanel] = useState<'templates' | 'theme' | 'layers' | null>(() =>
    typeof window !== 'undefined' && window.innerWidth <= 1024 ? null : 'templates',
  );
  const [inspectorOverlayOpen, setInspectorOverlayOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [shortcutsOpen, setShortcutsOpen] = useState(false);
  const [isCompactViewport, setIsCompactViewport] = useState<boolean>(() =>
    typeof window !== 'undefined' ? window.matchMedia('(max-width: 1024px)').matches : false,
  );

  useEffect(() => {
    if (typeof window === 'undefined') return;
    const mq = window.matchMedia('(max-width: 1024px)');
    const onChange = (e: MediaQueryListEvent) => setIsCompactViewport(e.matches);
    setIsCompactViewport(mq.matches);
    mq.addEventListener('change', onChange);
    return () => mq.removeEventListener('change', onChange);
  }, []);

  const [pageManagerOpen, setPageManagerOpen] = useState(false);
  const [insertTargetParentId, setInsertTargetParentId] = useState<string | null>(null);
  const [stickerPopoverOpen, setStickerPopoverOpen] = useState(false);
  const [mediaModalState, setMediaModalState] = useState<{
    open: boolean;
    title?: string;
    folder?: string;
    onSelect?: (asset: BuilderMediaAsset) => void;
  }>({ open: false });
  const [revisionsOpen, setRevisionsOpen] = useState(false);

  const [mediaAssets, setMediaAssets] = useState<BuilderMediaAsset[]>(initialMediaAssets);
  const [mediaQuota, setMediaQuota] = useState<BuilderMediaQuota>(initialQuota);
  const [revisions, setRevisions] = useState<BuilderRevisionItem[]>(initialRevisions);
  const [copiedStyle, setCopiedStyle] = useState<BlockStyleLayer | null>(null);

  const [saveState, setSaveState] = useState<DraftSaveState>('idle');
  const [hasUnpublishedChanges, setHasUnpublishedChanges] = useState<boolean>(initialUnpublished);
  const [publishing, setPublishing] = useState(false);
  const [applyingTemplateKey, setApplyingTemplateKey] = useState<string | null>(null);
  const [startingBlank, setStartingBlank] = useState(false);
  const [revisionBusy, setRevisionBusy] = useState(false);
  const [toast, setToast] = useState<{ kind: 'success' | 'error'; message: string } | null>(null);

  const previewFrameRef = useRef<HTMLIFrameElement | null>(null);
  const autoSaveTimerRef = useRef<number | null>(null);
  const historyTimerRef = useRef<number | null>(null);
  const skipNextAutoSaveRef = useRef(true);
  const skipNextIframeSyncRef = useRef(false);
  const latestStateRef = useRef<{ tree: BuilderPageTree; theme: BuilderThemeConfig }>({ tree, theme });
  latestStateRef.current = { tree, theme };

  const [historyAvailability, setHistoryAvailability] = useState({ canUndo: false, canRedo: false });
  const historyRef = useRef<{
    past: HistoryEntry[];
    future: HistoryEntry[];
    present: HistoryEntry | null;
    lastEditAt: number;
  }>({ past: [], future: [], present: null, lastEditAt: 0 });

  const showToast = useCallback((kind: 'success' | 'error', message: string) => {
    setToast({ kind, message });
    window.setTimeout(() => {
      setToast((curr) => (curr?.message === message ? null : curr));
    }, 3800);
  }, []);

  // Debounced Undo / Redo history tracking (avoids blocking main thread on rapid pixel nudges)
  useEffect(() => {
    const recordSnapshot = () => {
      const snapshot: BuilderSnapshot = {
        tree: JSON.parse(JSON.stringify(tree)) as BuilderPageTree,
        theme: JSON.parse(JSON.stringify(theme)) as BuilderThemeConfig,
      };
      const signature = JSON.stringify(snapshot);
      const history = historyRef.current;

      if (!history.present) {
        historyRef.current = { ...history, present: { snapshot, signature } };
        setHistoryAvailability({ canUndo: false, canRedo: false });
        return;
      }
      if (history.present.signature === signature) return;

      const now = Date.now();
      const past = now - history.lastEditAt > 600
        ? [...history.past, history.present].slice(-80)
        : history.past;

      historyRef.current = {
        past,
        future: [],
        present: { snapshot, signature },
        lastEditAt: now,
      };
      setHistoryAvailability({ canUndo: past.length > 0, canRedo: false });
    };

    if (!historyRef.current.present) {
      recordSnapshot();
      return;
    }

    if (historyTimerRef.current) window.clearTimeout(historyTimerRef.current);
    historyTimerRef.current = window.setTimeout(recordSnapshot, 320);
    return () => {
      if (historyTimerRef.current) window.clearTimeout(historyTimerRef.current);
    };
  }, [tree, theme]);

  const undo = useCallback(() => {
    const history = historyRef.current;
    const previous = history.past[history.past.length - 1];
    if (!previous || !history.present) return;
    historyRef.current = {
      past: history.past.slice(0, -1),
      future: [history.present, ...history.future],
      present: previous,
      lastEditAt: 0,
    };
    setTree(previous.snapshot.tree);
    setTheme(previous.snapshot.theme);
    setHistoryAvailability({ canUndo: history.past.length > 1, canRedo: true });
  }, []);

  const redo = useCallback(() => {
    const history = historyRef.current;
    const next = history.future[0];
    if (!next || !history.present) return;
    const past = [...history.past, history.present].slice(-80);
    historyRef.current = {
      past,
      future: history.future.slice(1),
      present: next,
      lastEditAt: 0,
    };
    setTree(next.snapshot.tree);
    setTheme(next.snapshot.theme);
    setHistoryAvailability({ canUndo: true, canRedo: history.future.length > 1 });
  }, []);

  const saveDraftNow = useCallback(async () => {
    if (autoSaveTimerRef.current) {
      window.clearTimeout(autoSaveTimerRef.current);
      autoSaveTimerRef.current = null;
    }
    setSaveState('saving');
    try {
      const current = latestStateRef.current;
      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/builder/draft`, {
        method: 'PATCH',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': readCsrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          page_slug: currentPage?.slug ?? 'home',
          tree: stripTransientUrlsFromTree(current.tree),
          theme: current.theme,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setSaveState('error');
        const firstError = data?.errors ? Object.values(data.errors as Record<string, string[]>)[0]?.[0] : null;
        if (firstError) showToast('error', firstError);
        return;
      }
      setSaveState('saved');
      setHasUnpublishedChanges(Boolean(data.hasUnpublishedChanges));
      setPages((prev) =>
        prev.map((p) => (p.id === currentPage.id ? { ...p, draftTree: current.tree } : p)),
      );
    } catch {
      setSaveState('error');
    }
  }, [activeStore.slug, currentPage?.id, currentPage?.slug, showToast]);

  // Debounced auto-save to draft
  useEffect(() => {
    if (skipNextAutoSaveRef.current) {
      skipNextAutoSaveRef.current = false;
      return;
    }
    setSaveState('dirty');
    setHasUnpublishedChanges(true);
    if (autoSaveTimerRef.current) window.clearTimeout(autoSaveTimerRef.current);
    autoSaveTimerRef.current = window.setTimeout(() => {
      void saveDraftNow();
    }, 2400);
    return () => {
      if (autoSaveTimerRef.current) window.clearTimeout(autoSaveTimerRef.current);
    };
  }, [tree, theme, saveDraftNow]);

  const publishNow = useCallback(async () => {
    if (autoSaveTimerRef.current) {
      window.clearTimeout(autoSaveTimerRef.current);
      autoSaveTimerRef.current = null;
    }
    setPublishing(true);
    try {
      const current = latestStateRef.current;
      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/builder/publish`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': readCsrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          page_slug: currentPage?.slug ?? 'home',
          tree: stripTransientUrlsFromTree(current.tree),
          theme: current.theme,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        const firstError = data?.errors ? Object.values(data.errors as Record<string, string[]>)[0]?.[0] : data?.message;
        showToast('error', firstError || 'Could not publish storefront.');
        return;
      }
      setSaveState('saved');
      setHasUnpublishedChanges(false);
      setPages((prev) =>
        prev.map((p) =>
          p.id === currentPage.id
            ? { ...p, isPublished: true, draftTree: current.tree, publishedTree: current.tree }
            : { ...p, isPublished: true },
        ),
      );
      if (data.revisions) setRevisions(data.revisions as BuilderRevisionItem[]);
      if (data.mediaAssets) setMediaAssets(data.mediaAssets as BuilderMediaAsset[]);
      showToast('success', 'Storefront and all pages published live!');
    } catch {
      showToast('error', 'Network error while publishing. Please try again.');
    } finally {
      setPublishing(false);
    }
  }, [activeStore.slug, currentPage?.id, currentPage?.slug, showToast]);

  const uploadBrandFile = async (key: 'logo' | 'cover_image' | 'landing_card_image', file: File) => {
    const folder = key === 'logo' ? 'logos' : 'banners';
    const fd = new FormData();
    fd.append('image', file);
    fd.append('folder', folder);
    try {
      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/builder/media`, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': readCsrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: fd,
      });
      const data = await res.json();
      if (!res.ok || !data.asset) {
        showToast('error', data?.errors?.image?.[0] || 'Brand image upload failed.');
        return;
      }
      const asset = data.asset as BuilderMediaAsset;
      setMediaAssets((prev) => [asset, ...prev.filter((a) => a.id !== asset.id)]);
      if (data.quota) setMediaQuota(data.quota as BuilderMediaQuota);
      if (key === 'logo') setTheme((t) => ({ ...t, logoPath: asset.path, logoUrl: asset.url }));
      if (key === 'cover_image') setTheme((t) => ({ ...t, coverImagePath: asset.path, coverImageUrl: asset.url }));
      if (key === 'landing_card_image') setTheme((t) => ({ ...t, landingCardImagePath: asset.path, landingCardImageUrl: asset.url }));
      showToast('success', 'Uploaded to Media Library and applied to draft.');
    } catch {
      showToast('error', 'Could not upload image.');
    }
  };

  // Revision operations
  const createCheckpoint = async (label: string) => {
    setRevisionBusy(true);
    try {
      const current = latestStateRef.current;
      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/builder/revisions`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': readCsrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          label,
          page_slug: currentPage?.slug ?? 'home',
          tree: stripTransientUrlsFromTree(current.tree),
          theme: current.theme,
        }),
      });
      const data = await res.json();
      if (res.ok && data.revisions) {
        setRevisions(data.revisions as BuilderRevisionItem[]);
        showToast('success', `Checkpoint "${label}" saved.`);
      }
    } finally {
      setRevisionBusy(false);
    }
  };

  const restoreRevision = async (revisionId: number) => {
    setRevisionBusy(true);
    try {
      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/builder/revisions/${revisionId}/restore`, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': readCsrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
      });
      const data = await res.json();
      if (res.ok && data.page?.draftTree) {
        skipNextAutoSaveRef.current = true;
        if (data.pages) {
          const restoredPages = data.pages as BuilderPagePayload[];
          setPages(restoredPages);
          const matching = restoredPages.find((p) => p.slug === currentPage.slug) ?? restoredPages[0];
          if (matching) {
            setCurrentPage(matching);
            setTree(matching.draftTree ?? (data.page.draftTree as BuilderPageTree));
          } else {
            setTree(data.page.draftTree as BuilderPageTree);
          }
        } else {
          setTree(data.page.draftTree as BuilderPageTree);
        }
        if (data.draftTheme) setTheme(data.draftTheme as BuilderThemeConfig);
        setHasUnpublishedChanges(true);
        setSaveState('saved');
        showToast('success', 'Snapshot restored into your draft. Click Publish when ready to go live.');
      }
    } finally {
      setRevisionBusy(false);
    }
  };

  const discardDraft = async () => {
    setRevisionBusy(true);
    try {
      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/builder/discard-draft`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': readCsrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify({ page_slug: currentPage?.slug ?? 'home' }),
      });
      const data = await res.json();
      if (res.ok && data.page?.draftTree) {
        skipNextAutoSaveRef.current = true;
        setTree(data.page.draftTree as BuilderPageTree);
        if (data.draftTheme) setTheme(data.draftTheme as BuilderThemeConfig);
        setHasUnpublishedChanges(false);
        setSaveState('saved');
        setRevisionsOpen(false);
        showToast('success', 'Draft reset to your live published design.');
      }
    } finally {
      setRevisionBusy(false);
    }
  };

  const switchToPage = useCallback(
    async (targetPage: BuilderPagePayload) => {
      if (targetPage.id === currentPage.id && targetPage.slug === currentPage.slug) return;

      // Flush current page edits locally & remotely first
      const snapshotTree = latestStateRef.current.tree;
      setPages((prev) => prev.map((p) => (p.id === currentPage.id ? { ...p, draftTree: snapshotTree } : p)));
      if (saveState === 'dirty') {
        await saveDraftNow();
      }

      const nextTree: BuilderPageTree = targetPage.draftTree ?? targetPage.publishedTree ?? {
        version: 2,
        nodes: [],
        stickers: [],
      };

      skipNextAutoSaveRef.current = true;
      setCurrentPage(targetPage);
      setTree(nextTree);
      setSelectedNodeId(nextTree.nodes[0]?.id ?? null);
      setSelectedPartKey(null);
      setSelectedStickerId(null);
      historyRef.current = { past: [], future: [], present: null, lastEditAt: 0 };
      setHistoryAvailability({ canUndo: false, canRedo: false });

      if (typeof window !== 'undefined') {
        const url = new URL(window.location.href);
        if (targetPage.isHome) url.searchParams.delete('page');
        else url.searchParams.set('page', targetPage.slug);
        window.history.replaceState({}, '', url.toString());
      }
    },
    [currentPage.id, currentPage.slug, saveDraftNow, saveState],
  );

  const applyMultiPageSiteTemplate = useCallback(
    async (tpl: StoreStarterTemplate) => {
      if (autoSaveTimerRef.current) {
        window.clearTimeout(autoSaveTimerRef.current);
        autoSaveTimerRef.current = null;
      }
      setApplyingTemplateKey(tpl.key);
      try {
        const nextTheme = applyTemplateThemeTokens(tpl, latestStateRef.current.theme);
        const pagesPayload = tpl.pages.map((pg) => ({
          title: pg.title,
          slug: pg.slug,
          is_home: pg.isHome,
          show_in_nav: pg.showInNav,
          seo_title: pg.seoTitle ?? null,
          seo_description: pg.seoDescription ?? null,
          tree: stripTransientUrlsFromTree(pg.buildTree()),
        }));

        const res = await fetch(
          `/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/builder/apply-template`,
          {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              Accept: 'application/json',
              'X-CSRF-TOKEN': readCsrfToken(),
              'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
              template_name: tpl.name,
              theme: nextTheme,
              pages: pagesPayload,
            }),
          },
        );
        const data = await res.json();
        if (!res.ok || !data.activePage) {
          const firstError = data?.errors
            ? Object.values(data.errors as Record<string, string[]>)[0]?.[0]
            : data?.message;
          showToast('error', firstError || 'Could not apply multi-page site template.');
          return;
        }

        const nextPages = (data.pages as BuilderPagePayload[]) ?? [];
        const home = data.activePage as BuilderPagePayload;
        const nextTree = home.draftTree ?? home.publishedTree ?? tpl.buildTree();

        skipNextAutoSaveRef.current = true;
        setPages(nextPages);
        setCurrentPage(home);
        setTree(nextTree);
        if (data.draftTheme) setTheme(data.draftTheme as BuilderThemeConfig);
        if (data.revisions) setRevisions(data.revisions as BuilderRevisionItem[]);
        setSelectedNodeId(nextTree.nodes[0]?.id ?? null);
        setSelectedPartKey(null);
        setSelectedStickerId(null);
        setInspectorOverlayOpen(false);
        setHasUnpublishedChanges(true);
        setSaveState('saved');
        historyRef.current = { past: [], future: [], present: null, lastEditAt: 0 };
        setHistoryAvailability({ canUndo: false, canRedo: false });

        if (typeof window !== 'undefined') {
          const url = new URL(window.location.href);
          url.searchParams.delete('page');
          window.history.replaceState({}, '', url.toString());
        }

        // Reload preview frame so header navigation picks up all newly created pages
        if (previewFrameRef.current) {
          previewFrameRef.current.src = `/${encodeURIComponent(activeStore.slug)}?shop_editor_preview=1&t=${Date.now()}`;
        }

        showToast(
          'success',
          `Applied "${tpl.name}" (${nextPages.length} pages). A backup was saved in History before swapping.`,
        );
      } catch {
        showToast('error', 'Network error while applying site template.');
      } finally {
        setApplyingTemplateKey(null);
      }
    },
    [activeStore.slug, showToast],
  );

  const handleStartBlankCanvas = useCallback(async () => {
    if (tree.nodes.length > 0) {
      const ok = window.confirm(
        `Clear "${currentPage.title}" draft to a blank canvas?\n\nYour live shop will NOT be overwritten when you save - it stays intact until you click Publish, and a backup will be saved in History.`,
      );
      if (!ok) return;
    }

    setStartingBlank(true);
    try {
      const response = await fetch(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/builder/blank-canvas`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': readCsrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          page_slug: currentPage.slug,
        }),
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok || !data?.ok) {
        showToast('error', data?.message || 'Could not start blank canvas draft.');
        return;
      }

      const blankTree: BuilderPageTree = { version: 2, nodes: [], stickers: [] };
      const updatedPage = data.page as BuilderPagePayload | undefined;

      skipNextAutoSaveRef.current = true;
      setTree(blankTree);
      if (updatedPage) {
        setCurrentPage(updatedPage);
        setPages((prev) => prev.map((p) => (p.id === updatedPage.id ? updatedPage : p)));
      }
      if (data.revisions) setRevisions(data.revisions as BuilderRevisionItem[]);
      setSelectedNodeId(null);
      setSelectedPartKey(null);
      setSelectedStickerId(null);
      setInspectorOverlayOpen(false);
      setActiveRailPanel(null);
      setHasUnpublishedChanges(true);
      setSaveState('saved');
      historyRef.current = { past: [], future: [], present: null, lastEditAt: 0 };
      setHistoryAvailability({ canUndo: false, canRedo: false });

      showToast(
        'success',
        'Blank canvas draft ready. Your live shop stays untouched when you save until you click Publish.',
      );
    } catch {
      showToast('error', 'Network error while preparing blank canvas.');
    } finally {
      setStartingBlank(false);
    }
  }, [activeStore.slug, currentPage.slug, currentPage.title, showToast, tree.nodes.length]);

  // Tree actions
  const handleSelectNode = useCallback((nodeId: string, partKey: string | null = null, openInspector = true) => {
    setSelectedNodeId(nodeId);
    setSelectedPartKey(partKey);
    setSelectedStickerId(null);
    setInspectorTab(partKey ? 'style' : 'block');
    if (openInspector) {
      setInspectorOverlayOpen(true);
    }
  }, []);

  const toggleRailPanel = useCallback((panel: 'templates' | 'theme' | 'layers') => {
    setStickerPopoverOpen(false);
    if (inspectorOverlayOpen) {
      setInspectorOverlayOpen(false);
      setActiveRailPanel(panel);
      return;
    }
    setActiveRailPanel((curr) => (curr === panel ? null : panel));
  }, [inspectorOverlayOpen]);

  const applyPageThemeVariant = useCallback(
    (variant: PageThemeVariant) => {
      const nextTree = variant.buildPageTree();
      setTheme((prev) => applyTemplateThemeTokens(variant.theme, prev));
      setTree(nextTree);
      setSelectedNodeId(nextTree.nodes[0]?.id ?? null);
      setSelectedPartKey(null);
      setSelectedStickerId(null);
      showToast(
        'success',
        `Applied "${variant.theme.name}" ${variant.category} theme to ${currentPage.title}. Undo anytime with Ctrl+Z.`,
      );
    },
    [currentPage.title, showToast],
  );

  const handleDuplicateNode = useCallback((nodeId: string) => {
    setTree((prev) => {
      const { nodes: nextNodes, newId } = duplicateNodeById(prev.nodes, nodeId);
      if (newId) setSelectedNodeId(newId);
      return { ...prev, nodes: nextNodes };
    });
  }, []);

  const handleRemoveNode = useCallback((nodeId: string) => {
    setTree((prev) => {
      if (!canRemoveNode(prev.nodes, nodeId, currentPage.isHome)) return prev;
      const parent = findParentNode(prev.nodes, nodeId);
      const nextNodes = removeNodeById(prev.nodes, nodeId, currentPage.isHome);
      if (selectedNodeId === nodeId) {
        setSelectedNodeId(parent?.id ?? nextNodes[0]?.id ?? null);
        setSelectedPartKey(null);
      }
      return { ...prev, nodes: nextNodes };
    });
  }, [currentPage.isHome, selectedNodeId]);

  const handleToggleVisibility = useCallback((nodeId: string, bp: BuilderBreakpoint | 'all') => {
    setTree((prev) => ({
      ...prev,
      nodes: updateNodeById(prev.nodes, nodeId, (node) => {
        if (bp === 'all') {
          const anyOn = node.visibility.desktop || node.visibility.tablet || node.visibility.mobile;
          return { ...node, visibility: { desktop: !anyOn, tablet: !anyOn, mobile: !anyOn } };
        }
        return {
          ...node,
          visibility: { ...node.visibility, [bp]: !node.visibility[bp] },
        };
      }),
    }));
  }, []);

  // Keyboard shortcuts
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null;
      const inField = Boolean(
        target && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName)),
      );

      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();
        void saveDraftNow();
        return;
      }

      if (inField) return;

      if (event.ctrlKey || event.metaKey) {
        const key = event.key.toLowerCase();
        if (key === 'z') {
          event.preventDefault();
          if (event.shiftKey) redo();
          else undo();
          return;
        }
        if (key === 'y') {
          event.preventDefault();
          redo();
          return;
        }
        if (key === 'd' && selectedNodeId) {
          event.preventDefault();
          handleDuplicateNode(selectedNodeId);
          return;
        }
      }

      if (event.key === '?' && !event.ctrlKey && !event.metaKey) {
        event.preventDefault();
        setShortcutsOpen((v) => !v);
        return;
      }

      if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key) && !paletteOpen && !pageManagerOpen && !mediaModalState.open && !revisionsOpen) {
        const delta = event.shiftKey ? 0.25 : 1;
        const dx = event.key === 'ArrowLeft' ? -delta : event.key === 'ArrowRight' ? delta : 0;
        const dy = event.key === 'ArrowUp' ? -delta : event.key === 'ArrowDown' ? delta : 0;

        if (selectedStickerId) {
          event.preventDefault();
          setTree((prev) => ({
            ...prev,
            stickers: prev.stickers.map((s) =>
              s.id === selectedStickerId
                ? {
                    ...s,
                    x: Math.round(Math.max(0, Math.min(100, s.x + dx)) * 100) / 100,
                    y: Math.round(Math.max(0, Math.min(100, s.y + dy)) * 100) / 100,
                  }
                : s,
            ),
          }));
          return;
        }

        if (selectedNodeId) {
          const targetNode = findNodeById(latestStateRef.current.tree.nodes, selectedNodeId);
          const layerKey = device === 'desktop' ? 'base' : device;
          const layer = selectedPartKey
            ? (targetNode?.partStyles?.[selectedPartKey]?.[layerKey] ?? targetNode?.partStyles?.[selectedPartKey]?.base)
            : (targetNode?.style?.[layerKey] ?? targetNode?.style?.base);

          if (targetNode && layer?.position === 'free') {
            event.preventDefault();
            const nextX = Math.round(Math.max(0, Math.min(100, (layer.x ?? 50) + dx)) * 100) / 100;
            const nextY = Math.round(Math.max(0, Math.min(100, (layer.y ?? 50) + dy)) * 100) / 100;
            setTree((prev) => ({
              ...prev,
              nodes: updateNodeById(prev.nodes, selectedNodeId, (node) => {
                if (selectedPartKey) {
                  const prevPart = node.partStyles?.[selectedPartKey] ?? { base: {} };
                  return {
                    ...node,
                    partStyles: {
                      ...(node.partStyles ?? {}),
                      [selectedPartKey]: {
                        ...prevPart,
                        [layerKey]: { ...(prevPart[layerKey] ?? {}), position: 'free', x: nextX, y: nextY },
                      },
                    },
                  };
                }
                return {
                  ...node,
                  style: {
                    ...node.style,
                    [layerKey]: { ...(node.style?.[layerKey] ?? {}), position: 'free', x: nextX, y: nextY },
                  },
                };
              }),
            }));
            return;
          }
        }
      }

      if ((event.key === 'Delete' || event.key === 'Backspace') && !paletteOpen && !mediaModalState.open && !revisionsOpen && !pageManagerOpen) {
        if (selectedStickerId) {
          event.preventDefault();
          setTree((prev) => ({ ...prev, stickers: prev.stickers.filter((s) => s.id !== selectedStickerId) }));
          setSelectedStickerId(null);
          setInspectorOverlayOpen(false);
        } else if (selectedNodeId && inspectorOverlayOpen) {
          event.preventDefault();
          handleRemoveNode(selectedNodeId);
        }
      }

      if (event.key === 'Escape') {
        if (shortcutsOpen) setShortcutsOpen(false);
        else if (paletteOpen) setPaletteOpen(false);
        else if (pageManagerOpen) setPageManagerOpen(false);
        else if (mediaModalState.open) setMediaModalState({ open: false });
        else if (revisionsOpen) setRevisionsOpen(false);
        else if (stickerPopoverOpen) setStickerPopoverOpen(false);
        else if (inspectorOverlayOpen) setInspectorOverlayOpen(false);
        else if (selectedPartKey) setSelectedPartKey(null);
        else if (selectedNodeId) {
          const parent = findParentNode(tree.nodes, selectedNodeId);
          setSelectedNodeId(parent?.id ?? null);
        }
      }
    };

    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [
    undo,
    redo,
    saveDraftNow,
    selectedNodeId,
    selectedPartKey,
    selectedStickerId,
    device,
    shortcutsOpen,
    paletteOpen,
    inspectorOverlayOpen,
    pageManagerOpen,
    mediaModalState.open,
    revisionsOpen,
    stickerPopoverOpen,
    handleDuplicateNode,
    handleRemoveNode,
    tree.nodes,
  ]);

  // Live iframe postMessage sync
  const syncLivePreview = useCallback(() => {
    const frame = previewFrameRef.current?.contentWindow;
    if (!frame) return;
    frame.postMessage(
      {
        type: 'campus-store-builder:v2-update',
        tree,
        theme,
        breakpoint: device,
        selection: {
          nodeId: selectedStickerId ? null : selectedNodeId,
          partKey: selectedPartKey,
          stickerId: selectedStickerId,
        },
      },
      window.location.origin,
    );
  }, [tree, theme, device, selectedNodeId, selectedPartKey, selectedStickerId]);

  useEffect(() => {
    if (skipNextIframeSyncRef.current) {
      skipNextIframeSyncRef.current = false;
      return;
    }
    syncLivePreview();
  }, [syncLivePreview]);

  useEffect(() => {
    const onMessage = (event: MessageEvent) => {
      if (event.origin !== window.location.origin || event.source !== previewFrameRef.current?.contentWindow) {
        return;
      }
      const msg = event.data as {
        type?: string;
        nodeId?: string | null;
        partKey?: string | null;
        stickerId?: string | null;
        tree?: BuilderPageTree;
        action?: string;
        message?: string;
        draggedId?: string;
        targetId?: string;
        placement?: 'before' | 'after' | 'inside';
      };

      if (msg.type === 'campus-store-builder:v2-toast' && msg.message) {
        showToast('success', msg.message);
        return;
      }

      if (msg.type === 'campus-store-builder:open-add') {
        setInsertTargetParentId(null);
        setPaletteOpen(true);
        return;
      }

      if (msg.type === 'campus-store-builder:v2-select') {
        skipNextIframeSyncRef.current = true;
        if (msg.stickerId) {
          setSelectedStickerId(msg.stickerId);
          setSelectedNodeId(null);
          setSelectedPartKey(null);
          setInspectorTab('block');
          setInspectorOverlayOpen(true);
        } else if (msg.nodeId) {
          handleSelectNode(msg.nodeId, msg.partKey ?? null, true);
        } else {
          setSelectedNodeId(null);
          setSelectedPartKey(null);
          setSelectedStickerId(null);
          setInspectorOverlayOpen(false);
        }
        return;
      }

      if (msg.type === 'campus-store-builder:v2-tree-change' && msg.tree && Array.isArray(msg.tree.nodes)) {
        skipNextIframeSyncRef.current = true;
        setTree(msg.tree);
        return;
      }

      if (msg.type === 'campus-store-builder:v2-dnd' && msg.draggedId && msg.targetId && msg.placement) {
        setTree((prev) => ({
          ...prev,
          nodes: moveNodeInTree(prev.nodes, msg.draggedId!, msg.targetId!, msg.placement!),
        }));
        setSelectedNodeId(msg.draggedId);
        return;
      }

      if (msg.type === 'campus-store-builder:v2-action' && msg.nodeId) {
        const id = msg.nodeId;
        if (msg.action === 'move-up') {
          setTree((prev) => ({ ...prev, nodes: moveSiblingOffset(prev.nodes, id, -1) }));
        } else if (msg.action === 'move-down') {
          setTree((prev) => ({ ...prev, nodes: moveSiblingOffset(prev.nodes, id, 1) }));
        } else if (msg.action === 'duplicate') {
          handleDuplicateNode(id);
        } else if (msg.action === 'delete') {
          handleRemoveNode(id);
        } else if (msg.action === 'hide-device') {
          handleToggleVisibility(id, device);
        } else if (msg.action === 'add-inside') {
          setInsertTargetParentId(id);
          setPaletteOpen(true);
        } else if (msg.action === 'edit-style') {
          setSelectedNodeId(id);
          setSelectedPartKey(msg.partKey ?? null);
          setInspectorTab('style');
          setInspectorOverlayOpen(true);
        }
      }
    };

    window.addEventListener('message', onMessage);
    return () => window.removeEventListener('message', onMessage);
  }, [device, handleDuplicateNode, handleRemoveNode, handleSelectNode, handleToggleVisibility, showToast]);

  const selectedNode = findNodeById(tree.nodes, selectedNodeId);
  const selectedSticker = tree.stickers.find((s) => s.id === selectedStickerId) ?? null;
  const targetParentNode = findNodeById(tree.nodes, insertTargetParentId);

  const addSticker = (emoji: string | null, asset?: BuilderMediaAsset) => {
    const attachedSectionId = selectedNode && !findParentNode(tree.nodes, selectedNode.id)
      ? selectedNode.id
      : null;
    const newSticker: BuilderSticker = {
      id: generateBlockId('stk'),
      emoji,
      imagePath: asset?.path ?? null,
      imageUrl: asset?.url ?? null,
      sectionId: attachedSectionId,
      hideOnMobile: false,
      x: 76,
      y: 26,
      size: asset ? 96 : 68,
      rotation: -8,
    };
    setTree((prev) => ({ ...prev, stickers: [...prev.stickers, newSticker] }));
    setSelectedStickerId(newSticker.id);
    setSelectedNodeId(null);
    setInspectorTab('block');
    setInspectorOverlayOpen(true);
    setStickerPopoverOpen(false);
  };

  const shellVars = {
    '--shopfront-accent': theme.accentColor,
    '--shopfront-background': theme.backgroundColor,
    '--shopfront-surface': theme.surfaceColor,
    '--shopfront-text': theme.textColor,
    '--shopfront-muted': theme.mutedTextColor,
    '--shopfront-border': theme.borderColor,
  } as CSSProperties;

  const railTitleMap: Record<'templates' | 'theme' | 'layers', { kicker: string; title: string }> = {
    templates: { kicker: 'MULTI-PAGE SITES', title: 'Site Templates' },
    theme: { kicker: 'PAGE THEMES & PALETTES', title: 'Themes & Palettes' },
    layers: { kicker: 'PAGE STRUCTURE', title: `${currentPage?.title ?? 'Home'} Layers` },
  };

  const isDrawerExpanded = activeRailPanel !== null;
  const hasLeftOverlaySurface = isDrawerExpanded || inspectorOverlayOpen;

  return (
    <div className="shop-editor-shell builder-v2-shell" style={shellVars}>
      <a className="skip-link" href="#main-content">Skip to storefront preview</a>
      <Head title={`Website builder · ${activeStore.name}`} />

      <div className="shop-editor-form">
        <BuilderToolbar
          activeStore={activeStore}
          logoUrl={theme.logoUrl ?? null}
          pages={pages}
          activePage={currentPage}
          onSelectPage={(slug) => {
            const found = pages.find((p) => p.slug === slug);
            if (found) void switchToPage(found);
          }}
          onOpenPageManager={() => setPageManagerOpen(true)}
          device={device}
          onDeviceChange={setDevice}
          zoom={zoom}
          onZoomChange={setZoom}
          canUndo={historyAvailability.canUndo}
          canRedo={historyAvailability.canRedo}
          onUndo={undo}
          onRedo={redo}
          onOpenPalette={() => {
            setInsertTargetParentId(selectedNodeId);
            setPaletteOpen(true);
          }}
          onOpenRevisions={() => setRevisionsOpen(true)}
          saveState={saveState}
          hasUnpublishedChanges={hasUnpublishedChanges}
          publishing={publishing}
          onSaveDraftNow={() => void saveDraftNow()}
          onPublish={() => void publishNow()}
        />

        {stickerPopoverOpen && (
          <div className="builder-sticker-floating-popover builder-sticker-floating-popover--rail" role="dialog" aria-label="Add sticker">
            <div className="builder-sticker-popover-head">
              <b>Add floating sticker</b>
              <button type="button" onClick={() => setStickerPopoverOpen(false)}>×</button>
            </div>
            <div className="builder-sticker-emoji-grid">
              {STICKER_EMOJIS.map((em) => (
                <button key={em} type="button" onClick={() => addSticker(em)}>{em}</button>
              ))}
            </div>
            <button
              type="button"
              className="shop-editor-advanced-toggle"
              onClick={() => {
                setStickerPopoverOpen(false);
                setMediaModalState({
                  open: true,
                  title: 'Pick or upload a custom sticker image',
                  folder: 'stickers',
                  onSelect: (asset) => addSticker(null, asset),
                });
              }}
            >
              ＋ Pick custom sticker from Media Library
            </button>
          </div>
        )}

        {toast && (
          <div
            className={toast.kind === 'error' ? 'shop-editor-form-errors' : 'shop-editor-form-success'}
            role={toast.kind === 'error' ? 'alert' : 'status'}
          >
            {toast.message}
          </div>
        )}

        <div className={`builder-studio-workspace${isDrawerExpanded ? ' has-rail-drawer' : ''}${inspectorOverlayOpen ? ' has-inspector-overlay' : ''}`}>
          {/* Mobile/Tablet backdrop when drawer or inspector overlays canvas */}
          {hasLeftOverlaySurface && (
            <button
              type="button"
              className="builder-studio-mobile-scrim"
              aria-label="Close panel"
              onClick={() => {
                if (inspectorOverlayOpen) setInspectorOverlayOpen(false);
                else setActiveRailPanel(null);
              }}
            />
          )}

          {/* 1. Left Studio Navigation Rail (Templates -> Theme + utilities) */}
          <nav className="builder-studio-rail" aria-label="Builder tools">
            <div className="builder-studio-rail-primary">
              <button
                type="button"
                className={`builder-rail-btn${activeRailPanel === 'templates' && !inspectorOverlayOpen ? ' is-active' : ''}`}
                aria-pressed={activeRailPanel === 'templates' && !inspectorOverlayOpen}
                onClick={() => toggleRailPanel('templates')}
                title="Multi-Page Site Templates"
              >
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <rect x="3" y="3" width="7" height="7" rx="1.5" />
                  <rect x="14" y="3" width="7" height="7" rx="1.5" />
                  <rect x="3" y="14" width="7" height="7" rx="1.5" />
                  <rect x="14" y="14" width="7" height="7" rx="1.5" />
                </svg>
                <span>Templates</span>
              </button>

              <button
                type="button"
                className={`builder-rail-btn${activeRailPanel === 'theme' && !inspectorOverlayOpen ? ' is-active' : ''}`}
                aria-pressed={activeRailPanel === 'theme' && !inspectorOverlayOpen}
                onClick={() => toggleRailPanel('theme')}
                title="Page Themes, Color Palettes, Google Fonts, Header & Footer"
              >
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <circle cx="13.5" cy="6.5" r=".5" fill="currentColor" />
                  <circle cx="17.5" cy="10.5" r=".5" fill="currentColor" />
                  <circle cx="8.5" cy="7.5" r=".5" fill="currentColor" />
                  <circle cx="6.5" cy="12.5" r=".5" fill="currentColor" />
                  <path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.93 0 1.5-.67 1.5-1.5 0-.39-.15-.74-.39-1.01-.23-.26-.38-.61-.38-.99 0-.83.67-1.5 1.5-1.5H16c3.31 0 6-2.69 6-6 0-4.96-4.49-9-10-9z" />
                </svg>
                <span>Theme</span>
              </button>
            </div>

            <div className="builder-rail-divider" role="separator" />

            <div className="builder-studio-rail-secondary">
              <button
                type="button"
                className={`builder-rail-btn${activeRailPanel === 'layers' && !inspectorOverlayOpen ? ' is-active' : ''}`}
                aria-pressed={activeRailPanel === 'layers' && !inspectorOverlayOpen}
                onClick={() => toggleRailPanel('layers')}
                title="Page Layer Tree"
              >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <polygon points="12 2 2 7 12 12 22 7 12 2" />
                  <polyline points="2 17 12 22 22 17" />
                  <polyline points="2 12 12 17 22 12" />
                </svg>
                <span>Layers</span>
                <em className="builder-rail-count">{tree.nodes.length}</em>
              </button>

              <button
                type="button"
                className={`builder-rail-btn${stickerPopoverOpen ? ' is-active' : ''}`}
                onClick={() => setStickerPopoverOpen((v) => !v)}
                title="Add floating sticker"
              >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z" />
                </svg>
                <span>Stickers</span>
              </button>

              <button
                type="button"
                className="builder-rail-btn"
                onClick={() => {
                  setStickerPopoverOpen(false);
                  setMediaModalState({ open: true, title: 'Shop Media Library', folder: 'all' });
                }}
                title="Shop Media Library"
              >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <rect x="3" y="3" width="18" height="18" rx="2" />
                  <circle cx="8.5" cy="8.5" r="1.5" />
                  <polyline points="21 15 16 10 5 21" />
                </svg>
                <span>Media</span>
              </button>
            </div>
          </nav>

          {/* 2. Collapsible Left Studio Panel (Templates / Add / Theme / Layers) */}
          <aside
            className={`builder-studio-drawer${isDrawerExpanded ? ' is-open' : ''}`}
            aria-label={activeRailPanel ? railTitleMap[activeRailPanel].title : 'Studio panel'}
            aria-hidden={!isDrawerExpanded}
          >
            {activeRailPanel && (
              <div className="builder-studio-drawer-inner" key={activeRailPanel}>
                <div className="builder-studio-panel-head">
                  <div>
                    <small>{railTitleMap[activeRailPanel].kicker}</small>
                    <h2>{railTitleMap[activeRailPanel].title}</h2>
                  </div>
                  <button
                    type="button"
                    className="builder-panel-close-btn"
                    aria-label="Collapse panel"
                    title="Collapse panel for full canvas"
                    onClick={() => setActiveRailPanel(null)}
                  >
                    ×
                  </button>
                </div>

                {activeRailPanel === 'templates' && (
                  <StarterTemplatesModal
                    embedded
                    applyingKey={applyingTemplateKey}
                    startingBlank={startingBlank}
                    onStartBlank={() => void handleStartBlankCanvas()}
                    onApplySite={(tpl) => void applyMultiPageSiteTemplate(tpl)}
                  />
                )}

                {activeRailPanel === 'theme' && (
                  <div className="builder-studio-embedded-view builder-studio-theme-wrap">
                    <PropertyInspector
                      mode="theme"
                      tab={themePanelTab}
                      onTabChange={setThemePanelTab}
                      activeBreakpoint={device}
                      selectedNode={selectedNode}
                      selectedPartKey={selectedPartKey}
                      onSelectPartKey={setSelectedPartKey}
                      selectedSticker={selectedSticker}
                      allRootSections={tree.nodes}
                      nodes={tree.nodes}
                      isHomePage={currentPage.isHome}
                      activePageSlug={currentPage.slug}
                      subcategories={subcategories}
                      storePages={pages}
                      theme={theme}
                      bannerStyles={bannerStyles}
                      layoutStyles={layoutStyles}
                      colorPresets={colorPresets}
                      googleFonts={googleFonts}
                      fontPairings={fontPairings}
                      socialProfiles={socialProfiles}
                      copiedStyle={copiedStyle}
                      onCopyStyle={(s) => {
                        setCopiedStyle(s);
                        showToast('success', 'Block style copied.');
                      }}
                      onUpdateNode={(nodeId, updater) =>
                        setTree((prev) => ({ ...prev, nodes: updateNodeById(prev.nodes, nodeId, updater) }))
                      }
                      onDuplicateNode={handleDuplicateNode}
                      onRemoveNode={handleRemoveNode}
                      onOpenAddInside={(parentId) => {
                        setInsertTargetParentId(parentId);
                        setPaletteOpen(true);
                      }}
                      onUpdateSticker={(stickerId, patch) =>
                        setTree((prev) => ({
                          ...prev,
                          stickers: prev.stickers.map((s) => (s.id === stickerId ? { ...s, ...patch } : s)),
                        }))
                      }
                      onRemoveSticker={(stickerId) => {
                        setTree((prev) => ({ ...prev, stickers: prev.stickers.filter((s) => s.id !== stickerId) }));
                        setSelectedStickerId(null);
                      }}
                      onUpdateTheme={(patch) => setTheme((prev) => ({ ...prev, ...patch }))}
                      onApplyPageTheme={applyPageThemeVariant}
                      onPickMedia={(title, folder, onSelect) =>
                        setMediaModalState({ open: true, title, folder, onSelect })
                      }
                      onUploadBrandFile={(key, file) => void uploadBrandFile(key, file)}
                    />
                  </div>
                )}

                {activeRailPanel === 'layers' && (
                  <div className="builder-studio-embedded-view builder-studio-layers-wrap">
                    <LayerTree
                      nodes={tree.nodes}
                      isHomePage={currentPage.isHome}
                      selectedNodeId={selectedNodeId}
                      activeBreakpoint={device}
                      onSelectNode={(id) => handleSelectNode(id, null, true)}
                      onMoveOffset={(id, offset) =>
                        setTree((prev) => ({ ...prev, nodes: moveSiblingOffset(prev.nodes, id, offset) }))
                      }
                      onDropMove={(draggedId, targetId, placement) =>
                        setTree((prev) => ({
                          ...prev,
                          nodes: moveNodeInTree(prev.nodes, draggedId, targetId, placement),
                        }))
                      }
                      onToggleVisibility={handleToggleVisibility}
                      onToggleLock={(id) =>
                        setTree((prev) => ({
                          ...prev,
                          nodes: updateNodeById(prev.nodes, id, (n) => ({ ...n, locked: !n.locked })),
                        }))
                      }
                      onRename={(id, label) =>
                        setTree((prev) => ({
                          ...prev,
                          nodes: updateNodeById(prev.nodes, id, (n) => ({ ...n, label: label.trim() || undefined })),
                        }))
                      }
                      onDuplicate={handleDuplicateNode}
                      onRemove={handleRemoveNode}
                      onQuickAddInside={(parentId) => {
                        setSelectedNodeId(parentId);
                        setInsertTargetParentId(parentId);
                        setPaletteOpen(true);
                      }}
                    />
                    <div className="shop-editor-add-section">
                      <button
                        type="button"
                        onClick={() => {
                          setInsertTargetParentId(null);
                          setPaletteOpen(true);
                        }}
                      >
                        <span aria-hidden="true">＋</span> Add section or block
                      </button>
                    </div>
                  </div>
                )}
              </div>
            )}
          </aside>

          {/* 3. Smooth Animated Element Inspector Overlay (with prominent × close button) */}
          <aside
            className={`builder-inspector-overlay${inspectorOverlayOpen ? ' is-open' : ''}`}
            aria-label="Selected element inspector"
            aria-hidden={!inspectorOverlayOpen}
          >
            <div className="builder-studio-panel-head builder-inspector-overlay-head">
              <div>
                <small>{selectedSticker ? 'STICKER INSPECTOR' : selectedPartKey ? `ELEMENT · ${selectedPartKey}` : 'ELEMENT INSPECTOR'}</small>
                <h2>
                  {selectedSticker
                    ? 'Floating Sticker'
                    : selectedNode
                      ? displayNameForNode(selectedNode)
                      : 'Select an element'}
                </h2>
              </div>
              <button
                type="button"
                className="builder-panel-close-btn builder-inspector-close-x"
                aria-label="Close element inspector"
                title="Close inspector (Esc)"
                onClick={() => setInspectorOverlayOpen(false)}
              >
                ×
              </button>
            </div>

            <div className="builder-studio-embedded-view builder-studio-theme-wrap">
              <PropertyInspector
                mode="element"
                tab={inspectorTab}
                onTabChange={setInspectorTab}
                activeBreakpoint={device}
                selectedNode={selectedNode}
                selectedPartKey={selectedPartKey}
                onSelectPartKey={setSelectedPartKey}
                selectedSticker={selectedSticker}
                allRootSections={tree.nodes}
                nodes={tree.nodes}
                isHomePage={currentPage.isHome}
                subcategories={subcategories}
                storePages={pages}
                theme={theme}
                bannerStyles={bannerStyles}
                layoutStyles={layoutStyles}
                colorPresets={colorPresets}
                googleFonts={googleFonts}
                fontPairings={fontPairings}
                socialProfiles={socialProfiles}
                copiedStyle={copiedStyle}
                onCopyStyle={(s) => {
                  setCopiedStyle(s);
                  showToast('success', 'Block style copied.');
                }}
                onUpdateNode={(nodeId, updater) =>
                  setTree((prev) => ({ ...prev, nodes: updateNodeById(prev.nodes, nodeId, updater) }))
                }
                onDuplicateNode={handleDuplicateNode}
                onRemoveNode={(id) => {
                  handleRemoveNode(id);
                  setInspectorOverlayOpen(false);
                }}
                onOpenAddInside={(parentId) => {
                  setInsertTargetParentId(parentId);
                  setPaletteOpen(true);
                }}
                onUpdateSticker={(stickerId, patch) =>
                  setTree((prev) => ({
                    ...prev,
                    stickers: prev.stickers.map((s) => (s.id === stickerId ? { ...s, ...patch } : s)),
                  }))
                }
                onRemoveSticker={(stickerId) => {
                  setTree((prev) => ({ ...prev, stickers: prev.stickers.filter((s) => s.id !== stickerId) }));
                  setSelectedStickerId(null);
                  setInspectorOverlayOpen(false);
                }}
                onUpdateTheme={(patch) => setTheme((prev) => ({ ...prev, ...patch }))}
                onPickMedia={(title, folder, onSelect) =>
                  setMediaModalState({ open: true, title, folder, onSelect })
                }
                onUploadBrandFile={(key, file) => void uploadBrandFile(key, file)}
              />
            </div>
          </aside>

          {/* 4. Viewport-Locked Center Live Canvas */}
          <main id="main-content" tabIndex={-1} className="shop-editor-canvas-panel builder-studio-canvas-panel">
            <div className="shop-editor-canvas-heading builder-studio-canvas-heading">
              <div>
                <span>LIVE CANVAS</span>
                <b>
                  {device === 'desktop'
                    ? 'Desktop (100%)'
                    : device === 'tablet'
                      ? 'Tablet (768px)'
                      : 'Mobile (390px)'}
                </b>
              </div>
              <div className="builder-canvas-meta-right">
                <small>Click any element to inspect · Double-click text to edit inline</small>
                <button
                  type="button"
                  className="builder-shortcuts-trigger"
                  onClick={() => setShortcutsOpen((v) => !v)}
                  title={isCompactViewport ? 'Editor tips & touch gestures' : 'Keyboard shortcuts (?)'}
                  aria-label={isCompactViewport ? 'Show editor tips and gestures' : 'Show keyboard shortcuts'}
                >
                  ?
                </button>
              </div>
            </div>

            <div className="shop-editor-canvas-viewport builder-v2-canvas-viewport">
              <div
                className={`builder-v2-frame-stage builder-v2-frame-stage--${device}`}
                style={zoom !== 100 ? { transform: `scale(${zoom / 100})`, transformOrigin: 'top center' } : undefined}
              >
                <iframe
                  ref={previewFrameRef}
                  title={`${activeStore.name} live builder canvas`}
                  className={`shop-editor-preview-frame shop-editor-preview-frame--${device}`}
                  src={
                    currentPage.isHome
                      ? `/${encodeURIComponent(activeStore.slug)}?shop_editor_preview=1`
                      : `/${encodeURIComponent(activeStore.slug)}/p/${encodeURIComponent(currentPage.slug)}?shop_editor_preview=1`
                  }
                  onLoad={syncLivePreview}
                />
              </div>
            </div>

            {!inspectorOverlayOpen && (selectedNode || selectedSticker) && (
              <button
                type="button"
                className="builder-reopen-inspector-pill"
                onClick={() => setInspectorOverlayOpen(true)}
              >
                <span aria-hidden="true">✎</span>
                <span>
                  Inspect <b>{selectedSticker ? 'Sticker' : selectedNode ? displayNameForNode(selectedNode) : 'Element'}</b>
                </span>
              </button>
            )}
          </main>
        </div>
      </div>

      {paletteOpen && (
        <BlockPalette
          existingRootTypes={tree.nodes.map((n) => n.type)}
          targetContainerLabel={targetParentNode ? displayNameForNode(targetParentNode) : null}
          onInsertBlock={(newBlock) => {
            setTree((prev) => ({
              ...prev,
              nodes: insertBlockSmart(prev.nodes, newBlock, insertTargetParentId ?? selectedNodeId),
            }));
            setSelectedNodeId(newBlock.id);
            setSelectedPartKey(null);
            setSelectedStickerId(null);
            setInspectorTab('block');
            setInspectorOverlayOpen(true);
            showToast('success', `Added "${displayNameForNode(newBlock)}" to ${currentPage.title}.`);
          }}
          onClose={() => setPaletteOpen(false)}
        />
      )}

      {mediaModalState.open && (
        <MediaLibraryModal
          storeSlug={activeStore.slug}
          csrfToken={readCsrfToken()}
          assets={mediaAssets}
          quota={mediaQuota}
          folders={mediaFolders}
          defaultFolder={mediaModalState.folder || 'all'}
          selectionTitle={mediaModalState.title}
          onSelect={mediaModalState.onSelect}
          onAssetsChange={(nextAssets, nextQuota) => {
            setMediaAssets(nextAssets);
            if (nextQuota) setMediaQuota(nextQuota);
          }}
          onClose={() => setMediaModalState({ open: false })}
        />
      )}

      {revisionsOpen && (
        <RevisionHistoryModal
          revisions={revisions}
          hasUnpublishedChanges={hasUnpublishedChanges}
          busy={revisionBusy}
          onCreateCheckpoint={createCheckpoint}
          onRestoreRevision={restoreRevision}
          onDiscardDraft={discardDraft}
          onClose={() => setRevisionsOpen(false)}
        />
      )}

      {shortcutsOpen && (
        <div className="builder-palette-modal-backdrop" onClick={() => setShortcutsOpen(false)}>
          <div
            className="builder-shortcuts-modal"
            role="dialog"
            aria-modal="true"
            aria-label={isCompactViewport ? 'Editor tips and touch gestures' : 'Keyboard shortcuts'}
            onClick={(e) => e.stopPropagation()}
          >
            <div className="builder-palette-head">
              <div>
                <small>{isCompactViewport ? 'TOUCH & TABLET GUIDE' : 'SPEED WORKFLOW'}</small>
                <h3>{isCompactViewport ? 'Editor Tips & Gestures' : 'Website Builder Shortcuts'}</h3>
              </div>
              <button type="button" className="builder-modal-close" aria-label="Close help" onClick={() => setShortcutsOpen(false)}>
                ×
              </button>
            </div>
            {isCompactViewport ? (
              <div className="builder-shortcuts-list builder-hints-list">
                <div><span>Tap any block or text on canvas</span><kbd>Inspect &amp; Style</kbd></div>
                <div><span>Double-tap any heading or copy</span><kbd>Edit Inline</kbd></div>
                <div><span>Tap × on the Inspector overlay</span><kbd>Back to Canvas</kbd></div>
                <div><span>Tap ＋ Add in the top bar</span><kbd>Insert Blocks</kbd></div>
                <div><span>Use Templates &amp; Theme in tool bar</span><kbd>Switch Designs</kbd></div>
                <div><span>Tap ✥ on quick bar, then drag or ↑ / ↓</span><kbd>Free Placement</kbd></div>
                <div><span>Tap Pages in the top bar</span><kbd>Multi-Page &amp; SEO</kbd></div>
                <div><span>Tap Publish when ready</span><kbd>Push Changes Live</kbd></div>
              </div>
            ) : (
              <div className="builder-shortcuts-list">
                <div><span>Save draft now</span><kbd>Ctrl + S</kbd></div>
                <div><span>Undo / Redo</span><kbd>Ctrl + Z / Shift + Z</kbd></div>
                <div><span>Duplicate selected block</span><kbd>Ctrl + D</kbd></div>
                <div><span>Remove selected element</span><kbd>Delete</kbd></div>
                <div><span>Nudge free-placed block or sticker</span><kbd>Arrow Keys (Shift: fine)</kbd></div>
                <div><span>Edit text directly on canvas</span><kbd>Double-Click Text</kbd></div>
                <div><span>Close inspector or modal</span><kbd>Esc</kbd></div>
              </div>
            )}
          </div>
        </div>
      )}

      {pageManagerOpen && (
        <PageManagerModal
          storeSlug={activeStore.slug}
          storeName={activeStore.name}
          csrfToken={readCsrfToken()}
          pages={pages}
          activePageSlug={currentPage.slug}
          onSwitchPage={(target) => void switchToPage(target)}
          onPagesChange={(nextPages, updatedPage) => {
            setPages(nextPages);
            if (updatedPage && updatedPage.id === currentPage.id) {
              setCurrentPage((prev) => ({ ...prev, ...updatedPage, draftTree: prev.draftTree }));
            }
          }}
          onToast={showToast}
          onClose={() => setPageManagerOpen(false)}
        />
      )}
    </div>
  );
}
