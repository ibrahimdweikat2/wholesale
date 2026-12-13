<?php

namespace App\Domain\Pricing;

use App\Models\Company;
use App\Models\TaxRate;
use App\Support\Settings;

/** Sales tax: zero with a current resale certificate, otherwise the state rate if enabled (docs/05 §6). */
final class Tax
{
    /** @return array{exempt: bool, rate_bp: int, cents: int} */
    public static function quote(Company $company, int $subtotalCents, ?string $state): array
    {
        if ($company->isTaxExempt()) {
            return ['exempt' => true, 'rate_bp' => 0, 'cents' => 0];
        }

        if (! Settings::get('tax.charge_tax_without_certificate')) {
            return ['exempt' => false, 'rate_bp' => 0, 'cents' => 0];
        }

        $state = strtoupper((string) ($state ?: Settings::get('store.warehouse_state')));
        $rate = (int) (TaxRate::where('state', $state)->value('rate_bp') ?? 0);

        return ['exempt' => false, 'rate_bp' => $rate, 'cents' => (int) round($subtotalCents * $rate / 10000)];
    }
}
