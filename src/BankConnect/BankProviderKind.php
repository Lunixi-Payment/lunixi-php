<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * Kind of a bank's provider (BankConnectProvider::kind()): BANK_DIRECT (the
 * bank's own API), AGGREGATOR (a licensed intermediary) or SIMULATOR (the test
 * bank). Unknown values may appear: pass them through.
 */
final class BankProviderKind
{
    public const BANK_DIRECT = 'BANK_DIRECT';
    public const AGGREGATOR = 'AGGREGATOR';
    public const SIMULATOR = 'SIMULATOR';

    public const ALL = [
        self::BANK_DIRECT,
        self::AGGREGATOR,
        self::SIMULATOR,
    ];

    private function __construct()
    {
    }
}
