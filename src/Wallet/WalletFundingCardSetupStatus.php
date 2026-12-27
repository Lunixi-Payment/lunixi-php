<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `status` of a funding card setup.
 */
final class WalletFundingCardSetupStatus
{
    public const PENDING = 'PENDING';
    public const COMPLETED = 'COMPLETED';
    public const FAILED = 'FAILED';

    private function __construct()
    {
    }
}
