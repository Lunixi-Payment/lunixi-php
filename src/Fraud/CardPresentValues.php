<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

/**
 * Card-present (physical POS) wire values.
 *
 * Terminal, store, cashier and card-reading details travel with the decision
 * request in `pointOfSale` (with channel `card_present`) and flat on an
 * ingested event. Every field is optional. A value outside a dictionary is
 * dropped from a decision request (the decision still runs) and is a 400 at
 * event ingest.
 *
 * Ids (terminal, store, register, cashier, reference) are letters, digits and
 * `. _ : @ / -` (1-128 characters); the terminal software version is letters,
 * digits and `. _ + -` (1-64); amounts are minor-unit integer strings.
 *
 * There is no field for a card number, track data, PIN block or CVV, and none
 * must be sent: identify the card with your own digest or token
 * (`payment.cardFingerprint`). Same lists as the Node SDK
 * `fraud/card-present-values.js`.
 */
final class CardPresentValues
{
    public const CARD_PRESENT_CHANNEL = 'card_present';

    public const POS_OPERATION_KINDS = [
        'pos_sale',
        'pos_preauth',
        'pos_preauth_close',
        'pos_void',
        'pos_refund',
        'pos_unmatched_refund',
    ];

    public const POS_PAYMENT_INSTRUMENTS = [
        'card',
        'meal_card',
        'gift_card',
        'city_card',
        'qr',
        'wallet',
        'cash',
        'bank_transfer',
        'other',
    ];

    public const POS_ENTRY_MODES = ['chip', 'contactless', 'swipe', 'manual', 'qr', 'other'];

    public const POS_CARDHOLDER_VERIFICATIONS = ['pin', 'signature', 'consumer_device', 'none'];

    public const POS_CARD_TYPES = ['credit', 'debit', 'prepaid'];

    /** Terminal events at event ingest; not money movements. */
    public const POS_TERMINAL_EVENT_TYPES = [
        'terminal_relocated',
        'terminal_bank_list_changed',
        'terminal_software_changed',
        'terminal_went_offline',
        'terminal_came_online',
        'terminal_paired',
        'terminal_pairing_rejected',
        'terminal_key_rotated',
    ];

    public const POS_CASHIER_EVENT_TYPES = ['cashier_login_failed', 'cashier_locked'];

    /** The bank's end-of-day versus your system; needs `settlement.bankCount` or `settlement.bankAmount`. */
    public const POS_SETTLEMENT_EVENT_TYPE = 'settlement_reported';

    public const POS_CONTEXT_EVENT_TYPES = [
        'terminal_relocated',
        'terminal_bank_list_changed',
        'terminal_software_changed',
        'terminal_went_offline',
        'terminal_came_online',
        'terminal_paired',
        'terminal_pairing_rejected',
        'terminal_key_rotated',
        'cashier_login_failed',
        'cashier_locked',
        'settlement_reported',
    ];

    public const POINT_OF_SALE_FIELDS = [
        'terminalId',
        'terminalLocation',
        'storeId',
        'registerId',
        'cashierId',
        'timezone',
        'paymentInstrument',
        'entryMode',
        'cardholderVerification',
        'offlineApproved',
        'fallbackUsed',
        'cardType',
        'cardDomestic',
        'terminalSoftwareVersion',
        'original',
    ];

    public const POINT_OF_SALE_LOCATION_FIELDS = ['country', 'city', 'district'];

    /** The original transaction of a refund, void or pre-authorization close. */
    public const POINT_OF_SALE_ORIGINAL_FIELDS = [
        'paymentId',
        'transactionRef',
        'occurredAt',
        'amount',
        'currency',
        'terminalId',
        'storeId',
        'cashierId',
        'cardFingerprint',
    ];

    /** Card-present fields that sit flat on an ingested event. */
    public const POS_EVENT_FIELDS = [
        'terminalCountry',
        'terminalCity',
        'terminalDistrict',
        'terminalTimezone',
        'terminalSoftwareVersion',
        'storeId',
        'registerId',
        'cashierId',
        'paymentInstrument',
        'entryMode',
        'cardholderVerification',
        'offlineApproved',
        'fallbackUsed',
        'cardType',
        'cardDomestic',
        'cardCountry',
        'original',
        'settlement',
    ];

    public const POS_SETTLEMENT_FIELDS = [
        'businessDate',
        'bankCount',
        'bankAmount',
        'systemCount',
        'systemAmount',
        'currency',
    ];

    private function __construct()
    {
    }
}
