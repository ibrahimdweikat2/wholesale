<?php

namespace App\Enums;

enum OrderLineKind: string
{
    case Single = 'single';

    /** Only on orders placed before mixed cartons were removed (docs/10, ADR-018). */
    case Mixed = 'mixed';
}
