<?php

namespace App\Enums;

enum CartLineKind: string
{
    case Single = 'single';
    case Mixed = 'mixed';
}
