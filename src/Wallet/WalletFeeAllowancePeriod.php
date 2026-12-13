<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * Period of a free allowance.
 */
final class WalletFeeAllowancePeriod
{
    public const DAY = 'DAY';
    public const WEEK = 'WEEK';
    public const MONTH = 'MONTH';
    public const YEAR = 'YEAR';
    public const LIFETIME = 'LIFETIME';

    public const ALL = [
        self::DAY,
        self::WEEK,
        self::MONTH,
        self::YEAR,
        self::LIFETIME,
    ];

    private function __construct()
    {
    }
}
