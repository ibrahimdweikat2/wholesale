<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The photo of a business check (docs/05 §8.2). It shows a bank account number, so it lives on the private
 * disk and is only served by CheckPhotoController.
 */
final class CheckPhotos
{
    public const DISK = 'local';

    /** No HEIC: browsers cannot show it. An iPhone sends a JPEG when the page asks for these types. */
    public const RULES = ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'];

    /** @var array<string, string> */
    public const MESSAGES = [
        'check_photo.required' => 'Add a photo of your check.',
        'check_photo.required_if' => 'Add a photo of your check.',
        'check_photo.mimes' => 'The check photo must be a JPG, PNG or WebP image.',
        'check_photo.max' => 'The check photo must be 10 MB or smaller.',
    ];

    /** Store the photo, replacing an earlier one. */
    public function save(Payment $payment, UploadedFile $photo): void
    {
        $old = $payment->check_photo;
        $payment->update(['check_photo' => $photo->store('checks/'.$payment->order_id, self::DISK)]);

        if ($old) {
            Storage::disk(self::DISK)->delete($old);
        }
    }
}
