<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * One value date line of the bank's blocked statement: amounts to be credited.
 */
final class BankPosStatementLine extends BankConnectResource
{
    public function lineId(): string
    {
        return $this->str('acquiringStatementLineId');
    }

    public function posAccountId(): string
    {
        return $this->str('acquiringAccountId');
    }

    /** Null on an account-level line. */
    public function terminalId(): ?string
    {
        return $this->strOrNull('acquiringTerminalId');
    }

    public function terminalNumber(): ?string
    {
        return $this->strOrNull('terminalNumber');
    }

    public function blockedDate(): string
    {
        return $this->str('blockedDate');
    }

    public function valueDate(): string
    {
        return $this->str('valueDate');
    }

    public function description(): ?string
    {
        return $this->strOrNull('description');
    }

    public function transactionCount(): int
    {
        return $this->int('transactionCount');
    }

    public function grossAmountMinor(): string
    {
        return $this->money('grossAmountMinor');
    }

    public function commissionAmountMinor(): string
    {
        return $this->money('commissionAmountMinor');
    }

    public function serviceFeeMinor(): string
    {
        return $this->money('serviceFeeMinor');
    }

    public function rewardAmountMinor(): string
    {
        return $this->money('rewardAmountMinor');
    }

    public function refundAmountMinor(): string
    {
        return $this->money('refundAmountMinor');
    }

    public function netAmountMinor(): string
    {
        return $this->money('netAmountMinor');
    }

    public function currency(): string
    {
        return $this->str('currency');
    }

    public function updatedAt(): ?string
    {
        return $this->strOrNull('updatedAt');
    }
}
