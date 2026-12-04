<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/** The state of one feature on a connection (BankConnectConnection::capabilityStatus()). */
final class BankConnectionCapabilityStatus extends BankConnectResource
{
    /** One of the BankCapability constants. */
    public function capability(): string
    {
        return $this->str('capability');
    }

    /** One of the BankCapabilityStatus constants (unknown values pass through). */
    public function status(): string
    {
        return $this->str('status');
    }

    public function isEnabled(): bool
    {
        return $this->status() === BankCapabilityStatus::ENABLED;
    }

    /** Why the feature is not ENABLED (BankCapabilityStatusReason; unknown values pass through); null when there is none. */
    public function reason(): ?string
    {
        return $this->strOrNull('reason');
    }

    /** When the feature entered this state (ISO-8601); null when unknown. */
    public function since(): ?string
    {
        return $this->strOrNull('since');
    }
}
