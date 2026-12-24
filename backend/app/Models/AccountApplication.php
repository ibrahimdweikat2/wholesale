<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property ApplicationStatus $status
 * @property array<string, bool>|null $checklist
 * @property string|null $decision_note
 * @property Carbon $submitted_at
 * @property Carbon|null $decided_at
 * @property-read Company $company
 */
class AccountApplication extends Model
{
    use OwnedByCompany;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'checklist' => 'array',
            'decided_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
