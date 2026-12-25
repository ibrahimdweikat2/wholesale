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
use App\Http\Controllers\Cart\QuickOrderController;
use App\Http\Controllers\Checkout\CardPaymentController;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Checkout\ConfirmationController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Storefront\BrandController;
use App\Http\Controllers\Storefront\CatalogController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\ProductController;
use App\Http\Controllers\Storefront\SalesController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| JSON API for the React app (frontend/)
|--------------------------------------------------------------------------
|
| Every path here is served under /api. The paths mirror the screens of the
| React app: the screen /account/orders loads GET /api/account/orders.
| Sign-in, sign-out, password reset and email verification are Fortify's
| endpoints under /api/auth (config/fortify.php).
|
*/

Route::get('/session', [SessionController::class, 'show'])->name('api.session');

/*
| Public storefront (prices are gated in the presenters, not by route).
*/
Route::get('/home', HomeController::class)->name('home');
Route::get('/catalog/{category:slug?}', [CatalogController::class, 'index'])->name('catalog');
Route::get('/products/{product:slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/sales', SalesController::class)->name('sales');
Route::get('/brands', BrandController::class)->name('brands');

/*
| Apply (replaces registration) and team invitations.
*/
Route::middleware('guest-only:reapply')->group(function () {
    Route::get('/apply', [ApplyController::class, 'create'])->name('apply');
    Route::post('/apply', [ApplyController::class, 'store'])->middleware('throttle:apply')->name('apply.store');
});
Route::middleware('guest-only')->group(function () {
    Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:open-invitation')->name('invitations.show');
    Route::post('/invitations/{token}', [InvitationController::class, 'store'])->middleware('throttle:open-invitation')->name('invitations.accept');
});

/*
| Profile and password (any signed-in user).
*/
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/settings/profile', [ProfileController::class, 'update'])->middleware('throttle:10,60,profile')->name('profile.update'); // a new address gets an email

    Route::middleware('verified')->group(function () {
        // 423 until the password was confirmed (POST /api/auth/user/confirm-password).
        Route::get('/settings/security', [SecurityController::class, 'edit'])->middleware(RequirePassword::class)->name('security.edit');
        Route::put('/settings/password', [SecurityController::class, 'update'])->middleware('throttle:6,1')->name('user-password.update');
    });
});

/*
| Buyer account, cart and checkout.
*/
Route::middleware(['auth:sanctum', 'buyer'])->group(function () {
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::get('/account/orders', [AccountOrderController::class, 'index'])->name('account.orders');
    Route::get('/account/orders/{order}', [AccountOrderController::class, 'show'])->name('account.orders.show');
    Route::post('/account/orders/{order}/check-photo', [AccountOrderController::class, 'checkPhoto'])->middleware('throttle:20,1');
    Route::post('/account/orders/{order}/sent', [AccountOrderController::class, 'sent'])->middleware('throttle:20,1');
    Route::post('/account/orders/{order}/cancel', [AccountOrderController::class, 'cancel'])->middleware('throttle:20,1');
    Route::get('/account/addresses', [AddressController::class, 'index'])->name('account.addresses');
    Route::post('/account/addresses', [AddressController::class, 'store']);
    Route::put('/account/addresses/{address}', [AddressController::class, 'update']);
    Route::delete('/account/addresses/{address}', [AddressController::class, 'destroy']);
    Route::get('/account/documents', [DocumentController::class, 'index'])->name('account.documents');
    Route::post('/account/documents', [DocumentController::class, 'store'])->middleware('throttle:certificates');
    Route::get('/account/team', [TeamController::class, 'index'])->name('account.team');
    Route::post('/account/team', [TeamController::class, 'store'])->middleware('throttle:team-invitations');
    Route::delete('/account/team/{member}', [TeamController::class, 'destroy']);
    Route::delete('/account/team/invitations/{invitation}', [TeamController::class, 'cancelInvitation']);
    Route::get('/orders/{order}/placed', ConfirmationController::class)->name('orders.placed');

    Route::middleware('can-order')->group(function () {
        Route::post('/account/orders/{order}/reorder', [AccountOrderController::class, 'reorder'])->name('account.orders.reorder');
        Route::get('/cart', [CartController::class, 'show'])->name('cart');
        Route::post('/cart/lines', [CartLineController::class, 'store'])->name('cart.lines.store');
        Route::patch('/cart/lines/{line}', [CartLineController::class, 'update'])->name('cart.lines.update');
        Route::delete('/cart/lines/{line}', [CartLineController::class, 'destroy'])->name('cart.lines.destroy');
        Route::post('/cart/quick-order', [QuickOrderController::class, 'store'])->middleware('throttle:quick-order')->name('cart.quick');
        Route::post('/cart/quick-order/check', [QuickOrderController::class, 'check'])->middleware('throttle:quick-order')->name('cart.quick.check');
        Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
        Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
        Route::get('/checkout/orders/{order}/pay', [CardPaymentController::class, 'show'])->name('checkout.pay');
    });
});

