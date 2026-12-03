<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * Base of the typed answers of the wallet customer-session and portal calls.
 * Each subclass is still an {@see ApiException} with the gateway's status,
 * code, body and headers, so existing `catch (ApiException)` blocks keep
 * working; branch on the class (or on {@see getErrorCode()}), never on the
 * message text, and never show the message to the customer as is.
 *
 * @phpstan-consistent-constructor
 */
class WalletCustomerSessionException extends ApiException
{
    /**
     * Re-types a gateway answer, keeping everything it carried.
     *
     * @return static
     */
    public static function from(ApiException $error): self
    {
        return new static(
            $error->getMessage(),
            $error->getStatusCode(),
            WalletCustomerErrorCode::of($error),
            $error->getResponseBody(),
            $error->getRequestId(),
            $error,
            $error->getResponseHeaders()
        );
    }
}
