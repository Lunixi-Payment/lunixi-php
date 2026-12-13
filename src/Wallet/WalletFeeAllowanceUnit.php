<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * Unit of a free allowance: number of movements or a minor-unit amount.
 */
final class WalletFeeAllowanceUnit
{
    public const COUNT = 'COUNT';
    public const AMOUNT = 'AMOUNT';

    public const ALL = [
        self::COUNT,
        self::AMOUNT,
    ];

    private function __construct()
    {
    }
}
