<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Why a bulk screening row was not screened (`invalidReason`, `invalidByReason`).
 */
final class BatchInvalidReason
{
    public const NAME_EMPTY = 'NAME_EMPTY';
    public const NAME_TOO_LONG = 'NAME_TOO_LONG';
    public const SUBJECT_TYPE_INVALID = 'SUBJECT_TYPE_INVALID';
    public const DOB_INVALID = 'DOB_INVALID';
    public const COUNTRY_INVALID = 'COUNTRY_INVALID';
    public const TCKN_INVALID = 'TCKN_INVALID';
    public const VKN_INVALID = 'VKN_INVALID';
    public const IDENTIFIER_TOO_SHORT = 'IDENTIFIER_TOO_SHORT';
    public const IDENTIFIER_TYPE_INVALID = 'IDENTIFIER_TYPE_INVALID';
    public const TOO_MANY_IDENTIFIERS = 'TOO_MANY_IDENTIFIERS';
    public const CUSTOMER_REFERENCE_TOO_LONG = 'CUSTOMER_REFERENCE_TOO_LONG';
    public const ROW_UNREADABLE = 'ROW_UNREADABLE';

    public const ALL = [
        self::NAME_EMPTY,
        self::NAME_TOO_LONG,
        self::SUBJECT_TYPE_INVALID,
        self::DOB_INVALID,
        self::COUNTRY_INVALID,
        self::TCKN_INVALID,
        self::VKN_INVALID,
        self::IDENTIFIER_TOO_SHORT,
        self::IDENTIFIER_TYPE_INVALID,
        self::TOO_MANY_IDENTIFIERS,
        self::CUSTOMER_REFERENCE_TOO_LONG,
        self::ROW_UNREADABLE,
    ];

    private function __construct()
    {
    }
}
