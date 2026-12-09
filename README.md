# Campus Store

Campus Store (Campus Marketplace) is a Covenant University campus marketplace built with Laravel 13,
Inertia.js, React, and TypeScript. Laravel owns the routes and page data; Inertia
keeps navigation and forms in a single-page app.

## Requirements

- PHP 8.3 or later with the extensions required by Laravel
- Composer
- Node.js 22.12 or later and npm

## Getting started

```sh
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run dev
```

In another terminal, start Laravel:

```sh
php artisan serve
```

Open the URL printed by Artisan. For a production frontend build, run
`npm run build`. Run the PHP feature tests with `composer test`.

Inertia page components live in `resources/js/Pages`, with shared UI in
`resources/js/Components`. The main pages are the campus landing page, marketplace,
public shop storefront, and login / registration screens.
