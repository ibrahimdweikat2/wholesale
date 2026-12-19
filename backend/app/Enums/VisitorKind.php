<?php

namespace App\Enums;

enum VisitorKind: string
{
    case Guest = 'guest';
    case Buyer = 'buyer';
    /** Our own team. Kept so that their address does not count as a guest, never in the numbers. */
    case Staff = 'staff';
    /** A guest who signed in later that day: counted as their account instead. */
    case SignedIn = 'signed_in';

    /** @return list<self> The kinds the owner sees as visitors. */
    public static function counted(): array
    {
        return [self::Guest, self::Buyer];
    }
}
