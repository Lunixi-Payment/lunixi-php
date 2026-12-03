<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/** POS account and terminal status. MISSING: not in the bank's latest list; the record is kept. */
final class BankPosRecordStatus
{
    public const ACTIVE = 'ACTIVE';
    public const MISSING = 'MISSING';

    public const ALL = [
        self::ACTIVE,
        self::MISSING,
    ];

    private function __construct()
    {
    }
}
