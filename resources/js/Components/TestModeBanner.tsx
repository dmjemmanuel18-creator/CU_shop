import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import Icon from './Icon';
import type { SharedProps } from '../types';

const DISMISS_KEY = 'campus-store-test-mode-banner-dismissed';

export default function TestModeBanner() {
  const { paystackTestMode } = usePage<SharedProps>().props;
  const [dismissed, setDismissed] = useState(() => {
    if (typeof window === 'undefined') return false;
    try {
      return window.sessionStorage.getItem(DISMISS_KEY) === '1';
    } catch {
      return false;
    }
  });

  if (!paystackTestMode || dismissed) {
    return null;
  }

  function dismiss() {
    setDismissed(true);
    try {
      window.sessionStorage.setItem(DISMISS_KEY, '1');
    } catch {
      // Ignore storage errors in restricted browsers.
    }
  }

  return (
    <div className="test-mode-banner" role="region" aria-label="Beta test mode notice">
      <div className="test-mode-banner-inner">
        <span className="test-mode-badge">BETA · TEST MODE</span>
        <p>
          Payments are running in <strong>Paystack test mode</strong> — no real money is charged. Use Paystack’s test checkout options to try orders and plans.
        </p>
        <button
          type="button"
          className="test-mode-dismiss"
          aria-label="Dismiss test mode notice"
          onClick={dismiss}
        >
          <Icon name="close" size={14} />
        </button>
      </div>
    </div>
  );
}
