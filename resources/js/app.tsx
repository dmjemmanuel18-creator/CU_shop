import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import GlobalSelectMenu from './Components/GlobalSelectMenu';

createInertiaApp({
  title: (title) => (title ? `${title} — Campus Store` : 'Campus Store — Campus Marketplace'),
  pages: { path: './Pages', extension: '.tsx' },
  strictMode: true,
});

if (typeof document !== 'undefined' && !document.getElementById('cu-select-menu-root')) {
  const selectMenuMount = document.createElement('div');
  selectMenuMount.id = 'cu-select-menu-root';
  document.body.appendChild(selectMenuMount);
  createRoot(selectMenuMount).render(<GlobalSelectMenu />);
}

if (
  typeof window !== 'undefined'
  && 'serviceWorker' in navigator
  && (window.location.protocol === 'https:' || window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1')
) {
  window.addEventListener('load', () => {
    void navigator.serviceWorker.register('/sw.js').catch(() => {
      // Ignore registration failures in unsupported contexts
    });
  });
}
