<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * The customer's code, wallet password or account was refused:
 * `AUTH_INVALID_CREDENTIALS` (401, wrong password), `AUTH_OTP_INVALID` /
 * `_INVALID_INPUT` / `_VERIFY_FAILED` (400), `AUTH_OTP_EXPIRED` (410),
 * `AUTH_OTP_NOT_PENDING` / `_FRESH_START_REQUIRED` (409), `AUTH_ACCOUNT_LOCKED`
 * (423), `AUTH_OTP_RESEND_THROTTLED` / `AUTH_OTP_ACCOUNT_LOCKED` (429),
 * `AUTH_CREDENTIAL_BINDING_MISMATCH` / `AUTH_ACCOUNT_NOT_ACTIVE` /
 * `AUTH_CUSTOMER_PASSWORD_EXPIRED` / `AUTH_OTP_*_UNAVAILABLE` (403),
 * `AUTH_CUSTOMER_PASSWORD_REQUIRED` / `AUTH_MERCHANT_SESSION_PASSWORD_NOT_EXPECTED`
 * (400), the password policy codes `AUTH_CUSTOMER_PASSWORD_*` (422; the code
 * is not used up), `AUTH_CUSTOMER_OTP_DESTINATION_NOT_VERIFIED` and
 * `AUTH_CONTACT_SYNC_PENDING` (409). See {@see WalletCustomerErrorCode}.
 */
final class WalletCustomerCredentialException extends WalletCustomerSessionException
{
    /** The new wallet password broke the policy; the same code can be sent again with another password. */
    public function isPasswordPolicy(): bool
    {
        return WalletCustomerErrorCode::isPasswordPolicy((string) $this->getErrorCode());
    }

    /** The challenge cannot be completed any more: start a new one. */
    public function requiresNewChallenge(): bool
    {
        return in_array($this->getErrorCode(), WalletCustomerErrorCode::NEW_CHALLENGE_CODES, true);
    }
}
