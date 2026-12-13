<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `initiationChannel` of an operation: where it was started (set by the gateway).
 */
final class WalletInitiationChannel
{
    public const APP = 'APP';
    public const API = 'API';
    public const PANEL = 'PANEL';
    public const QR_MERCHANT = 'QR_MERCHANT';
    public const QR_P2P = 'QR_P2P';
    public const TERMINAL = 'TERMINAL';
    public const CPM = 'CPM';
    public const INVOICE = 'INVOICE';
    public const AGENT = 'AGENT';
    public const ATM = 'ATM';
    public const CARD_NETWORK = 'CARD_NETWORK';
    public const BANK_INBOUND = 'BANK_INBOUND';
    public const BULK = 'BULK';
    public const SYSTEM = 'SYSTEM';

    public const ALL = [
        self::APP,
        self::API,
        self::PANEL,
        self::QR_MERCHANT,
        self::QR_P2P,
        self::TERMINAL,
        self::CPM,
        self::INVOICE,
        self::AGENT,
        self::ATM,
        self::CARD_NETWORK,
        self::BANK_INBOUND,
        self::BULK,
        self::SYSTEM,
    ];

    private function __construct()
    {
    }
}
