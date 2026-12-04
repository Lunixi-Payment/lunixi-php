<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * Why a feature is not ENABLED (BankConnectionCapabilityStatus::reason()).
 * Open set: unknown values may appear, pass them through.
 */
final class BankCapabilityStatusReason
{
    /** You turned the feature off in the dashboard. */
    public const MERCHANT_DISABLED = 'merchant_disabled';
    /** Bank credentials are missing for this feature. */
    public const CREDENTIAL_FIELDS = 'credential_fields';
    /** A signing certificate is missing for this feature. */
    public const SIGNING_CERTIFICATE = 'signing_certificate';
    /** The provider refused the feature. */
    public const PROVIDER_DENIED = 'provider_denied';
    /** The connection's provider does not offer the feature. */
    public const NOT_SUPPORTED_BY_PROVIDER = 'not_supported_by_provider';

    public const ALL = [
        self::MERCHANT_DISABLED,
        self::CREDENTIAL_FIELDS,
        self::SIGNING_CERTIFICATE,
        self::PROVIDER_DENIED,
        self::NOT_SUPPORTED_BY_PROVIDER,
    ];

    private function __construct()
    {
    }
}
