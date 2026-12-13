<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `feeStatus` of a card spend (portal card movements): NONE no fee; RESERVED
 * the authorisation is open, the reserved fee is shown; CHARGED the spend
 * cleared, the fee taken is shown; RETURNED declined, reversed or expired —
 * the reserved fee is shown and `totalCharge` is "0".
 */
final class WalletCardFeeStatus
{
    public const NONE = 'NONE';
    public const RESERVED = 'RESERVED';
    public const CHARGED = 'CHARGED';
    public const RETURNED = 'RETURNED';

    public const ALL = [
        self::NONE,
        self::RESERVED,
        self::CHARGED,
        self::RETURNED,
    ];

    private function __construct()
    {
    }
}
