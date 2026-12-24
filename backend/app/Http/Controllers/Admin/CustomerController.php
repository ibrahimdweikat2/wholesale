<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\BusinessDocument;
use App\Models\Company;
use App\Models\Order;
use App\Notifications\Mailer;
use App\Services\ApplicationReview;
use App\Support\Audit;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filter = $this->queryText($request, 'status', 'all');
        $q = $this->queryText($request, 'q');

        $companies = Company::query()
            ->whereIn('status', [CompanyStatus::Approved, CompanyStatus::OnHold])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('display_name', 'like', '%'.$q.'%')
                ->orWhereHas('addresses', fn ($a) => $a->where('state', strtoupper($q))->orWhere('city', 'like', '%'.$q.'%'))
                ->orWhereHas('users', fn ($u) => $u->where('email', 'like', '%'.$q.'%'))))
            ->withCount('orders')
            ->withMax('orders', 'placed_at')
            ->withCount('certificatesToReview')
            ->with(['addresses', 'documents'])
            ->orderBy('display_name')->get();

        $rows = $companies->map(function (Company $c) {
            $status = $c->customerStatus();
            $store = $c->addresses->firstWhere('is_storefront', true) ?? $c->addresses->first();

            return [
                'id' => $c->id,
                'initial' => $c->initial(),
                'name' => $c->display_name,
                'where' => $store ? $store->city.', '.$store->state : '',
                'type' => $c->business_type->label(),
                'orders' => $c->orders_count,
                'spent' => Money::format($c->spentCents()),
                'last' => $c->orders_max_placed_at ? BusinessCalendar::local(Carbon::parse($c->orders_max_placed_at, 'UTC'))->format('M j, Y') : null,
                'statusKey' => $status,
                'status' => $this->stateWords($c, $status),
                'toReview' => $c->certificates_to_review_count > 0,
            ];
        });

        $counts = $rows->countBy('statusKey');
        $counts['review'] = $rows->where('toReview', true)->count();
        $visible = match ($filter) {
            'all' => $rows,
            'review' => $rows->where('toReview', true)->values(),
            default => $rows->where('statusKey', $filter)->values(),
        };
        $selectedId = (int) $this->queryText($request, 'selected');
        $selected = $selectedId ? Company::with(['owner', 'addresses', 'orders', 'certificatesToReview'])->find($selectedId) : null;

        return $this->page([
            'filters' => collect(['all' => 'All', 'hold' => 'Can’t order', 'expiring' => 'Certificate ends soon', 'review' => 'New certificate to check'])
                ->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'count' => $id === 'all' ? $rows->count() : (int) ($counts[$id] ?? 0)])->values(),
            'status' => $filter,
            'q' => $q,
            'rows' => $visible->values(),
            'selected' => $selected ? $this->detail($selected) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function detail(Company $c): array
    {
        $status = $c->customerStatus();
        $cert = $c->currentCertificate() ?? $c->latestCertificate();
        $store = $c->addresses->firstWhere('is_storefront', true) ?? $c->addresses->first();
        $usual = $c->orders->countBy(fn ($o) => $o->payment_method->label())->sortDesc()->keys()->first();

        return [
            'id' => $c->id,
            'initial' => $c->initial(),
            'name' => $c->display_name,
            'type' => $c->business_type->label(),
            'where' => $store ? $store->city.', '.$store->state : '',
            'since' => ($c->approved_at ?? $c->created_at)->format('F Y'),
            'statusKey' => $status,
            'status' => $this->stateWords($c, $status),
            'onHold' => $c->status === CompanyStatus::OnHold,
            'holdReason' => $c->hold_reason,
            'orders' => $c->orders->count(),
            'spent' => Money::format($c->spentCents()),
            'pay' => $usual,
            'cert' => match (true) {
                $cert === null => 'None. It is optional',
                $cert->status === DocumentStatus::PendingReview => 'Waiting for you to check it',
                $cert->status === DocumentStatus::Rejected => 'Not accepted',
                $cert->isCurrent() => $cert->expires_at ? 'Good until '.$cert->expires_at->format('F j, Y') : 'Valid, with no end date',
                default => 'Ended'.($cert->expires_at ? ' on '.$cert->expires_at->format('F j, Y') : ''),
            },
            'certEnded' => $c->currentCertificate() === null && $c->documents()->where('type', 'resale_certificate')->whereIn('status', [DocumentStatus::Accepted, DocumentStatus::Expired])->exists(),
            'recent' => $c->orders->sortByDesc('placed_at')->take(10)->map(fn (Order $o) => [
                'number' => $o->number,
                'date' => BusinessCalendar::local($o->placed_at)->format('M j, Y'),
                'status' => $o->status->value,
                'statusLabel' => $o->status->buyerLabel(),
                'total' => Money::format($o->total_cents),
            ])->values(),
            'certUrl' => $cert?->signedUrl(),
            'toReview' => $c->certificatesToReview->map(fn (BusinessDocument $d) => [
                'id' => $d->id, 'name' => $d->original_name, 'state' => $d->issuing_state,
                'uploaded' => $d->created_at->format('M j, Y'), 'expires' => $d->expires_at?->toDateString(), 'url' => $d->signedUrl(),
            ])->values(),
            'owner' => $c->owner?->name,
            'email' => $c->owner?->email,
            'phone' => $c->phone,
            'address' => $store?->oneLine(),
            'note' => $c->private_note,
            'ein' => $c->ein_last4 ? '••-•••'.$c->ein_last4 : null,
        ];
    }

    private function stateWords(Company $company, string $status): string
    {
        $ends = $status === 'expiring' ? $company->currentCertificate()?->expires_at : null;

        return match ($status) {
            'hold' => 'Can’t order',
            'expiring' => $ends ? 'Certificate ends '.$ends->format('M j') : 'Certificate has ended',
            default => 'Can order',
        };
    }

    public function askCertificate(Company $company): JsonResponse
    {
        if (Cache::add('certificate-asked:'.$company->id, true, now()->addHours(20))) {
            Mailer::certificateAsked($company);
            Audit::log('company.certificate_asked', $company);
            $this->toast('We emailed '.$company->display_name.' and asked for a new certificate.');
        } else {
            $this->toast('You already asked '.$company->display_name.' today.', 'warning');
        }

        return $this->done();
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate(['private_note' => ['nullable', 'string', 'max:2000']]);
        $company->update($data);
        Audit::log('company.note_updated', $company);
        $this->toast('Note saved.');

        return $this->done();
    }

    public function acceptCertificate(Request $request, BusinessDocument $document, ApplicationReview $review): JsonResponse
    {
        $data = $request->validate(['expires_at' => ['nullable', 'date_format:Y-m-d']]);
        try {
            $review->acceptCertificate($document, $request->user(), $data['expires_at'] ?? null);
            $this->toast('Certificate accepted. '.$document->company->display_name.' buys without sales tax.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }

    public function rejectCertificate(Request $request, BusinessDocument $document, ApplicationReview $review): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Write the reason the store will receive.']);
        try {
            $review->rejectCertificate($document, $request->user(), $data['note']);
            $this->toast('We emailed '.$document->company->display_name.' and asked for a new certificate.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }

    public function hold(Request $request, Company $company, ApplicationReview $review): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        try {
            $review->hold($company, $request->user(), $data['reason'] ?? null);
            $this->toast($company->display_name.' can’t order now. They can still sign in and see their orders.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }

    public function reactivate(Request $request, Company $company, ApplicationReview $review): JsonResponse
    {
        try {
            $review->reactivate($company, $request->user());
            $this->toast($company->display_name.' can order again.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }
}
