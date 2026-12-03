<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * Machine codes in BankTransferPreview::notes(): why a route was chosen.
 * Order does not matter; there may be several.
 */
final class BankTransferPreviewNote
{
    public const OWN_ACCOUNT_INTERNAL = 'own_account_internal';
    public const OWN_ACCOUNT_OTHER_CONNECTION = 'own_account_other_connection';
    public const OWN_ACCOUNT_CURRENCY_MISMATCH = 'own_account_currency_mismatch';
    public const FAST_LIMIT_EXCEEDED = 'fast_limit_exceeded';
    public const FAST_RECEIVER_NOT_PARTICIPANT = 'fast_receiver_not_participant';
    public const FAST_RECEIVER_OUT_OF_SERVICE = 'fast_receiver_out_of_service';
    public const FAST_PARTICIPANTS_UNKNOWN = 'fast_participants_unknown';
    public const FAST_SENDER_IDENTITY_MISSING = 'fast_sender_identity_missing';
    public const EFT_LARGE_AMOUNT_DESCRIPTION_REQUIRED = 'eft_large_amount_description_required';

    public const ALL = [
        self::OWN_ACCOUNT_INTERNAL,
        self::OWN_ACCOUNT_OTHER_CONNECTION,
        self::OWN_ACCOUNT_CURRENCY_MISMATCH,
        self::FAST_LIMIT_EXCEEDED,
        self::FAST_RECEIVER_NOT_PARTICIPANT,
        self::FAST_RECEIVER_OUT_OF_SERVICE,
        self::FAST_PARTICIPANTS_UNKNOWN,
        self::FAST_SENDER_IDENTITY_MISSING,
        self::EFT_LARGE_AMOUNT_DESCRIPTION_REQUIRED,
    ];

    private function __construct()
    {
    }
}
