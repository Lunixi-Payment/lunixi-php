<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * A terminal of a POS account (the bank's terminal number; no device data).
 */
final class BankPosTerminal extends BankConnectResource
{
    /** The `terminalId` filter of transactions and the statement. */
    public function terminalId(): string
    {
        return $this->str('acquiringTerminalId');
    }

    public function posAccountId(): string
    {
        return $this->str('acquiringAccountId');
    }

    public function terminalNumber(): string
    {
        return $this->str('terminalNumber');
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

    public function firstSeenAt(): ?string
    {
        return $this->strOrNull('firstSeenAt');
    }

    public function lastSeenAt(): ?string
    {
        return $this->strOrNull('lastSeenAt');
    }
}
