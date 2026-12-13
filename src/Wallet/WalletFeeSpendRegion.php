<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `spendRegion` of a card spending (`CARD_AUTH`) fee quote.
 */
final class WalletFeeSpendRegion
{
    public const DOMESTIC = 'DOMESTIC';
    public const INTERNATIONAL = 'INTERNATIONAL';

    public const ALL = [
        self::DOMESTIC,
        self::INTERNATIONAL,
    ];

    private function __construct()
    {
    }
}
