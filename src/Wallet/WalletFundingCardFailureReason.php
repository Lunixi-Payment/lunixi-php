<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `failureReason` of a FAILED funding card setup (and `reason` of `wallet.funding_card.failed`).
 */
final class WalletFundingCardFailureReason
{
    public const CARD_VERIFICATION_FAILED = 'CARD_VERIFICATION_FAILED';
    public const EXPIRED = 'EXPIRED';
    public const CARD_NOT_SAVED = 'CARD_NOT_SAVED';
    public const CARD_STORAGE_DISABLED = 'CARD_STORAGE_DISABLED';

    private function __construct()
    {
    }
}
