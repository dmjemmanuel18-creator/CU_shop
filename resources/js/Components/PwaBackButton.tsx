import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import Icon from './Icon';

const HISTORY_STORAGE_KEY = 'cu_pwa_nav_history_v1';
const MAX_HISTORY_ENTRIES = 40;

function currentRelativeUrl(): string {
  if (typeof window === 'undefined') return '/';
  return `${window.location.pathname}${window.location.search}${window.location.hash}`;
}

function readStoredHistory(): string[] {
  if (typeof window === 'undefined') return [];
  try {
    const raw = window.sessionStorage.getItem(HISTORY_STORAGE_KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed)
      ? parsed.filter((item): item is string => typeof item === 'string' && item.startsWith('/'))
      : [];
  } catch {
    return [];
  }
}

function writeStoredHistory(stack: string[]): void {
  if (typeof window === 'undefined') return;
  try {
    window.sessionStorage.setItem(HISTORY_STORAGE_KEY, JSON.stringify(stack.slice(-MAX_HISTORY_ENTRIES)));
  } catch {
    // Ignore sessionStorage quota / privacy errors
  }
}

function isStandalonePwa(): boolean {
  if (typeof window === 'undefined') return false;
  if (window.self !== window.top) return false;

  const iosStandalone = (window.navigator as Navigator & { standalone?: boolean }).standalone === true;
  if (iosStandalone) return true;

  return (
    window.matchMedia('(display-mode: standalone)').matches
    || window.matchMedia('(display-mode: fullscreen)').matches
    || window.matchMedia('(display-mode: minimal-ui)').matches
  );
}

function measureAdminLeftOffset(): number | null {
  if (typeof window === 'undefined' || window.innerWidth <= 1024) return null;
  const sidebar = document.querySelector<HTMLElement>('.admin-sidebar');
  if (!sidebar) return null;
  const rect = sidebar.getBoundingClientRect();
  if (rect.width <= 0 || rect.right <= 0) return null;
  return Math.round(rect.right) + 18;
}

export default function PwaBackButton() {
  const [active, setActive] = useState<boolean>(() => isStandalonePwa());
  const [currentUrl, setCurrentUrl] = useState<string>(() => currentRelativeUrl());
  const [historyStack, setHistoryStack] = useState<string[]>(() => {
    const initial = currentRelativeUrl();
    const stored = readStoredHistory();
    if (stored.length === 0) {
      writeStoredHistory([initial]);
      return [initial];
    }
    if (stored[stored.length - 1] !== initial) {
      const next = [...stored, initial].slice(-MAX_HISTORY_ENTRIES);
      writeStoredHistory(next);
      return next;
    }
    return stored;
  });
  const [leftOffset, setLeftOffset] = useState<number | null>(null);
  const inAppStepsRef = useRef<number>(0);

  useEffect(() => {
    if (typeof window === 'undefined') return;

    const queries = [
      window.matchMedia('(display-mode: standalone)'),
      window.matchMedia('(display-mode: fullscreen)'),
      window.matchMedia('(display-mode: minimal-ui)'),
    ];
    const syncMode = () => setActive(isStandalonePwa());
    syncMode();
    queries.forEach((mq) => mq.addEventListener('change', syncMode));

    return () => {
      queries.forEach((mq) => mq.removeEventListener('change', syncMode));
    };
  }, []);

  useEffect(() => {
    if (typeof window === 'undefined') return;

    const updateOffset = () => setLeftOffset(measureAdminLeftOffset());
    updateOffset();
    const frame = window.requestAnimationFrame(updateOffset);
    window.addEventListener('resize', updateOffset);

    const removeNavigate = router.on('navigate', () => {
      const nextUrl = currentRelativeUrl();
      setCurrentUrl(nextUrl);

      setHistoryStack((prev) => {
        if (prev[prev.length - 1] === nextUrl) return prev;
        inAppStepsRef.current += 1;
        const next = [...prev, nextUrl].slice(-MAX_HISTORY_ENTRIES);
        writeStoredHistory(next);
        return next;
      });

      window.requestAnimationFrame(updateOffset);
    });

    const onPopState = () => {
      const nextUrl = currentRelativeUrl();
      setCurrentUrl(nextUrl);

      setHistoryStack((prev) => {
        if (prev[prev.length - 1] === nextUrl) return prev;
        if (prev.length >= 2 && prev[prev.length - 2] === nextUrl) {
          inAppStepsRef.current = Math.max(0, inAppStepsRef.current - 1);
          const next = prev.slice(0, -1);
          writeStoredHistory(next);
          return next;
        }
        const next = [...prev, nextUrl].slice(-MAX_HISTORY_ENTRIES);
        writeStoredHistory(next);
        return next;
      });

      window.requestAnimationFrame(updateOffset);
    };

    window.addEventListener('popstate', onPopState);

    return () => {
      window.cancelAnimationFrame(frame);
      window.removeEventListener('resize', updateOffset);
      window.removeEventListener('popstate', onPopState);
      removeNavigate();
    };
  }, []);

  if (!active) {
    return null;
  }

  const hasPrevious = historyStack.length > 1;
  const isAtHomeRoot = currentUrl === '/' || currentUrl === '';
  const canGoBack = hasPrevious || !isAtHomeRoot;

  function handleBack() {
    if (!canGoBack) return;

    if (hasPrevious) {
      const nextStack = historyStack.slice(0, -1);
      const previousUrl = nextStack[nextStack.length - 1];
      setHistoryStack(nextStack);
      writeStoredHistory(nextStack);

      if (inAppStepsRef.current > 0 && window.history.length > 1) {
        inAppStepsRef.current = Math.max(0, inAppStepsRef.current - 1);
        window.history.back();
        return;
      }

      router.visit(previousUrl, { preserveScroll: false });
      return;
    }

    router.visit('/');
  }

  return (
    <button
      type="button"
      className={`pwa-back-button${canGoBack ? '' : ' is-disabled'}`}
      style={leftOffset !== null ? { left: `${leftOffset}px` } : undefined}
      onClick={handleBack}
      disabled={!canGoBack}
      aria-label={hasPrevious ? 'Go back to previous page' : isAtHomeRoot ? 'No previous page' : 'Back to home'}
      title={hasPrevious ? 'Back' : isAtHomeRoot ? 'Start page' : 'Home'}
    >
      <Icon name="arrow-left" size={16} />
      <span>Back</span>
    </button>
  );
}
