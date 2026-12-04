<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * What a bank, a provider or a connection offers. OUTGOING_TRANSFER and
 * FX_EXCHANGE: the connection can send transfers (BankTransferClient) and
 * exchange currency (BankFxClient). POS_ACQUIRING: the bank's merchant (POS)
 * records are read (BankPosClient). On a connection, capabilities() lists only
 * the ENABLED features; every feature but ACCOUNT_LIST, POS_ACQUIRING included,
 * can be turned on or off in the Lunixi dashboard (see
 * BankConnectConnection::capabilityStatus()).
 */
final class BankCapability
{
    public const ACCOUNT_LIST = 'ACCOUNT_LIST';
    public const BALANCE = 'BALANCE';
    public const TRANSACTIONS = 'TRANSACTIONS';
    public const OUTGOING_TRANSFER = 'OUTGOING_TRANSFER';
    public const FX_EXCHANGE = 'FX_EXCHANGE';
    public const POS_ACQUIRING = 'POS_ACQUIRING';

    public const ALL = [
        self::ACCOUNT_LIST,
        self::BALANCE,
        self::TRANSACTIONS,
        self::OUTGOING_TRANSFER,
        self::FX_EXCHANGE,
        self::POS_ACQUIRING,
    ];

    private function __construct()
    {
    }
}
