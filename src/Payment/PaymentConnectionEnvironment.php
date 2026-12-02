<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/** `environment` of a connection in PaymentConnectionClient::list(). */
final class PaymentConnectionEnvironment
{
    public const LIVE = 'LIVE';
    public const TEST = 'TEST';

    private function __construct()
    {
    }
}
