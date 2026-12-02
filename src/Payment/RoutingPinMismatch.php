<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/** `details.mismatch` of 400 `payment.routing.pin_mismatch`: what does not fit. */
final class RoutingPinMismatch
{
    /** The connection (`credentialId`) does not belong to `routing.providerCode`. */
    public const PROVIDER_CREDENTIAL = 'PROVIDER_CREDENTIAL';
    /** The method block's `providerCode` differs from `routing.providerCode`. */
    public const BLOCK_PROVIDER = 'BLOCK_PROVIDER';
    /** The target does not support this payment method (or none of the checkout's methods). */
    public const PAYMENT_METHOD = 'PAYMENT_METHOD';
    /** Payment link: the target has no connection in the link's environment (`details.environment`). */
    public const ENVIRONMENT = 'ENVIRONMENT';

    private function __construct()
    {
    }
}
