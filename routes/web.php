<?php

use App\Http\Controllers\Admin\AdminCatalogController;
use App\Http\Controllers\Admin\AdminCommerceController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminEngagementController;
use App\Http\Controllers\Admin\AdminFinanceController;
use App\Http\Controllers\Admin\AdminFreeTrialController;
use App\Http\Controllers\Admin\AdminModerationController;
use App\Http\Controllers\Admin\AdminOperationsController;
use App\Http\Controllers\Admin\AdminPlanBenefitController;
use App\Http\Controllers\Admin\AdminReferralController;
use App\Http\Controllers\Admin\AdminSecurityController;
use App\Http\Controllers\Admin\AdminSiteFeedbackController;
use App\Http\Controllers\Admin\AdminStoreController;
use App\Http\Controllers\Admin\AdminSupportController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminVerificationController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BuyerOrderController;
use App\Http\Controllers\CartApiController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\DirectAdminController;
use App\Http\Controllers\DirectSellerProfileController;
use App\Http\Controllers\Dashboard\AnalyticsController;
use App\Http\Controllers\Dashboard\BookingController;
use App\Http\Controllers\Dashboard\CouponController;
use App\Http\Controllers\Dashboard\CustomerController;
use App\Http\Controllers\Dashboard\InventoryController;
use App\Http\Controllers\Dashboard\OrderController;
use App\Http\Controllers\Dashboard\PayoutController;
use App\Http\Controllers\Dashboard\ProductBulkController;
use App\Http\Controllers\Dashboard\ProductController;
use App\Http\Controllers\Dashboard\QrCodeController;
use App\Http\Controllers\Dashboard\SellerAdminController;
use App\Http\Controllers\Dashboard\StoreBuilderController;
use App\Http\Controllers\Dashboard\StoreSettingsController;
use App\Http\Controllers\Dashboard\StoreVerificationController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderMessageController;
use App\Http\Controllers\PaystackController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RedeemCodeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SellerPlanController;
use App\Http\Controllers\SellingOptionsController;
use App\Http\Controllers\SiteReviewController;
use App\Http\Controllers\StockAlertController;
use App\Http\Controllers\StandaloneItemController;
use App\Http\Controllers\StandaloneSellingController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\StoreOnboardingController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SupportController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('home');

Route::get('/explore', [MarketplaceController::class, 'index'])->name('explore');
Route::get('/stores', [MarketplaceController::class, 'products'])->name('stores.list');
Route::get('/shops', [MarketplaceController::class, 'shops'])->name('shops.list');
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/checkout-multi', [CartApiController::class, 'checkoutMulti'])
    ->middleware(['auth', 'verified'])
    ->name('cart.checkout-multi');
Route::get('/checkout-groups/{groupId}', [CartApiController::class, 'showGroup'])
    ->middleware(['auth', 'verified'])
    ->name('checkout-groups.show');
Route::post('/checkout-groups/{groupId}/orders/{orderNumber}/pay', [CartApiController::class, 'startGroupOrderPayment'])
    ->middleware(['auth', 'verified'])
    ->name('checkout-groups.pay');
