<?php

namespace App;

enum SubscriptionOrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    /* Takes effect at the next renewal: a smaller plan, already paid for until then. */
    case Scheduled = 'scheduled';
    case Applied = 'applied';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::AwaitingPayment, self::Scheduled];
    }
}
