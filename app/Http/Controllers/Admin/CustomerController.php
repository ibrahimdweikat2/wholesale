<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\ApplicationReview;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    private const STATUS = [
        'active' => ['Active', '#CDEFE3'],
        'expiring' => ['Certificate expiring', '#F6EBB5'],
        'hold' => ['On hold', '#FCDCC5'],
    ];

    public function index(Request $request): Response
    {
        $filter = (string) $request->query('status', 'all');
        $q = trim((string) $request->query('q', ''));

        $companies = Company::query()
            ->whereIn('status', [CompanyStatus::Approved, CompanyStatus::OnHold])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('display_name', 'like', '%'.$q.'%')
                ->orWhereHas('addresses', fn ($a) => $a->where('state', strtoupper($q))->orWhere('city', 'like', '%'.$q.'%'))))
            ->withCount('orders')
            ->withMax('orders', 'placed_at')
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
                'last' => $c->orders_max_placed_at ? Carbon::parse($c->orders_max_placed_at)->format('M j') : '—',
                'statusKey' => $status,
                'status' => self::STATUS[$status][0],
                'color' => self::STATUS[$status][1],
            ];
        });

        $counts = $rows->countBy('statusKey');
        $visible = $filter === 'all' ? $rows : $rows->where('statusKey', $filter)->values();
        $selectedId = (int) $request->query('selected', $visible->first()['id'] ?? 0);
        $selected = $selectedId ? Company::with(['owner', 'addresses', 'orders'])->find($selectedId) : null;

        return Inertia::render('admin/customers', [
            'filters' => collect(['all' => 'All', 'active' => 'Active', 'expiring' => 'Certificate expiring', 'hold' => 'On hold'])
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
            'since' => $c->approved_at?->format('M Y') ?? $c->created_at->format('M Y'),
            'status' => self::STATUS[$status][0],
            'color' => self::STATUS[$status][1],
            'onHold' => $c->status === CompanyStatus::OnHold,
            'holdReason' => $c->hold_reason,
            'orders' => $c->orders->count(),
            'spent' => Money::format($c->spentCents()),
            'pay' => $usual ?? '—',
            'cert' => $cert ? ($cert->isCurrent() ? 'Expires '.($cert->expires_at?->format('M Y') ?? '—') : $cert->status->label()) : 'Missing',
            'certUrl' => $cert?->signedUrl(),
            'owner' => $c->owner?->name,
            'email' => $c->owner?->email,
            'phone' => $c->phone,
            'address' => $store?->oneLine(),
            'note' => $c->private_note,
            'ein' => $c->ein_last4 ? '••-•••'.$c->ein_last4 : null,
        ];
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate(['private_note' => ['nullable', 'string', 'max:2000']]);
        $company->update($data);
        Audit::log('company.note_updated', $company);
        $this->toast('Note saved.');

        return back();
    }

    public function hold(Request $request, Company $company, ApplicationReview $review): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        try {
            $review->hold($company, $request->user(), $data['reason'] ?? null);
            $this->toast($company->display_name.' is on hold. They can sign in but cannot order.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return back();
    }

    public function reactivate(Request $request, Company $company, ApplicationReview $review): RedirectResponse
    {
        try {
            $review->reactivate($company, $request->user());
            $this->toast($company->display_name.' can order again.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return back();
    }
}
