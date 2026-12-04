<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * An account of the old connection and the same account on the new connection
 * (BankConnectionProviderChanged::accountLinks()).
 */
final class BankConnectionAccountLink extends BankConnectResource
{
    /** Account id on the old connection. */
    public function fromAccountId(): string
    {
        return $this->str('fromAccountId');
    }

    /** Account id on the new connection. */
    public function toAccountId(): string
    {
        return $this->str('toAccountId');
    }

    /** How the accounts were matched: `IBAN` or `ACCOUNT_NUMBER`. */
    public function matchedBy(): string
    {
        return $this->str('matchedBy');
    }
}
