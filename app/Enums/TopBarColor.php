<?php

namespace App\Enums;

enum TopBarColor: string
{
    case Ink = 'ink';
    case Mint = 'mint';
    case Peach = 'peach';
    case Butter = 'butter';
    case Sky = 'sky';
    case Blush = 'blush';

    public function background(): string
    {
        return match ($this) {
            self::Ink => '#111111',
            self::Mint => '#CDEFE3',
            self::Peach => '#FCDCC5',
            self::Butter => '#F6EBB5',
            self::Sky => '#D3E6F7',
            self::Blush => '#F9D3DF',
        };
    }

    public function text(): string
    {
        return $this === self::Ink ? '#FFFFFF' : '#111111';
    }

    /** @return list<array{value: string, label: string, bg: string, tx: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => ucfirst($c->value), 'bg' => $c->background(), 'tx' => $c->text()], self::cases());
    }
}