Route::post('/site-reviews', [SiteReviewController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('site-reviews.store');
Route::post('/stock-alerts', [StockAlertController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('stock-alerts.store');

Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/refund-policy', [LegalController::class, 'refundPolicy'])->name('legal.refund-policy');
Route::get('/support', [SupportController::class, 'show'])->name('support.show');
Route::post('/support', [SupportController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('support.store');
Route::get('/track-order', [BuyerOrderController::class, 'showTrack'])->name('orders.track.form');
Route::post('/track-order', [BuyerOrderController::class, 'track'])
    ->middleware('throttle:10,1')
    ->name('orders.track.lookup');
Route::post('/reports', [ReportController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('reports.store');

Route::get('/payments/paystack/callback', [PaystackController::class, 'callback'])->name('payments.paystack.callback');
Route::get('/payments/paystack/subscription/callback', [SellerPlanController::class, 'callback'])->name('seller-plan.callback');
Route::post('/payments/paystack/webhook', [PaystackController::class, 'webhook'])->name('payments.paystack.webhook');
Route::get('/seller-verification/confirm/{verificationRequest}/{token}', [StoreVerificationController::class, 'confirmEmail'])
    ->middleware('throttle:10,1')
    ->name('seller-verification.confirm');

Route::get('/api/auth/check-email', [AuthController::class, 'checkEmail'])
    ->middleware('throttle:15,1')
    ->name('auth.email-check');

Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
    ->middleware('throttle:6,1')
    ->name('verification.send');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register.show');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login.show');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('register');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:20,1')
        ->name('login');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/seller-plan', [SellerPlanController::class, 'show'])->name('seller-plan.show');
    Route::post('/seller-plan', [SellerPlanController::class, 'choose'])->name('seller-plan.choose');
    Route::post('/seller-plan/claim-trial', [SellerPlanController::class, 'claimTrial'])
        ->middleware('throttle:10,1')
        ->name('seller-plan.claim-trial');

    Route::get('/subscriptions', [SubscriptionController::class, 'show'])->name('subscriptions.show');
    Route::post('/subscriptions/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
    Route::get('/redeem-code', [RedeemCodeController::class, 'show'])->name('redeem-code.show');
    Route::post('/redeem-code', [RedeemCodeController::class, 'redeem'])
        ->middleware('throttle:10,1')
        ->name('redeem-code.store');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/billing', [ProfileController::class, 'updateBilling'])->name('profile.billing.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::put('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications.update');

    Route::get('/orders', [BuyerOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{orderNumber}', [BuyerOrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{orderNumber}/cancel', [BuyerOrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{orderNumber}/refund-request', [BuyerOrderController::class, 'requestRefund'])->name('orders.refund');
    Route::post('/orders/{orderNumber}/disputes', [BuyerOrderController::class, 'openDispute'])->name('orders.dispute');
    Route::post('/orders/{orderNumber}/reviews', [ReviewController::class, 'store'])->name('reviews.store');

    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::post('/favorites/stores/{store:slug}', [FavoriteController::class, 'toggleStore'])->name('favorites.stores.toggle');
    Route::post('/favorites/products/{product}', [FavoriteController::class, 'toggleProduct'])->name('favorites.products.toggle');

    Route::get('/api/cart', [CartApiController::class, 'index'])->name('api.cart.index');
    Route::put('/api/cart/items', [CartApiController::class, 'upsertItem'])->name('api.cart.upsert');
    Route::post('/api/cart/merge', [CartApiController::class, 'merge'])->name('api.cart.merge');
    Route::delete('/api/cart', [CartApiController::class, 'clear'])->name('api.cart.clear');

    Route::get('/orders/{orderNumber}/messages', [OrderMessageController::class, 'index'])->name('order-messages.index');
    Route::post('/orders/{orderNumber}/messages', [OrderMessageController::class, 'store'])->name('order-messages.store');
    Route::get('/order-messages/{message}/attachment', [OrderMessageController::class, 'attachment'])->name('order-messages.attachment');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    Route::get('/selling-options', [SellingOptionsController::class, 'show'])->name('selling-options.show');
    Route::post('/selling-options', [SellingOptionsController::class, 'choose'])->name('selling-options.choose');

    Route::prefix('sell')->name('sell.')->group(function () {
        Route::get('/', [StandaloneSellingController::class, 'index'])->name('index');
        Route::get('/qr-codes', [StandaloneSellingController::class, 'qrCodes'])->name('qr-codes');
        Route::put('/settings', [StandaloneSellingController::class, 'updateSettings'])->name('settings.update');
        Route::post('/verification', [StandaloneSellingController::class, 'submitVerification'])->name('verification.submit');
        Route::post('/products', [StandaloneSellingController::class, 'storeProduct'])->name('products.store');
        Route::put('/products/{product}', [StandaloneSellingController::class, 'updateProduct'])->name('products.update');
        Route::patch('/products/{product}/active', [StandaloneSellingController::class, 'toggleProduct'])->name('products.active');
        Route::delete('/products/{product}', [StandaloneSellingController::class, 'destroyProduct'])->name('products.destroy');
        Route::patch('/orders/{order}/status', [StandaloneSellingController::class, 'updateOrderStatus'])->name('orders.status');
        Route::patch('/bookings/{booking}/status', [StandaloneSellingController::class, 'updateBookingStatus'])->name('bookings.status');
    });

    Route::prefix('direct-admin')->name('direct-admin.')->group(function () {
        Route::get('/', [DirectAdminController::class, 'home'])->name('home');
        Route::get('/products', [DirectAdminController::class, 'products'])->name('products');
        Route::get('/qr-codes', [DirectAdminController::class, 'qrCodes'])->name('qr-codes');
        Route::get('/orders', [DirectAdminController::class, 'orders'])->name('orders');
        Route::get('/payouts', [DirectAdminController::class, 'payouts'])->name('payouts');
        Route::get('/verification', [DirectAdminController::class, 'verification'])->name('verification');
        Route::get('/settings', [DirectAdminController::class, 'settings'])->name('settings');
    });

    Route::middleware('shop.plan')->group(function () {
        Route::get('/api/stores/check-slug', [StoreOnboardingController::class, 'checkSlug'])
            ->middleware('throttle:30,1')
            ->name('stores.slug-check');
        Route::get('/stores/create', [StoreOnboardingController::class, 'create'])->name('stores.create');
        Route::post('/stores', [StoreOnboardingController::class, 'store'])->name('stores.store');
        Route::post('/dashboard/stores/{store:slug}/images', [StoreOnboardingController::class, 'updateImages'])
            ->name('dashboard.stores.images.update');

        Route::post('/dashboard/stores/{store:slug}/products', [ProductController::class, 'store'])
            ->name('dashboard.products.store');
        Route::put('/dashboard/stores/{store:slug}/products/{product}', [ProductController::class, 'update'])
            ->name('dashboard.products.update');
        Route::delete('/dashboard/stores/{store:slug}/products/{product}', [ProductController::class, 'destroy'])
            ->name('dashboard.products.destroy');
    });

    Route::prefix('seller-admin')->name('seller-admin.')->middleware('shop.plan')->group(function () {
        Route::get('/', [SellerAdminController::class, 'index'])->name('home');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/payouts', [PayoutController::class, 'index'])->name('payouts.index');
        Route::post('/stores/{store:slug}/payouts/sync', [PayoutController::class, 'syncSettlements'])->name('payouts.sync');
        Route::get('/coupons', [CouponController::class, 'index'])->name('coupons.index');
        Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::get('/design', [StoreSettingsController::class, 'design'])->name('design');
        Route::get('/qr-codes', [QrCodeController::class, 'index'])->name('qr-codes.index');
        Route::get('/settings', [StoreSettingsController::class, 'settings'])->name('settings');

        Route::post('/stores/{store:slug}/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/stores/{store:slug}/products/export.csv', [ProductBulkController::class, 'exportCsv'])->name('products.export-csv');
        Route::get('/stores/{store:slug}/products/template.csv', [ProductBulkController::class, 'templateCsv'])->name('products.template-csv');
        Route::post('/stores/{store:slug}/products/import-csv', [ProductBulkController::class, 'importCsv'])->name('products.import-csv');
        Route::put('/stores/{store:slug}/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::patch('/stores/{store:slug}/products/{product}/active', [ProductController::class, 'toggleActive'])->name('products.active');
        Route::delete('/stores/{store:slug}/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        Route::post('/stores/{store:slug}/inventory/bulk', [InventoryController::class, 'bulkUpdate'])->name('inventory.bulk');
        Route::patch('/stores/{store:slug}/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
        Route::post('/stores/{store:slug}/refunds/{refundRequest}/approve', [OrderController::class, 'approveRefund'])->name('refunds.approve');
        Route::post('/stores/{store:slug}/refunds/{refundRequest}/reject', [OrderController::class, 'rejectRefund'])->name('refunds.reject');
        Route::post('/stores/{store:slug}/disputes/{dispute}/respond', [OrderController::class, 'respondDispute'])->name('disputes.respond');
        Route::post('/stores/{store:slug}/reviews/{review}/reply', [ReviewController::class, 'reply'])->name('reviews.reply');
        Route::post('/stores/{store:slug}/coupons', [CouponController::class, 'store'])->name('coupons.store');
        Route::patch('/stores/{store:slug}/coupons/{coupon}/toggle', [CouponController::class, 'toggle'])->name('coupons.toggle');
        Route::delete('/stores/{store:slug}/coupons/{coupon}', [CouponController::class, 'destroy'])->name('coupons.destroy');
        Route::patch('/stores/{store:slug}/bookings/{booking}', [BookingController::class, 'updateStatus'])->name('bookings.status');
        Route::get('/stores/{store:slug}/export/orders.csv', [ExportController::class, 'sellerOrdersCsv'])->name('export.orders');
        Route::get('/stores/{store:slug}/export/payouts.csv', [ExportController::class, 'sellerPayoutsCsv'])->name('export.payouts');
        Route::get('/stores/{store:slug}/payouts/statement', [ExportController::class, 'sellerPayoutStatement'])->name('payouts.statement');
        Route::post('/stores/{store:slug}/verification-request', [StoreVerificationController::class, 'submit'])->name('verification.submit');
        Route::post('/stores/{store:slug}/design', [StoreSettingsController::class, 'updateDesign'])->name('design.update');
        Route::patch('/stores/{store:slug}/builder/draft', [StoreBuilderController::class, 'saveDraft'])->name('builder.draft');
        Route::post('/stores/{store:slug}/builder/apply-template', [StoreBuilderController::class, 'applyTemplate'])->name('builder.apply-template');
        Route::post('/stores/{store:slug}/builder/blank-canvas', [StoreBuilderController::class, 'startBlankCanvas'])->name('builder.blank-canvas');
        Route::post('/stores/{store:slug}/builder/publish', [StoreBuilderController::class, 'publish'])->name('builder.publish');
        Route::post('/stores/{store:slug}/builder/discard-draft', [StoreBuilderController::class, 'discardDraft'])->name('builder.discard');
        Route::post('/stores/{store:slug}/builder/revisions', [StoreBuilderController::class, 'storeRevision'])->name('builder.revisions.store');
        Route::post('/stores/{store:slug}/builder/revisions/{revision}/restore', [StoreBuilderController::class, 'restoreRevision'])->name('builder.revisions.restore');
        Route::post('/stores/{store:slug}/builder/media', [StoreBuilderController::class, 'uploadMedia'])->name('builder.media.store');
        Route::patch('/stores/{store:slug}/builder/media/{asset}', [StoreBuilderController::class, 'updateMedia'])->name('builder.media.update');
        Route::delete('/stores/{store:slug}/builder/media/{asset}', [StoreBuilderController::class, 'destroyMedia'])->name('builder.media.destroy');
        Route::post('/stores/{store:slug}/builder/pages', [StoreBuilderController::class, 'storePage'])->name('builder.pages.store');
        Route::post('/stores/{store:slug}/builder/pages/reorder', [StoreBuilderController::class, 'reorderPages'])->name('builder.pages.reorder');
        Route::patch('/stores/{store:slug}/builder/pages/{page}', [StoreBuilderController::class, 'updatePage'])->name('builder.pages.update');
        Route::delete('/stores/{store:slug}/builder/pages/{page}', [StoreBuilderController::class, 'destroyPage'])->name('builder.pages.destroy');
        Route::put('/stores/{store:slug}/settings', [StoreSettingsController::class, 'updateSettings'])->name('settings.update');
        Route::delete('/stores/{store:slug}', [StoreSettingsController::class, 'destroy'])->name('stores.destroy');
    });

    Route::get('/dashboard', fn (\Illuminate\Http\Request $request) => redirect()->route('seller-admin.home', $request->only('store')))
        ->name('dashboard.index');
});

Route::middleware(['auth', 'verified', 'platform.admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/2fa', [AdminSecurityController::class, 'showChallenge'])->name('2fa.show');
        Route::post('/2fa', [AdminSecurityController::class, 'verifyChallenge'])
            ->middleware('throttle:5,1')
            ->name('2fa.verify');
    });

Route::middleware(['auth', 'verified', 'platform.admin', 'admin.2fa'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('overview');
        Route::get('/security', [AdminSecurityController::class, 'showSecurity'])->name('security');
        Route::post('/security/2fa/start', [AdminSecurityController::class, 'startTwoFactor'])->name('security.2fa.start');
        Route::post('/security/2fa/confirm', [AdminSecurityController::class, 'confirmTwoFactor'])
            ->middleware('throttle:10,1')
            ->name('security.2fa.confirm');
        Route::post('/security/2fa/recovery-codes', [AdminSecurityController::class, 'regenerateRecoveryCodes'])
            ->middleware('throttle:5,1')
            ->name('security.2fa.recovery');
        Route::post('/security/2fa/disable', [AdminSecurityController::class, 'disableTwoFactor'])
            ->middleware('throttle:5,1')
            ->name('security.2fa.disable');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.role');
        Route::post('/users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
        Route::post('/users/{user}/deactivate', [AdminUserController::class, 'suspend'])->name('users.deactivate');
        Route::post('/users/{user}/reactivate', [AdminUserController::class, 'reactivate'])->name('users.reactivate');
        Route::post('/users/{user}/activate', [AdminUserController::class, 'activate'])->name('users.activate');

        Route::get('/stores', [AdminStoreController::class, 'index'])->name('stores');
        Route::post('/stores', [AdminStoreController::class, 'store'])->name('stores.store');
        Route::put('/stores/{store:slug}', [AdminStoreController::class, 'update'])->name('stores.update');
        Route::delete('/stores/{store:slug}', [AdminStoreController::class, 'destroy'])->name('stores.destroy');
        Route::post('/stores/{store:slug}/access', [AdminStoreController::class, 'grantAccess'])->name('stores.access.grant');
        Route::put('/stores/{store:slug}/access/{user}', [AdminStoreController::class, 'updateAccess'])->name('stores.access.update');
        Route::delete('/stores/{store:slug}/access/{user}', [AdminStoreController::class, 'revokeAccess'])->name('stores.access.revoke');
        Route::post('/stores/{store:slug}/verify', [AdminStoreController::class, 'verify'])->name('stores.verify');
        Route::post('/stores/{store:slug}/suspend', [AdminStoreController::class, 'suspend'])->name('stores.suspend');
        Route::post('/stores/{store:slug}/reactivate', [AdminStoreController::class, 'reactivate'])->name('stores.reactivate');
        Route::get('/verifications', [AdminVerificationController::class, 'index'])->name('verifications');
        Route::post('/verification-requests', [AdminVerificationController::class, 'store'])->name('verification-requests.store');
        Route::put('/verification-requests/{verificationRequest}', [AdminVerificationController::class, 'update'])->name('verification-requests.update');
        Route::delete('/verification-requests/{verificationRequest}', [AdminVerificationController::class, 'destroy'])->name('verification-requests.destroy');
        Route::get('/verification-requests/{verificationRequest}/document/{fileType}', [AdminVerificationController::class, 'viewDocument'])
            ->name('verification-requests.document');

        Route::get('/catalog', [AdminCatalogController::class, 'index'])->name('catalog');
        Route::post('/products', [AdminCatalogController::class, 'store'])->name('products.store');
        Route::put('/products/{product}', [AdminCatalogController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [AdminCatalogController::class, 'destroy'])->name('products.destroy');
        Route::post('/products/{product}/moderate', [AdminCatalogController::class, 'moderate'])->name('products.moderate');

        Route::get('/orders', [AdminFinanceController::class, 'orders'])->name('orders');
        Route::post('/orders', [AdminFinanceController::class, 'storeOrder'])->name('orders.store');
        Route::put('/orders/{order}', [AdminFinanceController::class, 'updateOrder'])->name('orders.update');
        Route::delete('/orders/{order}', [AdminFinanceController::class, 'destroyOrder'])->name('orders.destroy');
        Route::post('/orders/{order}/messages', [AdminFinanceController::class, 'storeOrderMessage'])->name('order-messages.store');
        Route::put('/order-messages/{message}', [AdminFinanceController::class, 'updateOrderMessage'])->name('order-messages.update');
        Route::delete('/order-messages/{message}', [AdminFinanceController::class, 'destroyOrderMessage'])->name('order-messages.destroy');
        Route::get('/payments', [AdminFinanceController::class, 'orders'])->name('payments');
        Route::post('/payments/sync-settlements', [AdminFinanceController::class, 'syncSettlements'])->name('payments.sync');
        Route::get('/export/orders.csv', [ExportController::class, 'adminOrdersCsv'])->name('export.orders');
        Route::get('/export/audit-logs.csv', [ExportController::class, 'adminAuditLogsCsv'])->name('export.audit-logs');

        Route::get('/disputes', [AdminFinanceController::class, 'disputes'])->name('disputes');
        Route::post('/refunds', [AdminFinanceController::class, 'storeRefund'])->name('refunds.store');
        Route::put('/refunds/{refundRequest}', [AdminFinanceController::class, 'updateRefund'])->name('refunds.update');
        Route::delete('/refunds/{refundRequest}', [AdminFinanceController::class, 'destroyRefund'])->name('refunds.destroy');
        Route::post('/refunds/{refundRequest}/approve', [AdminFinanceController::class, 'approveRefund'])->name('refunds.approve');
        Route::post('/refunds/{refundRequest}/reject', [AdminFinanceController::class, 'rejectRefund'])->name('refunds.reject');
        Route::post('/disputes', [AdminFinanceController::class, 'storeDispute'])->name('disputes.store');
        Route::put('/disputes/{dispute}', [AdminFinanceController::class, 'updateDispute'])->name('disputes.update');
        Route::delete('/disputes/{dispute}', [AdminFinanceController::class, 'destroyDispute'])->name('disputes.destroy');
        Route::post('/disputes/{dispute}/resolve', [AdminFinanceController::class, 'resolveDispute'])->name('disputes.resolve');

        Route::get('/moderation', [AdminModerationController::class, 'index'])->name('moderation');
        Route::post('/reports', [AdminModerationController::class, 'storeReport'])->name('reports.store');
        Route::put('/reports/{report}', [AdminModerationController::class, 'updateReport'])->name('reports.update');
        Route::delete('/reports/{report}', [AdminModerationController::class, 'destroyReport'])->name('reports.destroy');
        Route::post('/reports/{report}/resolve', [AdminModerationController::class, 'resolveReport'])->name('reports.resolve');
        Route::post('/reviews', [AdminModerationController::class, 'storeReview'])->name('reviews.store');
        Route::put('/reviews/{review}', [AdminModerationController::class, 'updateReview'])->name('reviews.update');
        Route::delete('/reviews/{review}', [AdminModerationController::class, 'destroyReview'])->name('reviews.destroy');
        Route::post('/reviews/{review}/moderate', [AdminModerationController::class, 'moderateReview'])->name('reviews.moderate');
        Route::post('/reviews/{review}/reply', [AdminModerationController::class, 'replyReview'])->name('reviews.reply');

        Route::get('/coupons', [AdminCommerceController::class, 'coupons'])->name('coupons');
        Route::post('/coupons', [AdminCommerceController::class, 'storeCoupon'])->name('coupons.store');
        Route::put('/coupons/{coupon}', [AdminCommerceController::class, 'updateCoupon'])->name('coupons.update');
        Route::delete('/coupons/{coupon}', [AdminCommerceController::class, 'destroyCoupon'])->name('coupons.destroy');

        Route::get('/bookings', [AdminCommerceController::class, 'bookings'])->name('bookings');
        Route::post('/bookings', [AdminCommerceController::class, 'storeBooking'])->name('bookings.store');
        Route::put('/bookings/{booking}', [AdminCommerceController::class, 'updateBooking'])->name('bookings.update');
        Route::delete('/bookings/{booking}', [AdminCommerceController::class, 'destroyBooking'])->name('bookings.destroy');

        Route::get('/categories', [AdminCommerceController::class, 'categories'])->name('categories');
        Route::post('/categories', [AdminCommerceController::class, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{categoryArtwork}', [AdminCommerceController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{categoryArtwork}', [AdminCommerceController::class, 'destroyCategory'])->name('categories.destroy');

        Route::get('/engagement', [AdminEngagementController::class, 'index'])->name('engagement');
        Route::get('/site-feedback', [AdminSiteFeedbackController::class, 'index'])->name('site-feedback');
        Route::put('/site-feedback/{siteReview}', [AdminSiteFeedbackController::class, 'updateStatus'])->name('site-feedback.update');
        Route::post('/site-feedback/{siteReview}/reply', [AdminSiteFeedbackController::class, 'reply'])->name('site-feedback.reply');
        Route::delete('/site-feedback/{siteReview}', [AdminSiteFeedbackController::class, 'destroy'])->name('site-feedback.destroy');
        Route::get('/support', [AdminSupportController::class, 'index'])->name('support');
        Route::put('/support/{supportMessage}', [AdminSupportController::class, 'update'])->name('support.update');
        Route::delete('/support/{supportMessage}', [AdminSupportController::class, 'destroy'])->name('support.destroy');
        Route::get('/referrals', [AdminReferralController::class, 'index'])->name('referrals');
        Route::post('/referrals/{referral}/reward', [AdminReferralController::class, 'grantReward'])->name('referrals.reward');
        Route::get('/free-trials', [AdminFreeTrialController::class, 'index'])->name('free-trials');
        Route::post('/free-trials', [AdminFreeTrialController::class, 'store'])->name('free-trials.store');
        Route::put('/free-trials/{freeTrial}', [AdminFreeTrialController::class, 'update'])->name('free-trials.update');
        Route::post('/free-trials/{freeTrial}/extend', [AdminFreeTrialController::class, 'extend'])->name('free-trials.extend');
        Route::post('/free-trials/{freeTrial}/status', [AdminFreeTrialController::class, 'updateStatus'])->name('free-trials.status');
        Route::delete('/free-trials/{freeTrial}', [AdminFreeTrialController::class, 'destroy'])->name('free-trials.destroy');
        Route::post('/free-trial-redemptions/{redemption}/revoke', [AdminFreeTrialController::class, 'revokeRedemption'])->name('free-trial-redemptions.revoke');
        Route::post('/user-notifications', [AdminEngagementController::class, 'storeNotification'])->name('user-notifications.store');
        Route::put('/user-notifications/{notification}', [AdminEngagementController::class, 'updateNotification'])->name('user-notifications.update');
        Route::delete('/user-notifications/{notification}', [AdminEngagementController::class, 'destroyNotification'])->name('user-notifications.destroy');
        Route::post('/favorites', [AdminEngagementController::class, 'storeFavorite'])->name('favorites.store');
        Route::delete('/favorites/{favorite}', [AdminEngagementController::class, 'destroyFavorite'])->name('favorites.destroy');
        Route::post('/cart-items', [AdminEngagementController::class, 'storeCartItem'])->name('cart-items.store');
        Route::put('/cart-items/{cartItem}', [AdminEngagementController::class, 'updateCartItem'])->name('cart-items.update');
        Route::delete('/cart-items/{cartItem}', [AdminEngagementController::class, 'destroyCartItem'])->name('cart-items.destroy');

        Route::get('/operations', [AdminOperationsController::class, 'index'])->name('operations');
        Route::put('/subscriptions/{user}', [AdminOperationsController::class, 'updateSubscription'])->name('subscriptions.update');
        Route::put('/direct-subscriptions/{user}', [AdminOperationsController::class, 'updateDirectSubscription'])->name('direct-subscriptions.update');
        Route::get('/benefits', [AdminPlanBenefitController::class, 'index'])->name('benefits');
        Route::post('/benefits', [AdminPlanBenefitController::class, 'store'])->name('benefits.store');
        Route::put('/benefits/{benefit}', [AdminPlanBenefitController::class, 'update'])->name('benefits.update');
        Route::delete('/benefits/{benefit}', [AdminPlanBenefitController::class, 'destroy'])->name('benefits.destroy');
        Route::post('/store-benefits', [AdminPlanBenefitController::class, 'upsertStoreOverride'])->name('store-benefits.upsert');
        Route::delete('/store-benefits/{override}', [AdminPlanBenefitController::class, 'destroyStoreOverride'])->name('store-benefits.destroy');
        Route::post('/notifications/{notificationLog}/retry', [AdminOperationsController::class, 'retryNotification'])->name('notifications.retry');
        Route::delete('/notifications/{notificationLog}', [AdminOperationsController::class, 'destroyNotificationLog'])->name('notifications.destroy');
        Route::get('/audit-logs', [AdminOperationsController::class, 'auditLogs'])->name('audit-logs');
    });

// Public direct seller profile route MUST stay above wildcard /{store:slug} storefront routes.
Route::get('/sellers/{user:seller_slug}', [DirectSellerProfileController::class, 'show'])->name('sellers.show');

// Public standalone item routes MUST stay above the wildcard /{store:slug} storefront routes.
Route::get('/items/{productSlug}/checkout', [StandaloneItemController::class, 'checkout'])
    ->middleware(['auth', 'verified'])
    ->name('items.checkout');
Route::post('/items/{productSlug}/orders', [StandaloneItemController::class, 'placeOrder'])
    ->middleware(['auth', 'verified'])
    ->name('items.orders.store');
Route::post('/items/{productSlug}/bookings', [StandaloneItemController::class, 'createBooking'])
    ->middleware('throttle:10,1')
    ->name('items.bookings.store');
Route::post('/items/{productSlug}/reviews', [StandaloneItemController::class, 'storeReview'])
    ->middleware(['auth', 'verified', 'throttle:10,1'])
    ->name('items.reviews.store');
Route::get('/items/{productSlug}/orders/{orderNumber}/receipt', [StandaloneItemController::class, 'receipt'])->name('items.order-receipt');
Route::get('/items/{productSlug}/orders/{orderNumber}', [StandaloneItemController::class, 'confirmation'])->name('items.order-confirmation');
Route::get('/items/{productSlug}', [StandaloneItemController::class, 'show'])->name('items.show');

// Public Storefront routes MUST stay at the bottom so static routes take precedence.
Route::get('/{store:slug}/checkout', [StorefrontController::class, 'checkout'])
    ->middleware(['auth', 'verified'])
    ->name('storefront.checkout');
Route::post('/{store:slug}/coupons/validate', [StorefrontController::class, 'validateCoupon'])
    ->middleware('throttle:20,1')
    ->name('storefront.coupons.validate');
Route::post('/{store:slug}/products/{product}/bookings', [StorefrontController::class, 'createBooking'])
    ->middleware('throttle:10,1')
    ->name('storefront.bookings.store');
Route::get('/{store:slug}/products/{productSlug}', [StorefrontController::class, 'product'])->name('storefront.products.show');
Route::get('/{store:slug}/p/{pageSlug}', [StorefrontController::class, 'page'])->name('storefront.page');
Route::get('/{store:slug}', [StorefrontController::class, 'show'])->name('storefront.show');
Route::post('/{store:slug}/orders', [StorefrontController::class, 'placeOrder'])
    ->middleware(['auth', 'verified'])
    ->name('storefront.orders.store');
Route::post('/{store:slug}/reviews', [ReviewController::class, 'storeForStore'])
    ->middleware(['auth', 'verified', 'throttle:10,1'])
    ->name('storefront.reviews.store');
Route::post('/{store:slug}/products/{productSlug}/reviews', [ReviewController::class, 'storeForProduct'])
    ->middleware(['auth', 'verified', 'throttle:10,1'])
    ->name('storefront.products.reviews.store');
Route::get('/{store:slug}/orders/{order}/receipt', [StorefrontController::class, 'receipt'])->name('storefront.order-receipt');
Route::get('/{store:slug}/orders/{order}', [StorefrontController::class, 'confirmation'])->name('storefront.order-confirmation');
