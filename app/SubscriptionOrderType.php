<?php

namespace App;

enum SubscriptionOrderType: string
{
    case Renewal = 'renewal';
    case Upgrade = 'upgrade';
    case Downgrade = 'downgrade';
    case Addon = 'addon';

    public function label(): string
    {
        return match ($this) {
            self::Renewal => 'Renewal',
            self::Upgrade => 'Plan upgrade',
            self::Downgrade => 'Plan change at renewal',
            self::Addon => 'Add-on',
        };
    }
}
