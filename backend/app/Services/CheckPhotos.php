<?php

namespace App\Services;

use App\Exceptions\BusinessRuleViolation;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

    /** A new photo from the store, as long as nobody has taken the check to the bank. The order is held, as OrderWorkflow does. */
    public function replace(Payment $payment, UploadedFile $photo): void
    {
        DB::transaction(function () use ($payment, $photo) {
            Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $payment = Payment::query()->findOrFail($payment->id);
            if (! $payment->acceptsCheckPhoto()) {
                throw new BusinessRuleViolation('This check is already deposited, so its photo cannot be changed.');
            }
            $this->save($payment, $photo);
        });
    }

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
