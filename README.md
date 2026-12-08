# CU Shop

CU Shop is a Laravel 13 starter for an online campus store. It uses PHP for the
Laravel application and TypeScript with Vite for the browser entry point.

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

The home page includes a sample catalog, category filters, and a client-side
cart counter. These are starter UI examples; product data, authentication,
checkout, and persistent cart storage are not connected yet.
