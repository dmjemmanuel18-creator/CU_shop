import { createInertiaApp } from '@inertiajs/react';
import '../css/app.css';

createInertiaApp({
  title: (title) => (title ? `${title} — Campus Store` : 'Campus Store — Campus Marketplace'),
  pages: { path: './Pages', extension: '.tsx' },
  strictMode: true,
});
