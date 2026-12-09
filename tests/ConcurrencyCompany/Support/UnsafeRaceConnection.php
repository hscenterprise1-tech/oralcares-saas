<?php

namespace Tests\ConcurrencyCompany\Support;

use RuntimeException;

/**
 * A connection the Company race tests refuse to touch: not provably the isolated database.
 */
class UnsafeRaceConnection extends RuntimeException {}
