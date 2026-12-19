<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\AccountApplication;
use App\Services\ApplicationReview;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tab = $this->queryText($request, 'tab', 'pending');
        $tabs = ['pending' => ApplicationStatus::Pending, 'info' => ApplicationStatus::InfoRequested, 'approved' => ApplicationStatus::Approved, 'declined' => ApplicationStatus::Declined];
        $status = $tabs[$tab] ?? ApplicationStatus::Pending;

        $list = AccountApplication::with('company')->where('status', $status)->latest('submitted_at')->take(100)->get();
        $selectedId = (int) $this->queryText($request, 'selected', (string) $list->first()?->id);
        $selected = $selectedId ? AccountApplication::with(['company.owner', 'company.addresses', 'submitter'])->find($selectedId) : null;
        $counts = AccountApplication::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return $this->page([
            'tab' => $tab,
            'tabs' => collect($tabs)->map(fn (ApplicationStatus $s, $id) => ['id' => $id, 'name' => $s->label(), 'count' => (int) ($counts[$s->value] ?? 0)])->values(),
            'list' => $list->map(function (AccountApplication $a) {
                $cert = $a->company->latestCertificate();

                return [
                    'id' => $a->id,
                    'initial' => $a->company->initial(),
                    'name' => $a->company->display_name,
                    'type' => $a->company->business_type->label(),
                    'sent' => $a->submitted_at->format('M j'),
                    'hasCert' => $cert !== null,
                ];
            }),
            'selected' => $selected ? $this->detail($selected) : null,
            'certificateRequired' => (bool) Settings::get('tax.require_certificate_to_approve'),
        ]);
    }

    /** @return array<string, mixed> */
    private function detail(AccountApplication $a): array
    {
        $company = $a->company;
        $store = $company->addresses->firstWhere('is_storefront', true) ?? $company->addresses->first();
        $cert = $company->latestCertificate();

        return [
            'id' => $a->id,
            'initial' => $company->initial(),
            'name' => $company->display_name,
            'type' => $company->business_type->label(),
            'sent' => $a->submitted_at->format('M j'),
            'state' => $a->status->label(),
            'stateColor' => $a->status->color(),
            'open' => $a->status->isOpen(),
            'contact' => ['name' => $company->owner->name ?? $a->submitter?->name, 'email' => $company->owner->email ?? $a->submitter?->email, 'phone' => $company->phone],
            'ein' => $company->ein,
            'address' => $store ? ['line1' => $store->line1, 'line2' => $store->city.', '.$store->state.' '.$store->zip] : null,
            'website' => $company->website,
            'certificate' => $cert ? [
                'name' => $cert->original_name,
                'status' => $cert->status->label(),
                'expires' => $cert->expires_at?->toDateString(),
                'url' => $cert->signedUrl(),
                'state' => $cert->issuing_state,
            ] : null,
            'checklist' => $a->checklist ?? ['ein_matches' => false, 'certificate_valid' => false, 'storefront_address' => false],
            'note' => $a->decision_note,
        ];
    }

    public function approve(Request $request, AccountApplication $application, ApplicationReview $review): JsonResponse
    {
        $data = $request->validate([
            'checklist' => ['nullable', 'array'],
            'checklist.*' => ['boolean'],
            'certificate_expires' => ['nullable', 'date'],
        ]);

        try {
            $review->approve($application, $request->user(), $data['checklist'] ?? [], $data['certificate_expires'] ?? null);
            $this->toast($application->company->display_name.' approved. A welcome email was sent.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }

    public function requestDocument(Request $request, AccountApplication $application, ApplicationReview $review): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        try {
            $review->requestDocument($application, $request->user(), $data['note'] ?? null);
            $this->toast('We emailed '.$application->company->display_name.' to upload a document.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }

    public function decline(Request $request, AccountApplication $application, ApplicationReview $review): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Write the reason the store will receive.']);

        try {
            $review->decline($application, $request->user(), $data['note']);
            $this->toast($application->company->display_name.' was declined.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }
}
