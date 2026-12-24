<?php

namespace App\Models;

use App\Enums\BusinessType;
use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Billable;

/**
 * @property int $id
 * @property string $legal_name
 * @property string $display_name
 * @property BusinessType $business_type
 * @property string|null $website
 * @property string|null $ein
 * @property string|null $ein_last4
 * @property string|null $phone
 * @property CompanyStatus $status
 * @property Carbon|null $approved_at
 * @property string|null $hold_reason
 * @property string|null $private_note
 * @property-read string|null $orders_max_placed_at  with withMax('orders', 'placed_at')
 */
class Company extends Model
{
    use Billable, OwnedByCompany;

    /** The store itself. */
    protected static function companyColumn(): string
    {
        return 'id';
    }

    protected $guarded = [];

    protected $hidden = ['ein'];

    protected function casts(): array
    {
        return [
            'business_type' => BusinessType::class,
            'status' => CompanyStatus::class,
            'ein' => 'encrypted',
            'approved_at' => 'datetime',
            'trial_ends_at' => 'datetime',
        ];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasOne<User, $this> */
    public function owner(): HasOne
    {
        // More than one person can have every right; the first one opened the account.
        return $this->hasOne(User::class)->where('company_role', 'owner')->orderBy('id');
    }

    /** @return HasMany<AccountApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(AccountApplication::class);
    }

    /** @return HasOne<AccountApplication, $this> */
    public function latestApplication(): HasOne
    {
        return $this->hasOne(AccountApplication::class)->latestOfMany();
    }

    /** @return HasMany<BusinessDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(BusinessDocument::class);
    }

    /** @return HasMany<Address, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** The latest accepted resale certificate that has not expired. */
    public function currentCertificate(): ?BusinessDocument
    {
        // Admin → Customers loads the documents of all stores at once.
        if ($this->relationLoaded('documents')) {
            return $this->documents->filter(fn (BusinessDocument $d) => $d->type === 'resale_certificate' && $d->isCurrent())->sortByDesc('id')->first();
        }

        return $this->documents()
            ->where('type', 'resale_certificate')
            ->where('status', DocumentStatus::Accepted)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhereDate('expires_at', '>=', now()->toDateString()))
            ->latest('id')
            ->first();
    }

    /** The newest certificate in any status. */
    public function latestCertificate(): ?BusinessDocument
    {
        return $this->documents()->where('type', 'resale_certificate')->latest('id')->first();
    }

    /**
     * Certificates an approved store sent after its application, for example a renewal (Admin → Customers).
     *
     * @return HasMany<BusinessDocument, $this>
     */
    public function certificatesToReview(): HasMany
    {
        return $this->hasMany(BusinessDocument::class)
            ->where('type', 'resale_certificate')
            ->where('status', DocumentStatus::PendingReview);
    }

    /**
     * Stores whose accepted certificate has ended and that have no other valid one.
     *
     * @param  Builder<Company>  $query
     */
    public function scopeWithEndedCertificate(Builder $query): void
    {
        $certificates = fn ($q) => $q->where('type', 'resale_certificate');
        $query->whereHas('documents', fn ($q) => $certificates($q)->whereIn('status', [DocumentStatus::Accepted, DocumentStatus::Expired]))
            ->whereDoesntHave('documents', fn ($q) => $certificates($q)->where('status', DocumentStatus::Accepted)
                ->where(fn ($d) => $d->whereNull('expires_at')->orWhereDate('expires_at', '>=', now()->toDateString())));
    }

    public function isTaxExempt(): bool
    {
        return $this->currentCertificate() !== null;
    }

    /** We accepted a certificate of this store once, also when it has ended by now. */
    public function hadCertificate(): bool
    {
        $was = [DocumentStatus::Accepted, DocumentStatus::Expired];

        return $this->relationLoaded('documents')
            ? $this->documents->contains(fn (BusinessDocument $d) => $d->type === 'resale_certificate' && in_array($d->status, $was, true))
            : $this->documents()->where('type', 'resale_certificate')->whereIn('status', $was)->exists();
    }

    /** Customer list status (derived): active, expiring or hold. */
    public function customerStatus(): string
    {
        if ($this->status === CompanyStatus::OnHold) {
            return 'hold';
        }

        // A store that never had a certificate is simply active: it is optional.
        $cert = $this->currentCertificate();
        $expiring = $cert !== null
            ? $cert->expires_at !== null && $cert->expires_at->lte(now()->addDays(60))
            : $this->hadCertificate();
        if ($expiring) {
            return 'expiring';
        }

        return 'active';
    }

    public function initial(): string
    {
        return mb_strtoupper(mb_substr($this->display_name, 0, 1));
    }

    public function spentCents(): int
    {
        return (int) $this->orders()->bought()->sum('total_cents');
    }

    public function stripeName(): ?string
    {
        return $this->display_name;
    }

    public function stripeEmail(): ?string
    {
        return $this->owner?->email;
    }
}
