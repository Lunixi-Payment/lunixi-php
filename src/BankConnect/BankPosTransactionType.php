<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/** Type of a POS transaction in the bank's records. */
final class BankPosTransactionType
{
    public const SALE = 'SALE';
    public const INSTALLMENT_SALE = 'INSTALLMENT_SALE';
    public const REFUND = 'REFUND';
    public const VOID = 'VOID';
    public const PREAUTH_CLOSE = 'PREAUTH_CLOSE';
    public const BONUS_SALE = 'BONUS_SALE';
    public const OTHER = 'OTHER';

    public const ALL = [
        self::SALE,
        self::INSTALLMENT_SALE,
        self::REFUND,
        self::VOID,
        self::PREAUTH_CLOSE,
        self::BONUS_SALE,
        self::OTHER,
    ];

    private function __construct()
    {
    }
}
