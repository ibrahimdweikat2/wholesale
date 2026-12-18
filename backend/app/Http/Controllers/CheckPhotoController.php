<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\User;
use App\Services\CheckPhotos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams the private photo of a check to full admins and to the store that paid with it. */
class CheckPhotoController extends Controller
{
    public function __invoke(Request $request, Payment $payment): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isFullAdmin() || ($user->isBuyer() && $user->company_id === $payment->order->company_id), 403);
        abort_unless($payment->check_photo && Storage::disk(CheckPhotos::DISK)->exists($payment->check_photo), 404);

        return Storage::disk(CheckPhotos::DISK)->response($payment->check_photo, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
