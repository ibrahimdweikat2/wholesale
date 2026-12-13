<?php

namespace App\Http\Controllers\Auth;

use App\Enums\ApplicationStatus;
use App\Enums\BusinessType;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Notifications\Mailer;
use App\Support\Settings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** "Apply for a wholesale account" replaces self-registration (docs/01 §3.2). */
class ApplyController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/apply', [
            'businessTypes' => BusinessType::options(),
            'states' => CheckoutController::states(),
            'approvalSla' => Settings::get('store.approval_sla'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:120'],
            'business_type' => ['required', Rule::enum(BusinessType::class)],
            'website' => ['nullable', 'string', 'max:200'],
            'ein' => ['required', 'string', 'regex:/^\d{2}-?\d{7}$/'],
            'certificate' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,heic', 'max:10240'],
            'line1' => ['required', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(CheckoutController::states())],
            'zip' => ['required', 'string', 'regex:/^\d{5}(-\d{4})?$/'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', Password::defaults(), 'min:8'],
            'attest' => ['accepted'],
        ], [
            'ein.regex' => 'Enter the EIN as 12-3456789.',
            'attest.accepted' => 'Please confirm you buy for resale.',
            'certificate.required' => 'Upload your state resale certificate.',
        ]);

        $user = DB::transaction(function () use ($data, $request) {
            $ein = preg_replace('/\D/', '', $data['ein']);
            $company = Company::create([
                'legal_name' => $data['store_name'],
                'display_name' => $data['store_name'],
                'business_type' => $data['business_type'],
                'website' => $data['website'] ?? null,
                'ein' => substr($ein, 0, 2).'-'.substr($ein, 2),
                'ein_last4' => substr($ein, -4),
                'phone' => $data['phone'] ?? null,
                'status' => CompanyStatus::Pending,
            ]);

            $user = User::create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'password' => $data['password'],
                'role' => Role::Buyer,
                'company_id' => $company->id,
                'company_role' => CompanyRole::Owner,
            ]);

            $company->addresses()->create([
                'label' => 'Store',
                'recipient' => $data['store_name'],
                'line1' => $data['line1'],
                'city' => $data['city'],
                'state' => $data['state'],
                'zip' => $data['zip'],
                'phone' => $data['phone'] ?? null,
                'is_default' => true,
                'is_storefront' => true,
            ]);

            $file = $request->file('certificate');
            $path = $file->store('certificates/'.$company->id, 'local');
            $company->documents()->create([
                'type' => 'resale_certificate',
                'disk' => 'local',
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime' => (string) $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'issuing_state' => $data['state'],
                'status' => DocumentStatus::PendingReview,
            ]);

            $company->applications()->create([
                'submitted_by' => $user->id,
                'status' => ApplicationStatus::Pending,
                'submitted_at' => now(),
            ]);

            return $user;
        });

        event(new Registered($user));
        Mailer::applicationReceived($user->company);
        Auth::login($user);

        return redirect('/account');
    }
}
