<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * State of one feature on a connection (BankConnectionCapabilityStatus::status()).
 *
 * ENABLED: in use (listed in BankConnectConnection::capabilities()). DISABLED:
 * turned off by you in the dashboard. SETUP_REQUIRED: needs more setup (see the
 * reason). BANK_DENIED: the bank or provider refused it. UNAVAILABLE: the
 * provider does not offer it. Unknown values may appear: pass them through.
 */
final class BankCapabilityStatus
{
    public const ENABLED = 'ENABLED';
    public const DISABLED = 'DISABLED';
    public const SETUP_REQUIRED = 'SETUP_REQUIRED';
    public const BANK_DENIED = 'BANK_DENIED';
    public const UNAVAILABLE = 'UNAVAILABLE';

    public const ALL = [
        self::ENABLED,
        self::DISABLED,
        self::SETUP_REQUIRED,
        self::BANK_DENIED,
        self::UNAVAILABLE,
    ];

    private function __construct()
    {
    }
}
