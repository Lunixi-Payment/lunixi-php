<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * The customer-session service could not answer: `AUTH_SERVICE_UNAVAILABLE`,
 * `AUTH_MERCHANT_SESSION_UNAVAILABLE`, `AUTH_OTP_CHANNEL_UNAVAILABLE`,
 * `WALLET_STORE_NAME_UNAVAILABLE`, `AUTH_CUSTOMER_PHONE_VERIFICATION_UNAVAILABLE`
 * (503), `AUTH_UPSTREAM_ERROR` (502) — temporary, try again later (with the
 * same Idempotency-Key where the call takes one) — and `AUTH_INTERNAL_ERROR`
 * (500, an internal contract error; retrying does not help).
 */
final class WalletCustomerServiceException extends WalletCustomerSessionException
{
    public function isRetryable(): bool
    {
        return $this->getErrorCode() !== WalletCustomerErrorCode::INTERNAL_ERROR;
    }
}
