<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * When a previewed transfer arrives (BankTransferPreview::arrival()):
 * INSTANT (internal, same bank, FAST) or BANK_HOURS (EFT is processed during
 * bank business hours); UNKNOWN when the bank offers no preview.
 */
final class BankTransferArrival
{
    public const INSTANT = 'INSTANT';
    public const BANK_HOURS = 'BANK_HOURS';
    public const UNKNOWN = 'UNKNOWN';

    public const ALL = [self::INSTANT, self::BANK_HOURS, self::UNKNOWN];

    private function __construct()
    {
    }
}
