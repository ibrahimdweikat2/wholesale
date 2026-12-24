<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property string|null $label
 * @property string $recipient
 * @property string $line1
 * @property string|null $line2
 * @property string $city
 * @property string $state
 * @property string $zip
 * @property string|null $phone
 * @property bool $is_default
 * @property bool $is_storefront
 */
class Address extends Model
{
    use OwnedByCompany;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_storefront' => 'boolean'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        return [
            'recipient' => $this->recipient,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'city' => $this->city,
            'state' => $this->state,
            'zip' => $this->zip,
            'phone' => $this->phone,
        ];
    }

    public function oneLine(): string
    {
        return $this->line1.($this->line2 ? ', '.$this->line2 : '').', '.$this->city.', '.$this->state.' '.$this->zip;
    }
}
