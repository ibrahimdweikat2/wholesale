<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Rows of an order or a cart, for example payments: a signed-in buyer finds only those of their own store.
 *
 * @see OwnedByCompany the rule itself
 *
 * @mixin Model
 */
trait OwnedThrough
{
    public const OWN_STORE = 'own-store';

    /** @return array{class-string<Model>, string} the model with the store, and the column that points to it */
    abstract protected static function owner(): array;

    public static function bootOwnedThrough(): void
    {
        static::addGlobalScope(self::OWN_STORE, function (Builder $query): void {
            $user = Auth::user();
            if ($user instanceof User && ! $user->isStaff()) {
                [$owner, $column] = static::owner();
                $query->whereIn($query->qualifyColumn($column), $owner::query()->select('id'));
            }
        });
    }
}
