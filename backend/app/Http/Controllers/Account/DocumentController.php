<?php

namespace App\Http\Controllers\Account;

use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Controller;
use App\Models\BusinessDocument;
use App\Models\Company;
use App\Models\User;
use App\Notifications\Mailer;
use App\Services\ApplicationReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DocumentController extends Controller
{
    private const MAX_WAITING = 5;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->page([
            'einLast4' => $user->company->ein_last4,
            'einAccepted' => in_array($user->company->status, [CompanyStatus::Approved, CompanyStatus::OnHold], true),
            'documents' => $user->company->documents()->latest('id')->get()->map(fn (BusinessDocument $d) => [
                'id' => $d->id,
                'name' => $d->original_name,
                'status' => $d->status->value,
                'statusLabel' => $d->status->label(),
                'current' => $d->isCurrent(),
                'expires' => $d->expires_at?->format('F j, Y'),
                'uploaded' => $d->created_at->format('F j, Y'),
                'url' => $d->signedUrl(),
            ]),
            'states' => CheckoutController::states(),
        ]);
    }

    public function store(Request $request, ApplicationReview $review): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'certificate' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,heic', 'max:10240'],
            'issuing_state' => ['nullable', Rule::in(CheckoutController::states())],
            'expires_at' => ['bail', 'nullable', 'date_format:Y-m-d', 'after:today'],
        ]);

        $file = $request->file('certificate');
        $company = $user->company;
        DB::transaction(function () use ($company, $file, $data) {
            // Many uploads at the same moment would all find room under the limit.
            Company::query()->lockForUpdate()->findOrFail($company->id);
            if ($company->certificatesToReview()->count() >= self::MAX_WAITING) {
                throw new BusinessRuleViolation('You already sent '.self::MAX_WAITING.' certificates. We will review those first.');
            }

            $company->documents()->create([
                'type' => 'resale_certificate',
                'disk' => 'local',
                'path' => $file->store('certificates/'.$company->id, 'local'),
                // The name comes from the buyer's computer and can be longer than the column.
                'original_name' => Str::limit($file->getClientOriginalName(), 200, '…'),
                'mime' => (string) $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'issuing_state' => $data['issuing_state'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
                'status' => DocumentStatus::PendingReview,
            ]);
        });
        $review->documentUploaded($company);
        if (in_array($company->status, [CompanyStatus::Approved, CompanyStatus::OnHold], true)) {
            Mailer::certificateUploaded($company);
        }
        $this->toast('Certificate uploaded. We will review it shortly.');

        return $this->done();
    }
}
