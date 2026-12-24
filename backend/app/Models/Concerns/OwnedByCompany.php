<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Rows that belong to one store. MySQL cannot lock rows per person, so the lock is here: while a buyer is signed in,
 * every query of the model finds only the rows of their own store, and nothing can be saved for another one. A page
 * that forgets to check whose order it shows finds no order (docs/03 §5).
 *
 * Our own team, commands, the queue and Stripe's webhook see everything. Visitors who are not signed in have no page
 * that reads these rows, except the few that carry a secret link.
 *
 * @mixin Model
 */
trait OwnedByCompany
{
    public const OWN_STORE = 'own-store';

    public static function bootOwnedByCompany(): void
    {
        static::addGlobalScope(self::OWN_STORE, function (Builder $query): void {
            $buyer = self::signedInBuyer();
            if ($buyer) {
                // 0: a buyer who was removed from their store owns nothing, also no rows without a store.
                $query->where($query->qualifyColumn(static::companyColumn()), $buyer->company_id ?? 0);
            }
        });

        static::saving(function (Model $row): void {
            $buyer = self::signedInBuyer();
            $company = $row->getAttribute(static::companyColumn());
            if ($buyer && ($row->exists || $company !== null) && (int) $company !== (int) $buyer->company_id) {
                throw new AuthorizationException('This belongs to another store.');
            }
        });
    }

    protected static function companyColumn(): string
    {
        return 'company_id';
    }

    private static function signedInBuyer(): ?User
    {
        $user = Auth::user();

        return $user instanceof User && ! $user->isStaff() ? $user : null;
    }
}
