<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * `status` of a connection in PaymentConnectionClient::list() (ACTIVE,
 * MAINTENANCE, INACTIVE) and in the `payment.connection.status_changed` event
 * (`status`, `previousStatus`; also DELETED).
 */
final class PaymentConnectionStatus
{
    public const ACTIVE = 'ACTIVE';
    /** Listed so you can see why a STRICT pin to it answers 422. */
    public const MAINTENANCE = 'MAINTENANCE';
    public const INACTIVE = 'INACTIVE';
    /** Only in the event: the connection was deleted. A deleted connection is not listed. */
    public const DELETED = 'DELETED';

    private function __construct()
    {
    }
}
