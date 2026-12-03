<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * No usable customer session on this side: nothing is stored for the customer
 * ({@see REASON_MISSING}), or another request is refreshing it and did not
 * finish in time ({@see REASON_BUSY}, try again shortly). Nothing was sent to
 * the gateway for the call that raised it.
 */
final class WalletCustomerSessionUnavailableException extends LunixiException
{
    public const REASON_MISSING = 'missing';
    public const REASON_BUSY = 'busy';

    private string $reason;

    public function __construct(string $reason, string $message)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }

    public static function missing(): self
    {
        return new self(self::REASON_MISSING, 'No wallet customer session is stored for this customer.');
    }

    public static function busy(): self
    {
        return new self(self::REASON_BUSY, 'The wallet customer session is being refreshed by another request.');
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function isBusy(): bool
    {
        return $this->reason === self::REASON_BUSY;
    }
}
