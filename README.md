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

## Checkout and Paystack

Run `php artisan migrate` after pulling checkout changes. Seller online checkout is
available after a vendor connects a Nigerian bank account in the shop setup wizard
and the server has a valid Paystack secret key. Bank account numbers are stored
encrypted; checkout totals and delivery fees are recalculated on the server.

Set these values in `.env`:

```dotenv
PAYSTACK_SECRET_KEY=sk_test_...
PAYSTACK_WEBHOOK_SECRET=whsec_...
PAYSTACK_BASE_URL=https://api.paystack.co
PAYSTACK_FREE_TIER_COMMISSION_PERCENTAGE=15
PAYSTACK_PAID_TIER_COMMISSION_PERCENTAGE=10
PAYSTACK_PRO_PLAN_CODE=PLN_uitc3v2q8478xkg
PAYSTACK_PRO_PLAN_PRICE=5000
PAYSTACK_FREE_PRODUCT_LIMIT=10
PAYSTACK_CHECKOUT_EXPIRY_MINUTES=60
PAYSTACK_ALLOW_TEST_CHECKOUT_WITHOUT_SUBACCOUNT=false
```

Use Paystack test credentials locally and live credentials only on the production
server. Configure the Paystack webhook URL as
`https://your-domain/payments/paystack/webhook`; the transaction callback URL is
generated from `APP_URL`. Set the Paystack webhook to the same URL to receive
subscription lifecycle updates. New vendors choose Free or Pro before shop
onboarding; Pro uses the configured recurring Paystack plan and price. Keep the
Laravel scheduler running so expired Pro subscriptions downgrade to Free and
expired unpaid checkouts release their stock reservations. New shops and existing
shops migrated to this billing model use the Free tier. The Free and Pro commission
rates are configured independently, and each rate is split evenly: half is added to the buyer's checkout
total and half is deducted from the seller's proceeds. For example, a 15% commission
on a ₦100 order adds ₦7.50 for the buyer and deducts ₦7.50 from the seller, while
Paystack routes the full ₦15 commission to the platform. Paystack processing fees
are separate and remain assigned to the seller's subaccount. Product prices and
contact checkout remain unchanged; Paystack checkout shows only the buyer's half
in its total breakdown. Seller order totals and analytics remain based on the
original order total. Free shops are limited to the configured number of listings
and can customize only their accent color and logo; Pro includes unlimited listings,
the full shop editor, promotional tags, and boosted marketplace placement.

For local Paystack test payments across existing shops that do not yet have seller
subaccounts, set `PAYSTACK_ALLOW_TEST_CHECKOUT_WITHOUT_SUBACCOUNT=true` while
using an `sk_test_...` secret key. This routes test charges through the platform
test account and is only honored in local or testing environments. Keep it false
in production, where shops must use their verified seller subaccounts.
