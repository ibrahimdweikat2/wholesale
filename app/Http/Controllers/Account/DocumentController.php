<?php

namespace App\Http\Controllers\Account;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Controller;
use App\Models\BusinessDocument;
use App\Models\User;
use App\Services\ApplicationReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('account/documents', [
            'documents' => $user->company->documents()->latest('id')->get()->map(fn (BusinessDocument $d) => [
                'id' => $d->id,
                'name' => $d->original_name,
                'status' => $d->status->label(),
                'current' => $d->isCurrent(),
                'expires' => $d->expires_at?->format('m/Y'),
                'uploaded' => $d->created_at->format('M j, Y'),
                'url' => $d->signedUrl(),
            ]),
            'states' => CheckoutController::states(),
        ]);
    }

    public function store(Request $request, ApplicationReview $review): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'certificate' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,heic', 'max:10240'],
            'issuing_state' => ['nullable', Rule::in(CheckoutController::states())],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $file = $request->file('certificate');
        $company = $user->company;
        $company->documents()->create([
            'type' => 'resale_certificate',
            'disk' => 'local',
            'path' => $file->store('certificates/'.$company->id, 'local'),
            'original_name' => $file->getClientOriginalName(),
            'mime' => (string) $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
            'issuing_state' => $data['issuing_state'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'status' => DocumentStatus::PendingReview,
        ]);
        $review->documentUploaded($company);
        $this->toast('Certificate uploaded. We will review it shortly.');

        return back();
    }
}
