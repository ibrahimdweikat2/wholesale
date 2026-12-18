<?php

namespace App\Http\Controllers\Auth;

use App\Enums\ApplicationStatus;
use App\Enums\BusinessType;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Notifications\Mailer;
use App\Rules\PersonName;
use App\Support\Settings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * "Apply for a wholesale account" replaces self-registration (docs/01 §3.2).
 * The owner of a declined store sends a new application from the same screen, signed in to the same account (docs/05 §8.3).
 */
class ApplyController extends Controller
{
    private const EIN = 'regex:/^\d{2}-?\d{7}$/';

    private const MESSAGES = [
        'ein.regex' => 'Enter the EIN as 12-3456789.',
        'attest.accepted' => 'Please confirm you buy for resale.',
        'certificate.required' => 'Upload your state resale certificate.',
        'email.unique' => 'This email already has an account. Sign in with it; if your application was declined, you can apply again from your account page.',
    ];

    public function create(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        return $this->page([
            'reapply' => $user ? $this->lastApplication($user) : null,
            'businessTypes' => BusinessType::options(),
            'states' => CheckoutController::states(),
            'approvalSla' => Settings::get('store.approval_sla'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User|null $applicant */
        $applicant = $request->user();
        if ($applicant) {
            return $this->reapply($request, $applicant);
        }

        $data = $request->validate([
            ...$this->storeRules(),
            'ein' => ['required', 'string', self::EIN],
            'name' => ['required', 'string', 'max:120', new PersonName],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', Password::defaults(), 'min:8'],
        ], self::MESSAGES);

        $user = DB::transaction(function () use ($data, $request) {
            $company = Company::create($this->storeDetails($data) + ['status' => CompanyStatus::Pending]);

            $user = User::create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'password' => $data['password'],
                'role' => Role::Buyer,
                'company_id' => $company->id,
                'company_role' => CompanyRole::Owner,
            ]);

            $company->addresses()->create(['label' => 'Store', 'is_default' => true, 'is_storefront' => true] + $this->storeAddress($data));
            $this->submit($company, $user, $request->file('certificate'), $data['state']);

            return $user;
        });

        event(new Registered($user));
        Mailer::applicationReceived($user->company);
        Auth::login($user);

        return $this->goTo('/account');
    }

    /** A declined store applies again: same account and company, corrected details, a new certificate and a new application. */
    private function reapply(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            ...$this->storeRules(),
            // Left empty, the EIN on file stays.
            'ein' => ['nullable', 'string', self::EIN],
        ], self::MESSAGES);

        $company = DB::transaction(function () use ($data, $request, $user) {
            $company = Company::query()->lockForUpdate()->findOrFail($user->company_id);
            if ($company->status !== CompanyStatus::Declined) {
                throw new BusinessRuleViolation('We already have your new application.');
            }

            $company->update($this->storeDetails($data) + ['status' => CompanyStatus::Pending]);
            $company->addresses()->updateOrCreate(['is_storefront' => true], ['line2' => null] + $this->storeAddress($data));
            $this->submit($company, $user, $request->file('certificate'), $data['state']);

            return $company;
        });

        Mailer::applicationReceived($company);

        return $this->goTo('/account');
    }

    private function submit(Company $company, User $user, UploadedFile $certificate, string $state): void
    {
        $company->documents()->create([
            'type' => 'resale_certificate',
            'disk' => 'local',
            'path' => $certificate->store('certificates/'.$company->id, 'local'),
            'original_name' => $certificate->getClientOriginalName(),
            'mime' => (string) $certificate->getMimeType(),
            'size_bytes' => (int) $certificate->getSize(),
            'issuing_state' => $state,
            'status' => DocumentStatus::PendingReview,
        ]);
        $company->applications()->create([
            'submitted_by' => $user->id,
            'status' => ApplicationStatus::Pending,
            'submitted_at' => now(),
        ]);
    }

    /** @return array<string, list<mixed>> */
    private function storeRules(): array
    {
        return [
            'store_name' => ['required', 'string', 'max:120'],
            'business_type' => ['required', Rule::enum(BusinessType::class)],
            'website' => ['nullable', 'string', 'max:200'],
            'certificate' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,heic', 'max:10240'],
            'line1' => ['required', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(CheckoutController::states())],
            'zip' => ['required', 'string', 'regex:/^\d{5}(-\d{4})?$/'],
            'phone' => ['nullable', 'string', 'max:40'],
            'attest' => ['accepted'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function storeDetails(array $data): array
    {
        $details = [
            'legal_name' => $data['store_name'],
            'display_name' => $data['store_name'],
            'business_type' => $data['business_type'],
            'website' => $data['website'] ?? null,
            'phone' => $data['phone'] ?? null,
        ];
        if (filled($data['ein'] ?? null)) {
            $ein = (string) preg_replace('/\D/', '', $data['ein']);
            $details += ['ein' => substr($ein, 0, 2).'-'.substr($ein, 2), 'ein_last4' => substr($ein, -4)];
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function storeAddress(array $data): array
    {
        return [
            'recipient' => $data['store_name'],
            'line1' => $data['line1'],
            'city' => $data['city'],
            'state' => $data['state'],
            'zip' => $data['zip'],
            'phone' => $data['phone'] ?? null,
        ];
    }

    /** @return array<string, string|null> What the form starts with when a declined store applies again. */
    private function lastApplication(User $user): array
    {
        $company = $user->company()->firstOrFail();
        $store = $company->addresses()->where('is_storefront', true)->first() ?? $company->addresses()->first();

        return [
            'store_name' => $company->display_name,
            'business_type' => $company->business_type->value,
            'website' => $company->website,
            'ein_last4' => $company->ein_last4,
            'line1' => $store?->line1,
            'city' => $store?->city,
            'state' => $store?->state,
            'zip' => $store?->zip,
            'phone' => $company->phone,
            'note' => $company->latestApplication?->decision_note,
        ];
    }
}
