<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * `routing.mode`: what happens when the pinned provider or connection cannot
 * take the payment.
 *
 * On a method other than card the provider pin is always strict (the method
 * block's `providerCode` rule); `mode` then applies to the connection choice.
 */
final class RoutingPinMode
{
    /**
     * The gateway's default. The first attempt goes to the target; when it
     * cannot take the payment the platform routes it as usual and the response
     * says so (`routing.outcome` FALLBACK with a `reason`).
     */
    public const PREFER = 'PREFER';
    /**
     * Only the target is used. When it cannot take the payment the gateway
     * answers 422 `payment.routing.pin_not_eligible` before any bank call; with
     * a `credentialId` there is no failover to another connection.
     */
    public const STRICT = 'STRICT';

    public const ALL = [self::PREFER, self::STRICT];

    private function __construct()
    {
    }
}
