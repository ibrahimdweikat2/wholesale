<?php

namespace App\Http\Controllers\Account;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\BusinessCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    /** Approved stores go to their orders; everyone else sees the application status. */
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        if (in_array($company->status, [CompanyStatus::Approved, CompanyStatus::OnHold], true)) {
            return $this->goTo('/account/orders');
        }

        $application = $company->latestApplication;
        $certificate = $company->latestCertificate();

        return $this->page([
            'status' => $company->status->value,
            'statusLabel' => $company->status->label(),
            'submittedAt' => $application?->submitted_at->setTimezone(BusinessCalendar::timezone())->format('l, F j'),
            'note' => $application?->decision_note,
            'certificate' => $certificate ? ['name' => $certificate->original_name, 'status' => $certificate->status->label()] : null,
            'emailVerified' => $user->hasVerifiedEmail(),
            'canReapply' => $user->canReapply(),
        ]);
    }
}
