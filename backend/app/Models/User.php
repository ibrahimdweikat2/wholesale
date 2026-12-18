<?php

namespace App\Models;

use App\Enums\AdminScope;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\Role;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property Role $role
 * @property AdminScope|null $admin_scope
 * @property int|null $company_id
 * @property CompanyRole|null $company_role
 * @property Carbon|null $last_login_at
 * @property-read Company|null $company
 */
#[Fillable(['name', 'email', 'password', 'role', 'admin_scope', 'company_id', 'company_role', 'email_verified_at', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** @var array<string, mixed> */
    protected $attributes = ['role' => 'buyer'];

    /** Through the queue: a mail problem must not make applying or signing up fail. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailQueued);
    }

    /** Through the queue, like every other email of the shop. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordQueued($token));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'admin_scope' => AdminScope::class,
            'company_role' => CompanyRole::class,
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasOne<Cart, $this> */
    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function isBuyer(): bool
    {
        return $this->role === Role::Buyer;
    }

    /** A buyer who was removed from their store's team. */
    public function hasNoStore(): bool
    {
        return $this->isBuyer() && $this->company_id === null;
    }

    /** The owner of a declined store can send a new application (docs/05 §8.3). */
    public function canReapply(): bool
    {
        return $this->isCompanyOwner() && $this->company?->status === CompanyStatus::Declined;
    }

    public function isStaff(): bool
    {
        return in_array($this->role, [Role::Admin, Role::SuperAdmin], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    public function isPackingOnly(): bool
    {
        return $this->role === Role::Admin && $this->admin_scope === AdminScope::Packing;
    }

    /** Full admin rights (not limited to packing). */
    public function isFullAdmin(): bool
    {
        return $this->isSuperAdmin() || ($this->role === Role::Admin && $this->admin_scope === null);
    }

    public function isCompanyOwner(): bool
    {
        return $this->isBuyer() && $this->company_role === CompanyRole::Owner;
    }

    /** Invitations go to any address, so only a checked store sends them: approved, with a verified owner. */
    public function canInvite(): bool
    {
        return $this->isCompanyOwner() && $this->canOrder();
    }

    public function canSeePrices(): bool
    {
        if ($this->isStaff()) {
            return true;
        }

        return $this->isBuyer() && (bool) $this->company?->status->seesPrices();
    }

    public function canOrder(): bool
    {
        return $this->isBuyer()
            && $this->hasVerifiedEmail()
            && $this->company?->status === CompanyStatus::Approved;
    }

    public function roleLabel(): string
    {
        if ($this->isPackingOnly()) {
            return 'Admin · packing only';
        }

        return $this->role->label();
    }
}
