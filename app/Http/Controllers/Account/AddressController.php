<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AddressController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('account/addresses', [
            'addresses' => $user->company->addresses()->orderByDesc('is_default')->orderBy('id')->get()
                ->map(fn (Address $a) => $a->only(['id', 'label', 'recipient', 'line1', 'line2', 'city', 'state', 'zip', 'phone', 'is_default'])),
            'states' => CheckoutController::states(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $this->validated($request);
        $company = $user->company;

        if (($data['is_default'] ?? false) || ! $company->addresses()->exists()) {
            $company->addresses()->update(['is_default' => false]);
            $data['is_default'] = true;
        }
        $address = $company->addresses()->create($data);
        $this->toast('Address saved.');

        return back()->with('newAddressId', $address->id);
    }

    public function update(Request $request, Address $address): RedirectResponse
    {
        abort_unless($address->company_id === $request->user()->company_id, 404);
        $data = $this->validated($request);
        if ($data['is_default'] ?? false) {
            $address->company->addresses()->update(['is_default' => false]);
        }
        $address->update($data);
        $this->toast('Address updated.');

        return back();
    }

    public function destroy(Request $request, Address $address): RedirectResponse
    {
        abort_unless($address->company_id === $request->user()->company_id, 404);
        $address->delete();
        $this->toast('Address removed.');

        return back();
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
