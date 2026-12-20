<?php

namespace App\Enums;

/** What somebody who turns notifications on is told about. */
enum PushTopic: string
{
    /** Admins: new orders and account applications. */
    case Store = 'store';
    /** Buyers: their orders that were shipped. */
    case Orders = 'orders';
    /** Buyers of approved stores: new offers. */
    case Offers = 'offers';
}
