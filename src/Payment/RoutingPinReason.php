<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * `routing.reason` of a FALLBACK, and `details.reason` of 422
 * `payment.routing.pin_not_eligible`: why the target could not take the
 * payment. The list may grow; treat an unknown value as "not eligible".
 */
final class RoutingPinReason
{
    public const INACTIVE = 'INACTIVE';
    public const MAINTENANCE = 'MAINTENANCE';
    public const CAPACITY = 'CAPACITY';
    public const ENVIRONMENT_MISMATCH = 'ENVIRONMENT_MISMATCH';
    public const CURRENCY_NOT_SUPPORTED = 'CURRENCY_NOT_SUPPORTED';
    public const AMOUNT_OUT_OF_RANGE = 'AMOUNT_OUT_OF_RANGE';
    public const INSTALLMENT_NOT_AUTHORIZED = 'INSTALLMENT_NOT_AUTHORIZED';
    public const THREE_DS_NOT_SUPPORTED = 'THREE_DS_NOT_SUPPORTED';
    public const TWO_D_NOT_SUPPORTED = 'TWO_D_NOT_SUPPORTED';
    public const BANK_NOT_ENABLED = 'BANK_NOT_ENABLED';
    /** A card reward selection is bound to another connection (PREFER: the pin is dropped). */
    public const REWARD_BINDING = 'REWARD_BINDING';

    private function __construct()
    {
    }
}
