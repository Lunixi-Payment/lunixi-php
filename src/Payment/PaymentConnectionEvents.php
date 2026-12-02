<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * Webhook event of a connection. Delivered when the status of one of your
 * connections changes (put into or taken out of maintenance, deactivated,
 * reactivated or deleted), so a STRICT integration learns about it before a
 * payment is refused. It belongs to the `payment.*` events.
 */
final class PaymentConnectionEvents
{
    public const STATUS_CHANGED = 'payment.connection.status_changed';

    private function __construct()
    {
    }
}
