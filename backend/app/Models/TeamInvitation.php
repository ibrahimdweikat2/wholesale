<?php

namespace App\Models;

use App\Enums\AdminScope;
use App\Enums\CompanyRole;
use App\Enums\Role;
use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * @property int $id
 * @property string $email
 * @property string|null $name
 * @property int|null $company_id
 * @property Role $role
 * @property CompanyRole|null $company_role
 * @property AdminScope|null $admin_scope
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property-read Company|null $company
 */
class TeamInvitation extends Model
{
    use OwnedByCompany;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'company_role' => CompanyRole::class,
            'admin_scope' => AdminScope::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Nobody uses this email yet. A buyer who was removed from a store keeps an account without a store
     * (their old orders name them), so they count as free and can be invited again.
     */
    public static function freeEmail(): Unique
    {
        return Rule::unique('users', 'email')->where(fn ($q) => $q->whereNotNull('company_id')->orWhere('role', '!=', Role::Buyer->value));
    }

    /**
     * Saves an invitation that is open for 7 days.
     *
     * @param  array<string, mixed>  $data
     * @return string the token for the link in the email; only its hash is stored
     */
    public static function issue(array $data): string
    {
        $token = Str::random(48);
        self::create($data + ['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);

        return $token;
    }

    public static function findByToken(string $token): ?self
    {
        return self::open()->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * Not used yet, and not older than its 7 days.
     *
     * @param  Builder<TeamInvitation>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }
}
