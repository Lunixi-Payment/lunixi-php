<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `unit` of a wallet basket item; `PIECE` when left out.
 */
final class WalletBasketUnit
{
    public const PIECE = 'PIECE';
    public const KG = 'KG';
    public const G = 'G';
    public const L = 'L';
    public const ML = 'ML';
    public const M = 'M';
    public const HOUR = 'HOUR';
    public const DAY = 'DAY';
    public const MONTH = 'MONTH';
    public const SERVICE = 'SERVICE';

    public const ALL = [
        self::PIECE,
        self::KG,
        self::G,
        self::L,
        self::ML,
        self::M,
        self::HOUR,
        self::DAY,
        self::MONTH,
        self::SERVICE,
    ];

    private function __construct()
    {
    }
}
