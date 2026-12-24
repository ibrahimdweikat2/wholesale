<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\AccountApplication;
use App\Services\ApplicationReview;
use App\Support\BusinessCalendar;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicationController extends Controller
{
    private const TABS = ['pending' => 'Waiting for you', 'info' => 'We asked a question', 'approved' => 'Approved', 'declined' => 'Refused'];

    public function index(Request $request): JsonResponse
    {
        $tab = $this->queryText($request, 'tab', 'pending');
        $tabs = ['pending' => ApplicationStatus::Pending, 'info' => ApplicationStatus::InfoRequested, 'approved' => ApplicationStatus::Approved, 'declined' => ApplicationStatus::Declined];
        $status = $tabs[$tab] ?? ApplicationStatus::Pending;

        $list = AccountApplication::with(['company.addresses', 'company.documents'])->where('status', $status)
            // The store that waits the longest is answered first.
            ->when($status->isOpen(), fn ($q) => $q->oldest('submitted_at'), fn ($q) => $q->latest('submitted_at'))->take(100)->get();
        $today = BusinessCalendar::local(now())->startOfDay();
        $selectedId = (int) $this->queryText($request, 'selected');
        $selected = $selectedId ? AccountApplication::with(['company.owner', 'company.addresses', 'submitter'])->find($selectedId) : null;
        $counts = AccountApplication::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return $this->page([
            'tab' => $tab,
            'tabs' => collect($tabs)->map(fn (ApplicationStatus $s, $id) => ['id' => $id, 'name' => self::TABS[$id], 'count' => (int) ($counts[$s->value] ?? 0)])->values(),
            'list' => $list->map(function (AccountApplication $a) use ($today) {
                $store = $a->company->addresses->firstWhere('is_storefront', true) ?? $a->company->addresses->first();

                return [
                    'id' => $a->id,
                    'initial' => $a->company->initial(),
                    'name' => $a->company->display_name,
                    'type' => $a->company->business_type->label(),
                    'where' => $store ? $store->city.', '.$store->state : '',
                    'sent' => $this->day($a, $today),
                    'late' => $a->status === ApplicationStatus::Pending && BusinessCalendar::local($a->submitted_at)->lt($today),
                    'ein' => $a->status->isOpen() ? $a->company->ein : ($a->company->ein_last4 ? '••-•••'.$a->company->ein_last4 : null),
                    'hasCert' => $a->company->documents->contains('type', 'resale_certificate'),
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
            'sent' => BusinessCalendar::local($a->submitted_at)->format('l, F j \\a\\t g:i A'),
            'late' => $a->status === ApplicationStatus::Pending && BusinessCalendar::local($a->submitted_at)->lt(BusinessCalendar::local(now())->startOfDay()),
            'state' => $a->status->value,
            'decided' => $a->decided_at ? BusinessCalendar::local($a->decided_at)->format('F j') : null,
            'companyId' => $company->status->seesPrices() ? $company->id : null,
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

    /** "Today", "Yesterday" or "Dec 21". */
    private function day(AccountApplication $a, CarbonImmutable $today): string
    {
        $day = BusinessCalendar::local($a->submitted_at)->startOfDay();

        return match (true) {
            $day->gte($today) => 'Today',
            $day->gte($today->subDay()) => 'Yesterday',
            default => $day->format('M j'),
        };
    }

    public function approve(Request $request, AccountApplication $application, ApplicationReview $review): JsonResponse
    {
        $data = $request->validate([
            'checklist' => ['nullable', 'array'],
            'checklist.*' => ['boolean'],
            'certificate_expires' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
        ]);

        try {
            $review->approve($application, $request->user(), $data['checklist'] ?? [], $data['certificate_expires'] ?? null);
            $this->toast($application->company->display_name.' can order now. We sent a welcome email.');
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
            $this->toast('We emailed '.$application->company->display_name.'. We tell you when they answer.');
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
            $this->toast($application->company->display_name.' was refused. We told them why by email.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }
}
