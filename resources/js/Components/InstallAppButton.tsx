import { useEffect, useState } from 'react';
import AccessibleDialog from './AccessibleDialog';
import Icon from './Icon';

interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>;
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

// Capture beforeinstallprompt globally so late-mounted buttons never miss it
let deferredInstallPrompt: BeforeInstallPromptEvent | null = null;
const promptListeners = new Set<() => void>();

if (typeof window !== 'undefined') {
  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event as BeforeInstallPromptEvent;
    promptListeners.forEach((listener) => listener());
  });
  window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    promptListeners.forEach((listener) => listener());
  });
}

function isAlreadyInstalled(): boolean {
  if (typeof window === 'undefined') return false;
  if ((window.navigator as Navigator & { standalone?: boolean }).standalone === true) return true;
  return (
    window.matchMedia('(display-mode: standalone)').matches
    || window.matchMedia('(display-mode: fullscreen)').matches
    || window.matchMedia('(display-mode: minimal-ui)').matches
  );
}

function isIosDevice(): boolean {
  if (typeof navigator === 'undefined') return false;
  return /iphone|ipad|ipod/i.test(navigator.userAgent);
}

interface InstallAppButtonProps {
  variant?: 'footer' | 'drawer';
  onAction?: () => void;
}

export default function InstallAppButton({ variant = 'footer', onAction }: InstallAppButtonProps) {
  const [installed, setInstalled] = useState<boolean>(() => isAlreadyInstalled());
  const [hasNativePrompt, setHasNativePrompt] = useState<boolean>(() => deferredInstallPrompt !== null);
  const [guideOpen, setGuideOpen] = useState(false);

  useEffect(() => {
    if (typeof window === 'undefined') return;
    const sync = () => {
      setInstalled(isAlreadyInstalled());
      setHasNativePrompt(deferredInstallPrompt !== null);
    };
    promptListeners.add(sync);

    const onInstalled = () => setInstalled(true);
    window.addEventListener('appinstalled', onInstalled);
    const mq = window.matchMedia('(display-mode: standalone)');
    mq.addEventListener('change', sync);

    return () => {
      promptListeners.delete(sync);
      window.removeEventListener('appinstalled', onInstalled);
      mq.removeEventListener('change', sync);
    };
  }, []);

  if (installed) {
    return null;
  }

  async function handleClick() {
    if (deferredInstallPrompt) {
      const promptEvent = deferredInstallPrompt;
      deferredInstallPrompt = null;
      setHasNativePrompt(false);
      await promptEvent.prompt();
      const choice = await promptEvent.userChoice;
      if (choice.outcome === 'accepted') {
        setInstalled(true);
      }
      onAction?.();
      return;
    }

    setGuideOpen(true);
  }

  const ios = isIosDevice();

  return (
    <>
      <button
        type="button"
        className={variant === 'drawer' ? 'install-app-btn install-app-btn--drawer' : 'install-app-btn install-app-btn--footer'}
        onClick={() => void handleClick()}
      >
        <Icon name="download" size={14} />
        <span>{hasNativePrompt ? 'Install Campus Store app' : 'Add to home screen'}</span>
      </button>

      <AccessibleDialog
        open={guideOpen}
        onClose={() => {
          setGuideOpen(false);
          onAction?.();
        }}
        ariaLabel="Install Campus Store app"
      >
        <div className="admin-dialog-heading">
          <div>
            <span className="admin-eyebrow">INSTALL APP</span>
            <h2>Add Campus Store to your home screen</h2>
          </div>
          <button
            type="button"
            className="admin-dialog-close"
            onClick={() => {
              setGuideOpen(false);
              onAction?.();
            }}
            aria-label="Close"
          >
            ×
          </button>
        </div>

        <div className="install-guide-body">
          <img src="/images/pwa-icon-192.png?v=3" alt="Campus Store app icon" width={56} height={56} />
          {ios ? (
            <ol>
              <li>Tap the <strong>Share</strong> button (<code>□↑</code>) at the bottom of Safari.</li>
              <li>Scroll down and tap <strong>Add to Home Screen</strong>.</li>
              <li>Tap <strong>Add</strong> to launch Campus Store like a native app.</li>
            </ol>
          ) : (
            <ol>
              <li><strong>Android Chrome:</strong> Tap the <code>⋮</code> menu, then choose <strong>Add to Home screen</strong> or <strong>Install app</strong>.</li>
              <li><strong>Desktop Chrome / Edge:</strong> Click the install icon in the right side of the address bar, or open <code>⋮</code> → <strong>Install Campus Store</strong>.</li>
              <li><strong>iPhone / iPad Safari:</strong> Tap <strong>Share</strong> → <strong>Add to Home Screen</strong>.</li>
            </ol>
          )}
        </div>

        <div className="admin-form-actions" style={{ marginTop: 18 }}>
          <button
            type="button"
            className="admin-button admin-button--primary"
            onClick={() => {
              setGuideOpen(false);
              onAction?.();
            }}
          >
            Got it
          </button>
        </div>
      </AccessibleDialog>
    </>
  );
}
