<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/** `routing.outcome` of a pinned payment's response, detail and webhooks. */
final class RoutingPinOutcome
{
    /** The payment went to the pinned target. */
    public const APPLIED = 'APPLIED';
    /** PREFER only: the target could not take the payment; the platform routed it (see `reason`). */
    public const FALLBACK = 'FALLBACK';

    private function __construct()
    {
    }
}
