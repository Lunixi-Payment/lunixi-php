<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * A POS transaction in the bank's records. The amount is positive for refunds
 * and voids too; the direction comes from type() and isReversal(). An intraday
 * (provisional) row is updated in place by the bank's end-of-day record.
 */
final class BankPosTransaction extends BankConnectResource
{
    public function transactionId(): string
    {
        return $this->str('acquiringTransactionId');
    }

    public function posAccountId(): string
    {
        return $this->str('acquiringAccountId');
    }

    public function terminalId(): ?string
    {
        return $this->strOrNull('acquiringTerminalId');
    }

    public function terminalNumber(): ?string
    {
        return $this->strOrNull('terminalNumber');
    }

    /** One of the BankPosTransactionType constants. */
    public function type(): string
    {
        return $this->str('type');
    }

    /** CARD_PRESENT, ECOMMERCE, MOTO or UNKNOWN. */
    public function channel(): string
    {
        return $this->str('channel');
    }

    public function amountMinor(): string
    {
        return $this->money('amountMinor');
    }

    public function currency(): string
    {
        return $this->str('currency');
    }

    public function installmentCount(): int
    {
        return $this->int('installmentCount');
    }

    public function maskedPan(): ?string
    {
        return $this->strOrNull('maskedPan');
    }

    public function cardBrand(): ?string
    {
        return $this->strOrNull('cardBrand');
    }

    public function authCode(): ?string
    {
        return $this->strOrNull('authCode');
    }

    /** The bank's transaction number, or null. */
    public function bankTransactionRef(): ?string
    {
        return $this->strOrNull('providerTransactionRef');
    }

    public function transactionAt(): string
    {
        return $this->str('transactionAt');
    }

    /** End-of-day date, YYYY-MM-DD. */
    public function batchDate(): ?string
    {
        return $this->strOrNull('batchDate');
    }

    public function blockedUntil(): ?string
    {
        return $this->strOrNull('blockedUntil');
    }

    /** The day the amount is credited to your account. */
    public function valueDate(): ?string
    {
        return $this->strOrNull('valueDate');
    }

    public function netAmountMinor(): ?string
    {
        return $this->moneyOrNull('netAmountMinor');
    }

    public function commissionAmountMinor(): ?string
    {
        return $this->moneyOrNull('commissionAmountMinor');
    }

    /** DAILY, END_OF_DAY or FORWARD. */
    public function source(): string
    {
        return $this->str('source');
    }

    public function isProvisional(): bool
    {
        return $this->bool('provisional');
    }

    public function isReversal(): bool
    {
        return $this->bool('isReversal');
    }

    public function recordedAt(): ?string
    {
        return $this->strOrNull('recordedAt');
    }
}
