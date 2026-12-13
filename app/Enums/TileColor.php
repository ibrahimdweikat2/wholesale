<?php

namespace App\Enums;

enum TileColor: string
{
    case Mint = 'mint';
    case Peach = 'peach';
    case Butter = 'butter';
    case Sky = 'sky';
    case Blush = 'blush';
    case Sage = 'sage';

    public function hex(): string
    {
        return match ($this) {
            self::Mint => '#CDEFE3',
            self::Peach => '#FCDCC5',
            self::Butter => '#F6EBB5',
            self::Sky => '#D3E6F7',
            self::Blush => '#F9D3DF',
            self::Sage => '#E3E8D0',
        };
    }

    /** @return list<array{value: string, label: string, hex: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => ucfirst($c->value), 'hex' => $c->hex()], self::cases());
    }
}
