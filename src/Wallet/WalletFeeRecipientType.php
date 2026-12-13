<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `recipientType` of a fee quote (wallet-to-wallet transfer).
 */
final class WalletFeeRecipientType
{
    public const PERSONAL = 'PERSONAL';
    public const BUSINESS = 'BUSINESS';

    public const ALL = [
        self::PERSONAL,
        self::BUSINESS,
    ];

    private function __construct()
    {
    }
}
