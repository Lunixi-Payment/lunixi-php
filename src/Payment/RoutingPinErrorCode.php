<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/** Error codes of the routing pin (ApiException::getErrorCode()). */
final class RoutingPinErrorCode
{
    /** 400: `credentialId` is not one of your connections. */
    public const CREDENTIAL_UNKNOWN = 'payment.routing.credential_unknown';
    /** 400: `providerCode` is not connected to your account (same answer in STRICT and PREFER). */
    public const PROVIDER_NOT_CONNECTED = 'payment.routing.provider_not_connected';
    /** 400: the pin does not fit the request; `details.mismatch` is a RoutingPinMismatch value. */
    public const PIN_MISMATCH = 'payment.routing.pin_mismatch';
    /** 422 (STRICT): the target cannot take this payment; `details.reason` is a RoutingPinReason. Nothing was charged. */
    public const PIN_NOT_ELIGIBLE = 'payment.routing.pin_not_eligible';
    /** 422 (STRICT): the pin conflicts with a card reward selection bound to another connection. */
    public const PIN_CONFLICT = 'payment.routing.pin_conflict';
    /** 500: the payment could not be completed; nothing was charged. Retry later. */
    public const PIN_VIOLATION = 'payment.routing.pin_violation';
    /** 422: the installment quote was made with another pin (or without one). Ask for a new quote with the same routing. */
    public const INSTALLMENT_QUOTE_PIN_MISMATCH = 'installment.quote.pin_mismatch';

    private function __construct()
    {
    }
}
