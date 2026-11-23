<?php

/*
|--------------------------------------------------------------------------
| Online payment gateway for company invoices and quotations
|--------------------------------------------------------------------------
|
| Used only to collect what customers owe OralCares, from the quotation page.
| It is off until a driver and its keys are set, and nothing else in the
| application reads these values. Patient payments are a separate matter and do
| not go through here.
|
| The webhook secret is the one thing that cannot be left blank in production:
| without it any caller could mark a quotation paid, so an unset secret refuses
| every callback rather than trusting it.
|
*/

return [

    /* null disables online collection entirely; 'razorpay' is the one built-in driver. */
    'driver' => env('PAYMENT_GATEWAY_DRIVER'),

    'currency' => 'INR',

    /* How long a payment link stays payable, in days. */
    'link_valid_days' => (int) env('PAYMENT_LINK_VALID_DAYS', 7),

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'base_url' => env('RAZORPAY_BASE_URL', 'https://api.razorpay.com/v1'),
    ],

];