/*
| Admin back office. fulfilment = any staff; admin = full admins and the super admin;
| super = super admin (appearance, visitors, server, backups).
| Only a super admin may grant, change or remove the super admin role (SettingsController).
*/
Route::prefix('admin')->middleware(['auth:sanctum', 'staff:fulfilment'])->group(function () {
    Route::get('/counts', [SessionController::class, 'adminCounts'])->name('admin.counts');
    Route::get('/orders', [Admin\OrderController::class, 'index'])->name('admin.orders');
    Route::post('/orders/{order}/transition', [Admin\OrderController::class, 'transition'])->name('admin.orders.transition');

    Route::middleware('staff:admin')->group(function () {
        Route::get('/overview', Admin\OverviewController::class)->name('admin');
        Route::post('/orders/{order}/cancel', [Admin\OrderController::class, 'cancel']);
        Route::post('/orders/{order}/extend-hold', [Admin\OrderController::class, 'extendHold']);
        Route::get('/applications', [Admin\ApplicationController::class, 'index'])->name('admin.applications');
        Route::post('/applications/{application}/approve', [Admin\ApplicationController::class, 'approve']);
        Route::post('/applications/{application}/request-document', [Admin\ApplicationController::class, 'requestDocument']);
        Route::post('/applications/{application}/decline', [Admin\ApplicationController::class, 'decline']);
        Route::get('/payments', [Admin\PaymentController::class, 'index'])->name('admin.payments');
        Route::post('/payments/{payment}/advance', [Admin\PaymentController::class, 'advance']);
        Route::post('/payments/{payment}/remind', [Admin\PaymentController::class, 'remind']);
        Route::get('/customers', [Admin\CustomerController::class, 'index'])->name('admin.customers');
        Route::patch('/customers/{company}', [Admin\CustomerController::class, 'update']);
        Route::post('/customers/{company}/hold', [Admin\CustomerController::class, 'hold']);
        Route::post('/customers/{company}/reactivate', [Admin\CustomerController::class, 'reactivate']);
        Route::post('/customers/{company}/ask-certificate', [Admin\CustomerController::class, 'askCertificate']);
        Route::post('/certificates/{document}/accept', [Admin\CustomerController::class, 'acceptCertificate']);
        Route::post('/certificates/{document}/reject', [Admin\CustomerController::class, 'rejectCertificate']);
        Route::get('/settings', [Admin\SettingsController::class, 'edit'])->name('admin.settings');
        Route::put('/settings', [Admin\SettingsController::class, 'update']);
        Route::post('/team/invitations', [Admin\SettingsController::class, 'invite'])->middleware('throttle:staff-invitations');
        Route::delete('/team/invitations/{invitation}', [Admin\SettingsController::class, 'cancelInvitation']);
        Route::patch('/team/{member}', [Admin\SettingsController::class, 'updateMember']);

        Route::get('/products', [Admin\ProductController::class, 'index'])->name('admin.products');
        Route::get('/products/create', [Admin\ProductController::class, 'create'])->name('admin.products.create');
        Route::post('/products', [Admin\ProductController::class, 'store']);
        Route::get('/products/{product}/edit', [Admin\ProductController::class, 'edit'])->name('admin.products.edit');
        // Multipart forms (photos) are sent as POST with _method=PUT.
        Route::put('/products/{product}', [Admin\ProductController::class, 'update']);
        Route::delete('/products/{product}', [Admin\ProductController::class, 'archive']);

        Route::get('/categories', [Admin\CategoryController::class, 'index'])->name('admin.categories');
        Route::post('/categories', [Admin\CategoryController::class, 'store']);
        Route::put('/categories/{category}', [Admin\CategoryController::class, 'update']);
        Route::post('/categories/{category}/move', [Admin\CategoryController::class, 'move']);
        Route::delete('/categories/{category}', [Admin\CategoryController::class, 'destroy']);

        Route::get('/brands', [Admin\BrandController::class, 'index'])->name('admin.brands');
        Route::post('/brands', [Admin\BrandController::class, 'store']);
        Route::put('/brands/{brand}', [Admin\BrandController::class, 'update']);
        Route::delete('/brands/{brand}', [Admin\BrandController::class, 'destroy']);

        Route::post('/colors', [Admin\ColorController::class, 'store']);
        Route::delete('/colors/{color}', [Admin\ColorController::class, 'destroy']);

        Route::get('/offers', [Admin\OfferController::class, 'index'])->name('admin.offers');
        Route::post('/offers', [Admin\OfferController::class, 'store']);
        Route::put('/offers/{offer}', [Admin\OfferController::class, 'update']);
        Route::post('/offers/{offer}/toggle', [Admin\OfferController::class, 'toggle']);

        Route::get('/top-bar', [Admin\ContentController::class, 'topBar'])->name('admin.top-bar');
        Route::post('/top-bar', [Admin\ContentController::class, 'publishTopBar']);

        Route::get('/home-page', [Admin\HomePageController::class, 'index'])->name('admin.home-page');
        Route::put('/home-page', [Admin\HomePageController::class, 'update']);
        Route::post('/home-page/pictures', [Admin\HomePageController::class, 'uploadPicture']);
        Route::get('/home-page/poster/{poster?}', [Admin\HomePageController::class, 'poster'])->name('admin.home-page.poster');
        Route::post('/home-page/posters', [Admin\HomePageController::class, 'storePoster']);
        // Multipart (pictures): sent as POST with _method=PUT.
        Route::put('/home-page/posters/{poster}', [Admin\HomePageController::class, 'updatePoster']);
        Route::delete('/home-page/posters/{poster}', [Admin\HomePageController::class, 'destroyPoster']);
    });

    Route::middleware('staff:super')->group(function () {
        Route::get('/appearance', [Admin\ContentController::class, 'appearance'])->name('admin.appearance');
        Route::put('/appearance', [Admin\ContentController::class, 'saveAppearance']);
        Route::get('/visitors', Admin\VisitorController::class)->name('admin.visitors');
        Route::get('/server', Admin\ServerController::class)->name('admin.server');
        Route::get('/backups', [Admin\BackupController::class, 'index'])->name('admin.backups');
        Route::post('/backups', [Admin\BackupController::class, 'store'])->middleware('throttle:10,60,backups');
        // The file itself is a browser route (routes/web.php).
        Route::post('/backups/{backup}/{part}/link', [Admin\BackupController::class, 'link'])->middleware('throttle:6,1,backup-link');
    });
});
