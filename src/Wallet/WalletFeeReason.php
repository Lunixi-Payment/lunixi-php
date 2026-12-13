<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `feeReason` the customer portal returns (no internal rule key).
 */
final class WalletFeeReason
{
    public const NO_FEE = 'NO_FEE';
    public const TARIFF = 'TARIFF';
    public const OWN_FEE = 'OWN_FEE';
    public const DISCOUNT = 'DISCOUNT';
    public const FREE = 'FREE';
    public const ALLOWANCE = 'ALLOWANCE';

    public const ALL = [
        self::NO_FEE,
        self::TARIFF,
        self::OWN_FEE,
        self::DISCOUNT,
        self::FREE,
        self::ALLOWANCE,
    ];

    private function __construct()
    {
    }
}
