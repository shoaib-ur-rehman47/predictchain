<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * Config-facing name for the cash gateway (config/payment.php maps the
 * "cod" driver to this class). All behaviour lives in CodGateway.
 */
final class CashOnDeliveryGateway extends CodGateway {}
