<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * Gateway error codes of the wallet customer-session and portal calls (HTTP
 * contract of 03.12.2026, aligned with the codes auth-service produces), and
 * the one place that reads the code from an answer (top level `code`, or
 * `error.code` in the nested shape).
 */
final class WalletCustomerErrorCode
{
    // Permissions (§0): a key without `wallet:customer-session:create` / `wallet:enduser:read`.
    public const PERMISSION_FORBIDDEN = 'auth.permission.forbidden';

    // Session binding and lifetime
    public const SESSION_BINDING_MISMATCH = 'AUTH_SESSION_BINDING_MISMATCH';
    public const SESSION_BINDING_REQUIRED = 'AUTH_SESSION_BINDING_REQUIRED';
    public const REFRESH_REUSED = 'AUTH_REFRESH_REUSED';
    public const REFRESH_IN_PROGRESS = 'AUTH_REFRESH_IN_PROGRESS';
    public const REFRESH_INVALID = 'AUTH_REFRESH_INVALID';
    public const SESSION_EXPIRED = 'AUTH_SESSION_EXPIRED';
    public const SESSION_NOT_ISSUED = 'WALLET_CUSTOMER_SESSION_NOT_ISSUED';
    public const REVOKE_INCOMPLETE = 'WALLET_CUSTOMER_REVOKE_INCOMPLETE';

    // End-user preparation with customerContact
    public const ATTACH_UNCONFIRMED = 'WALLET_CUSTOMER_ATTACH_UNCONFIRMED';
    public const CONTACT_PINNED = 'WALLET_CUSTOMER_CONTACT_PINNED';
    public const CONTACT_CONFLICT = 'WALLET_CUSTOMER_CONTACT_CONFLICT';
    public const ATTACH_MISMATCH = 'WALLET_ENDUSER_ATTACH_MISMATCH';
    public const END_USER_EXISTS = 'WALLET_ENDUSER_EXISTS';
    public const CUSTOMER_PHONE_INVALID = 'AUTH_CUSTOMER_PHONE_INVALID';
    public const CUSTOMER_EMAIL_REQUIRED = 'AUTH_CUSTOMER_EMAIL_REQUIRED';
    public const MERCHANT_SESSION_INPUT_INVALID = 'AUTH_MERCHANT_SESSION_INPUT_INVALID';

    // Wallet state
    public const NOT_ENROLLED = 'WALLET_CUSTOMER_NOT_ENROLLED';
    public const NOT_FOUND = 'WALLET_NOT_FOUND';
    public const STATE_INVALID = 'WALLET_STATE_INVALID';

    // Customer verification (code, password)
    public const INVALID_CREDENTIALS = 'AUTH_INVALID_CREDENTIALS';
    public const OTP_INVALID = 'AUTH_OTP_INVALID';
    public const OTP_INVALID_INPUT = 'AUTH_OTP_INVALID_INPUT';
    public const OTP_VERIFY_FAILED = 'AUTH_OTP_VERIFY_FAILED';
    public const OTP_EXPIRED = 'AUTH_OTP_EXPIRED';
    public const OTP_NOT_PENDING = 'AUTH_OTP_NOT_PENDING';
    public const OTP_FRESH_START_REQUIRED = 'AUTH_OTP_FRESH_START_REQUIRED';
    public const OTP_RESEND_THROTTLED = 'AUTH_OTP_RESEND_THROTTLED';
    public const OTP_ACCOUNT_LOCKED = 'AUTH_OTP_ACCOUNT_LOCKED';
    public const OTP_ACCOUNT_UNAVAILABLE = 'AUTH_OTP_ACCOUNT_UNAVAILABLE';
    public const OTP_DEVICE_UNAVAILABLE = 'AUTH_OTP_DEVICE_UNAVAILABLE';
    public const ACCOUNT_LOCKED = 'AUTH_ACCOUNT_LOCKED';
    public const ACCOUNT_NOT_ACTIVE = 'AUTH_ACCOUNT_NOT_ACTIVE';
    public const CREDENTIAL_BINDING_MISMATCH = 'AUTH_CREDENTIAL_BINDING_MISMATCH';
    public const CUSTOMER_PASSWORD_REQUIRED = 'AUTH_CUSTOMER_PASSWORD_REQUIRED';
    public const CUSTOMER_PASSWORD_EXPIRED = 'AUTH_CUSTOMER_PASSWORD_EXPIRED';
    public const PASSWORD_NOT_EXPECTED = 'AUTH_MERCHANT_SESSION_PASSWORD_NOT_EXPECTED';
    /** Prefix of the password policy codes (`_TOO_SHORT`, `_TOO_LONG`, `_SEQUENTIAL`, `_REPEATED`, `_DATE_PATTERN`, `_CONTAINS_PHONE`, `_TOO_COMMON`, `_INVALID`, `_REUSED`). */
    public const CUSTOMER_PASSWORD_PREFIX = 'AUTH_CUSTOMER_PASSWORD_';
    public const OTP_DESTINATION_NOT_VERIFIED = 'AUTH_CUSTOMER_OTP_DESTINATION_NOT_VERIFIED';
    public const CONTACT_SYNC_PENDING = 'AUTH_CONTACT_SYNC_PENDING';
    public const CONTACT_CHANGE_IN_PROGRESS = 'AUTH_CONTACT_CHANGE_IN_PROGRESS';

