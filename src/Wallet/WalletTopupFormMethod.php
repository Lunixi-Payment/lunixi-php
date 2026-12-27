<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `paymentMethods` of a card top-up: the methods the payment form opens.
 */
final class WalletTopupFormMethod
{
    public const CARD = 'CARD';
    public const BANK_TRANSFER = 'BANK_TRANSFER';
    public const OPEN_BANKING = 'OPEN_BANKING';
    public const SHOPPING_LOAN = 'SHOPPING_LOAN';

    private function __construct()
    {
    }
}
