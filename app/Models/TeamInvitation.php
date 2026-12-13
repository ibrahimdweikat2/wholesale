<?php

namespace App\Models;

use App\Enums\AdminScope;
use App\Enums\CompanyRole;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $email
 * @property string|null $name
 * @property int|null $company_id
 * @property Role $role
 * @property CompanyRole|null $company_role
 * @property AdminScope|null $admin_scope
 */
class TeamInvitation extends Model
{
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

    public static function findByToken(string $token): ?self
    {
        return self::where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->first();
    }
}
