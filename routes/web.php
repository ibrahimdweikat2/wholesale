<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\DocumentController;
use App\Http\Controllers\Account\OrderController as AccountOrderController;
use App\Http\Controllers\Account\TeamController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\ApplyController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Cart\CartController;
use App\Http\Controllers\Cart\CartLineController;
use App\Http\Controllers\Cart\MixedCartonController;
use App\Http\Controllers\Cart\QuickOrderController;
use App\Http\Controllers\Checkout\CardPaymentController;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Checkout\ConfirmationController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\Storefront\CatalogController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\ProductController;
use App\Http\Controllers\Storefront\SalesController;
use Illuminate\Support\Facades\Route;

/*
| Public storefront (prices are gated in the presenters, not by route).
*/
Route::get('/', HomeController::class)->name('home');
Route::get('/catalog/{category:slug?}', [CatalogController::class, 'index'])->name('catalog');
Route::get('/products/{product:slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/sales', SalesController::class)->name('sales');

/*
| Apply (replaces registration) and team invitations.
*/
Route::middleware('guest')->group(function () {
    Route::get('/apply', [ApplyController::class, 'create'])->name('apply');
    Route::post('/apply', [ApplyController::class, 'store'])->middleware('throttle:apply')->name('apply.store');
    Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('/invitations/{token}', [InvitationController::class, 'store'])->name('invitations.accept');
});

Route::get('/documents/{document}/file', DocumentFileController::class)->middleware(['auth', 'signed'])->name('documents.file');

/*
| Buyer account, cart and checkout.
*/
Route::middleware(['auth', 'buyer'])->group(function () {
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::get('/account/orders', [AccountOrderController::class, 'index'])->name('account.orders');
    Route::get('/account/orders/{order}', [AccountOrderController::class, 'show'])->name('account.orders.show');
    Route::get('/account/addresses', [AddressController::class, 'index'])->name('account.addresses');
    Route::post('/account/addresses', [AddressController::class, 'store']);
    Route::put('/account/addresses/{address}', [AddressController::class, 'update']);
    Route::delete('/account/addresses/{address}', [AddressController::class, 'destroy']);
    Route::get('/account/documents', [DocumentController::class, 'index'])->name('account.documents');
    Route::post('/account/documents', [DocumentController::class, 'store']);
    Route::get('/account/team', [TeamController::class, 'index'])->name('account.team');
    Route::post('/account/team', [TeamController::class, 'store']);
    Route::delete('/account/team/{member}', [TeamController::class, 'destroy']);
    Route::get('/orders/{order}/placed', ConfirmationController::class)->name('orders.placed');

    Route::middleware('can-order')->group(function () {
        Route::post('/account/orders/{order}/reorder', [AccountOrderController::class, 'reorder'])->name('account.orders.reorder');
        Route::get('/cart', [CartController::class, 'show'])->name('cart');
        Route::post('/cart/lines', [CartLineController::class, 'store'])->name('cart.lines.store');
        Route::patch('/cart/lines/{line}', [CartLineController::class, 'update'])->name('cart.lines.update');
        Route::delete('/cart/lines/{line}', [CartLineController::class, 'destroy'])->name('cart.lines.destroy');
        Route::post('/cart/mixed-cartons', [MixedCartonController::class, 'store'])->name('cart.mixed');
        Route::post('/cart/quick-order', [QuickOrderController::class, 'store'])->name('cart.quick');
        Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
        Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
        Route::get('/checkout/orders/{order}/pay', [CardPaymentController::class, 'show'])->name('checkout.pay');
    });
});

