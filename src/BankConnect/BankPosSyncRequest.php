<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * The answer to BankPosClient::requestSync(). QUEUED: the intraday read starts
 * now. SCHEDULED: the bank's read interval has not passed; it runs at scheduledAt().
 */
final class BankPosSyncRequest extends BankConnectResource
{
    public function posAccountId(): string
    {
        return $this->str('acquiringAccountId');
    }

    /** One of the BankSyncStatus constants. */
    public function syncStatus(): string
    {
        return $this->str('syncStatus');
    }

    public function scheduledAt(): ?string
    {
        return $this->strOrNull('scheduledAt');
    }

    /** A waiting request already existed; this one joined it. */
    public function isCoalesced(): bool
    {
        return $this->bool('coalesced');
    }
}
