<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * Refusals of an instant discount quote sent as `priceQuoteId` (`ApiException::getErrorCode()`).
 * Quote again with WalletPayments::priceBasket().
 */
final class WalletPriceQuoteErrorCode
{
    /** 422 — altered or not this merchant's quote. */
    public const INVALID = 'WALLET_PRICE_QUOTE_INVALID';
    /** 410 — older than 2 minutes. */
    public const EXPIRED = 'WALLET_PRICE_QUOTE_EXPIRED';
    /** 409 — already used. */
    public const USED = 'WALLET_PRICE_QUOTE_USED';
    /** 409 — customer, terminal, basket or amount differs. */
    public const MISMATCH = 'WALLET_PRICE_QUOTE_MISMATCH';
    /** 404 — unknown quote. */
    public const NOT_FOUND = 'WALLET_PRICE_QUOTE_NOT_FOUND';

    private function __construct()
    {
    }
}
