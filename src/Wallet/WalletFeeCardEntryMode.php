<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `cardEntryMode` of a card spending (`CARD_AUTH`) fee quote: how the card was
 * used.
 */
final class WalletFeeCardEntryMode
{
    public const CONTACTLESS = 'CONTACTLESS';
    public const CHIP = 'CHIP';
    public const ECOMMERCE = 'ECOMMERCE';
    public const OTHER = 'OTHER';

    public const ALL = [
        self::CONTACTLESS,
        self::CHIP,
        self::ECOMMERCE,
        self::OTHER,
    ];

    private function __construct()
    {
    }
}
