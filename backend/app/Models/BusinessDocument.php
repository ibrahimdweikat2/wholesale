<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property int $company_id
 * @property string $type
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property Carbon|null $expires_at
 * @property DocumentStatus $status
 * @property-read Company $company
 */
class BusinessDocument extends Model
{
    use OwnedByCompany;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'expires_at' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isPastExpiry(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lt(now()->startOfDay());
    }

    public function isCurrent(): bool
    {
        return $this->status === DocumentStatus::Accepted && ! $this->isPastExpiry();
    }

    /** A five-minute signed URL that streams the private file after a policy check. */
    public function signedUrl(): string
    {
        return URL::temporarySignedRoute('documents.file', now()->addMinutes(5), ['document' => $this->id]);
    }

    public function expiryLabel(): string
    {
        return $this->expires_at ? $this->expires_at->format('m/Y') : 'not set';
    }
}
