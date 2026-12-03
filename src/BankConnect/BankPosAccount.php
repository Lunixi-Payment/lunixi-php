<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * A merchant (POS) account at the bank — the bank's record, not a Lunixi device.
 * Amounts are canonical minor-unit strings.
 */
final class BankPosAccount extends BankConnectResource
{
    /** Pass it to the other BankPosClient calls. */
    public function posAccountId(): string
    {
        return $this->str('acquiringAccountId');
    }

    public function connectionId(): string
    {
        return $this->str('connectionId');
    }

    /** `test` or `live`: the key's environment. */
    public function environment(): string
    {
        return $this->str('environment');
    }

    public function bankId(): string
    {
        return $this->str('bankId');
    }

    public function eftCode(): string
    {
        return $this->str('eftCode');
    }

    public function bankName(): string
    {
        return $this->str('bankName');
    }

    /** The bank's merchant number. */
    public function merchantNumber(): string
    {
        return $this->str('merchantNumber');
    }

    public function name(): ?string
    {
        return $this->strOrNull('name');
    }

    /** One of the BankPosRecordStatus constants. */
    public function status(): string
    {
        return $this->str('status');
    }

    public function currency(): string
    {
        return $this->str('currency');
    }

    /** The bank account the POS income goes to, or null when the bank does not report it. */
    public function settlementAccountId(): ?string
    {
        return $this->strOrNull('settlementAccountId');
    }

    public function terminalCount(): int
    {
        return $this->int('terminalCount');
    }

    public function firstSeenAt(): ?string
    {
        return $this->strOrNull('firstSeenAt');
    }

    public function lastSeenAt(): ?string
    {
        return $this->strOrNull('lastSeenAt');
    }

    /** Last successful read of its transactions. */
    public function lastSyncedAt(): ?string
    {
        return $this->strOrNull('lastSyncedAt');
    }

    /** Today's (Turkey time) sale count, intraday and final. */
    public function todayCount(): int
    {
        return $this->int('todayCount');
    }

    /** Today's sales total, net of refunds and voids. */
    public function todayAmountMinor(): string
    {
        return $this->money('todayAmountMinor');
    }
}
