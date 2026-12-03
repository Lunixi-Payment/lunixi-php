<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * End-of-day status and totals of one POS account day (Turkey time).
 */
final class BankPosDaySummary extends BankConnectResource
{
    public function posAccountId(): string
    {
        return $this->str('acquiringAccountId');
    }

    public function businessDate(): string
    {
        return $this->str('businessDate');
    }

    /** PENDING, COMPLETE or FAILED. */
    public function status(): string
    {
        return $this->str('status');
    }

    public function saleCount(): int
    {
        return $this->int('saleCount');
    }

    public function saleAmountMinor(): string
    {
        return $this->money('saleAmountMinor');
    }

    public function refundCount(): int
    {
        return $this->int('refundCount');
    }

    public function refundAmountMinor(): string
    {
        return $this->money('refundAmountMinor');
    }

    public function netAmountMinor(): string
    {
        return $this->money('netAmountMinor');
    }

    public function commissionAmountMinor(): string
    {
        return $this->money('commissionAmountMinor');
    }

    public function currency(): string
    {
        return $this->str('currency');
    }

    public function attemptCount(): int
    {
        return $this->int('attemptCount');
    }

    public function lastErrorCode(): ?string
    {
        return $this->strOrNull('lastErrorCode');
    }

    public function completedAt(): ?string
    {
        return $this->strOrNull('completedAt');
    }
}