    // Phone verification (portal §7.1/§7.2)
    public const PHONE_VERIFICATION_BINDING_INVALID = 'AUTH_CUSTOMER_PHONE_VERIFICATION_BINDING_INVALID';
    public const PHONE_VERIFICATION_REJECTED = 'AUTH_CUSTOMER_PHONE_VERIFICATION_REJECTED';
    public const PHONE_VERIFICATION_UNAVAILABLE = 'AUTH_CUSTOMER_PHONE_VERIFICATION_UNAVAILABLE';
    public const IDENTITY_NOT_FOUND = 'AUTH_CUSTOMER_IDENTITY_NOT_FOUND';

    // Rate limits
    public const RATE_LIMIT_EXCEEDED = 'RATE_LIMIT_EXCEEDED';
    public const MERCHANT_SESSION_RATE_LIMITED = 'AUTH_MERCHANT_SESSION_RATE_LIMITED';

    // Service
    public const INTERNAL_ERROR = 'AUTH_INTERNAL_ERROR';
    public const UPSTREAM_ERROR = 'AUTH_UPSTREAM_ERROR';
    public const SERVICE_UNAVAILABLE = 'AUTH_SERVICE_UNAVAILABLE';
    public const MERCHANT_SESSION_UNAVAILABLE = 'AUTH_MERCHANT_SESSION_UNAVAILABLE';
    public const OTP_CHANNEL_UNAVAILABLE = 'AUTH_OTP_CHANNEL_UNAVAILABLE';
    public const STORE_NAME_UNAVAILABLE = 'WALLET_STORE_NAME_UNAVAILABLE';

    /** Codes of {@see WalletCustomerCredentialException} (plus every password policy code). */
    public const CREDENTIAL_CODES = [
        self::INVALID_CREDENTIALS,
        self::OTP_INVALID,
        self::OTP_INVALID_INPUT,
        self::OTP_VERIFY_FAILED,
        self::OTP_EXPIRED,
        self::OTP_NOT_PENDING,
        self::OTP_FRESH_START_REQUIRED,
        self::OTP_RESEND_THROTTLED,
        self::OTP_ACCOUNT_LOCKED,
        self::OTP_ACCOUNT_UNAVAILABLE,
        self::OTP_DEVICE_UNAVAILABLE,
        self::ACCOUNT_LOCKED,
        self::ACCOUNT_NOT_ACTIVE,
        self::CREDENTIAL_BINDING_MISMATCH,
        self::CUSTOMER_PASSWORD_REQUIRED,
        self::CUSTOMER_PASSWORD_EXPIRED,
        self::PASSWORD_NOT_EXPECTED,
        self::OTP_DESTINATION_NOT_VERIFIED,
        self::CONTACT_SYNC_PENDING,
    ];

    /** Credential answers after which the challenge cannot be used again: start a new one. */
    public const NEW_CHALLENGE_CODES = [
        self::OTP_EXPIRED,
        self::OTP_NOT_PENDING,
        self::OTP_FRESH_START_REQUIRED,
        self::OTP_ACCOUNT_LOCKED,
        self::CREDENTIAL_BINDING_MISMATCH,
    ];

    /** Codes of {@see WalletCustomerContactException}. */
    public const CONTACT_CODES = [
        self::CONTACT_PINNED,
        self::CONTACT_CONFLICT,
        self::ATTACH_MISMATCH,
        self::END_USER_EXISTS,
    ];

    /** Codes of {@see WalletCustomerSessionBindingException}. */
    public const BINDING_CODES = [self::SESSION_BINDING_MISMATCH, self::SESSION_BINDING_REQUIRED];

    /** Codes of {@see WalletCustomerServiceException}; all but AUTH_INTERNAL_ERROR are worth a retry. */
    public const SERVICE_CODES = [
        self::INTERNAL_ERROR,
        self::UPSTREAM_ERROR,
        self::SERVICE_UNAVAILABLE,
        self::MERCHANT_SESSION_UNAVAILABLE,
        self::OTP_CHANNEL_UNAVAILABLE,
        self::STORE_NAME_UNAVAILABLE,
        self::PHONE_VERIFICATION_UNAVAILABLE,
    ];

    /** The machine-readable code of an answer, or null when it carried none. */
    public static function of(ApiException $error): ?string
    {
        $code = $error->getErrorCode();
        if (is_string($code) && $code !== '') {
            return $code;
        }
        $body = $error->getResponseBody();
        $nested = is_array($body) && isset($body['error']) && is_array($body['error']) ? ($body['error']['code'] ?? null) : null;

        return is_string($nested) && $nested !== '' ? $nested : null;
    }

    /** A password policy refusal (`AUTH_CUSTOMER_PASSWORD_TOO_SHORT` …); the code is not used up. */
    public static function isPasswordPolicy(string $code): bool
    {
        return strncmp($code, self::CUSTOMER_PASSWORD_PREFIX, strlen(self::CUSTOMER_PASSWORD_PREFIX)) === 0
            && !in_array($code, [self::CUSTOMER_PASSWORD_REQUIRED, self::CUSTOMER_PASSWORD_EXPIRED], true);
    }

    private function __construct()
    {
    }
}
