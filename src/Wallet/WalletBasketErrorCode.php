<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * Error codes of the wallet basket (HTTP 400, `ApiException::getErrorCode()`).
 * Nothing is booked.
 */
final class WalletBasketErrorCode
{
    /** No `basketItems` where they are required. */
    public const REQUIRED = 'WALLET_BASKET_REQUIRED';
    /** An item or `orderDescription` is malformed, or a basket was sent on a QR type that takes none. */
    public const INVALID = 'WALLET_BASKET_INVALID';
    /** The item prices do not add up to `amount`. */
    public const TOTAL_MISMATCH = 'WALLET_BASKET_TOTAL_MISMATCH';
    /** More than 200 items, or the basket is larger than 128 KB. */
    public const TOO_LARGE = 'WALLET_BASKET_TOO_LARGE';

    private function __construct()
    {
    }
}
