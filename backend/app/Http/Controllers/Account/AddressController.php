<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Company;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AddressController extends Controller
{
    private const MAX = 50;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->page([
            'addresses' => $user->company->addresses()->orderByDesc('is_default')->orderBy('id')->get()
                ->map(fn (Address $a) => $a->only(['id', 'label', 'recipient', 'line1', 'line2', 'city', 'state', 'zip', 'phone', 'is_default'])),
            'states' => CheckoutController::states(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $this->validated($request);
        $company = $user->company;

        $address = $this->oneAtATime($company->id, function () use ($company, $data) {
            $count = $company->addresses()->count();
            if ($count >= self::MAX) {
                throw new BusinessRuleViolation('You have '.self::MAX.' addresses. Remove one you no longer use first.');
            }
            if (($data['is_default'] ?? false) || $count === 0) {
                $company->addresses()->update(['is_default' => false]);
                $data['is_default'] = true;
            }

            return $company->addresses()->create($data);
        });
        $this->toast('Address saved.');

        return $this->done(['newAddressId' => $address->id]);
    }

    public function update(Request $request, Address $address): JsonResponse
    {
        abort_unless($address->company_id === $request->user()->company_id, 404);
        $data = $this->validated($request);
        $this->oneAtATime($address->company_id, function () use ($address, $data) {
            if ($data['is_default'] ?? false) {
                Address::where('company_id', $address->company_id)->whereKeyNot($address->id)->update(['is_default' => false]);
            }
            $address->refresh()->update($data);
        });
        $this->toast('Address updated.');

        return $this->done();
    }

    public function destroy(Request $request, Address $address): JsonResponse
    {
        abort_unless($address->company_id === $request->user()->company_id, 404);
        $address->delete();
        $this->toast('Address removed.');

        return $this->done();
    }

    /**
     * Two changes at the same moment would leave a store with two default addresses.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function oneAtATime(int $company, Closure $change): mixed
    {
        return DB::transaction(function () use ($company, $change) {
            Company::query()->lockForUpdate()->findOrFail($company);

            return $change();
        });
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'label' => ['nullable', 'string', 'max:60'],
            'recipient' => ['required', 'string', 'max:120'],
            'line1' => ['required', 'string', 'max:160'],
            'line2' => ['nullable', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(CheckoutController::states())],
            'zip' => ['required', 'string', 'regex:/^\d{5}(-\d{4})?$/'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_default' => ['nullable', 'boolean'],
        ]);
    }
}
