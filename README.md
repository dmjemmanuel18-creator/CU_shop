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

## Platform Admin Provisioning

Platform administrators (`role = 'admin'`) cannot be created via public signup.
Provision or promote an admin out-of-band using:

```bash
php artisan platform:provision-admin admin@campusstore.edu --name="Platform Admin" --password="change-me"
```

If `--password` is omitted, a random 16-character password is generated and
printed once in the terminal. Existing admins can also promote or demote accounts
from the Platform Admin Console (`/admin/users`) with an audit-logged reason.

## Mail & Notification Configuration

Password resets and transactional order/inventory/dispute emails use standard
Laravel mail configuration:

```env
MAIL_MAILER=log
MAIL_FROM_ADDRESS="hello@campusstore.edu"
```

When `MAIL_MAILER=log`, outgoing emails are written to `storage/logs/laravel.log`
and recorded in `notification_logs`. Users can manage their notification
preferences from `/profile`.

## Key Feature Routes

- **Buyer & Account Recovery**: `/forgot-password`, `/reset-password/{token}`, `/email/verify`, `/orders`, `/orders/{orderNumber}`, `/track-order`, `/favorites`, `/notifications`, `/checkout-groups/{groupId}`, `/terms`, `/privacy`, `/refund-policy`
- **Seller Admin**: `/seller-admin/inventory`, `/seller-admin/payouts`, `/seller-admin/coupons`, `/seller-admin/bookings`
- **Platform Admin Console**: `/admin` (overview, users & roles, stores & verification, catalog moderation, orders & payouts, refunds & disputes, reports & reviews, operations, security & 2FA, audit logs)

## Production Queues, Cron, Messaging & Cloud Media

- **Queue Worker** (recommended when `QUEUE_CONNECTION=database`):
  ```bash
  php artisan queue:work --tries=3 --backoff=10
  ```
- **Scheduler Cron** (handles checkout expiry, Pro plan expiry, and hourly `paystack:sync-settlements`):
  ```cron
  * * * * * php /path/to/CU_shop/artisan schedule:run >> /dev/null 2>&1
  ```
- **Messaging Channels (Gmail, WhatsApp & Telegram)**:
  - **Gmail**: Set `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_ENCRYPTION=tls`, `MAIL_USERNAME=you@gmail.com`, `MAIL_PASSWORD="your-app-password"`, and `MAIL_FROM_ADDRESS=you@gmail.com`.
  - **WhatsApp & Telegram**: Set `MESSAGING_DRIVER=live`, then enable `WHATSAPP_ENABLED=true` (`WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`) and/or `TELEGRAM_ENABLED=true` (`TELEGRAM_BOT_TOKEN`). Users with a phone/WhatsApp number and/or Telegram chat ID saved in `/profile` receive alerts via whichever channels are available (or both).
- **Cloud Object Storage (S3 / Cloudflare R2)**: Uploaded product and store images are auto-oriented and converted to WebP when GD supports it. Set `MEDIA_DISK=s3` or `MEDIA_DISK=r2` (and install `league/flysystem-aws-s3-v3` in production) with your bucket credentials. Private seller verification documents always remain on the non-public `local` disk.

## Pro-Gated Shop Verification & Admin 2FA

- Anyone can register with any valid email address. Verifying a storefront requires an active **Pro** shop plan, followed by either a verification link sent to a Covenant University student email (`@stu.cu.edu.ng`, configurable via `CAMPUS_STUDENT_EMAIL_DOMAINS`) or uploading a student document in `/seller-admin/settings` for admin review in `/admin/stores`.
- Platform administrators can opt into authenticator-based TOTP two-factor authentication and recovery codes from `/admin/security`.
