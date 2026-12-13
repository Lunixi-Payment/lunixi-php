<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `rail` of a fee quote (IBAN transfer / bank withdrawal).
 */
final class WalletFeeRail
{
    public const FAST = 'FAST';
    public const EFT = 'EFT';
    public const HAVALE = 'HAVALE';

    public const ALL = [
        self::FAST,
        self::EFT,
        self::HAVALE,
    ];

    private function __construct()
    {
    }
}
