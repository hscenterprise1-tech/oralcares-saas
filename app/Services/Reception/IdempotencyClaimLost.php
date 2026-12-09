<?php

namespace App\Services\Reception;

use RuntimeException;

/**
 * Thrown inside a money request's transaction when the request key's claim is
 * no longer the one this request holds (a retry took it over), so the whole
 * request is rolled back rather than save a second result for the key.
 *
 * @see IntakeSubmissions
 */
final class IdempotencyClaimLost extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The request key was taken over by a retry.');
    }
}
