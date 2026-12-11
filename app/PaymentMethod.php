<?php

namespace App;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case Upi = 'upi';
    case Gateway = 'gateway';
    case Cheque = 'cheque';
    case Insurance = 'insurance';
    /** Paid out of the patient's own advance (`PatientAdvances`). No money changes hands, so it is never offered as a way to pay. */
    case Advance = 'advance';

    public function label(): string
    {
        return match ($this) {
            self::Advance => 'From advance',
            self::Cash => 'Cash',
            self::Card => 'Card',
            self::BankTransfer => 'Bank Transfer',
            self::Upi => 'UPI',
            self::Gateway => 'Payment Gateway',
            self::Cheque => 'Cheque',
            self::Insurance => 'Insurance',
        };
    }
}
