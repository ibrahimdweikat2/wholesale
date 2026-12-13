<?php

namespace App\Http\Controllers\Account;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    /** Approved stores go to their orders; everyone else sees the application status. */
    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        if (in_array($company->status, [CompanyStatus::Approved, CompanyStatus::OnHold], true)) {
            return redirect('/account/orders');
        }

        $application = $company->latestApplication;
        $certificate = $company->latestCertificate();

        return Inertia::render('account/pending', [
            'status' => $company->status->value,
            'statusLabel' => $company->status->label(),
            'submittedAt' => $application?->submitted_at->format('M j, Y'),
            'note' => $application?->decision_note,
            'certificate' => $certificate ? ['name' => $certificate->original_name, 'status' => $certificate->status->label()] : null,
            'emailVerified' => $user->hasVerifiedEmail(),
        ]);
    }
}
