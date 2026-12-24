<?php

use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\CheckPhotoController;
use App\Http\Controllers\DocumentFileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Browser routes of the API host
|--------------------------------------------------------------------------
|
| The screens live in the React app (frontend/). This host only serves files
| that the React app opens in a new tab (they use the same session cookie),
| the Stripe webhook (registered by Cashier) and /up. Any other page visited
| here is sent to the same path in the React app.
|
*/

Route::get('/documents/{document}/file', DocumentFileController::class)->middleware(['auth', 'signed'])->name('documents.file');

Route::get('/payments/{payment}/check-photo', CheckPhotoController::class)->middleware('auth')->name('payments.check-photo');

Route::get('/admin/orders/packing-slips', [OrderController::class, 'packingSlips'])
    ->middleware(['auth', 'staff:fulfilment'])
    ->name('admin.orders.slips');

Route::get('/admin/orders/{order}/packing-slip', [OrderController::class, 'packingSlip'])
    ->middleware(['auth', 'staff:fulfilment'])
    ->name('admin.orders.slip');

// nginx gives this path to PHP processes of its own, without a time limit (deploy/server/nginx/https.conf).
Route::get('/admin/backups/{backup}/{part}', [BackupController::class, 'download'])
    ->middleware(['auth', 'staff:super', 'signed'])
    ->name('admin.backups.download');

Route::get('/', fn () => redirect()->away(frontend_url()));

Route::fallback(function (Request $request) {
    abort_if($request->is('api/*', 'sanctum/*', 'stripe/*', 'storage/*'), 404);

    return redirect()->away(frontend_url($request->getRequestUri()));
});
