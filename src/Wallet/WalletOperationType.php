<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `operationType` of an operation (`operations->get()`, `operations->list()`).
 */
final class WalletOperationType
{
    public const W2W_TRANSFER = 'W2W_TRANSFER';
    public const W2IBAN_WITHDRAW = 'W2IBAN_WITHDRAW';
    public const WITHDRAW_BANK = 'WITHDRAW_BANK';
    public const TOPUP_CARD = 'TOPUP_CARD';
    public const TOPUP_TRANSFER = 'TOPUP_TRANSFER';
    public const TOPUP_AGENT = 'TOPUP_AGENT';
    public const TOPUP_REFUND = 'TOPUP_REFUND';
    public const PAYMENT_BUY = 'PAYMENT_BUY';
    public const REFUND_CREDIT = 'REFUND_CREDIT';
    public const CASHOUT_ATM = 'CASHOUT_ATM';
    public const CASHOUT_QR = 'CASHOUT_QR';
    public const BILL_PAY = 'BILL_PAY';
    public const CRYPTO_SWAP = 'CRYPTO_SWAP';
    public const CARD_AUTH = 'CARD_AUTH';
    public const FEE_GOODWILL_CREDIT = 'FEE_GOODWILL_CREDIT';

    public const ALL = [
        self::W2W_TRANSFER,
        self::W2IBAN_WITHDRAW,
        self::WITHDRAW_BANK,
        self::TOPUP_CARD,
        self::TOPUP_TRANSFER,
        self::TOPUP_AGENT,
        self::TOPUP_REFUND,
        self::PAYMENT_BUY,
        self::REFUND_CREDIT,
        self::CASHOUT_ATM,
        self::CASHOUT_QR,
        self::BILL_PAY,
        self::CRYPTO_SWAP,
        self::CARD_AUTH,
        self::FEE_GOODWILL_CREDIT,
    ];

    private function __construct()
    {
    }
}
