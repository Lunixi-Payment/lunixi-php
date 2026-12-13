<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `clamp` of a fee quote: the fee was raised to the minimum or cut to the maximum.
 */
final class WalletFeeClamp
{
    public const MIN = 'MIN';
    public const MAX = 'MAX';

    public const ALL = [
        self::MIN,
        self::MAX,
    ];

    private function __construct()
    {
    }
}
