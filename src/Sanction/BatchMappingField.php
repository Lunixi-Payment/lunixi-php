<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Fields a file column can be mapped to; also `identifier:<type>` (at most four).
 */
final class BatchMappingField
{
    public const NAME = 'name';
    public const SUBJECT_TYPE = 'subjectType';
    public const DATE_OF_BIRTH = 'dateOfBirth';
    public const COUNTRY = 'country';
    public const TCKN = 'tckn';
    public const VKN = 'vkn';
    public const PASSPORT = 'passport';
    public const CUSTOMER_REFERENCE = 'customerReference';

    /** Country risk only (ISO code or country name, resolved to the ISO code): a person's nationality. */
    public const NATIONALITY = 'nationality';

    /** Country risk only: a person's country of residence. */
    public const RESIDENCE_COUNTRY = 'residenceCountry';

    /** Country risk only: an organization's country of registration. */
    public const REGISTRATION_COUNTRY = 'registrationCountry';

    public const ALL = [
        self::NAME,
        self::SUBJECT_TYPE,
        self::DATE_OF_BIRTH,
        self::COUNTRY,
        self::TCKN,
        self::VKN,
        self::PASSPORT,
        self::CUSTOMER_REFERENCE,
        self::NATIONALITY,
        self::RESIDENCE_COUNTRY,
        self::REGISTRATION_COUNTRY,
    ];

    private function __construct()
    {
    }
}
