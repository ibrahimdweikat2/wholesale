<?php

namespace App\Domain\Pricing;

use App\Models\Company;
use App\Models\TaxRate;
use App\Support\Settings;

/**
 * Sales tax: zero with a current resale certificate, otherwise the state rate if enabled (docs/05 §6).
 * A state without a rate is "missing", which is not the same as a rate of 0%: the order cannot be placed.
 */
final class Tax
{
    /** @return array{exempt: bool, rate_bp: int, cents: int, missing: string|null} missing = the state that has no rate */
    public static function quote(Company $company, int $subtotalCents, ?string $state): array
    {
        if ($company->isTaxExempt()) {
            return ['exempt' => true, 'rate_bp' => 0, 'cents' => 0, 'missing' => null];
        }

        if (! Settings::get('tax.charge_tax_without_certificate')) {
            return ['exempt' => false, 'rate_bp' => 0, 'cents' => 0, 'missing' => null];
        }

        $state = strtoupper((string) ($state ?: Settings::get('store.warehouse_state')));
        $rate = TaxRate::where('state', $state)->value('rate_bp');
        if ($rate === null) {
            return ['exempt' => false, 'rate_bp' => 0, 'cents' => 0, 'missing' => $state];
        }

        return ['exempt' => false, 'rate_bp' => (int) $rate, 'cents' => (int) round($subtotalCents * (int) $rate / 10000), 'missing' => null];
    }

    /** What the buyer reads when their state has no rate yet. */
    public static function missingText(string $state): string
    {
        return 'We cannot calculate the sales tax for '.$state.' yet. Upload a current resale certificate under Business documents to order tax-free, or contact us.';
    }
}
