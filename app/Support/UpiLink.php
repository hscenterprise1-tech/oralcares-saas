<?php

namespace App\Support;

/** The address every UPI app understands: who is paid and how much. */
class UpiLink
{
    public static function to(string $upiId, string $payee, float $amount): string
    {
        return 'upi://pay?pa='.str_replace('%40', '@', rawurlencode($upiId)).'&pn='.rawurlencode($payee).'&am='.number_format($amount, 2, '.', '').'&cu=INR';
    }
}
