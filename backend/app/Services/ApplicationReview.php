<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Models\AccountApplication;
use App\Models\BusinessDocument;
use App\Models\Company;
use App\Models\User;
use App\Notifications\Mailer;
use App\Support\Audit;
use App\Support\Settings;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Account application decisions and customer holds (docs/05 §8.3).
 *
 * Every decision holds the store (decide()) and reads it again first: two admins, or a double click, cannot both decide.
 */
final class ApplicationReview
{
    /** @param array<string, bool> $checklist */
    public function approve(AccountApplication $application, User $actor, array $checklist = [], ?string $certificateExpiry = null): void
    {
        $company = $application->company;

        $this->decide($company, function () use ($application, $company, $actor, $checklist, $certificateExpiry) {
            $this->assertOpen($application->refresh());
            $certificate = $company->latestCertificate();
            $problem = $this->certificateProblem($certificate, $certificateExpiry);
            if (Settings::get('tax.require_certificate_to_approve') && $problem !== null) {
                throw new BusinessRuleViolation($problem.' A current one is required to approve this account.');
            }

            // Without the requirement the account can be approved, but a bad certificate still makes no order tax-free.
            if ($certificate && $problem === null && ($certificateExpiry || $certificate->status !== DocumentStatus::Accepted)) {
                $this->markAccepted($certificate, $actor, $certificateExpiry);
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
        $this->decide($application->company, function () use ($application, $actor, $note) {
            $this->assertOpen($application->refresh());
            $application->update(['status' => ApplicationStatus::InfoRequested, 'decision_note' => $note, 'decided_by' => $actor->id]);
            $application->company->update(['status' => CompanyStatus::InfoRequested]);
        });

        Audit::log('application.document_requested', $application->company, ['note' => $note]);
        Mailer::documentRequested($application, $note);
    }

    public function decline(AccountApplication $application, User $actor, string $note): void
    {
        $this->decide($application->company, function () use ($application, $actor, $note) {
            $this->assertOpen($application->refresh());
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
        $this->decide($company, function () use ($company) {
            if ($company->status !== CompanyStatus::InfoRequested) {
                return;
            }
            $company->update(['status' => CompanyStatus::Pending]);
            $company->applications()->where('status', ApplicationStatus::InfoRequested)->update(['status' => ApplicationStatus::Pending]);
        });
    }

    /** A certificate that an approved store sent later, for example because the old one expires. */
    public function acceptCertificate(BusinessDocument $certificate, User $actor, ?string $expiry): void
    {
        $this->decide($certificate->company, function () use ($certificate, $actor, $expiry) {
            $this->assertRenewal($certificate->refresh());
            $problem = $this->certificateProblem($certificate, $expiry);
            if ($problem !== null) {
                throw new BusinessRuleViolation($problem.' Ask the store for a current one.');
            }
            $this->markAccepted($certificate, $actor, $expiry);
        });
        Audit::log('certificate.accepted', $certificate->company, ['document' => $certificate->id, 'expires_at' => $certificate->expires_at?->toDateString()]);
        Mailer::certificateAccepted($certificate->company);
    }

    public function rejectCertificate(BusinessDocument $certificate, User $actor, string $note): void
    {
        $this->decide($certificate->company, function () use ($certificate, $actor) {
            $this->assertRenewal($certificate->refresh());
            $certificate->update(['status' => DocumentStatus::Rejected, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
        });
        Audit::log('certificate.rejected', $certificate->company, ['document' => $certificate->id, 'note' => $note]);
        Mailer::certificateRejected($certificate->company, $note);
    }

    public function hold(Company $company, User $actor, ?string $reason): void
    {
        $this->decide($company, function () use ($company, $reason) {
            if ($company->status !== CompanyStatus::Approved) {
                throw new BusinessRuleViolation('Only approved accounts can be put on hold.');
            }
            $company->update(['status' => CompanyStatus::OnHold, 'hold_reason' => $reason]);
        });
        Audit::log('company.hold', $company, ['reason' => $reason]);
    }

    public function reactivate(Company $company, User $actor): void
    {
        $this->decide($company, function () use ($company) {
            if ($company->status !== CompanyStatus::OnHold) {
                throw new BusinessRuleViolation('This account is not on hold.');
            }
            $company->update(['status' => CompanyStatus::Approved, 'hold_reason' => null]);
        });
        Audit::log('company.reactivated', $company);
    }

    /**
     * Locking the store is the first thing in the transaction: MySQL shows a transaction the data as it was at its first
     * ordinary read.
     *
     * @param  Closure(): void  $decision
     */
    private function decide(Company $company, Closure $decision): void
    {
        DB::transaction(function () use ($company, $decision) {
            Company::query()->lockForUpdate()->findOrFail($company->id);
            $company->refresh();
            $decision();
        });
    }

    /** Why a certificate cannot be accepted, or null when it can. $expiry is the date the admin read from the file. */
    private function certificateProblem(?BusinessDocument $certificate, ?string $expiry): ?string
    {
        if ($certificate === null) {
            return 'This store has no resale certificate.';
        }
        if ($certificate->status === DocumentStatus::Rejected) {
            return 'The latest resale certificate was rejected.';
        }
        $expires = $expiry ? Carbon::parse($expiry)->startOfDay() : $certificate->expires_at;
        if ($certificate->status === DocumentStatus::Expired || ($expires !== null && $expires->lt(now()->startOfDay()))) {
            return 'The resale certificate has expired.';
        }

        return null;
    }

    private function markAccepted(BusinessDocument $certificate, User $actor, ?string $expiry): void
    {
        $certificate->update(['status' => DocumentStatus::Accepted, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]
            + ($expiry ? ['expires_at' => $expiry] : []));
    }

    /** During an application the certificate is decided together with the account. */
    private function assertRenewal(BusinessDocument $certificate): void
    {
        if ($certificate->status !== DocumentStatus::PendingReview) {
            throw new BusinessRuleViolation('This certificate was already reviewed.');
        }
        if (! in_array($certificate->company->status, [CompanyStatus::Approved, CompanyStatus::OnHold], true)) {
            throw new BusinessRuleViolation('Review this certificate together with the application.');
        }
    }

    private function assertOpen(AccountApplication $application): void
    {
        if (! $application->status->isOpen()) {
            throw new BusinessRuleViolation('This application was already decided.');
        }
    }
}
