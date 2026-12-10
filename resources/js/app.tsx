import { createInertiaApp } from '@inertiajs/react';

createInertiaApp({
  title: (title) => (title ? `${title} — Campus Store` : 'Campus Store — Campus Marketplace'),
  pages: { path: './Pages', extension: '.tsx' },
  strictMode: true,
});
