import { createInertiaApp } from '@inertiajs/react';
import '../css/app.css';

createInertiaApp({
  title: (title) => (title ? `${title} — CU Shop` : 'CU Shop — Your campus, one marketplace'),
  pages: { path: './Pages', extension: '.tsx' },
  strictMode: true,
});
