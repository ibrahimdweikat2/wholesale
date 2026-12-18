<?php

namespace App\Enums;

use App\Support\Theme;

/** "Ink" is the dark color of the active theme; the others are the same in every theme. */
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
            self::Ink => Theme::palette()['dk'],
            self::Mint => '#CDEFE3',
            self::Peach => '#FCDCC5',
            self::Butter => '#F6EBB5',
            self::Sky => '#D3E6F7',
            self::Blush => '#F9D3DF',
        };
    }

    public function text(): string
    {
        return $this === self::Ink ? Theme::palette()['ondk'] : '#111111';
    }

    /** @return list<array{value: string, label: string, bg: string, tx: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => ucfirst($c->value), 'bg' => $c->background(), 'tx' => $c->text()], self::cases());
    }
}
