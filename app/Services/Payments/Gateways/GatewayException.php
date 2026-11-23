<?php

namespace App\Services\Payments\Gateways;

use RuntimeException;

/** The provider refused a request or could not be reached. */
class GatewayException extends RuntimeException {}
