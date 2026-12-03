<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * The receiving bank's FAST status in a route preview
 * (BankTransferPreview::fastStatus()). UNKNOWN: the participant list could
 * not be read; EFT is used (safe default).
 */
final class BankFastStatus
{
    public const ACTIVE = 'ACTIVE';
    public const NOT_PARTICIPANT = 'NOT_PARTICIPANT';
    public const OUT_OF_SERVICE = 'OUT_OF_SERVICE';
    public const UNKNOWN = 'UNKNOWN';

    public const ALL = [self::ACTIVE, self::NOT_PARTICIPANT, self::OUT_OF_SERVICE, self::UNKNOWN];

    private function __construct()
    {
    }
}
