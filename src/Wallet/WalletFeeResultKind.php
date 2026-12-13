<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `resultKind` of a fee quote and `feeResultKind` of an operation: no schedule,
 * default schedule, a rule's own fee, a rule's discount, free by a rule, covered by
 * the customer's free allowance.
 */
final class WalletFeeResultKind
{
    public const NO_TARIFF = 'NO_TARIFF';
    public const TARIFF = 'TARIFF';
    public const OWN_FEE = 'OWN_FEE';
    public const DISCOUNT = 'DISCOUNT';
    public const FREE = 'FREE';
    public const ALLOWANCE = 'ALLOWANCE';

    public const ALL = [
        self::NO_TARIFF,
        self::TARIFF,
        self::OWN_FEE,
        self::DISCOUNT,
        self::FREE,
        self::ALLOWANCE,
    ];

    private function __construct()
    {
    }
}
