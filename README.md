# CU Shop

CU Shop is a minimal Laravel 13 application starter using PHP and TypeScript
with Vite.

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
