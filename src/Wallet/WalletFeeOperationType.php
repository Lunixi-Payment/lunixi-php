<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * Movements a fee can be defined for: `operationType` of `fees->quote()`
 * (15 movements). Card spending (CARD_AUTH) is charged on the authorisation.
 */
final class WalletFeeOperationType
{
    public const W2W_TRANSFER = 'W2W_TRANSFER';
    public const W2IBAN_WITHDRAW = 'W2IBAN_WITHDRAW';
    public const WITHDRAW_BANK = 'WITHDRAW_BANK';
    public const TOPUP_CARD = 'TOPUP_CARD';
    public const TOPUP_AGENT = 'TOPUP_AGENT';
    public const PAYMENT_BUY = 'PAYMENT_BUY';
    public const BILL_PAY = 'BILL_PAY';
    public const CASHOUT_ATM = 'CASHOUT_ATM';
    public const CASHOUT_QR = 'CASHOUT_QR';
    public const TOPUP_TRANSFER = 'TOPUP_TRANSFER';
    public const BULK_PAYOUT_WALLET = 'BULK_PAYOUT_WALLET';
    public const BULK_PAYOUT_IBAN = 'BULK_PAYOUT_IBAN';
    public const CRYPTO_SWAP = 'CRYPTO_SWAP';
    public const CRYPTO_TRANSFER = 'CRYPTO_TRANSFER';
    public const CARD_AUTH = 'CARD_AUTH';

    public const ALL = [
        self::W2W_TRANSFER,
        self::W2IBAN_WITHDRAW,
        self::WITHDRAW_BANK,
        self::TOPUP_CARD,
        self::TOPUP_AGENT,
        self::PAYMENT_BUY,
        self::BILL_PAY,
        self::CASHOUT_ATM,
        self::CASHOUT_QR,
        self::TOPUP_TRANSFER,
        self::BULK_PAYOUT_WALLET,
        self::BULK_PAYOUT_IBAN,
        self::CRYPTO_SWAP,
        self::CRYPTO_TRANSFER,
        self::CARD_AUTH,
    ];

    private function __construct()
    {
    }
}