/*
| Admin back office. fulfilment = any staff; admin = full admins; super = super admin.
*/
Route::prefix('admin')->middleware(['auth', 'staff:fulfilment'])->group(function () {
    Route::get('/orders', [Admin\OrderController::class, 'index'])->name('admin.orders');
    Route::post('/orders/{order}/transition', [Admin\OrderController::class, 'transition'])->name('admin.orders.transition');
    Route::get('/orders/{order}/packing-slip', [Admin\OrderController::class, 'packingSlip'])->name('admin.orders.slip');

    Route::middleware('staff:admin')->group(function () {
        Route::get('/', Admin\OverviewController::class)->name('admin');
        Route::post('/orders/{order}/cancel', [Admin\OrderController::class, 'cancel']);
        Route::post('/orders/{order}/extend-hold', [Admin\OrderController::class, 'extendHold']);
        Route::get('/applications', [Admin\ApplicationController::class, 'index'])->name('admin.applications');
        Route::post('/applications/{application}/approve', [Admin\ApplicationController::class, 'approve']);
        Route::post('/applications/{application}/request-document', [Admin\ApplicationController::class, 'requestDocument']);
        Route::post('/applications/{application}/decline', [Admin\ApplicationController::class, 'decline']);
        Route::get('/payments', [Admin\PaymentController::class, 'index'])->name('admin.payments');
        Route::post('/payments/{payment}/advance', [Admin\PaymentController::class, 'advance']);
        Route::get('/mixed-cartons', [Admin\MixedCartonRulesController::class, 'edit'])->name('admin.mixed');
        Route::put('/mixed-cartons', [Admin\MixedCartonRulesController::class, 'update']);
        Route::get('/customers', [Admin\CustomerController::class, 'index'])->name('admin.customers');
        Route::patch('/customers/{company}', [Admin\CustomerController::class, 'update']);
        Route::post('/customers/{company}/hold', [Admin\CustomerController::class, 'hold']);
        Route::post('/customers/{company}/reactivate', [Admin\CustomerController::class, 'reactivate']);
        Route::get('/settings', [Admin\SettingsController::class, 'edit'])->name('admin.settings');
        Route::put('/settings', [Admin\SettingsController::class, 'update']);
    });

    Route::middleware('staff:super')->group(function () {
        Route::post('/team/invitations', [Admin\SettingsController::class, 'invite']);
        Route::patch('/team/{member}', [Admin\SettingsController::class, 'updateMember']);

        Route::get('/products', [Admin\ProductController::class, 'index'])->name('admin.products');
        Route::get('/products/create', [Admin\ProductController::class, 'create'])->name('admin.products.create');
        Route::post('/products', [Admin\ProductController::class, 'store']);
        Route::get('/products/{product}/edit', [Admin\ProductController::class, 'edit'])->name('admin.products.edit');
        Route::put('/products/{product}', [Admin\ProductController::class, 'update']);
        Route::delete('/products/{product}', [Admin\ProductController::class, 'archive']);

        Route::get('/categories', [Admin\CategoryController::class, 'index'])->name('admin.categories');
        Route::post('/categories', [Admin\CategoryController::class, 'store']);
        Route::put('/categories/{category}', [Admin\CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [Admin\CategoryController::class, 'destroy']);

        Route::get('/brands', [Admin\BrandController::class, 'index'])->name('admin.brands');
        Route::post('/brands', [Admin\BrandController::class, 'store']);
        Route::put('/brands/{brand}', [Admin\BrandController::class, 'update']);
        Route::delete('/brands/{brand}', [Admin\BrandController::class, 'destroy']);

        Route::get('/offers', [Admin\OfferController::class, 'index'])->name('admin.offers');
        Route::post('/offers', [Admin\OfferController::class, 'store']);
        Route::put('/offers/{offer}', [Admin\OfferController::class, 'update']);
        Route::post('/offers/{offer}/toggle', [Admin\OfferController::class, 'toggle']);

        Route::get('/top-bar', [Admin\ContentController::class, 'topBar'])->name('admin.top-bar');
        Route::post('/top-bar', [Admin\ContentController::class, 'publishTopBar']);
        Route::get('/appearance', [Admin\ContentController::class, 'appearance'])->name('admin.appearance');
        Route::put('/appearance', [Admin\ContentController::class, 'saveAppearance']);
    });
});

require __DIR__.'/settings.php';
