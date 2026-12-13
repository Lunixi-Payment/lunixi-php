<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * Fee related error codes of the wallet routes.
 */
final class WalletFeeErrorCode
{
    /** 400 — validation; with a `quote expired: … re-quote required` message the fee changed since the quote. */
    public const VALIDATION = 'WALLET_VALIDATION';
    /** 400 — the `feeQuoteToken` sent back was altered or is not readable: quote again. */
    public const QUOTE_INVALID = 'WALLET_INTEGRITY_INVALID';
    /** 422 — a bulk payout with fees: the balance does not cover amounts + fees + taxes. */
    public const BULK_INSUFFICIENT_FUNDS = 'WALLET_BULK_INSUFFICIENT_FUNDS';
    /**
     * 422 — a card top-up whose fee + tax is not less than the amount: nothing would reach the wallet. The
     * card is not charged; ask for a higher amount (the fee quote flags it with `amountTooLow`).
     */
    public const TOPUP_AMOUNT_TOO_LOW = 'WALLET_TOPUP_AMOUNT_TOO_LOW';
    /** The customer's free allowance was used up by another operation. */
    public const ALLOWANCE_EXHAUSTED = 'WALLET_FEE_ALLOWANCE_EXHAUSTED';

    /**
     * `details` of 422 BULK_INSUFFICIENT_FUNDS (`ApiException` response body):
     * minor-unit amounts in the batch currency.
     */
    public const BULK_INSUFFICIENT_FUNDS_DETAIL_FIELDS = [
        'requiredMinor',
        'availableMinor',
        'shortfallMinor',
        'amountMinor',
        'feeTotalMinor',
        'taxTotalMinor',
        'currency',
    ];

    private const REQUOTE_MESSAGE = '/quote expired:.*re-quote required/i';

    private function __construct()
    {
    }

    /**
     * True when an `initiate…` call was refused because the fee shown to the
     * customer is no longer the fee that would be charged (the fee changed, the
     * `feeQuoteToken` expired after 10 minutes, or it belongs to another
     * request). Quote again, show the new fee and ask the customer to confirm
     * again; do not retry silently.
     */
    public static function isRequoteRequired(?string $code, ?string $message): bool
    {
        if ($code === self::QUOTE_INVALID) {
            return true;
        }
        return $code === self::VALIDATION && preg_match(self::REQUOTE_MESSAGE, (string) $message) === 1;
    }
}
