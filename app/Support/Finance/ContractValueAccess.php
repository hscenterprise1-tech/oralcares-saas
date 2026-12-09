<?php

declare(strict_types=1);

namespace App\Support\Finance;

use App\Models\User;

/**
 * Who may see what a customer pays: monthly and yearly contract value, and the
 * quotation, invoice and document amounts on the account page.
 *
 * Opening a customer account (`view-organizations`) is not a right to its price.
 * Support staff open accounts to help the clinic, not to read its contract.
 * Finance, and Customer Success who run renewals and upgrades, see the value.
 * Master Admin passes every gate, so it does here too.
 */
class ContractValueAccess
{
    /**
     * Any one opens the figures: Finance, Customer Success (renewals and upgrades) and
     * whoever manages customer accounts. None is held by the support roles.
     */
    public const PERMISSIONS = ['view-finance', 'view-subscriptions', 'manage-organizations'];

    public static function canSee(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        foreach (self::PERMISSIONS as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }
}
