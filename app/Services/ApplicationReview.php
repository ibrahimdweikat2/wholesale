<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Models\AccountApplication;
use App\Models\Company;
use App\Models\User;
use App\Notifications\Mailer;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/** Account application decisions and customer holds (docs/05 §8.3). */
final class ApplicationReview
{
    /** @param array<string, bool> $checklist */
    public function approve(AccountApplication $application, User $actor, array $checklist = [], ?string $certificateExpiry = null): void
    {
        $this->assertOpen($application);
        $company = $application->company;
        $certificate = $company->latestCertificate();

        if (Settings::get('tax.require_certificate_to_approve') && $certificate === null) {
            throw new BusinessRuleViolation('A resale certificate is required to approve this account. Ask the store for one.');
        }

        DB::transaction(function () use ($application, $company, $certificate, $actor, $checklist, $certificateExpiry) {
            if ($certificate && $certificate->status !== DocumentStatus::Accepted) {
                $certificate->update(array_filter([
                    'status' => DocumentStatus::Accepted,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => now(),
                    'expires_at' => $certificateExpiry ?: null,
                ], fn ($v) => $v !== null));
            }
            $application->update([
                'status' => ApplicationStatus::Approved,
                'checklist' => $checklist,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
            $company->update(['status' => CompanyStatus::Approved, 'approved_at' => now(), 'approved_by' => $actor->id]);
        });

        Audit::log('application.approved', $company, ['checklist' => $checklist]);
        Mailer::applicationApproved($company);
    }

    public function requestDocument(AccountApplication $application, User $actor, ?string $note): void
    {
        $this->assertOpen($application);
        DB::transaction(function () use ($application, $actor, $note) {
            $application->update(['status' => ApplicationStatus::InfoRequested, 'decision_note' => $note, 'decided_by' => $actor->id]);
            $application->company->update(['status' => CompanyStatus::InfoRequested]);
        });

        Audit::log('application.document_requested', $application->company, ['note' => $note]);
        Mailer::documentRequested($application, $note);
    }

    public function decline(AccountApplication $application, User $actor, string $note): void
    {
        $this->assertOpen($application);
        DB::transaction(function () use ($application, $actor, $note) {
            $application->update([
                'status' => ApplicationStatus::Declined,
                'decision_note' => $note,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
            $application->company->update(['status' => CompanyStatus::Declined]);
            $application->company->documents()->where('status', DocumentStatus::PendingReview)->update(['status' => DocumentStatus::Rejected]);
        });

        Audit::log('application.declined', $application->company, ['note' => $note]);
        Mailer::applicationDeclined($application->company, $note);
    }

    /** The buyer uploaded the requested document: back to the review queue. */
    public function documentUploaded(Company $company): void
    {
        if ($company->status !== CompanyStatus::InfoRequested) {
            return;
        }
        DB::transaction(function () use ($company) {
            $company->update(['status' => CompanyStatus::Pending]);
            $company->applications()->where('status', ApplicationStatus::InfoRequested)->update(['status' => ApplicationStatus::Pending]);
        });
    }

    public function hold(Company $company, User $actor, ?string $reason): void
    {
        if ($company->status !== CompanyStatus::Approved) {
            throw new BusinessRuleViolation('Only approved accounts can be put on hold.');
        }
        $company->update(['status' => CompanyStatus::OnHold, 'hold_reason' => $reason]);
        Audit::log('company.hold', $company, ['reason' => $reason]);
    }

    public function reactivate(Company $company, User $actor): void
    {
        if ($company->status !== CompanyStatus::OnHold) {
            throw new BusinessRuleViolation('This account is not on hold.');
        }
        $company->update(['status' => CompanyStatus::Approved, 'hold_reason' => null]);
        Audit::log('company.reactivated', $company);
    }

    private function assertOpen(AccountApplication $application): void
    {
        if (! $application->status->isOpen()) {
            throw new BusinessRuleViolation('This application was already decided.');
        }
    }
}
