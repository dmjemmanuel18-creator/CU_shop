<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\ProductController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\PaystackController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\StoreOnboardingController;
use App\Http\Controllers\SellingOptionsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('home');

Route::get('/explore', [MarketplaceController::class, 'index'])->name('explore');
Route::get('/stores', [MarketplaceController::class, 'products'])->name('stores.list');
Route::get('/shops', [MarketplaceController::class, 'shops'])->name('shops.list');
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::get('/payments/paystack/callback', [PaystackController::class, 'callback'])->name('payments.paystack.callback');
Route::post('/payments/paystack/webhook', [PaystackController::class, 'webhook'])->name('payments.paystack.webhook');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register.show');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login.show');
    Route::post('/register', [AuthController::class, 'register'])->name('register');
    Route::post('/login', [AuthController::class, 'login'])->name('login');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/selling-options', [SellingOptionsController::class, 'show'])->name('selling-options.show');
    Route::post('/selling-options', [SellingOptionsController::class, 'choose'])->name('selling-options.choose');
    Route::get('/api/stores/check-slug', [StoreOnboardingController::class, 'checkSlug'])
        ->middleware('throttle:30,1')
        ->name('stores.slug-check');
    Route::get('/stores/create', [StoreOnboardingController::class, 'create'])->name('stores.create');
    Route::post('/stores', [StoreOnboardingController::class, 'store'])->name('stores.store');
    Route::post('/dashboard/stores/{store:slug}/images', [StoreOnboardingController::class, 'updateImages'])
        ->name('dashboard.stores.images.update');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
    Route::post('/dashboard/stores/{store:slug}/products', [ProductController::class, 'store'])
        ->name('dashboard.products.store');
    Route::put('/dashboard/stores/{store:slug}/products/{product}', [ProductController::class, 'update'])
        ->name('dashboard.products.update');
    Route::delete('/dashboard/stores/{store:slug}/products/{product}', [ProductController::class, 'destroy'])
        ->name('dashboard.products.destroy');
});

// Public Storefront routes MUST stay at the bottom so static routes take precedence.
Route::get('/{store:slug}/products/{productSlug}', [StorefrontController::class, 'product'])->name('storefront.products.show');
Route::get('/{store:slug}', [StorefrontController::class, 'show'])->name('storefront.show');
Route::post('/{store:slug}/orders', [StorefrontController::class, 'placeOrder'])->name('storefront.orders.store');
Route::get('/{store:slug}/orders/{order}', [StorefrontController::class, 'confirmation'])->name('storefront.order-confirmation');
