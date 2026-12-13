<?php

namespace App\Enums;

enum OfferType: string
{
    case Percent = 'percent';
    case Amount = 'amount';
    case BuyXGetOne = 'buy_x_get_one';
    case CartonPrice = 'carton_price';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percent off',
            self::Amount => 'Amount off',
            self::BuyXGetOne => 'Buy more, get 1 free',
            self::CartonPrice => 'Carton price',
        };
    }

    public function valueLabel(): string
    {
        return match ($this) {
            self::Percent => 'Percent off',
            self::Amount => 'Dollars off each unit',
            self::BuyXGetOne => 'Buy how many to get 1 free',
            self::CartonPrice => 'New carton price',
        };
    }

    public function salesKind(): string
    {
        return match ($this) {
            self::Percent, self::Amount => 'pct',
            self::BuyXGetOne => 'bxgy',
            self::CartonPrice => 'carton',
        };
    }
}
