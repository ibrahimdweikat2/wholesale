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
        return self::quotes($company, $subtotalCents, [$state])[0];
    }

    /**
     * The same for many destinations at once, under the keys they came with.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, string|null>  $states
     * @return array<TKey, array{exempt: bool, rate_bp: int, cents: int, missing: string|null}>
     */
    public static function quotes(Company $company, int $subtotalCents, array $states): array
    {
        $exempt = $company->isTaxExempt();
        if ($exempt || ! Settings::get('tax.charge_tax_without_certificate')) {
            return array_map(fn () => ['exempt' => $exempt, 'rate_bp' => 0, 'cents' => 0, 'missing' => null], $states);
        }

        $states = array_map(fn (?string $state) => strtoupper((string) ($state ?: Settings::get('store.warehouse_state'))), $states);
        $rates = TaxRate::whereIn('state', array_unique($states))->pluck('rate_bp', 'state')->map(fn ($rate) => (int) $rate)->all();

        return array_map(fn (string $state) => isset($rates[$state])
            ? ['exempt' => false, 'rate_bp' => $rates[$state], 'cents' => (int) round($subtotalCents * $rates[$state] / 10000), 'missing' => null]
            : ['exempt' => false, 'rate_bp' => 0, 'cents' => 0, 'missing' => $state], $states);
    }

    /** What the buyer reads when their state has no rate yet. */
    public static function missingText(string $state): string
    {
        return 'We cannot calculate the sales tax for '.$state.' yet. Upload a current resale certificate under Business documents to order tax-free, or contact us.';
    }
}
