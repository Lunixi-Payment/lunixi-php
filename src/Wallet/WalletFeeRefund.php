<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * A fee refund credit (`operationType` FEE_GOODWILL_CREDIT) carries
 * `paymentPurpose` = `FEE_REFUND:<movement>` (e.g. `FEE_REFUND:CASHOUT_ATM`)
 * and `destinationRef` = the Lunixi id of the record the fee was taken on.
 */
final class WalletFeeRefund
{
    public const PURPOSE_PREFIX = 'FEE_REFUND:';

    private function __construct()
    {
    }

    /** The movement whose fee was refunded; null for any other purpose. */
    public static function movementOf(?string $paymentPurpose): ?string
    {
        $value = trim((string) $paymentPurpose);
        if (strncmp($value, self::PURPOSE_PREFIX, strlen(self::PURPOSE_PREFIX)) !== 0) {
            return null;
        }
        $movement = substr($value, strlen(self::PURPOSE_PREFIX));

        return preg_match('/^[A-Z0-9_]{1,48}$/', $movement) === 1 ? $movement : null;
    }
}
